import asyncio
import json

import httpx

from wacrm.bot.gemini import GeminiClassifier
from wacrm.connectors.simulator import SimulatorConnector
from wacrm.services.sender import RateLimited, Sender


def test_gemini_only_classifies_and_is_validated():
    calls = []

    def h(req: httpx.Request):
        calls.append(json.loads(req.content))
        out = {"intent": "onibus", "line_term": "0.110"}
        return httpx.Response(200, json={"candidates": [{"content": {"parts": [{"text": json.dumps(out)}]}}]})

    g = GeminiClassifier("chave-de-teste", "modelo", transport=httpx.MockTransport(h))
    u = asyncio.run(g.classify("o busão que vai pra rodoviária passa que horas", []))
    assert u.intent == "onibus" and u.entities == {"term": "0.110"} and u.source == "ia"
    assert calls[0]["generationConfig"]["responseMimeType"] == "application/json"

    def broken(_req):
        return httpx.Response(500)

    g2 = GeminiClassifier("k", "m", transport=httpx.MockTransport(broken))
    assert asyncio.run(g2.classify("x", [])) is None  # sem IA, as regras seguem valendo


def test_sender_limits_per_minute():
    async def run():
        c = SimulatorConnector()
        await c.start()

        async def nosleep(_s):
            return None

        s = Sender(c, per_minute=3, min_gap=1.5, typing=True, sleep=nosleep)
        for i in range(3):
            await s.send("1@s.whatsapp.net", f"m{i}")
        try:
            await s.send("1@s.whatsapp.net", "excesso")
            return False
        except RateLimited:
            return len(c.sent) == 3

    assert asyncio.run(run())


def test_whatsapp_web_connector_builds_with_installed_neonize(tmp_path):
    """Confere que a integração com o neonize monta (eventos e cliente). NÃO conecta ao WhatsApp."""
    from wacrm.connectors.whatsapp_web import WhatsAppWebConnector

    c = WhatsAppWebConnector(str(tmp_path / "sessao.sqlite3"))
    client = c._build()
    assert client is not None and len(client.event.list_func) >= 5
    j = c._jid("5561998887777@s.whatsapp.net")
    assert j.User == "5561998887777" and j.Server == "s.whatsapp.net"
