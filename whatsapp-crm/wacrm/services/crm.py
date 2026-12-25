"""Núcleo do CRM: entrada de mensagens, robô, fila, distribuição entre até 4 atendentes, envio e encerramento."""

from __future__ import annotations

import asyncio
import logging
import os
from datetime import datetime, timedelta, timezone

from sqlalchemy import func, select
from sqlalchemy.orm import Session, sessionmaker

from wacrm.bot.engine import DEFAULT_BOT, BotEngine, hours_text, is_open
from wacrm.connectors.base import Connector, Incoming, SendError
from wacrm.crypto import Crypto
from wacrm.media import MAX_BYTES, Media, MediaStore, clean_mime, clean_name, label
from wacrm.models import SOURCES, TOPICS, Agent, AuditLog, Contact, Conversation, Faq, Message, Setting, aware as _aware, iso, now
from wacrm.phone import variants
from wacrm.errors import CrmError
from wacrm.services.hub import Hub
from wacrm.services.news import DEFAULT_NEWS, News, parse_news
from wacrm.services.sales import DEFAULT_SALES, Sales
from wacrm.services.sender import RateLimited, Sender
from wacrm.services.survey import QUESTION, Survey, parse_score

log = logging.getLogger("wacrm.crm")

QUEUE_REASONS = {"humano": "o cliente pediu uma pessoa", "optout": "o cliente saiu das respostas automáticas", "midia": "o cliente mandou arquivo",
                 "unknown": "o robô não entendeu", "anunciar": "quer anunciar", "marceneiros_orcamento": "quer orçamento de móveis",
                 "marceneiros_pedido": "dúvida sobre pedido", "onibus": "dúvida sobre ônibus"}
DEFAULT_DIST = {"auto_assign": True, "sign_messages": True, "bot_idle_close_minutes": 120, "closing_message": "", "survey_enabled": False}


class Crm:
    def __init__(self, Session: sessionmaker[Session], crypto: Crypto, connector: Connector, sender: Sender, engine: BotEngine,
                 hub: Hub, settings):
        self.Session = Session
        self.crypto = crypto
        self.c = connector
        self.sender = sender
        self.bot = engine
        self.hub = hub
        self.s = settings
        self.sales = Sales(self)
        self.survey = Survey(self)
        self.news = News(self)
        self.media = MediaStore(settings.media_path or os.path.join(os.path.dirname(os.path.abspath(settings.session_path)), "media"), crypto)
        self._tasks: set[asyncio.Task] = set()
        connector.on_message = self.handle_incoming
        connector.on_status = self._on_status
        connector.on_receipt = self._on_receipt

    # ------------------------------------------------------------------ configuração
    def setting(self, db: Session, key: str) -> dict:
        base = {"bot": DEFAULT_BOT, "distribution": DEFAULT_DIST, "sales": DEFAULT_SALES, "news": DEFAULT_NEWS}.get(key, {})
        row = db.get(Setting, key)
        return {**base, **(row.value if row else {})}

    def save_setting(self, db: Session, key: str, value: dict) -> dict:
        row = db.get(Setting, key)
        if row:
            row.value = {**(row.value or {}), **value}
        else:
            db.add(Setting(key=key, value=value))
        db.flush()
        return self.setting(db, key)

    def audit(self, db: Session, user_id: int | None, action: str, target: str = "", **ctx) -> None:
        db.add(AuditLog(user_id=user_id, action=action, target=target, context=ctx))

    def faqs(self, db: Session) -> list[dict]:
        rows = db.scalars(select(Faq).where(Faq.active.is_(True)).order_by(Faq.position, Faq.id)).all()
        return [{"id": f.id, "question": f.question, "answer": f.answer, "keywords": f.keywords, "topic": f.topic} for f in rows]

    # ------------------------------------------------------------------ conexão
    async def _on_status(self, status: str) -> None:
        self.hub.publish("connection", status=status)

    async def _on_receipt(self, wa_ids: list[str], status: str) -> None:
        with self.Session() as db:
            rows = db.scalars(select(Message).where(Message.wa_id.in_(wa_ids))).all()
            for m in rows:
                if m.status in ("sent", "delivered", "pending") or (status == "read" and m.status != "read"):
                    m.status = status
            db.commit()
            for cid in {m.conversation_id for m in rows}:
                self.hub.publish("message.status", conversation_id=cid)

    # ------------------------------------------------------------------ contatos
    def _contact(self, db: Session, inc: Incoming) -> Contact:
        h = self.crypto.lookup(inc.chat_jid)
        c = db.scalar(select(Contact).where(Contact.jid_hash == h))
        if not c and inc.phone:
            # mesmo número com outro endereço do WhatsApp (@lid, sem o 9) ou cadastrado à mão antes de escrever
            c = self.find_by_phone(db, inc.phone)
            if c:
                c.jid_hash, c.jid_enc = h, self.crypto.enc(inc.chat_jid)
                c.phone_enc, c.phone_hash = self.crypto.enc(inc.phone), self.crypto.lookup(inc.phone)
        if not c:
            c = Contact(jid_hash=h, jid_enc=self.crypto.enc(inc.chat_jid), push_name=(inc.push_name or "")[:120], tags=[], source="whatsapp")
            db.add(c)
        if inc.push_name and not inc.from_me:
            c.push_name = inc.push_name[:120]
        if inc.phone and not c.phone_enc:
            c.phone_enc = self.crypto.enc(inc.phone)
            c.phone_hash = self.crypto.lookup(inc.phone)
        db.flush()
        return c

    def find_by_phone(self, db: Session, phone: str) -> Contact | None:
        return db.scalar(select(Contact).where(Contact.phone_hash.in_([self.crypto.lookup(v) for v in variants(phone)])).order_by(Contact.id))

    def jid(self, c: Contact) -> str:
        return self.crypto.dec(c.jid_enc) or ""

    def phone(self, c: Contact) -> str | None:
        return self.crypto.dec(c.phone_enc)

    def _open_conv(self, db: Session, c: Contact) -> Conversation | None:
        return db.scalar(select(Conversation).where(Conversation.contact_id == c.id, Conversation.status != "closed")
                         .order_by(Conversation.id.desc()))

    # ------------------------------------------------------------------ entrada
    async def handle_incoming(self, inc: Incoming) -> None:
        if inc.is_group:
            return
        with self.Session() as db:
            if inc.wa_id and db.scalar(select(Message.id).where(Message.wa_id == inc.wa_id)):
                return  # repetida (o WhatsApp reenvia em reconexões)
            c = self._contact(db, inc)
            conv = self._open_conv(db, c)
            if inc.from_me:
                # Alguém respondeu pelo celular: registra e tira o robô da conversa
                if not conv:
                    db.commit()
                    return
                db.add(Message(conversation_id=conv.id, direction="out", author="phone", body_enc=self.crypto.enc(inc.text or label(inc.kind)),
                               kind=inc.kind, wa_id=inc.wa_id, status="sent", **self._media_fields(inc)))
                if conv.status == "bot":
                    conv.status, conv.queued_at = "queue", now()
                conv.last_message_at = now()
                db.commit()
                self.hub.publish("conversation.updated", conversation_id=conv.id)
                self._fetch_later(inc)
                return
            if conv is None and not c.blocked and await self._survey_answer(db, c, inc):
                return
            bot = self.setting(db, "bot")
            is_new = conv is None
            if is_new:
                status = "bot" if bot.get("enabled") and not c.opted_out and not c.blocked else "queue"
                conv = Conversation(contact_id=c.id, status=status, topic=c.topic or "geral", bot_state={},
                                    queued_at=None if status == "bot" else now())
                db.add(conv)
                db.flush()
            body = inc.text or label(inc.kind)
            msg = Message(conversation_id=conv.id, direction="in", author="contact", body_enc=self.crypto.enc(body), kind=inc.kind,
                          wa_id=inc.wa_id, status="received", **self._media_fields(inc))
            db.add(msg)
            conv.unread += 1
            conv.last_message_at = c.last_message_at = now()
            db.commit()
            conv_id, status, blocked = conv.id, conv.status, c.blocked
            news = None if blocked or inc.kind != "text" else parse_news(inc.text or "", c.news_at is not None)
            if news:
                reply = self.news.apply(db, c, *news)
                msg.intent = f"novidades:{news[0]}"
                db.commit()
                self.hub.publish("contact.updated", contact_id=c.id)
            self.hub.publish("message.new", conversation_id=conv_id, direction="in")

        if blocked:
            return
        if news:
            await self.send(conv_id, reply, author="bot")
            if is_new:  # só veio pelo link: não ocupa a fila nem as conversas abertas
                await self.close(conv_id, None, "novidades", send_message=False)
            return
        self._fetch_later(inc)
        if status == "bot":
            await self._bot_turn(conv_id, inc, msg.id, is_new)
        elif status == "queue":
            with self.Session() as db:
                conv = db.get(Conversation, conv_id)
                self._auto_assign(db, conv)
                db.commit()
                if is_new:
                    await self._offhours_notice(conv_id)

    async def _survey_answer(self, db: Session, c: Contact, inc: Incoming) -> bool:
        """Nota da pesquisa fica na conversa encerrada; qualquer outra mensagem abre conversa nova, como sempre."""
        score = parse_score(inc.text or "") if inc.kind == "text" else None
        conv = self.survey.pending(db, c) if score else None
        if not conv:
            return False
        db.add(Message(conversation_id=conv.id, direction="in", author="contact", body_enc=self.crypto.enc(inc.text), kind="text",
                       wa_id=inc.wa_id, status="received", intent="pesquisa"))
        reply = self.survey.record(db, conv, score)
        conv.last_message_at = c.last_message_at = now()
        cid, contact_id = conv.id, c.id
        db.commit()
        self.hub.publish("message.new", conversation_id=cid, direction="out")  # "out": atualiza a tela sem tocar aviso de mensagem nova
        self.hub.publish("contact.updated", contact_id=contact_id)
        if score <= 2:
            self.hub.publish("task.updated", contact_id=contact_id)
        await self.send(cid, reply, author="bot")
        return True

    # ------------------------------------------------------------------ arquivos
    def _media_fields(self, inc: Incoming) -> dict:
        if not inc.fetch:
            return {}
        state = "once" if inc.view_once else "too_big" if inc.size > MAX_BYTES else "pending"
        name = clean_name(inc.file_name)
        return {"media_state": state, "media_mime": clean_mime(inc.mime)[:120], "media_size": min(inc.size, 2**31 - 1),
                "media_name_enc": self.crypto.enc(name) if name else None}

    def _fetch_later(self, inc: Incoming) -> None:
        if inc.fetch and inc.wa_id and not inc.view_once and inc.size <= MAX_BYTES:
            t = asyncio.create_task(self._fetch(inc))
            self._tasks.add(t)
            t.add_done_callback(self._tasks.discard)

    async def _fetch(self, inc: Incoming) -> None:
        key, size = None, 0
        try:
            data = await asyncio.wait_for(inc.fetch(), 120)
            size = len(data)
            if 0 < size <= MAX_BYTES:
                key = await asyncio.to_thread(self.media.save, data)
        except Exception as e:  # noqa: BLE001 — a mensagem continua no CRM; o arquivo ainda existe no celular
            log.warning("arquivo não baixado: %s", type(e).__name__)
        with self.Session() as db:
            m = db.scalar(select(Message).where(Message.wa_id == inc.wa_id))
            if not m:  # o contato foi apagado enquanto baixava
                if key:
                    self.media.delete(key)
                return
            m.media_state, m.media_key, m.media_size = ("ready", key, size) if key else ("failed", None, m.media_size)
            cid = m.conversation_id
            db.commit()
        self.hub.publish("message.status", conversation_id=cid)

    def media_of(self, m: Message) -> bytes | None:
        return self.media.load(m.media_key) if m.media_key else None

    async def _bot_turn(self, conv_id: int, inc: Incoming, msg_id: int, is_new: bool) -> None:
        with self.Session() as db:
            conv = db.get(Conversation, conv_id)
            c = conv.contact
            bot = self.setting(db, "bot")
            faqs = self.faqs(db)
            state = {**(conv.bot_state or {}), "opted_out": c.opted_out}
            name = c.display_name or c.push_name
        d = await self.bot.decide(inc.text or "", name=name, phone=inc.phone or self.phone(c), state=state, faqs=faqs, bot=bot, kind=inc.kind)
        if is_new and d.intent == "unknown" and not d.handoff:
            d.replies, d.state = [self.bot.welcome(name, bot)], {}
        with self.Session() as db:
            conv = db.get(Conversation, conv_id)
            c = conv.contact
            db.get(Message, msg_id).intent = f"{d.source}:{d.intent}"[:30]
            if d.handoff:
                self.sales.lead_from_intent(db, c, d.intent)
            conv.bot_state = d.state
            if d.topic:
                conv.topic = c.topic = d.topic
            if d.opt_out is not None:
                c.opted_out = d.opt_out
            db.commit()
        for r in d.replies:
            await self.send(conv_id, r, author="bot")
        if d.opt_out:
            await self.to_queue(conv_id, reason="optout", notify=False)
        elif d.handoff:
            await self.to_queue(conv_id, reason=d.intent, notify=True)

    async def _offhours_notice(self, conv_id: int) -> None:
        with self.Session() as db:
            bot = self.setting(db, "bot")
        if not is_open(bot.get("hours") or {}, self.s.timezone):
            await self.send(conv_id, bot["offhours_message"].format(horario=hours_text(bot.get("hours") or {})), author="bot")

    # ------------------------------------------------------------------ fila e distribuição
    async def to_queue(self, conv_id: int, reason: str = "", notify: bool = True) -> None:
        with self.Session() as db:
            conv = db.get(Conversation, conv_id)
            if conv.status in ("queue", "assigned"):
                return
            conv.status, conv.queued_at, conv.bot_state = "queue", now(), {}
            db.add(Message(conversation_id=conv.id, direction="out", author="system", body_enc=self.crypto.enc(
                f"Robô passou para a fila ({QUEUE_REASONS.get(reason, 'pedido do cliente')})."), status="sent"))
            bot = self.setting(db, "bot")
            opened = is_open(bot.get("hours") or {}, self.s.timezone)
            assigned = self._auto_assign(db, conv)
            db.commit()
            self.hub.publish("conversation.updated", conversation_id=conv_id)
        if notify:
            text = bot["handoff_message"] if opened else bot["offhours_message"].format(horario=hours_text(bot.get("hours") or {}))
            if assigned and opened:
                text = f"{bot['handoff_message']}\nQuem vai te atender: {assigned}."
            await self.send(conv_id, text, author="bot")

    def _open_count(self, db: Session, agent_id: int) -> int:
        return db.scalar(select(func.count()).select_from(Conversation).where(Conversation.agent_id == agent_id,
                                                                               Conversation.status == "assigned")) or 0

    def _auto_assign(self, db: Session, conv: Conversation) -> str | None:
        if conv.status != "queue" or not self.setting(db, "distribution").get("auto_assign"):
            return None
        best = None
        for a in db.scalars(select(Agent).where(Agent.active.is_(True), Agent.online.is_(True))).all():
            n = self._open_count(db, a.id)
            if n >= a.max_open:
                continue
            key = (n, _aware(a.last_seen_at) or datetime.min.replace(tzinfo=timezone.utc))
            if best is None or key < best[0]:
                best = (key, a)
        if not best:
            return None
        self._assign(db, conv, best[1], None, auto=True)
        return best[1].name.split(" ")[0]

    def _assign(self, db: Session, conv: Conversation, agent: Agent, by_user: int | None, auto: bool = False) -> None:
        prev = conv.agent
        conv.status, conv.agent_id, conv.bot_state = "assigned", agent.id, {}
        txt = (f"Transferida de {prev.name} para {agent.name}." if prev and prev.id != agent.id else
               f"Atribuída a {agent.name}{' automaticamente' if auto else ''}.")
        db.add(Message(conversation_id=conv.id, direction="out", author="system", body_enc=self.crypto.enc(txt), status="sent"))
        self.sales.adopt(db, conv.contact_id, agent)
        self.audit(db, by_user, "conversation.assign", f"conversation:{conv.id}", agent_id=agent.id, auto=auto)
        db.flush()
        self.hub.publish("conversation.assigned", conversation_id=conv.id, agent_id=agent.id)

    def assign(self, db: Session, conv_id: int, agent_id: int, by_user: int) -> Conversation:
        conv = self._get_conv(db, conv_id)
        agent = db.get(Agent, agent_id)
        if not agent or not agent.active:
            raise CrmError("agent_invalid", "Atendente inválido ou inativo.")
        if conv.status == "closed":
            raise CrmError("closed", "A conversa está encerrada.", 409)
        self._assign(db, conv, agent, by_user)
        return conv

    def release(self, db: Session, conv_id: int, by_user: int) -> Conversation:
        conv = self._get_conv(db, conv_id)
        if conv.status != "assigned":
            raise CrmError("not_assigned", "A conversa não está com nenhum atendente.", 409)
        conv.status, conv.agent_id, conv.queued_at = "queue", None, now()
        db.add(Message(conversation_id=conv.id, direction="out", author="system", body_enc=self.crypto.enc("Devolvida para a fila."), status="sent"))
        self.audit(db, by_user, "conversation.release", f"conversation:{conv.id}")
        self.hub.publish("conversation.updated", conversation_id=conv.id)
        return conv

    async def close(self, conv_id: int, by_user: int | None, reason: str = "resolvido", send_message: bool = True, survey: bool = True) -> None:
        with self.Session() as db:
            conv = self._get_conv(db, conv_id)
            if conv.status == "closed":
                return
            ask = survey and send_message and reason != "inactive" and self.survey.wanted(db, conv)
            text = "\n\n".join(x for x in (self.setting(db, "distribution").get("closing_message"), QUESTION if ask else "") if x)
        asked = False
        if send_message and text and reason != "inactive":
            try:
                mid = await self.send(conv_id, text, author="bot")
                with self.Session() as db:
                    asked = ask and db.get(Message, mid).status != "failed"
            except CrmError:
                pass
        with self.Session() as db:
            conv = db.get(Conversation, conv_id)
            conv.status, conv.closed_at, conv.close_reason, conv.unread = "closed", now(), reason[:40], 0
            if asked:
                conv.survey_sent_at = now()
            db.add(Message(conversation_id=conv.id, direction="out", author="system", body_enc=self.crypto.enc(f"Conversa encerrada ({reason})."), status="sent"))
            self.audit(db, by_user, "conversation.close", f"conversation:{conv.id}", reason=reason)
            db.commit()
        self.hub.publish("conversation.updated", conversation_id=conv_id)

    def _get_conv(self, db: Session, conv_id: int) -> Conversation:
        conv = db.get(Conversation, conv_id)
        if not conv:
            raise CrmError("not_found", "Conversa não encontrada.", 404)
        return conv

    # ------------------------------------------------------------------ envio
    async def send(self, conv_id: int, text: str, author: str = "agent", agent: Agent | None = None, media: Media | None = None) -> int:
        text = (text or "").strip()
        if not text and not media:
            raise CrmError("empty", "Mensagem vazia.")
        if len(text) > 4000:
            raise CrmError("too_long", "Mensagem acima de 4.000 caracteres.")
        with self.Session() as db:
            conv = self._get_conv(db, conv_id)
            c = conv.contact
            if c.blocked:
                raise CrmError("blocked", "Contato bloqueado no CRM.", 409)
            out = text
            if author == "agent":
                if agent is None:
                    raise CrmError("agent_required", "Só atendentes enviam mensagens.", 403)
                if conv.status == "closed":
                    # reabre: o cliente já conversou com a gente antes (o CRM não inicia conversas novas)
                    conv = Conversation(contact_id=c.id, status="assigned", agent_id=agent.id, topic=c.topic, bot_state={}, queued_at=now())
                    db.add(conv)
                    db.flush()
                elif conv.status != "assigned" or conv.agent_id != agent.id:
                    self._assign(db, conv, agent, agent.user_id)
                if text and self.setting(db, "distribution").get("sign_messages"):
                    out = f"*{agent.name.split(' ')[0]}:*\n{text}"
                if conv.first_response_at is None:
                    conv.first_response_at = now()
            m = Message(conversation_id=conv.id, direction="out", author=author, agent_id=agent.id if agent else None,
                        body_enc=self.crypto.enc(out or label(media.kind)), status="pending", kind=media.kind if media else "text")
            if media:
                m.media_state, m.media_key = "ready", self.media.save(media.data)
                m.media_mime, m.media_size, m.media_name_enc = media.mime, len(media.data), self.crypto.enc(media.name)
            db.add(m)
            conv.last_message_at = now()
            db.commit()
            mid, jid, cid = m.id, self.jid(c), conv.id
        self.hub.publish("message.new", conversation_id=cid, direction="out")
        try:
            wa_id = await self.sender.send(jid, out, media)
            status, err = "sent", ""
        except (SendError, RateLimited) as e:
            wa_id, status, err = None, "failed", str(e)[:200]
        with self.Session() as db:
            m = db.get(Message, mid)
            m.wa_id, m.status, m.error = wa_id or None, status, err
            db.commit()
        self.hub.publish("message.status", conversation_id=cid)
        if status == "failed" and author == "agent":
            raise CrmError("send_failed", f"Não enviada: {err}", 502)
        return mid

    async def retry(self, message_id: int, agent: Agent) -> None:
        with self.Session() as db:
            m = db.get(Message, message_id)
            if not m or m.status != "failed" or m.direction != "out":
                raise CrmError("not_retryable", "Só mensagens com falha podem ser reenviadas.", 409)
            conv = db.get(Conversation, m.conversation_id)
            jid, body, cid = self.jid(conv.contact), self.crypto.dec(m.body_enc) or "", conv.id
            media = None
            if m.media_key:
                data = self.media_of(m)
                if data is None:
                    raise CrmError("media_missing", "O arquivo não está mais no servidor. Envie de novo.", 409)
                name = self.crypto.dec(m.media_name_enc) or ""
                media = Media(m.kind, data, m.media_mime or "", name, voice=m.kind == "audio")
                body = "" if body == label(m.kind) else body
            m.status = "pending"
            db.commit()
        try:
            wa_id, status, err = await self.sender.send(jid, body, media), "sent", ""
        except (SendError, RateLimited) as e:
            wa_id, status, err = None, "failed", str(e)[:200]
        with self.Session() as db:
            m = db.get(Message, message_id)
            m.wa_id, m.status, m.error = wa_id, status, err
            self.audit(db, agent.user_id, "message.retry", f"message:{message_id}", ok=status == "sent")
            db.commit()
        self.hub.publish("message.status", conversation_id=cid)

    async def mark_read(self, conv_id: int) -> None:
        with self.Session() as db:
            conv = self._get_conv(db, conv_id)
            if not conv.unread:
                return
            ids = [w for w in db.scalars(select(Message.wa_id).where(Message.conversation_id == conv_id, Message.direction == "in",
                                                                     Message.wa_id.is_not(None)).order_by(Message.id.desc()).limit(conv.unread)).all() if w]
            conv.unread = 0
            jid = self.jid(conv.contact)
            db.commit()
        await self.c.mark_read(jid, ids)
        self.hub.publish("conversation.read", conversation_id=conv_id)

    # ------------------------------------------------------------------ manutenção
    async def housekeeping(self) -> int:
        """Encerra conversas paradas com o robô (sem mandar mensagem)."""
        with self.Session() as db:
            mins = int(self.setting(db, "distribution").get("bot_idle_close_minutes") or 120)
            limit = now() - timedelta(minutes=mins)
            ids = db.scalars(select(Conversation.id).where(Conversation.status == "bot", Conversation.last_message_at < limit)).all()
        for i in ids:
            await self.close(i, None, "inactive", send_message=False)
        return len(ids)

    # ------------------------------------------------------------------ leitura para o painel
    def conv_view(self, db: Session, conv: Conversation, last: Message | None = None) -> dict:
        c = conv.contact
        return {
            "id": conv.id, "status": conv.status, "topic": conv.topic, "topic_label": TOPICS.get(conv.topic, conv.topic),
            "agent": {"id": conv.agent.id, "name": conv.agent.name} if conv.agent else None, "unread": conv.unread,
            "opened_at": iso(conv.opened_at), "last_message_at": iso(conv.last_message_at),
            "queued_at": iso(conv.queued_at), "closed_at": iso(conv.closed_at), "close_reason": conv.close_reason, "survey_score": conv.survey_score,
            "contact": self.contact_view(c, full=False),
            "last": {"body": (self.crypto.dec(last.body_enc) or "")[:140], "direction": last.direction, "author": last.author} if last else None,
        }

    def contact_view(self, c: Contact, full: bool = True) -> dict:
        phone = self.phone(c)
        v = {"id": c.id, "name": c.display_name or c.push_name or "Sem nome", "push_name": c.push_name, "display_name": c.display_name,
             "phone": phone, "topic": c.topic, "tags": c.tags or [], "company": c.company or "", "city": c.city or "",
             "source": c.source or "", "source_label": SOURCES.get(c.source or "", ""), "owner_id": c.owner_id,
             "opted_out": c.opted_out, "blocked": c.blocked, "news": self.news.view(c)}
        if full:
            v["created_at"] = iso(c.created_at)
            v["email"] = self.crypto.dec(c.email_enc) or ""
            v["wrote"] = c.last_message_at is not None  # só dá para responder quem já escreveu
        return v

    def msg_view(self, m: Message, agents: dict[int, str]) -> dict:
        body = self.crypto.dec(m.body_enc) or ""
        return {"id": m.id, "direction": m.direction, "author": m.author, "agent": agents.get(m.agent_id) if m.agent_id else None,
                "body": "" if m.media_state and body == label(m.kind) else body, "kind": m.kind,
                "media": {"state": m.media_state, "mime": m.media_mime, "name": self.crypto.dec(m.media_name_enc) or "", "size": m.media_size}
                if m.media_state else None, "status": m.status, "error": m.error, "intent": m.intent,
                "at": iso(m.created_at)}
