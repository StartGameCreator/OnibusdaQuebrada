' Cartão de programa, episódio ou transmissão. Sem capa, mostra o título com a barra de cor da TV.
sub init()
    for each id in ["ring", "back", "bar", "fallback", "cover", "badgeBack", "badge", "track", "fill", "title", "sub"]
        m[id] = m.top.findNode(id)
    end for
    c = colors()
    m.fallback.font = newFont("Bold", 28)
    m.badge.font = newFont("Bold", 20)
    m.title.font = newFont("SemiBold", 26)
    m.sub.font = newFont("Regular", 22)
    m.sub.color = c.muted
    m.fallback.color = c.text
    m.title.color = c.text
    m.top.observeField("itemContent", "fill")
    m.top.observeField("width", "layout")
    m.top.observeField("height", "layout")
    m.top.observeField("itemHasFocus", "focusRing")
    m.top.observeField("rowListHasFocus", "focusRing")
    m.top.observeField("gridHasFocus", "focusRing")
end sub

sub layout()
    w = m.top.width
    if w <= 0 then return
    h = Int(w * 9 / 16)
    m.ring.width = w
    m.ring.height = h
    m.back.width = w
    m.back.height = h
    m.bar.width = 14
    m.bar.height = h
    m.fallback.translation = [36, 20]
    m.fallback.width = w - 60
    m.fallback.height = h - 40
    m.cover.width = w
    m.cover.height = h
    m.cover.loadWidth = w
    m.cover.loadHeight = h
    m.track.translation = [0, h - 8]
    m.track.width = w
    m.track.height = 8
    m.fill.translation = [0, h - 8]
    m.fill.height = 8
    m.title.translation = [0, h + 14]
    m.title.width = w
    m.sub.translation = [0, h + 46]
    m.sub.width = w
    if m.top.itemContent <> invalid then fill()
end sub

sub fill()
    item = m.top.itemContent
    if item = invalid then return
    if m.cover.uri <> item.HDPosterUrl then m.cover.uri = item.HDPosterUrl
    m.cover.visible = item.HDPosterUrl <> ""
    m.fallback.text = item.title
    m.title.text = item.title
    m.sub.text = item.sub
    if item.sub = "" then m.sub.text = item.meta
    m.badge.visible = item.badge <> ""
    m.badgeBack.visible = m.badge.visible
    if m.badge.visible
        m.badge.text = item.badge
        c = colors()
        m.badgeBack.color = c.text
        m.badge.color = c.ink
        if item.badge = "AO VIVO"
            m.badgeBack.color = c.live
            m.badge.color = c.text
        end if
        m.badge.translation = [24, 16]
        m.badgeBack.translation = [12, 12]
        m.badgeBack.width = m.badge.boundingRect().width + 24
        m.badgeBack.height = 34
    end if
    m.track.visible = item.progress > 0
    m.fill.visible = item.progress > 0
    if item.progress > 1 then item.progress = 1
    m.fill.width = m.top.width * item.progress
end sub

sub focusRing()
    on = m.top.itemHasFocus and (m.top.rowListHasFocus or m.top.gridHasFocus)
    m.ring.visible = on
end sub
