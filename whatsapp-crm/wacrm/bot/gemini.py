"""IA opcional (Gemini): só CLASSIFICA a mensagem em uma das intenções conhecidas.

A IA nunca escreve a resposta ao cliente: o texto sai de dados do ecossistema ou das perguntas frequentes
cadastradas. Tudo que a IA devolve é validado (intenção da lista, pergunta frequente existente, código no formato).
"""

from __future__ import annotations

import json
import logging

import httpx

from wacrm.bot.rules import ORDER_RE, Understanding

log = logging.getLogger("wacrm.gemini")

ALLOWED = ("onibus", "marceneiros_pedido", "marceneiros_orcamento", "jornal", "faq", "humano", "anunciar", "greeting", "thanks", "unknown")

SCHEMA = {
    "type": "OBJECT",
    "properties": {
        "intent": {"type": "STRING", "enum": list(ALLOWED)},
        "line_term": {"type": "STRING", "nullable": True},
        "order_code": {"type": "STRING", "nullable": True},
        "news_term": {"type": "STRING", "nullable": True},
        "faq_id": {"type": "INTEGER", "nullable": True},
    },
    "required": ["intent"],
}

PROMPT = """Você classifica mensagens de WhatsApp do atendimento do ecossistema "da Quebrada" (DF e Entorno).
Escolha UMA intenção:
- onibus: linhas, horários, itinerários de ônibus (line_term = número ou nome da linha citado, senão null)
- marceneiros_pedido: situação de um pedido de móveis já feito (order_code só se a mensagem trouxer um código PED-XXXXXXXX)
- marceneiros_orcamento: quer orçamento ou fazer móveis planejados
- jornal: notícias do Jornal da Quebrada (news_term = assunto, senão null)
- faq: a pergunta é respondida por uma das perguntas frequentes abaixo (faq_id = id dela)
- anunciar: quer anunciar o negócio, publicidade ou patrocínio nos sites da Quebrada
- humano: pede uma pessoa, reclamação, assunto sensível, ou nada acima serve
- greeting / thanks / unknown
Não invente códigos, linhas ou ids. Perguntas frequentes (id: pergunta):
{faqs}
Mensagem: \"\"\"{text}\"\"\""""


class GeminiClassifier:
    def __init__(self, api_key: str, model: str, transport: httpx.AsyncBaseTransport | None = None):
        self.api_key = api_key
        self.model = model
        self.http = httpx.AsyncClient(timeout=10.0, transport=transport)

    async def close(self) -> None:
        await self.http.aclose()

    async def classify(self, text: str, faqs: list[dict]) -> Understanding | None:
        faq_lines = "\n".join(f"{f['id']}: {f['question']}" for f in faqs[:60]) or "(nenhuma)"
        body = {
            "contents": [{"role": "user", "parts": [{"text": PROMPT.format(faqs=faq_lines, text=text[:1000])}]}],
            "generationConfig": {"temperature": 0, "responseMimeType": "application/json", "responseSchema": SCHEMA},
        }
        url = f"https://generativelanguage.googleapis.com/v1beta/models/{self.model}:generateContent"
        try:
            r = await self.http.post(url, json=body, headers={"x-goog-api-key": self.api_key})
            r.raise_for_status()
            raw = r.json()["candidates"][0]["content"]["parts"][0]["text"]
            data = json.loads(raw)
        except Exception as e:  # noqa: BLE001 — sem IA, segue pelas regras
            log.warning("Gemini indisponível: %s", e)
            return None
        return sanitize(data, faqs)


def sanitize(data: dict, faqs: list[dict]) -> Understanding | None:
    intent = data.get("intent") if isinstance(data, dict) else None
    if intent not in ALLOWED:
        return None
    ent: dict = {}
    if intent == "onibus":
        term = (data.get("line_term") or "").strip()[:60]
        ent["term"] = term or None
    elif intent == "marceneiros_pedido":
        m = ORDER_RE.search(data.get("order_code") or "")
        ent["code"] = f"PED-{m.group(1).upper()}" if m else None
    elif intent == "jornal":
        ent["term"] = (data.get("news_term") or "").strip()[:80] or None
    elif intent == "faq":
        ids = {f["id"] for f in faqs}
        if data.get("faq_id") not in ids:
            return Understanding("unknown", confident=False, source="ia")
        ent["faq_id"] = data["faq_id"]
    return Understanding(intent, ent, confident=intent != "unknown", source="ia")
