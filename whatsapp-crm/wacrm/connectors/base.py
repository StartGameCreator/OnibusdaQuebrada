"""Contrato dos conectores. O CRM só conhece esta interface; trocar de conector não muda o resto."""

from __future__ import annotations

from abc import ABC, abstractmethod
from dataclasses import dataclass
from typing import Awaitable, Callable

from wacrm.media import Media


@dataclass
class Incoming:
    chat_jid: str  # destino para responder (pode ser número@s.whatsapp.net ou um identificador @lid)
    phone: str | None  # só dígitos, quando o WhatsApp informa o número
    push_name: str
    text: str
    kind: str = "text"  # text | image | audio | video | document | sticker | location | other
    wa_id: str | None = None
    from_me: bool = False  # mandada pelo celular do próprio número (fora do CRM)
    is_group: bool = False
    # arquivo da mensagem: baixado depois, para não atrasar a conversa
    fetch: "Fetch | None" = None
    mime: str = ""
    file_name: str = ""
    size: int = 0
    view_once: bool = False  # visualização única: não é guardada, respeita quem mandou


OnMessage = Callable[[Incoming], Awaitable[None]]
OnStatus = Callable[[str], Awaitable[None]]
OnReceipt = Callable[[list[str], str], Awaitable[None]]


Fetch = Callable[[], Awaitable[bytes]]


class SendError(Exception):
    pass


class Connector(ABC):
    name = "base"

    def __init__(self) -> None:
        self.status = "disconnected"  # disconnected | connecting | qr | connected | logged_out | error
        self.qr: str | None = None
        self.me: str | None = None
        self.detail = ""
        self.on_message: OnMessage | None = None
        self.on_status: OnStatus | None = None
        self.on_receipt: OnReceipt | None = None

    async def _set(self, status: str, detail: str = "") -> None:
        self.status = status
        self.detail = detail
        if status != "qr":
            self.qr = None
        if self.on_status:
            await self.on_status(status)

    @abstractmethod
    async def start(self) -> None: ...

    @abstractmethod
    async def stop(self) -> None: ...

    @abstractmethod
    async def logout(self) -> None: ...

    @abstractmethod
    async def send_text(self, chat_jid: str, text: str) -> str:
        """Envia e devolve o id da mensagem no WhatsApp. Lança SendError."""

    @abstractmethod
    async def send_media(self, chat_jid: str, media: Media, caption: str) -> str:
        """Envia foto, áudio, vídeo ou documento. Lança SendError."""

    async def typing(self, chat_jid: str, on: bool) -> None:  # opcional
        return None

    async def mark_read(self, chat_jid: str, wa_ids: list[str]) -> None:  # opcional
        return None

    def info(self) -> dict:
        return {"connector": self.name, "status": self.status, "qr": self.qr, "me": self.me, "detail": self.detail}
