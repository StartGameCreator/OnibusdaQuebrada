import type { ReactNode } from 'react'
import { Link } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { ArrowRight, Bike, MapPin, Store, Wallet } from 'lucide-react'
import { api, qs } from '@/services/api'
import { cityName, plural } from '@/services/format'
import { at, usePlace } from '@/services/place'
import type { Card, CategoryRef, City, Coupon, Offer } from '@/services/types'
import { AdBanner } from '@/components/Ads'
import { usePlaceModal } from '@/components/PlaceModal'
import { OfferCard, StoreRow } from '@/components/StoreCard'
import { CategoryIcon, ErrorNote, Section, Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'
import { CouponList } from './CouponsPage'

interface Banner { id: number; title: string; text: string | null; image: string | null; link: string | null; sponsored: boolean }
type Rows = 'featured' | 'nearby' | 'open_now' | 'free' | 'popular' | 'best' | 'promos' | 'new'
type Home = { total: number; open: number; categories: (CategoryRef & { count: number })[]; banners: Banner[]; coupons: Coupon[]; deals: Offer[]; cities: City[] } & Record<Rows, Card[]>

const More = ({ to, children = 'Ver todas' }: { to: string; children?: ReactNode }) => <Link to={to} className="inline-flex min-h-11 items-center gap-1 font-bold hover:underline">{children} <ArrowRight className="size-4" aria-hidden /></Link>

export function HomePage() {
  const place = usePlace((s) => s.place)
  const show = usePlaceModal((s) => s.show)
  const r = useQuery({ queryKey: ['home', at(place)], queryFn: () => api<{ data: Home }>(`/delivery/inicio${qs(at(place))}`, { auth: false }) })
  useSeo({ title: 'Delivery Food da Quebrada: peça das lojas do seu bairro', path: '/', description: 'Peça comida, mercado, farmácia e mais nas lojas do seu bairro. Entrega ou retirada, com acompanhamento do pedido.',
    jsonLd: { '@context': 'https://schema.org', '@type': 'WebSite', name: 'Delivery Food da Quebrada', url: 'https://deliveryfood.daquebrada.app.br/', potentialAction: { '@type': 'SearchAction', target: 'https://deliveryfood.daquebrada.app.br/lojas?q={busca}', 'query-input': 'required name=busca' } } })
  const d = r.data?.data
  const row = (k: Rows, title: string, to?: string) => !!d?.[k].length && <Section title={title} className="!py-6" action={to && <More to={to} />}><StoreRow list={d[k]} /></Section>
  return (
    <>
      <section className="bg-ink text-paper"><div className="wrap grid gap-6 py-10 sm:py-14 lg:grid-cols-[1.4fr_1fr] lg:items-end">
        <div><h1 className="display max-w-3xl text-4xl sm:text-6xl">Bateu a fome? <span className="mt-1 block text-2xl text-brand sm:text-4xl">O Delivery da Quebrada entrega.</span></h1><p className="mt-4 max-w-xl text-lg text-neutral-300">Peça das lojas daqui, com entrega ou retirada, e acompanhe cada passo até a sua porta.</p></div>
        <button type="button" onClick={show} className="flex w-full items-center gap-3 rounded-2xl bg-brand p-4 text-left text-ink hover:bg-brand-strong"><MapPin className="size-6 shrink-0" aria-hidden /><span className="min-w-0 flex-1"><span className="block text-sm">{place ? 'Entregar em' : 'Veja taxa e tempo de entrega'}</span><b className="block truncate text-lg">{place?.label ?? 'Informar meu endereço'}</b></span><ArrowRight className="size-5 shrink-0" aria-hidden /></button>
      </div></section>
      {r.isLoading && <Spinner />}
      {r.error && <div className="wrap py-10"><ErrorNote error={r.error} /></div>}
      {d && <>
        {d.banners.length > 0 && <section aria-label="Destaques" className="wrap pt-6"><ul className="no-bar -mx-4 flex snap-x scroll-px-4 gap-4 overflow-x-auto px-4">{d.banners.map((b) => { const body = <><span className="absolute inset-0 bg-gradient-to-r from-black/75 to-black/10" />{b.image && <img src={b.image} alt="" className="absolute inset-0 -z-10 size-full object-cover" />}<span className="relative block max-w-md p-6 text-paper">{b.sponsored && <span className="text-xs font-bold">Patrocinado</span>}<b className="display block text-2xl sm:text-3xl">{b.title}</b>{b.text && <span className="mt-1 block">{b.text}</span>}</span></>; const cls = 'relative isolate flex min-h-44 w-full items-end overflow-hidden rounded-3xl bg-ink'; return <li key={b.id} className="w-[88%] shrink-0 snap-start sm:w-[640px]">{b.link ? <Link to={b.link} className={cls}>{body}</Link> : <div className={cls}>{body}</div>}</li> })}</ul></section>}
        <section aria-label="Categorias" className="wrap py-6"><ul className="grid grid-cols-3 gap-2 min-[420px]:grid-cols-4 sm:grid-cols-6 lg:grid-cols-9">{d.categories.map((c) => <li key={c.slug}><Link to={`/categoria/${c.slug}`} className="flex h-full flex-col items-center gap-2 rounded-2xl bg-white p-3 text-center text-xs font-bold ring-1 ring-black/5 hover:bg-brand"><span className="grid size-11 place-items-center rounded-full bg-mist"><CategoryIcon icon={c.icon} /></span><span>{c.name}{c.count > 0 && <span className="font-semibold text-muted"> ({c.count})</span>}</span></Link></li>)}</ul></section>
        {d.total === 0 && <section className="wrap py-6"><div className="surface p-8 text-center"><h2 className="display text-3xl">{place ? 'Ainda não há lojas perto deste endereço' : 'As primeiras lojas estão chegando'}</h2><p className="mx-auto mt-2 max-w-lg text-muted">Tem um restaurante, mercado ou lanchonete? O cadastro está aberto.</p><Link to="/cadastrar" className="btn-dark mt-5">Cadastrar minha loja</Link></div></section>}
        {d.deals.length > 0 && <Section title="Ofertas do dia" className="!py-6"><ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">{d.deals.slice(0, 6).map((p) => <li key={p.id}><OfferCard p={p} /></li>)}</ul></Section>}
        {row('nearby', 'Próximas de você', '/lojas?ordem=perto')}
        {row('featured', 'Em destaque')}
        {row('open_now', 'Abertas agora', '/lojas?abertas=1')}
        {row('free', 'Entrega grátis', '/lojas?gratis=1')}
        <AdBanner />
        {row('popular', 'Mais pedidas', '/lojas?ordem=pedidos')}
        {row('best', 'Mais bem avaliadas', '/lojas?ordem=nota')}
        {row('promos', 'Com promoção', '/lojas?promocoes=1')}
        {d.coupons.length > 0 && <Section title="Cupons disponíveis" className="!py-6" action={<More to="/cupons">Ver todos</More>}><CouponList list={d.coupons.slice(0, 6)} /></Section>}
        {row('new', 'Novidades', '/lojas?ordem=novidades')}
        {d.cities.length > 0 && <Section title="Peça na sua cidade" className="!py-6"><ul className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">{d.cities.map((c) => <li key={c.slug}><Link to={`/cidade/${c.slug}`} className="surface flex min-h-16 items-center justify-between gap-3 px-5 font-bold hover:bg-brand"><span>{cityName(c)}<span className="block text-sm font-normal text-muted">{c.count ? plural(c.count, 'loja', 'lojas') : 'Cadastros abertos'}</span></span><ArrowRight className="size-5 shrink-0" aria-hidden /></Link></li>)}</ul></Section>}
      </>}
      <section className="wrap py-8"><div className="grid gap-8 rounded-3xl bg-brand p-6 sm:p-10 lg:grid-cols-[1.2fr_1fr] lg:items-center">
        <div><h2 className="display text-3xl md:text-4xl">Tem uma loja? Venda para o bairro.</h2><p className="mt-3 max-w-lg">Cardápio, pedidos, entrega e promoções num painel só. O dinheiro do pedido online cai na conta Mercado Pago da sua loja.</p><div className="mt-6 flex flex-wrap gap-2"><Link to="/cadastrar" className="btn-dark">Cadastrar minha loja</Link><Link to="/entregador" className="btn-line">Quero entregar</Link></div></div>
        <ul className="space-y-3 font-semibold">{([[Store, 'Página própria com o seu cardápio'], [Wallet, 'Cada loja recebe na própria conta'], [Bike, 'Entregue com a sua equipe ou atenda retirada']] as const).map(([I, t]) => <li key={t} className="flex items-center gap-3"><span className="grid size-10 shrink-0 place-items-center rounded-xl bg-ink text-brand"><I className="size-5" aria-hidden /></span>{t}</li>)}</ul>
      </div></section>
    </>
  )
}
