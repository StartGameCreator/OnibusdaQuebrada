' Programa: assistir, continuar, lista, episódios por temporada e parecidos.
sub init()
    for each id in ["backdrop", "title", "meta", "about", "people", "buttons", "rows", "status"]
        m[id] = m.top.findNode(id)
    end for
    c = colors()
    m.title.font = newFont("ExtraBold", 68)
    m.title.lineSpacing = 0
    m.title.color = c.text
    m.meta.color = c.text
    m.people.color = c.text
    m.meta.font = newFont("SemiBold", 28)
    m.about.font = newFont("Regular", 28)
    m.about.color = c.muted
    m.about.lineSpacing = 6
    m.people.font = newFont("Regular", 26)
    m.rows.rowLabelFont = newFont("Bold", 32)
    m.rows.rowLabelColor = c.text
    m.data = invalid
    m.top.observeField("params", "load")
    m.top.observeField("shown", "refresh")
    m.buttons.observeField("chosen", "act")
    m.rows.observeField("rowItemSelected", "choose")
    m.status.observeField("pressed", "load")
end sub

sub load()
    m.status.mode = "loading"
    api("/tv/programas/" + enc(m.top.params.slug), "gotProgram")
end sub

sub gotProgram(event as object)
    r = event.getData()
    if not r.ok
        m.status.mode = "message"
        m.status.message = r.error
        m.status.action = "Tentar de novo"
        takeFocus()
        return
    end if
    m.status.mode = ""
    m.data = r.data
    p = m.data
    if txt(p.banner) <> "" then m.backdrop.uri = p.banner else m.backdrop.uri = txt(p.cover)
    m.title.text = txt(p.title)
    card = programCard(p)
    m.meta.text = card.meta
    if txt(p.sponsor) <> "" then m.meta.text = joinText([card.meta, "Patrocinado por " + p.sponsor])
    y = 90 + m.title.boundingRect().height + 14
    m.meta.translation = [80, y]
    m.about.translation = [80, y + 52]
    m.about.text = txt(p.description).replace(Chr(13), "").replace(Chr(10) + Chr(10), Chr(10))
    y += 52 + m.about.boundingRect().height + 12
    names = []
    for each group in [p.hosts, p.guests]
        if isList(group)
            for each x in group
                names.push(txt(x.name))
            end for
        end if
    end for
    m.people.text = ""
    if names.count() > 0 then m.people.text = "Com " + joinText(names, ", ")
    m.people.translation = [80, y]
    if names.count() > 0 then y += 46
    if y < 480 then y = 480
    m.buttons.translation = [80, y + 10]
    refresh()
    m.top.ready = true
    if m.top.visible then takeFocus()
end sub

' Depois de assistir, os botões e as barras de progresso mudam
sub refresh()
    if m.data = invalid then return
    p = m.data
    m.next = smartIndex(p.list, p.slug)
    e = p.list[m.next]
    seen = historyOf(num(e.id))
    word = "Assistir"
    resumed = false
    if seen <> invalid and num(seen.f) = 0 and num(seen.p) > 0
        word = "Continuar"
        resumed = true
    end if
    if p.kind = "series" and num(e.number) > 0
        word += " T" + txt(num(e.season)) + " E" + txt(num(e.number))
        if num(e.season) = 0 then word = word.replace(" T0", "")
    end if
    items = [{ id: "play", text: word }]
    if resumed then items.push({ id: "restart", text: "Ver do começo" })
    if inMyList(p.slug) then items.push({ id: "list", text: "Tirar da minha lista" }) else items.push({ id: "list", text: "Pôr na minha lista" })
    m.buttons.items = items

    root = CreateObject("roSGNode", "ContentNode")
    m.order = []
    if p.kind = "series"
        row = invalid
        season = -1
        for i = 0 to p.list.count() - 1
            e = p.list[i]
            if row = invalid or num(e.season) <> season
                season = num(e.season)
                row = root.createChild("ContentNode")
                row.title = "Episódios"
                if season > 0 then row.title = "Temporada " + season.toStr()
            end if
            card = episodeCard(e, invalid, historyOf(num(e.id)))
            if card.HDPosterUrl = "" then card.HDPosterUrl = txt(p.cover)
            row.appendChild(card)
        end for
    end if
    if isList(p.related) and p.related.count() > 0
        row = root.createChild("ContentNode")
        row.title = "Mais em " + nameOf(p.category)
        for each x in p.related
            row.appendChild(programCard(x))
        end for
    end if
    spot = m.rows.rowItemFocused
    m.rows.content = root
    m.rows.visible = root.getChildCount() > 0
    if m.rows.visible and spot <> invalid and spot.count() = 2 and spot[0] >= 0 then m.rows.jumpToRowItem = spot
end sub

sub act(event as object)
    id = event.getData().id
    if id = "list"
        toggleMyList(m.data.slug)
        refresh()
    else
        m.top.go = { to: "play", episode: num(m.data.list[m.next].id), slug: m.data.slug, restart: id = "restart" }
    end if
end sub

sub choose()
    spot = m.rows.rowItemSelected
    card = m.rows.content.getChild(spot[0]).getChild(spot[1])
    if card = invalid then return
    if card.kind = "episode"
        m.top.go = { to: "play", episode: card.itemId, slug: m.data.slug }
    else
        m.top.go = { to: "program", slug: card.slug }
    end if
end sub

sub takeFocus()
    if m.data <> invalid
        if not m.rows.isInFocusChain()
            if m.last = "rows" and m.rows.visible then m.rows.setFocus(true) else m.buttons.setFocus(true)
        end if
    else if m.status.mode = "message"
        m.status.setFocus(true)
    else
        m.top.setFocus(true)
    end if
end sub

function onKeyEvent(key as string, press as boolean) as boolean
    if not press or m.data = invalid then return false
    if key = "down" and m.buttons.isInFocusChain() and m.rows.visible
        m.last = "rows"
        m.rows.setFocus(true)
        return true
    else if key = "up" and m.rows.isInFocusChain()
        m.last = "buttons"
        m.buttons.setFocus(true)
        return true
    else if key = "play" and not m.rows.isInFocusChain()
        m.top.go = { to: "play", episode: num(m.data.list[m.next].id), slug: m.data.slug }
        return true
    end if
    return false
end function
