' Início: o cartão em foco aparece grande no alto; embaixo, as fileiras na ordem do painel.
sub init()
    for each id in ["backdrop", "kicker", "title", "meta", "about", "rows", "status"]
        m[id] = m.top.findNode(id)
    end for
    c = colors()
    m.kicker.font = newFont("SemiBold", 26)
    m.kicker.color = c.brand
    m.title.font = newFont("ExtraBold", 72)
    m.title.lineSpacing = 0
    m.title.color = c.text
    m.meta.color = c.text
    m.meta.font = newFont("SemiBold", 28)
    m.about.font = newFont("Regular", 30)
    m.about.color = c.muted
    m.rows.rowLabelFont = newFont("Bold", 32)
    m.rows.rowLabelColor = c.text
    m.rows.observeField("rowItemFocused", "spotlight")
    m.rows.observeField("rowItemSelected", "choose")
    m.status.observeField("pressed", "load")
    m.top.observeField("shown", "whenShown")
    m.wait = 0
    m.home = invalid
    m.now = invalid
    m.mine = invalid
    m.loadedAt = 0
end sub

' Ao voltar para o início: o que mudou no aparelho aparece, e depois de 5 minutos tudo é buscado de novo
sub whenShown()
    stamp = CreateObject("roDateTime").asSeconds()
    if m.loadedAt = 0 or stamp - m.loadedAt > 300
        load()
    else
        ' Nada mudou no aparelho: a tela fica como estava, no mesmo cartão
        if m.saved <> snapshot() then loadMine()
    end if
end sub

function snapshot() as string
    return FormatJson([history(), myList()])
end function

sub load()
    m.loadedAt = CreateObject("roDateTime").asSeconds()
    if m.home = invalid then m.status.mode = "loading"
    m.wait = 2
    api("/tv/inicio", "gotHome")
    api("/tv/agora", "gotNow")
    api("/tv/visitas", "", {})
    loadMine()
end sub

sub loadMine()
    m.saved = snapshot()
    ids = ""
    for each h in history()
        if num(h.f) = 0 and num(h.p) > 0 then ids += "," + num(h.e).toStr()
    end for
    slugs = ""
    for each s in myList()
        slugs += "," + s
    end for
    if ids = "" and slugs = ""
        m.mine = invalid
        if m.wait = 0 then build()
        return
    end if
    m.wait += 1
    api("/tv/cartoes?episodios=" + Mid(ids, 2) + "&programas=" + Mid(slugs, 2), "gotMine")
end sub

sub gotHome(event as object)
    r = event.getData()
    if r.ok then m.home = r.data else m.error = r.error
    arrived()
end sub

sub gotNow(event as object)
    r = event.getData()
    if r.ok then m.now = r.data
    arrived()
end sub

sub gotMine(event as object)
    r = event.getData()
    if r.ok then m.mine = r.data
    arrived()
end sub

sub arrived()
    if m.wait > 0 then m.wait -= 1
    if m.wait = 0 then build()
end sub

' ------------------------------------------------------------------ fileiras

sub addRow(root as object, title as string, cards as object)
    if cards.count() = 0 then return
    row = root.createChild("ContentNode")
    row.title = title
    row.appendChildren(cards)
end sub

sub build()
    root = CreateObject("roSGNode", "ContentNode")
    if isMap(m.now)
        cards = []
        if isList(m.now.live)
            for each s in m.now.live
                cards.push(streamCard(s))
            end for
        end if
        ' Programa gravado da grade: "no ar agora", nunca "ao vivo". Só entra se der para assistir aqui.
        if isMap(m.now.on_air) and txt(m.now.on_air.program) <> "" then cards.push(slotCard(m.now.on_air))
        addRow(root, "Na TV agora", cards)
    end if
    if isMap(m.home) and isList(m.home.blocks)
        for each b in m.home.blocks
            cards = []
            if isList(b.banners)
                for each x in b.banners
                    if txt(x.program) <> ""
                        n = newCard(txt(x.title), x.image)
                        n.kind = "program"
                        n.slug = x.program
                        n.sub = txt(x.subtitle)
                        n.meta = joinText([nameOf(x.category), ratingText(x.rating)])
                        cards.push(n)
                    end if
                end for
            else if isList(b.programs)
                for each p in b.programs
                    cards.push(programCard(p))
                end for
            end if
            name = txt(b.title)
            if name = "" then name = "Destaques"
            addRow(root, name, cards)
            if b.type = "hero" then addMine(root)
        end for
    end if
    if not m.placed = true then addMine(root)
    m.placed = false

    if root.getChildCount() = 0
        m.rows.visible = false
        m.status.mode = "message"
        if m.home = invalid
            m.status.message = m.error
            m.status.action = "Tentar de novo"
        else
            m.status.message = "Os primeiros programas do aplicativo estão sendo preparados. Enquanto isso, veja a TV em " + siteName() + "."
            m.status.action = "Atualizar"
        end if
        m.kicker.text = ""
        m.title.text = ""
        m.meta.text = ""
        m.about.text = ""
        m.backdrop.uri = ""
    else
        spot = m.rows.rowItemFocused
        m.status.mode = ""
        m.rows.visible = true
        m.rows.content = root
        if spot <> invalid and spot.count() = 2 and spot[0] >= 0 and spot[0] < root.getChildCount()
            if spot[1] < root.getChild(spot[0]).getChildCount() then m.rows.jumpToRowItem = spot
        end if
        spotlight()
    end if
    if m.top.visible and not navHasFocus() then takeFocus()
    m.top.ready = true
end sub

function navHasFocus() as boolean
    nav = m.top.getScene().findNode("nav")
    return nav <> invalid and nav.isInFocusChain()
end function

sub addMine(root as object)
    m.placed = true
    if not isMap(m.mine) then return
    cards = []
    if isList(m.mine.episodes)
        for each e in m.mine.episodes
            cards.push(episodeCard(e, e.program, historyOf(num(e.id))))
        end for
    end if
    addRow(root, "Continuar assistindo", cards)
    cards = []
    if isList(m.mine.programs)
        for each p in m.mine.programs
            cards.push(programCard(p))
        end for
    end if
    addRow(root, "Minha lista", cards)
end sub

function focusedCard() as dynamic
    root = m.rows.content
    spot = m.rows.rowItemFocused
    if root = invalid or root.getChildCount() = 0 then return invalid
    if spot = invalid or spot.count() < 2 or spot[0] < 0 then spot = [0, 0]
    row = root.getChild(spot[0])
    if row = invalid then return invalid
    return row.getChild(spot[1])
end function

sub spotlight()
    card = focusedCard()
    if card = invalid then return
    if card.backdrop <> "" then m.backdrop.uri = card.backdrop else m.backdrop.uri = ""
    if card.badge <> ""
        m.kicker.text = card.badge
    else
        m.kicker.text = "TV DA QUEBRADA"
    end if
    m.title.text = card.title
    y = 214 + m.title.boundingRect().height + 12
    m.meta.translation = [80, y]
    m.meta.text = card.meta
    m.about.translation = [80, y + 48]
    m.about.text = card.sub
end sub

sub choose()
    spot = m.rows.rowItemSelected
    card = m.rows.content.getChild(spot[0]).getChild(spot[1])
    if card = invalid then return
    if card.kind = "stream"
        m.top.go = { to: "play", stream: card.itemId }
    else if card.kind = "slot"
        m.top.go = { to: "play", slug: card.slug, slot: card.slotId }
    else if card.kind = "episode"
        m.top.go = { to: "play", episode: card.itemId, slug: card.slug }
    else
        m.top.go = { to: "program", slug: card.slug }
    end if
end sub

sub takeFocus()
    if m.rows.visible and m.rows.content <> invalid
        m.rows.setFocus(true)
    else
        m.status.setFocus(true)
    end if
end sub
