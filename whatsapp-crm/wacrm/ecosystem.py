"""Cliente da API do ecossistema (Laravel). O CRM não lê o banco do ecossistema diretamente."""

from __future__ import annotations

import hashlib
import time

import httpx


class EcosystemError(Exception):
    pass


class Ecosystem:
    def __init__(self, base_url: str, internal_token: str = "", transport: httpx.AsyncBaseTransport | None = None):
        self.base = base_url.rstrip("/")
        self.internal_token = internal_token
        self.http = httpx.AsyncClient(timeout=8.0, transport=transport, headers={"Accept": "application/json"})
        self._me_cache: dict[str, tuple[float, dict | None]] = {}

    async def close(self) -> None:
        await self.http.aclose()

    async def _get(self, path: str, params: dict | None = None, token: str | None = None) -> dict:
        try:
            r = await self.http.get(self.base + path, params=params, headers={"Authorization": f"Bearer {token}"} if token else None)
        except httpx.HTTPError as e:
            raise EcosystemError(f"ecossistema indisponível: {e}") from e
        if r.status_code == 404:
            return {}
        if r.status_code >= 400:
            raise EcosystemError(f"ecossistema respondeu {r.status_code}")
        return r.json()

    async def me(self, token: str) -> dict | None:
        """Valida o token do login Google do ecossistema (Sanctum). Cache curto para não bater a cada requisição."""
        key = hashlib.sha256(token.encode()).hexdigest()
        hit = self._me_cache.get(key)
        if hit and hit[0] > time.monotonic():
            return hit[1]
        try:
            r = await self.http.get(self.base + "/me", headers={"Authorization": f"Bearer {token}"})
        except httpx.HTTPError as e:
            raise EcosystemError("não foi possível validar o login agora") from e
        user = r.json().get("data") if r.status_code == 200 else None
        if r.status_code not in (200, 401, 403):
            raise EcosystemError(f"ecossistema respondeu {r.status_code}")
        if len(self._me_cache) > 500:
            self._me_cache.clear()
        self._me_cache[key] = (time.monotonic() + (60 if user else 10), user)
        return user

    async def lines(self, q: str) -> list[dict]:
        return (await self._get("/lines", {"q": q[:60]})).get("data", [])

    async def line(self, line_id: int) -> dict | None:
        return (await self._get(f"/lines/{int(line_id)}")).get("data")

    async def news(self, q: str | None = None) -> list[dict]:
        params = {"q": q[:80]} if q else None
        return (await self._get("/news/articles", params)).get("data", [])

    async def order_status(self, code: str, phone: str) -> dict | None:
        return await self._internal("order-status", {"code": code, "phone": phone})

    async def customer(self, phone: str) -> dict | None:
        """Pedidos e anúncios das contas com esse telefone. Consultado na hora; o CRM não guarda cópia."""
        return await self._internal("customer", {"phone": phone})

    async def _internal(self, name: str, body: dict) -> dict | None:
        if not self.internal_token:
            raise EcosystemError("ECOSYSTEM_INTERNAL_TOKEN não configurado")
        try:
            r = await self.http.post(f"{self.base}/internal/whatsapp/{name}", json=body,
                                     headers={"Authorization": f"Bearer {self.internal_token}"})
        except httpx.HTTPError as e:
            raise EcosystemError("ecossistema indisponível") from e
        if r.status_code == 422:
            return None
        if r.status_code >= 400:
            raise EcosystemError(f"ecossistema respondeu {r.status_code}")
        return r.json().get("data")
