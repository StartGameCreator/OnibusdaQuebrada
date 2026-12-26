' Canal: programas em grade, com filtro por categoria e mais páginas conforme a pessoa desce.
sub init()
    for each id in ["title", "about", "filters", "grid", "status"]
        m[id] = m.top.findNode(id)
    end for
    m.title.font = newFont("ExtraBold", 60)
    m.title.color = colors().text
    m.about.font = newFont("Regular", 28)
    m.about.color = colors().muted
    m.top.observeField("params", "start")
    m.filters.observeField("chosen", "filter")
    m.grid.observeField("itemFocused", "more")
    m.grid.observeField("itemSelected", "choose")
    m.status.observeField("pressed", "reload")
    m.category = ""
    m.busy = false
end sub

sub start()
    m.slug = m.top.params.slug
    reload()
    api("/tv/visitas", "", { canal: m.slug })
end sub

sub reload()
    m.page = 1
    m.last = 1
    m.status.mode = "loading"
    fetch()
end sub

sub fetch()
    m.busy = true
    path = "/tv/canais/" + m.slug + "?pagina=" + m.page.toStr()
    if m.category <> "" then path += "&categoria=" + m.category
    m.request = api(path, "gotPage")
end sub

sub gotPage(event as object)
    ' Resposta de um filtro anterior chegou atrasada
    if not event.getRoSGNode().isSameNode(m.request) then return
    r = event.getData()
    m.busy = false
    if not r.ok
        if m.page > 1
            m.page -= 1
            return
        end if
        m.grid.visible = false
        m.status.mode = "message"
        m.status.message = r.error
        m.status.action = "Tentar de novo"
        settle()
        return
    end if
    d = r.data
    m.title.text = txt(d.name)
    m.about.text = txt(d.description)
    m.last = num(r.meta.last)
    if m.filters.items = invalid or m.filters.items.count() = 0
        if isList(d.categories) and d.categories.count() > 1
            items = [{ id: "", text: "Tudo" }]
            for each c in d.categories
                items.push({ id: c.slug, text: c.name })
            end for
            m.filters.items = items
            m.filters.selected = ""
        end if
        m.filters.visible = m.filters.items <> invalid and m.filters.items.count() > 0
        top = 300
        if m.filters.visible then top = 380
        m.grid.translation = [80, top]
    end if
    cards = []
    for each p in d.programs
        cards.push(programCard(p))
    end for
    if m.page = 1
        root = CreateObject("roSGNode", "ContentNode")
        root.appendChildren(cards)
        m.grid.content = root
        m.grid.jumpToItem = 0
    else
        m.grid.content.appendChildren(cards)
    end if
    m.grid.visible = m.grid.content.getChildCount() > 0
    if m.grid.visible
        m.status.mode = ""
    else
        m.status.mode = "message"
        m.status.message = "Este canal ainda não tem programas no aplicativo."
        m.status.action = ""
    end if
    settle()
    m.top.ready = true
end sub

' Quem ainda está na tela sem nada em foco vai para a grade; quem está no menu ou nos filtros fica onde está
sub settle()
    if m.top.visible and m.top.hasFocus() then takeFocus()
    if m.top.visible and m.status.isInFocusChain() then takeFocus()
end sub

sub more()
    if not m.busy and m.page < m.last and m.grid.itemFocused >= m.grid.content.getChildCount() - 8
        m.page += 1
        fetch()
    end if
end sub

sub filter(event as object)
    m.category = event.getData().id
    m.filters.selected = m.category
    m.page = 1
    fetch()
end sub

sub choose()
    card = m.grid.content.getChild(m.grid.itemSelected)
    if card <> invalid then m.top.go = { to: "program", slug: card.slug }
end sub

sub takeFocus()
    if m.grid.visible and m.grid.content <> invalid
        m.grid.setFocus(true)
    else if m.status.mode = "message" and m.status.action <> ""
        m.status.setFocus(true)
    else
        m.top.setFocus(true)
    end if
end sub

function onKeyEvent(key as string, press as boolean) as boolean
    if not press or not m.filters.visible then return false
    if key = "up" and m.grid.isInFocusChain()
        m.filters.setFocus(true)
        return true
    else if key = "down" and m.filters.isInFocusChain() and m.grid.visible
        m.grid.setFocus(true)
        return true
    end if
    return false
end function
