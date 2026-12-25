from sqlalchemy import select

from tests.conftest import H
from tests.test_flow import sim
from tests.test_sales import agent, contact
from wacrm.models import Contact
from wacrm.services.news import origin_slug, parse_news

A, ANA = H("admin-token"), H("ana-token")
ME = "556198887777"


def people(client, **params):
    return client.get("/api/contacts", params={"news": True, **params}, headers=A).json()


def test_only_the_exact_request_counts():
    for t, origin in (("Quero receber novidades", ""), ("quero receber novidades (grupo-bairro)", "grupo-bairro"), ("Oi, quero receber as novidades!", "")):
        assert parse_news(t, False) == ("join", origin), t
    for t in ("Não quero receber novidades", "não quero mais receber novidades", "sair da lista de novidades", "SAIR DAS NOVIDADES", "quero sair da lista"):
        assert parse_news(t, False) == ("leave", ""), t
    for t in ("oi", "sair", "quero receber", "quero receber novidades do meu pedido", "ele falou quero receber novidades", "vou sair de casa agora", ""):
        assert parse_news(t, False) is None, t
    assert parse_news("Sair", True) == ("leave", "")
    assert origin_slug("Grupo do Bairro São João!") == "grupo-do-bairro-sao"


def test_join_by_link_and_leave_by_message(env):
    client, s, app = env
    app.state.connector.me = "5561999990000"
    d = client.get("/api/news", params={"origin": "Grupo do Bairro"}, headers=A).json()["data"]
    assert d["link"] == "https://wa.me/5561999990000?text=Quero%20receber%20novidades%20%28grupo-do-bairro%29" and d["total"] == 0
    png = client.get("/api/news/qr.png", params={"origin": "Grupo do Bairro"}, headers=A)
    assert png.status_code == 200 and png.content[:4] == b"\x89PNG"

    sim(client, d["text"], phone=ME)
    assert len(s.sent) == 1 and "responda SAIR" in s.sent[0][1]  # uma confirmação, sem menu do robô
    assert client.get("/api/conversations", headers=A).json()["data"] == []  # não ocupa a fila
    r = people(client)
    assert r["meta"]["total"] == 1 and r["data"][0]["news"]["origin"] == "grupo-do-bairro" and r["data"][0]["news"]["since"]
    sim(client, "quero receber novidades", phone=ME)
    assert "já está" in s.sent[-1][1]
    assert client.get("/api/news", headers=A).json()["data"]["origins"] == [{"origin": "grupo-do-bairro", "total": 1}]
    assert "Aceitou novidades em" in client.get("/api/contacts-export", headers=A).text

    sim(client, "SAIR", phone=ME)
    assert "saiu da lista" in s.sent[-1][1] and people(client)["data"] == []
    with app.state.Session() as db:
        c = db.scalar(select(Contact))
        assert c.news_at is None and c.opted_out is False  # sair da lista não desliga o robô
        cid = c.id
    kinds = [x["body"] for x in client.get(f"/api/contacts/{cid}", headers=A).json()["data"]["timeline"] if x["kind"] == "news"]
    assert kinds == ["Saiu da lista de novidades por mensagem", "Aceitou receber novidades por mensagem (link: grupo-do-bairro)"]


def test_request_inside_an_open_conversation_keeps_it_open(env):
    client, s, _app = env
    agent(client)
    sim(client, "quero falar com atendente", phone=ME)
    sim(client, "quero receber novidades", phone=ME)
    assert "entrou na lista" in s.sent[-1][1]
    assert [c["status"] for c in client.get("/api/conversations", headers=A).json()["data"]] != ["closed"]
    assert people(client)["meta"]["total"] == 1


def test_team_can_remove_but_never_add(env):
    client, _s, app = env
    agent(client)
    c = contact(client)
    assert client.patch(f"/api/contacts/{c['id']}", json={"news": {"since": "2026-01-01"}, "news_at": "2026-01-01T00:00:00Z"}, headers=A).json()["data"]["news"] is None
    sim(client, "Quero receber novidades", phone=ME)
    assert people(client)["data"][0]["id"] == c["id"]
    assert client.delete(f"/api/contacts/{c['id']}/news", headers=ANA).status_code == 204
    assert people(client)["data"] == []
    assert client.get("/api/audit", headers=A).json()["data"][0]["action"] == "news.remove"


def test_channel_link_is_checked_and_goes_in_the_confirmation(env):
    client, s, app = env
    agent(client)
    app.state.connector.me = None
    assert client.get("/api/news", headers=A).json()["data"]["link"] is None
    assert client.get("/api/news/qr.png", headers=A).status_code == 409
    url = "https://whatsapp.com/channel/0029Va1234567890abcd"
    assert client.put("/api/news", json={"channel_url": url}, headers=ANA).status_code == 403
    assert client.put("/api/news", json={"channel_url": "https://golpe.test/whatsapp.com/channel/0029Va1234567890"}, headers=A).status_code == 422
    assert client.put("/api/news", json={"channel_url": url}, headers=A).json()["data"]["channel_url"] == url
    sim(client, "Quero receber novidades", phone=ME)
    assert url in s.sent[-1][1]
