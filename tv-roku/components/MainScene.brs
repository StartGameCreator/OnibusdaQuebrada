' Cena única: menu no alto e uma pilha de telas. Voltar tira a de cima; a de baixo continua como estava, com o mesmo foco.
sub init()
    m.global.addFields({ pool: CreateObject("roSGNode", "Node"), catalog: {} })
    m.screens = m.top.findNode("screens")
    m.bar = m.top.findNode("top")
    m.nav = m.top.findNode("nav")
    m.again = m.top.findNode("again")
    m.again.observeField("fire", "askCatalog")
    m.stack = []
    m.launched = false
    m.nav.observeField("chosen", "openSection")
    m.top.observeField("deepLink", "openLink")
    m.top.observeField("memoryWarning", "saveMemory")
    fillNav([])
    push("HomeScreen", {}, "inicio")
    askCatalog()
end sub

sub fillNav(channels as object)
    items = [{ id: "inicio", text: "Início" }]
    for each c in channels
        if c.in_menu = true then items.push({ id: "canal:" + c.slug, text: c.name })
    end for
    items.append([{ id: "programacao", text: "Programação" }, { id: "pesquisa", text: "Pesquisar" }, { id: "sobre", text: "Sobre" }])
    m.nav.items = items
end sub

sub gotCatalog(event as object)
    r = event.getData()
    if r.ok and isMap(r.data) and isList(r.data.channels)
        m.global.catalog = r.data
        fillNav(r.data.channels)
    else
        m.again.control = "start" ' sem internet na abertura: os canais entram no menu quando ela voltar
    end if
end sub

sub askCatalog()
    api("/tv/catalogo", "gotCatalog")
end sub

' ------------------------------------------------------------------ pilha

function current() as dynamic
    if m.stack.count() = 0 then return invalid
    return m.stack.peek()
end function

' section: item do menu (tela com menu); vazio: programa e vídeo, que ocupam a tela toda
sub push(name as string, params as object, section as string)
    old = current()
    if old <> invalid then old.node.visible = false
    node = m.screens.createChild(name)
    m.stack.push({ node: node, section: section, name: name })
    node.observeField("go", "follow")
    node.observeField("ready", "whenReady")
    node.params = params
    enter()
end sub

sub enter()
    s = current()
    s.node.visible = true
    m.bar.visible = s.section <> ""
    if s.section <> "" then m.nav.selected = s.section
    s.node.callFunc("takeFocus")
    s.node.shown = true
end sub

sub pop()
    drop(m.stack.pop())
    enter()
end sub

' O vídeo guarda o ponto e a audiência antes de sair
sub drop(s as object)
    s.node.unobserveField("go")
    s.node.unobserveField("ready")
    if s.name = "PlayerScreen" then s.node.callFunc("leave")
    s.node.visible = false
    m.screens.removeChild(s.node)
end sub

' Trocar de seção pelo menu não empilha: Voltar leva sempre ao início
sub openSection(event as object)
    id = event.getData().id
    if id = current().section
        current().node.callFunc("takeFocus")
        return
    end if
    while m.stack.count() > 1
        drop(m.stack.pop())
    end while
    if id = "inicio"
        enter()
    else if id = "programacao"
        push("GuideScreen", {}, id)
    else if id = "pesquisa"
        push("SearchScreen", {}, id)
    else if id = "sobre"
        push("AboutScreen", {}, id)
    else if Left(id, 6) = "canal:"
        push("GridScreen", { slug: Mid(id, 7) }, id)
    end if
end sub

' Pedido de uma tela: abrir programa, tocar vídeo, voltar ou focar o menu
sub follow(event as object)
    g = event.getData()
    if g.to = "program"
        push("ProgramScreen", { slug: g.slug }, "")
    else if g.to = "play"
        push("PlayerScreen", g, "")
    else if g.to = "back"
        if m.stack.count() > 1 then pop()
    end if
end sub

sub whenReady()
    if m.launched then return
    m.launched = true
    m.top.signalBeacon("AppLaunchComplete")
end sub

' ------------------------------------------------------------------ links diretos (pesquisa e voz da Roku)

' movie, episode, shortFormVideo e tvSpecial levam o número do episódio; series e season, o endereço do programa;
' live e liveFeed, o número da transmissão. Endereço que não existe cai no início.
sub openLink()
    d = m.top.deepLink
    if d = invalid or txt(d.contentId) = "" then return
    while m.stack.count() > 1
        drop(m.stack.pop())
    end while
    kind = LCase(txt(d.mediaType))
    id = txt(d.contentId)
    if kind = "series"
        push("PlayerScreen", { slug: id, smart: true }, "")
    else if kind = "season"
        push("ProgramScreen", { slug: id }, "")
    else if kind = "live" or kind = "livefeed"
        push("PlayerScreen", { stream: num(id), link: true }, "")
    else if kind = "movie" or kind = "episode" or kind = "shortformvideo" or kind = "tvspecial"
        push("PlayerScreen", { episode: num(id), link: true }, "")
    else
        enter()
    end if
end sub

' Pouca memória: solta as telas escondidas do meio da pilha
sub saveMemory()
    while m.stack.count() > 3
        s = m.stack[1]
        m.stack.delete(1)
        drop(s)
    end while
end sub

' ------------------------------------------------------------------ controle remoto

function onKeyEvent(key as string, press as boolean) as boolean
    if not press then return false
    if key = "back"
        if m.stack.count() > 1
            pop()
            return true
        end if
        return false
    else if key = "up" and m.bar.visible and not m.nav.isInFocusChain()
        m.nav.setFocus(true)
        return true
    else if key = "down" and m.nav.isInFocusChain()
        current().node.callFunc("takeFocus")
        return true
    end if
    return false
end function
