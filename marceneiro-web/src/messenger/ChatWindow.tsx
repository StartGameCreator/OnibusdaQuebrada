import { useEffect, useLayoutEffect, useRef, useState, type FormEvent, type KeyboardEvent } from 'react'
import { useInfiniteQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { Check, CheckCheck, Flag, Minus, MoreHorizontal, Pencil, Send, Trash2, X } from 'lucide-react'
import { messengerApi } from './api'
import { Avatar, PresenceLines } from './Presence'
import { useMessengerUi } from './store'
import type { Message } from './types'

const REASONS: [string, string][] = [['harassment', 'Assédio ou ameaça'], ['scam', 'Golpe ou fraude'], ['spam', 'Spam'], ['minor_safety', 'Risco a menor de idade'], ['hate', 'Discurso de ódio'], ['other', 'Outro']]
const time = (iso: string) => new Date(iso).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })
const day = (iso: string) => new Date(iso).toLocaleDateString('pt-BR', { weekday: 'short', day: '2-digit', month: 'short' })

/** Janela de conversa (acoplada no rodapé no desktop, tela cheia no celular). */
export function ChatWindow({ id, myId, realtime }: { id: number; myId: number; realtime: boolean }) {
  const ui = useMessengerUi()
  const minimized = ui.minimized.includes(id)
  const qc = useQueryClient()
  const key = ['msgr', 'messages', id]
  const q = useInfiniteQuery({
    queryKey: key,
    initialPageParam: undefined as number | undefined,
    queryFn: ({ pageParam }) => messengerApi.messages(id, pageParam),
    getNextPageParam: (last) => (last.data.length >= 40 ? last.data[0]?.id : undefined),
    refetchInterval: realtime ? false : 8_000,
  })
  const pages = q.data?.pages ?? []
  const meta = pages[0]?.meta
  const person = meta?.person
  const messages: Message[] = [...pages].reverse().flatMap((p) => p.data)
  const [text, setText] = useState('')
  const [editing, setEditing] = useState<Message | null>(null)
  const [menu, setMenu] = useState(false)
  const [reporting, setReporting] = useState<number | null | undefined>(undefined)  // undefined = fechado; null = conversa; n = mensagem
  const [reason, setReason] = useState('harassment')
  const [alsoBlock, setAlsoBlock] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const scroller = useRef<HTMLDivElement>(null)
  const lastId = messages[messages.length - 1]?.id ?? 0
  const typingAt = ui.typing[id] ?? 0
  const [, tick] = useState(0)
  useEffect(() => { if (!typingAt) return; const t = setTimeout(() => tick((n) => n + 1), 4000); return () => clearTimeout(t) }, [typingAt])
  const otherTyping = Date.now() - typingAt < 4000

  useLayoutEffect(() => { scroller.current?.scrollTo({ top: scroller.current.scrollHeight }) }, [lastId, minimized])
  useEffect(() => {
    const last = messages[messages.length - 1]
    if (last && !minimized && last.sender_id !== myId && document.visibilityState === 'visible') {
      void messengerApi.read(id, last.id).then(() => qc.invalidateQueries({ queryKey: ['msgr', 'summary'] }))
    }
  }, [lastId, minimized]) // eslint-disable-line react-hooks/exhaustive-deps

  const refresh = () => { void qc.invalidateQueries({ queryKey: key }); void qc.invalidateQueries({ queryKey: ['msgr', 'conversations'] }) }
  const send = useMutation({
    mutationFn: (body: string) => (editing ? messengerApi.edit(editing.id, body) : messengerApi.send(id, body)),
    onSuccess: () => { setText(''); setEditing(null); setError(null); refresh() },
    onError: (e: Error) => setError(e.message),
  })
  const del = useMutation({ mutationFn: (mid: number) => messengerApi.remove(mid), onSuccess: refresh })
  const report = useMutation({
    mutationFn: () => messengerApi.report(id, { message_id: reporting ?? undefined, reason, block: alsoBlock }),
    onSuccess: () => { setReporting(undefined); void qc.invalidateQueries({ queryKey: ['msgr'] }); if (alsoBlock) ui.closeConversation(id) },
  })
  const typed = useRef(0)
  const onChange = (v: string) => {
    setText(v)
    if (Date.now() - typed.current > 3000 && v.trim()) { typed.current = Date.now(); void messengerApi.typing(id).catch(() => {}) }
  }
  const submit = (e?: FormEvent) => { e?.preventDefault(); const b = text.trim(); if (b && !send.isPending) send.mutate(b) }
  const onKey = (e: KeyboardEvent<HTMLTextAreaElement>) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); submit() } if (e.key === 'Escape' && editing) { setEditing(null); setText('') } }
  const canSend = person?.connection.status === 'accepted'
  const editable = (m: Message) => m.sender_id === myId && !m.deleted && Date.now() - new Date(m.created_at).getTime() < 15 * 60_000

  return (
    <section aria-label={`Conversa com ${person?.name ?? ''}`} className={`pointer-events-auto flex flex-col overflow-hidden bg-white text-neutral-900 shadow-2xl ring-1 ring-black/10 max-lg:fixed max-lg:inset-0 max-lg:z-[80] lg:w-[340px] lg:rounded-t-xl ${minimized ? 'lg:h-12' : 'lg:h-[460px]'}`}>
      <header className="flex items-center gap-2 border-b border-neutral-200 px-2 py-1.5">
        <button className="flex min-w-0 flex-1 items-center gap-2 rounded-lg p-1 text-left hover:bg-neutral-50" onClick={() => (minimized ? ui.toggleMinimize(id) : person && ui.showProfile(person.user_id))}>
          {person && <Avatar person={person} presence={person.presence} size={32} />}
          <span className="min-w-0">
            <span className="block truncate text-sm font-bold">{person?.name ?? 'Conversa'}</span>
            <PresenceLines presence={person?.presence} compact />
          </span>
        </button>
        <button onClick={() => setMenu(!menu)} className="rounded-full p-1.5 hover:bg-neutral-100" aria-label="Mais opções"><MoreHorizontal size={18} /></button>
        <button onClick={() => ui.toggleMinimize(id)} className="rounded-full p-1.5 hover:bg-neutral-100 max-lg:hidden" aria-label={minimized ? 'Expandir' : 'Minimizar'}><Minus size={18} /></button>
        <button onClick={() => ui.closeConversation(id)} className="rounded-full p-1.5 hover:bg-neutral-100" aria-label="Fechar conversa"><X size={18} /></button>
      </header>
      {menu && !minimized && (
        <div className="border-b border-neutral-200 bg-neutral-50 p-2 text-sm">
          <button className="block w-full rounded px-2 py-1.5 text-left hover:bg-white" onClick={() => { void messengerApi.state(id, { archived: true }).then(refresh); ui.closeConversation(id) }}>Arquivar conversa</button>
          <button className="block w-full rounded px-2 py-1.5 text-left hover:bg-white" onClick={() => { void messengerApi.state(id, { clear: true }).then(refresh); setMenu(false) }}>Limpar histórico (só para mim)</button>
          <button className="flex w-full items-center gap-1 rounded px-2 py-1.5 text-left text-red-700 hover:bg-white" onClick={() => { setReporting(null); setMenu(false) }}><Flag size={14} /> Denunciar conversa</button>
        </div>
      )}
      {!minimized && (
        <>
          <div ref={scroller} className="min-h-0 flex-1 space-y-1 overflow-y-auto px-3 py-2">
            {q.hasNextPage && <button className="mx-auto block text-xs font-semibold text-neutral-500 underline" onClick={() => void q.fetchNextPage()}>Mensagens anteriores</button>}
            {meta?.has_teen && <p className="mx-auto my-2 w-fit rounded-full bg-amber-50 px-3 py-1 text-center text-[11px] text-amber-900">Conversa protegida: links e contatos ficam bloqueados.</p>}
            {messages.map((m, i) => {
              const mine = m.sender_id === myId
              const newDay = i === 0 || day(messages[i - 1].created_at) !== day(m.created_at)
              return (
                <div key={m.id}>
                  {newDay && <p className="my-2 text-center text-[11px] font-semibold uppercase text-neutral-400">{day(m.created_at)}</p>}
                  <div className={`group flex items-end gap-1 ${mine ? 'justify-end' : ''}`}>
                    {mine && !m.deleted && (
                      <span className="flex opacity-0 transition-opacity group-focus-within:opacity-100 group-hover:opacity-100">
                        {editable(m) && <button className="rounded p-1 text-neutral-400 hover:text-neutral-900" aria-label="Editar" onClick={() => { setEditing(m); setText(m.body ?? '') }}><Pencil size={13} /></button>}
                        <button className="rounded p-1 text-neutral-400 hover:text-red-600" aria-label="Apagar" onClick={() => del.mutate(m.id)}><Trash2 size={13} /></button>
                      </span>
                    )}
                    <div className={`max-w-[78%] whitespace-pre-wrap break-words rounded-2xl px-3 py-1.5 text-sm ${m.deleted ? 'italic text-neutral-400 ring-1 ring-neutral-200' : mine ? 'rounded-br-md bg-neutral-900 text-white' : 'rounded-bl-md bg-neutral-100'}`}>
                      {m.deleted ? 'Mensagem apagada' : m.body}
                      <span className={`ml-2 inline-flex items-center gap-0.5 align-bottom text-[10px] ${mine && !m.deleted ? 'text-neutral-400' : 'text-neutral-400'}`}>
                        {m.edited && !m.deleted && 'editada · '}{time(m.created_at)}
                        {mine && !m.deleted && (meta && meta.other_read_id >= m.id ? <CheckCheck size={12} className="text-[#38bdf8]" aria-label="vista" /> : <Check size={12} aria-label="enviada" />)}
                      </span>
                    </div>
                    {!mine && !m.deleted && <button className="rounded p-1 text-neutral-300 opacity-0 hover:text-red-600 group-hover:opacity-100" aria-label="Denunciar mensagem" onClick={() => setReporting(m.id)}><Flag size={12} /></button>}
                  </div>
                </div>
              )
            })}
            {otherTyping && <p className="text-xs italic text-neutral-500">{person?.name.split(' ')[0]} está digitando…</p>}
          </div>
          {reporting !== undefined && (
            <div className="border-t border-neutral-200 bg-red-50 p-3 text-sm">
              <p className="font-semibold">Denunciar {reporting ? 'mensagem' : 'conversa'}</p>
              <p className="text-xs text-neutral-600">A moderação verá só as últimas mensagens até este ponto.</p>
              <select className="mt-2 w-full rounded-lg border border-neutral-300 px-2 py-1.5" value={reason} onChange={(e) => setReason(e.target.value)}>{REASONS.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select>
              <label className="mt-2 flex items-center gap-2 text-xs"><input type="checkbox" checked={alsoBlock} onChange={(e) => setAlsoBlock(e.target.checked)} /> Bloquear esta pessoa também</label>
              <div className="mt-2 flex justify-end gap-2"><button className="rounded-full border px-3 py-1" onClick={() => setReporting(undefined)}>Cancelar</button><button className="rounded-full bg-red-600 px-3 py-1 font-semibold text-white" onClick={() => report.mutate()} disabled={report.isPending}>Enviar denúncia</button></div>
            </div>
          )}
          {error && <p role="alert" className="border-t border-red-200 bg-red-50 px-3 py-1.5 text-xs text-red-800">{error}</p>}
          {canSend ? (
            <form onSubmit={submit} className="flex items-end gap-2 border-t border-neutral-200 p-2 pb-[max(0.5rem,env(safe-area-inset-bottom))]">
              <div className="min-w-0 flex-1">
                {editing && <p className="mb-1 flex items-center justify-between text-[11px] text-neutral-500">Editando mensagem <button type="button" className="underline" onClick={() => { setEditing(null); setText('') }}>cancelar</button></p>}
                <textarea rows={1} value={text} onChange={(e) => onChange(e.target.value)} onKeyDown={onKey} maxLength={2000} placeholder="Escreva uma mensagem…" aria-label="Mensagem"
                  className="max-h-28 min-h-10 w-full resize-none rounded-2xl border border-neutral-300 bg-neutral-50 px-3 py-2 text-sm focus:border-neutral-900 focus:outline-none" />
              </div>
              <button className="grid size-10 shrink-0 place-items-center rounded-full bg-[#FFD500] text-neutral-900 disabled:opacity-40" disabled={!text.trim() || send.isPending} aria-label="Enviar"><Send size={18} /></button>
            </form>
          ) : person && <p className="border-t border-neutral-200 p-3 text-center text-xs text-neutral-500">Vocês não são mais conexões: a conversa ficou só para leitura.</p>}
        </>
      )}
    </section>
  )
}
