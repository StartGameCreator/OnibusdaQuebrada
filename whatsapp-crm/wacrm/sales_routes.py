"""Rotas de vendas do CRM: Hoje, contatos, negócios, tarefas e relatório. O acesso é o mesmo das conversas (app.py)."""

# Sem "from __future__ import annotations": o FastAPI precisa ler o tipo C, criado dentro da função.
import io
from datetime import date, datetime, timedelta
from typing import Annotated

from fastapi import FastAPI
from fastapi.responses import JSONResponse, Response
from pydantic import BaseModel, Field
from sqlalchemy import func, or_, select

from wacrm.ecosystem import Ecosystem, EcosystemError
from wacrm.errors import CrmError
from wacrm.models import SOURCES, TOPICS, Agent, Contact, Conversation, Deal, Faq, Message, Note, Task, iso, now
from wacrm.phone import normalize, variants
from wacrm.services.crm import Crm
from wacrm.services.news import origin_slug
from wacrm.services.sales import GOALS_KEY, MAX_CENTS

Cents = Annotated[int | None, Field(ge=0, le=MAX_CENTS)]
EMAIL = r"^$|^[^@\s]+@[^@\s]+\.[^@\s]+$"


class ContactIn(BaseModel):
    display_name: str | None = Field(default=None, max_length=120)
    tags: list[str] | None = None
    blocked: bool | None = None
    opted_out: bool | None = None
    email: str | None = Field(default=None, max_length=190, pattern=EMAIL)
    company: str | None = Field(default=None, max_length=120)
    city: str | None = Field(default=None, max_length=120)
    source: str | None = None
    topic: str | None = None
    owner_id: int | None = None


class ContactNew(ContactIn):
    display_name: str = Field(min_length=2, max_length=120)
    phone: str = Field(min_length=10, max_length=25)


class NoteIn(BaseModel):
    body: str = Field(min_length=1, max_length=2000)


class DealPatch(BaseModel):
    title: str | None = Field(default=None, max_length=120)
    value_cents: int | None = Field(default=None, ge=0, le=MAX_CENTS)
    topic: str | None = None
    agent_id: int | None = None
    expected_close: date | None = None


class DealNew(DealPatch):
    contact_id: int
    title: str = Field(min_length=2, max_length=120)
    stage: str | None = None


class MoveIn(BaseModel):
    stage: str
    lost_reason: str = Field(default="", max_length=60)


class TaskPatch(BaseModel):
    title: str | None = Field(default=None, max_length=200)
    kind: str | None = None
    due_at: datetime | None = None
    agent_id: int | None = None
    done: bool | None = None


class TaskNew(BaseModel):
    title: str = Field(default="", max_length=200)
    kind: str = "retorno"
    due_at: datetime
    agent_id: int | None = None
    contact_id: int | None = None
    deal_id: int | None = None


class NewsIn(BaseModel):
    channel_url: str = Field(default="", max_length=120)


class GoalsIn(BaseModel):
    team_cents: Cents = None
    agents: dict[int, Cents] = Field(default_factory=dict)


def register(app: FastAPI, crm: Crm, C, admin, eco: Ecosystem) -> None:
    Session, sales, hub = crm.Session, crm.sales, crm.hub

    def who(c) -> str:
        return (c.agent.name if c.agent else c.user.get("name")) or ""

    def apply(db, ct: Contact, data: dict) -> None:
        """Só mexe no que veio no pedido. O telefone nunca muda aqui: ele confere a identidade nos pedidos."""
        for k in ("display_name", "company", "city"):
            if data.get(k) is not None:
                setattr(ct, k, data[k].strip())
        if data.get("tags") is not None:
            ct.tags = sorted({t.strip().lower()[:24] for t in data["tags"] if t.strip()})[:12]
        for k in ("blocked", "opted_out"):
            if data.get(k) is not None:
                setattr(ct, k, data[k])
        if data.get("email") is not None:
            ct.email_enc = crm.crypto.enc(data["email"].strip().lower()) if data["email"].strip() else None
        if data.get("source") is not None:
            if data["source"] and data["source"] not in SOURCES:
                raise CrmError("validation", "Origem inválida.")
            ct.source = data["source"] or None
        if data.get("topic") is not None:
            if data["topic"] not in TOPICS:
                raise CrmError("validation", "Assunto inválido.")
            ct.topic = data["topic"]
        if "owner_id" in data:
            ct.owner_id = sales.agent_ref(db, data["owner_id"])

    # ------------------------------------------------------------------ hoje
    @app.get("/api/today")
    async def today(c: C):
        """O que precisa de ação agora. Atendente vê o seu; administrador sem atendimento vê o de todos."""
        me = c.agent.id if c.agent else None
        with Session() as db:
            def own(st, col):
                return st if me is None else st.where(or_(col == me, col.is_(None)))

            tasks = db.scalars(own(select(Task).where(Task.done_at.is_(None), Task.due_at < sales.day_end()), Task.agent_id)
                               .order_by(Task.due_at).limit(100)).all()
            last = select(func.max(Message.id)).where(Message.author != "system").group_by(Message.conversation_id)
            waiting = db.execute(own(select(Conversation, Message).join(Message, Message.conversation_id == Conversation.id).where(
                Conversation.status.in_(("queue", "assigned")), Message.id.in_(last), Message.direction == "in"), Conversation.agent_id)
                .order_by(Message.created_at).limit(50)).all()
            deals = own(select(Deal).where(Deal.status == "open"), Deal.agent_id)
            idle = deals.where(~select(Task.id).where(Task.deal_id == Deal.id, Task.done_at.is_(None)).exists())
            late = deals.where(Deal.expected_close < sales.today())
            count = lambda st: db.scalar(select(func.count()).select_from(st.subquery()))  # noqa: E731
            setup = {"whatsapp": crm.c.status == "connected",
                     "agents": bool(db.scalar(select(func.count()).select_from(Agent).where(Agent.active.is_(True)))),
                     "faq": bool(db.scalar(select(func.count()).select_from(Faq).where(Faq.active.is_(True))))} if c.is_admin else None
            return {"data": {
                "tasks": sales.task_views(db, tasks), "waiting": [crm.conv_view(db, v, m) for v, m in waiting],
                "idle_deals": sales.deal_views(db, db.scalars(idle.order_by(Deal.stage_at).limit(10)).all()), "idle_total": count(idle),
                "late_deals": sales.deal_views(db, db.scalars(late.order_by(Deal.expected_close).limit(10)).all()), "late_total": count(late),
                "setup": setup,
            }}

    # ------------------------------------------------------------------ contatos
    @app.get("/api/contacts")
    async def contacts(c: C, q: str = "", tag: str = "", topic: str = "", source: str = "", owner: int | None = None, news: bool = False,
                       page: int = 1):
        with Session() as db:
            tagged = db.execute(select(Contact.id, Contact.tags)).all()
            tags: dict[str, int] = {}
            for _, ts in tagged:
                for t in ts or []:
                    tags[t] = tags.get(t, 0) + 1
            st = select(Contact)
            q = q.strip()
            if q:
                conds = [Contact.push_name.ilike(f"%{q}%"), Contact.display_name.ilike(f"%{q}%"), Contact.company.ilike(f"%{q}%")]
                phone = normalize(q)
                if phone:
                    conds.append(Contact.phone_hash.in_([crm.crypto.lookup(v) for v in variants(phone)]))
                st = st.where(or_(*conds))
            if tag:
                st = st.where(Contact.id.in_([i for i, ts in tagged if tag in (ts or [])]))
            if topic in TOPICS:
                st = st.where(Contact.topic == topic)
            if source in SOURCES:
                st = st.where(Contact.source == source)
            if owner:
                st = st.where(Contact.owner_id == owner)
            if news:
                st = st.where(Contact.news_at.is_not(None))
            total = db.scalar(select(func.count()).select_from(st.subquery()))
            rows = db.scalars(st.order_by(Contact.last_message_at.desc().nullslast(), Contact.id.desc())
                              .offset((max(1, page) - 1) * 50).limit(50)).all()
            ids = [r.id for r in rows]
            convs = sales.last_conversations(db, ids)
            sums = {i: (n, int(v or 0)) for i, n, v in db.execute(
                select(Deal.contact_id, func.count(), func.sum(Deal.value_cents)).where(Deal.contact_id.in_(ids), Deal.status == "open")
                .group_by(Deal.contact_id))}
            return {"data": [{**crm.contact_view(r, full=False), "conversation_id": convs.get(r.id), "last_message_at": iso(r.last_message_at),
                              "open_deals": sums.get(r.id, (0, 0))[0], "open_cents": sums.get(r.id, (0, 0))[1]} for r in rows],
                    "meta": {"total": total, "page": page, "per_page": 50, "tags": sorted(tags.items(), key=lambda x: (-x[1], x[0]))[:40]}}

    @app.get("/api/contacts-export")
    async def contacts_export(c: C):
        admin(c)
        with Session() as db:
            body = sales.contacts_csv(db)
            crm.audit(db, c.uid, "contact.export", "", rows=db.scalar(select(func.count()).select_from(Contact)))
            db.commit()
        return Response(body, media_type="text/csv; charset=utf-8", headers={"Cache-Control": "no-store",
                                                                              "Content-Disposition": 'attachment; filename="contatos-crm.csv"'})

    @app.post("/api/contacts")
    async def contact_create(c: C, body: ContactNew):
        """Cadastro à mão (cliente que ligou ou veio na loja). Não abre conversa: só dá para responder depois que a pessoa escrever."""
        phone = normalize(body.phone)
        if not phone:
            raise CrmError("validation", "Telefone inválido. Use DDD e número.")
        with Session() as db:
            dup = crm.find_by_phone(db, phone)
            if dup:
                raise CrmError("duplicate", f"Esse telefone já é de {sales.name(dup)}.", 409)
            jid = f"{phone}@s.whatsapp.net"
            ct = Contact(jid_hash=crm.crypto.lookup(jid), jid_enc=crm.crypto.enc(jid), phone_enc=crm.crypto.enc(phone),
                         phone_hash=crm.crypto.lookup(phone), tags=[], source="outro")
            apply(db, ct, body.model_dump(exclude_unset=True, exclude={"phone"}))
            db.add(ct)
            db.flush()
            sales.log(db, ct.id, "contact", "Contato cadastrado pela equipe", who(c))
            crm.audit(db, c.uid, "contact.create", f"contact:{ct.id}")
            db.commit()
            hub.publish("contact.updated", contact_id=ct.id)
            return JSONResponse({"data": crm.contact_view(ct)}, status_code=201)

    @app.get("/api/contacts/{contact_id}")
    async def contact_get(c: C, contact_id: int):
        with Session() as db:
            ct = sales.contact(db, contact_id)
            deals = db.scalars(select(Deal).where(Deal.contact_id == ct.id).order_by(Deal.status != "open", Deal.id.desc())).all()
            tasks = db.scalars(select(Task).where(Task.contact_id == ct.id, Task.done_at.is_(None)).order_by(Task.due_at)).all()
            return {"data": {**crm.contact_view(ct), "conversation_id": sales.last_conversations(db, [ct.id]).get(ct.id),
                             "deals": sales.deal_views(db, deals), "tasks": sales.task_views(db, tasks), "timeline": sales.timeline(db, ct.id)}}

    @app.get("/api/contacts/{contact_id}/ecosystem")
    async def contact_ecosystem(c: C, contact_id: int):
        """Pedidos e anúncios no ecossistema. Só de quem já escreveu: aí o telefone veio do WhatsApp, não foi digitado pela equipe."""
        with Session() as db:
            ct = sales.contact(db, contact_id)
            phone = crm.phone(ct) if ct.last_message_at else None
        if not phone:
            return {"data": None, "reason": "no_phone"}
        if not eco.internal_token:
            return {"data": None, "reason": "not_configured"}
        try:
            return {"data": await eco.customer(phone), "reason": None}
        except EcosystemError:
            return {"data": None, "reason": "unavailable"}

    @app.patch("/api/contacts/{contact_id}")
    async def contact_update(c: C, contact_id: int, body: ContactIn):
        data = body.model_dump(exclude_unset=True)
        with Session() as db:
            ct = sales.contact(db, contact_id)
            apply(db, ct, data)
            crm.audit(db, c.uid, "contact.update", f"contact:{ct.id}", fields=sorted(data))
            db.commit()
            hub.publish("contact.updated", contact_id=ct.id)
            return {"data": crm.contact_view(ct)}

    @app.delete("/api/contacts/{contact_id}")
    async def contact_delete(c: C, contact_id: int):
        """Pedido de exclusão de dados (LGPD): apaga cadastro, conversas, notas, negócios e tarefas."""
        admin(c)
        with Session() as db:
            files = sales.erase_contact(db, sales.contact(db, contact_id))
            crm.audit(db, c.uid, "contact.erase", f"contact:{contact_id}")
            db.commit()
        for key in files:
            crm.media.delete(key)
        hub.publish("contact.updated", contact_id=contact_id)
        return Response(status_code=204)

    @app.post("/api/contacts/{contact_id}/notes")
    async def note(c: C, contact_id: int, body: NoteIn):
        with Session() as db:
            sales.contact(db, contact_id)
            n = Note(contact_id=contact_id, agent_id=c.agent.id if c.agent else None, author_name=who(c)[:120],
                     body_enc=crm.crypto.enc(body.body.strip()))
            db.add(n)
            db.commit()
            hub.publish("contact.updated", contact_id=contact_id)
            return JSONResponse({"data": {"id": n.id}}, status_code=201)

    # ------------------------------------------------------------------ lista de novidades
    @app.get("/api/news")
    async def news_get(c: C, origin: str = ""):
        with Session() as db:
            return {"data": {**crm.news.summary(db), **crm.news.link(origin_slug(origin))}}

    @app.get("/api/news/qr.png")
    async def news_qr(c: C, origin: str = ""):
        link = crm.news.link(origin_slug(origin))["link"]
        if not link:
            raise CrmError("no_number", "Conecte o WhatsApp para gerar o link.", 409)
        import segno

        buf = io.BytesIO()
        segno.make_qr(link, error="m").save(buf, kind="png", scale=16, border=4)
        return Response(buf.getvalue(), media_type="image/png", headers={"Cache-Control": "no-store"})

    @app.put("/api/news")
    async def news_save(c: C, body: NewsIn):
        admin(c)
        with Session() as db:
            crm.save_setting(db, "news", crm.news.clean_settings(body.model_dump()))
            crm.audit(db, c.uid, "news.update", "", channel=bool(body.channel_url))
            db.commit()
            return {"data": crm.news.summary(db)}

    @app.delete("/api/contacts/{contact_id}/news")
    async def news_remove(c: C, contact_id: int):
        """A equipe só tira da lista. Entrar depende da mensagem da própria pessoa."""
        with Session() as db:
            ct = sales.contact(db, contact_id)
            if ct.news_at:
                crm.news.remove(db, ct, "Tirado da lista de novidades pela equipe", who(c))
                crm.audit(db, c.uid, "news.remove", f"contact:{ct.id}")
                db.commit()
                hub.publish("contact.updated", contact_id=ct.id)
        return Response(status_code=204)

    # ------------------------------------------------------------------ negócios
    @app.get("/api/deals")
    async def deals(c: C, q: str = "", owner: str = "", topic: str = ""):
        """Quadro do funil: abertos e os encerrados nos últimos 30 dias. Os totais contam tudo, mesmo o que não coube na lista."""
        with Session() as db:
            st = select(Deal).join(Contact).where(or_(Deal.status == "open", Deal.closed_at >= now() - timedelta(days=30)))
            if q.strip():
                like = f"%{q.strip()}%"
                st = st.where(or_(Deal.title.ilike(like), Contact.push_name.ilike(like), Contact.display_name.ilike(like), Contact.company.ilike(like)))
            if owner == "none":
                st = st.where(Deal.agent_id.is_(None))
            elif owner.isdigit():
                st = st.where(Deal.agent_id == int(owner))
            if topic in TOPICS:
                st = st.where(Deal.topic == topic)
            sub = st.subquery()
            sums = {k: (n, int(v or 0)) for k, n, v in db.execute(select(sub.c.stage, func.count(), func.sum(sub.c.value_cents)).group_by(sub.c.stage))}
            rows = db.scalars(st.order_by(Deal.stage_at.desc()).limit(500)).all()
            return {"data": sales.deal_views(db, rows),
                    "meta": {"stages": [{"key": k, "name": n, "total": sums.get(k, (0, 0))[0], "value_cents": sums.get(k, (0, 0))[1]}
                                        for k, n in sales.stages(db).items()], "lost_reasons": sales.cfg(db)["lost_reasons"]}}

    @app.post("/api/deals")
    async def deal_create(c: C, body: DealNew):
        data = body.model_dump(exclude={"contact_id", "title"})
        if "agent_id" not in body.model_fields_set and c.agent:
            data["agent_id"] = c.agent.id
        with Session() as db:
            d = sales.create_deal(db, sales.contact(db, body.contact_id), body.title, author=who(c), **data)
            crm.audit(db, c.uid, "deal.create", f"deal:{d.id}")
            db.commit()
            hub.publish("deal.updated", deal_id=d.id, contact_id=d.contact_id)
            return JSONResponse({"data": sales.deal_views(db, [d])[0]}, status_code=201)

    @app.patch("/api/deals/{deal_id}")
    async def deal_update(c: C, deal_id: int, body: DealPatch):
        data = body.model_dump(exclude_unset=True)
        with Session() as db:
            d = sales.deal(db, deal_id)
            sales.update_deal(db, d, data, who(c))
            crm.audit(db, c.uid, "deal.update", f"deal:{d.id}", fields=sorted(data))
            db.commit()
            db.refresh(d)
            hub.publish("deal.updated", deal_id=d.id, contact_id=d.contact_id)
            return {"data": sales.deal_views(db, [d])[0]}

    @app.post("/api/deals/{deal_id}/move")
    async def deal_move(c: C, deal_id: int, body: MoveIn):
        with Session() as db:
            d = sales.deal(db, deal_id)
            sales.move_deal(db, d, body.stage, body.lost_reason, who(c))
            crm.audit(db, c.uid, "deal.move", f"deal:{d.id}", stage=body.stage)
            db.commit()
            hub.publish("deal.updated", deal_id=d.id, contact_id=d.contact_id)
            return {"data": sales.deal_views(db, [d])[0]}

    # ------------------------------------------------------------------ tarefas
    @app.get("/api/tasks")
    async def tasks(c: C, scope: str = "mine", status: str = "open"):
        with Session() as db:
            st = select(Task)
            if scope == "mine" and c.agent:
                st = st.where(or_(Task.agent_id == c.agent.id, Task.agent_id.is_(None)))
            st = st.where(Task.done_at.is_not(None)).order_by(Task.done_at.desc()) if status == "done" else \
                st.where(Task.done_at.is_(None)).order_by(Task.due_at)
            return {"data": sales.task_views(db, db.scalars(st.limit(200)).all())}

    @app.post("/api/tasks")
    async def task_create(c: C, body: TaskNew):
        data = body.model_dump()
        if "agent_id" not in body.model_fields_set and c.agent:
            data["agent_id"] = c.agent.id
        with Session() as db:
            t = sales.create_task(db, author=who(c), **data)
            db.commit()
            hub.publish("task.updated", contact_id=t.contact_id)
            return JSONResponse({"data": sales.task_views(db, [t])[0]}, status_code=201)

    @app.patch("/api/tasks/{task_id}")
    async def task_update(c: C, task_id: int, body: TaskPatch):
        with Session() as db:
            t = db.get(Task, task_id)
            if not t:
                raise CrmError("not_found", "Tarefa não encontrada.", 404)
            sales.update_task(db, t, body.model_dump(exclude_unset=True), who(c))
            db.commit()
            db.refresh(t)
            hub.publish("task.updated", contact_id=t.contact_id)
            return {"data": sales.task_views(db, [t])[0]}

    @app.delete("/api/tasks/{task_id}")
    async def task_delete(c: C, task_id: int):
        with Session() as db:
            t = db.get(Task, task_id)
            if t:
                contact_id = t.contact_id
                crm.audit(db, c.uid, "task.delete", f"task:{task_id}")
                db.delete(t)
                db.commit()
                hub.publish("task.updated", contact_id=contact_id)
        return Response(status_code=204)

    # ------------------------------------------------------------------ metas e relatório
    @app.get("/api/goals")
    async def goals(c: C):
        with Session() as db:
            return {"data": sales.goals(db)}

    @app.put("/api/goals")
    async def goals_save(c: C, body: GoalsIn):
        admin(c)
        with Session() as db:
            known = set(db.scalars(select(Agent.id)))
            if set(body.agents) - known:
                raise CrmError("agent_invalid", "Atendente inválido.")
            crm.save_setting(db, GOALS_KEY, {"team_cents": body.team_cents or None, "agents": {str(k): v for k, v in body.agents.items() if v}})
            crm.audit(db, c.uid, "goals.update", "", team_cents=body.team_cents, agents={str(k): v for k, v in body.agents.items()})
            db.commit()
            hub.publish("deal.updated")
            return {"data": sales.goals(db)}

    @app.get("/api/sales-report")
    async def sales_report(c: C, days: int = 30):
        with Session() as db:
            return {"data": sales.report(db, max(1, min(365, days)))}
