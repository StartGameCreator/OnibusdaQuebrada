import { useCallback, useEffect, useRef, useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, Ban, FileText, Flag, Mic, Paperclip, Search, Send, Square, UserPlus, Users, X } from 'lucide-react'
import { api, API_URL, ApiError } from '@/services/api'
import { getEcho } from '@/services/realtime'
import { useAuthStore } from '@/stores/authStore'
import { Empty, ErrorState, Loading } from '@/components/States'

interface Room { id: number; type: 'direct' | 'group'; scope: string; name: string; other_user_id: number | null; can_post: boolean; unread: number; last_message: { body: string; sender_name: string | null; created_at: string } | null }
interface Group { scope: string; scope_id: number; name: string; joined: boolean }
interface Person { id: number; name: string; companies: Array<{ company: string | null; position: string }> }
interface Msg {
  id: number; sender_id: number | null; sender_name: string | null; kind: string; body: string | null
  attachment: { kind: string; url: string; name: string | null; mime: string } | null
  reply_to: { id: number; body: string | null; sender_name: string | null } | null
  is_announcement: boolean; read: boolean | null; created_at: string
}

const SCOPE_LABEL: Record<string, string> = { company: 'Equipe', official: 'Comunicados', line: 'Linha', terminal: 'Terminal', city: 'Cidade', custom: 'Grupo' }
const REASONS: Record<string, string> = { harassment: 'Assédio ou ofensa', spam: 'Spam', violence: 'Violência ou ameaça', privacy: 'Exposição de dados pessoais', fake: 'Informação falsa', other: 'Outro' }

/** Rede de comunicação dos profissionais: conversas, grupos, mídias, busca, denúncia e bloqueio. */
export function NetworkPage() {
  const [roomId, setRoomId] = useState<number | null>(null)
  const [panel, setPanel] = useState<'rooms' | 'groups' | 'people' | 'search'>('rooms')
  const rooms = useQuery({ queryKey: ['network', 'rooms'], queryFn: () => api<{ data: Room[] }>('/network/rooms'), refetchInterval: 20_000 })

  if (rooms.isLoading) return <Loading />
  if (rooms.error) return <ErrorState error={rooms.error} />
  const current = rooms.data?.data.find((r) => r.id === roomId) ?? null

  return (
    <div className="grid min-h-[70vh] gap-3 md:grid-cols-[320px_1fr]">
      <aside className={`surface flex flex-col p-2 ${current ? 'hidden md:flex' : ''}`}>
        <div className="grid grid-cols-4 gap-1 pb-2">
          {([['rooms', 'Conversas'], ['groups', 'Grupos'], ['people', 'Pessoas'], ['search', 'Buscar']] as const).map(([id, label]) => (
            <button key={id} onClick={() => setPanel(id)} className={`min-h-10 rounded-lg text-xs font-semibold ${panel === id ? 'bg-brand text-ink' : 'bg-black/5 dark:bg-white/10'}`}>{label}</button>
          ))}
        </div>
        {panel === 'rooms' && <RoomList rooms={rooms.data?.data ?? []} onOpen={setRoomId} />}
        {panel === 'groups' && <GroupDirectory onJoined={(id) => { setRoomId(id); setPanel('rooms') }} />}
        {panel === 'people' && <PeopleDirectory onOpen={(id) => { setRoomId(id); setPanel('rooms') }} />}
        {panel === 'search' && <MessageSearch onOpen={setRoomId} />}
      </aside>
      <section className={`surface flex min-h-[70vh] flex-col p-2 ${current ? '' : 'hidden md:flex'}`}>
        {current ? <ChatView room={current} onBack={() => setRoomId(null)} /> : <Empty title="Escolha uma conversa">Não use a rede enquanto dirige — o envio fica bloqueado com o ônibus em movimento.</Empty>}
      </section>
    </div>
  )
}

function RoomList({ rooms, onOpen }: { rooms: Room[]; onOpen: (id: number) => void }) {
  if (!rooms.length) return <Empty title="Nenhuma conversa">Entre em grupos ou fale com colegas em "Pessoas".</Empty>
  return (
    <ul className="flex-1 overflow-y-auto">
      {rooms.map((r) => (
        <li key={r.id}>
          <button onClick={() => onOpen(r.id)} className="w-full rounded-xl p-3 text-left hover:bg-black/5 dark:hover:bg-white/10">
            <span className="flex items-center justify-between gap-2">
              <span className="truncate font-semibold">{r.type === 'group' && <span className="mr-1 text-[10px] uppercase text-neutral-500">{SCOPE_LABEL[r.scope]}</span>}{r.name}</span>
              {r.unread > 0 && <span className="rounded-full bg-alert px-2 text-xs font-bold text-white">{r.unread}</span>}
            </span>
            <span className="block truncate text-xs text-neutral-500">{r.last_message ? `${r.last_message.sender_name ?? ''}: ${r.last_message.body}` : 'Sem mensagens'}</span>
          </button>
        </li>
      ))}
    </ul>
  )
}

function GroupDirectory({ onJoined }: { onJoined: (roomId: number) => void }) {
  const qc = useQueryClient()
  const groups = useQuery({ queryKey: ['network', 'groups'], queryFn: () => api<{ data: Group[] }>('/network/groups') })
  const join = useMutation({
    mutationFn: (g: Group) => api<{ data: { id: number } }>('/network/groups/join', { method: 'POST', body: { scope: g.scope, scope_id: g.scope_id } }),
    onSuccess: (res) => { qc.invalidateQueries({ queryKey: ['network'] }); onJoined(res.data.id) },
  })
  return (
    <ul className="flex-1 space-y-1 overflow-y-auto">
      {groups.data?.data.map((g) => (
        <li key={`${g.scope}-${g.scope_id}`} className="flex items-center justify-between gap-2 rounded-xl p-2 text-sm">
          <span><span className="text-[10px] uppercase text-neutral-500">{SCOPE_LABEL[g.scope]}</span><br />{g.name}</span>
          {g.joined ? <span className="text-xs text-live">Participando</span> : <button className="btn-primary min-h-9 px-3 text-xs" onClick={() => join.mutate(g)}><Users size={14} /> Entrar</button>}
        </li>
      ))}
    </ul>
  )
}

function PeopleDirectory({ onOpen }: { onOpen: (roomId: number) => void }) {
  const qc = useQueryClient()
  const [q, setQ] = useState('')
  const people = useQuery({ queryKey: ['network', 'people', q], queryFn: () => api<{ data: Person[] }>(`/network/directory?q=${encodeURIComponent(q)}`) })
  const open = useMutation({
    mutationFn: (id: number) => api<{ data: { id: number } }>(`/network/direct/${id}`, { method: 'POST' }),
    onSuccess: (res) => { qc.invalidateQueries({ queryKey: ['network', 'rooms'] }); onOpen(res.data.id) },
  })
  return (
    <div className="flex flex-1 flex-col gap-2 overflow-hidden">
      <input className="field min-h-10 text-sm" placeholder="Nome do colega" value={q} onChange={(e) => setQ(e.target.value)} />
      <ul className="flex-1 overflow-y-auto">
        {people.data?.data.map((p) => (
          <li key={p.id} className="flex items-center justify-between gap-2 rounded-xl p-2 text-sm">
            <span><strong>{p.name}</strong><br /><span className="text-xs text-neutral-500">{p.companies.map((c) => c.company).join(', ')}</span></span>
            <button className="btn-ghost min-h-9 px-2" onClick={() => open.mutate(p.id)} aria-label={`Conversar com ${p.name}`}><UserPlus size={16} /></button>
          </li>
        ))}
      </ul>
      {open.error && <p role="alert" className="text-xs text-alert">{(open.error as ApiError).message}</p>}
    </div>
  )
}

function MessageSearch({ onOpen }: { onOpen: (roomId: number) => void }) {
  const [q, setQ] = useState('')
  const res = useQuery({ queryKey: ['network', 'search', q], enabled: q.length >= 2, queryFn: () => api<{ data: Array<Msg & { room_id: number; room_name: string | null }> }>(`/network/search?q=${encodeURIComponent(q)}`) })
  return (
    <div className="flex flex-1 flex-col gap-2 overflow-hidden">
      <label className="relative"><Search size={14} className="absolute left-3 top-1/2 -translate-y-1/2" /><input className="field min-h-10 pl-8 text-sm" placeholder="Buscar nas mensagens" value={q} onChange={(e) => setQ(e.target.value)} /></label>
      <ul className="flex-1 overflow-y-auto text-sm">
        {res.data?.data.map((m) => (
          <li key={m.id}><button className="w-full rounded-lg p-2 text-left hover:bg-black/5" onClick={() => onOpen(m.room_id)}><strong>{m.sender_name}</strong> {m.room_name && `· ${m.room_name}`}<br /><span className="text-neutral-600">{m.body}</span></button></li>
        ))}
      </ul>
    </div>
  )
}

function ChatView({ room, onBack }: { room: Room; onBack: () => void }) {
  const qc = useQueryClient()
  const me = useAuthStore((s) => s.me)
  const end = useRef<HTMLDivElement>(null)
  const [replyTo, setReplyTo] = useState<Msg | null>(null)
  const [reporting, setReporting] = useState<Msg | null>(null)
  const key = ['network', 'messages', room.id]
  const msgs = useQuery({ queryKey: key, queryFn: () => api<{ data: Msg[] }>(`/network/rooms/${room.id}/messages`), refetchInterval: getEcho() ? false : 8000 })
  const refresh = useCallback(() => { qc.invalidateQueries({ queryKey: key }); qc.invalidateQueries({ queryKey: ['network', 'rooms'] }) }, [qc, room.id]) // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    const echo = getEcho()
    if (!echo) return
    const name = `chat.room.${room.id}`
    echo.private(name).listen('.chat.message', refresh)
    return () => echo.leave(name)
  }, [room.id, refresh])
  useEffect(() => { end.current?.scrollIntoView({ block: 'end' }) }, [msgs.data])

  const block = useMutation({ mutationFn: () => api(`/network/blocks/${room.other_user_id}`, { method: 'POST' }), onSuccess: onBack })

  return (
    <>
      <header className="flex items-center gap-2 border-b border-black/5 pb-2 dark:border-white/10">
        <button className="btn-ghost min-h-10 px-2 md:hidden" onClick={onBack} aria-label="Voltar"><ArrowLeft size={18} /></button>
        <p className="flex-1 truncate font-bold">{room.name}</p>
        {room.type === 'direct' && room.other_user_id && (
          <button className="btn-ghost min-h-9 px-2 text-xs text-alert" onClick={() => window.confirm('Bloquear este profissional? Vocês não poderão trocar mensagens.') && block.mutate()}><Ban size={14} /> Bloquear</button>
        )}
      </header>
      <div className="flex-1 space-y-2 overflow-y-auto py-3">
        {msgs.isLoading && <Loading />}
        {msgs.data?.data.map((m) => {
          const mine = m.sender_id === me?.id
          return (
            <div key={m.id} className={`group flex ${mine ? 'justify-end' : 'justify-start'}`}>
              <div className={`max-w-[85%] rounded-2xl px-3 py-2 text-sm ${m.is_announcement ? 'border-2 border-brand' : ''} ${mine ? 'bg-brand text-ink' : 'bg-black/5 dark:bg-white/10'}`}>
                {!mine && <p className="text-xs font-bold">{m.sender_name}</p>}
                {m.reply_to && <p className="mb-1 border-l-2 border-current pl-2 text-xs opacity-70">{m.reply_to.sender_name}: {m.reply_to.body ?? '—'}</p>}
                <Attachment a={m.attachment} />
                {m.body && <p className={`whitespace-pre-line ${m.kind === 'system' ? 'italic opacity-60' : ''}`}>{m.body}</p>}
                <p className="mt-0.5 flex items-center gap-2 text-[10px] opacity-60">
                  {new Date(m.created_at).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}
                  {mine && m.read !== null && (m.read ? '· lida' : '· enviada')}
                  {m.kind !== 'system' && <button className="underline" onClick={() => setReplyTo(m)}>responder</button>}
                  {!mine && m.kind !== 'system' && <button aria-label="Denunciar" onClick={() => setReporting(m)}><Flag size={10} /></button>}
                </p>
              </div>
            </div>
          )
        })}
        <div ref={end} />
      </div>
      {room.can_post ? <Composer roomId={room.id} replyTo={replyTo} onClearReply={() => setReplyTo(null)} onSent={refresh} /> : <p className="p-2 text-center text-xs text-neutral-500">Canal de comunicados: somente a gestão da empresa publica.</p>}
      {reporting && <ReportDialog msg={reporting} onClose={() => setReporting(null)} />}
    </>
  )
}

function Attachment({ a }: { a: Msg['attachment'] }) {
  if (!a) return null
  if (a.kind === 'image') return <a href={a.url} target="_blank" rel="noopener noreferrer"><img src={a.url} alt="Foto enviada" className="mb-1 max-h-64 rounded-lg" /></a>
  if (a.kind === 'audio') return <audio controls src={a.url} className="mb-1 w-60" preload="none" />
  if (a.kind === 'video') return <video controls src={a.url} className="mb-1 max-h-64 rounded-lg" preload="metadata" />
  return <a href={a.url} className="mb-1 flex items-center gap-1 underline" target="_blank" rel="noopener noreferrer"><FileText size={14} /> {a.name ?? 'Documento'}</a>
}

function Composer({ roomId, replyTo, onClearReply, onSent }: { roomId: number; replyTo: Msg | null; onClearReply: () => void; onSent: () => void }) {
  const [body, setBody] = useState('')
  const [recording, setRecording] = useState<MediaRecorder | null>(null)
  const startedAt = useRef(0)
  const fileInput = useRef<HTMLInputElement>(null)

  const send = useMutation({
    mutationFn: async (p: { body?: string; file?: Blob; filename?: string; kind?: string; duration?: number }) => {
      const form = new FormData()
      if (p.body) form.append('body', p.body)
      if (p.file) form.append('file', p.file, p.filename ?? 'arquivo')
      if (p.kind) form.append('kind', p.kind)
      if (p.duration) form.append('duration_s', String(p.duration))
      if (replyTo) form.append('reply_to_id', String(replyTo.id))
      const res = await fetch(`${API_URL}/network/rooms/${roomId}/messages`, { method: 'POST', body: form, headers: { Accept: 'application/json', Authorization: `Bearer ${useAuthStore.getState().token}` } })
      const data = await res.json().catch(() => ({}))
      if (!res.ok) throw new ApiError(res.status, data.error ?? 'send', data.message ?? 'Não foi possível enviar.')
      return data
    },
    onSuccess: () => { setBody(''); onClearReply(); onSent() },
  })

  const submit = (e: FormEvent) => { e.preventDefault(); if (body.trim()) send.mutate({ body }) }

  // Gravação de áudio (MediaRecorder), conforme suporte do aparelho
  const toggleRecording = async () => {
    if (recording) { recording.stop(); return }
    if (!navigator.mediaDevices || typeof MediaRecorder === 'undefined') { window.alert('Gravação de áudio não suportada neste aparelho.'); return }
    const stream = await navigator.mediaDevices.getUserMedia({ audio: true })
    const rec = new MediaRecorder(stream)
    const chunks: Blob[] = []
    rec.ondataavailable = (e) => chunks.push(e.data)
    rec.onstop = () => {
      stream.getTracks().forEach((t) => t.stop())
      setRecording(null)
      const blob = new Blob(chunks, { type: rec.mimeType || 'audio/webm' })
      send.mutate({ file: blob, filename: `audio.${blob.type.includes('mp4') ? 'm4a' : 'webm'}`, kind: 'audio', duration: Math.round((Date.now() - startedAt.current) / 1000) })
    }
    startedAt.current = Date.now()
    rec.start()
    setRecording(rec)
    setTimeout(() => rec.state === 'recording' && rec.stop(), 120_000) // máx. 2 min
  }

  return (
    <form onSubmit={submit} className="space-y-1 border-t border-black/5 pt-2 dark:border-white/10">
      {replyTo && <p className="flex items-center justify-between rounded-lg bg-black/5 px-2 py-1 text-xs dark:bg-white/10">Respondendo {replyTo.sender_name}: {replyTo.body?.slice(0, 50)} <button type="button" onClick={onClearReply} aria-label="Cancelar resposta"><X size={12} /></button></p>}
      {send.error && <p role="alert" className="text-xs text-alert">{(send.error as ApiError).message}</p>}
      <div className="flex items-end gap-1">
        <input ref={fileInput} type="file" hidden accept="image/*,video/*,application/pdf,.docx,.xlsx,.txt" onChange={(e) => { const f = e.target.files?.[0]; if (f) send.mutate({ file: f, filename: f.name }); e.target.value = '' }} />
        <button type="button" className="btn-ghost min-h-11 px-2" onClick={() => fileInput.current?.click()} aria-label="Anexar foto, vídeo ou documento"><Paperclip size={18} /></button>
        <button type="button" className={`btn min-h-11 px-2 ${recording ? 'bg-alert text-white' : 'btn-ghost'}`} onClick={toggleRecording} aria-label={recording ? 'Parar e enviar áudio' : 'Gravar áudio'}>{recording ? <Square size={18} /> : <Mic size={18} />}</button>
        <textarea className="field min-h-11 flex-1 py-2.5" rows={1} maxLength={2000} placeholder={recording ? 'Gravando… toque no quadrado para enviar' : 'Mensagem'} value={body} onChange={(e) => setBody(e.target.value)} />
        <button className="btn-primary min-h-11 px-3" disabled={!body.trim() || send.isPending} aria-label="Enviar"><Send size={18} /></button>
      </div>
    </form>
  )
}

function ReportDialog({ msg, onClose }: { msg: Msg; onClose: () => void }) {
  const [reason, setReason] = useState('harassment')
  const [details, setDetails] = useState('')
  const report = useMutation({ mutationFn: () => api<{ message: string }>(`/network/messages/${msg.id}/report`, { method: 'POST', body: { reason, details: details || null } }) })
  return (
    <div role="dialog" aria-modal="true" aria-label="Denunciar mensagem" className="fixed inset-0 z-50 grid place-items-center bg-black/50 p-4">
      <div className="surface w-full max-w-sm space-y-3 p-4">
        <h2 className="font-bold">Denunciar mensagem</h2>
        {report.isSuccess ? <p className="text-sm text-live">{report.data.message}</p> : (
          <>
            <select className="field" value={reason} onChange={(e) => setReason(e.target.value)}>{Object.entries(REASONS).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>
            <textarea className="field min-h-20 py-2" placeholder="Detalhes (opcional)" maxLength={500} value={details} onChange={(e) => setDetails(e.target.value)} />
            <button className="btn-danger w-full" onClick={() => report.mutate()} disabled={report.isPending}>Enviar denúncia</button>
          </>
        )}
        <button className="btn-ghost w-full" onClick={onClose}>Fechar</button>
      </div>
    </div>
  )
}
