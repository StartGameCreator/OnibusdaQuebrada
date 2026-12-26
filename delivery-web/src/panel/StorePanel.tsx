import { lazy, Suspense, useState, type ReactNode } from 'react'
import { Link, useParams, useSearchParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ExternalLink } from 'lucide-react'
import { api } from '@/services/api'
import { hour, openText } from '@/services/format'
import { beep, useLive } from '@/services/live'
import { useMe } from '@/services/session'
import type { Managed, Perm } from '@/services/types'
import { ErrorNote, NeedLogin, Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'
import { STATUS_STYLE } from './PanelHome'
import { base, useSaved } from './shared'
import { OrdersTab } from './OrdersTab'

const MenuTab = lazy(() => import('./MenuTab').then((m) => ({ default: m.MenuTab })))
const DataTab = lazy(() => import('./DataTab').then((m) => ({ default: m.DataTab })))
const OperationTab = lazy(() => import('./OperationTab').then((m) => ({ default: m.OperationTab })))
const PromosTab = lazy(() => import('./PromosTab').then((m) => ({ default: m.PromosTab })))
const PaymentsTab = lazy(() => import('./PaymentsTab').then((m) => ({ default: m.PaymentsTab })))
const ReportsTab = lazy(() => import('./ReportsTab').then((m) => ({ default: m.ReportsTab })))
const people = () => import('./PeopleTabs')
const CouriersTab = lazy(() => people().then((m) => ({ default: m.CouriersTab })))
const ReviewsTab = lazy(() => people().then((m) => ({ default: m.ReviewsTab })))
const TeamTab = lazy(() => people().then((m) => ({ default: m.TeamTab })))
const TicketsTab = lazy(() => people().then((m) => ({ default: m.TicketsTab })))

const TABS: [string, string, Perm[]][] = [['pedidos', 'Pedidos', ['orders', 'kitchen', 'dispatch']], ['cardapio', 'Cardápio', ['menu']], ['promocoes', 'Promoções', ['promos']], ['atendimento', 'Atendimento', ['orders']], ['avaliacoes', 'Avaliações', ['reviews']], ['relatorios', 'Relatórios', ['reports']],
  ['pagamentos', 'Meus pagamentos', ['payments']], ['entregadores', 'Entregadores', ['couriers', 'dispatch', 'orders']], ['funcionamento', 'Funcionamento', ['profile']], ['dados', 'Dados da loja', ['profile']], ['equipe', 'Equipe', ['team']]]

export default function StorePanel() {
  const { id = '' } = useParams()
  const { logged } = useMe()
  const qc = useQueryClient()
  const [params, setParams] = useSearchParams()
  const r = useQuery({ queryKey: ['panel', id], enabled: logged, queryFn: () => api<{ data: Managed }>(`/delivery/painel/${id}`), refetchInterval: 60_000 })
  const s = r.data?.data
  useLive(['dl.order', 'dl.notice'], (n, d) => {
    if (n === 'dl.order' && d.store_id === Number(id)) for (const k of ['orders-board', 'panel']) void qc.invalidateQueries({ queryKey: [k, id] })
    if (n === 'dl.notice' && d.area === 'store' && d.event === 'received') beep()
  })
  useSeo({ title: `${s?.name ?? 'Painel'} | Delivery Food da Quebrada`, noindex: true })
  if (!logged) return <NeedLogin title="Painel da loja" />
  if (r.isLoading) return <Spinner />
  if (!s) return <div className="wrap max-w-xl py-20"><ErrorNote error={r.error} /><Link to="/painel" className="btn-line mt-5">Voltar</Link></div>
  const tabs = TABS.filter(([, , p]) => p.some((x) => s.perms.includes(x)))
  const first = s.status !== 'approved' && s.perms.includes('profile') ? 'dados' : tabs[0]?.[0]
  const tab = tabs.find(([k]) => k === params.get('aba'))?.[0] ?? first
  const badge: Record<string, number | undefined> = { pedidos: (s.now?.by_status.received ?? 0) + (s.now?.refunds ?? 0), atendimento: s.now?.tickets, avaliacoes: s.now?.unanswered_reviews, cardapio: s.now?.low_stock }
  return (
    <div className="wrap max-w-6xl pb-20 pt-6">
      <div className="flex flex-wrap items-center gap-3"><div className="min-w-0 basis-full sm:flex-1 sm:basis-0"><Link to="/painel" className="text-sm text-muted hover:underline">Minhas lojas</Link><h1 className="display text-3xl sm:text-4xl">{s.name}</h1></div>
        <span className={`rounded-full px-3 py-1 text-sm font-bold ${s.status === 'approved' && !s.open.ok ? 'bg-ink text-paper' : STATUS_STYLE[s.status]}`}>{s.status === 'approved' ? openText(s.open) : s.status_label}</span>{s.status === 'approved' && <Link to={`/loja/${s.slug}`} className="btn-line btn-sm"><ExternalLink className="size-4" aria-hidden />Ver página</Link>}</div>
      <StatusCard s={s} />
      <div role="tablist" aria-label="Seções do painel" className="no-bar -mx-4 mt-5 flex gap-1 overflow-x-auto border-b border-line px-4">{tabs.map(([k, l]) => <button key={k} ref={tab === k ? (el) => { if (el?.parentElement) el.parentElement.scrollLeft = el.offsetLeft - el.parentElement.offsetLeft - 60 } : undefined} role="tab" type="button" aria-selected={tab === k} onClick={() => setParams({ aba: k }, { replace: true, preventScrollReset: true })} className={`min-h-11 shrink-0 border-b-[3px] px-3 text-sm font-bold ${tab === k ? 'border-ink text-ink' : 'border-transparent text-muted hover:text-ink'}`}>{l}{!!badge[k] && <span className="ml-1.5 rounded-full bg-alert px-1.5 py-0.5 text-xs text-white">{badge[k]}</span>}</button>)}</div>
      <div role="tabpanel" className="pt-6"><Suspense fallback={<Spinner />}>
        {tab === 'pedidos' && <OrdersTab s={s} />}{tab === 'cardapio' && <MenuTab s={s} />}{tab === 'promocoes' && <PromosTab s={s} />}{tab === 'atendimento' && <TicketsTab s={s} />}{tab === 'avaliacoes' && <ReviewsTab s={s} />}{tab === 'relatorios' && <ReportsTab s={s} />}
        {tab === 'pagamentos' && <PaymentsTab s={s} />}{tab === 'entregadores' && <CouriersTab s={s} />}{tab === 'funcionamento' && <OperationTab key={s.id} s={s} />}{tab === 'dados' && <DataTab key={s.id} s={s} />}{tab === 'equipe' && <TeamTab s={s} />}
      </Suspense></div>
    </div>
  )
}

function StatusCard({ s }: { s: Managed }) {
  const saved = useSaved(s.id)
  const [ask, setAsk] = useState(false)
  const act = useMutation({ mutationFn: (v: { path: string; body?: unknown }) => api<{ data: Managed }>(`${base(s.id)}/${v.path}`, { method: 'POST', body: v.body ?? {} }), onSuccess: (d) => { saved(d); setAsk(false) } })
  const err = act.error && <div className="mt-3 basis-full"><ErrorNote error={act.error} /></div>
  const card = (x: ReactNode) => <section className="surface mt-4 p-4 text-sm">{x}{err}</section>
  const edit = s.perms.includes('profile')
  if (s.status === 'draft' || s.status === 'rejected') return !edit ? null : card(<>{s.status === 'rejected' && <p className="mb-3 rounded-xl bg-alert/10 p-3"><b>A equipe pediu um ajuste:</b> {s.review_note}</p>}{s.missing.length ? <><b>Rascunho salvo.</b> Para enviar, falta: {s.missing.join(', ')}.</> : <div className="flex flex-wrap items-center justify-between gap-3"><b>Tudo pronto para enviar.</b><button type="button" disabled={act.isPending} onClick={() => act.mutate({ path: 'enviar' })} className="btn-dark">Enviar para análise</button></div>}</>)
  if (s.status === 'pending' || s.status === 'reviewing') return card(<p role="status"><b>{s.status === 'pending' ? 'Cadastro enviado.' : 'Cadastro em análise.'}</b> A equipe confere e coloca no ar. Enquanto isso, continue montando o cardápio.</p>)
  if (s.status === 'suspended') return card(<><b>Suspensa pela equipe.</b> {s.review_note}</>)
  if (!edit && !s.perms.includes('orders')) return null
  if (s.paused) return card(<div className="flex flex-wrap items-center justify-between gap-3"><span><b>Pedidos pausados</b>{s.paused_until ? ` até ${hour(s.paused_until)}` : ''}. O cardápio continua visível.</span><button type="button" disabled={act.isPending} onClick={() => act.mutate({ path: 'pausar', body: { on: false } })} className="btn-dark btn-sm">Voltar a receber</button></div>)
  return ask ? card(<div className="flex flex-wrap items-center gap-2"><b className="mr-2">Pausar por quanto tempo?</b>{([[15, '15 min'], [30, '30 min'], [60, '1 hora'], [null, 'Até eu voltar']] as const).map(([m, l]) => <button key={l} type="button" disabled={act.isPending} onClick={() => act.mutate({ path: 'pausar', body: { on: true, minutes: m } })} className="chip">{l}</button>)}<button type="button" onClick={() => setAsk(false)} className="min-h-10 px-2 font-semibold underline">Cancelar</button></div>)
    : <div className="mt-3"><button type="button" onClick={() => setAsk(true)} className="min-h-10 text-sm font-semibold underline">Pausar pedidos</button></div>
}
