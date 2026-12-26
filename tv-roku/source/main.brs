' TV da Quebrada (ADR-104). Abre a cena, repassa os links diretos da Roku e acompanha a memória.
sub Main(args as dynamic)
    screen = CreateObject("roSGScreen")
    port = CreateObject("roMessagePort")
    screen.setMessagePort(port)
    scene = screen.CreateScene("MainScene")
    scene.observeField("exitApp", port)

    input = CreateObject("roInput")
    input.setMessagePort(port)

    memory = CreateObject("roAppMemoryMonitor")
    if memory <> invalid
        memory.setMessagePort(port)
        memory.enableMemoryWarningEvent(true)
    end if

    screen.show()
    link = readLink(args)
    if link <> invalid then scene.deepLink = link

    while true
        msg = wait(0, port)
        kind = type(msg)
        if kind = "roSGScreenEvent"
            if msg.isScreenClosed() then return
        else if kind = "roSGNodeEvent"
            if msg.getField() = "exitApp" then return
        else if kind = "roInputEvent"
            if msg.isInput()
                link = readLink(msg.getInfo())
                if link <> invalid then scene.deepLink = link
            end if
        else if kind = "roAppMemoryMonitorEvent"
            scene.memoryWarning = true
        end if
    end while
end sub

' contentId e mediaType vindos da pesquisa, da voz ou de outro aparelho
function readLink(args as dynamic) as dynamic
    if args = invalid then return invalid
    id = invalid
    kind = invalid
    for each key in args
        if LCase(key) = "contentid" then id = args[key]
        if LCase(key) = "mediatype" then kind = args[key]
    end for
    if id = invalid or kind = invalid then return invalid
    return { contentId: id.toStr(), mediaType: LCase(kind.toStr()) }
end function
