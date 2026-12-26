' Pesquisa com o teclado da Roku, que também aceita voz.
sub init()
    for each id in ["title", "keyboard", "hint", "grid", "wait"]
        m[id] = m.top.findNode(id)
    end for
    m.title.font = newFont("ExtraBold", 60)
    m.title.color = colors().text
    m.hint.font = newFont("Regular", 30)
    m.hint.color = colors().muted
    m.hint.text = "Digite ou fale o nome de um programa, artista, canal ou assunto."
    m.grid.visible = false
    m.keyboard.observeField("text", "typed")
    m.wait.observeField("fire", "search")
    m.grid.observeField("itemSelected", "choose")
    m.top.observeField("params", "opened")
end sub

sub opened()
    m.top.ready = true
end sub

sub typed()
    m.wait.control = "stop"
    m.wait.control = "start"
end sub

sub search()
    q = m.keyboard.text.trim()
    if Len(q) < 2
        m.request = invalid
        m.grid.visible = false
        m.hint.text = "Digite ou fale o nome de um programa, artista, canal ou assunto."
        return
    end if
    m.request = api("/tv/busca?q=" + enc(q), "gotResults")
end sub

sub gotResults(event as object)
    if m.request = invalid or not event.getRoSGNode().isSameNode(m.request) then return
    r = event.getData()
    if not r.ok
        m.grid.visible = false
        m.hint.text = r.error
        return
    end if
    root = CreateObject("roSGNode", "ContentNode")
    for each p in r.data
        root.appendChild(programCard(p))
    end for
    m.grid.content = root
    m.grid.visible = root.getChildCount() > 0
    m.hint.text = ""
    if not m.grid.visible then m.hint.text = "Nenhum programa encontrado. Tente outra palavra."
end sub

sub choose()
    card = m.grid.content.getChild(m.grid.itemSelected)
    if card <> invalid then m.top.go = { to: "program", slug: card.slug }
end sub

sub takeFocus()
    if m.last = "grid" and m.grid.visible then m.grid.setFocus(true) else m.keyboard.setFocus(true)
end sub

function onKeyEvent(key as string, press as boolean) as boolean
    if not press then return false
    if key = "right" and m.keyboard.isInFocusChain() and m.grid.visible
        m.last = "grid"
        m.grid.setFocus(true)
        return true
    else if key = "left" and m.grid.isInFocusChain()
        m.last = "keyboard"
        m.keyboard.setFocus(true)
        return true
    end if
    return false
end function
