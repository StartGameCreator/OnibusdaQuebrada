"""Eventos em tempo real para o painel (WebSocket). Só ids e resumos; o painel busca o resto pela API."""

from __future__ import annotations

import asyncio


class Hub:
    def __init__(self) -> None:
        self._subs: set[asyncio.Queue] = set()

    def subscribe(self) -> asyncio.Queue:
        q: asyncio.Queue = asyncio.Queue(maxsize=200)
        self._subs.add(q)
        return q

    def unsubscribe(self, q: asyncio.Queue) -> None:
        self._subs.discard(q)

    def publish(self, event: str, **data) -> None:
        msg = {"event": event, **data}
        for q in list(self._subs):
            try:
                q.put_nowait(msg)
            except asyncio.QueueFull:  # painel travado: descarta, ele recarrega ao reconectar
                self._subs.discard(q)

    @property
    def listeners(self) -> int:
        return len(self._subs)
