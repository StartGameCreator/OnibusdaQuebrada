from datetime import timedelta

from sqlalchemy import select

from tests.conftest import H
from tests.test_flow import sim
from tests.test_sales import agent, contact
from wacrm.models import Contact, Conversation, Deal, now
from wacrm.services.survey import QUESTION, SORRY, THANKS, parse_score

A, ANA = H("admin-token"), H("ana-token")


def test_score_only_when_the_number_is_alone():
    for ok, n in (("5", 5), (" 4. ", 4), ("Nota 3", 3), ("nota: 1!", 1), ("5️⃣", 5), ("⭐⭐⭐⭐", 4)):
        assert parse_score(ok) == n, ok
    for no in ("", "0", "6", "10", "2 via da conta", "0.110", "5 marceneiros", "sim", "⭐" * 6, "1,5"):
        assert parse_score(no) is None, no


def attended(client, phone="556198887777", text="quero falar com atendente"):
    sim(client, text, phone=phone)
    cid = client.get("/api/conversations", headers=A).json()["data"][0]["id"]
    assert client.post(f"/api/conversations/{cid}/messages", json={"text": "Oi! Resolvido."}, headers=ANA).status_code == 201
    return cid


def close(client, cid, **body):
    assert client.post(f"/api/conversations/{cid}/close", json=body, headers=ANA).status_code == 200


def test_survey_asks_once_and_keeps_the_answer_in_the_same_conversation(env):
    client, s, _app = env
    agent(client)
    cid = attended(client)
    n = len(s.sent)
    close(client, cid)
    assert len(s.sent) == n  # desligada até o administrador ligar
    client.put("/api/settings", json={"distribution": {"survey_enabled": True, "closing_message": "Até logo!"}}, headers=A)

    cid = attended(client)
    close(client, cid)
    assert s.sent[-1][1] == f"Até logo!\n\n{QUESTION}"  # uma mensagem só
    sim(client, "5", phone="556198887777")
    assert s.sent[-1][1] == THANKS
    d = client.get(f"/api/conversations/{cid}", headers=A).json()["data"]
    assert d["status"] == "closed" and d["survey_score"] == 5 and d["unread"] == 0
    assert client.get("/api/conversations", headers=A).json()["data"] == []  # a nota não abre conversa

    rep = client.get("/api/dashboard", headers=A).json()["data"]["survey"]
    assert (rep["sent"], rep["answered"], rep["average"]) == (1, 1, 5.0) and rep["agents"] == [{"agent": "Ana Silva", "average": 5.0, "total": 1}]
    sim(client, "4", phone="556198887777")  # já respondeu: agora é conversa nova
    assert len(client.get("/api/conversations", headers=A).json()["data"]) == 1
    cid = attended(client)
    close(client, cid)
    assert s.sent[-1][1] == "Até logo!"  # não pergunta de novo na mesma semana


def test_low_score_creates_a_task_and_other_text_opens_a_conversation(env):
    client, s, app = env
    ana = agent(client)
    client.put("/api/settings", json={"distribution": {"survey_enabled": True}}, headers=A)
    close(client, attended(client))
    sim(client, "1", phone="556198887777")
    assert s.sent[-1][1] == SORRY
    t = client.get("/api/tasks", headers=ANA).json()["data"]
    assert len(t) == 1 and "nota 1" in t[0]["title"] and t[0]["agent"]["id"] == ana
    ct = client.get(f"/api/contacts/{t[0]['contact']['id']}", headers=A).json()["data"]
    assert any(x["kind"] == "survey" and "nota 1 de 5" in x["body"] for x in ct["timeline"])

    # outro cliente: em vez da nota, um pedido novo
    close(client, attended(client, phone="5561977776666"))
    sim(client, "2 via da conta", phone="5561977776666")
    assert len(client.get("/api/conversations", headers=A).json()["data"]) == 1
    # terceiro: a nota chega depois de 24 horas
    close(client, attended(client, phone="5561966665555"))
    with app.state.Session() as db:
        v = db.scalar(select(Conversation).order_by(Conversation.id.desc()))
        v.survey_sent_at = now() - timedelta(hours=25)
        db.commit()
    sim(client, "5", phone="5561966665555")
    with app.state.Session() as db:
        assert db.scalars(select(Conversation.survey_score).where(Conversation.survey_score == 5)).all() == []


def test_survey_is_not_sent_without_a_person_or_when_not_wanted(env):
    client, s, app = env
    agent(client)
    client.put("/api/settings", json={"distribution": {"survey_enabled": True}}, headers=A)
    sim(client, "quero falar com atendente", phone="556198887777")
    cid = client.get("/api/conversations", headers=A).json()["data"][0]["id"]
    client.post(f"/api/conversations/{cid}/take", headers=ANA)
    n = len(s.sent)
    close(client, cid)  # ninguém respondeu
    assert len(s.sent) == n
    cid = attended(client)
    n = len(s.sent)
    close(client, cid, survey=False)  # o atendente escolheu não perguntar
    assert len(s.sent) == n
    cid = attended(client)
    with app.state.Session() as db:
        db.scalar(select(Contact)).opted_out = True
        db.commit()
    n = len(s.sent)
    close(client, cid)
    assert len(s.sent) == n


def test_month_goals(env):
    client, _s, app = env
    ana = agent(client)
    c = contact(client)
    for value in (300_00, 200_00, None):
        d = client.post("/api/deals", json={"contact_id": c["id"], "title": "Venda", "value_cents": value, "agent_id": ana}, headers=A).json()["data"]
        client.post(f"/api/deals/{d['id']}/move", json={"stage": "ganho"}, headers=A)
    g = client.get("/api/goals", headers=ANA).json()["data"]
    assert g["team"] == {"goal_cents": None, "won_cents": 500_00, "won": 3, "won_without_value": 1, "pct": None} and 1 <= g["days_left"] <= 31
    body = {"team_cents": 2000_00, "agents": {str(ana): 1000_00}}
    assert client.put("/api/goals", json=body, headers=ANA).status_code == 403
    assert client.put("/api/goals", json={"agents": {"999": 1}}, headers=A).status_code == 422
    assert client.put("/api/goals", json={"team_cents": -1}, headers=A).status_code == 422
    g = client.put("/api/goals", json=body, headers=A).json()["data"]
    assert g["team"]["pct"] == 25 and g["agents"][0]["pct"] == 50 and g["agents"][0]["goal_cents"] == 1000_00
    assert client.get("/api/audit", headers=A).json()["data"][0]["action"] == "goals.update"
    # venda do mês passado não conta no mês atual
    with app.state.Session() as db:
        db.scalar(select(Deal).where(Deal.value_cents == 300_00)).closed_at = app.state.crm.sales.month()[1] - timedelta(minutes=1)
        db.commit()
    assert client.get("/api/goals", headers=A).json()["data"]["team"]["won_cents"] == 200_00


def test_ecosystem_file_only_for_who_wrote(env):
    client, _s, app = env
    c = contact(client)
    url = f"/api/contacts/{c['id']}/ecosystem"
    assert client.get(url, headers=A).json() == {"data": None, "reason": "no_phone"}  # número digitado pela equipe não abre dados de ninguém
    sim(client, "oi", phone="556198887777")
    r = client.get(url, headers=A).json()
    assert r["data"]["orders"][0]["code"] == "PED-ABCD1234" and r["data"]["accounts"][0]["first_name"] == "Maria"
    assert client.get(url, headers=H("out-token")).status_code == 403
