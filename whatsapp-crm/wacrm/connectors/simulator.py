"""Conector de simulação: para desenvolvimento e testes. Não fala com o WhatsApp."""

from __future__ import annotations

import itertools

from wacrm.connectors.base import Connector, Incoming, SendError
from wacrm.media import Media


class SimulatorConnector(Connector):
    name = "simulator"

    def __init__(self) -> None:
        super().__init__()
        self.sent: list[tuple[str, str]] = []
        self.media: list[Media] = []
        self.fail_next = False
        self._ids = itertools.count(1)

    async def start(self) -> None:
        self.me = "simulador"
        await self._set("connected", "Simulador: nenhuma mensagem vai para o WhatsApp de verdade.")

    async def stop(self) -> None:
        await self._set("disconnected")

    async def logout(self) -> None:
        await self._set("logged_out")

    async def send_text(self, chat_jid: str, text: str) -> str:
        if self.status != "connected":
            raise SendError("WhatsApp desconectado")
        if self.fail_next:
            self.fail_next = False
            raise SendError("falha simulada")
        self.sent.append((chat_jid, text))
        return f"SIM-OUT-{next(self._ids)}"

    async def send_media(self, chat_jid: str, media: Media, caption: str) -> str:
        wa_id = await self.send_text(chat_jid, caption or f"[{media.kind}]")
        self.media.append(media)
        return wa_id

    async def inject(self, phone: str, text: str, name: str = "Cliente", wa_id: str | None = None, **extra) -> None:
        """Simula uma mensagem chegando de um número."""
        if self.on_message:
            await self.on_message(Incoming(chat_jid=f"{phone}@s.whatsapp.net", phone=phone, push_name=name, text=text,
                                           wa_id=wa_id or f"SIM-IN-{next(self._ids)}", **extra))
