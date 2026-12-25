"""Robô de atendimento: decide a resposta a partir da intenção e de DADOS REAIS (ecossistema e perguntas frequentes).

Nada de valores, horários ou situações inventados: sem dado, o robô diz que não encontrou e oferece um atendente.
"""

from __future__ import annotations

from dataclasses import dataclass, field
from datetime import datetime
from zoneinfo import ZoneInfo

from wacrm.bot.gemini import GeminiClassifier
from wacrm.bot.rules import Understanding, understand
from wacrm.ecosystem import Ecosystem, EcosystemError

DEFAULT_BOT = {
    "enabled": True,
    "ai_enabled": True,
    "company_name": "Quebrada",
    "welcome": "Olá{nome}! Aqui é o atendimento da {empresa}. Como posso ajudar?",
    "handoff_message": "Certo! Vou passar sua conversa para um atendente. É só aguardar um pouquinho por aqui.",
    "offhours_message": "Nosso atendimento com pessoas funciona {horario}. Sua mensagem ficou registrada e respondemos assim que abrir.",
    "hours": {"mon": ["08:00", "18:00"], "tue": ["08:00", "18:00"], "wed": ["08:00", "18:00"], "thu": ["08:00", "18:00"],
              "fri": ["08:00", "18:00"], "sat": ["08:00", "12:00"], "sun": None},
    "max_misses": 2,
    "marceneiros_url": "https://marceneiro.daquebrada.app.br",
}

DAYS = ("mon", "tue", "wed", "thu", "fri", "sat", "sun")
DAY_PT = {"mon": "seg", "tue": "ter", "wed": "qua", "thu": "qui", "fri": "sex", "sat": "sáb", "sun": "dom"}

MENU = ("1️⃣ Ônibus: linhas e próximos horários\n"
        "2️⃣ Marceneiros: situação do pedido ou orçamento\n"
        "3️⃣ Jornal da Quebrada: últimas notícias\n"
        "4️⃣ Dúvidas frequentes\n"
        "0️⃣ Falar com um atendente\n\n"
        "_Para não receber mais respostas automáticas, envie SAIR._")


@dataclass
class Decision:
    replies: list[str] = field(default_factory=list)
    intent: str = "unknown"
    source: str = "regras"
    handoff: bool = False
    topic: str | None = None
    state: dict = field(default_factory=dict)
    opt_out: bool | None = None


def hours_text(hours: dict) -> str:
    parts = []
    for d in DAYS:
        h = hours.get(d)
        if h:
            parts.append(f"{DAY_PT[d]} {h[0]}–{h[1]}")
    return ", ".join(parts) or "em horário a combinar"


def is_open(hours: dict, tz: str, at: datetime | None = None) -> bool:
    now = (at or datetime.now(ZoneInfo(tz))).astimezone(ZoneInfo(tz))
    h = hours.get(DAYS[now.weekday()])
    if not h:
        return False
    return h[0] <= now.strftime("%H:%M") < h[1]


def _fmt_dt(iso: str | None, tz: str) -> str | None:
    if not iso:
        return None
    try:
        d = datetime.fromisoformat(iso.replace("Z", "+00:00")).astimezone(ZoneInfo(tz))
    except ValueError:
        return None
    return d.strftime("%d/%m às %H:%M")


class BotEngine:
    def __init__(self, eco: Ecosystem, settings, gemini: GeminiClassifier | None = None):
        self.eco = eco
        self.s = settings
        self.gemini = gemini

    async def understand(self, text: str, state: dict, faqs: list[dict], ai_enabled: bool) -> Understanding:
        u = understand(text, state, faqs)
        if not u.confident and self.gemini and ai_enabled and len(text.strip()) >= 3:
            ai = await self.gemini.classify(text, faqs)
            if ai:
                return ai
        return u

    async def decide(self, text: str, *, name: str, phone: str | None, state: dict, faqs: list[dict], bot: dict,
                     kind: str = "text") -> Decision:
        state = dict(state or {})
        if kind != "text" and not text.strip():
            return Decision(["Recebi seu arquivo. Vou passar para um atendente, que consegue ver por aqui. 👍"], "midia", handoff=True,
                            state={})
        u = await self.understand(text, state, faqs, bot.get("ai_enabled", True))
        d = await self._route(u, name=name, phone=phone, state=state, faqs=faqs, bot=bot)
        d.intent, d.source = d.intent or u.intent, u.source
        return d

    def welcome(self, name: str, bot: dict) -> str:
        first = (name or "").split(" ")[0][:30]
        return bot["welcome"].format(nome=f", {first}" if first else "", empresa=bot.get("company_name", "Quebrada")) + "\n\n" + MENU

    async def _route(self, u: Understanding, *, name, phone, state, faqs, bot) -> Decision:
        i, e = u.intent, u.entities
        misses = int(state.get("misses", 0))
        if i == "optout":
            return Decision(["Pronto, você não vai mais receber respostas automáticas. Se quiser falar com a gente, é só escrever "
                             "que um atendente responde. Para voltar a receber, envie RECEBER."], i, state={}, opt_out=True)
        if i == "optin":
            return Decision(["Respostas automáticas ativadas de novo. 👍\n\n" + MENU], i, state={}, opt_out=False)
        if i in ("greeting", "menu"):
            return Decision([self.welcome(name, bot) if i == "greeting" else MENU], i, state={})
        if i == "thanks":
            return Decision(["Por nada! Se precisar de mais alguma coisa, é só mandar mensagem. 😊"], i, state={})
        if i == "humano":
            return Decision([], i, handoff=True, state={})
        if i == "anunciar":
            return Decision(["Que bom que você quer anunciar com a gente! Vou passar para a equipe comercial, que confere seu cadastro e "
                             "explica os planos por aqui."], i, handoff=True, topic="publicidade", state={})
        if i == "faq_list":
            if not faqs:
                return Decision(["Ainda não temos dúvidas frequentes cadastradas. Envie 0 para falar com um atendente."], "faq", state={})
            lines = "\n".join(f"• {f['question']}" for f in faqs[:10])
            return Decision([f"Dúvidas frequentes:\n{lines}\n\nEscreva sua dúvida com suas palavras que eu procuro a resposta."], "faq", state={})
        if i == "faq":
            f = next((f for f in faqs if f["id"] == e.get("faq_id")), None)
            if f:
                return Decision([f["answer"] + "\n\n_Posso ajudar em mais alguma coisa? Envie MENU para ver as opções._"], i, topic=f.get("topic") or "geral", state={})
        if i == "marceneiros_menu":
            return Decision(["Marceneiros da Quebrada:\nA) Ver a situação de um pedido\nB) Pedir um orçamento de móveis"], i, topic="marceneiros",
                            state={"await": "marceneiros_menu"})
        if i == "onibus":
            return await self._bus(e.get("term"), state)
        if i == "marceneiros_pedido":
            return await self._order(e.get("code"), phone, state)
        if i == "marceneiros_orcamento":
            url = bot.get("marceneiros_url") or ""
            msg = "Que legal! Vou chamar um atendente para entender o que você precisa."
            if url:
                msg += f"\nSe preferir, você também pode montar o projeto e pedir orçamento direto no site: {url}"
            return Decision([msg], i, handoff=True, topic="marceneiros", state={})
        if i == "jornal":
            return await self._news(e.get("term"), state)
        # não entendi
        misses += 1
        if misses >= int(bot.get("max_misses", 2)):
            return Decision(["Não consegui entender. Vou chamar um atendente para te ajudar."], "unknown", handoff=True, state={})
        return Decision(["Desculpe, não entendi. Escolha uma opção:\n\n" + MENU], "unknown", state={"misses": misses})

    async def _bus(self, term: str | None, state: dict) -> Decision:
        if not term:
            return Decision(["Qual linha você procura? Envie o número (ex.: 0.110) ou o nome do bairro."], "onibus", topic="onibus",
                            state={"await": "line_term"})
        try:
            found = await self.eco.lines(term)
        except EcosystemError:
            return Decision(["Não consegui consultar as linhas agora. Vou chamar um atendente."], "onibus", handoff=True, topic="onibus", state={})
        if not found:
            return Decision([f"Não encontrei linha com “{term}” no Ônibus da Quebrada. Confira o número ou o nome, ou envie 0 para falar "
                             "com um atendente."], "onibus", topic="onibus", state={"await": "line_term", "misses": int(state.get("misses", 0)) + 1})
        exact = [l for l in found if str(l.get("code", "")).lower() == term.lower()]
        if len(exact) == 1 or len(found) == 1:
            line = exact[0] if exact else found[0]
            try:
                detail = await self.eco.line(int(line["id"])) or line
            except EcosystemError:
                detail = line
            return Decision([self._line_text(detail)], "onibus", topic="onibus", state={})
        opts = "\n".join(f"• {l.get('code')} — {l.get('name')}" for l in found[:6])
        more = f"\n(e mais {len(found) - 6})" if len(found) > 6 else ""
        return Decision([f"Encontrei estas linhas:\n{opts}{more}\n\nEnvie o número da linha para ver os próximos horários."], "onibus",
                        topic="onibus", state={"await": "line_term"})

    def _line_text(self, l: dict) -> str:
        out = [f"🚌 Linha {l.get('code')} — {l.get('name')}"]
        if l.get("company"):
            out.append(f"Operadora: {l['company']}")
        for v in l.get("variants") or []:
            way = v.get("direction_label") or v.get("direction") or "Sentido"
            out.append(f"\n{way}: {v.get('origin') or '?'} → {v.get('destination') or '?'}")
            nd = v.get("next_departures")
            if nd:
                out.append("Próximas saídas: " + ", ".join(nd[:5]))
            elif nd is not None:
                out.append("Sem próximas saídas no quadro de hoje.")
        if l.get("notice"):
            out.append(f"\n⚠️ {l['notice']}")
        out.append(f"\nHorários do quadro cadastrado, podem variar. Mapa e paradas: {self.s.bus_site_url}/linhas/{l.get('id')}")
        return "\n".join(out)

    async def _order(self, code: str | None, phone: str | None, state: dict) -> Decision:
        if not code:
            tries = int(state.get("order_tries", 0))
            if state.get("await") == "order_code" and tries >= 1:
                return Decision(["Não identifiquei o código. Vou chamar um atendente para localizar seu pedido."], "marceneiros_pedido",
                                handoff=True, topic="marceneiros", state={})
            return Decision(["Me envie o código do pedido. Ele começa com PED- e aparece no seu e-mail e em “Meus pedidos” no site "
                             "do Marceneiros."], "marceneiros_pedido", topic="marceneiros", state={"await": "order_code", "order_tries": tries + (1 if state.get("await") == "order_code" else 0)})
        if not phone:
            return Decision(["Por segurança, só informo pedidos para o número cadastrado, e não consegui confirmar o seu por aqui. "
                             "Vou chamar um atendente."], "marceneiros_pedido", handoff=True, topic="marceneiros", state={})
        try:
            o = await self.eco.order_status(code, phone)
        except EcosystemError:
            return Decision(["Não consegui consultar o pedido agora. Vou chamar um atendente."], "marceneiros_pedido", handoff=True,
                            topic="marceneiros", state={})
        if not o:
            return Decision([f"Não encontrei o pedido {code} ligado a este número de WhatsApp. Confira o código ou envie 0 para falar "
                             "com um atendente."], "marceneiros_pedido", topic="marceneiros", state={"await": "order_code", "order_tries": 1})
        msg = f"🪚 Pedido {o['code']}" + (f" — {o['workshop']}" if o.get("workshop") else "") + f"\nSituação: *{o['status_label']}*"
        when = _fmt_dt(o.get("delivery_at"), self.s.timezone)
        if when:
            msg += f"\nEntrega/montagem agendada: {when}"
        msg += "\n\nQuer falar com a marcenaria? Envie 0."
        return Decision([msg], "marceneiros_pedido", topic="marceneiros", state={})

    async def _news(self, term: str | None, state: dict) -> Decision:
        try:
            items = await self.eco.news(term)
        except EcosystemError:
            return Decision(["Não consegui buscar as notícias agora. Tente de novo daqui a pouco ou envie 0 para falar com um atendente."],
                            "jornal", topic="jornal", state={})
        if not items:
            return Decision([f"Não encontrei notícias{f' sobre “{term}”' if term else ''} agora. Quer tentar outro assunto? Escreva, por "
                             "exemplo: notícias sobre ônibus."], "jornal", topic="jornal", state={"await": "news_term"})
        lines = "\n\n".join(f"📰 {a.get('title')}\n{self.s.news_site_url}/materia/{a.get('slug')}" for a in items[:3])
        head = f"Notícias sobre “{term}”:" if term else "Últimas do Jornal da Quebrada:"
        return Decision([f"{head}\n\n{lines}"], "jornal", topic="jornal", state={})
