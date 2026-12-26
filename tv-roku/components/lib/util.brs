' Funções de uso comum das telas. Roda no processo de desenho: nada aqui acessa a rede.

function colors() as object
    return { night: "0x0C0C0FFF", panel: "0x18181DFF", panel2: "0x24242BFF", line: "0x303038FF", text: "0xFFFFFFFF", muted: "0xABABB6FF", brand: "0xFFD500FF", ink: "0x171717FF", live: "0xE5252AFF", clear: "0x00000000" }
end function

function newFont(weight as string, size as integer) as object
    f = CreateObject("roSGNode", "Font")
    f.uri = "pkg:/fonts/Inter-" + weight + ".otf"
    f.size = size
    return f
end function

' Texto seguro: a API manda null em campo opcional
function txt(v as dynamic) as string
    if v = invalid then return ""
    if type(v) = "String" or type(v) = "roString" then return v
    return v.toStr()
end function

function num(v as dynamic) as integer
    if v = invalid then return 0
    if type(v) = "String" or type(v) = "roString" then return Val(v, 10)
    return Int(v)
end function

function isList(v as dynamic) as boolean
    return type(v) = "roArray"
end function

function isMap(v as dynamic) as boolean
    return type(v) = "roAssociativeArray"
end function

function nameOf(v as dynamic) as string
    if isMap(v) then return txt(v.name)
    return ""
end function

function joinText(parts as object, glue = "  ·  " as string) as string
    out = ""
    for each p in parts
        if txt(p) <> ""
            if out <> "" then out += glue
            out += txt(p)
        end if
    end for
    return out
end function

' 125 -> "2 min"; 5400 -> "1 h 30 min"
function minutesText(seconds as dynamic) as string
    s = num(seconds)
    if s <= 0 then return ""
    m = Int((s + 59) / 60)
    if m < 60 then return m.toStr() + " min"
    h = Int(m / 60)
    m = m - h * 60
    if m = 0 then return h.toStr() + " h"
    return h.toStr() + " h " + m.toStr() + " min"
end function

function ratingText(r as dynamic) as string
    if txt(r) = "" then return ""
    if txt(r) = "L" then return "Livre"
    return txt(r) + " anos"
end function

' ------------------------------------------------------------------ cartões

function cardFields() as object
    return { kind: "", slug: "", link: "", itemId: 0, slotId: 0, eps: 0, sub: "", meta: "", about: "", backdrop: "", badge: "", progress: 0.0, isSeries: false }
end function

function newCard(title as string, image as dynamic) as object
    n = CreateObject("roSGNode", "ContentNode")
    n.addFields(cardFields())
    n.title = title
    n.HDPosterUrl = txt(image)
    n.backdrop = txt(image)
    return n
end function

function programCard(p as object) as object
    n = newCard(txt(p.title), p.cover)
    n.kind = "program"
    n.slug = txt(p.slug)
    n.itemId = num(p.id)
    n.isSeries = txt(p.kind) = "series"
    n.sub = txt(p.subtitle)
    if txt(p.banner) <> "" then n.backdrop = p.banner
    amount = minutesText(p.duration)
    if n.isSeries
        n.eps = num(p.episodes)
        amount = n.eps.toStr() + " episódios"
        if n.eps = 1 then amount = "1 episódio"
    end if
    n.meta = joinText([nameOf(p.category), nameOf(p.subcategory), amount, ratingText(p.rating)])
    return n
end function

function streamCard(s as object) as object
    n = newCard(txt(s.title), s.cover)
    n.kind = "stream"
    n.itemId = num(s.id)
    n.sub = txt(s.description)
    n.badge = "AO VIVO"
    n.meta = joinText([nameOf(s.category), ratingText(s.rating)])
    return n
end function

function slotCard(x as object) as object
    n = newCard(txt(x.title), x.cover)
    n.kind = "slot"
    n.slug = txt(x.program)
    n.slotId = num(x.id)
    n.sub = txt(x.description)
    n.badge = "NO AR AGORA"
    n.meta = joinText([nameOf(x.category), "desde " + txt(x.time), ratingText(x.rating)])
    return n
end function

' Episódio dentro da página do programa (program = invalid) ou na fileira "Continuar assistindo"
function episodeCard(e as object, program as dynamic, seen as dynamic) as object
    title = txt(e.title)
    cover = e.cover
    if isMap(program)
        if txt(cover) = "" then cover = program.cover
        title = txt(program.title)
    else if num(e.number) > 0
        title = num(e.number).toStr() + ". " + title
    end if
    n = newCard(title, cover)
    n.kind = "episode"
    n.itemId = num(e.id)
    n.sub = txt(e.description)
    if isMap(program)
        n.slug = txt(program.slug)
        if txt(program.kind) = "series" then n.sub = txt(e.title)
        if txt(program.banner) <> "" then n.backdrop = program.banner
        n.meta = joinText([nameOf(program.category), ratingText(program.rating)])
    else
        n.meta = minutesText(e.duration)
    end if
    if isMap(seen)
        if seen.d > 0 then n.progress = seen.p / seen.d
        if seen.f = 1 then n.progress = 1.0
    end if
    return n
end function

' ------------------------------------------------------------------ guardado no aparelho (sem conta e sem enviar nada)

function store() as object
    return CreateObject("roRegistrySection", "tvquebrada")
end function

function readStore(key as string, empty as object) as object
    r = store()
    if r.exists(key)
        v = ParseJson(r.read(key))
        if v <> invalid then return v
    end if
    return empty
end function

sub writeStore(key as string, value as object)
    r = store()
    r.write(key, FormatJson(value))
    r.flush()
end sub

' Histórico, do mais novo para o mais antigo: e episódio, s programa, p ponto, d duração, f terminou
function history() as object
    return readStore("historico", [])
end function

function historyOf(id as integer) as dynamic
    for each h in history()
        if num(h.e) = id then return h
    end for
    return invalid
end function

sub saveHistory(id as integer, slug as string, position as integer, length as integer, finished as boolean)
    done = 0
    if finished then done = 1
    out = [{ e: id, s: slug, p: position, d: length, f: done }]
    for each h in history()
        if num(h.e) <> id and out.count() < 60 then out.push(h)
    end for
    writeStore("historico", out)
end sub

function myList() as object
    return readStore("lista", [])
end function

function inMyList(slug as string) as boolean
    for each s in myList()
        if s = slug then return true
    end for
    return false
end function

function toggleMyList(slug as string) as boolean
    added = not inMyList(slug)
    out = []
    if added then out.push(slug)
    for each s in myList()
        if s <> slug and out.count() < 60 then out.push(s)
    end for
    writeStore("lista", out)
    return added
end function

sub forgetAll()
    r = store()
    r.delete("historico")
    r.delete("lista")
    r.flush()
end sub

' Próximo vídeo de uma série: segue o último visto; terminou, vai para o seguinte; nunca viu, começa do primeiro
function smartIndex(episodes as object, slug as string) as integer
    for each h in history()
        if txt(h.s) = slug
            for i = 0 to episodes.count() - 1
                if num(episodes[i].id) = num(h.e)
                    if num(h.f) = 1 and i < episodes.count() - 1 then return i + 1
                    return i
                end if
            end for
        end if
    end for
    return 0
end function
