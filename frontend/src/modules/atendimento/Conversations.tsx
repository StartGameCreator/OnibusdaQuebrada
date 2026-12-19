import { useEffect, useMemo, useRef, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertCircle, ArrowLeft, Bot, Check, CheckCheck, Clock, Lock, RotateCcw, Search, Send, Smartphone } from 'lucide-react'
import { ErrorState, Loading } from '@/components/States'
import { wa } from '@/services/wacrm'
import { STATUS_LABEL, waParts, box, btnDark, btnLine, hhmm, inp, phoneFmt, when, type WaAgent, type WaConv, type WaConvDetail, type WaMe, type WaMsg } from './common'

type Filter = 'mine' | 'queue' | 'bot' | 'open' | 'closed'

export const openConversation = { id: null as number | null }

export function Conversations({ me }: { me: WaMe }) {
  const [filter, setFilter] = useState<Filter>(me.agent ? 'mine' : 'open')
  const [q, setQ] = useState('')
  const [topic, setTopic] = useState('')
  const [sel, setSel] = useState<number | null>(openConversation.id)
  useEffect(() => { openConversation.id = null }, [])
  const qs = new URLSearchParams({ status: filter, ...(q.trim() ? { q: q.trim() } : {}), ...(topic ? { topic } : {}) }).toString()
  const list = useQuery({ queryKey: ['wa-convs', qs], queryFn: () => wa<{ data: WaConv[]; meta: { counts: Record<string, number> } }>(`/conversations?${qs}`), refetchInterval: 30000 })
  const c = list.data?.meta.counts ?? {}
  const chips: [Filter, string, number | undefined][] = [
    ...(me.agent ? [['mine', 'Minhas', c.mine] as [Filter, string, number | undefined]] : []),
    ['queue', 'Fila', c.queue], ['bot', 'Robô', c.bot], ['open', 'Abertas', undefined], ['closed', 'Encerradas', undefined],
  ]

  return (
    <div className="grid h-full md:grid-cols-[22rem_minmax(0,1fr)]">
      <aside className={`${sel ? 'hidden md:flex' : 'flex'} min-h-0 flex-col border-r border-black/5 bg-white dark:border-white/10 dark:bg-neutral-900`}>
        <div className="space-y-2 p-2">
          <div className="flex flex-wrap gap-1">
            {chips.map(([k, l, n]) => <button key={k} type="button" onClick={() => setFilter(k)} aria-pressed={filter === k}
              className={`rounded-full px-2.5 py-1 text-xs font-semibold ${filter === k ? 'bg-emerald-600 text-white' : 'bg-neutral-100 dark:bg-neutral-800'}`}>
              {l}{n ? ` · ${n}` : ''}</button>)}
          </div>
          <div className="flex gap-1">
            <label className="relative flex-1"><Search className="absolute left-2 top-2 h-4 w-4 text-neutral-400" aria-hidden />
              <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Nome ou telefone" className={`${inp} pl-7`} aria-label="Buscar" /></label>
            <select value={topic} onChange={(e) => setTopic(e.target.value)} className={`${inp} w-28`} aria-label="Assunto">
              <option value="">Assuntos</option>{Object.entries(me.topics).map(([k, l]) => <option key={k} value={k}>{l}</option>)}
            </select>
          </div>
        </div>
        <ul className="min-h-0 flex-1 overflow-y-auto">
          {list.isLoading && <li><Loading /></li>}
          {list.error && <li className="p-2"><ErrorState error={list.error} /></li>}
          {list.data?.data.map((v) => (
            <li key={v.id}>
              <button type="button" onClick={() => setSel(v.id)} className={`flex w-full gap-2 border-b border-black/5 px-3 py-2 text-left dark:border-white/5 ${sel === v.id ? 'bg-emerald-50 dark:bg-emerald-900/20' : 'hover:bg-neutral-50 dark:hover:bg-neutral-800'}`}>
                <span className="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-emerald-100 text-sm font-black text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200">{v.contact.name.slice(0, 1).toUpperCase()}</span>
                <span className="min-w-0 flex-1">
                  <span className="flex items-baseline gap-1"><span className="truncate font-semibold">{v.contact.name}</span><span className="ml-auto shrink-0 text-[11px] text-neutral-500">{when(v.last_message_at)}</span></span>
                  <span className="flex items-center gap-1 text-xs text-neutral-500">
                    {v.status === 'bot' && <Bot className="h-3 w-3" aria-label="Com o robô" />}
                    <span className="truncate">{v.last ? `${v.last.direction === 'out' ? '↪ ' : ''}${v.last.body}` : '—'}</span>
                    {v.unread > 0 && <span className="ml-auto rounded-full bg-emerald-600 px-1.5 text-[11px] font-bold text-white">{v.unread}</span>}
                  </span>
                  <span className="text-[11px] text-neutral-400">{v.topic_label}{v.agent ? ` · ${v.agent.name.split(' ')[0]}` : ` · ${STATUS_LABEL[v.status]}`}</span>
                </span>
              </button>
            </li>
          ))}
          {list.data && !list.data.data.length && <li className="p-4 text-center text-sm text-neutral-500">Nenhuma conversa aqui.</li>}
        </ul>
      </aside>
      <section className={`${sel ? 'flex' : 'hidden md:flex'} min-h-0 flex-col`}>
        {sel ? <Thread id={sel} me={me} onBack={() => setSel(null)} /> : <div className="m-auto text-sm text-neutral-500">Escolha uma conversa.</div>}
      </section>
    </div>
  )
}

function Tick({ m }: { m: WaMsg }) {
  if (m.status === 'pending') return <Clock className="h-3 w-3" aria-label="Enviando" />
  if (m.status === 'failed') return <AlertCircle className="h-3 w-3 text-red-600" aria-label="Falhou" />
  if (m.status === 'read') return <CheckCheck className="h-3 w-3 text-sky-500" aria-label="Lida" />
  if (m.status === 'delivered') return <CheckCheck className="h-3 w-3" aria-label="Entregue" />
  return <Check className="h-3 w-3" aria-label="Enviada" />
}

function Bubble({ m, onRetry }: { m: WaMsg; onRetry: (id: number) => void }) {
  if (m.author === 'system') return <li className="my-1 text-center text-[11px] text-neutral-500">{m.body} · {hhmm(m.at)}</li>
  const out = m.direction === 'out'
  return (
    <li className={`flex ${out ? 'justify-end' : 'justify-start'}`}>
      <div className={`max-w-[85%] rounded-lg px-2.5 py-1.5 text-sm shadow-sm ${out ? (m.author === 'bot' ? 'bg-sky-50 dark:bg-sky-900/30' : 'bg-emerald-100 dark:bg-emerald-900/40') : 'bg-white dark:bg-neutral-800'}`}>
        {out && <p className="mb-0.5 flex items-center gap-1 text-[11px] font-semibold text-neutral-500">
          {m.author === 'bot' ? <><Bot className="h-3 w-3" /> Robô</> : m.author === 'phone' ? <><Smartphone className="h-3 w-3" /> Pelo celular</> : m.agent}</p>}
        <p className="whitespace-pre-wrap break-words">{waParts(m.body).map((p, i) => p.b ? <b key={i}>{p.t}</b> : p.i ? <i key={i}>{p.t}</i> : p.s ? <s key={i}>{p.t}</s> : <span key={i}>{p.t}</span>)}</p>
        <p className="mt-0.5 flex items-center justify-end gap-1 text-[10px] text-neutral-500">
          {m.intent && !out && <span title="Como o robô entendeu">{m.intent}</span>}{hhmm(m.at)}{out && <Tick m={m} />}
        </p>
        {m.status === 'failed' && <p className="text-[11px] text-red-700">{m.error} <button type="button" onClick={() => onRetry(m.id)} className="inline-flex items-center gap-0.5 font-semibold underline"><RotateCcw className="h-3 w-3" />Reenviar</button></p>}
      </div>
    </li>
  )
}

function Thread({ id, me, onBack }: { id: number; me: WaMe; onBack: () => void }) {
  const qc = useQueryClient()
  const [text, setText] = useState('')
  const [side, setSide] = useState(false)
  const end = useRef<HTMLLIElement>(null)
  const r = useQuery({ queryKey: ['wa-conv', id], queryFn: () => wa<{ data: WaConvDetail }>(`/conversations/${id}`) })
  const quick = useQuery({ queryKey: ['wa-quick'], queryFn: () => wa<{ data: { id: number; shortcut: string; body: string }[] }>('/quick-replies'), staleTime: 60000 })
  const agents = useQuery({ queryKey: ['wa-agents'], queryFn: () => wa<{ data: WaAgent[] }>('/agents'), staleTime: 30000 })
  const done = () => { void qc.invalidateQueries({ queryKey: ['wa-conv', id] }); void qc.invalidateQueries({ queryKey: ['wa-convs'] }) }
  const send = useMutation({ mutationFn: (t: string) => wa(`/conversations/${id}/messages`, { method: 'POST', body: { text: t } }), onSuccess: () => { setText(''); done() }, onError: done })
  const act = useMutation({ mutationFn: ([path, body]: [string, unknown?]) => wa(path, { method: 'POST', body }), onSuccess: done })
  const msgs = r.data?.data.messages
  useEffect(() => { end.current?.scrollIntoView({ block: 'end' }) }, [msgs?.length])
  const suggestions = useMemo(() => {
    const m = text.match(/^\/(\S*)$/)
    return m ? (quick.data?.data ?? []).filter((x) => x.shortcut.startsWith(m[1])).slice(0, 6) : []
  }, [text, quick.data])

  if (r.isLoading) return <Loading />
  if (r.error) return <div className="p-3"><ErrorState error={r.error} /></div>
  const d = r.data!.data
  const mine = me.agent && d.agent?.id === me.agent.id
  const others = (agents.data?.data ?? []).filter((a) => a.active && a.id !== d.agent?.id)

  return (
    <div className="flex min-h-0 flex-1">
      <div className="flex min-h-0 flex-1 flex-col">
        <div className="flex flex-wrap items-center gap-2 border-b border-black/5 bg-white px-3 py-2 dark:border-white/10 dark:bg-neutral-900">
          <button type="button" onClick={onBack} className="rounded p-1 md:hidden" aria-label="Voltar à lista"><ArrowLeft className="h-4 w-4" /></button>
          <button type="button" onClick={() => setSide(!side)} className="min-w-0 text-left">
            <p className="truncate font-bold">{d.contact.name}</p>
            <p className="text-xs text-neutral-500">{phoneFmt(d.contact.phone)} · {STATUS_LABEL[d.status]}{d.agent ? ` com ${d.agent.name}` : ''}</p>
          </button>
          <div className="ml-auto flex flex-wrap gap-1">
            {me.agent && d.status !== 'closed' && !mine && <button type="button" className={btnDark} disabled={act.isPending} onClick={() => act.mutate([`/conversations/${id}/take`])}>Assumir</button>}
            {(mine || me.is_admin) && d.status === 'assigned' && others.length > 0 && (
              <select aria-label="Transferir para" className={`${inp} w-auto py-1 text-xs`} value="" onChange={(e) => e.target.value && act.mutate([`/conversations/${id}/assign`, { agent_id: Number(e.target.value) }])}>
                <option value="">Transferir…</option>{others.map((a) => <option key={a.id} value={a.id}>{a.name}{a.online ? '' : ' (ausente)'}</option>)}
              </select>)}
            {(mine || me.is_admin) && d.status === 'assigned' && <button type="button" className={btnLine} onClick={() => act.mutate([`/conversations/${id}/release`])}>Devolver à fila</button>}
            {d.status !== 'closed' && <button type="button" className={btnLine} onClick={() => act.mutate([`/conversations/${id}/close`, { reason: 'resolvido' }])}>Encerrar</button>}
            <button type="button" className={`${btnLine} lg:hidden`} onClick={() => setSide(!side)}>Ficha</button>
          </div>
        </div>
        {act.error && <div className="px-3 pt-2"><ErrorState error={act.error} /></div>}
        <ol className="min-h-0 flex-1 space-y-1.5 overflow-y-auto bg-[#efeae2] p-3 dark:bg-neutral-950" aria-live="polite">
          {d.messages.map((m) => <Bubble key={m.id} m={m} onRetry={(mid) => act.mutate([`/messages/${mid}/retry`])} />)}
          <li ref={end} />
        </ol>
        {d.can_reply ? (
          <form className="relative border-t border-black/5 bg-white p-2 dark:border-white/10 dark:bg-neutral-900" onSubmit={(e) => { e.preventDefault(); if (text.trim()) send.mutate(text) }}>
            {suggestions.length > 0 && (
              <ul className="absolute bottom-full left-2 right-2 mb-1 overflow-hidden rounded-lg bg-white shadow-lg ring-1 ring-black/10 dark:bg-neutral-800">
                {suggestions.map((s) => <li key={s.id}><button type="button" onClick={() => setText(s.body)} className="block w-full px-3 py-1.5 text-left text-sm hover:bg-emerald-50 dark:hover:bg-emerald-900/30"><b>/{s.shortcut}</b> <span className="text-neutral-500">{s.body.slice(0, 80)}</span></button></li>)}
              </ul>)}
            {send.error && <p className="mb-1 text-xs text-red-700">{(send.error as Error).message}</p>}
            {d.status !== 'assigned' && <p className="mb-1 text-xs text-neutral-500">Ao responder, a conversa passa para você{d.status === 'bot' ? ' e o robô para de responder' : ''}.</p>}
            <div className="flex items-end gap-2">
              <textarea value={text} onChange={(e) => setText(e.target.value)} rows={2} maxLength={4000} placeholder="Mensagem (digite / para respostas rápidas)" className={`${inp} resize-none`} aria-label="Mensagem"
                onKeyDown={(e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); if (text.trim()) send.mutate(text) } }} />
              <button type="submit" disabled={!text.trim() || send.isPending} className={`${btnDark} h-10 px-3`} aria-label="Enviar"><Send className="h-4 w-4" /></button>
            </div>
          </form>
        ) : (
          <p className="flex items-center gap-1 border-t border-black/5 bg-white p-3 text-xs text-neutral-500 dark:bg-neutral-900"><Lock className="h-3 w-3" />
            {d.contact.blocked ? 'Contato bloqueado no CRM.' : 'Só atendentes cadastrados respondem. O administrador vê as conversas.'}</p>
        )}
      </div>
      <ContactSide d={d} me={me} open={side} onClose={() => setSide(false)} onChanged={done} />
    </div>
  )
}

function ContactSide({ d, me, open, onClose, onChanged }: { d: WaConvDetail; me: WaMe; open: boolean; onClose: () => void; onChanged: () => void }) {
  const c = d.contact
  const [name, setName] = useState(c.display_name)
  const [tag, setTag] = useState('')
  const [note, setNote] = useState('')
  useEffect(() => { setName(c.display_name) }, [c.id, c.display_name])
  const patch = useMutation({ mutationFn: (b: object) => wa(`/contacts/${c.id}`, { method: 'PATCH', body: b }), onSuccess: onChanged })
  const addNote = useMutation({ mutationFn: () => wa(`/contacts/${c.id}/notes`, { method: 'POST', body: { body: note } }), onSuccess: () => { setNote(''); onChanged() } })
  return (
    <aside className={`${open ? 'fixed inset-y-0 right-0 z-30 w-80 shadow-xl' : 'hidden'} overflow-y-auto border-l border-black/5 bg-white p-3 text-sm lg:static lg:block lg:w-80 lg:shadow-none dark:border-white/10 dark:bg-neutral-900`}>
      <div className="flex items-center"><h2 className="font-black">Ficha do contato</h2><button type="button" onClick={onClose} className="ml-auto text-xs underline lg:hidden">Fechar</button></div>
      <p className="mt-1 text-neutral-500">{phoneFmt(c.phone)}{c.push_name ? ` · no WhatsApp: ${c.push_name}` : ''}</p>
      <label className="mt-3 block text-xs font-semibold">Nome no CRM
        <span className="flex gap-1"><input value={name} onChange={(e) => setName(e.target.value)} maxLength={120} className={inp} />
          <button type="button" className={btnLine} disabled={name === c.display_name} onClick={() => patch.mutate({ display_name: name })}>Salvar</button></span></label>
      <label className="mt-2 block text-xs font-semibold">Etapa do funil
        <select value={c.stage} onChange={(e) => patch.mutate({ stage: e.target.value })} className={inp}>
          {Object.entries(me.stages).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></label>
      <div className="mt-2 text-xs font-semibold">Etiquetas</div>
      <div className="mt-1 flex flex-wrap gap-1">
        {c.tags.map((t) => <button key={t} type="button" title="Remover" onClick={() => patch.mutate({ tags: c.tags.filter((x) => x !== t) })} className="rounded-full bg-emerald-100 px-2 py-0.5 text-xs dark:bg-emerald-900/40">{t} ×</button>)}
        <form onSubmit={(e) => { e.preventDefault(); if (tag.trim()) { patch.mutate({ tags: [...c.tags, tag] }); setTag('') } }}>
          <input value={tag} onChange={(e) => setTag(e.target.value)} placeholder="+ etiqueta" maxLength={24} className="w-24 rounded-full border border-neutral-300 px-2 py-0.5 text-xs dark:border-neutral-700 dark:bg-neutral-900" aria-label="Nova etiqueta" /></form>
      </div>
      <div className="mt-3 space-y-1 text-xs">
        <label className="flex items-center gap-2"><input type="checkbox" checked={c.opted_out} onChange={(e) => patch.mutate({ opted_out: e.target.checked })} /> Não quer respostas automáticas</label>
        <label className="flex items-center gap-2"><input type="checkbox" checked={c.blocked} onChange={(e) => patch.mutate({ blocked: e.target.checked })} /> Bloqueado no CRM (ignora mensagens)</label>
      </div>
      {patch.error && <ErrorState error={patch.error} />}
      <h3 className="mt-4 font-bold">Notas internas</h3>
      <p className="text-xs text-neutral-500">O cliente não vê.</p>
      <form className="mt-1 flex gap-1" onSubmit={(e) => { e.preventDefault(); if (note.trim()) addNote.mutate() }}>
        <input value={note} onChange={(e) => setNote(e.target.value)} maxLength={2000} className={inp} placeholder="Ex.: quer cozinha em L" aria-label="Nova nota" />
        <button type="submit" className={btnLine} disabled={!note.trim()}>Anotar</button></form>
      <ul className="mt-2 space-y-1">{d.notes.map((n) => <li key={n.id} className={`${box} p-2 text-xs`}><p className="whitespace-pre-wrap">{n.body}</p><p className="text-neutral-500">{n.author} · {new Date(n.at).toLocaleString('pt-BR')}</p></li>)}</ul>
      <h3 className="mt-4 font-bold">Atendimentos anteriores</h3>
      <ul className="mt-1 space-y-0.5 text-xs text-neutral-600 dark:text-neutral-400">{d.history.map((h) => <li key={h.id}>#{h.id} · {new Date(h.opened_at).toLocaleDateString('pt-BR')} · {me.topics[h.topic] ?? h.topic} · {STATUS_LABEL[h.status]}{h.close_reason ? ` (${h.close_reason})` : ''}</li>)}</ul>
    </aside>
  )
}
