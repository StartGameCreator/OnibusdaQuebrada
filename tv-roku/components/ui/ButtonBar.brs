' Fileira de botões que anda com esquerda e direita: menu, filtros, dias e ações. Passa da largura, a fileira rola.
sub init()
    m.row = m.top.findNode("row")
    m.cells = []
    m.top.observeField("items", "build")
    m.top.observeField("selected", "paint")
    m.top.observeField("focusIndex", "paint")
    m.top.observeField("focusedChild", "paint")
end sub

sub build()
    c = colors()
    m.row.removeChildrenIndex(m.row.getChildCount(), 0)
    m.cells = []
    x = 0
    size = m.top.fontSize
    tall = size * 2 + 4
    side = size
    gap = 14
    if m.top.bare
        side = Int(size * 0.7)
        gap = 2
    end if
    for each item in m.top.items
        cell = m.row.createChild("Group")
        back = cell.createChild("Poster")
        back.uri = "pkg:/images/pill.9.png"
        label = cell.createChild("Label")
        label.font = newFont("SemiBold", size)
        label.text = item.text
        w = label.boundingRect().width + side * 2
        back.width = w
        back.height = tall
        label.translation = [side, 0]
        label.height = tall
        label.vertAlign = "center"
        cell.translation = [x, 0]
        m.cells.push({ x: x, w: w, back: back, label: label, id: item.id })
        x += w + gap
    end for
    m.total = x - gap
    if m.top.focusIndex >= m.cells.count() then m.top.focusIndex = 0
    m.color = c
    paint()
end sub

sub paint()
    if m.cells.count() = 0 then return
    active = m.top.hasFocus()
    for i = 0 to m.cells.count() - 1
        cell = m.cells[i]
        chosen = cell.id = m.top.selected
        if active and i = m.top.focusIndex
            cell.back.blendColor = m.color.brand
            cell.back.opacity = 1
            cell.label.color = m.color.ink
        else
            cell.back.blendColor = m.color.panel2
            cell.back.opacity = 1
            cell.label.color = m.color.text
            if m.top.bare then cell.back.opacity = 0
            if chosen then cell.label.color = m.color.brand
        end if
    end for
    if m.top.focusIndex >= m.cells.count() then return
    cell = m.cells[m.top.focusIndex]
    x = m.row.translation[0]
    if m.total <= m.top.room
        x = 0
    else if cell.x + x < 0
        x = -cell.x
    else if cell.x + cell.w + x > m.top.room
        x = m.top.room - cell.x - cell.w
    end if
    m.row.translation = [x, 0]
    m.top.clippingRect = [-4, -4, m.top.room + 8, m.top.fontSize * 2 + 12]
end sub

function onKeyEvent(key as string, press as boolean) as boolean
    if not press or m.cells.count() = 0 then return false
    if key = "left" and m.top.focusIndex > 0
        m.top.focusIndex -= 1
        return true
    else if key = "right" and m.top.focusIndex < m.cells.count() - 1
        m.top.focusIndex += 1
        return true
    else if key = "OK"
        m.top.chosen = { id: m.cells[m.top.focusIndex].id, index: m.top.focusIndex }
        return true
    end if
    return key = "left" or key = "right"
end function
