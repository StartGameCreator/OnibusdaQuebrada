from wacrm.bot.gemini import sanitize
from wacrm.bot.rules import faq_match, line_term, order_code, understand

FAQS = [{"id": 1, "keywords": "endereco, onde fica, localizacao"}, {"id": 2, "keywords": "horario de funcionamento, abre"}]


def test_intents():
    assert understand("Oi, bom dia", {}, FAQS).intent == "greeting"
    assert understand("quero falar com um atendente", {}, FAQS).intent == "humano"
    assert understand("0", {}, FAQS).intent == "humano"
    assert understand("SAIR", {}, FAQS).intent == "optout"
    assert understand("1", {}, FAQS).intent == "onibus"
    assert understand("2", {}, FAQS).intent == "marceneiros_menu"
    assert understand("horário da linha 0.110", {}, FAQS).entities == {"term": "0.110"}
    assert understand("meu pedido ped-abcd1234 já saiu?", {}, FAQS).entities == {"code": "PED-ABCD1234"}
    assert understand("quero orçamento de armário", {}, FAQS).intent == "marceneiros_orcamento"
    assert understand("notícias sobre saúde", {}, FAQS).entities == {"term": "saude"}
    assert understand("onde fica a loja?", {}, FAQS).entities == {"faq_id": 1}
    assert understand("asdkjh qwe", {}, FAQS).intent == "unknown"
    # Mensagem pronta do botão do "Anuncie conosco" cita ônibus, mas é anunciante
    assert understand("Olá! Acabei de cadastrar o negócio Padaria X no Anuncie conosco e quero anunciar para quem anda de ônibus.", {}, FAQS).intent == "anunciar"
    assert understand("vocês fazem publicidade na rádio?", {}, FAQS).intent == "anunciar"


def test_waiting_states():
    assert understand("Ceilândia", {"await": "line_term"}, FAQS).entities == {"term": "ceilandia"}
    assert understand("não sei", {"await": "order_code"}, FAQS).entities == {"code": None}
    assert understand("a", {"await": "marceneiros_menu"}, FAQS).intent == "marceneiros_pedido"
    assert understand("receber", {"opted_out": True}, FAQS).intent == "optin"


def test_helpers():
    assert order_code("PED ZZ99XX11") == "PED-ZZ99XX11"
    assert order_code("pedido 123") is None
    assert line_term("linha ceilandia norte") == "ceilandia norte"
    assert faq_match("que horas abre?", FAQS) == (2, 1)


def test_ai_output_is_validated():
    faqs = [{"id": 5, "question": "x"}]
    assert sanitize({"intent": "apagar_tudo"}, faqs) is None
    assert sanitize({"intent": "faq", "faq_id": 99}, faqs).intent == "unknown"  # id inventado
    assert sanitize({"intent": "marceneiros_pedido", "order_code": "123"}, faqs).entities == {"code": None}
    assert sanitize({"intent": "onibus", "line_term": "0.110"}, faqs).entities == {"term": "0.110"}
