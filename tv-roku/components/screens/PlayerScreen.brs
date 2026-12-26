' Vídeo: abre a reprodução na API, toca, guarda o ponto, conta a audiência e emenda no próximo episódio.
' params: {episode} ou {stream} ou {slug, slot} ou {slug, smart}; restart começa do zero.
sub init()
    m.video = m.top.findNode("video")
    m.status = m.top.findNode("status")
    m.beat = m.top.findNode("beat")
    m.video.observeField("state", "changed")
    m.video.observeField("position", "moved")
    m.beat.observeField("fire", "tick")
    m.status.observeField("pressed", "retry")
    m.top.observeField("params", "start")
    m.token = ""
    m.watched = 0
    m.program = invalid
    m.episode = invalid
    m.agreed = false
    m.position = 0
    m.closed = false
end sub

sub start()
    m.p = m.top.params
    m.status.mode = "loading"
    if num(m.p.stream) > 0
        api("/tv/ao-vivo/" + num(m.p.stream).toStr(), "gotStream")
    else if txt(m.p.slug) <> ""
        api("/tv/programas/" + enc(m.p.slug), "gotProgram")
    else
        ' Link direto traz só o número do episódio
        api("/tv/cartoes?episodios=" + num(m.p.episode).toStr(), "gotCard")
    end if
end sub

sub gotStream(event as object)
    r = event.getData()
    if not r.ok or r.data.live <> true
        fail("Esta transmissão não está no ar.")
        return
    end if
    m.title = txt(r.data.title)
    askAge(r.data.rating)
end sub

sub gotCard(event as object)
    r = event.getData()
    if not r.ok
        fail(r.error)
    else if not isList(r.data.episodes) or r.data.episodes.count() = 0
        fail("Este vídeo não está mais no ar.")
    else
        api("/tv/programas/" + enc(r.data.episodes[0].program.slug), "gotProgram")
    end if
end sub

sub gotProgram(event as object)
    r = event.getData()
    if not r.ok
        fail(r.error)
        return
    end if
    m.program = r.data
    m.index = 0
    if num(m.p.episode) > 0
        for i = 0 to m.program.list.count() - 1
            if num(m.program.list[i].id) = num(m.p.episode) then m.index = i
        end for
    else if num(m.p.slot) = 0
        m.index = smartIndex(m.program.list, m.program.slug)
    end if
    askAge(m.program.rating)
end sub

' Programa de 18 anos pede confirmação antes de tocar
sub askAge(rating as dynamic)
    if txt(rating) <> "18" or m.agreed
        open()
        return
    end if
    m.status.mode = ""
    d = CreateObject("roSGNode", "StandardMessageDialog")
    d.title = "Não recomendado para menores de 18 anos"
    d.message = ["Confirme que você tem 18 anos ou mais para assistir."]
    d.buttons = ["Tenho 18 anos ou mais", "Voltar"]
    d.observeField("buttonSelected", "answered")
    d.observeField("wasClosed", "ageClosed")
    m.dialog = d
    m.top.getScene().dialog = d
end sub

sub answered()
    m.agreed = m.dialog.buttonSelected = 0
    m.dialog.close = true
end sub

sub ageClosed()
    m.dialog = invalid
    if m.closed then return
    if m.agreed
        m.top.setFocus(true)
        open()
    else
        m.top.go = { to: "back" }
    end if
end sub

' ------------------------------------------------------------------ reprodução

sub open()
    m.status.mode = "loading"
    body = {}
    if num(m.p.stream) > 0
        body.stream = num(m.p.stream)
    else
        m.episode = m.program.list[m.index]
        body.episode = num(m.episode.id)
        if num(m.p.slot) > 0 then body.slot = num(m.p.slot)
    end if
    m.body = body
    api("/tv/assistir", "gotPlay", body)
end sub

sub gotPlay(event as object)
    if m.closed then return
    r = event.getData()
    if not r.ok
        fail(r.error)
        return
    end if
    d = r.data
    m.token = d.token
    m.watched = 0
    m.live = d.live = true
    c = CreateObject("roSGNode", "ContentNode")
    c.url = d.ref
    c.streamFormat = d.provider
    c.live = m.live
    from = 0
    if m.live
        c.title = m.title
    else
        c.title = m.program.title
        if m.program.kind = "series" then c.secondaryTitle = m.episode.title
        if num(d.duration) > 0 then c.length = num(d.duration)
        if d.offset <> invalid
            from = num(d.offset)
        else if m.p.restart <> true
            seen = historyOf(num(m.episode.id))
            if seen <> invalid and num(seen.f) = 0 then from = num(seen.p)
        end if
        if from > 0 then c.playStart = from
    end if
    m.position = from
    m.video.content = c
    m.status.mode = "" ' daqui em diante o próprio player mostra que está carregando
    m.video.visible = true
    m.video.control = "play"
    m.video.setFocus(true)
    m.beat.control = "start"
end sub

sub changed()
    s = m.video.state
    if s = "playing"
        m.status.mode = ""
        m.top.ready = true
    else if s = "finished"
        ended()
    else if s = "error"
        keep()
        send()
        fail("Não foi possível tocar este vídeo. Tente de novo em instantes.")
    end if
end sub

sub moved()
    if m.video.position > 0 then m.position = Int(m.video.position)
end sub

function totalSeconds() as integer
    if m.video.duration > 0 then return Int(m.video.duration)
    if m.episode <> invalid then return num(m.episode.duration)
    return 0
end function

sub tick()
    if m.video.state <> "playing" then return
    m.watched += 1
    if m.watched >= 15
        send()
        keep()
    end if
end sub

' Aviso de audiência: quanto rodou desde o último e o ponto atual
sub send()
    if m.token = "" or m.watched < 1 then return
    body = { watched: m.watched, position: m.position }
    if not m.live and totalSeconds() > 0 then body.duration = totalSeconds()
    m.watched = 0
    api("/tv/assistir/" + m.token, "sent", body)
end sub

' Ficou pausado por muito tempo: abre outra contagem e segue
sub sent(event as object)
    if event.getData().status = 410 and not m.closed then api("/tv/assistir", "renewed", m.body)
end sub

sub renewed(event as object)
    r = event.getData()
    if r.ok then m.token = r.data.token
end sub

sub keep(finished = false as boolean)
    if m.episode = invalid or m.live = true then return
    if m.position < 5 and not finished then return
    total = totalSeconds()
    if total > 0 and m.position > total * 0.95 then finished = true
    saveHistory(num(m.episode.id), m.program.slug, m.position, total, finished)
end sub

sub ended()
    if m.closed then return
    if m.live
        fail("A transmissão terminou.")
        return
    end if
    send()
    keep(true)
    m.p.slot = 0
    m.p.restart = false
    if m.program.kind = "series" and m.index < m.program.list.count() - 1
        m.index += 1
        open()
    else
        m.top.go = { to: "back" }
    end if
end sub

' ------------------------------------------------------------------ falhas e saída

sub fail(message as string)
    m.beat.control = "stop"
    m.token = ""
    m.video.visible = false
    ' Link direto que não existe leva ao início, como a Roku pede
    if m.p.link = true or m.p.smart = true
        if m.position = 0
            m.top.go = { to: "back" }
            return
        end if
    end if
    m.status.message = message
    m.status.action = "Tentar de novo"
    m.status.mode = "message"
    if m.top.visible then m.status.setFocus(true)
end sub

sub retry()
    m.top.setFocus(true)
    if m.program <> invalid
        open()
    else
        start()
    end if
end sub

' Chamada pela cena quando esta tela sai da pilha
sub leave()
    if m.closed then return
    m.closed = true
    m.beat.control = "stop"
    keep()
    send()
    m.video.control = "stop"
end sub

sub takeFocus()
    if m.video.visible and m.video.content <> invalid
        m.video.setFocus(true)
    else
        m.top.setFocus(true)
    end if
end sub
