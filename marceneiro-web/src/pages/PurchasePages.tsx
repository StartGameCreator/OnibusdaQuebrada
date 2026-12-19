import { AssistanceBox } from '@/pages/logistics/ServicePages'
import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CalendarClock, Check, CreditCard, ShieldCheck, Star } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { brl, dateTime, day } from '@/lib'
import { Box, Empty, ErrorNote, Field, LoginHint, Page } from '@/components/Bits'
import type { OrderV, QuoteV } from '@/types'

const STEPS = ['awaiting_payment', 'paid', 'in_production', 'finishing', 'ready', 'completed']

export function QuotePage() {
  const { id } = useParams()
  const token = useAuthStore((s) => s.token)
  const navigate = useNavigate()
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['mcq-quote', id], queryFn: () => api<{ data: QuoteV }>(`/marceneiro/orcamentos/${id}`), enabled: !!token })
  const [addr, setAddr] = useState('')
  const [terms, setTerms] = useState(false)
  const accept = useMutation({ mutationFn: () => api<{ data: OrderV }>(`/marceneiro/orcamentos/${id}/aceitar`, { method: 'POST', body: { delivery_address: addr, terms } }), onSuccess: (x) => { void qc.invalidateQueries({ queryKey: ['mcq-orders'] }); navigate(`/minhas-compras/${x.data.id}`) } })
  const reject = useMutation({ mutationFn: (reason: string) => api(`/marceneiro/orcamentos/${id}/recusar`, { method: 'POST', body: { reason } }), onSuccess: () => r.refetch() })
  if (!token) return <Page title="Orçamento"><LoginHint /></Page>
  const q = r.data?.data
  if (!q) return <Page title="Orçamento"><ErrorNote error={r.error} />{r.isLoading && <p className="muted">Carregando…</p>}</Page>
  return (
    <Page title={`Orçamento ${q.number}`} lead={`${q.workshop?.trade_name} · ${q.project?.title} · ${q.commercial_mode_label}`}>
      <Box>
        <table className="w-full text-sm"><tbody>{q.items.map((i, k) => <tr key={k} className="border-t border-black/5 dark:border-white/10"><td className="py-1.5">{i.description}</td><td className="text-right muted">{i.quantity.toLocaleString('pt-BR')} {i.unit}</td><td className="text-right tabular-nums">{brl(i.total_cents)}</td></tr>)}
          {!!q.hidden_cents && <tr className="border-t border-black/5"><td className="py-1.5">Serviços, administração e garantia</td><td /><td className="text-right tabular-nums">{brl(q.hidden_cents)}</td></tr>}</tbody>
          <tfoot><tr className="border-t-2 border-black/20 text-lg font-black"><td className="pt-2">Total</td><td /><td className="pt-2 text-right">{brl(q.total_cents)}</td></tr></tfoot></table>
        <p className="mt-2 text-sm muted">Válido até {q.valid_until?.split('-').reverse().join('/')} · situação: <b>{q.status_label}</b></p>
        {q.notes && <p className="mt-2 whitespace-pre-line text-sm">{q.notes}</p>}
      </Box>
      {q.workshop?.warranty_policy && <Box><h2 className="flex items-center gap-2 font-black"><ShieldCheck size={18} /> Garantia</h2><p className="mt-1 whitespace-pre-line text-sm">{q.workshop.warranty_policy}</p><p className="mt-1 text-xs muted">Além da garantia legal de 90 dias para bens duráveis (Código de Defesa do Consumidor).</p></Box>}
      {q.status === 'sent' && <Box>
        <h2 className="font-black">Aceitar orçamento</h2>
        <form onSubmit={(e) => { e.preventDefault(); accept.mutate() }} className="mt-3 space-y-3">
          <Field label="Endereço de entrega e montagem *" hint="Guardado criptografado; só a marcenaria vê."><input value={addr} onChange={(e) => setAddr(e.target.value)} required minLength={8} maxLength={300} className="field" /></Field>
          <label className="flex items-start gap-2 text-sm"><input type="checkbox" checked={terms} onChange={(e) => setTerms(e.target.checked)} required className="mt-0.5 size-4" /> Li o orçamento, as medidas conferidas na visita técnica, a garantia e as condições de pagamento.</label>
          <ErrorNote error={accept.error ?? reject.error} />
          <div className="flex flex-wrap gap-2"><button className="btn-primary" disabled={accept.isPending || !terms}><Check size={18} /> Aceitar e seguir para o pagamento</button>
            <button type="button" onClick={() => { const reason = prompt('Quer dizer o motivo? (opcional)'); if (reason !== null) reject.mutate(reason) }} className="btn-ghost">Recusar</button></div>
        </form>
      </Box>}
    </Page>
  )
}

export function MyPurchasesPage() {
  const token = useAuthStore((s) => s.token)
  const r = useQuery({ queryKey: ['mcq-orders'], queryFn: () => api<{ data: OrderV[] }>('/marceneiro/minhas-compras'), enabled: !!token })
  const wallet = useQuery({ queryKey: ['mcq-wallet'], queryFn: () => api<{ data: { balance_cents: number; online_topup?: boolean } }>('/marceneiro/carteira'), enabled: !!token })
  if (!token) return <Page title="Minhas compras"><LoginHint /></Page>
  return (
    <Page title="Minhas compras" lead="Pedidos fechados com as marcenarias.">
      {(wallet.data?.data.balance_cents ?? 0) !== 0 && <p className="text-sm">Crédito na plataforma: <b>{brl(wallet.data!.data.balance_cents)}</b></p>}
      {r.data && !r.data.data.length && <Empty title="Nenhuma compra ainda.">Quando você aceita um orçamento, o pedido aparece aqui.</Empty>}
      <ul className="space-y-3">{r.data?.data.map((o) => (
        <li key={o.id}><Link to={`/minhas-compras/${o.id}`} className="surface block p-4 hover:-translate-y-0.5"><div className="flex justify-between gap-2"><b>{o.project?.title ?? o.code}</b><span className="font-black">{brl(o.total_cents)}</span></div>
          <p className="text-sm muted">{o.workshop?.trade_name} · {o.code} · {o.status_label} · {day(o.created_at)}</p></Link></li>
      ))}</ul>
    </Page>
  )
}

export function PurchasePage() {
  const { id } = useParams()
  const token = useAuthStore((s) => s.token)
  const r = useQuery({ queryKey: ['mcq-order', id], queryFn: () => api<{ data: OrderV }>(`/marceneiro/minhas-compras/${id}`), enabled: !!token, refetchInterval: (q) => (q.state.data?.data.status === 'awaiting_payment' ? 10_000 : false) })
  const pay = useMutation({ mutationFn: () => api<{ data: { url: string } }>(`/marceneiro/minhas-compras/${id}/pagar`, { method: 'POST' }), onSuccess: (x) => window.location.assign(x.data.url) })
  const [rev, setRev] = useState({ rating: 5, comment: '' })
  const review = useMutation({ mutationFn: () => api(`/marceneiro/pedidos/${id}/avaliar`, { method: 'POST', body: rev }), onSuccess: () => r.refetch() })
  if (!token) return <Page title="Compra"><LoginHint /></Page>
  const o = r.data?.data
  if (!o) return <Page title="Compra"><ErrorNote error={r.error} />{r.isLoading && <p className="muted">Carregando…</p>}</Page>
  const idx = STEPS.indexOf(o.status === 'in_transit' || o.status === 'assembling' ? 'ready' : o.status)
  return (
    <Page title={o.project?.title ?? o.code} lead={`${o.workshop?.trade_name} · ${o.code}`}>
      {o.kind === 'digital' ? <Box>
        <p className="text-lg font-black">{o.status_label}</p>
        {['paid', 'completed'].includes(o.status) ? <Link to={`/meus-projetos-digitais/${o.id}`} className="btn-primary mt-2">Abrir projeto digital</Link>
          : o.status === 'awaiting_payment' && <p className="text-sm">O projeto é liberado assim que o pagamento for confirmado.</p>}
        {o.digital_product && <Link to={`/projetos-prontos/${o.digital_product.slug}`} className="mt-2 block text-sm underline">Ver página do projeto</Link>}
      </Box> : <Box tour="buy-steps">
        <ol className="flex flex-wrap gap-2 text-xs">{STEPS.map((s, i) => <li key={s} className={`rounded-full px-3 py-1 font-bold ${i <= idx && idx >= 0 ? 'bg-ink text-paper dark:bg-brand dark:text-ink' : 'bg-black/5 dark:bg-white/10'}`}>{({ awaiting_payment: 'Pagamento', paid: 'Pago', in_production: 'Produção', finishing: 'Acabamento', ready: 'Entrega e montagem', completed: 'Concluído' } as Record<string, string>)[s]}</li>)}</ol>
        <p className="mt-3 text-lg font-black">{o.status_label}</p>
        {['cancelled', 'refunded'].includes(o.status) && <p className="text-sm text-alert">Pedido {o.status_label.toLowerCase()} em {dateTime(o.cancelled_at)}.</p>}
      </Box>}
      <Box><table className="w-full text-sm"><tbody>{o.items.map((i, k) => <tr key={k} className="border-t border-black/5 dark:border-white/10"><td className="py-1">{i.description}</td><td className="text-right tabular-nums">{brl(i.total_cents)}</td></tr>)}</tbody>
        <tfoot><tr className="border-t-2 text-lg font-black"><td className="pt-2">Total</td><td className="pt-2 text-right">{brl(o.total_cents)}</td></tr></tfoot></table></Box>
      {o.status === 'awaiting_payment' && <Box tour="buy-pay">
        <h2 className="font-black">Pagamento</h2>
        {o.checkout_enabled ? <><p className="mt-1 text-sm">Você paga no Mercado Pago (Pix, cartão ou boleto). {o.note}</p>
          {o.payment?.status === 'pending' && <p className="mt-1 text-sm text-amber-700">Aguardando a confirmação do Mercado Pago…</p>}
          <ErrorNote error={pay.error} /><button onClick={() => pay.mutate()} disabled={pay.isPending} className="btn-primary mt-3"><CreditCard size={18} /> Pagar com Mercado Pago</button></>
          : <p className="mt-1 text-sm">O pagamento pelo site ainda não está disponível para esta marcenaria. Combine pela conversa; a marcenaria confirma o recebimento aqui.</p>}
      </Box>}
      {(o.can_schedule_assembly || (o.assemblies?.length ?? 0) > 0) && o.workshop && <AssemblyBox orderId={o.id} slug={o.workshop.slug} visits={o.assemblies ?? []} canSchedule={!!o.can_schedule_assembly} />}
      {o.warranty && <Box><h2 className="flex items-center gap-2 font-black"><ShieldCheck size={18} /> Garantia até {o.warranty.ends_on.split('-').reverse().join('/')}</h2>{o.warranty.terms && <p className="mt-1 whitespace-pre-line text-sm">{o.warranty.terms}</p>}</Box>}
      {['ready', 'in_transit', 'assembling', 'completed'].includes(o.status) && o.kind !== 'digital' && <AssistanceBox orderId={o.id} />}
      {o.status === 'completed' && !o.reviewed && <Box>
        <h2 className="flex items-center gap-2 font-black"><Star size={18} /> Avaliar a marcenaria</h2>
        <form onSubmit={(e) => { e.preventDefault(); review.mutate() }} className="mt-2 space-y-2">
          <div className="flex gap-1">{[1, 2, 3, 4, 5].map((n) => <button key={n} type="button" onClick={() => setRev({ ...rev, rating: n })} aria-label={`${n} estrelas`} aria-pressed={rev.rating === n}><Star size={26} className={n <= rev.rating ? 'fill-star text-star' : 'text-neutral-300'} /></button>)}</div>
          <textarea value={rev.comment} onChange={(e) => setRev({ ...rev, comment: e.target.value })} maxLength={2000} rows={3} className="field py-2" placeholder="Como foi o atendimento, o prazo e o acabamento?" />
          <ErrorNote error={review.error} /><button className="btn-primary" disabled={review.isPending}>Enviar avaliação</button>
        </form>
      </Box>}
      {o.status === 'completed' && o.reviewed && <p className="text-sm text-ok">Obrigado pela avaliação!</p>}
    </Page>
  )
}

/** Orçamentos de um projeto do cliente (usado na página do projeto). */
export function ProjectQuotes({ projectId }: { projectId: number }) {
  const r = useQuery({ queryKey: ['mcq-pquotes', projectId], queryFn: () => api<{ data: QuoteV[] }>(`/marceneiro/meus-projetos/${projectId}/orcamentos`) })
  if (!r.data?.data.length) return null
  return (
    <Box><h2 className="font-black">Orçamentos</h2><ul className="mt-2 divide-y divide-black/5 text-sm dark:divide-white/10">{r.data.data.map((q) => (
      <li key={q.id} className="flex flex-wrap items-center gap-2 py-2"><Link to={`/orcamentos/${q.id}`} className="font-bold underline">{q.number} v{q.version}</Link><span className="chip min-h-6 text-xs">{q.status_label}</span><span className="ml-auto font-black">{brl(q.total_cents)}</span></li>
    ))}</ul></Box>
  )
}

const VISIT_ST: Record<string, string> = { requested: 'Aguardando confirmação', confirmed: 'Confirmada', done: 'Realizada', cancelled: 'Cancelada', no_show: 'Não compareceu' }

/** Agendamento da montagem: o cliente escolhe um horário livre da agenda da marcenaria. */
function AssemblyBox({ orderId, slug, visits, canSchedule }: { orderId: number; slug: string; visits: NonNullable<OrderV['assemblies']>; canSchedule: boolean }) {
  const qc = useQueryClient()
  const active = visits.find((v) => ['requested', 'confirmed'].includes(v.status))
  const [open, setOpen] = useState(false)
  const [pick, setPick] = useState('')
  const [notes, setNotes] = useState('')
  const slots = useQuery({ queryKey: ['mcq-slots', slug], queryFn: () => api<{ data: { starts_at: string; ends_at: string }[] }>(`/marceneiro/profissionais/${slug}/horarios`), enabled: open })
  const ask = useMutation({ mutationFn: () => api(`/marceneiro/minhas-compras/${orderId}/montagem`, { method: 'POST', body: { starts_at: pick, notes: notes || null } }), onSuccess: () => { setOpen(false); void qc.invalidateQueries({ queryKey: ['mcq-order'] }) } })
  return (
    <Box tour="buy-assembly">
      <h2 className="flex items-center gap-2 font-black"><CalendarClock size={18} /> Montagem</h2>
      {visits.map((v) => <p key={v.id} className="mt-1 text-sm">{dateTime(v.starts_at)} — <b>{VISIT_ST[v.status] ?? v.status}</b>{v.cancel_reason ? ` (${v.cancel_reason})` : ''}</p>)}
      {canSchedule && !active && !open && <button onClick={() => setOpen(true)} className="btn-primary mt-3">Agendar montagem</button>}
      {open && <form onSubmit={(e) => { e.preventDefault(); if (pick) ask.mutate() }} className="mt-3 space-y-2">
        {slots.isLoading && <p className="muted text-sm">Carregando horários…</p>}
        {slots.data && !slots.data.data.length && <p className="text-sm">Sem horários livres nos próximos dias. Combine pela conversa.</p>}
        <div className="flex flex-wrap gap-2">{slots.data?.data.slice(0, 30).map((s) => <button type="button" key={s.starts_at} onClick={() => setPick(s.starts_at)} aria-pressed={pick === s.starts_at} className={`rounded-xl px-3 py-2 text-sm font-semibold ${pick === s.starts_at ? 'bg-ink text-paper dark:bg-brand dark:text-ink' : 'bg-black/5 dark:bg-white/10'}`}>{dateTime(s.starts_at)}</button>)}</div>
        <textarea value={notes} onChange={(e) => setNotes(e.target.value)} maxLength={500} rows={2} className="field py-2" placeholder="Acesso, elevador, melhor contato (opcional)" />
        <ErrorNote error={ask.error} />
        <div className="flex gap-2"><button className="btn-primary" disabled={!pick || ask.isPending}>Pedir este horário</button><button type="button" onClick={() => setOpen(false)} className="btn-ghost">Fechar</button></div>
      </form>}
    </Box>
  )
}
