import { useEffect, useMemo, useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { ChevronLeft, Clock, MapPin, Navigation, Phone, Search, Share2, ShoppingBag } from 'lucide-react'
import { ApiError, api, qs } from '@/services/api'
import { cartCount, cartTotal, useActiveCart } from '@/services/cart'
import { go, useCatalog, visit } from '@/services/catalog'
import { brl, date, DAYS, eta, km, one, openText, phone, plural, todayKey } from '@/services/format'
import { at, usePlace } from '@/services/place'
import type { Paged, Product, Review, Store } from '@/services/types'
import { NotFound } from '@/components/NotFound'
import { usePlaceModal } from '@/components/PlaceModal'
import { ProductModal } from '@/components/ProductModal'
import { ReportButton } from '@/components/Report'
import { FavButton, FeeText, Photo, Price } from '@/components/StoreCard'
import { Rating } from '@/components/Stars'
import { Empty, ErrorNote, Pager, Spinner, Zap } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'
import { CouponList } from './CouponsPage'

const TABS = [['cardapio', 'Cardápio'], ['avaliacoes', 'Avaliações'], ['sobre', 'Sobre a loja']] as const

/** /loja/{slug} */
export function StorePage() {
  const { slug = '' } = useParams()
  const [params, setParams] = useSearchParams()
  const place = usePlace((s) => s.place)
  const show = usePlaceModal((s) => s.show)
  const cart = useActiveCart()
  const [q, setQ] = useState('')
  const r = useQuery({ queryKey: ['store', slug, at(place)], queryFn: () => api<{ data: Store }>(`/delivery/lojas/${slug}${qs(at(place))}`, { auth: false }), refetchInterval: 60_000, retry: (n, e) => n < 1 && !(e instanceof ApiError && e.status === 404), placeholderData: (p) => (p?.data.slug === slug ? p : undefined) })
  const s = r.data?.data
  useEffect(() => { if (s) visit(s.slug) }, [s?.slug])   // eslint-disable-line react-hooks/exhaustive-deps
  const kind = s?.category?.name ?? 'Delivery'
  useSeo({ title: s ? `${s.name}: ${kind} em ${s.city}/${s.uf} | Delivery Food da Quebrada` : 'Delivery Food da Quebrada', path: `/loja/${slug}`, image: s?.cover, description: s?.about?.slice(0, 200) ?? (s ? `${kind} em ${s.city}. Veja o cardápio e peça online.` : undefined) })
  const sections = useMemo(() => { const t = q.trim().toLowerCase(); return (s?.sections ?? []).map((x) => ({ ...x, products: t ? x.products.filter((p) => `${p.name} ${p.description ?? ''}`.toLowerCase().includes(t)) : x.products })).filter((x) => x.products.length) }, [s, q])
  if (r.isLoading) return <Spinner />
  if (r.error instanceof ApiError && r.error.status === 404) return <NotFound />
  if (r.error || !s) return <div className="wrap max-w-xl py-16"><ErrorNote error={r.error} /></div>
  const tab = params.get('aba') ?? 'cardapio'
  const pid = Number(params.get('produto'))
  const product = s.sections.flatMap((x) => x.products).find((p) => p.id === pid)
  const open = (p: Product | null) => { const n = new URLSearchParams(params); if (p) n.set('produto', String(p.id)); else n.delete('produto'); setParams(n, { replace: !p, preventScrollReset: true }) }
  const share = () => { const d = { title: s.name, url: s.url }; if (navigator.share) void navigator.share(d).catch(() => {}); else void navigator.clipboard?.writeText(s.url) }
  const count = cart?.store.slug === s.slug ? cartCount(cart) : 0
  return (
    <div className="pb-24">
      <div className="relative"><Photo src={s.cover} icon={s.category?.icon} className={`h-44 w-full sm:h-64 ${s.open.ok ? '' : 'grayscale'}`} /><div className="wrap absolute inset-x-0 top-3 flex justify-between"><Link to="/lojas" aria-label="Voltar para as lojas" className="grid size-11 place-items-center rounded-full bg-white shadow"><ChevronLeft className="size-5" /></Link><span className="flex gap-2"><button type="button" onClick={share} aria-label="Compartilhar loja" className="grid size-11 place-items-center rounded-full bg-white shadow"><Share2 className="size-5" /></button><FavButton store={s.slug} name={s.name} /></span></div></div>
      <div className="wrap relative -mt-8">
        <section className="surface p-5">
          <div className="flex gap-4">{s.logo && <img src={s.logo} alt="" className="size-20 shrink-0 rounded-2xl object-cover ring-1 ring-black/5" />}<div className="min-w-0"><h1 className="display text-3xl sm:text-4xl">{s.name}</h1><p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1"><button type="button" onClick={() => setParams({ aba: 'avaliacoes' }, { replace: true, preventScrollReset: true })}><Rating value={s.rating} count={s.reviews} /></button><span className="text-sm text-muted">{s.categories.map((c) => c.name).join(', ')} · {s.neighborhood}, {s.city}</span></p></div></div>
          <p className={`mt-4 rounded-xl px-4 py-3 font-bold ${s.open.ok ? 'bg-ok/10 text-ok' : 'bg-ink text-paper'}`}>{openText(s.open)}{!s.open.ok && <span className="block text-sm font-normal">Dá para ver o cardápio, mas a loja não recebe pedidos agora.</span>}</p>
          <dl className="mt-4 grid grid-cols-2 gap-x-6 gap-y-3 text-sm sm:grid-cols-4">
            <div><dt className="text-muted">Tempo</dt><dd className="font-bold">{eta(s.eta)}{!s.eta.with_ride && ' de preparo'}</dd></div>
            <div><dt className="text-muted">Entrega</dt><dd className="font-bold"><FeeText s={s} />{s.km != null && ` · ${km(s.km)}`}</dd></div>
            <div><dt className="text-muted">Pedido mínimo</dt><dd className="font-bold">{s.min_order_cents ? brl(s.min_order_cents) : 'Sem mínimo'}</dd></div>
            <div><dt className="text-muted">Pagamento</dt><dd className="font-bold">{s.methods.map((m) => m.label).join(', ') || 'A combinar com a loja'}</dd></div>
          </dl>
          {s.delivers && !place && <button type="button" onClick={show} className="btn-line btn-sm mt-4"><MapPin className="size-4" aria-hidden />Ver taxa no meu endereço</button>}
          {s.fee_error && <p className="mt-3 text-sm font-medium text-alert">{s.fee_error} <button type="button" onClick={show} className="underline">Trocar endereço</button></p>}
          {s.promos.length > 0 && <ul className="mt-4 flex flex-wrap gap-2">{s.promos.map((p) => <li key={p} className="rounded-lg bg-brand px-3 py-1.5 text-sm font-bold">{p}</li>)}</ul>}
        </section>
        <div role="tablist" aria-label="Página da loja" className="no-bar mt-6 flex gap-1 overflow-x-auto border-b border-line">{TABS.map(([k, l]) => <button key={k} type="button" role="tab" aria-selected={tab === k} onClick={() => setParams(k === 'cardapio' ? {} : { aba: k }, { replace: true, preventScrollReset: true })} className={`min-h-11 shrink-0 border-b-[3px] px-3 text-sm font-bold ${tab === k ? 'border-ink' : 'border-transparent text-muted hover:text-ink'}`}>{l}</button>)}</div>
        {tab === 'cardapio' && (
          <div className="pt-5">
            {s.coupons.length > 0 && <div className="mb-6"><CouponList list={s.coupons} /></div>}
            <label className="field mb-3 flex max-w-lg items-center gap-2 py-1"><Search className="size-5 shrink-0 text-muted" aria-hidden /><input type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar nesta loja" aria-label="Buscar nesta loja" className="min-w-0 flex-1 bg-transparent py-1 outline-none" /></label>
            {sections.length > 1 && <nav aria-label="Seções do cardápio" className="no-bar sticky top-[60px] z-20 -mx-4 flex gap-2 overflow-x-auto bg-mist px-4 py-2 max-lg:top-[136px]">{sections.map((x) => <button key={x.id} type="button" onClick={() => document.getElementById(`s-${x.id}`)?.scrollIntoView()} className="chip">{x.name}</button>)}</nav>}
            {!sections.length && <Empty title={q ? 'Nada com esse nome aqui' : 'O cardápio está sendo montado'} />}
            {sections.map((x) => <section key={x.id} id={`s-${x.id}`} className="scroll-mt-52 pt-5"><h2 className="display mb-3 text-2xl">{x.name}</h2><ul className="grid gap-3 md:grid-cols-2">{x.products.map((p) => <li key={p.id}><button type="button" onClick={() => open(p)} className={`surface flex h-full w-full gap-4 p-4 text-left hover:shadow-lg ${p.available ? '' : 'opacity-60'}`}><span className="min-w-0 flex-1"><b className="block">{p.name}</b>{p.description && <span className="mt-0.5 line-clamp-2 block text-sm text-muted">{p.description}</span>}<Price p={p} className="mt-2 block" />{!p.available && <span className="text-sm font-bold">Esgotado</span>}</span>{p.photo && <img src={p.photo} alt="" loading="lazy" className="size-24 shrink-0 rounded-xl object-cover" />}</button></li>)}</ul></section>)}
          </div>
        )}
        {tab === 'avaliacoes' && <Reviews s={s} />}
        {tab === 'sobre' && <About s={s} />}
      </div>
      {count > 0 && <div className="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-paper p-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]"><Link to="/sacola" className="btn-primary mx-auto flex w-full max-w-xl justify-between"><span className="inline-flex items-center gap-2"><ShoppingBag className="size-5" aria-hidden />{plural(count, 'item', 'itens')}</span><span>Ver sacola · {brl(cartTotal(cart))}</span></Link></div>}
      {product && <ProductModal key={product.id} p={product} store={{ slug: s.slug, name: s.name }} canOrder={s.open.ok} onClose={() => open(null)} />}
    </div>
  )
}

function Reviews({ s }: { s: Store }) {
  const cat = useCatalog()
  const [page, setPage] = useState(1)
  const r = useQuery({ queryKey: ['reviews', s.slug, page], queryFn: () => api<Paged<Review>>(`/delivery/lojas/${s.slug}/avaliacoes?page=${page}`, { auth: false }) })
  if (r.isLoading) return <Spinner />
  if (r.error) return <div className="pt-6"><ErrorNote error={r.error} /></div>
  if (!r.data!.data.length) return <div className="pt-6"><Empty title="Nenhuma avaliação ainda">Só avalia quem recebeu um pedido desta loja.</Empty></div>
  return <div className="max-w-3xl pt-5"><ul className="space-y-3">{r.data!.data.map((x) => <li key={x.id} className="surface p-5"><div className="flex flex-wrap items-center justify-between gap-2"><b>{x.author}</b><span className="flex items-center gap-3 text-sm text-muted"><Rating value={x.score} />{date(x.created_at)}</span></div><p className="mt-1 text-xs text-muted">{Object.entries(x.scores).map(([k, v]) => `${cat?.store_criteria[k] ?? k}: ${one(v).replace(',0', '')}`).join(' · ')}</p>{x.comment && <p className="mt-2 whitespace-pre-line">{x.comment}</p>}{x.reply && <p className="mt-3 rounded-xl bg-mist p-3 text-sm"><b className="block">{s.name} respondeu</b>{x.reply}</p>}<ReportButton slug={s.slug} target="review" id={x.id} /></li>)}</ul><Pager meta={r.data!.meta} page={page} onPage={setPage} /></div>
}

function About({ s }: { s: Store }) {
  return (
    <div className="grid gap-4 pt-5 md:grid-cols-2">
      <section className="surface space-y-3 p-5"><h2 className="display text-xl">Sobre</h2>{s.about && <p className="whitespace-pre-line">{s.about}</p>}<p className="flex gap-2"><MapPin className="mt-0.5 size-5 shrink-0" aria-hidden />{s.address}</p>{s.freight_label && <p>{s.freight_label}{s.free_over_cents ? `. Grátis a partir de ${brl(s.free_over_cents)}` : ''}</p>}{s.license_checked && <p className="text-sm text-muted">Licença de funcionamento conferida pela equipe.</p>}
        {s.loyalty && <p className="rounded-xl bg-brand/30 p-3 text-sm"><b>Pontos:</b> cada R$ 1 em produtos vale {plural(s.loyalty.points_per_real, 'ponto', 'pontos')}. Com {s.loyalty.reward_points.toLocaleString('pt-BR')} pontos, {brl(s.loyalty.reward_cents)} de desconto.</p>}
        <div className="flex flex-wrap gap-2 pt-1">{s.has_whatsapp && <a href={go(s.slug, 'whatsapp')} target="_blank" rel="noopener" className="btn-zap btn-sm"><Zap />WhatsApp</a>}{s.phone && <a href={`tel:+55${s.phone}`} className="btn-line btn-sm"><Phone className="size-4" aria-hidden />{phone(s.phone)}</a>}{s.lat != null && <a href={go(s.slug, 'rota')} target="_blank" rel="noopener" className="btn-line btn-sm"><Navigation className="size-4" aria-hidden />Como chegar</a>}</div><ReportButton slug={s.slug} target="store" id={s.id} label="Denunciar esta loja" /></section>
      <section className="surface p-5"><h2 className="display mb-2 flex items-center gap-2 text-xl"><Clock className="size-5" aria-hidden />Horário</h2><ul>{DAYS.map(([k, l]) => <li key={k} className={`flex justify-between gap-4 py-1.5 ${k === todayKey() ? 'font-bold' : ''}`}><span>{l}</span><span className="text-right">{s.hours?.[k]?.length ? s.hours[k]!.map(([a, b]) => `${a} às ${b === '24:00' ? '00:00' : b}`).join(' e ') : 'Fechada'}</span></li>)}</ul></section>
    </div>
  )
}
