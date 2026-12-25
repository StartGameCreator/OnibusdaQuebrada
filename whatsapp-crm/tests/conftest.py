import json
import os

import httpx
import pytest
from fastapi.testclient import TestClient

from wacrm.app import create_app
from wacrm.config import Settings
from wacrm.connectors.simulator import SimulatorConnector
from wacrm.crypto import new_key
from wacrm.db import make_engine
from wacrm.ecosystem import Ecosystem
from wacrm.models import Base

USERS = {
    "admin-token": {"id": 1, "name": "Admin Geral", "email": "admin@exemplo.test", "roles": ["super_admin"]},
    "ana-token": {"id": 2, "name": "Ana Souza", "email": "ana@exemplo.test", "roles": []},
    "bia-token": {"id": 3, "name": "Bia Lima", "email": "bia@exemplo.test", "roles": []},
    "out-token": {"id": 9, "name": "Fulano", "email": "fulano@exemplo.test", "roles": []},
}
LINES = [{"id": 10, "code": "0.110", "name": "Ceilândia / Rodoviária", "company": "Viação Teste", "variants": []},
         {"id": 11, "code": "0.111", "name": "Ceilândia / W3", "company": "Viação Teste", "variants": []}]
LINE10 = {**LINES[0], "notice": "", "variants": [{"direction_label": "Ida", "origin": "Ceilândia", "destination": "Rodoviária",
                                                   "next_departures": ["10:20", "10:40"]}]}
NEWS = [{"slug": "obra-na-br", "title": "Obra muda trânsito na BR"}]
ORDER = {"code": "PED-ABCD1234", "status": "in_production", "status_label": "Em produção", "workshop": "Oficina do Zé",
         "delivery_at": "2026-12-20T13:00:00Z"}


def handler(req: httpx.Request) -> httpx.Response:
    p = req.url.path
    auth = req.headers.get("authorization", "")
    if p.endswith("/me"):
        u = USERS.get(auth.removeprefix("Bearer "))
        return httpx.Response(200, json={"data": u}) if u else httpx.Response(401, json={})
    if p.endswith("/lines"):
        q = req.url.params.get("q", "")
        return httpx.Response(200, json={"data": [l for l in LINES if q in l["code"] or q.lower() in l["name"].lower()]})
    if p.endswith("/lines/10"):
        return httpx.Response(200, json={"data": LINE10})
    if p.endswith("/news/articles"):
        return httpx.Response(200, json={"data": NEWS})
    if p.endswith("/internal/whatsapp/order-status"):
        if auth != "Bearer interno":
            return httpx.Response(401)
        b = json.loads(req.content)
        ok = b["code"] == ORDER["code"] and b["phone"].endswith("998887777")
        return httpx.Response(200, json={"data": ORDER if ok else None})
    if p.endswith("/internal/whatsapp/customer"):
        if auth != "Bearer interno":
            return httpx.Response(401)
        ok = json.loads(req.content)["phone"].endswith("98887777")
        return httpx.Response(200, json={"data": {"accounts": [{"first_name": "Maria"}] if ok else [], "orders": [ORDER] if ok else [], "campaigns": [], "listings": []}})
    return httpx.Response(404)


async def nosleep(_s):
    return None


@pytest.fixture
def env(tmp_path):
    s = Settings()
    s.database_url = os.environ.get("WACRM_TEST_DATABASE_URL") or "sqlite://"
    if not s.database_url.startswith("sqlite"):  # banco só de teste: começa vazio a cada caso
        Base.metadata.drop_all(make_engine(s.database_url))
    s.data_key = new_key()
    s.ecosystem_internal_token = "interno"
    s.typing_simulation = False
    s.media_path = str(tmp_path / "media")
    sim = SimulatorConnector()
    eco = Ecosystem("http://eco.test/api/v1", "interno", transport=httpx.MockTransport(handler))
    app = create_app(s, connector=sim, eco=eco, sleep=nosleep)
    with TestClient(app) as client:
        yield client, sim, app


def H(token: str) -> dict:
    return {"Authorization": f"Bearer {token}"}
