from __future__ import annotations

from sqlalchemy import create_engine, inspect, text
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


# Colunas criadas depois da 1ª versão: (tabela, coluna). Só acrescenta; nunca muda nem apaga coluna existente.
ADDED_COLUMNS = (("wa_contacts", "email_enc"), ("wa_contacts", "company"), ("wa_contacts", "city"), ("wa_contacts", "source"),
                 ("wa_contacts", "owner_id"), ("wa_messages", "media_state"), ("wa_messages", "media_key"), ("wa_messages", "media_mime"),
                 ("wa_messages", "media_name_enc"), ("wa_messages", "media_size"), ("wa_conversations", "survey_sent_at"),
                 ("wa_conversations", "survey_score"), ("wa_conversations", "survey_at"), ("wa_contacts", "news_at"),
                 ("wa_contacts", "news_origin"))


def add_missing_columns(engine) -> list[str]:
    """create_all não altera tabela que já existe: aqui entram as colunas novas (sempre opcionais)."""
    done = []
    insp = inspect(engine)
    with engine.begin() as c:
        for table, col in ADDED_COLUMNS:
            if col in {x["name"] for x in insp.get_columns(table)}:
                continue
            kind = Base.metadata.tables[table].c[col].type.compile(engine.dialect)
            c.execute(text(f"ALTER TABLE {table} ADD COLUMN {col} {kind}"))
            done.append(f"{table}.{col}")
    return done


def make_sessionmaker(engine) -> sessionmaker[Session]:
    Base.metadata.create_all(engine)  # tabelas wa_*; ver docs/WHATSAPP_CRM.md para mudanças de esquema
    add_missing_columns(engine)
    return sessionmaker(engine, expire_on_commit=False)
