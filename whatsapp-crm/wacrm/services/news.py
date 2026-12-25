"""Lista de novidades (ADR-099): só entra quem manda a mensagem do link pelo próprio WhatsApp, e sai quando quiser.

A equipe não inclui ninguém e o CRM não lê participantes de grupo. Aqui também não há envio para a lista (regra 22).
"""

from __future__ import annotations

import re
from typing import TYPE_CHECKING
from urllib.parse import quote

from sqlalchemy import func, select
from sqlalchemy.orm import Session

from wacrm.bot.rules import norm
from wacrm.errors import CrmError
from wacrm.models import Contact, iso, now

if TYPE_CHECKING:
    from wacrm.services.crm import Crm

TEXT = "Quero receber novidades"
DEFAULT_NEWS = {"channel_url": ""}
CHANNEL = re.compile(r"https://(www\.)?whatsapp\.com/channel/[A-Za-z0-9]{10,60}")
_HELLO = r"(?:(?:oi+|ola|bom dia|boa tarde|boa noite)[ ,.]+)?"
_JOIN = re.compile(_HELLO + r"(?:eu )?quero receber (?:as )?novidades")
_LEAVE = re.compile(_HELLO + r"(?:nao quero (?:mais )?(?:receber )?(?:as )?novidades|(?:quero )?(?:sair|parar|cancelar) (?:(?:da lista )?de |das |as |com as )?novidades|(?:quero )?sair da lista)")
_LEAVE_WORDS = {"sair", "parar", "pare", "stop", "cancelar", "cancelar mensagens", "nao quero mais"}


def origin_slug(text: str) -> str:
    return re.sub(r"[^a-z0-9]+", "-", norm(text)).strip("-")[:20].strip("-")


def parse_news(text: str, member: bool) -> tuple[str, str] | None:
    """("join", origem), ("leave", "") ou None. A frase precisa ser só o pedido; "sair" sozinho só vale para quem está na lista."""
    raw = (text or "").strip()
    m = re.search(r"\s*\(([a-z0-9-]{1,20})\)\s*[.!]*$", raw)
    t = norm(raw[:m.start()] if m else raw).strip(" .,-")
    if _JOIN.fullmatch(t):
        return "join", m.group(1).strip("-") if m else ""
    if _LEAVE.fullmatch(t) or (member and t in _LEAVE_WORDS):
        return "leave", ""
    return None


class News:
    def __init__(self, crm: "Crm"):
        self.crm = crm

    def cfg(self, db: Session) -> dict:
        return self.crm.setting(db, "news")

    @staticmethod
    def clean_settings(data: dict) -> dict:
        url = str(data.get("channel_url") or "").strip()
        if url and not CHANNEL.fullmatch(url):
            raise CrmError("validation", "O link do canal deve começar com https://whatsapp.com/channel/.")
        return {"channel_url": url}

    def apply(self, db: Session, c: Contact, action: str, origin: str) -> str:
        """Registra o pedido da própria pessoa e devolve a confirmação."""
        if action == "leave":
            if not c.news_at:
                return "Você não está na nossa lista de novidades. Está tudo certo."
            self.remove(db, c, "Saiu da lista de novidades por mensagem")
            return "Pronto, você saiu da lista de novidades. Para voltar, é só escrever: Quero receber novidades"
        if c.news_at:
            return "Você já está na nossa lista de novidades. Para sair, responda SAIR."
        c.news_at, c.news_origin = now(), origin or None
        self.crm.sales.log(db, c.id, "news", "Aceitou receber novidades por mensagem" + (f" (link: {origin})" if origin else ""))
        company = self.crm.setting(db, "bot")["company_name"]
        channel = self.cfg(db)["channel_url"]
        return (f"Pronto! Você entrou na lista de novidades da {company}. Para sair quando quiser, responda SAIR."
                + (f"\n\nSiga também o nosso canal: {channel}" if channel else ""))

    def remove(self, db: Session, c: Contact, why: str, author: str = "") -> None:
        c.news_at, c.news_origin = None, None
        self.crm.sales.log(db, c.id, "news", why, author)

    def link(self, origin: str) -> dict:
        number = re.sub(r"\D", "", self.crm.c.me or "")
        text = TEXT + (f" ({origin})" if origin else "")
        return {"origin": origin, "text": text, "number": number or None, "link": f"https://wa.me/{number}?text={quote(text)}" if number else None}

    def summary(self, db: Session) -> dict:
        rows = db.execute(select(Contact.news_origin, func.count()).where(Contact.news_at.is_not(None)).group_by(Contact.news_origin)).all()
        return {"total": sum(n for _, n in rows), "origins": [{"origin": o or "", "total": n} for o, n in sorted(rows, key=lambda x: -x[1])],
                "channel_url": self.cfg(db)["channel_url"]}

    @staticmethod
    def view(c: Contact) -> dict | None:
        return {"since": iso(c.news_at), "origin": c.news_origin or ""} if c.news_at else None
