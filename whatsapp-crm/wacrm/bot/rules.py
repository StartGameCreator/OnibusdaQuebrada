"""Entendimento da mensagem por regras (funciona sem IA). Devolve intenção + entidades; nunca o texto da resposta."""

from __future__ import annotations

import re
import unicodedata
from dataclasses import dataclass, field

INTENTS = ("greeting", "menu", "onibus", "marceneiros_pedido", "marceneiros_orcamento", "jornal", "faq", "humano", "optout",
           "optin", "thanks", "marceneiros_menu", "faq_list", "anunciar", "unknown")

ORDER_RE = re.compile(r"\bPED[\s-]?([A-Z0-9]{8})\b", re.I)
LINE_CODE_RE = re.compile(r"\b(\d{1,4}(?:[.,]\d{1,4})?[a-z]?)\b", re.I)


def norm(text: str) -> str:
    t = unicodedata.normalize("NFKD", text or "").encode("ascii", "ignore").decode().lower()
    t = re.sub(r"[^\w\s.,\-]", " ", t)
    return re.sub(r"\s+", " ", t).strip()


@dataclass
class Understanding:
    intent: str
    entities: dict = field(default_factory=dict)
    confident: bool = True
    source: str = "regras"


def _has(t: str, words: tuple[str, ...]) -> bool:
    return any(re.search(rf"\b{w}", t) for w in words)


def order_code(text: str) -> str | None:
    m = ORDER_RE.search(text or "")
    return f"PED-{m.group(1).upper()}" if m else None


def line_term(text: str) -> str | None:
    t = norm(text)
    m = re.search(r"\blinha\s+(.+)$", t)
    if m:
        term = re.sub(r"\b(horario|horarios|de|da|do|que|passa|hoje|agora)\b", " ", m.group(1))
        term = re.sub(r"\s+", " ", term).strip(" ?.,")
        if term:
            return term[:60]
    m = LINE_CODE_RE.search(t)
    if m:
        return m.group(1).replace(",", ".")
    return None


def news_term(text: str) -> str | None:
    t = norm(text)
    m = re.search(r"\bsobre\s+(.+)$", t)
    return m.group(1).strip(" ?.,")[:80] if m else None


def faq_match(text: str, faqs: list[dict]) -> tuple[int | None, int]:
    """faqs: [{id, keywords}] — vence quem casar mais palavras-chave (cada chave vale 1)."""
    t = f" {norm(text)} "
    best, score = None, 0
    for f in faqs:
        keys = [norm(k) for k in (f.get("keywords") or "").split(",") if norm(k)]
        s = sum(1 for k in keys if f" {k}" in t)
        if s > score:
            best, score = f["id"], s
    return best, score


def understand(text: str, state: dict, faqs: list[dict]) -> Understanding:
    t = norm(text)
    waiting = (state or {}).get("await")
    if t in {"sair", "parar", "pare", "stop", "cancelar mensagens", "nao quero mais"}:
        return Understanding("optout")
    if t in {"voltar", "receber", "quero receber", "ativar"} and (state or {}).get("opted_out"):
        return Understanding("optin")
    if t in {"menu", "inicio", "voltar", "opcoes"}:
        return Understanding("menu")
    if t in {"0", "00"} or _has(t, ("atendente", "humano", "pessoa de verdade", "falar com alguem", "falar com uma pessoa", "reclamac")):
        return Understanding("humano")
    code = order_code(text)
    if code:
        return Understanding("marceneiros_pedido", {"code": code})
    # Respostas a uma pergunta do próprio robô
    if waiting == "order_code":
        return Understanding("marceneiros_pedido", {"code": None})
    if waiting == "line_term" and t:
        return Understanding("onibus", {"term": line_term(text) or t[:60]})
    if waiting == "news_term" and t:
        return Understanding("jornal", {"term": None if t in {"ultimas", "todas", "nao"} else t[:80]})
    if t in {"1", "2", "3", "4"}:
        return Understanding({"1": "onibus", "2": "marceneiros_menu", "3": "jornal", "4": "faq_list"}[t], {"menu": True})
    if waiting == "marceneiros_menu" and t in {"a", "b"}:
        return Understanding("marceneiros_pedido" if t == "a" else "marceneiros_orcamento")
    # Vem do botão do "Anuncie conosco" (antes de ônibus: a mensagem cita "quem anda de ônibus")
    if _has(t, ("quero anunciar", "anunciar", "anuncie conosco", "publicidade", "patrocin")):
        return Understanding("anunciar")
    if _has(t, ("onibus", "busao", "linha", "horario", "parada", "itinerario", "lotacao")):
        return Understanding("onibus", {"term": line_term(text)})
    if _has(t, ("pedido", "encomenda", "minha entrega", "meu movel")):
        return Understanding("marceneiros_pedido", {"code": None})
    if _has(t, ("orcamento", "marcen", "moveis", "movel", "armario", "cozinha planejada", "guarda roupa", "guarda-roupa", "planejad")):
        return Understanding("marceneiros_orcamento")
    if _has(t, ("noticia", "jornal", "materia", "aconteceu")):
        return Understanding("jornal", {"term": news_term(text)})
    fid, score = faq_match(text, faqs)
    if fid and score >= 1:
        return Understanding("faq", {"faq_id": fid})
    if re.fullmatch(r"(oi+|ola|opa|eai|e ai|bom dia|boa tarde|boa noite|salve|hello|oie)( .{0,20})?", re.sub(r"[.,!?]", "", t)):
        return Understanding("greeting")
    if _has(t, ("obrigad", "valeu", "agradec", "show", "beleza", "blz")) and len(t) < 40:
        return Understanding("thanks")
    return Understanding("unknown", confident=False)
