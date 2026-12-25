"""Envio com ritmo humano para proteger o número: limite por minuto, intervalo mínimo por conversa e "digitando…"."""

from __future__ import annotations

import asyncio
import time
from collections import deque

from wacrm.connectors.base import Connector
from wacrm.media import Media


class RateLimited(Exception):
    pass


class Sender:
    def __init__(self, connector: Connector, per_minute: int, min_gap: float, typing: bool, sleep=asyncio.sleep):
        self.c = connector
        self.per_minute = per_minute
        self.min_gap = min_gap
        self.typing = typing
        self.sleep = sleep
        self._sent: deque[float] = deque()
        self._last: dict[str, float] = {}
        self._locks: dict[str, asyncio.Lock] = {}

    def _lock(self, jid: str) -> asyncio.Lock:
        if jid not in self._locks:
            if len(self._locks) > 2000:
                self._locks = {k: v for k, v in self._locks.items() if v.locked()}
            self._locks[jid] = asyncio.Lock()
        return self._locks[jid]

    def budget(self) -> int:
        now = time.monotonic()
        while self._sent and now - self._sent[0] > 60:
            self._sent.popleft()
        return self.per_minute - len(self._sent)

    async def send(self, jid: str, text: str, media: Media | None = None) -> str:
        """Texto ou arquivo (o texto vira legenda): os dois contam no mesmo limite."""
        async with self._lock(jid):
            if self.budget() <= 0:
                raise RateLimited("Limite de mensagens por minuto atingido para proteger o número. Tente em instantes.")
            gap = self.min_gap - (time.monotonic() - self._last.get(jid, 0))
            if gap > 0:
                await self.sleep(gap)
            if self.typing:
                await self.c.typing(jid, True)
                await self.sleep(min(4.0, 0.6 + len(text) / 60))
            try:
                wa_id = await (self.c.send_media(jid, media, text) if media else self.c.send_text(jid, text))
            finally:
                if self.typing:
                    await self.c.typing(jid, False)
            now = time.monotonic()
            self._sent.append(now)
            self._last[jid] = now
            return wa_id
