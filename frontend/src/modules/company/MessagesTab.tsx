import { useEffect, useRef, useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Megaphone, Send } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { Empty, ErrorState, Loading } from '@/components/States'
import type { ChatMessage, CompanyConversationRow } from '@/types/api'

/** Central de mensagens: lista de motoristas/cobradores e conversa com cada um, ou comunicado geral. */
export function MessagesTab({ companyId, selected, onSelect }: { companyId: number; selected: number | 'all' | null; onSelect: (id: number | 'all') => void }) {
  const list = useQuery({
    queryKey: ['company', companyId, 'conversations'],
    queryFn: () => api<{ data: CompanyConversationRow[] }>(`/admin/companies/${companyId}/conversations`),
    refetchInterval: 15_000,
  })

  if (list.isLoading) return <Loading />
  if (list.error || !list.data) return <ErrorState error={list.error} />
  const rows = list.data.data
  const current = typeof selected === 'number' ? rows.find((r) => r.driver_user_id === selected) ?? null : null

  return (
    <div className="grid gap-4 md:grid-cols-[300px_1fr]">
      <aside className="surface max-h-[70vh] overflow-y-auto p-2">
        <button onClick={() => onSelect('all')} className={`flex w-full items-center gap-2 rounded-xl p-3 text-left text-sm font-semibold ${selected === 'all' ? 'bg-brand text-ink' : 'hover:bg-black/5 dark:hover:bg-white/10'}`}>
          <Megaphone size={16} /> Comunicado para todos
        </button>
        {rows.length === 0 && <Empty title="Nenhum motorista ou cobrador aprovado" />}
        <ul>
          {rows.map((r) => (
            <li key={r.driver_user_id}>
              <button onClick={() => onSelect(r.driver_user_id)} className={`w-full rounded-xl p-3 text-left text-sm ${selected === r.driver_user_id ? 'bg-brand text-ink' : 'hover:bg-black/5 dark:hover:bg-white/10'}`}>
                <span className="flex items-center justify-between gap-2">
                  <span className="truncate font-semibold">{r.name}</span>
                  {r.unread > 0 && <span className="rounded-full bg-alert px-2 text-xs font-bold text-white">{r.unread}</span>}
                </span>
                <span className="block truncate text-xs opacity-70">
                  {r.on_duty ? `Em operação · ônibus ${r.on_duty.vehicle_prefix}` : 'Fora de operação'}
                  {r.last_message && ` · ${r.last_message.body}`}
                </span>
              </button>
            </li>
          ))}
        </ul>
      </aside>

      <section className="surface flex min-h-[50vh] flex-col p-3">
        {selected === null ? (
          <Empty title="Escolha um motorista ou envie um comunicado" />
        ) : selected === 'all' ? (
          <Composer companyId={companyId} driverUserId={null} placeholder={`Comunicado para ${rows.length} profissional(is)`} />
        ) : current ? (
          <Thread companyId={companyId} row={current} />
        ) : (
          <Empty title="Profissional não encontrado" />
        )}
      </section>
    </div>
  )
}

function Thread({ companyId, row }: { companyId: number; row: CompanyConversationRow }) {
  const qc = useQueryClient()
  const end = useRef<HTMLDivElement>(null)
  const thread = useQuery({
    queryKey: ['company', companyId, 'thread', row.conversation_id],
    queryFn: () => api<{ data: ChatMessage[] }>(`/admin/companies/${companyId}/conversations/${row.conversation_id}/messages`),
    enabled: row.conversation_id != null,
    refetchInterval: 10_000,
  })
  useEffect(() => {
    end.current?.scrollIntoView({ block: 'end' })
    if (thread.data) qc.invalidateQueries({ queryKey: ['company', companyId, 'conversations'] })
  }, [thread.data, qc, companyId])

  return (
    <>
      <header className="border-b border-black/5 pb-2 dark:border-white/10">
        <p className="font-bold">{row.name}</p>
        <p className="text-xs text-neutral-500">{row.on_duty ? `Dirigindo o ônibus ${row.on_duty.vehicle_prefix} — ele só lê quando o veículo estiver parado.` : 'Fora de operação'}</p>
      </header>
      <div className="flex-1 space-y-2 overflow-y-auto py-3">
        {row.conversation_id == null || thread.data?.data.length === 0 ? (
          <Empty title="Nenhuma mensagem ainda" />
        ) : (
          thread.data?.data.map((m) => <Bubble key={m.id} m={m} mine={m.sender_side === 'company'} />)
        )}
        <div ref={end} />
      </div>
      <Composer companyId={companyId} driverUserId={row.driver_user_id} placeholder={`Mensagem para ${row.name}`} />
    </>
  )
}

export function Bubble({ m, mine }: { m: ChatMessage; mine: boolean }) {
  return (
    <div className={`flex ${mine ? 'justify-end' : 'justify-start'}`}>
      <div className={`max-w-[80%] rounded-2xl px-3 py-2 text-sm ${mine ? 'bg-brand text-ink' : 'bg-black/5 dark:bg-white/10'}`}>
        {m.is_broadcast && <p className="text-[10px] font-bold uppercase">Comunicado</p>}
        {m.is_automatic && <p className="text-[10px] font-bold uppercase">Aviso automático</p>}
        <p className="whitespace-pre-line">{m.body}</p>
        <p className="mt-0.5 text-[10px] opacity-60">
          {mine ? '' : `${m.sender_name ?? ''} · `}{new Date(m.created_at).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}
          {mine && (m.read_at ? ' · lida' : ' · enviada')}
        </p>
      </div>
    </div>
  )
}

function Composer({ companyId, driverUserId, placeholder }: { companyId: number; driverUserId: number | null; placeholder: string }) {
  const qc = useQueryClient()
  const [body, setBody] = useState('')
  const send = useMutation({
    mutationFn: () => api<{ sent: number }>(`/admin/companies/${companyId}/messages`, { method: 'POST', body: { body, driver_user_id: driverUserId } }),
    onSuccess: () => {
      setBody('')
      qc.invalidateQueries({ queryKey: ['company', companyId] })
    },
  })
  const submit = (e: FormEvent) => {
    e.preventDefault()
    if (body.trim()) send.mutate()
  }
  return (
    <form onSubmit={submit} className="mt-auto space-y-1">
      {send.isSuccess && driverUserId === null && <p role="status" className="text-sm text-live">Comunicado enviado para {send.data.sent} profissional(is).</p>}
      {send.error && <p role="alert" className="text-sm text-alert">{(send.error as ApiError).message}</p>}
      <div className="flex gap-2">
        <textarea className="field min-h-12 flex-1 py-3" rows={2} maxLength={1000} placeholder={placeholder} value={body} onChange={(e) => setBody(e.target.value)} />
        <button className="btn-primary" disabled={!body.trim() || send.isPending} aria-label="Enviar"><Send size={18} /></button>
      </div>
    </form>
  )
}
