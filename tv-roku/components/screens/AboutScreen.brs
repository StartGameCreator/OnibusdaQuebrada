' Sobre, privacidade e apagar o que ficou guardado no aparelho.
sub init()
    title = m.top.findNode("title")
    title.font = newFont("ExtraBold", 60)
    title.color = colors().text
    body = m.top.findNode("body")
    body.font = newFont("Regular", 30)
    body.color = colors().text
    m.buttons = m.top.findNode("buttons")
    m.note = m.top.findNode("note")
    m.note.font = newFont("SemiBold", 28)
    m.note.color = colors().brand
    nl = Chr(10)
    text = "A televisão da nossa comunidade: shows, notícias, cultura, lazer, turismo, gastronomia e moda da região." + nl + nl
    text += "Aqui aparecem os vídeos que tocam nesta televisão. A programação completa, os pedidos de remoção e as denúncias ficam em " + siteName() + "." + nl + nl
    text += "Privacidade: o aplicativo não pede cadastro. O ponto onde você parou e a sua lista ficam guardados só neste aparelho. A TV recebe a contagem do que foi assistido, somada por dia, sem saber quem assistiu. Política completa em " + siteName() + "/privacidade." + nl + nl
    text += "Versão " + CreateObject("roAppInfo").getVersion()
    body.text = text
    m.buttons.items = [{ id: "forget", text: "Apagar histórico e minha lista" }]
    m.buttons.observeField("chosen", "forget")
    m.top.observeField("params", "opened")
end sub

sub opened()
    m.top.ready = true
end sub

sub forget()
    if m.sure = true
        forgetAll()
        m.note.text = "Pronto. Não há mais nada guardado neste aparelho."
        m.buttons.items = [{ id: "forget", text: "Apagar histórico e minha lista" }]
        m.sure = false
    else
        m.sure = true
        m.buttons.items = [{ id: "forget", text: "Confirmar: apagar tudo" }]
    end if
end sub

sub takeFocus()
    m.buttons.setFocus(true)
end sub
