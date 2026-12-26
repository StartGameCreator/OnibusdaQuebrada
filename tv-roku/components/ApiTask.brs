sub init()
    m.top.functionName = "send"
end sub

sub send()
    path = m.top.path
    glue = "?"
    if path.instr("?") >= 0 then glue = "&"
    port = CreateObject("roMessagePort")
    http = CreateObject("roUrlTransfer")
    http.setCertificatesFile("common:/certs/ca-bundle.crt")
    http.initClientCertificates()
    http.setMessagePort(port)
    http.retainBodyOnError(true)
    http.enableEncodings(true)
    http.setUrl(apiUrl() + path + glue + "aparelho=roku")
    http.addHeader("Accept", "application/json")
    out = { ok: false, status: 0, data: invalid, meta: invalid, error: "Sem conexão com a TV. Confira a internet e tente de novo." }
    if m.top.body <> ""
        http.addHeader("Content-Type", "application/json")
        started = http.asyncPostFromString(m.top.body)
    else
        started = http.asyncGetToString()
    end if
    if started
        msg = wait(15000, port)
        if type(msg) = "roUrlEvent"
            out.status = msg.getResponseCode()
            json = invalid
            text = msg.getString()
            if text <> invalid and text <> "" then json = ParseJson(text)
            if out.status >= 200 and out.status < 300
                out.ok = true
                out.error = ""
                if type(json) = "roAssociativeArray"
                    out.data = json.data
                    out.meta = json.meta
                end if
            else if out.status = 429
                out.error = "Muitos acessos ao mesmo tempo. Espere um minuto e tente de novo."
            else if out.status = 404 and type(json) = "roAssociativeArray" and json.message <> invalid
                out.error = json.message
            else if out.status >= 400
                out.error = "A TV não respondeu agora. Tente de novo em instantes."
            end if
        else
            http.asyncCancel()
        end if
    end if
    m.top.response = out
    m.top.done = true
end sub
