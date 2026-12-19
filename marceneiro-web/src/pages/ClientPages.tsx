import { useState } from 'react'
import { Link, useParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CalendarClock, MessageSquare } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { dateTime, day } from '@/lib'
import { Box, Empty, ErrorNote, LoginHint, Page, StatusPill } from '@/components/Bits'
import { ConversationList, ConversationThread } from '@/components/Chat'
import type { QuoteRequest, Visit } from '@/types'

const LEAD: Record<string, string> = { new: 'Enviado', contacted: 'Em contato', visit_scheduled: 'Visita marcada', quoted: 'Orçamento recebido', won: 'Fechado', lost: 'Não fechou', cancelled: 'Cancelado' }

export function MyRequestsPage() {
  const token = useAuthStore((s) => s.token)
  const qc = useQueryClient()
  const reqs = useQuery({ queryKey: ['mcq-requests'], queryFn: () => api<{ data: QuoteRequest[] }>('/marceneiro/meus-pedidos'), enabled: !!token })
  const visits = useQuery({ queryKey: ['mcq-visits', 'me'], queryFn: () => api<{ data: Visit[] }>('/marceneiro/minhas-visitas'), enabled: !!token })
  const [err, setErr] = useState<unknown>(null)
  const cancelReq = useMutation({ mutationFn: (id: number) => api(`/marceneiro/meus-pedidos/${id}/cancelar`, { method: 'POST' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['mcq-requests'] }), onError: setErr })
  const cancelVisit = useMutation({ mutationFn: (id: number) => api(`/marceneiro/minhas-visitas/${id}/cancelar`, { method: 'POST', body: { reason: 'Cancelada pelo cliente' } }), onSuccess: () => qc.invalidateQueries({ queryKey: ['mcq-visits'] }), onError: setErr })
  if (!token) return <Page title="Meus pedidos"><LoginHint /></Page>
  const upcoming = visits.data?.data.filter((v) => ['requested', 'confirmed'].includes(v.status)) ?? []
  return (
    <Page title="Meus pedidos" lead="Pedidos de orçamento, visitas técnicas e o andamento de cada um.">
      <ErrorNote error={err} />
      <Link to="/meu-portal" className="surface block p-4 font-bold hover:ring-2 hover:ring-wood/40">Meu portal: contratos, parcelas, fabricação, entrega, manuais e garantia →</Link>
      {upcoming.length > 0 && <Box><h2 className="flex items-center gap-2 text-lg font-black"><CalendarClock size={20} /> Visitas técnicas</h2>
        <ul className="mt-3 divide-y divide-black/5 dark:divide-white/10">{upcoming.map((v) => (
          <li key={v.id} className="flex flex-wrap items-center justify-between gap-2 py-3"><div><b>{dateTime(v.starts_at)}</b> <StatusPill status={v.status} /><p className="text-sm muted">{v.workshop?.trade_name}{v.address ? ` · ${v.address}` : ''}</p></div>
            <button onClick={() => { if (confirm('Cancelar esta visita?')) cancelVisit.mutate(v.id) }} className="btn-ghost min-h-10 text-sm">Cancelar</button></li>
        ))}</ul></Box>}
      {reqs.data && !reqs.data.data.length && <Empty title="Você ainda não pediu orçamento."><Link to="/busca" className="btn-primary mt-3">Encontrar marceneiro</Link></Empty>}
      {reqs.data?.data.map((q) => (
        <Box key={q.id}>
          <div className="flex flex-wrap items-start justify-between gap-2">
            <div><p className="font-black">{q.title}</p><p className="text-sm muted">{q.workshop && <Link to={`/profissionais/${q.workshop.slug}`} className="underline">{q.workshop.trade_name}</Link>} · {day(q.created_at)}{q.category_label ? ` · ${q.category_label}` : ''}</p></div>
            <StatusPill status={q.status} labels={LEAD} />
          </div>
          <p className="mt-2 line-clamp-3 text-sm">{q.description}</p>
          {q.lost_reason && <p className="mt-1 text-sm muted">Motivo: {q.lost_reason}</p>}
          <div className="mt-3 flex flex-wrap gap-2">
            <Link to="/conversas" className="btn-ghost min-h-10 text-sm"><MessageSquare size={16} /> Conversas</Link>
            {['new', 'contacted', 'visit_scheduled', 'quoted'].includes(q.status) && <button onClick={() => { if (confirm('Cancelar este pedido?')) cancelReq.mutate(q.id) }} className="btn-ghost min-h-10 text-sm">Cancelar pedido</button>}
          </div>
        </Box>
      ))}
    </Page>
  )
}

export function ConversationsPage() {
  const token = useAuthStore((s) => s.token)
  if (!token) return <Page title="Conversas"><LoginHint /></Page>
  return <Page title="Conversas" lead="Suas conversas com marcenarias."><ConversationList url="/marceneiro/conversas" base="/conversas" side="customer" /></Page>
}

export function ConversationPage() {
  const { id } = useParams()
  const token = useAuthStore((s) => s.token)
  if (!token) return <Page title="Conversa"><LoginHint /></Page>
  return <div className="mx-auto max-w-3xl px-4 py-6"><ConversationThread url={`/marceneiro/conversas/${id}`} back="/conversas" side="customer" /></div>
}
