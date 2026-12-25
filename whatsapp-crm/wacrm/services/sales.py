"""Vendas: negócios (funil com valor), tarefas da equipe, linha do tempo e relatório.

Tarefa é lembrete para a pessoa. Nada aqui envia mensagem ao cliente (regra 22 do projeto).
Valor não informado fica vazio e aparece separado: nunca é estimado.
"""

from __future__ import annotations

import csv
import io
import secrets
from datetime import date, datetime, time, timedelta, timezone
from typing import TYPE_CHECKING
from zoneinfo import ZoneInfo

from sqlalchemy import delete, func, select, update
from sqlalchemy.orm import Session

from wacrm.errors import CrmError
from wacrm.models import (CLOSED_STAGES, DEFAULT_PIPELINE, SOURCES, TASK_KINDS, TOPICS, Activity, Agent, Contact, Conversation, Deal,
                          Message, Note, Setting, Task, aware, iso, now)

if TYPE_CHECKING:
    from wacrm.services.crm import Crm

DEFAULT_SALES = {
    "pipeline": DEFAULT_PIPELINE,
    "lost_reasons": ["Preço", "Parou de responder", "Fechou com outro", "Desistiu", "Não atendemos esse pedido"],
    "auto_deal": True,
}
# Pedidos ao robô que são venda: viram negócio na 1ª etapa quando passam para uma pessoa
LEAD_INTENTS = {"anunciar": ("Quer anunciar", "publicidade"), "marceneiros_orcamento": ("Orçamento de móveis", "marceneiros")}
GOALS_KEY = "goals"
MAX_CENTS = 100_000_000_000  # R$ 1 bilhão: acima disso é erro de digitação


def money(cents: int | None) -> str:
    if cents is None:
        return "sem valor"
    return "R$ " + f"{cents / 100:,.2f}".replace(",", "#").replace(".", ",").replace("#", ".")


def csv_cell(v) -> str:
    """Planilha executa célula que começa com = + - @: a aspa simples desarma."""
    s = "" if v is None else str(v)
    return "'" + s if s[:1] in ("=", "+", "-", "@", "\t", "\r") else s


class Sales:
    def __init__(self, crm: "Crm"):
        self.crm = crm

    # ------------------------------------------------------------------ configuração
    def cfg(self, db: Session) -> dict:
        return self.crm.setting(db, "sales")

    def stages(self, db: Session) -> dict[str, str]:
        return {**{p["key"]: p["name"] for p in self.cfg(db)["pipeline"]}, **CLOSED_STAGES}

    def first_stage(self, db: Session) -> str:
        return self.cfg(db)["pipeline"][0]["key"]

    def clean_settings(self, db: Session, data: dict) -> dict:
        out: dict = {}
        if data.get("pipeline") is not None:
            rows, seen, names = [], set(), set()
            current = {p["key"] for p in self.cfg(db)["pipeline"]}
            for p in data["pipeline"] if isinstance(data["pipeline"], list) else []:
                name = str(p.get("name") or "").strip()[:30] if isinstance(p, dict) else ""
                if not name:
                    raise CrmError("validation", "Toda etapa precisa de nome.")
                key = p.get("key") if p.get("key") in current else "etapa_" + secrets.token_hex(4)
                if key in seen or name.lower() in names or name.lower() in {v.lower() for v in CLOSED_STAGES.values()}:
                    raise CrmError("validation", f"Etapa repetida: {name}.")
                seen.add(key)
                names.add(name.lower())
                rows.append({"key": key, "name": name})
            if not 2 <= len(rows) <= 8:
                raise CrmError("validation", "O funil precisa ter de 2 a 8 etapas abertas.")
            gone = current - seen
            busy = db.scalar(select(func.count()).select_from(Deal).where(Deal.status == "open", Deal.stage.in_(gone))) if gone else 0
            if busy:
                raise CrmError("stage_in_use", "Há negócios abertos na etapa que você quer remover. Mova-os antes.", 409)
            out["pipeline"] = rows
        if data.get("lost_reasons") is not None:
            raw = data["lost_reasons"] if isinstance(data["lost_reasons"], list) else []
            rs = list(dict.fromkeys(str(x).strip()[:60] for x in raw if str(x).strip()))
            if not 1 <= len(rs) <= 15:
                raise CrmError("validation", "Informe de 1 a 15 motivos de perda.")
            out["lost_reasons"] = rs
        if isinstance(data.get("auto_deal"), bool):
            out["auto_deal"] = data["auto_deal"]
        return out

    # ------------------------------------------------------------------ linha do tempo
    def log(self, db: Session, contact_id: int, kind: str, body: str, author: str = "", deal_id: int | None = None) -> None:
        db.add(Activity(contact_id=contact_id, deal_id=deal_id, kind=kind, body_enc=self.crm.crypto.enc(body), author_name=author[:120]))

    def timeline(self, db: Session, contact_id: int, limit: int = 80) -> list[dict]:
        dec = self.crm.crypto.dec
        rows = [{"kind": a.kind, "body": dec(a.body_enc) or "", "author": a.author_name, "at": iso(a.created_at)}
                for a in db.scalars(select(Activity).where(Activity.contact_id == contact_id).order_by(Activity.id.desc()).limit(limit))]
        rows += [{"kind": "note", "body": dec(n.body_enc) or "", "author": n.author_name, "at": iso(n.created_at)}
                 for n in db.scalars(select(Note).where(Note.contact_id == contact_id).order_by(Note.id.desc()).limit(limit))]
        for v in db.scalars(select(Conversation).where(Conversation.contact_id == contact_id).order_by(Conversation.id.desc()).limit(limit)):
            who = v.agent.name if v.agent else ""
            label = TOPICS.get(v.topic, v.topic)
            rows.append({"kind": "conversation", "body": f"Conversa iniciada pelo cliente ({label})", "author": "", "at": iso(v.opened_at),
                         "conversation_id": v.id})
            if v.closed_at:
                rows.append({"kind": "conversation", "body": f"Conversa encerrada ({v.close_reason or 'resolvido'})", "author": who,
                             "at": iso(v.closed_at), "conversation_id": v.id})
        rows.sort(key=lambda r: r["at"], reverse=True)
        return rows[:limit]

    # ------------------------------------------------------------------ negócios
    def agent_ref(self, db: Session, agent_id: int | None) -> int | None:
        if agent_id is None:
            return None
        a = db.get(Agent, agent_id)
        if not a or not a.active:
            raise CrmError("agent_invalid", "Responsável inválido ou inativo.")
        return a.id

    def contact(self, db: Session, contact_id: int) -> Contact:
        c = db.get(Contact, contact_id)
        if not c:
            raise CrmError("not_found", "Contato não encontrado.", 404)
        return c

    def deal(self, db: Session, deal_id: int) -> Deal:
        d = db.get(Deal, deal_id)
        if not d:
            raise CrmError("not_found", "Negócio não encontrado.", 404)
        return d

    def create_deal(self, db: Session, contact: Contact, title: str, *, value_cents=None, stage=None, topic=None, agent_id=None,
                    expected_close: date | None = None, author: str = "") -> Deal:
        opened = [p["key"] for p in self.cfg(db)["pipeline"]]
        stage = stage or opened[0]
        if stage not in opened:
            raise CrmError("validation", "Etapa inválida.")
        d = Deal(contact_id=contact.id, title=title.strip()[:120], value_cents=value_cents, stage=stage, status="open",
                 topic=topic if topic in TOPICS else contact.topic, agent_id=self.agent_ref(db, agent_id), expected_close=expected_close)
        db.add(d)
        db.flush()
        self.log(db, contact.id, "deal", f"Negócio criado: {d.title} ({money(d.value_cents)})", author, d.id)
        return d

    def update_deal(self, db: Session, d: Deal, data: dict, author: str) -> None:
        names = {a.id: a.name for a in db.scalars(select(Agent))}
        changes = []
        if data.get("title") and data["title"].strip() and data["title"].strip() != d.title:
            d.title = data["title"].strip()[:120]
            changes.append(f"nome: {d.title}")
        if "value_cents" in data and data["value_cents"] != d.value_cents:
            changes.append(f"valor: {money(d.value_cents)} → {money(data['value_cents'])}")
            d.value_cents = data["value_cents"]
        if data.get("topic") in TOPICS and data["topic"] != d.topic:
            d.topic = data["topic"]
            changes.append(f"assunto: {TOPICS[d.topic]}")
        if "agent_id" in data and data["agent_id"] != d.agent_id:
            d.agent_id = self.agent_ref(db, data["agent_id"])
            changes.append(f"responsável: {names.get(d.agent_id, 'ninguém')}")
        if "expected_close" in data and data["expected_close"] != d.expected_close:
            d.expected_close = data["expected_close"]
            changes.append(f"previsão: {d.expected_close.strftime('%d/%m/%Y') if d.expected_close else 'sem data'}")
        if changes:
            self.log(db, d.contact_id, "deal", f"{d.title}: " + "; ".join(changes), author, d.id)

    def move_deal(self, db: Session, d: Deal, stage: str, lost_reason: str, author: str) -> None:
        names = self.stages(db)
        if stage not in names:
            raise CrmError("validation", "Etapa inválida.")
        if stage == d.stage:
            return
        if stage == "perdido" and lost_reason not in self.cfg(db)["lost_reasons"]:
            raise CrmError("lost_reason_required", "Escolha o motivo da perda.")
        before = names.get(d.stage, d.stage)
        d.stage, d.stage_at = stage, now()
        d.status = {"ganho": "won", "perdido": "lost"}.get(stage, "open")
        d.closed_at = now() if d.status != "open" else None
        d.lost_reason = lost_reason if d.status == "lost" else ""
        text = {"won": f"Negócio ganho: {d.title} ({money(d.value_cents)})", "lost": f"Negócio perdido: {d.title} ({d.lost_reason})"}.get(
            d.status, f"{d.title}: {before} → {names[stage]}")
        self.log(db, d.contact_id, d.status if d.status != "open" else "deal", text, author, d.id)

    def lead_from_intent(self, db: Session, c: Contact, intent: str) -> None:
        """Pedido de venda que o robô passou para uma pessoa entra no funil, uma vez por assunto em aberto."""
        if intent not in LEAD_INTENTS or not self.cfg(db)["auto_deal"]:
            return
        title, topic = LEAD_INTENTS[intent]
        if db.scalar(select(Deal.id).where(Deal.contact_id == c.id, Deal.status == "open", Deal.topic == topic)):
            return
        self.create_deal(db, c, title, topic=topic, author="Robô")

    def adopt(self, db: Session, contact_id: int, agent: Agent) -> None:
        """Quem assume a conversa vira responsável pelos negócios que ainda não têm dono."""
        db.execute(update(Deal).where(Deal.contact_id == contact_id, Deal.status == "open", Deal.agent_id.is_(None)).values(agent_id=agent.id))

    def last_conversations(self, db: Session, contact_ids) -> dict[int, int]:
        ids = set(contact_ids)
        if not ids:
            return {}
        return dict(db.execute(select(Conversation.contact_id, func.max(Conversation.id)).where(Conversation.contact_id.in_(ids))
                               .group_by(Conversation.contact_id)).all())

    def deal_views(self, db: Session, deals: list[Deal]) -> list[dict]:
        names = self.stages(db)
        convs = self.last_conversations(db, (d.contact_id for d in deals))
        nxt: dict[int, Task] = {}
        if deals:
            for t in db.scalars(select(Task).where(Task.deal_id.in_([d.id for d in deals]), Task.done_at.is_(None)).order_by(Task.due_at.desc())):
                nxt[t.deal_id] = t  # fica a mais próxima
        return [{
            "id": d.id, "title": d.title, "value_cents": d.value_cents, "status": d.status, "stage": d.stage,
            "stage_label": names.get(d.stage, d.stage), "topic": d.topic, "topic_label": TOPICS.get(d.topic, d.topic),
            "agent": {"id": d.agent.id, "name": d.agent.name} if d.agent else None,
            "expected_close": d.expected_close.isoformat() if d.expected_close else None, "lost_reason": d.lost_reason,
            "created_at": iso(d.created_at), "stage_at": iso(d.stage_at), "closed_at": iso(d.closed_at),
            "contact": {"id": d.contact.id, "name": self.name(d.contact), "phone": self.crm.phone(d.contact)},
            "conversation_id": convs.get(d.contact_id), "next_task_at": iso(nxt[d.id].due_at) if d.id in nxt else None,
        } for d in deals]

    @staticmethod
    def name(c: Contact) -> str:
        return c.display_name or c.push_name or "Sem nome"

    # ------------------------------------------------------------------ tarefas
    def create_task(self, db: Session, *, title: str, kind: str, due_at: datetime, agent_id: int | None, contact_id: int | None,
                    deal_id: int | None, author: str) -> Task:
        if kind not in TASK_KINDS:
            raise CrmError("validation", "Tipo de tarefa inválido.")
        if deal_id is not None:
            deal = self.deal(db, deal_id)
            if contact_id is not None and contact_id != deal.contact_id:
                raise CrmError("validation", "O negócio é de outro contato.")
            contact_id = deal.contact_id
        elif contact_id is not None:
            self.contact(db, contact_id)
        t = Task(title_enc=self.crm.crypto.enc(title.strip() or TASK_KINDS[kind]), kind=kind, due_at=self.utc(due_at),
                 agent_id=self.agent_ref(db, agent_id), contact_id=contact_id, deal_id=deal_id)
        db.add(t)
        db.flush()
        if contact_id:
            self.log(db, contact_id, "task", f"Tarefa marcada para {self.local(t.due_at)}: {self.crm.crypto.dec(t.title_enc)}", author, deal_id)
        return t

    def update_task(self, db: Session, t: Task, data: dict, author: str) -> None:
        if data.get("title") and data["title"].strip():
            t.title_enc = self.crm.crypto.enc(data["title"].strip())
        if data.get("kind"):
            if data["kind"] not in TASK_KINDS:
                raise CrmError("validation", "Tipo de tarefa inválido.")
            t.kind = data["kind"]
        if data.get("due_at"):
            t.due_at, t.notified_at = self.utc(data["due_at"]), None
        if "agent_id" in data:
            t.agent_id = self.agent_ref(db, data["agent_id"])
        if data.get("done") is True and t.done_at is None:
            t.done_at = now()
            if t.contact_id:
                self.log(db, t.contact_id, "task", f"Tarefa concluída: {self.crm.crypto.dec(t.title_enc)}", author, t.deal_id)
        elif data.get("done") is False:
            t.done_at = None

    def utc(self, d: datetime) -> datetime:
        return (d if d.tzinfo else d.replace(tzinfo=ZoneInfo(self.crm.s.timezone))).astimezone(timezone.utc)

    def local(self, d: datetime) -> str:
        return aware(d).astimezone(ZoneInfo(self.crm.s.timezone)).strftime("%d/%m às %H:%M")

    def day_end(self, at: datetime | None = None) -> datetime:
        tz = ZoneInfo(self.crm.s.timezone)
        d = (at or now()).astimezone(tz).date() + timedelta(days=1)
        return datetime.combine(d, time.min, tz).astimezone(timezone.utc)

    def today(self) -> date:
        return now().astimezone(ZoneInfo(self.crm.s.timezone)).date()

    def task_views(self, db: Session, tasks: list[Task]) -> list[dict]:
        n = now()
        convs = self.last_conversations(db, (t.contact_id for t in tasks if t.contact_id))
        return [{
            "id": t.id, "title": self.crm.crypto.dec(t.title_enc) or "", "kind": t.kind, "kind_label": TASK_KINDS.get(t.kind, t.kind),
            "due_at": iso(t.due_at), "done_at": iso(t.done_at), "overdue": t.done_at is None and aware(t.due_at) < n,
            "agent": {"id": t.agent.id, "name": t.agent.name} if t.agent else None,
            "contact": {"id": t.contact.id, "name": self.name(t.contact)} if t.contact else None,
            "deal": {"id": t.deal.id, "title": t.deal.title} if t.deal else None, "conversation_id": convs.get(t.contact_id),
        } for t in tasks]

    def notify_due(self) -> int:
        """Avisa o painel aberto do responsável, uma vez por tarefa vencida."""
        with self.crm.Session() as db:
            rows = db.scalars(select(Task).where(Task.done_at.is_(None), Task.notified_at.is_(None), Task.due_at <= now())).all()
            for t in rows:
                t.notified_at = now()
            db.commit()
            for t in rows:
                self.crm.hub.publish("task.due", task_id=t.id, agent_id=t.agent_id)
            return len(rows)

    # ------------------------------------------------------------------ apagar dados (LGPD)
    def erase_contact(self, db: Session, c: Contact) -> list[str]:
        """Devolve os arquivos das conversas, para apagar do disco só depois de o banco confirmar."""
        convs = select(Conversation.id).where(Conversation.contact_id == c.id)
        files = list(db.scalars(select(Message.media_key).where(Message.conversation_id.in_(convs), Message.media_key.is_not(None))))
        db.execute(delete(Message).where(Message.conversation_id.in_(convs)).execution_options(synchronize_session=False))
        for model in (Task, Activity, Note, Deal, Conversation):  # nesta ordem por causa das chaves estrangeiras
            db.execute(delete(model).where(model.contact_id == c.id).execution_options(synchronize_session=False))
        db.execute(delete(Contact).where(Contact.id == c.id).execution_options(synchronize_session=False))
        return files

    # ------------------------------------------------------------------ planilha
    def contacts_csv(self, db: Session) -> str:
        buf = io.StringIO()
        w = csv.writer(buf, delimiter=";", lineterminator="\r\n")
        w.writerow(["Nome", "Telefone", "E-mail", "Empresa", "Cidade", "Origem", "Assunto", "Etiquetas", "Negócios abertos", "Valor em aberto",
                    "Valor ganho", "Última mensagem", "Cadastro", "Aceitou novidades em"])
        sums = {(cid, st): (n, v) for cid, st, n, v in db.execute(
            select(Deal.contact_id, Deal.status, func.count(), func.sum(Deal.value_cents)).group_by(Deal.contact_id, Deal.status))}
        reais = lambda cents: f"{int(cents or 0) / 100:.2f}".replace(".", ",")  # noqa: E731
        for c in db.scalars(select(Contact).order_by(Contact.id)):
            opened, won = sums.get((c.id, "open"), (0, 0)), sums.get((c.id, "won"), (0, 0))
            w.writerow([csv_cell(x) for x in (
                self.name(c), self.crm.phone(c) or "", self.crm.crypto.dec(c.email_enc) or "", c.company, c.city, SOURCES.get(c.source or "", ""),
                TOPICS.get(c.topic, c.topic), ", ".join(c.tags or []), opened[0], reais(opened[1]), reais(won[1]),
                self.local(c.last_message_at) if c.last_message_at else "", self.local(c.created_at),
                self.local(c.news_at) if c.news_at else "")])
        return "\ufeff" + buf.getvalue()

    # ------------------------------------------------------------------ relatório
    def report(self, db: Session, days: int) -> dict:
        since = now() - timedelta(days=days)
        names = self.stages(db)
        opened = db.execute(select(Deal.stage, func.count(), func.sum(Deal.value_cents), func.count(Deal.value_cents)).where(Deal.status == "open")
                            .group_by(Deal.stage)).all()
        by_stage = {st: (n, int(v or 0), k) for st, n, v, k in opened}
        closed = db.scalars(select(Deal).where(Deal.status != "open", Deal.closed_at >= since)).all()
        won, lost = [d for d in closed if d.status == "won"], [d for d in closed if d.status == "lost"]
        valued = [d.value_cents for d in won if d.value_cents is not None]
        cycle = sorted((aware(d.closed_at) - aware(d.created_at)).total_seconds() / 86400 for d in won)
        reasons: dict[str, int] = {}
        for d in lost:
            reasons[d.lost_reason] = reasons.get(d.lost_reason, 0) + 1
        people: dict[str, dict] = {}
        for d in closed:
            p = people.setdefault(d.agent.name if d.agent else "Sem responsável", {"won": 0, "lost": 0, "won_cents": 0})
            p["won" if d.status == "won" else "lost"] += 1
            p["won_cents"] += (d.value_cents or 0) if d.status == "won" else 0
        return {
            "days": days, "created": db.scalar(select(func.count()).select_from(Deal).where(Deal.created_at >= since)),
            "won": len(won), "won_cents": sum(valued), "won_without_value": len(won) - len(valued), "lost": len(lost),
            "win_rate_pct": round(100 * len(won) / len(closed)) if closed else None,
            "avg_ticket_cents": round(sum(valued) / len(valued)) if valued else None,
            "cycle_days_median": round(cycle[len(cycle) // 2], 1) if cycle else None,
            "open": sum(n for n, _, _ in by_stage.values()), "open_cents": sum(v for _, v, _ in by_stage.values()),
            "open_without_value": sum(n - k for n, _, k in by_stage.values()),
            "stages": [{"stage": k, "label": names[k], "total": by_stage.get(k, (0, 0, 0))[0], "value_cents": by_stage.get(k, (0, 0, 0))[1]}
                       for k in names if k not in CLOSED_STAGES],
            "lost_reasons": [{"reason": k, "total": n} for k, n in sorted(reasons.items(), key=lambda x: -x[1])],
            "agents": [{"agent": k, **v} for k, v in sorted(people.items(), key=lambda x: (-x[1]["won_cents"], -x[1]["won"]))],
        }

    # ------------------------------------------------------------------ metas do mês
    def month(self) -> tuple[date, datetime, datetime, int]:
        """Primeiro dia, início e fim (UTC) do mês atual e quantos dias faltam, contando hoje."""
        tz, today = ZoneInfo(self.crm.s.timezone), self.today()
        first = today.replace(day=1)
        nxt = (first + timedelta(days=32)).replace(day=1)
        start, end = (datetime.combine(d, time.min, tz).astimezone(timezone.utc) for d in (first, nxt))
        return first, start, end, (nxt - today).days

    def goals(self, db: Session) -> dict:
        """Meta informada pela equipe × vendido no mês. Venda sem valor não soma e aparece à parte."""
        cfg = self.crm.setting(db, GOALS_KEY)
        first, start, end, left = self.month()
        won = {a: (int(v or 0), n, k) for a, v, n, k in db.execute(
            select(Deal.agent_id, func.sum(Deal.value_cents), func.count(), func.count(Deal.value_cents))
            .where(Deal.status == "won", Deal.closed_at >= start, Deal.closed_at < end).group_by(Deal.agent_id))}
        per = cfg.get("agents") or {}

        def row(goal: int | None, cents: int, n: int, k: int) -> dict:
            return {"goal_cents": goal, "won_cents": cents, "won": n, "won_without_value": n - k, "pct": int(100 * cents / goal) if goal else None}

        people = [{"id": a.id, "name": a.name, "active": a.active, **row(per.get(str(a.id)), *won.get(a.id, (0, 0, 0)))}
                  for a in db.scalars(select(Agent).order_by(Agent.name))]
        return {"month": first.isoformat(), "days_left": left, "team": row(cfg.get("team_cents"), *(sum(x) for x in zip((0, 0, 0), *won.values()))),
                "agents": [p for p in people if p["active"] or p["won"]]}

    # ------------------------------------------------------------------ funil antigo
    def migrate_legacy(self) -> int:
        """Antes a etapa ficava no contato. Uma única vez, cada contato já movido no funil vira um negócio."""
        with self.crm.Session() as db:
            if db.get(Setting, "legacy_funnel"):
                return 0
            rows = db.scalars(select(Contact).where(Contact.stage.in_(("qualificado", "proposta", "ganho", "perdido")))).all()
            for c in rows:
                d = Deal(contact_id=c.id, title=TOPICS.get(c.topic, "Negócio"), topic=c.topic, stage=c.stage,
                         status={"ganho": "won", "perdido": "lost"}.get(c.stage, "open"))
                if d.status != "open":
                    d.closed_at = c.last_message_at or c.created_at
                    d.lost_reason = "Sem motivo registrado" if d.status == "lost" else ""
                db.add(d)
            db.add(Setting(key="legacy_funnel", value={"contacts": len(rows)}))
            db.commit()
            return len(rows)
