' Linha da programação: hora, capa, situação e o que o botão OK faz
sub init()
    for each id in ["ring", "back", "time", "cover", "badgeBack", "badge", "title", "sub", "action"]
        m[id] = m.top.findNode(id)
    end for
    c = colors()
    m.time.font = newFont("Bold", 40)
    m.badge.font = newFont("Bold", 20)
    m.title.font = newFont("Bold", 32)
    m.sub.font = newFont("Regular", 24)
    m.sub.color = c.muted
    m.time.color = c.text
    m.title.color = c.text
    m.action.font = newFont("SemiBold", 26)
    m.action.color = c.brand
    m.top.observeField("itemContent", "fill")
    m.top.observeField("width", "layout")
    m.top.observeField("height", "layout")
    m.top.observeField("itemHasFocus", "focusRing")
    m.top.observeField("listHasFocus", "focusRing")
end sub

sub layout()
    w = m.top.width
    if w <= 0 or m.top.height <= 0 then return
    m.ring.width = w
    m.ring.height = m.top.height
    m.back.width = w
    m.back.height = m.top.height
    m.time.height = m.top.height
    m.title.width = w - 760
    m.sub.width = w - 760
    m.action.translation = [w - 332, 0]
    m.action.width = 300
    m.action.height = m.top.height
    fill()
end sub

sub fill()
    item = m.top.itemContent
    if item = invalid then return
    c = colors()
    m.time.text = item.meta
    m.cover.uri = item.HDPosterUrl
    m.title.text = item.title
    m.sub.text = item.sub
    m.action.text = item.about
    m.badge.visible = item.badge <> ""
    m.badgeBack.visible = m.badge.visible
    y = 34
    if m.badge.visible
        m.badge.text = item.badge
        m.badge.translation = [452, 20]
        m.badgeBack.translation = [440, 16]
        m.badgeBack.width = m.badge.boundingRect().width + 24
        m.badgeBack.height = 34
        m.badgeBack.color = c.text
        m.badge.color = c.ink
        if item.badge = "AO VIVO"
            m.badgeBack.color = c.live
            m.badge.color = c.text
        end if
        y = 56
    end if
    m.title.translation = [440, y]
    m.sub.translation = [440, y + 44]
    faded = 1
    if item.kind = "ended" then faded = 0.5
    m.time.opacity = faded
    m.title.opacity = faded
    m.cover.opacity = faded
end sub

sub focusRing()
    m.ring.visible = m.top.itemHasFocus and m.top.listHasFocus
end sub
