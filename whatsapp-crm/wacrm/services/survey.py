"""Pesquisa de satisfação (ADR-098): uma pergunta ao encerrar, resposta de 1 a 5 na própria conversa.

Só vai para quem foi atendido por uma pessoa, junto do encerramento, e no máximo uma vez a cada 7 dias.
Nunca é enviada depois, sozinha ou para uma lista de contatos (regra 22 do projeto).
"""

from __future__ import annotations

import re
from datetime import timedelta
from typing import TYPE_CHECKING

from sqlalchemy import select
from sqlalchemy.orm import Session

from wacrm.models import Agent, Contact, Conversation, Message, aware, now

if TYPE_CHECKING:
    from wacrm.services.crm import Crm

ANSWER_WINDOW = timedelta(hours=24)
REPEAT_AFTER = timedelta(days=7)
QUESTION = "De 1 a 5, que nota você dá para este atendimento? Responda só com o número (1 é péssimo, 5 é ótimo)."
THANKS = "Obrigado pela sua nota! Se precisar de mais alguma coisa, é só escrever."
SORRY = "Obrigado por contar. Vamos rever o que aconteceu. Se quiser explicar, é só escrever aqui."
LOW = 2  # nota 1 ou 2 vira tarefa de retorno


def parse_score(text: str) -> int | None:
    """Só aceita a nota sozinha ("5", "nota 4", "5️⃣", "⭐⭐⭐"). "2 via da conta" é um pedido novo, não uma nota."""
    t = (text or "").strip().lower().replace("\ufe0f", "").replace("\u20e3", "")
    if t and set(t) <= {"⭐", "🌟"}:
        return len(t) if len(t) <= 5 else None
    m = re.fullmatch(r"(?:nota\s*:?\s*)?([1-5])\s*[.!]*", t)
    return int(m.group(1)) if m else None


class Survey:
    def __init__(self, crm: "Crm"):
        self.crm = crm

    def wanted(self, db: Session, conv: Conversation) -> bool:
        """Precisa ter havido resposta de atendente pelo CRM; o robô sozinho não é avaliado."""
        c = conv.contact
        if not self.crm.setting(db, "distribution").get("survey_enabled") or c.opted_out or c.blocked or conv.status != "assigned":
            return False
        if not db.scalar(select(Message.id).where(Message.conversation_id == conv.id, Message.author == "agent", Message.status != "failed").limit(1)):
            return False
        if not db.scalar(select(Message.id).where(Message.conversation_id == conv.id, Message.direction == "in").limit(1)):
            return False
        return not db.scalar(select(Conversation.id).where(Conversation.contact_id == c.id, Conversation.survey_sent_at >= now() - REPEAT_AFTER).limit(1))

    def pending(self, db: Session, c: Contact) -> Conversation | None:
        """A última conversa do contato, se a pergunta foi feita há pouco e ainda não teve resposta."""
        v = db.scalar(select(Conversation).where(Conversation.contact_id == c.id).order_by(Conversation.id.desc()).limit(1))
        ok = v and v.status == "closed" and v.survey_sent_at and v.survey_score is None and aware(v.survey_sent_at) >= now() - ANSWER_WINDOW
        return v if ok else None

    def record(self, db: Session, conv: Conversation, score: int) -> str:
        conv.survey_score, conv.survey_at = score, now()
        self.crm.sales.log(db, conv.contact_id, "survey", f"Cliente deu nota {score} de 5 para o atendimento", conv.agent.name if conv.agent else "")
        if score > LOW:
            return THANKS
        active = conv.agent_id if conv.agent and conv.agent.active else None
        self.crm.sales.create_task(db, title=f"Cliente deu nota {score}: ver o que aconteceu", kind="retorno", due_at=now() + timedelta(hours=1),
                                   agent_id=active, contact_id=conv.contact_id, deal_id=None, author="Pesquisa")
        return SORRY

    def report(self, db: Session, since) -> dict:
        rows = db.execute(select(Conversation.survey_score, Agent.name).outerjoin(Agent, Agent.id == Conversation.agent_id)
                          .where(Conversation.survey_sent_at >= since)).all()
        scores = [s for s, _ in rows if s is not None]
        people: dict[str, list[int]] = {}
        for s, name in rows:
            if s is not None:
                people.setdefault(name or "Sem responsável", []).append(s)
        avg = lambda xs: round(sum(xs) / len(xs), 1) if xs else None  # noqa: E731
        return {"sent": len(rows), "answered": len(scores), "average": avg(scores),
                "scores": [{"score": n, "total": scores.count(n)} for n in (5, 4, 3, 2, 1)],
                "agents": sorted(({"agent": k, "average": avg(v), "total": len(v)} for k, v in people.items()), key=lambda x: (-x["average"], -x["total"]))}
