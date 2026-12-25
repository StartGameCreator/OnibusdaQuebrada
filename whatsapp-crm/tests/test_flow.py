import time

from tests.conftest import H


def sim(client, text, phone="5561998887777", name="Maria"):
    r = client.post("/api/simulator/incoming", json={"phone": phone, "text": text, "name": name}, headers=H("admin-token"))
    assert r.status_code == 200, r.text
    return r.json()["data"]["sent"]


def test_access_rules(env):
    client, _sim, _app = env
    assert client.get("/api/me").status_code == 401
    assert client.get("/api/me", headers=H("ana-token")).status_code == 403  # ainda não é atendente
    assert client.post("/api/agents", json={"email": "ana@exemplo.test", "name": "Ana Souza"}, headers=H("ana-token")).status_code == 403
    for i, e in enumerate(["ana", "bia", "cris", "duda"]):
        assert client.post("/api/agents", json={"email": f"{e}@exemplo.test", "name": e.title()}, headers=H("admin-token")).status_code == 201
    r = client.post("/api/agents", json={"email": "eva@exemplo.test", "name": "Eva"}, headers=H("admin-token"))
    assert r.status_code == 409 and r.json()["error"] == "limit"  # no máximo 4
    me = client.get("/api/me", headers=H("ana-token")).json()["data"]
    assert me["agent"]["name"] == "Ana" and not me["is_admin"]  # vinculou pelo e-mail do login Google
    assert client.get("/api/me", headers=H("out-token")).status_code == 403
    assert client.get("/api/connection/qr.svg", headers=H("ana-token")).status_code == 403
    assert client.put("/api/settings", json={"bot": {"enabled": False}}, headers=H("ana-token")).status_code == 403


def test_expired_qr_is_replaced_when_admin_opens_connection(env):
    client, conn, _app = env
    calls = []

    async def stop():
        calls.append("stop")

    async def start():
        calls.append("start")
        conn.qr, conn.qr_at = "2@novo", time.monotonic()

    conn.stop, conn.start = stop, start
    conn.status, conn.qr, conn.qr_at = "qr", "2@velho", time.monotonic() - 66  # o WhatsApp parou de mandar QR há muito tempo
    assert conn.qr_stale() and not conn.qr_stale(now=conn.qr_at + 30)
    client.get("/api/connection", headers=H("ana-token"))  # quem não é admin não reinicia nada
    assert calls == []
    r = client.get("/api/connection", headers=H("admin-token")).json()["data"]
    assert calls == ["stop", "start"] and r["qr"] == "2@novo"
    client.get("/api/connection", headers=H("admin-token"))  # QR novo: não reinicia de novo
    assert calls == ["stop", "start"]


def test_bot_answers_from_real_data_and_hands_off(env):
    client, s, _app = env
    sent = sim(client, "oi")
    assert "Como posso ajudar" in sent[-1]["text"] and "1️⃣" in sent[-1]["text"]
    sim(client, "1")
    assert "Qual linha" in s.sent[-1][1]
    sim(client, "0.110")
    assert "Próximas saídas: 10:20, 10:40" in s.sent[-1][1] and "/linhas/10" in s.sent[-1][1]
    sim(client, "linha 999")
    assert "Não encontrei linha" in s.sent[-1][1]
    sim(client, "meu pedido PED-ABCD1234")
    assert "Em produção" in s.sent[-1][1] and "Oficina do Zé" in s.sent[-1][1] and "20/12 às 10:00" in s.sent[-1][1]
    sim(client, "notícias")
    assert "Obra muda trânsito" in s.sent[-1][1] and "/materia/obra-na-br" in s.sent[-1][1]
    # pedido de outra pessoa: o número não confere, nada vaza
    sim(client, "status PED-ABCD1234", phone="5561911112222", name="Outro")
    assert "Não encontrei o pedido PED-ABCD1234 ligado a este número" in s.sent[-1][1]
    # transbordo para humano: sem atendente online, fica na fila
    sim(client, "quero falar com um atendente")
    convs = client.get("/api/conversations?status=queue", headers=H("admin-token")).json()["data"]
    assert len(convs) == 1 and convs[0]["contact"]["name"] == "Maria" and convs[0]["topic"] == "jornal"
    # com o robô em fila, mensagens novas não recebem resposta automática
    n = len(s.sent)
    sim(client, "alô?")
    assert len(s.sent) == n


def test_distribution_reply_transfer_close(env):
    client, s, _app = env
    for e in ("ana", "bia"):
        client.post("/api/agents", json={"email": f"{e}@exemplo.test", "name": e.title() + " Silva"}, headers=H("admin-token"))
    client.get("/api/me", headers=H("ana-token"))
    client.get("/api/me", headers=H("bia-token"))
    assert client.post("/api/presence", json={"online": True}, headers=H("ana-token")).status_code == 200
    client.put("/api/settings", json={"bot": {"hours": {d: ["00:00", "23:59"] for d in ("mon", "tue", "wed", "thu", "fri", "sat", "sun")}}},
               headers=H("admin-token"))
    sim(client, "oi")
    sim(client, "0")
    assert "Quem vai te atender: Ana" in s.sent[-1][1]
    conv = client.get("/api/conversations?status=mine", headers=H("ana-token")).json()["data"][0]
    # outra atendente não "rouba" a conversa
    assert client.post(f"/api/conversations/{conv['id']}/take", headers=H("bia-token")).status_code == 409
    r = client.post(f"/api/conversations/{conv['id']}/messages", json={"text": "Oi Maria, em que posso ajudar?"}, headers=H("ana-token"))
    assert r.status_code == 201 and s.sent[-1][1] == "*Ana:*\nOi Maria, em que posso ajudar?"
    agents = client.get("/api/agents", headers=H("ana-token")).json()["data"]
    bia = next(a for a in agents if a["email"] == "bia@exemplo.test")
    assert client.post(f"/api/conversations/{conv['id']}/assign", json={"agent_id": bia["id"]}, headers=H("ana-token")).status_code == 200
    d = client.get(f"/api/conversations/{conv['id']}", headers=H("bia-token")).json()["data"]
    assert d["agent"]["name"] == "Bia Silva" and any("Transferida de Ana Silva para Bia Silva" in m["body"] for m in d["messages"])
    # falha de envio fica marcada e pode ser reenviada
    s.fail_next = True
    r = client.post(f"/api/conversations/{conv['id']}/messages", json={"text": "teste"}, headers=H("bia-token"))
    assert r.status_code == 502
    failed = [m for m in client.get(f"/api/conversations/{conv['id']}", headers=H("bia-token")).json()["data"]["messages"] if m["status"] == "failed"]
    assert len(failed) == 1
    assert client.post(f"/api/messages/{failed[0]['id']}/retry", headers=H("bia-token")).status_code == 200
    # funil e notas
    cid = d["contact"]["id"]
    assert client.patch(f"/api/contacts/{cid}", json={"tags": ["Cozinha", "cozinha"]}, headers=H("bia-token")).json()["data"]["tags"] == ["cozinha"]
    assert client.post(f"/api/contacts/{cid}/notes", json={"body": "Quer cozinha em L"}, headers=H("bia-token")).status_code == 201
    assert client.post(f"/api/conversations/{conv['id']}/close", json={"reason": "resolvido"}, headers=H("bia-token")).status_code == 200
    # nova mensagem do cliente abre outra conversa, com o robô
    sim(client, "oi de novo")
    open_ = client.get("/api/conversations?status=bot", headers=H("admin-token")).json()["data"]
    assert len(open_) == 1 and open_[0]["id"] != conv["id"]
    dash = client.get("/api/dashboard", headers=H("admin-token")).json()["data"]
    assert dash["conversations"] == 2 and dash["first_response_median_s"] is not None


def test_optout_privacy_and_dedupe(env):
    client, s, app = env
    sim(client, "oi")
    sim(client, "SAIR")
    assert "não vai mais receber respostas automáticas" in s.sent[-1][1]
    n = len(s.sent)
    sim(client, "oi")  # já está na fila, sem robô
    assert len(s.sent) == n
    # telefone e mensagem ficam criptografados no banco
    from sqlalchemy import text

    with app.state.Session() as db:
        row = db.execute(text("select jid_enc, phone_enc from wa_contacts")).first()
        assert "5561998887777" not in row[0] and "5561998887777" not in row[1]
        bodies = [r[0] for r in db.execute(text("select body_enc from wa_messages")).all()]
        assert all("SAIR" not in b for b in bodies)
    # mesma mensagem reentregue pelo WhatsApp não duplica
    before = len(client.get("/api/conversations/1", headers=H("admin-token")).json()["data"]["messages"])
    conn = app.state.connector
    client.portal.call(conn.inject, "5561998887777", "repetida", "Maria", "WA-1")
    client.portal.call(conn.inject, "5561998887777", "repetida", "Maria", "WA-1")
    after = len(client.get("/api/conversations/1", headers=H("admin-token")).json()["data"]["messages"])
    assert after == before + 1
    # busca pelo telefone usa o hash
    assert len(client.get("/api/conversations?q=5561998887777", headers=H("admin-token")).json()["data"]) == 1


def test_settings_validation_and_audit(env):
    client, _s, _app = env
    r = client.put("/api/settings", json={"bot": {"welcome": "Oi {cliente}"}}, headers=H("admin-token"))
    assert r.status_code == 422
    r = client.put("/api/settings", json={"bot": {"hours": {"mon": ["18:00", "08:00"]}}}, headers=H("admin-token"))
    assert r.status_code == 422
    r = client.put("/api/settings", json={"bot": {"company_name": "Quebrada Teste"}, "distribution": {"sign_messages": False}},
                   headers=H("admin-token"))
    assert r.status_code == 200 and r.json()["data"]["bot"]["company_name"] == "Quebrada Teste"
    assert client.post("/api/faq", json={"question": "Onde fica?", "answer": "Rua X, 10", "keywords": "onde fica, endereco"},
                       headers=H("admin-token")).status_code == 201
    sent = sim(client, "qual o endereço de vocês? onde fica")
    assert "Rua X, 10" in sent[-1]["text"]
    acts = [a["action"] for a in client.get("/api/audit", headers=H("admin-token")).json()["data"]]
    assert "settings.update" in acts and "faq.create" in acts


def test_websocket_requires_ticket(env):
    client, _s, _app = env
    import pytest
    from starlette.websockets import WebSocketDisconnect

    with pytest.raises(WebSocketDisconnect):
        with client.websocket_connect("/api/ws?ticket=falso") as ws:
            ws.receive_json()
    t = client.post("/api/ws-ticket", headers=H("admin-token")).json()["data"]["ticket"]
    with client.websocket_connect(f"/api/ws?ticket={t}") as ws:
        assert ws.receive_json()["event"] == "connection"
