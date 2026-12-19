from __future__ import annotations

from sqlalchemy import create_engine
from sqlalchemy.orm import Session, sessionmaker
from sqlalchemy.pool import StaticPool

from wacrm.models import Base


def make_engine(url: str):
    if url.startswith("sqlite"):
        kw = {"connect_args": {"check_same_thread": False}}
        if url in ("sqlite://", "sqlite:///:memory:"):
            kw["poolclass"] = StaticPool
        return create_engine(url, **kw)
    return create_engine(url, pool_pre_ping=True, pool_size=5, max_overflow=5)


def make_sessionmaker(engine) -> sessionmaker[Session]:
    Base.metadata.create_all(engine)  # tabelas wa_*; ver docs/WHATSAPP_CRM.md para mudanças de esquema
    return sessionmaker(engine, expire_on_commit=False)
