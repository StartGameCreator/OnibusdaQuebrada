import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react'
import { Link, useParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, Ban, EyeOff, Flag, Lock, Reply, Send, VolumeX, X } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { getEcho } from '@/services/realtime'
import { useAuthStore } from '@/stores/authStore'
import { useChatMe } from '@/hooks/useMe'
import { Loading } from '@/components/States'
import { ChatProfileForm } from './ChatProfileForm'
import type { ChatMessage, Room } from '@/types'

const REASONS: [string, string][] = [
  ['ofensa', 'Ofensa ou discurso de ódio'], ['assedio', 'Assédio ou ameaça'], ['conteudo_sexual', 'Conteúdo sexual'],
  ['menor_em_risco', 'Alguém pode ser criança/adolescente em risco'], ['dados_pessoais', 'Expondo dados pessoais'],
  ['golpe', 'Golpe ou venda'], ['spam', 'Spam / flood'], ['outro', 'Outro motivo'],
]
const hm = (iso: string) => new Date(iso).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })

export function ChatRoomPage() {
  const { slug = '' } = useParams()
  const qc = useQueryClient()
  const token = useAuthStore((s) => s.token)
  const chatMe = useChatMe()
  const isMod = !!chatMe.data?.data.is_moderator
  const echo = getEcho()
  const key = ['chat', slug, isMod]

  const q = useQuery({
    queryKey: key,
    queryFn: () => api<{ data: { room: Room; messages: ChatMessage[]; channel: string } }>(`/radio-web/chat/rooms/${slug}/messages`),
    refetchInterval: echo ? false : 5000, // sem WebSocket, atualiza a cada 5 s
  })
  const [extra, setExtra] = useState<ChatMessage[]>([])
  const [hidden, setHidden] = useState<Record<number, boolean>>({})
  const [text, setText] = useState('')
  const [replyTo, setReplyTo] = useState<ChatMessage | null>(null)
  const [reporting, setReporting] = useState<ChatMessage | null>(null)
  const [notice, setNotice] = useState<string | null>(null)
  const bottom = useRef<HTMLDivElement>(null)
  const nearBottom = useRef(true)

  // Tempo real (canal público da sala)
  useEffect(() => {
    if (!echo) return
    const ch = echo.channel(`radio.chat.${slug}`)
    ch.listen('.message.posted', (m: ChatMessage) => setExtra((xs) => (xs.some((x) => x.id === m.id) ? xs : [...xs, m].slice(-200))))
    ch.listen('.message.hidden', (e: { id: number; hidden: boolean }) => setHidden((h) => ({ ...h, [e.id]: e.hidden })))
    return () => { echo.leave(`radio.chat.${slug}`) }
  }, [echo, slug])
  useEffect(() => { setExtra([]); setHidden({}) }, [slug])

  const messages = useMemo(() => {
    const base = q.data?.data.messages ?? []
    const ids = new Set(base.map((m) => m.id))
    return [...base, ...extra.filter((m) => !ids.has(m.id))].map((m) => (m.id in hidden ? { ...m, hidden: hidden[m.id], body: hidden[m.id] ? null : m.body ?? m.original_body ?? null } : m))
  }, [q.data, extra, hidden])

  useEffect(() => { if (nearBottom.current) bottom.current?.scrollIntoView({ block: 'end' }) }, [messages.length])

  const send = useMutation({
    mutationFn: () => api<{ data: ChatMessage }>(`/radio-web/chat/rooms/${slug}/messages`, { method: 'POST', body: { body: text, reply_to_id: replyTo?.id ?? null } }),
    onSuccess: (r) => { setText(''); setReplyTo(null); setExtra((xs) => (xs.some((x) => x.id === r.data.id) ? xs : [...xs, r.data])); nearBottom.current = true },
  })
  const report = useMutation({
    mutationFn: ({ id, reason }: { id: number; reason: string }) => api<{ message: string }>(`/radio-web/chat/messages/${id}/report`, { method: 'POST', body: { reason } }),
    onSuccess: (r) => { setReporting(null); setNotice(r.message) },
  })
  const moderate = useMutation({
    mutationFn: ({ id, action, minutes }: { id: number; action: string; minutes?: number }) => api(`/radio-web/chat/moderation/messages/${id}`, { method: 'POST', body: { action, minutes } }),
    onSuccess: () => qc.invalidateQueries({ queryKey: key }),
  })

  if (q.isLoading) return <Loading />
  if (q.error) return <p className="m-4 text-alert">{(q.error as ApiError).message}</p>
  const room = q.data!.data.room
  const profile = chatMe.data?.data.profile
  const canWrite = !!token && !!profile?.rules_accepted && !!profile.age_confirmed && !profile.banned && (!room.is_locked || isMod)

  return (
    <div className="flex h-[calc(100dvh-14rem)] flex-col lg:h-[calc(100dvh-10rem)]">
      <header className="flex items-center gap-3 border-b border-white/10 px-4 py-3">
        <Link to="/salas" aria-label="Voltar para as salas"><ArrowLeft /></Link>
        <span className="text-2xl" aria-hidden="true">{room.emoji ?? '💬'}</span>
        <div className="min-w-0">
          <h1 className="flex items-center gap-1 truncate font-bold">{room.name}{room.is_locked && <Lock size={14} />}</h1>
          <p className="truncate text-xs text-neutral-400">{room.description}{room.slow_mode_seconds > 0 && ` · 1 msg a cada ${room.slow_mode_seconds}s`}</p>
        </div>
      </header>

      <div className="flex-1 space-y-2 overflow-y-auto px-4 py-3" role="log" aria-live="polite" aria-label={`Mensagens da sala ${room.name}`}
        onScroll={(e) => { const el = e.currentTarget; nearBottom.current = el.scrollHeight - el.scrollTop - el.clientHeight < 120 }}>
        {messages.length === 0 && <p className="py-10 text-center text-sm text-neutral-400">Ninguém falou ainda. Manda o primeiro salve!</p>}
        {messages.map((m) => (
          <article key={m.id} className={`group rounded-2xl px-3 py-2 ${m.mine ? 'ml-8 bg-brand/15' : 'mr-8 bg-white/5'}`}>
            <header className="flex items-center gap-2 text-xs">
              <b style={{ color: m.color }}>{m.nickname}</b>
              <span className="text-neutral-500">{hm(m.created_at)}</span>
            </header>
            {m.reply_to && <p className="mt-1 border-l-2 border-white/20 pl-2 text-xs text-neutral-400">@{m.reply_to.nickname}: {m.reply_to.body ?? 'mensagem removida'}</p>}
            <p className={`break-words ${m.hidden ? 'italic text-neutral-500' : ''}`}>{m.hidden ? (isMod && m.original_body ? `[oculta] ${m.original_body}` : 'Mensagem removida pela moderação.') : m.body}</p>
            {token && !m.hidden && (
              <div className="mt-1 flex gap-3 text-xs text-neutral-400 opacity-100 md:opacity-0 md:group-hover:opacity-100">
                {canWrite && <button onClick={() => setReplyTo(m)} className="flex items-center gap-1"><Reply size={12} /> Responder</button>}
                {!m.mine && <button onClick={() => setReporting(m)} className="flex items-center gap-1"><Flag size={12} /> Denunciar</button>}
              </div>
            )}
            {isMod && !m.mine && (
              <div className="mt-1 flex flex-wrap gap-2 text-xs">
                {m.hidden
                  ? <button className="rounded bg-white/10 px-2" onClick={() => moderate.mutate({ id: m.id, action: 'restore' })}>Restaurar</button>
                  : <button className="flex items-center gap-1 rounded bg-white/10 px-2" onClick={() => moderate.mutate({ id: m.id, action: 'hide' })}><EyeOff size={12} /> Ocultar</button>}
                <button className="flex items-center gap-1 rounded bg-white/10 px-2" onClick={() => moderate.mutate({ id: m.id, action: 'mute', minutes: 10 })}><VolumeX size={12} /> 10 min</button>
                <button className="flex items-center gap-1 rounded bg-white/10 px-2" onClick={() => moderate.mutate({ id: m.id, action: 'mute', minutes: 1440 })}><VolumeX size={12} /> 24 h</button>
                <button className="flex items-center gap-1 rounded bg-alert/70 px-2" onClick={() => moderate.mutate({ id: m.id, action: 'ban' })}><Ban size={12} /> Banir</button>
              </div>
            )}
          </article>
        ))}
        <div ref={bottom} />
      </div>

      {notice && <p role="status" className="mx-4 mb-2 flex items-center justify-between rounded-xl bg-live/20 p-2 text-sm">{notice}<button aria-label="Fechar" onClick={() => setNotice(null)}><X size={14} /></button></p>}

      <div className="border-t border-white/10 p-3">
        {!token ? (
          <p className="text-center text-sm"><Link to="/entrar" className="font-bold text-brand underline">Entre com Google</Link> para conversar. Ler é liberado para todo mundo.</p>
        ) : chatMe.isLoading ? <Loading label="" /> : !profile?.rules_accepted || !profile.age_confirmed ? (
          <ChatProfileForm me={chatMe.data!.data} />
        ) : profile.banned ? (
          <p className="text-center text-sm text-alert">Sua participação nas salas foi suspensa pela moderação.</p>
        ) : room.is_locked && !isMod ? (
          <p className="text-center text-sm text-neutral-400">Sala fechada para mensagens agora.</p>
        ) : (
          <form onSubmit={(e: FormEvent) => { e.preventDefault(); if (text.trim()) send.mutate() }} className="space-y-2">
            {replyTo && <p className="flex items-center justify-between rounded-lg bg-white/5 px-2 py-1 text-xs">Respondendo @{replyTo.nickname}<button type="button" aria-label="Cancelar resposta" onClick={() => setReplyTo(null)}><X size={12} /></button></p>}
            {profile.muted_until && <p className="text-xs text-alert">Você está silenciado até {new Date(profile.muted_until).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}.</p>}
            {send.error && <p role="alert" className="text-xs text-alert">{(send.error as ApiError).message}</p>}
            <div className="flex gap-2">
              <input className="field text-ink" maxLength={500} placeholder={`Falar como ${profile.nickname}…`} value={text} onChange={(e) => setText(e.target.value)} aria-label="Mensagem" />
              <button className="btn-primary px-4" disabled={send.isPending || !text.trim()} aria-label="Enviar"><Send size={18} /></button>
            </div>
          </form>
        )}
      </div>

      {reporting && (
        <div role="dialog" aria-modal="true" aria-label="Denunciar mensagem" className="fixed inset-0 z-50 grid place-items-end bg-black/60 p-3 sm:place-items-center">
          <div className="w-full max-w-md space-y-2 rounded-2xl bg-neutral-900 p-4">
            <div className="flex items-center justify-between"><h2 className="font-bold">Denunciar mensagem de @{reporting.nickname}</h2><button aria-label="Fechar" onClick={() => setReporting(null)}><X /></button></div>
            <p className="text-sm text-neutral-400">“{reporting.body}”</p>
            {REASONS.map(([k, label]) => (
              <button key={k} disabled={report.isPending} onClick={() => report.mutate({ id: reporting.id, reason: k })} className="block w-full rounded-xl bg-white/5 p-3 text-left text-sm hover:bg-white/10">{label}</button>
            ))}
            {report.error && <p className="text-sm text-alert">{(report.error as ApiError).message}</p>}
            <p className="text-xs text-neutral-500">Se alguém estiver em perigo agora, ligue 190. Para denunciar abuso contra crianças e adolescentes: Disque 100.</p>
          </div>
        </div>
      )}
    </div>
  )
}
