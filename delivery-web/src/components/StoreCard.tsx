import { Link } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Clock, Heart, MapPin } from 'lucide-react'
import { api, googleLoginUrl } from '@/services/api'
import { brl, eta, km, openText } from '@/services/format'
import { useMe } from '@/services/session'
import type { Card, Offer, Product } from '@/services/types'
import { Rating } from './Stars'
import { CategoryIcon } from './Ui'

type Favs = { data: { stores: Card[]; products: (Product & { store: { slug: string; name: string } })[] } }
export function useFavorites() {
  const { logged } = useMe()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['favorites'], enabled: logged, queryFn: () => api<Favs>('/delivery/favoritos'), staleTime: 60_000 })
  const m = useMutation({ mutationFn: (v: { store: string; product_id?: number; on: boolean }) => api('/delivery/favoritos', { method: 'PUT', body: v }), onSettled: () => qc.invalidateQueries({ queryKey: ['favorites'] }) })
  const has = (store: string, product?: number) => (product ? !!q.data?.data.products.some((p) => p.id === product) : !!q.data?.data.stores.some((s) => s.slug === store))
  return { q, has, busy: m.isPending, toggle: (store: string, product_id?: number) => { if (!logged) { window.location.assign(googleLoginUrl()); return } m.mutate({ store, product_id, on: !has(store, product_id) }) } }
}

export function FavButton({ store, product, name, className = '' }: { store: string; product?: number; name: string; className?: string }) {
  const f = useFavorites()
  const on = f.has(store, product)
  return <button type="button" aria-pressed={on} aria-label={`${on ? 'Tirar' : 'Guardar'} ${name} ${on ? 'dos' : 'nos'} favoritos`} disabled={f.busy} onClick={() => f.toggle(store, product)} className={`grid size-11 place-items-center rounded-full bg-white text-ink shadow ring-1 ring-black/5 ${className}`}><Heart className={`size-5 ${on ? 'fill-alert text-alert' : ''}`} /></button>
}

export function Photo({ src, alt = '', icon, className = '' }: { src: string | null; alt?: string; icon?: string | null; className?: string }) {
  return src ? <img src={src} alt={alt} loading="lazy" className={`object-cover ${className}`} /> : <span className={`grid place-items-center bg-neutral-200 text-neutral-500 ${className}`}><CategoryIcon icon={icon} className="size-1/3 max-h-12 max-w-12" /></span>
}

/** Taxa que vale para o endereço de quem olha; sem endereço, só diz se entrega. */
export function FeeText({ s }: { s: Card }) {
  if (!s.delivers) return <>Só retirada</>
  if (s.fee_error) return <span className="text-alert">Não entrega neste endereço</span>
  if (s.fee_cents === 0) return <b className="text-ok">Entrega grátis</b>
  if (s.fee_cents != null) return <>Entrega {brl(s.fee_cents)}</>
  return <>{s.pickup ? 'Entrega e retirada' : 'Entrega'}</>
}

export function StoreCard({ s }: { s: Card }) {
  return (
    <article className="surface group relative flex h-full flex-col overflow-hidden transition hover:shadow-lg">
      <div className="relative"><Photo src={s.cover} icon={s.category?.icon} className={`aspect-[16/8] w-full ${s.open.ok ? '' : 'opacity-60 grayscale'}`} />
        {s.promos[0] && <span className="absolute bottom-2 left-2 rounded-lg bg-brand px-2 py-1 text-xs font-extrabold text-ink">{s.promos[0]}</span>}
        <FavButton store={s.slug} name={s.name} className="absolute right-2 top-2 z-10" /></div>
      <div className="flex flex-1 gap-3 p-4">
        {s.logo && <img src={s.logo} alt="" loading="lazy" className="size-12 shrink-0 rounded-xl object-cover ring-1 ring-black/5" />}
        <div className="min-w-0 flex-1 space-y-1 text-sm">
          {s.sponsored && <p className="text-xs font-bold text-muted">Patrocinado</p>}
          <h3 className="truncate text-base font-extrabold"><Link to={`/loja/${s.slug}`} className="after:absolute after:inset-0">{s.name}</Link></h3>
          <p className="flex flex-wrap items-center gap-x-2"><Rating value={s.rating} count={s.reviews} /><span className="text-muted">{s.category?.name}</span></p>
          <p className="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-muted"><span className="inline-flex items-center gap-1"><Clock className="size-3.5" aria-hidden />{eta(s.eta)}{!s.eta.with_ride && s.delivers && ' de preparo'}</span>{s.km != null && <span className="inline-flex items-center gap-1"><MapPin className="size-3.5" aria-hidden />{km(s.km)}</span>}</p>
          <p><FeeText s={s} />{s.min_order_cents > 0 && <span className="text-muted"> · mínimo {brl(s.min_order_cents)}</span>}</p>
          <p className={`font-semibold ${s.open.ok ? 'text-ok' : 'text-muted'}`}>{openText(s.open)}</p>
        </div>
      </div>
    </article>
  )
}

export const StoreGrid = ({ list }: { list: Card[] }) => <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">{list.map((s) => <li key={s.id}><StoreCard s={s} /></li>)}</ul>
export const StoreRow = ({ list }: { list: Card[] }) => <ul className="no-bar -mx-4 flex snap-x scroll-px-4 gap-4 overflow-x-auto px-4 pb-2">{list.map((s) => <li key={s.id} className="w-72 shrink-0 snap-start"><StoreCard s={s} /></li>)}</ul>

/** Preço de vitrine: já soma o mais barato das escolhas obrigatórias (tamanho, sabor). */
export function Price({ p, className = '' }: { p: { price_cents: number; promo_cents: number | null; extra_cents?: number; price_varies?: boolean }; className?: string }) {
  const x = p.extra_cents ?? 0
  return <span className={className}>{p.price_varies && <span className="text-sm">A partir de </span>}{p.promo_cents != null ? <><b className="text-ok">{brl(p.promo_cents + x)}</b> <s className="text-sm text-muted">{brl(p.price_cents + x)}</s></> : <b>{brl(p.price_cents + x)}</b>}</span>
}

export function OfferCard({ p }: { p: Offer }) {
  return <Link to={`/loja/${p.store.slug}?produto=${p.id}`} className={`surface flex h-full gap-3 p-3 hover:shadow-lg ${p.available && p.store.open ? '' : 'opacity-60'}`}><Photo src={p.photo} className="size-20 shrink-0 rounded-xl" /><span className="min-w-0"><b className="line-clamp-2">{p.name}</b><span className="block truncate text-sm text-muted">{p.store.name}</span><Price p={p} className="mt-1 block" />{!p.available ? <span className="text-xs font-semibold">Esgotado</span> : !p.store.open && <span className="text-xs font-semibold">Loja fechada agora</span>}</span></Link>
}
