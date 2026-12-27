import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { Bike, ShoppingBag, Store as StoreIcon, TicketPercent, X } from 'lucide-react'
import { api, googleLoginUrl } from '@/services/api'
import { useActiveCart, useCart } from '@/services/cart'
import { brl, eta, openText } from '@/services/format'
import { usePlace } from '@/services/place'
import { useQuote } from '@/services/quote'
import { useMe } from '@/services/session'
import type { Quote, Store } from '@/services/types'
import { usePlaceModal } from '@/components/PlaceModal'
import { Photo } from '@/components/StoreCard'
import { Empty, ErrorNote, Stepper } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'

/** Valores da sacola, sempre os do servidor. */
export function Totals({ q, kind }: { q: Quote; kind: 'delivery' | 'pickup' }) {
  const row = 'flex justify-between gap-4'
  return (
    <dl className="space-y-2 text-sm">
      <div className={row}><dt>Produtos</dt><dd>{brl(q.subtotal_cents)}</dd></div>
      {kind === 'delivery' && <div className={row}><dt>Entrega</dt><dd>{q.delivery.fee == null ? 'A calcular' : q.delivery.fee === 0 ? 'Grátis' : brl(q.delivery.fee)}</dd></div>}
      {q.discounts.map((d, i) => <div key={i} className={`${row} font-semibold text-ok`}><dt>{d.label}</dt><dd>− {brl(d.cents)}</dd></div>)}
      <div className={`${row} border-t border-line pt-3 text-xl font-black`}><dt>Total</dt><dd>{brl(q.total_cents)}</dd></div>
      {q.notes.map((n) => <p key={n} className="text-muted">{n}</p>)}
    </dl>
  )
}

export const KIND_BUTTON = (on: boolean) => `flex min-h-14 flex-1 items-center justify-center gap-2 rounded-xl border-2 font-bold ${on ? 'border-ink bg-ink text-paper' : 'border-black/10 bg-white hover:border-ink'}`

export function CartPage() {
  const cart = useActiveCart()
  const { qty, patch, clear } = useCart()
  const place = usePlace((s) => s.place)
  const show = usePlaceModal((s) => s.show)
  const { logged } = useMe()
  const nav = useNavigate()
  const { quote: q, error, isFetching } = useQuote(cart, place)
  const store = useQuery({ queryKey: ['store-modes', cart?.store.slug], enabled: !!cart, queryFn: () => api<{ data: Store }>(`/delivery/lojas/${cart!.store.slug}`, { auth: false }), staleTime: 60_000 }).data?.data
  const [code, setCode] = useState(cart?.coupon ?? '')
  // A primeira escolha é a forma que a loja atende
  useEffect(() => { if (store && cart && (!cart.kind || (cart.kind === 'delivery' && !store.delivers) || (cart.kind === 'pickup' && !store.pickup))) patch({ kind: store.delivers ? 'delivery' : 'pickup' }) }, [store, cart?.kind])   // eslint-disable-line react-hooks/exhaustive-deps
  useSeo({ title: 'Sacola | Delivery Food da Quebrada', noindex: true })
  if (!cart) return <div className="wrap max-w-xl py-16"><Empty title="Sua sacola está vazia"><ShoppingBag className="mx-auto mb-4 size-10" aria-hidden /><Link to="/lojas" className="btn-dark">Ver lojas</Link></Empty></div>
  const kind = cart.kind ?? 'delivery'
  const stop = !q ? null : !q.open.ok ? openText(q.open) : q.missing_cents ? `Faltam ${brl(q.missing_cents)} em produtos para o pedido mínimo.` : kind === 'delivery' && q.delivery.fee == null ? q.delivery.error : null
  const next = () => { if (logged) void nav('/finalizar'); else { try { sessionStorage.setItem('dl-back', '/finalizar') } catch { /* modo privado */ } window.location.assign(googleLoginUrl(false)) } }
  return (
    <div className="wrap max-w-5xl pb-16 pt-8">
      <div className="mb-5 flex flex-wrap items-end justify-between gap-3"><div><h1 className="display text-4xl">Sacola</h1><p className="mt-1">Pedido em <Link to={`/loja/${cart.store.slug}`} className="font-bold underline">{cart.store.name}</Link></p></div><button type="button" onClick={clear} className="min-h-11 text-sm font-semibold underline">Esvaziar</button></div>
      <div className="grid gap-5 lg:grid-cols-[1.5fr_1fr] lg:items-start">
        <div className="space-y-5">
          <ul className="surface divide-y divide-line">{cart.items.map((i) => { const l = q?.lines.find((x, n) => x.product_id === i.product_id && n === cart.items.indexOf(i)); return <li key={i.key} className="flex gap-3 p-4"><Photo src={i.photo} className="size-16 shrink-0 rounded-xl" /><div className="min-w-0 flex-1"><div className="flex justify-between gap-3"><b>{i.name}</b><b className="shrink-0">{brl((l?.unit_cents ?? i.unit_cents) * i.qty)}</b></div>{i.labels.length > 0 && <p className="text-sm text-muted">{i.labels.join(', ')}</p>}{i.note && <p className="text-sm">Obs.: {i.note}</p>}<div className="mt-2 flex items-center gap-2"><Stepper small value={i.qty} onChange={(n) => qty(i.key, n)} label={i.name} /><button type="button" onClick={() => qty(i.key, 0)} className="min-h-10 px-2 text-sm font-semibold underline">Tirar</button></div></div></li> })}</ul>
          <Link to={`/loja/${cart.store.slug}`} className="btn-line w-full">Adicionar mais itens</Link>
        </div>
        <aside className="surface space-y-5 p-5 lg:sticky lg:top-24">
          <div role="group" aria-label="Como receber" className="flex gap-2">{store?.delivers !== false && <button type="button" aria-pressed={kind === 'delivery'} onClick={() => patch({ kind: 'delivery' })} className={KIND_BUTTON(kind === 'delivery')}><Bike className="size-5" aria-hidden />Entrega</button>}{store?.pickup !== false && <button type="button" aria-pressed={kind === 'pickup'} onClick={() => patch({ kind: 'pickup' })} className={KIND_BUTTON(kind === 'pickup')}><StoreIcon className="size-5" aria-hidden />Retirada</button>}</div>
          {kind === 'delivery' && <button type="button" onClick={show} className="w-full rounded-xl bg-mist p-3 text-left text-sm"><span className="text-muted">Entregar em</span><b className="block truncate">{place?.label ?? 'Nenhum endereço escolhido'}</b><span className="underline">{place ? 'Trocar' : 'Informar'}</span></button>}
          <form onSubmit={(e) => { e.preventDefault(); patch({ coupon: code.trim().toUpperCase() }) }}><label className="text-sm font-bold" htmlFor="cupom">Cupom</label>{cart.coupon && q?.coupon ? <p className="mt-1.5 flex items-center justify-between rounded-xl border-2 border-dashed border-ok px-3 py-1.5 font-bold text-ok"><span className="inline-flex items-center gap-2"><TicketPercent className="size-5" aria-hidden />{cart.coupon}</span><button type="button" onClick={() => { setCode(''); patch({ coupon: '' }) }} aria-label="Tirar cupom" className="grid size-10 place-items-center"><X className="size-4" /></button></p>
            : <div className="mt-1.5 flex gap-2"><input id="cupom" value={code} onChange={(e) => setCode(e.target.value)} maxLength={30} autoCapitalize="characters" className="field min-w-0 uppercase" /><button className="btn-line">Aplicar</button></div>}{q?.coupon_error && cart.coupon && <p role="alert" className="mt-1.5 text-sm font-medium text-alert">{q.coupon_error}</p>}</form>
          {q?.loyalty && q.points_balance >= q.loyalty.reward_points && <label className="flex items-center gap-2 rounded-xl bg-brand/25 p-3 text-sm font-semibold"><input type="checkbox" checked={cart.use_points} onChange={(e) => patch({ use_points: e.target.checked })} className="size-5 accent-ink" />Usar {q.loyalty.reward_points.toLocaleString('pt-BR')} dos seus {q.points_balance.toLocaleString('pt-BR')} pontos: {brl(q.loyalty.reward_cents)} de desconto</label>}
          {!!error && <ErrorNote error={error} />}
          {q && <><Totals q={q} kind={kind} /><p className="text-sm text-muted">Previsão: {eta(q.eta)}</p></>}
          {stop && <p role="alert" className="rounded-xl bg-ink px-4 py-3 text-sm font-semibold text-paper">{stop}</p>}
          <button type="button" disabled={!q || !!stop || isFetching} onClick={next} className="btn-primary w-full">{logged ? 'Continuar' : 'Entrar com Google e continuar'}</button>
        </aside>
      </div>
    </div>
  )
}
