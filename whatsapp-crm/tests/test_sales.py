from datetime import timedelta

from sqlalchemy import create_engine, inspect, select, text

from tests.conftest import H
from tests.test_flow import sim
from wacrm.db import make_sessionmaker
from wacrm.models import Contact, Deal, Setting, Task, now
from wacrm.phone import normalize, variants
from wacrm.services.sales import csv_cell, money

A = H("admin-token")


def agent(client, who="ana"):
    assert client.post("/api/agents", json={"email": f"{who}@exemplo.test", "name": who.title() + " Silva"}, headers=A).status_code == 201
    return client.get("/api/me", headers=H(f"{who}-token")).json()["data"]["agent"]["id"]


def contact(client, phone="(61) 99888-7777", **extra):
    r = client.post("/api/contacts", json={"display_name": "João da Obra", "phone": phone, **extra}, headers=A)
    assert r.status_code == 201, r.text
    return r.json()["data"]


def board(client, **params):
    r = client.get("/api/deals", params=params, headers=A).json()
    return r["data"], {s["key"]: s for s in r["meta"]["stages"]}


def test_phone_money_and_csv_helpers():
    assert normalize("(61) 99888-7777") == normalize("+55 61 99888-7777") == normalize("061 99888-7777") == "5561998887777"
    assert normalize("123") is None
    assert variants("5561998887777") == ["5561998887777", "556198887777"]
    assert variants("556198887777") == ["556198887777", "5561998887777"]
    assert variants("556133334444") == ["556133334444"]  # fixo não ganha 9
    assert money(123456789) == "R$ 1.234.567,89" and money(None) == "sem valor"
    assert csv_cell("=1+1") == "'=1+1" and csv_cell(None) == "" and csv_cell("Ana") == "Ana"


def test_manual_contact_joins_the_person_who_writes_later(env):
    client, s, _app = env
    c = contact(client, email="Joao@Obra.com", company="Obra Boa", source="indicacao")
    assert c["email"] == "joao@obra.com" and c["source_label"] == "Indicação" and c["wrote"] is False
    assert client.post("/api/contacts", json={"display_name": "Outro", "phone": "6198887777"}, headers=A).status_code == 409  # sem o 9 é a mesma pessoa
    assert client.post("/api/contacts", json={"display_name": "Outro", "phone": "0000000000"}, headers=A).status_code == 422
    assert not s.sent  # cadastrar não manda mensagem
    assert client.get("/api/conversations", headers=A).json()["data"] == []
    # o telefone não muda pela edição
    client.patch(f"/api/contacts/{c['id']}", json={"phone": "5561911112222", "city": "Ceilândia"}, headers=A)
    sim(client, "oi", phone="556198887777")
    d = client.get(f"/api/contacts/{c['id']}", headers=A).json()["data"]
    assert d["wrote"] and d["city"] == "Ceilândia" and d["conversation_id"] and d["name"] == "João da Obra"
    r = client.get("/api/contacts", params={"q": "61 99888-7777"}, headers=A).json()
    assert r["meta"]["total"] == 1 and r["data"][0]["id"] == c["id"]


def test_deal_lifecycle_board_and_report(env):
    client, _s, _app = env
    ana = agent(client)
    c = contact(client)
    r = client.post("/api/deals", json={"contact_id": c["id"], "title": "Cozinha em L", "value_cents": 850000, "expected_close": "2020-01-10"},
                    headers=H("ana-token"))
    d = r.json()["data"]
    assert r.status_code == 201 and d["agent"]["id"] == ana and d["stage"] == "novo"  # quem cria é o responsável
    novo = client.post("/api/deals", json={"contact_id": c["id"], "title": "Guarda-roupa"}, headers=A).json()["data"]
    _, st = board(client)
    assert st["novo"]["total"] == 2 and st["novo"]["value_cents"] == 850000
    assert [x["id"] for x in board(client, owner=str(ana))[0]] == [d["id"]] and [x["id"] for x in board(client, owner="none")[0]] == [novo["id"]]
    # valor negativo e etapa inexistente não entram; limpar o valor é diferente de não mandar
    assert client.patch(f"/api/deals/{d['id']}", json={"value_cents": -1}, headers=A).status_code == 422
    assert client.post(f"/api/deals/{d['id']}/move", json={"stage": "nada"}, headers=A).status_code == 422
    assert client.patch(f"/api/deals/{d['id']}", json={"title": "Cozinha grande"}, headers=A).json()["data"]["value_cents"] == 850000
    assert client.patch(f"/api/deals/{novo['id']}", json={"value_cents": 1000}, headers=A).json()["data"]["value_cents"] == 1000
    assert client.patch(f"/api/deals/{novo['id']}", json={"value_cents": None}, headers=A).json()["data"]["value_cents"] is None
    t = client.get("/api/today", headers=A).json()["data"]
    assert t["idle_total"] == 2 and [x["id"] for x in t["late_deals"]] == [d["id"]]
    # perder exige motivo da lista; ganhar fecha
    assert client.post(f"/api/deals/{novo['id']}/move", json={"stage": "perdido"}, headers=A).json()["error"] == "lost_reason_required"
    assert client.post(f"/api/deals/{novo['id']}/move", json={"stage": "perdido", "lost_reason": "Preço"}, headers=A).json()["data"]["status"] == "lost"
    assert client.post(f"/api/deals/{d['id']}/move", json={"stage": "ganho"}, headers=H("ana-token")).json()["data"]["closed_at"]
    rep = client.get("/api/sales-report", headers=A).json()["data"]
    assert (rep["won"], rep["won_cents"], rep["lost"], rep["win_rate_pct"], rep["avg_ticket_cents"], rep["open"]) == (1, 850000, 1, 50, 850000, 0)
    assert rep["lost_reasons"] == [{"reason": "Preço", "total": 1}] and rep["agents"][0] == {"agent": "Ana Silva", "won": 1, "lost": 0, "won_cents": 850000}
    # reabrir limpa o encerramento
    back = client.post(f"/api/deals/{novo['id']}/move", json={"stage": "proposta"}, headers=A).json()["data"]
    assert back["status"] == "open" and back["closed_at"] is None and back["lost_reason"] == ""
    tl = [x["body"] for x in client.get(f"/api/contacts/{c['id']}", headers=A).json()["data"]["timeline"]]
    assert "Negócio ganho: Cozinha grande (R$ 8.500,00)" in tl and any("Perdido → Proposta" in x for x in tl)


def test_bot_sale_request_becomes_one_deal_and_gets_owner(env):
    client, _s, _app = env
    ana = agent(client)
    sim(client, "quero anunciar minha loja")
    ds, _ = board(client)
    assert [(x["title"], x["topic"], x["agent"]) for x in ds] == [("Quer anunciar", "publicidade", None)]
    conv = client.get("/api/conversations?status=queue", headers=A).json()["data"][0]
    assert client.post(f"/api/conversations/{conv['id']}/take", headers=H("ana-token")).status_code == 200
    assert board(client)[0][0]["agent"]["id"] == ana
    client.post(f"/api/conversations/{conv['id']}/close", json={}, headers=H("ana-token"))
    sim(client, "quero anunciar minha loja")
    assert len(board(client)[0]) == 1  # já há um aberto desse assunto
    sim(client, "quero falar com um atendente", phone="5561911112222")
    assert len(board(client)[0]) == 1  # pedir atendente não é venda
    client.put("/api/settings", json={"sales": {"auto_deal": False}}, headers=A)
    sim(client, "quero anunciar", phone="5561933334444")
    assert len(board(client)[0]) == 1


def test_tasks_today_and_due_notice(env):
    client, s, app = env
    ana, bia = agent(client), agent(client, "bia")
    c = contact(client)
    d = client.post("/api/deals", json={"contact_id": c["id"], "title": "Mesa"}, headers=A).json()["data"]
    past = (now() - timedelta(hours=1)).isoformat()
    t = client.post("/api/tasks", json={"title": "Ligar para fechar", "kind": "ligar", "due_at": past, "deal_id": d["id"]}, headers=H("ana-token")).json()["data"]
    assert t["agent"]["id"] == ana and t["overdue"] and t["contact"]["id"] == c["id"]
    client.post("/api/tasks", json={"due_at": past, "agent_id": bia}, headers=A)
    far = client.post("/api/tasks", json={"due_at": (now() + timedelta(days=3)).isoformat()}, headers=H("ana-token")).json()["data"]
    assert far["title"] == "Retornar contato"
    # sem fuso = horário de Brasília
    assert client.post("/api/tasks", json={"due_at": "2030-01-10T09:00"}, headers=H("ana-token")).json()["data"]["due_at"] == "2030-01-10T12:00:00+00:00"
    today = client.get("/api/today", headers=H("ana-token")).json()["data"]
    assert [x["id"] for x in today["tasks"]] == [t["id"]] and today["idle_total"] == 0 and today["setup"] is None
    assert len(client.get("/api/today", headers=A).json()["data"]["tasks"]) == 2  # administrador vê a equipe toda
    q = app.state.crm.hub.subscribe()
    assert app.state.crm.sales.notify_due() == 2 and app.state.crm.sales.notify_due() == 0  # avisa uma vez só
    assert q.get_nowait()["event"] == "task.due"
    assert not s.sent  # tarefa nunca manda mensagem ao cliente
    assert client.patch(f"/api/tasks/{t['id']}", json={"done": True}, headers=H("ana-token")).json()["data"]["done_at"]
    assert client.get("/api/today", headers=H("ana-token")).json()["data"]["tasks"] == []
    other = contact(client, phone="61 93333-2222")
    assert client.post("/api/tasks", json={"due_at": past, "deal_id": d["id"], "contact_id": other["id"]}, headers=A).status_code == 422
    assert client.delete(f"/api/tasks/{far['id']}", headers=A).status_code == 204


def test_today_lists_who_waits_for_reply(env):
    client, _s, _app = env
    agent(client)
    sim(client, "quero falar com um atendente")
    # a última mensagem é do robô ("vou passar"), então ninguém está esperando resposta nova
    assert client.get("/api/today", headers=A).json()["data"]["waiting"] == []
    sim(client, "tem alguém aí?")
    w = client.get("/api/today", headers=H("ana-token")).json()["data"]["waiting"]
    assert len(w) == 1 and w[0]["last"]["body"] == "tem alguém aí?"
    client.post(f"/api/conversations/{w[0]['id']}/messages", json={"text": "Oi!"}, headers=H("ana-token"))
    assert client.get("/api/today", headers=A).json()["data"]["waiting"] == []


def test_pipeline_settings(env):
    client, _s, _app = env
    agent(client)
    c = contact(client)
    d = client.post("/api/deals", json={"contact_id": c["id"], "title": "Mesa", "stage": "proposta"}, headers=A).json()["data"]
    put = lambda body, h=A: client.put("/api/settings", json={"sales": body}, headers=h)  # noqa: E731
    pipe = [{"key": "novo", "name": "Chegou"}, {"name": "Medição"}]
    assert put({"pipeline": pipe}, H("ana-token")).status_code == 403
    assert put({"pipeline": pipe}).json()["error"] == "stage_in_use"
    client.post(f"/api/deals/{d['id']}/move", json={"stage": "novo"}, headers=A)
    got = put({"pipeline": pipe}).json()["data"]["sales"]["pipeline"]
    assert got[0] == {"key": "novo", "name": "Chegou"} and got[1]["key"].startswith("etapa_")
    assert list(client.get("/api/me", headers=A).json()["data"]["stages"].values()) == ["Chegou", "Medição", "Ganho", "Perdido"]
    assert put({"pipeline": [{"name": "Só uma"}]}).status_code == 422
    assert put({"pipeline": [{"name": "Ganho"}, {"name": "B"}]}).status_code == 422
    assert put({"lost_reasons": []}).status_code == 422
    assert put({"lost_reasons": ["Prazo", "Prazo", " "]}).json()["data"]["sales"]["lost_reasons"] == ["Prazo"]


def test_export_and_erase_only_for_admin(env):
    client, _s, app = env
    agent(client)
    sim(client, "oi")
    cid = client.get("/api/contacts", headers=A).json()["data"][0]["id"]
    client.patch(f"/api/contacts/{cid}", json={"display_name": "=CMD()", "tags": ["Móveis"]}, headers=A)
    d = client.post("/api/deals", json={"contact_id": cid, "title": "Mesa", "value_cents": 150050}, headers=A).json()["data"]
    client.post("/api/tasks", json={"due_at": "2030-01-10T09:00", "deal_id": d["id"]}, headers=A)
    client.post(f"/api/contacts/{cid}/notes", json={"body": "nota secreta"}, headers=A)
    assert client.get("/api/contacts", params={"tag": "móveis"}, headers=A).json()["meta"]["total"] == 1
    assert client.get("/api/contacts-export", headers=H("ana-token")).status_code == 403
    r = client.get("/api/contacts-export", headers=A)
    assert r.text.startswith("\ufeffNome;") and "'=CMD();5561998887777" in r.text and ";1500,50;" in r.text
    with app.state.Session() as db:  # dados pessoais criptografados também nas tabelas novas
        raw = " ".join(str(x) for t in ("wa_notes", "wa_tasks", "wa_activities") for x in db.execute(text(f"select * from {t}")).all())
        assert "nota secreta" not in raw and "Mesa" not in raw
    assert client.delete(f"/api/contacts/{cid}", headers=H("ana-token")).status_code == 403
    assert client.delete(f"/api/contacts/{cid}", headers=A).status_code == 204
    with app.state.Session() as db:
        for t in ("wa_contacts", "wa_conversations", "wa_messages", "wa_notes", "wa_deals", "wa_tasks", "wa_activities"):
            assert db.execute(text(f"select count(*) from {t}")).scalar() == 0, t
    acts = [a["action"] for a in client.get("/api/audit", headers=A).json()["data"]]
    assert "contact.export" in acts and "contact.erase" in acts


def test_old_database_gains_columns_and_deals(env):
    _client, _s, app = env
    engine = create_engine("sqlite://", poolclass=__import__("sqlalchemy.pool", fromlist=["StaticPool"]).StaticPool)
    with engine.begin() as c:  # como a 1ª versão criou
        c.execute(text("CREATE TABLE wa_contacts (id INTEGER PRIMARY KEY, jid_hash VARCHAR(64), jid_enc TEXT, phone_hash VARCHAR(64), phone_enc TEXT, "
                       "push_name VARCHAR(120), display_name VARCHAR(120), tags JSON, stage VARCHAR(20), topic VARCHAR(20), opted_out BOOLEAN, "
                       "blocked BOOLEAN, created_at DATETIME, last_message_at DATETIME)"))
        c.execute(text("INSERT INTO wa_contacts VALUES (1,'a','a',NULL,NULL,'Ana','','[]','proposta','marceneiros',0,0,'2026-12-01 10:00:00',NULL),"
                       "(2,'b','b',NULL,NULL,'Bia','','[]','novo','geral',0,0,'2026-12-01 10:00:00',NULL),"
                       "(3,'c','c',NULL,NULL,'Cris','','[]','perdido','geral',0,0,'2026-12-01 10:00:00',NULL)"))
    Session = make_sessionmaker(engine)
    make_sessionmaker(engine)  # subir de novo não quebra
    assert {"email_enc", "company", "city", "source", "owner_id"} <= {x["name"] for x in inspect(engine).get_columns("wa_contacts")}
    crm = app.state.crm
    old, crm.Session = crm.Session, Session
    try:
        assert crm.sales.migrate_legacy() == 2 and crm.sales.migrate_legacy() == 0
    finally:
        crm.Session = old
    with Session() as db:
        assert db.get(Setting, "legacy_funnel") and db.get(Contact, 1).company is None
        assert [(d.contact_id, d.stage, d.status) for d in db.scalars(select(Deal).order_by(Deal.id))] == [(1, "proposta", "open"), (3, "perdido", "lost")]
        assert db.scalar(select(Task.id)) is None
