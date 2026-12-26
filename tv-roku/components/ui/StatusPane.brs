' Carregando, vazio e erro. mode: "" (escondido), "loading", "message"
sub init()
    m.spinner = m.top.findNode("spinner")
    m.text = m.top.findNode("text")
    m.buttons = m.top.findNode("buttons")
    m.text.font = newFont("SemiBold", 36)
    m.text.color = colors().text
    m.spinner.poster.uri = "pkg:/images/spinner.png"
    m.spinner.poster.width = 96
    m.spinner.poster.height = 96
    m.top.observeField("mode", "show")
    m.top.observeField("message", "show")
    m.top.observeField("action", "show")
    m.top.observeField("focusedChild", "passFocus")
    m.buttons.observeField("chosen", "press")
    show()
end sub

sub show()
    loading = m.top.mode = "loading"
    m.spinner.visible = loading
    if loading then m.spinner.control = "start" else m.spinner.control = "stop"
    m.text.visible = m.top.mode = "message"
    m.text.text = m.top.message
    m.buttons.visible = m.text.visible and m.top.action <> ""
    if m.buttons.visible
        m.buttons.items = [{ id: "ok", text: m.top.action }]
        m.buttons.translation = [960 - Int(m.buttons.boundingRect().width / 2), 700]
    end if
end sub

sub passFocus()
    if m.top.hasFocus() and m.buttons.visible then m.buttons.setFocus(true)
end sub

sub press()
    m.top.pressed = true
end sub
