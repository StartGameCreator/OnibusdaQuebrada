import { createContext, useContext } from 'react'
import { Link, NavLink, Outlet, useNavigate, useParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CalendarDays, Coins, CreditCard, Eye, Home, Megaphone, Scissors, Star, Store, Users, UsersRound } from 'lucide-react'
import { api } from '@/services/api'
import { useMe } from '@/services/session'
import type { ShopFull } from '@/services/types'
import { Empty, ErrorNote, Spinner } from '@/components/Ui'
import { NeedLogin } from '@/pages/CustomerPages'

export interface Overview {
  shop: ShopFull & { booking_rules: Record<string, number | string>; queue_enabled: boolean; municipality_id: number | null; suspended_reason: string | null }
  me: { member_id: number; role: string; role_label: string; name: string; perms: string[] }
  missing: string[]
  today: { appointments: number; done: number; no_show: number; next: string | null; queue_waiting: number; sales_cents: number | null }
  pending_reviews: number | null
  categories: Record<string, string>; roles: Record<string, string>; methods: Record<string, string>
  payments: { platform_enabled: boolean; connected: boolean }
}

const Ctx = createContext<Overview | null>(null)
export const usePanel = () => useContext(Ctx)!
export const can = (o: Overview, p: string) => o.me.perms.includes(p)

const NAV: [string, string, typeof Home, string | null][] = [
  ['hoje', 'Hoje', Home, null], ['agenda', 'Agenda', CalendarDays, 'agenda.own'], ['fila', 'Fila', UsersRound, 'queue.manage'], ['caixa', 'Caixa', Coins, 'cash.sell'],
  ['clientes', 'Clientes', Users, 'clients.view'], ['campanhas', 'Campanhas', Megaphone, 'campaigns.manage'], ['avaliacoes', 'Avaliações', Star, null],
  ['servicos', 'Serviços e produtos', Scissors, null], ['equipe', 'Equipe', Users, null], ['vitrine', 'Vitrine', Store, 'shop.edit'], ['pagamentos', 'Pagamentos', CreditCard, 'payments.connect'],
]

export function PanelLayout() {
  const { id } = useParams()
  const { logged } = useMe()
  const r = useQuery({ queryKey: ['bb-panel', id], queryFn: () => api<{ data: Overview }>(`/barbeiros/painel/${id}`), enabled: logged })
  if (!logged) return <NeedLogin what="Painel da barbearia" />
  if (r.isLoading) return <Spinner />
  if (r.error) return <div className="mx-auto max-w-3xl px-4 py-16"><ErrorNote error={r.error} /><p className="mt-4"><Link to="/painel" className="underline">Voltar</Link></p></div>
  const o = r.data!.data
  const items = NAV.filter(([, , , p]) => !p || can(o, p))
  return (
    <Ctx.Provider value={o}>
      <div className="border-b border-line bg-white">
        <div className="mx-auto flex max-w-7xl flex-wrap items-center gap-3 px-4 py-4">
          {o.shop.logo ? <img src={o.shop.logo} alt="" className="h-11 w-11 object-cover" /> : <span className="grid h-11 w-11 place-items-center bg-ink font-bold text-brand">{o.shop.name.slice(0, 1)}</span>}
          <div className="min-w-0"><p className="display truncate text-2xl font-bold leading-none">{o.shop.name}</p>
            <p className="text-xs text-neutral-500">{o.me.name} · {o.me.role_label} · <span className={o.shop.status === 'published' ? 'text-green-700' : 'text-pole'}>{o.shop.status === 'published' ? 'Publicada' : o.shop.status === 'suspended' ? 'Suspensa' : 'Rascunho'}</span></p></div>
          {o.shop.status === 'published' && <Link to={`/b/${o.shop.slug}`} className="btn-line btn-sm ml-auto"><Eye className="h-4 w-4" />Ver vitrine</Link>}
        </div>
        <nav className="mx-auto flex max-w-7xl gap-1 overflow-x-auto px-4" aria-label="Painel">
          {items.map(([to, l, Icon]) => <NavLink key={to} to={`/painel/${id}/${to}`} className={({ isActive }) => `display flex shrink-0 items-center gap-1.5 border-b-2 px-3 py-3 text-sm font-medium tracking-wide ${isActive ? 'border-brand text-ink' : 'border-transparent text-neutral-500 hover:text-ink'}`}><Icon className="h-4 w-4" />{l}</NavLink>)}
        </nav>
      </div>
      {o.shop.status === 'suspended' && <p className="mx-auto mt-4 max-w-7xl border-l-4 border-alert bg-red-50 px-4 py-3 text-sm">Barbearia suspensa pela plataforma{o.shop.suspended_reason ? `: ${o.shop.suspended_reason}` : '.'}</p>}
      <div className="mx-auto max-w-7xl px-4 py-6"><Outlet /></div>
    </Ctx.Provider>
  )
}

interface Mine { shops: { id: number; name: string; slug: string; status: string; role_label: string }[]; invites: { id: number; shop: string; role_label: string }[] }

export function PanelHome() {
  const { logged } = useMe()
  const nav = useNavigate()
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['bb-panel-mine'], queryFn: () => api<{ data: Mine }>('/barbeiros/painel'), enabled: logged })
  const accept = useMutation({ mutationFn: (mid: number) => api<{ data: { shop_id: number } }>(`/barbeiros/painel/convites/${mid}/aceitar`, { method: 'POST' }),
    onSuccess: (x) => { void qc.invalidateQueries({ queryKey: ['bb-panel-mine'] }); nav(`/painel/${x.data.shop_id}/hoje`) } })
  if (!logged) return <NeedLogin what="Painel da barbearia" />
  if (r.isLoading) return <Spinner />
  if (r.error) return <div className="mx-auto max-w-3xl px-4 py-16"><ErrorNote error={r.error} /></div>
  const m = r.data!.data
  if (m.shops.length === 1 && !m.invites.length) { nav(`/painel/${m.shops[0].id}/hoje`, { replace: true }); return null }
  return (
    <div className="mx-auto max-w-3xl px-4 py-12">
      <h1 className="display text-5xl font-bold">Painel</h1>
      {m.invites.length > 0 && <div className="mt-6 space-y-2">{m.invites.map((i) => (
        <div key={i.id} className="flex items-center gap-3 border-l-4 border-brand bg-white p-4"><p className="flex-1 text-sm">Convite para entrar em <b>{i.shop}</b> como {i.role_label}.</p>
          <button type="button" className="btn-ink btn-sm" onClick={() => accept.mutate(i.id)} disabled={accept.isPending}>Aceitar</button></div>))}
        {accept.error && <ErrorNote error={accept.error} />}</div>}
      <ul className="mt-6 space-y-2">{m.shops.map((s) => (
        <li key={s.id}><Link to={`/painel/${s.id}/hoje`} className="card flex items-center gap-3 p-4 hover:border-ink/40"><span className="display flex-1 text-xl font-semibold">{s.name}</span><span className="text-xs text-neutral-500">{s.role_label}</span></Link></li>))}</ul>
      {!m.shops.length && !m.invites.length && <div className="mt-6"><Empty title="Você ainda não tem barbearia aqui"><Link to="/para-barbearias" className="font-semibold underline">Cadastre a sua</Link> ou peça ao dono para te convidar pelo e-mail da sua conta Google.</Empty></div>}
      {m.shops.length > 0 && <p className="mt-6 text-sm"><Link to="/para-barbearias" className="underline">Cadastrar outra barbearia</Link></p>}
    </div>
  )
}
