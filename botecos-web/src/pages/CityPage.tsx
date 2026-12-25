import { lazy, Suspense, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { ArrowRight, CalendarDays, Search } from 'lucide-react'
import { api, ApiError, qs } from '@/services/api'
import { usePageVisit } from '@/services/visit'
import type { Category, CityLink, Edition, Entry, PlaceCard as P, RankRow } from '@/services/types'
import type { MapPoint } from '@/components/PlacesMap'
import { AdBanner } from '@/components/Ads'
import { NotFound } from '@/components/NotFound'
import { PlaceGrid } from '@/components/PlaceCard'
import { RankList } from '@/components/Podium'
import { CategoryIcon, Empty, ErrorNote, Section, Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'
import { Dish } from '@/pages/ContestPages'
import { phaseText } from '@/pages/HomePage'
import { useCatalog } from '@/pages/SearchPage'

const PlacesMap = lazy(() => import('@/components/PlacesMap').then((m) => ({ default: m.PlacesMap })))

interface CityData {
  city: CityLink & { intro: string | null }; total: number; categories: Category[]; neighborhoods: { name: string; count: number }[]; featured: P[]; recent: P[]
  contest: (Edition & { participants: Entry[]; ranking: RankRow[] }) | null
  news: { title: string; subtitle: string | null; cover: string | null; url: string; published_at: string; is_sponsored: boolean }[]
  events: { title: string; venue: string; starts_at: string; url: string }[]
}

/** /luziania, /cidade-ocidental, /valparaiso-de-goias, /novo-gama e as cidades que a equipe ligar depois. */
export function CityPage() {
  const { city: slug = '' } = useParams()
  const nav = useNavigate()
  const others = useCatalog()?.cities.filter((c) => c.slug !== slug) ?? []
  const [q, setQ] = useState('')
  const r = useQuery({ queryKey: ['city', slug], queryFn: () => api<{ data: CityData }>(`/botecos/cidades/${encodeURIComponent(slug)}`, { auth: false }), retry: (n, e) => !(e instanceof ApiError && e.status === 404) && n < 2 })
  const d = r.data?.data
  const map = useQuery({ queryKey: ['city-map', slug], enabled: !!d?.total, queryFn: () => api<{ data: MapPoint[] }>(`/botecos/mapa${qs({ city: slug })}`, { auth: false }) }).data?.data
  usePageVisit(d ? { city: slug } : null)
  const name = d?.city.full_name ?? ''
  useSeo({ title: d ? `Bares, restaurantes e botecos em ${name}/${d.city.uf} | Botecos da Quebrada` : 'Botecos da Quebrada', description: d?.city.intro ?? `Onde comer em ${name}: bares, restaurantes e lanches com cardápio, horário, mapa e WhatsApp.`, path: `/${slug}`,
    jsonLd: d ? { '@context': 'https://schema.org', '@type': 'CollectionPage', name: `Botecos de ${name}`, url: `https://botecos.daquebrada.app.br/${slug}`, about: { '@type': 'City', name, containedInPlace: { '@type': 'State', name: d.city.uf } } } : null })
  if (r.isLoading) return <Spinner />
  if (r.error instanceof ApiError && r.error.status === 404) return <NotFound />
  if (!d) return <div className="wrap max-w-xl py-24"><ErrorNote error={r.error} /></div>
  const find = (o: Record<string, string>) => `/estabelecimentos${qs({ city: slug, ...o })}`
  const c = d.contest
  return (
    <>
      <section className="wrap pt-6"><div className="relative overflow-hidden rounded-3xl bg-ink p-6 text-paper sm:p-10">
        <div aria-hidden className="absolute -right-10 -top-10 size-72 rounded-full bg-brand/20 blur-2xl" />
        <div className="relative">
          <h1 className="display text-4xl sm:text-6xl">Botecos de <span className="text-brand">{name}</span></h1>
          <p className="mt-4 max-w-xl text-lg text-neutral-300">{d.city.intro ?? 'Bar, restaurante, lanche e espetinho da cidade, com cardápio, horário e o WhatsApp de quem cozinha.'}</p>
          <form role="search" onSubmit={(e) => { e.preventDefault(); void nav(find({ q: q.trim() })) }} className="mt-7 flex max-w-lg gap-2 rounded-2xl bg-paper p-1.5">
            <label className="flex min-w-0 flex-1 items-center gap-2 pl-4 text-ink"><Search className="size-5 shrink-0 text-muted" aria-hidden /><input value={q} onChange={(e) => setQ(e.target.value)} type="search" maxLength={80} placeholder="Prato, lugar ou bairro" aria-label={`Buscar em ${name}`} className="min-w-0 flex-1 bg-transparent py-2 outline-none placeholder:text-muted" /></label>
            <button className="btn-primary">Buscar</button>
          </form>
        </div>
      </div></section>

      {d.total === 0 && <Section title="Quem vai ser o primeiro?" className="pb-0"><Empty title={`O guia está chegando a ${name}`}>Ainda não há estabelecimentos publicados na cidade. Se você tem um bar, restaurante ou lanche aqui, <Link to="/cadastrar" className="font-bold underline">cadastre de graça</Link> e apareça primeiro.</Empty></Section>}
      {d.categories.length > 0 && <nav aria-label="Categorias" className="wrap pt-6"><ul className="grid grid-cols-3 gap-2 sm:grid-cols-5 lg:grid-cols-8">{d.categories.map((k) => <li key={k.slug}><Link to={`/categoria/${k.slug}?city=${slug}`} className="flex h-full flex-col items-center gap-2 rounded-2xl bg-white p-3 text-center text-xs font-bold ring-1 ring-black/5 hover:bg-brand"><span className="grid size-11 place-items-center rounded-full bg-mist"><CategoryIcon icon={k.icon} /></span><span>{k.name} <span className="font-semibold text-muted">({k.count})</span></span></Link></li>)}</ul></nav>}
      {d.neighborhoods.length > 0 && <nav aria-label="Bairros" className="wrap no-bar flex gap-2 overflow-x-auto pt-4">{d.neighborhoods.map((n) => <Link key={n.name} to={find({ neighborhood: n.name })} className="chip">{n.name} ({n.count})</Link>)}</nav>}

      {d.featured.length > 0 && <Section title="Em destaque"><PlaceGrid places={d.featured} /></Section>}
      {d.recent.length > 0 && <Section title="Onde comer" action={<Link to={find({})} className="inline-flex min-h-11 items-center gap-1 font-bold hover:underline">{d.total === 1 ? 'Ver na busca' : `Ver os ${d.total} lugares`} <ArrowRight className="size-4" aria-hidden /></Link>}><PlaceGrid places={d.recent} /></Section>}
      {!!map?.length && <Section title="No mapa" action={<Link to={`/mapa?city=${slug}`} className="inline-flex min-h-11 items-center gap-1 font-bold hover:underline">Abrir o mapa <ArrowRight className="size-4" aria-hidden /></Link>}><div className="h-96 overflow-hidden rounded-2xl"><Suspense fallback={<div className="size-full bg-line/50" />}><PlacesMap points={map} me={null} cooperative onOpen={(s) => void nav(`/estabelecimento/${s}`)} /></Suspense></div></Section>}

      {c && <section className="wrap py-4"><div className="rounded-3xl bg-brand p-6 sm:p-10">
        <p className="font-bold">{phaseText(c)}</p><h2 className="display mt-2 text-3xl md:text-4xl">{name} no {c.name}</h2>
        {c.ranking.length > 0 ? <div className="mt-6 rounded-2xl bg-paper px-5 py-2"><RankList rows={c.ranking} place={(x) => x.city_position} /></div>
          : c.participants.length > 0 ? <ul className="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{c.participants.slice(0, 6).map((x) => <li key={x.id}><Dish e={x} /></li>)}</ul>
            : <p className="mt-3 max-w-xl">{c.accepts_entries ? 'Ninguém da cidade se inscreveu ainda. As inscrições estão abertas para todos os estabelecimentos do guia.' : 'A cidade não tem participante confirmado nesta edição.'}</p>}
        <div className="mt-6 flex flex-wrap gap-2"><Link to={`/concurso/${c.slug}?cidade=${slug}`} className="btn-dark">{c.phase === 'finished' ? 'Ver o resultado' : 'Conhecer o concurso'}</Link>{c.accepts_entries && <Link to="/painel" className="btn-line">Inscrever meu boteco</Link>}</div>
      </div></section>}

      {d.news.length > 0 && <Section title="Notícias da mesa"><ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{d.news.map((n) => (
        <li key={n.url}><a href={n.url} className="surface group block h-full overflow-hidden hover:shadow-lg">{n.cover && <img src={n.cover} alt="" loading="lazy" className="aspect-[16/9] w-full object-cover" />}<span className="block p-4"><span className="text-sm text-muted">{n.is_sponsored && <b>Patrocinado · </b>}{new Date(n.published_at).toLocaleDateString('pt-BR')}</span><b className="display mt-1 block text-xl group-hover:underline">{n.title}</b>{n.subtitle && <span className="mt-1 line-clamp-2 block text-sm text-muted">{n.subtitle}</span>}</span></a></li>
      ))}</ul></Section>}
      {d.events.length > 0 && <Section title="Agenda da cidade"><ul className="surface divide-y divide-line px-5">{d.events.map((e) => <li key={e.url}><a href={e.url} className="flex items-center gap-4 py-4 hover:underline"><CalendarDays className="size-6 shrink-0" aria-hidden /><span className="min-w-0 flex-1"><b className="block">{e.title}</b><span className="text-sm text-muted">{new Date(e.starts_at).toLocaleString('pt-BR', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'America/Sao_Paulo' })} · {e.venue}</span></span></a></li>)}</ul></Section>}
      <AdBanner />
      {others.length > 0 && <Section title="Nas cidades vizinhas"><div className="flex flex-wrap gap-2">{others.map((o) => <Link key={o.slug} to={`/${o.slug}`} className="chip">Botecos de {o.name}</Link>)}</div></Section>}
    </>
  )
}
