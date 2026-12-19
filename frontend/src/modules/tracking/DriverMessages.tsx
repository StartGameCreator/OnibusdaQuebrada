import { useCallback, useEffect, useRef, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { MessageSquare, Send } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { useUserRealtime } from '@/modules/company/useCompanyRealtime'
import { Bubble } from '@/modules/company/MessagesTab'
import type { DriverInbox } from '@/types/api'

/**
 * Mensagens com a central da empresa na tela do motorista.
 * Em movimento: só mostra QUANTAS mensagens chegaram (sem texto). Parado: lê, responde com um toque ou escreve.
 */
export function DriverMessages({ stopped, speedKmh }: { stopped: boolean; speedKmh: number | null }) {
  const qc = useQueryClient()
  const me = useAuthStore((s) => s.me)
  const q = useQuery({
    queryKey: ['operational', 'messages'],
    queryFn: () => api<{ data: DriverInbox[]; quick_replies: string[] }>('/operational/messages'),
    refetchInterval: 20_000,
  })
  const refresh = useCallback(() => qc.invalidateQueries({ queryKey: ['operational', 'messages'] }), [qc])
  useUserRealtime(me?.id, refresh)

  const inboxes = q.data?.data ?? []
  const unread = inboxes.reduce((n, i) => n + i.unread, 0)

  // Vibra quando chega mensagem nova (sem exigir olhar a tela)
  const lastUnread = useRef(0)
  useEffect(() => {
    if (unread > lastUnread.current) navigator.vibrate?.(200)
    lastUnread.current = unread
  }, [unread])

  // Ao parar e exibir as mensagens, marca como lidas
  useEffect(() => {
    if (!stopped) return
    inboxes.filter((i) => i.unread > 0).forEach((i) => {
      api(`/operational/conversations/${i.conversation_id}/read`, { method: 'POST' }).then(refresh).catch(() => {})
    })
  }, [stopped, inboxes, refresh])

  if (!inboxes.length) return null

  if (!stopped) {
    return unread > 0 ? (
      <p role="status" className="flex items-center gap-2 rounded-2xl bg-blue-600 p-3 font-semibold text-white">
        <MessageSquare size={20} /> {unread} nova(s) mensagem(ns) da empresa — leia quando parar
      </p>
    ) : null
  }

  return (
    <section aria-label="Mensagens da empresa" className="space-y-3 rounded-2xl bg-white/10 p-3">
      {inboxes.map((i) => (
        <Inbox key={i.company_id} inbox={i} quickReplies={q.data?.quick_replies ?? []} speedKmh={speedKmh} />
      ))}
    </section>
  )
}

function Inbox({ inbox, quickReplies, speedKmh }: { inbox: DriverInbox; quickReplies: string[]; speedKmh: number | null }) {
  const qc = useQueryClient()
  const [body, setBody] = useState('')
  const send = useMutation({
    mutationFn: (p: { body: string; quick: boolean }) =>
      api(`/operational/messages/${inbox.company_id}`, { method: 'POST', body: { ...p, speed: speedKmh } }),
    onSuccess: () => {
      setBody('')
      qc.invalidateQueries({ queryKey: ['operational', 'messages'] })
    },
  })

  return (
    <div>
      <h2 className="mb-2 flex items-center gap-2 text-sm font-semibold"><MessageSquare size={16} /> Central — {inbox.company}</h2>
      <div className="max-h-60 space-y-2 overflow-y-auto text-ink dark:text-paper">
        {inbox.messages.length === 0 ? (
          <p className="text-sm text-neutral-400">Nenhuma mensagem.</p>
        ) : (
          inbox.messages.slice(-6).map((m) => (
            <div key={m.id} className="[&_div]:text-ink">
              <Bubble m={m} mine={m.sender_side === 'driver'} />
            </div>
          ))
        )}
      </div>
      <div className="mt-2 flex flex-wrap gap-1.5">
        {quickReplies.map((r) => (
          <button key={r} className="btn min-h-11 bg-white/15 px-3 text-sm" disabled={send.isPending} onClick={() => send.mutate({ body: r, quick: true })}>{r}</button>
        ))}
      </div>
      <div className="mt-2 flex gap-2">
        <input className="field min-h-12 flex-1 text-ink" maxLength={500} placeholder="Escrever (só parado)" value={body} onChange={(e) => setBody(e.target.value)} />
        <button className="btn-primary" disabled={!body.trim() || send.isPending} onClick={() => send.mutate({ body, quick: false })} aria-label="Enviar"><Send size={18} /></button>
      </div>
      {send.error && <p role="alert" className="mt-1 text-sm text-alert">{(send.error as ApiError).message}</p>}
    </div>
  )
}
