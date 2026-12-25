"""API do WhatsApp CRM (FastAPI). Login: o mesmo token do ecossistema (Google), validado no Laravel."""


import asyncio
import contextlib
import io
import logging
import secrets
import time
from dataclasses import dataclass
from datetime import timedelta
from typing import Annotated
from urllib.parse import unquote

from fastapi import Depends, FastAPI, Header, Request, WebSocket, WebSocketDisconnect
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import JSONResponse, Response
from pydantic import BaseModel, Field
from sqlalchemy import func, or_, select

from wacrm import sales_routes
from wacrm.bot.engine import DEFAULT_BOT, BotEngine
from wacrm.bot.gemini import GeminiClassifier
from wacrm.config import Settings
from wacrm.connectors.base import Connector
from wacrm.crypto import Crypto
from wacrm.db import make_engine, make_sessionmaker
from wacrm.ecosystem import Ecosystem, EcosystemError
from wacrm.errors import CrmError
from wacrm.media import INLINE, MAX_BYTES, prepare
from wacrm.models import SOURCES, TASK_KINDS, TOPICS, Agent, AuditLog, Contact, Conversation, Faq, Message, Note, QuickReply, aware, iso, now
from wacrm.phone import normalize, variants
from wacrm.services.crm import DEFAULT_DIST, Crm
from wacrm.services.hub import Hub
from wacrm.services.sender import Sender

log = logging.getLogger("wacrm")


def build_connector(s: Settings) -> Connector:
    if s.connector == "whatsapp_web":
        from wacrm.connectors.whatsapp_web import WhatsAppWebConnector

        return WhatsAppWebConnector(s.session_path)
    from wacrm.connectors.simulator import SimulatorConnector

    return SimulatorConnector()


@dataclass
class Ctx:
    user: dict
    is_admin: bool
    agent: Agent | None

    @property
    def uid(self) -> int:
        return int(self.user["id"])


# ---------------------------------------------------------------------- corpos das requisições
class TextIn(BaseModel):
    text: str = Field(min_length=1, max_length=4000)


class AssignIn(BaseModel):
    agent_id: int


class CloseIn(BaseModel):
    reason: str = Field(default="resolvido", max_length=40)
    survey: bool = True


class FaqIn(BaseModel):
    question: str = Field(min_length=3, max_length=200)
    answer: str = Field(min_length=1, max_length=3000)
    keywords: str = Field(default="", max_length=400)
    topic: str = "geral"
    active: bool = True
    position: int = 0


class QuickIn(BaseModel):
    shortcut: str = Field(min_length=1, max_length=30, pattern=r"^[a-z0-9_-]+$")
    body: str = Field(min_length=1, max_length=2000)


class AgentIn(BaseModel):
    email: str = Field(min_length=5, max_length=190, pattern=r"^[^@\s]+@[^@\s]+\.[^@\s]+$")
    name: str = Field(min_length=2, max_length=120)
    max_open: int = Field(default=8, ge=1, le=50)


class AgentPatch(BaseModel):
    name: str | None = Field(default=None, max_length=120)
    active: bool | None = None
    max_open: int | None = Field(default=None, ge=1, le=50)


class PresenceIn(BaseModel):
    online: bool


class SettingsIn(BaseModel):
    bot: dict | None = None
    distribution: dict | None = None
    sales: dict | None = None


class SimIn(BaseModel):
    phone: str = Field(pattern=r"^\d{10,15}$")
    text: str = Field(min_length=1, max_length=1000)
    name: str = Field(default="Cliente teste", max_length=60)


BOT_KEYS = {"enabled": bool, "ai_enabled": bool, "company_name": str, "welcome": str, "handoff_message": str, "offhours_message": str,
            "hours": dict, "max_misses": int, "marceneiros_url": str}
DIST_KEYS = {"auto_assign": bool, "sign_messages": bool, "bot_idle_close_minutes": int, "closing_message": str, "survey_enabled": bool}


def _clean(data: dict, keys: dict) -> dict:
    out = {}
    for k, t in keys.items():
        if k in data and data[k] is not None:
            v = data[k]
            if not isinstance(v, t) or (t is int and isinstance(v, bool)):
                raise CrmError("validation", f"Campo {k} inválido.")
            if t is str and len(v) > 1000:
                raise CrmError("validation", f"Campo {k} muito longo.")
            out[k] = v
    if "hours" in out:
        for d in ("mon", "tue", "wed", "thu", "fri", "sat", "sun"):
            h = out["hours"].get(d)
            if h is not None and not (isinstance(h, list) and len(h) == 2 and all(isinstance(x, str) and len(x) == 5 for x in h) and h[0] < h[1]):
                raise CrmError("validation", f"Horário de {d} inválido (use [\"08:00\",\"18:00\"] ou null).")
    if "welcome" in out:
        try:
            out["welcome"].format(nome="", empresa="")
        except (KeyError, IndexError, ValueError):
            raise CrmError("validation", "Na saudação use só {nome} e {empresa}.") from None
    if "offhours_message" in out:
        try:
            out["offhours_message"].format(horario="")
        except (KeyError, IndexError, ValueError):
            raise CrmError("validation", "Na mensagem fora do horário use só {horario}.") from None
    return out


def create_app(s: Settings | None = None, connector: Connector | None = None, eco: Ecosystem | None = None,
               gemini: GeminiClassifier | None = None, sleep=asyncio.sleep, start_connector: bool = True) -> FastAPI:
    s = s or Settings.from_env()
    crypto = Crypto(s.data_key)
    Session = make_sessionmaker(make_engine(s.database_url))
    conn = connector or build_connector(s)
    qr_lock = asyncio.Lock()
    eco = eco or Ecosystem(s.ecosystem_api_url, s.ecosystem_internal_token)
    if gemini is None and s.gemini_api_key:
        gemini = GeminiClassifier(s.gemini_api_key, s.gemini_model)
    hub = Hub()
    sender = Sender(conn, s.max_outgoing_per_minute, s.min_seconds_between_messages_same_chat, s.typing_simulation, sleep=sleep)
    crm = Crm(Session, crypto, conn, sender, BotEngine(eco, s, gemini), hub, s)
    tickets: dict[str, tuple[float, int]] = {}

    @contextlib.asynccontextmanager
    async def lifespan(app: FastAPI):
        if start_connector:
            await conn.start()

        crm.sales.migrate_legacy()

        async def loop():
            n = 0
            while True:
                await asyncio.sleep(60)
                n += 1
                try:
                    crm.sales.notify_due()
                    if n % 5 == 0:
                        await crm.housekeeping()
                except Exception:  # noqa: BLE001 — a próxima volta tenta de novo
                    log.exception("falha na rotina de manutenção")

        task = asyncio.create_task(loop())
        yield
        task.cancel()
        with contextlib.suppress(Exception):
            await conn.stop()
        await eco.close()
        if gemini:
            await gemini.close()

    app = FastAPI(title="WhatsApp CRM da Quebrada", version="1.0", lifespan=lifespan, docs_url=None, redoc_url=None)
    app.state.crm, app.state.connector, app.state.Session, app.state.settings = crm, conn, Session, s
    app.add_middleware(CORSMiddleware, allow_origins=list(s.allowed_origins), allow_methods=["*"], allow_headers=["Authorization", "Content-Type", "X-File-Name", "X-Caption", "X-Voice"])

    @app.exception_handler(CrmError)
    async def _crm_err(_r: Request, e: CrmError):
        return JSONResponse({"error": e.code, "message": e.message}, status_code=e.status)

    @app.exception_handler(EcosystemError)
    async def _eco_err(_r: Request, e: EcosystemError):
        return JSONResponse({"error": "ecosystem_unavailable", "message": "Não foi possível validar o login agora. Tente de novo."}, status_code=503)

    # ------------------------------------------------------------------ autenticação
    async def resolve(token: str) -> Ctx:
        user = await eco.me(token)
        if not user:
            raise CrmError("unauthenticated", "Entre com sua conta do ecossistema.", 401)
        is_admin = any(r in s.admin_roles for r in (user.get("roles") or []))
        with Session() as db:
            a = db.scalar(select(Agent).where(Agent.user_id == int(user["id"])))
            email = (user.get("email") or "").strip().lower()
            if not a and email:
                a = db.scalar(select(Agent).where(func.lower(Agent.email) == email, Agent.user_id.is_(None)))
                if a:
                    a.user_id = int(user["id"])
                    crm.audit(db, a.user_id, "agent.linked", f"agent:{a.id}")
            if a:
                a.last_seen_at = now()
            db.commit()
        if a and not a.active:
            a = None
        if not a and not is_admin:
            raise CrmError("forbidden", "Seu acesso ao atendimento não foi liberado. Peça ao administrador.", 403)
        return Ctx(user, is_admin, a)

    async def ctx(authorization: Annotated[str | None, Header()] = None) -> Ctx:
        if not authorization or not authorization.lower().startswith("bearer "):
            raise CrmError("unauthenticated", "Entre com sua conta do ecossistema.", 401)
        return await resolve(authorization[7:].strip())

    C = Annotated[Ctx, Depends(ctx)]

    def admin(c: Ctx) -> None:
        if not c.is_admin:
            raise CrmError("forbidden", "Só o administrador do atendimento pode fazer isso.", 403)

    def agent(c: Ctx) -> Agent:
        if not c.agent:
            raise CrmError("not_agent", "Você precisa estar cadastrado como atendente.", 403)
        return c.agent

    # ------------------------------------------------------------------ rotas
    @app.get("/api/health")
    async def health():
        return {"ok": True, "whatsapp": conn.status}

    @app.get("/api/me")
    async def me(c: C):
        with Session() as db:
            stages = crm.sales.stages(db)
        return {"data": {"user": {"id": c.uid, "name": c.user.get("name"), "email": c.user.get("email")}, "is_admin": c.is_admin,
                         "agent": {"id": c.agent.id, "name": c.agent.name, "online": c.agent.online} if c.agent else None,
                         "max_agents": s.max_agents, "connector": conn.name, "stages": stages, "topics": TOPICS,
                         "sources": SOURCES, "task_kinds": TASK_KINDS}}

    @app.post("/api/presence")
    async def presence(c: C, body: PresenceIn):
        a = agent(c)
        with Session() as db:
            row = db.get(Agent, a.id)
            row.online, row.last_seen_at = body.online, now()
            if body.online:  # quem acabou de entrar pega a fila
                for conv in db.scalars(select(Conversation).where(Conversation.status == "queue").order_by(Conversation.queued_at)).all():
                    if not crm._auto_assign(db, conv):
                        break
            db.commit()
        hub.publish("agents.updated")
        return {"data": {"online": body.online}}

    # conexão com o WhatsApp
    @app.get("/api/connection")
    async def connection(c: C):
        # QR vencido na tela (o WhatsApp desistiu de gerar novos): reinicia sozinho para o painel mostrar um válido
        if c.is_admin and conn.qr_stale() and not qr_lock.locked():
            async with qr_lock:
                log.info("QR code vencido; gerando um novo")
                await conn.stop()
                await conn.start()
        info = conn.info()
        if not c.is_admin:
            info["qr"] = None
        info["sender_budget"] = sender.budget()
        return {"data": info}

    @app.get("/api/connection/qr.svg")
    async def qr_svg(c: C):
        admin(c)
        if not conn.qr:
            raise CrmError("no_qr", "Sem QR code no momento.", 404)
        import segno

        buf = io.BytesIO()
        segno.make_qr(conn.qr, error="l").save(buf, kind="svg", scale=6, border=2)
        return Response(buf.getvalue(), media_type="image/svg+xml", headers={"Cache-Control": "no-store"})

    @app.post("/api/connection/{action}")
    async def connection_action(c: C, action: str):
        admin(c)
        if action not in ("start", "restart", "logout"):
            raise CrmError("not_found", "Ação desconhecida.", 404)
        if action == "logout":
            await conn.logout()
        elif action == "restart":
            await conn.stop()
            await conn.start()
        else:
            await conn.start()
        with Session() as db:
            crm.audit(db, c.uid, f"connection.{action}")
            db.commit()
        return {"data": conn.info()}

    # conversas
    @app.get("/api/conversations")
    async def conversations(c: C, status: str = "open", q: str = "", topic: str = "", page: int = 1):
        with Session() as db:
            st = select(Conversation).join(Contact)
            if status == "open":
                st = st.where(Conversation.status != "closed")
            elif status == "mine":
                st = st.where(Conversation.status == "assigned", Conversation.agent_id == (c.agent.id if c.agent else -1))
            elif status in ("bot", "queue", "assigned", "closed"):
                st = st.where(Conversation.status == status)
            if topic in TOPICS:
                st = st.where(Conversation.topic == topic)
            q = q.strip()
            if q:
                phone = normalize(q)
                conds = [Contact.push_name.ilike(f"%{q}%"), Contact.display_name.ilike(f"%{q}%")]
                if phone:
                    conds.append(Contact.phone_hash.in_([crm.crypto.lookup(v) for v in variants(phone)]))
                st = st.where(or_(*conds))
            total = db.scalar(select(func.count()).select_from(st.subquery()))
            rows = db.scalars(st.order_by(Conversation.last_message_at.desc()).offset((max(1, page) - 1) * 40).limit(40)).all()
            lasts = {}
            if rows:
                ids = [r.id for r in rows]
                sub = select(func.max(Message.id)).where(Message.conversation_id.in_(ids), Message.author != "system").group_by(Message.conversation_id)
                for m in db.scalars(select(Message).where(Message.id.in_(sub))).all():
                    lasts[m.conversation_id] = m
            counts = dict(db.execute(select(Conversation.status, func.count()).where(Conversation.status != "closed").group_by(Conversation.status)).all())
            mine = db.scalar(select(func.count()).select_from(Conversation).where(Conversation.status == "assigned",
                                                                                  Conversation.agent_id == (c.agent.id if c.agent else -1)))
            return {"data": [crm.conv_view(db, r, lasts.get(r.id)) for r in rows],
                    "meta": {"total": total, "page": page, "counts": {**counts, "mine": mine}}}

    @app.get("/api/conversations/{conv_id}")
    async def conversation(c: C, conv_id: int, before: int | None = None):
        with Session() as db:
            conv = crm._get_conv(db, conv_id)
            st = select(Message).where(Message.conversation_id.in_(
                select(Conversation.id).where(Conversation.contact_id == conv.contact_id)))
            if before:
                st = st.where(Message.id < before)
            msgs = list(reversed(db.scalars(st.order_by(Message.id.desc()).limit(150)).all()))
            agents = {a.id: a.name for a in db.scalars(select(Agent)).all()}
            notes = db.scalars(select(Note).where(Note.contact_id == conv.contact_id).order_by(Note.id.desc()).limit(50)).all()
            history = db.scalars(select(Conversation).where(Conversation.contact_id == conv.contact_id).order_by(Conversation.id.desc()).limit(20)).all()
            data = {**crm.conv_view(db, conv), "contact": crm.contact_view(conv.contact),
                    "messages": [crm.msg_view(m, agents) for m in msgs],
                    "notes": [{"id": n.id, "author": n.author_name, "body": crm.crypto.dec(n.body_enc), "at": iso(n.created_at)} for n in notes],
                    "history": [{"id": h.id, "status": h.status, "topic": h.topic, "opened_at": iso(h.opened_at),
                                 "close_reason": h.close_reason} for h in history],
                    "can_reply": bool(c.agent) and not conv.contact.blocked, "can_survey": crm.survey.wanted(db, conv)}
        if c.agent and conv.unread and (conv.agent_id in (None, c.agent.id)):
            await crm.mark_read(conv_id)
        return {"data": data}

    @app.post("/api/conversations/{conv_id}/messages")
    async def reply(c: C, conv_id: int, body: TextIn):
        a = agent(c)
        mid = await crm.send(conv_id, body.text, author="agent", agent=a)
        return JSONResponse({"data": {"id": mid}}, status_code=201)

    @app.post("/api/conversations/{conv_id}/media")
    async def reply_media(c: C, conv_id: int, request: Request):
        """O arquivo vem puro no corpo; nome e legenda, codificados, nos cabeçalhos (não ficam no log de acesso)."""
        a = agent(c)
        with Session() as db:
            crm._get_conv(db, conv_id)
        data = bytearray()
        async for chunk in request.stream():
            data += chunk
            if len(data) > MAX_BYTES:
                raise CrmError("too_big", "Arquivo acima de 16 MB.", 413)
        h = request.headers
        media = await prepare(bytes(data), h.get("content-type", ""), unquote(h.get("x-file-name", "")), h.get("x-voice") == "1")
        mid = await crm.send(conv_id, unquote(h.get("x-caption", ""))[:1000], author="agent", agent=a, media=media)
        return JSONResponse({"data": {"id": mid}}, status_code=201)

    @app.get("/api/messages/{message_id}/media")
    async def message_media(c: C, message_id: int):
        with Session() as db:
            m = db.get(Message, message_id)
            data = await asyncio.to_thread(crm.media_of, m) if m else None
            if data is None:
                raise CrmError("not_found", "Arquivo não disponível.", 404)
            inline = m.media_mime in INLINE
        return Response(data, media_type=m.media_mime if inline else "application/octet-stream", headers={
            "Cache-Control": "private, no-store", "X-Content-Type-Options": "nosniff", "Content-Security-Policy": "sandbox",
            "Content-Disposition": "inline" if inline else "attachment"})

    @app.post("/api/conversations/{conv_id}/take")
    async def take(c: C, conv_id: int):
        a = agent(c)
        with Session() as db:
            conv = crm._get_conv(db, conv_id)
            if conv.status == "assigned" and conv.agent_id not in (None, a.id) and not c.is_admin:
                raise CrmError("taken", "Outro atendente já está com esta conversa. Peça a transferência.", 409)
            crm.assign(db, conv_id, a.id, c.uid)
            db.commit()
        return {"data": {"ok": True}}

    @app.post("/api/conversations/{conv_id}/assign")
    async def assign(c: C, conv_id: int, body: AssignIn):
        with Session() as db:
            conv = crm._get_conv(db, conv_id)
            if not c.is_admin and not (c.agent and conv.agent_id == c.agent.id):
                raise CrmError("forbidden", "Só quem está com a conversa (ou o administrador) pode transferir.", 403)
            crm.assign(db, conv_id, body.agent_id, c.uid)
            db.commit()
        return {"data": {"ok": True}}

    @app.post("/api/conversations/{conv_id}/release")
    async def release(c: C, conv_id: int):
        with Session() as db:
            conv = crm._get_conv(db, conv_id)
            if not c.is_admin and not (c.agent and conv.agent_id == c.agent.id):
                raise CrmError("forbidden", "Só quem está com a conversa pode devolvê-la.", 403)
            crm.release(db, conv_id, c.uid)
            db.commit()
        return {"data": {"ok": True}}

    @app.post("/api/conversations/{conv_id}/close")
    async def close(c: C, conv_id: int, body: CloseIn):
        with Session() as db:
            conv = crm._get_conv(db, conv_id)
            if not c.is_admin and not (c.agent and conv.agent_id in (None, c.agent.id)):
                raise CrmError("forbidden", "Esta conversa está com outro atendente.", 403)
        await crm.close(conv_id, c.uid, body.reason, survey=body.survey)
        return {"data": {"ok": True}}

    @app.post("/api/messages/{message_id}/retry")
    async def retry(c: C, message_id: int):
        await crm.retry(message_id, agent(c))
        return {"data": {"ok": True}}

    # Hoje, contatos, negócios, tarefas e relatório de vendas
    sales_routes.register(app, crm, C, admin, eco)

    # perguntas frequentes e respostas rápidas
    @app.get("/api/faq")
    async def faq_list(c: C):
        with Session() as db:
            return {"data": [{"id": f.id, "question": f.question, "answer": f.answer, "keywords": f.keywords, "topic": f.topic,
                              "active": f.active, "position": f.position} for f in db.scalars(select(Faq).order_by(Faq.position, Faq.id)).all()]}

    @app.post("/api/faq")
    async def faq_create(c: C, body: FaqIn):
        admin(c)
        with Session() as db:
            if body.topic not in TOPICS:
                raise CrmError("validation", "Assunto inválido.")
            f = Faq(**body.model_dump())
            db.add(f)
            crm.audit(db, c.uid, "faq.create", body.question[:60])
            db.commit()
            return JSONResponse({"data": {"id": f.id}}, status_code=201)

    @app.put("/api/faq/{faq_id}")
    async def faq_update(c: C, faq_id: int, body: FaqIn):
        admin(c)
        with Session() as db:
            f = db.get(Faq, faq_id)
            if not f:
                raise CrmError("not_found", "Pergunta não encontrada.", 404)
            for k, v in body.model_dump().items():
                setattr(f, k, v)
            crm.audit(db, c.uid, "faq.update", f"faq:{faq_id}")
            db.commit()
        return {"data": {"ok": True}}

    @app.delete("/api/faq/{faq_id}")
    async def faq_delete(c: C, faq_id: int):
        admin(c)
        with Session() as db:
            f = db.get(Faq, faq_id)
            if f:
                db.delete(f)
                crm.audit(db, c.uid, "faq.delete", f"faq:{faq_id}")
                db.commit()
        return Response(status_code=204)

    @app.get("/api/quick-replies")
    async def quick(c: C):
        with Session() as db:
            return {"data": [{"id": r.id, "shortcut": r.shortcut, "body": r.body} for r in db.scalars(select(QuickReply).order_by(QuickReply.shortcut)).all()]}

    @app.post("/api/quick-replies")
    async def quick_create(c: C, body: QuickIn):
        admin(c)
        with Session() as db:
            if db.scalar(select(QuickReply).where(QuickReply.shortcut == body.shortcut)):
                raise CrmError("duplicate", "Já existe um atalho com esse nome.", 409)
            r = QuickReply(**body.model_dump())
            db.add(r)
            db.commit()
            return JSONResponse({"data": {"id": r.id}}, status_code=201)

    @app.delete("/api/quick-replies/{rid}")
    async def quick_delete(c: C, rid: int):
        admin(c)
        with Session() as db:
            r = db.get(QuickReply, rid)
            if r:
                db.delete(r)
                db.commit()
        return Response(status_code=204)

    # atendentes (até 4)
    def agent_view(db, a: Agent) -> dict:
        return {"id": a.id, "name": a.name, "email": a.email, "linked": a.user_id is not None, "active": a.active, "online": a.online,
                "max_open": a.max_open, "open": crm._open_count(db, a.id), "last_seen_at": iso(a.last_seen_at)}

    @app.get("/api/agents")
    async def agents(c: C):
        with Session() as db:
            return {"data": [agent_view(db, a) for a in db.scalars(select(Agent).order_by(Agent.id)).all()], "meta": {"max": s.max_agents}}

    @app.post("/api/agents")
    async def agent_create(c: C, body: AgentIn):
        admin(c)
        with Session() as db:
            if db.scalar(select(func.count()).select_from(Agent).where(Agent.active.is_(True))) >= s.max_agents:
                raise CrmError("limit", f"Limite de {s.max_agents} atendentes ativos.", 409)
            email = body.email.strip().lower()
            if db.scalar(select(Agent).where(func.lower(Agent.email) == email)):
                raise CrmError("duplicate", "Esse e-mail já é atendente.", 409)
            a = Agent(email=email, name=body.name.strip(), max_open=body.max_open)
            db.add(a)
            crm.audit(db, c.uid, "agent.create", email)
            db.commit()
            return JSONResponse({"data": agent_view(db, a)}, status_code=201)

    @app.patch("/api/agents/{agent_id}")
    async def agent_update(c: C, agent_id: int, body: AgentPatch):
        admin(c)
        with Session() as db:
            a = db.get(Agent, agent_id)
            if not a:
                raise CrmError("not_found", "Atendente não encontrado.", 404)
            if body.active and not a.active and db.scalar(select(func.count()).select_from(Agent).where(Agent.active.is_(True))) >= s.max_agents:
                raise CrmError("limit", f"Limite de {s.max_agents} atendentes ativos.", 409)
            if body.active is False and a.active:
                a.online = False
                for conv in db.scalars(select(Conversation).where(Conversation.agent_id == a.id, Conversation.status == "assigned")).all():
                    conv.status, conv.agent_id, conv.queued_at = "queue", None, now()
            for k in ("name", "active", "max_open"):
                v = getattr(body, k)
                if v is not None:
                    setattr(a, k, v)
            crm.audit(db, c.uid, "agent.update", f"agent:{a.id}", **{k: v for k, v in body.model_dump().items() if v is not None})
            db.commit()
            hub.publish("agents.updated")
            return {"data": agent_view(db, a)}

    # configurações do robô e da distribuição
    @app.get("/api/settings")
    async def settings_get(c: C):
        with Session() as db:
            return {"data": {"bot": crm.setting(db, "bot"), "distribution": crm.setting(db, "distribution"),
                             "sales": crm.sales.cfg(db), "ai_available": gemini is not None,
                             "defaults": {"bot": DEFAULT_BOT, "distribution": DEFAULT_DIST}}}

    @app.put("/api/settings")
    async def settings_put(c: C, body: SettingsIn):
        admin(c)
        with Session() as db:
            if body.bot:
                crm.save_setting(db, "bot", _clean(body.bot, BOT_KEYS))
            if body.distribution:
                d = _clean(body.distribution, DIST_KEYS)
                if "bot_idle_close_minutes" in d and not 10 <= d["bot_idle_close_minutes"] <= 10080:
                    raise CrmError("validation", "Encerramento automático entre 10 minutos e 7 dias.")
                crm.save_setting(db, "distribution", d)
            if body.sales:
                crm.save_setting(db, "sales", crm.sales.clean_settings(db, body.sales))
            crm.audit(db, c.uid, "settings.update", "", sections=[k for k in ("bot", "distribution", "sales") if getattr(body, k)])
            db.commit()
            return {"data": {"bot": crm.setting(db, "bot"), "distribution": crm.setting(db, "distribution"), "sales": crm.sales.cfg(db)}}

    # indicadores
    @app.get("/api/dashboard")
    async def dashboard(c: C, days: int = 7):
        days = max(1, min(90, days))
        since = now() - timedelta(days=days)
        with Session() as db:
            convs = db.scalars(select(Conversation).where(Conversation.opened_at >= since)).all()
            total = len(convs)
            by_topic: dict[str, int] = {}
            first: list[float] = []
            bot_only = 0
            for v in convs:
                by_topic[v.topic] = by_topic.get(v.topic, 0) + 1
                if v.first_response_at and v.queued_at:
                    first.append((aware(v.first_response_at) - aware(v.queued_at)).total_seconds())
                if v.status == "closed" and v.queued_at is None:
                    bot_only += 1
            per_agent = db.execute(select(Agent.name, func.count(Message.id)).join(Message, Message.agent_id == Agent.id)
                                   .where(Message.created_at >= since, Message.author == "agent").group_by(Agent.name)).all()
            intents = db.execute(select(Message.intent, func.count()).where(Message.created_at >= since, Message.intent.not_in(("", "pesquisa")), Message.intent.not_like("novidades:%"))
                                 .group_by(Message.intent)).all()
            open_now = dict(db.execute(select(Conversation.status, func.count()).where(Conversation.status != "closed").group_by(Conversation.status)).all())
            first.sort()
            return {"data": {
                "days": days, "conversations": total, "resolved_by_bot": bot_only,
                "bot_resolution_pct": round(100 * bot_only / total) if total else None,
                "first_response_median_s": first[len(first) // 2] if first else None,
                "by_topic": [{"topic": k, "label": TOPICS.get(k, k), "total": n} for k, n in sorted(by_topic.items(), key=lambda x: -x[1])],
                "agent_messages": [{"agent": a, "total": n} for a, n in per_agent],
                "intents": sorted([{"intent": i, "total": n} for i, n in intents], key=lambda x: -x["total"])[:12],
                "open_now": open_now, "whatsapp": conn.status, "survey": crm.survey.report(db, since),
            }}

    @app.get("/api/audit")
    async def audit(c: C):
        admin(c)
        with Session() as db:
            rows = db.scalars(select(AuditLog).order_by(AuditLog.id.desc()).limit(200)).all()
            return {"data": [{"id": r.id, "user_id": r.user_id, "action": r.action, "target": r.target, "context": r.context,
                              "at": iso(r.created_at)} for r in rows]}

    # simulador (só com o conector de simulação)
    @app.post("/api/simulator/incoming")
    async def simulate(c: C, body: SimIn):
        admin(c)
        if conn.name != "simulator":
            raise CrmError("not_simulator", "O simulador só funciona com WACRM_CONNECTOR=simulator.", 409)
        await conn.inject(body.phone, body.text, body.name)  # type: ignore[attr-defined]
        return {"data": {"sent": [{"to": j.split("@")[0], "text": t} for j, t in conn.sent[-10:]]}}  # type: ignore[attr-defined]

    # tempo real
    @app.post("/api/ws-ticket")
    async def ws_ticket(c: C):
        for k in [k for k, (exp, _) in tickets.items() if exp < time.monotonic()]:
            tickets.pop(k, None)
        t = secrets.token_urlsafe(24)
        tickets[t] = (time.monotonic() + 30, c.uid)
        return {"data": {"ticket": t}}

    @app.websocket("/api/ws")
    async def ws(socket: WebSocket, ticket: str = ""):
        hit = tickets.pop(ticket, None)
        if not hit or hit[0] < time.monotonic():
            await socket.close(code=4401)
            return
        await socket.accept()
        q = hub.subscribe()
        try:
            await socket.send_json({"event": "connection", "status": conn.status})
            while True:
                try:
                    msg = await asyncio.wait_for(q.get(), timeout=25)
                except asyncio.TimeoutError:
                    msg = {"event": "ping"}
                await socket.send_json(msg)
        except (WebSocketDisconnect, RuntimeError):
            pass
        finally:
            hub.unsubscribe(q)

    return app
