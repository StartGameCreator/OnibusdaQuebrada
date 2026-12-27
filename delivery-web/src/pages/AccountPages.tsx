import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Bell, Bike, ChevronRight, Heart, LayoutDashboard, LogOut, MapPin, ReceiptText } from 'lucide-react'
import { api } from '@/services/api'
import { useAccount } from '@/services/account'
import { useCatalog } from '@/services/catalog'
import { brl, plural, when } from '@/services/format'
import { useLive } from '@/services/live'
import { disablePush, enablePush, pushOn, pushPossible } from '@/services/push'
import { useLogout, useMe } from '@/services/session'
import type { Notice, OrderRow, Paged } from '@/services/types'
import { usePlaceModal } from '@/components/PlaceModal'
import { Photo, StoreGrid, useFavorites, Price } from '@/components/StoreCard'
import { Empty, ErrorNote, NeedLogin, Pager, Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'
import { tone, useRepeat } from './OrderPage'

export function OrdersPage() {
  const { logged } = useMe()
  const [page, setPage] = useState(1)
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['orders', page], enabled: logged, queryFn: () => api<Paged<OrderRow>>(`/delivery/pedidos?page=${page}`), refetchInterval: 30_000 })
  useLive(['dl.order'], () => void qc.invalidateQueries({ queryKey: ['orders'] }))
  const repeat = useRepeat()
  useSeo({ title: 'Meus pedidos | Delivery Food da Quebrada', noindex: true })
  if (!logged) return <NeedLogin title="Meus pedidos">Entre com a sua conta Google para ver e acompanhar os seus pedidos.</NeedLogin>
  if (r.isLoading) return <Spinner />
  return (
    <div className="wrap max-w-3xl pb-16 pt-8"><h1 className="display mb-5 text-4xl">Meus pedidos</h1>
      {!!(r.error ?? repeat.error) && <div className="mb-4"><ErrorNote error={r.error ?? repeat.error} /></div>}
      {r.data && !r.data.data.length && <Empty title="Nenhum pedido ainda"><Link to="/lojas" className="btn-dark mt-2">Ver lojas</Link></Empty>}
      <ul className="space-y-3">{r.data?.data.map((o) => <li key={o.id} className="surface p-4"><Link to={`/pedido/${o.code}`} className="flex items-center gap-4"><Photo src={o.store.logo} className="size-14 shrink-0 rounded-xl" /><span className="min-w-0 flex-1"><span className="flex flex-wrap items-center gap-x-3 gap-y-1"><b>{o.store.name}</b><span className={`rounded-full px-2.5 py-0.5 text-xs font-bold ${tone(o.status)}`}>{o.status_label}</span></span><span className="block truncate text-sm text-muted">{o.items.map((i) => `${i.qty}× ${i.name}`).join(', ')}</span><span className="text-sm">{when(o.created_at)} · {brl(o.total_cents)}</span></span><ChevronRight className="size-5 shrink-0" aria-hidden /></Link>
        {['delivered', 'cancelled', 'refunded'].includes(o.status) && <div className="mt-3 flex gap-2 border-t border-line pt-3">{o.store.live && <button type="button" disabled={repeat.isPending} onClick={() => repeat.mutate(o.code)} className="btn-line btn-sm">Pedir de novo</button>}{o.status === 'delivered' && !o.reviewed && <Link to={`/pedido/${o.code}`} className="btn-line btn-sm">Avaliar</Link>}</div>}</li>)}</ul>
      <Pager meta={r.data?.meta} page={page} onPage={setPage} /></div>
  )
}

export function FavoritesPage() {
  const { logged } = useMe()
  const { q } = useFavorites()
  useSeo({ title: 'Favoritos | Delivery Food da Quebrada', noindex: true })
  if (!logged) return <NeedLogin title="Favoritos">Entre com a sua conta Google para guardar lojas e produtos.</NeedLogin>
  if (q.isLoading) return <Spinner />
  const d = q.data?.data
  return <div className="wrap pb-16 pt-8"><h1 className="display mb-5 text-4xl">Favoritos</h1>{q.error && <ErrorNote error={q.error} />}{d && !d.stores.length && !d.products.length && <Empty title="Nada guardado ainda">Toque no coração de uma loja ou produto para achar rápido depois.<br /><Link to="/lojas" className="btn-dark mt-4">Ver lojas</Link></Empty>}
    {!!d?.stores.length && <StoreGrid list={d.stores} />}{!!d?.products.length && <><h2 className="display mb-3 mt-10 text-2xl">Produtos</h2><ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">{d.products.map((p) => <li key={p.id}><Link to={`/loja/${p.store.slug}?produto=${p.id}`} className="surface flex gap-3 p-3 hover:shadow-lg"><Photo src={p.photo} className="size-20 shrink-0 rounded-xl" /><span className="min-w-0"><b className="line-clamp-2">{p.name}</b><span className="block truncate text-sm text-muted">{p.store.name}</span><Price p={p} /></span></Link></li>)}</ul></>}</div>
}

export function NoticesPage() {
  const { logged } = useMe()
  const qc = useQueryClient()
  const r = useQuery({ queryKey: ['notices'], enabled: logged, queryFn: () => api<{ data: Notice[] }>('/delivery/avisos') })
  const read = useMutation({ mutationFn: () => api('/delivery/avisos/lidos', { method: 'POST' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['account'] }) })
  const fresh = r.data?.data.some((n) => !n.read)
  // Abriu a tela, leu os avisos; a marca de "novo" fica até a próxima visita
  useEffect(() => { if (fresh) read.mutate() }, [fresh])   // eslint-disable-line react-hooks/exhaustive-deps
  useSeo({ title: 'Avisos | Delivery Food da Quebrada', noindex: true })
  if (!logged) return <NeedLogin title="Avisos" />
  if (r.isLoading) return <Spinner />
  return <div className="wrap max-w-3xl space-y-5 pb-16 pt-8"><h1 className="display text-4xl">Avisos</h1><PushCard />{r.error && <ErrorNote error={r.error} />}{r.data && !r.data.data.length ? <Empty title="Nenhum aviso" /> : <ul className="surface divide-y divide-line px-5">{r.data?.data.map((n) => { const body = <><span className="flex items-center gap-2 font-bold">{!n.read && <span className="size-2.5 rounded-full bg-alert" aria-label="Novo" />}{n.title}</span>{n.body && <span className="block text-sm">{n.body}</span>}<span className="text-xs text-muted">{when(n.at)}</span></>; return <li key={n.id} className="py-4">{n.link?.startsWith('/') ? <Link to={n.link} className="block hover:underline">{body}</Link> : body}</li> })}</ul>}</div>
}

/** Avisos no aparelho, só quando o servidor tem as chaves e o navegador permite. */
export function PushCard() {
  const key = useCatalog()?.push_key
  const [on, setOn] = useState<boolean | null>(null)
  useEffect(() => { void pushOn().then(setOn).catch(() => setOn(false)) }, [])
  const m = useMutation({ mutationFn: async (v: boolean) => { if (v) await enablePush(key!); else await disablePush(); return v }, onSuccess: setOn })
  if (!key || !pushPossible() || on === null) return null
  return <section className="surface flex flex-wrap items-center justify-between gap-3 p-5"><div className="flex items-center gap-3"><Bell className="size-6 shrink-0" aria-hidden /><div><b>Avisos neste aparelho</b><p className="text-sm text-muted">Saiba quando o pedido mudar, mesmo com o site fechado.</p></div></div><button type="button" disabled={m.isPending} onClick={() => m.mutate(!on)} className={on ? 'btn-line btn-sm' : 'btn-dark btn-sm'}>{on ? 'Desligar' : 'Ligar avisos'}</button>{m.error && <div className="basis-full"><ErrorNote error={m.error} /></div>}</section>
}

export function AccountPage() {
  const { me, logged } = useMe()
  const acc = useAccount()
  const show = usePlaceModal((s) => s.show)
  const logout = useLogout()
  useSeo({ title: 'Minha conta | Delivery Food da Quebrada', noindex: true })
  if (!logged) return <NeedLogin title="Minha conta" />
  const row = 'flex min-h-16 w-full items-center gap-4 px-5 text-left font-bold hover:bg-black/5'
  const link = (to: string, I: typeof Bell, l: string, sub?: string) => <li><Link to={to} className={row}><I className="size-5 shrink-0" aria-hidden /><span className="min-w-0 flex-1">{l}{sub && <span className="block text-sm font-normal text-muted">{sub}</span>}</span><ChevronRight className="size-5" aria-hidden /></Link></li>
  return (
    <div className="wrap max-w-3xl space-y-5 pb-16 pt-8"><div><h1 className="display text-4xl">{me ? `Olá, ${me.name.split(' ')[0]}` : 'Minha conta'}</h1>{me && <p className="text-muted">{me.email}</p>}</div>
      <ul className="surface divide-y divide-line overflow-hidden">{link('/pedidos', ReceiptText, 'Meus pedidos')}{link('/favoritos', Heart, 'Favoritos')}{link('/avisos', Bell, 'Avisos', acc?.unread ? plural(acc.unread, 'novo', 'novos') : undefined)}<li><button type="button" onClick={show} className={row}><MapPin className="size-5 shrink-0" aria-hidden /><span className="flex-1">Endereços de entrega</span><ChevronRight className="size-5" aria-hidden /></button></li></ul>
      <ul className="surface divide-y divide-line overflow-hidden">{link('/painel', LayoutDashboard, 'Painel da loja', acc?.invites ? `Você tem ${plural(acc.invites, 'convite', 'convites')} de loja` : acc?.stores ? plural(acc.stores, 'loja', 'lojas') : 'Cadastre a sua loja')}{link('/entregador', Bike, 'Área do entregador', acc?.courier ? undefined : 'Cadastre-se para entregar')}</ul>
      {!!acc?.loyalty.length && <section className="surface p-5"><h2 className="display text-xl">Meus pontos</h2><ul className="mt-2 divide-y divide-line">{acc.loyalty.map((l) => <li key={l.store.slug} className="flex justify-between gap-3 py-3"><Link to={`/loja/${l.store.slug}`} className="font-bold underline">{l.store.name}</Link><span className="text-right"><b>{l.points.toLocaleString('pt-BR')} pontos</b>{l.rule && <span className="block text-sm text-muted">{l.rule.reward_points.toLocaleString('pt-BR')} valem {brl(l.rule.reward_cents)}</span>}</span></li>)}</ul></section>}
      <PushCard />
      <div className="flex flex-wrap gap-3"><button type="button" onClick={() => logout.mutate()} className="btn-line"><LogOut className="size-5" aria-hidden />Sair</button><a href="https://onibus.daquebrada.app.br/perfil" className="inline-flex min-h-12 items-center text-sm font-semibold underline">Apagar minha conta</a></div></div>
  )
}
