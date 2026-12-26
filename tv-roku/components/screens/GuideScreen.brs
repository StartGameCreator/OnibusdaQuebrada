' Programação de sete dias, na hora da emissora.
sub init()
    for each id in ["title", "days", "list", "status"]
        m[id] = m.top.findNode(id)
    end for
    m.title.font = newFont("ExtraBold", 60)
    m.title.color = colors().text
    m.day = ""
    m.top.observeField("params", "load")
    m.days.observeField("chosen", "pick")
    m.list.observeField("itemSelected", "choose")
    m.status.observeField("pressed", "load")
end sub

sub load()
    m.status.mode = "loading"
    m.list.visible = false
    path = "/tv/programacao?dias=1"
    if m.day <> "" then path += "&de=" + m.day
    m.request = api(path, "gotDay")
end sub

sub fillDays(today as string)
    names = ["Domingo", "Segunda", "Terça", "Quarta", "Quinta", "Sexta", "Sábado"]
    d = CreateObject("roDateTime")
    d.fromISO8601String(today + "T12:00:00Z")
    start = d.asSeconds()
    items = []
    for i = 0 to 6
        d.fromSeconds(start + i * 86400)
        text = names[d.getDayOfWeek()] + " " + d.getDayOfMonth().toStr()
        if i = 0 then text = "Hoje"
        if i = 1 then text = "Amanhã"
        items.push({ id: Left(d.toISOString(), 10), text: text })
    end for
    m.days.items = items
    m.day = items[0].id
    m.days.selected = m.day
end sub

sub gotDay(event as object)
    if not event.getRoSGNode().isSameNode(m.request) then return
    r = event.getData()
    if not r.ok
        m.status.mode = "message"
        m.status.message = r.error
        m.status.action = "Tentar de novo"
        settle()
        return
    end if
    if m.day = "" then fillDays(r.meta.today)
    root = CreateObject("roSGNode", "ContentNode")
    spot = 0
    found = false
    for each x in r.data
        n = root.createChild("ContentNode")
        n.addFields(cardFields())
        n.title = txt(x.title)
        n.HDPosterUrl = txt(x.cover)
        n.meta = txt(x.time)
        parts = [nameOf(x.category), ratingText(x.rating)]
        if x.kind = "slot"
            n.kind = txt(x.status)
            n.slug = txt(x.program)
            n.slotId = num(x.id)
            if txt(x.episode) <> "" then parts.unshift(x.episode)
            if x.status = "on_air" then n.badge = "NO AR AGORA"
            if x.status = "cancelled" then n.badge = "CANCELADO"
            if n.slug <> ""
                n.about = "Ver programa"
                if x.status = "on_air" and x.offset <> invalid then n.about = "Assistir agora"
            end if
        else
            n.kind = "stream"
            n.itemId = num(x.id)
            if x.live = true
                n.badge = "AO VIVO"
                if x.playable = true then n.about = "Assistir agora"
            else
                n.badge = UCase(txt(x.status_label))
                if x.status = "ended" then n.kind = "ended"
            end if
        end if
        n.sub = joinText(parts)
        now = n.badge = "NO AR AGORA" or n.badge = "AO VIVO"
        if not found and (now or n.kind = "scheduled")
            spot = root.getChildCount() - 1
            found = true
        end if
    end for
    m.list.content = root
    m.list.visible = root.getChildCount() > 0
    if m.list.visible
        m.status.mode = ""
        m.list.jumpToItem = spot
    else
        m.status.mode = "message"
        m.status.message = "Nada marcado para este dia."
        m.status.action = ""
    end if
    settle()
    m.top.ready = true
end sub

sub settle()
    if not m.top.visible then return
    if m.top.hasFocus() or m.status.isInFocusChain() then takeFocus()
end sub

sub pick(event as object)
    m.day = event.getData().id
    m.days.selected = m.day
    load()
end sub

sub choose()
    card = m.list.content.getChild(m.list.itemSelected)
    if card = invalid then return
    if card.kind = "stream"
        if card.about <> "" then m.top.go = { to: "play", stream: card.itemId }
    else if card.about = "Assistir agora"
        m.top.go = { to: "play", slug: card.slug, slot: card.slotId }
    else if card.slug <> ""
        m.top.go = { to: "program", slug: card.slug }
    end if
end sub

sub takeFocus()
    if m.list.visible and m.list.content <> invalid
        m.list.setFocus(true)
    else if m.status.mode = "message" and m.status.action <> ""
        m.status.setFocus(true)
    else if m.days.items <> invalid and m.days.items.count() > 0
        m.days.setFocus(true)
    else
        m.top.setFocus(true)
    end if
end sub

function onKeyEvent(key as string, press as boolean) as boolean
    if not press then return false
    if key = "up" and m.list.isInFocusChain()
        m.days.setFocus(true)
        return true
    else if key = "down" and m.days.isInFocusChain() and m.list.visible
        m.list.setFocus(true)
        return true
    end if
    return false
end function
