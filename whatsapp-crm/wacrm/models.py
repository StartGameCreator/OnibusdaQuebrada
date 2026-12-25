"""Tabelas do WhatsApp CRM (prefixo wa_). Telefones e mensagens ficam criptografados (Fernet)."""

from __future__ import annotations

from datetime import datetime, timezone

from sqlalchemy import JSON, Boolean, DateTime, ForeignKey, Integer, String, Text, UniqueConstraint
from sqlalchemy.orm import DeclarativeBase, Mapped, mapped_column, relationship


def now() -> datetime:
    return datetime.now(timezone.utc)


class Base(DeclarativeBase):
    pass


STAGES = {"novo": "Novo", "em_atendimento": "Em atendimento", "qualificado": "Qualificado", "proposta": "Proposta",
          "ganho": "Ganho", "perdido": "Perdido"}
TOPICS = {"geral": "Atendimento geral", "onibus": "Ônibus da Quebrada", "marceneiros": "Marceneiros da Quebrada",
          "jornal": "Jornal da Quebrada", "publicidade": "Anunciantes (publicidade)"}
CONV_STATUS = {"bot": "Com o robô", "queue": "Na fila", "assigned": "Em atendimento", "closed": "Encerrada"}


class Agent(Base):
    __tablename__ = "wa_agents"
    id: Mapped[int] = mapped_column(primary_key=True)
    user_id: Mapped[int | None] = mapped_column(Integer, unique=True, nullable=True)  # preenchido no 1º acesso (login Google)
    name: Mapped[str] = mapped_column(String(120))
    email: Mapped[str] = mapped_column(String(190), unique=True)  # e-mail da conta Google do ecossistema
    active: Mapped[bool] = mapped_column(Boolean, default=True)
    online: Mapped[bool] = mapped_column(Boolean, default=False)
    max_open: Mapped[int] = mapped_column(Integer, default=8)
    last_seen_at: Mapped[datetime | None] = mapped_column(DateTime(timezone=True), nullable=True)
    created_at: Mapped[datetime] = mapped_column(DateTime(timezone=True), default=now)


class Contact(Base):
    __tablename__ = "wa_contacts"
    id: Mapped[int] = mapped_column(primary_key=True)
    jid_hash: Mapped[str] = mapped_column(String(64), unique=True)
    jid_enc: Mapped[str] = mapped_column(Text)
    phone_hash: Mapped[str | None] = mapped_column(String(64), index=True, nullable=True)
    phone_enc: Mapped[str | None] = mapped_column(Text, nullable=True)
    push_name: Mapped[str] = mapped_column(String(120), default="")
    display_name: Mapped[str] = mapped_column(String(120), default="")
    tags: Mapped[list] = mapped_column(JSON, default=list)
    stage: Mapped[str] = mapped_column(String(20), default="novo")
    topic: Mapped[str] = mapped_column(String(20), default="geral")
    opted_out: Mapped[bool] = mapped_column(Boolean, default=False)
    blocked: Mapped[bool] = mapped_column(Boolean, default=False)
    created_at: Mapped[datetime] = mapped_column(DateTime(timezone=True), default=now)
    last_message_at: Mapped[datetime | None] = mapped_column(DateTime(timezone=True), nullable=True)

    conversations: Mapped[list["Conversation"]] = relationship(back_populates="contact")


class Conversation(Base):
    __tablename__ = "wa_conversations"
    id: Mapped[int] = mapped_column(primary_key=True)
    contact_id: Mapped[int] = mapped_column(ForeignKey("wa_contacts.id"), index=True)
    status: Mapped[str] = mapped_column(String(10), default="bot", index=True)
    agent_id: Mapped[int | None] = mapped_column(ForeignKey("wa_agents.id"), nullable=True, index=True)
    topic: Mapped[str] = mapped_column(String(20), default="geral")
    bot_state: Mapped[dict] = mapped_column(JSON, default=dict)
    unread: Mapped[int] = mapped_column(Integer, default=0)
    close_reason: Mapped[str] = mapped_column(String(40), default="")
    opened_at: Mapped[datetime] = mapped_column(DateTime(timezone=True), default=now)
    queued_at: Mapped[datetime | None] = mapped_column(DateTime(timezone=True), nullable=True)
    first_response_at: Mapped[datetime | None] = mapped_column(DateTime(timezone=True), nullable=True)
    closed_at: Mapped[datetime | None] = mapped_column(DateTime(timezone=True), nullable=True)
    last_message_at: Mapped[datetime] = mapped_column(DateTime(timezone=True), default=now, index=True)

    contact: Mapped[Contact] = relationship(back_populates="conversations")
    agent: Mapped[Agent | None] = relationship()


class Message(Base):
    __tablename__ = "wa_messages"
    __table_args__ = (UniqueConstraint("wa_id", name="wa_messages_wa_id_unique"),)
    id: Mapped[int] = mapped_column(primary_key=True)
    conversation_id: Mapped[int] = mapped_column(ForeignKey("wa_conversations.id"), index=True)
    direction: Mapped[str] = mapped_column(String(3))  # in | out
    author: Mapped[str] = mapped_column(String(10))  # contact | bot | agent | system
    agent_id: Mapped[int | None] = mapped_column(ForeignKey("wa_agents.id"), nullable=True)
    body_enc: Mapped[str] = mapped_column(Text)
    kind: Mapped[str] = mapped_column(String(12), default="text")
    wa_id: Mapped[str | None] = mapped_column(String(80), nullable=True)
    status: Mapped[str] = mapped_column(String(10), default="received")  # received | pending | sent | failed | delivered | read
    error: Mapped[str] = mapped_column(String(200), default="")
    intent: Mapped[str] = mapped_column(String(30), default="")
    created_at: Mapped[datetime] = mapped_column(DateTime(timezone=True), default=now, index=True)


class Note(Base):
    __tablename__ = "wa_notes"
    id: Mapped[int] = mapped_column(primary_key=True)
    contact_id: Mapped[int] = mapped_column(ForeignKey("wa_contacts.id"), index=True)
    agent_id: Mapped[int | None] = mapped_column(ForeignKey("wa_agents.id"), nullable=True)
    author_name: Mapped[str] = mapped_column(String(120), default="")
    body_enc: Mapped[str] = mapped_column(Text)
    created_at: Mapped[datetime] = mapped_column(DateTime(timezone=True), default=now)


class Faq(Base):
    __tablename__ = "wa_faq"
    id: Mapped[int] = mapped_column(primary_key=True)
    question: Mapped[str] = mapped_column(String(200))
    answer: Mapped[str] = mapped_column(Text)
    keywords: Mapped[str] = mapped_column(String(400), default="")
    topic: Mapped[str] = mapped_column(String(20), default="geral")
    active: Mapped[bool] = mapped_column(Boolean, default=True)
    position: Mapped[int] = mapped_column(Integer, default=0)


class QuickReply(Base):
    __tablename__ = "wa_quick_replies"
    id: Mapped[int] = mapped_column(primary_key=True)
    shortcut: Mapped[str] = mapped_column(String(30), unique=True)
    body: Mapped[str] = mapped_column(Text)


class Setting(Base):
    __tablename__ = "wa_settings"
    key: Mapped[str] = mapped_column(String(40), primary_key=True)
    value: Mapped[dict] = mapped_column(JSON, default=dict)


class AuditLog(Base):
    __tablename__ = "wa_audit_logs"
    id: Mapped[int] = mapped_column(primary_key=True)
    user_id: Mapped[int | None] = mapped_column(Integer, nullable=True)
    action: Mapped[str] = mapped_column(String(60), index=True)
    target: Mapped[str] = mapped_column(String(80), default="")
    context: Mapped[dict] = mapped_column(JSON, default=dict)
    created_at: Mapped[datetime] = mapped_column(DateTime(timezone=True), default=now, index=True)
