"""Conector WhatsApp Web por QR code (não oficial), via neonize (whatsmeow, protocolo multiaparelho).

AVISO: automatizar o WhatsApp fora da API oficial contraria os termos do WhatsApp e o número pode ser bloqueado.
Por isso o CRM limita o ritmo de envio, não tem disparo em massa e só responde a quem escreveu primeiro.
A sessão (chaves do aparelho vinculado) fica em WACRM_SESSION_PATH: trate como segredo, fora do repositório.
"""

from __future__ import annotations

import asyncio
import logging
import os
import time

from wacrm.connectors.base import Connector, Incoming, SendError
from wacrm.media import Media

log = logging.getLogger("wacrm.whatsapp_web")

_KINDS = (("imageMessage", "image"), ("audioMessage", "audio"), ("videoMessage", "video"), ("documentMessage", "document"),
          ("stickerMessage", "sticker"), ("locationMessage", "location"), ("contactMessage", "contact"))


_WRAPPERS = ("ephemeralMessage", "viewOnceMessage", "viewOnceMessageV2", "viewOnceMessageV2Extension", "documentWithCaptionMessage")


def unwrap(msg):
    """Documento com legenda, mensagem temporária e visualização única vêm dentro de outra mensagem."""
    once = False
    for _ in range(4):
        field = next((f for f in _WRAPPERS if msg.HasField(f)), None)
        if not field:
            break
        once = once or field.startswith("viewOnce")
        msg = getattr(msg, field).message
    return msg, once


def _jid_str(j) -> str:
    return f"{j.User}@{j.Server}" if j and j.User else ""


class WhatsAppWebConnector(Connector):
    name = "whatsapp_web"

    def __init__(self, session_path: str) -> None:
        super().__init__()
        self.session_path = session_path
        self.client = None
        self._task: asyncio.Task | None = None

    def _build(self):
        from neonize.aioze.client import NewAClient
        from neonize.aioze.events import (ConnectedEv, DisconnectedEv, LoggedOutEv, MessageEv, PairStatusEv, ReceiptEv)
        from neonize.utils.message import extract_text

        os.makedirs(os.path.dirname(os.path.abspath(self.session_path)), exist_ok=True)
        client = NewAClient(self.session_path)

        async def on_qr(_c, data: bytes):
            self.qr = data.decode() if isinstance(data, (bytes, bytearray)) else str(data)
            self.qr_at = time.monotonic()
            await self._set("qr", "Leia o QR code no celular: WhatsApp Business › Aparelhos conectados › Conectar aparelho.")

        client.event.qr(on_qr)

        @client.event(ConnectedEv)
        async def _connected(_c, _ev):
            try:
                me = await client.get_me()
                self.me = getattr(getattr(me, "JID", None), "User", None) or self.me
            except Exception:  # noqa: BLE001 — informação só de exibição
                pass
            await self._set("connected")

        @client.event(PairStatusEv)
        async def _paired(_c, ev):
            if getattr(ev, "Error", ""):
                await self._set("error", f"Falha ao vincular: {ev.Error}")

        @client.event(DisconnectedEv)
        async def _disc(_c, _ev):
            if client is not self.client:
                return  # aviso atrasado de uma conexão que já foi trocada
            await self._set("connecting", "Conexão caiu; o WhatsApp Web tenta reconectar sozinho.")

        @client.event(LoggedOutEv)
        async def _out(_c, ev):
            if client is not self.client:
                return
            await self._set("logged_out", f"Aparelho desconectado no celular ({ev.Reason}). Gere um novo QR code.")

        @client.event(ReceiptEv)
        async def _receipt(_c, ev):
            t = {0: "delivered", 3: "read", 5: "read"}.get(int(ev.Type))
            if t and self.on_receipt and ev.MessageSource.IsFromMe:
                await self.on_receipt(list(ev.MessageIDs), t)

        @client.event(MessageEv)
        async def _msg(_c, ev):
            src = ev.Info.MessageSource
            if src.IsGroup or src.Chat.Server in ("broadcast", "newsletter") or src.Chat.User == "status":
                return  # grupos, status e canais ficam fora do CRM
            msg, once = unwrap(ev.Message)
            kind, text, part = "text", extract_text(msg) or "", None
            for field, k in _KINDS:
                try:
                    if msg.HasField(field):
                        kind, part = k, getattr(msg, field)
                        break
                except ValueError:
                    continue
            if kind == "text" and not text:
                kind = "other"
            extra = {}
            if kind in ("image", "audio", "video", "document", "sticker"):
                text = text or getattr(part, "caption", "") or ""

                async def fetch(m=msg) -> bytes:
                    return await client.download_any(m) or b""

                extra = {"fetch": fetch, "mime": part.mimetype, "size": int(part.fileLength), "file_name": getattr(part, "fileName", ""),
                         "view_once": once or bool(getattr(part, "viewOnce", False))}
            chat = _jid_str(src.Chat)
            phone = None
            for j in (src.Chat, src.SenderAlt, src.RecipientAlt):
                if j and j.Server == "s.whatsapp.net" and j.User:
                    phone = j.User
                    break
            if self.on_message:
                await self.on_message(Incoming(chat_jid=chat, phone=phone, push_name=ev.Info.Pushname or "", text=text, kind=kind,
                                               wa_id=ev.Info.ID, from_me=bool(src.IsFromMe), **extra))

        return client

    async def start(self) -> None:
        if self._task and not self._task.done() and self.status in ("connecting", "qr", "connected"):
            return
        self._drop()  # desconectado pelo celular: a tarefa antiga continua viva e impediria um QR novo
        await self._set("connecting")
        try:
            self.client = self._build()
            self._task = await self.client.connect()
            self._task.add_done_callback(self._ended)
        except Exception as e:  # noqa: BLE001
            log.exception("falha ao iniciar o WhatsApp Web")
            await self._set("error", f"Não foi possível iniciar: {e}")

    def _ended(self, task: asyncio.Task) -> None:
        if task.cancelled():
            return
        err = task.exception()
        if err:
            log.error("WhatsApp Web parou: %s", err)
            self.status, self.detail = "error", f"Conexão encerrada: {err}"

    async def stop(self) -> None:
        if self.client:
            try:
                await self.client.disconnect()
            except Exception:  # noqa: BLE001
                pass
        self._drop()
        await self._set("disconnected")

    def _drop(self) -> None:
        """Encerra a tarefa do neonize (ela só termina ao ser cancelada). O próximo start() monta um cliente e um QR novos."""
        if self._task and not self._task.done():
            self._task.cancel()
        self._task, self.client = None, None

    async def logout(self) -> None:
        if self.client:
            try:
                await self.client.logout()
            except Exception:  # noqa: BLE001
                pass
        self._drop()
        await self._set("logged_out", "Sessão encerrada. Gere um novo QR code para conectar de novo.")

    def _jid(self, chat_jid: str):
        from neonize.proto.Neonize_pb2 import JID

        user, _, server = chat_jid.partition("@")
        return JID(User=user, Server=server or "s.whatsapp.net", RawAgent=0, Device=0, Integrator=0, IsEmpty=False)

    async def send_text(self, chat_jid: str, text: str) -> str:
        if self.status != "connected" or not self.client:
            raise SendError("WhatsApp desconectado")
        try:
            r = await self.client.send_message(self._jid(chat_jid), text)
            return getattr(r, "ID", "") or ""
        except Exception as e:  # noqa: BLE001
            raise SendError(str(e)[:180]) from e

    async def send_media(self, chat_jid: str, media: Media, caption: str) -> str:
        if self.status != "connected" or not self.client:
            raise SendError("WhatsApp desconectado")
        jid, c = self._jid(chat_jid), self.client
        try:
            if media.kind == "image":
                r = await c.send_image(jid, media.data, caption=caption or None)
            elif media.kind == "video":
                r = await c.send_video(jid, media.data, caption=caption or None)
            elif media.kind == "audio":
                m = await c.build_audio_message(media.data, ptt=media.voice)
                m.audioMessage.mimetype = "audio/ogg; codecs=opus"
                r = await c.send_message(jid, m)
            else:
                r = await c.send_document(jid, media.data, caption=caption or None, filename=media.name, title=media.name, mimetype=media.mime)
            return getattr(r, "ID", "") or ""
        except Exception as e:  # noqa: BLE001
            raise SendError(str(e)[:180]) from e

    async def typing(self, chat_jid: str, on: bool) -> None:
        if self.status != "connected" or not self.client:
            return
        from neonize.utils.enum import ChatPresence, ChatPresenceMedia

        try:
            await self.client.send_chat_presence(self._jid(chat_jid), ChatPresence.CHAT_PRESENCE_COMPOSING if on else ChatPresence.CHAT_PRESENCE_PAUSED,
                                                 ChatPresenceMedia.CHAT_PRESENCE_MEDIA_TEXT)
        except Exception:  # noqa: BLE001 — "digitando" é cosmético
            pass

    async def mark_read(self, chat_jid: str, wa_ids: list[str]) -> None:
        if self.status != "connected" or not self.client or not wa_ids:
            return
        from neonize.utils.enum import ReceiptType

        try:
            j = self._jid(chat_jid)
            await self.client.mark_read(*wa_ids, chat=j, sender=j, receipt=ReceiptType.READ)
        except Exception:  # noqa: BLE001
            pass
