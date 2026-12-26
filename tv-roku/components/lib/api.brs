' Pedido à API em segundo plano. Quem chama recebe {ok, status, data, meta, error} na função indicada.
function api(path as string, callback = "" as string, body = invalid as dynamic) as object
    pool = m.global.pool
    ' Tarefas prontas saem da fila; as que ainda enviam (audiência ao fechar o vídeo) continuam
    for i = pool.getChildCount() - 1 to 0 step -1
        if pool.getChild(i).done then pool.removeChildIndex(i)
    end for
    t = CreateObject("roSGNode", "ApiTask")
    t.path = path
    if body <> invalid then t.body = FormatJson(body)
    if callback <> "" then t.observeField("response", callback)
    pool.appendChild(t)
    t.control = "RUN"
    return t
end function

function enc(v as dynamic) as string
    return txt(v).encodeUriComponent()
end function
