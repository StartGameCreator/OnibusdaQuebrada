import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { ArrowRight, LocateFixed, Search } from 'lucide-react'
import { api, qs } from '@/services/api'
import { useNear } from '@/services/near'
import { brl, shortDay } from '@/services/format'
import { usePageVisit } from '@/services/visit'
import type { Category, CityLink, Edition, MenuItem, PlaceCard as P, RankRow, Sponsor } from '@/services/types'
import { AreaFilter, CityTiles } from '@/components/Area'
import { PlaceGrid } from '@/components/PlaceCard'
import { AdBanner, Sponsors } from '@/components/Ads'
import { RankList } from '@/components/Podium'
import { CategoryIcon, Empty, ErrorNote, Section, Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'

interface Home {
  cities: (CityLink & { count: number; cover: string | null; cover_of: string | null })[]; total: number; categories: Category[]; featured: P[]; recent: P[]; sponsors: Sponsor[]
  dishes: (MenuItem & { place: { name: string; slug: string; neighborhood: string | null } })[]
  edition: (Edition & { participants: number; top: RankRow[] }) | null
}

/** Frase do concurso conforme a fase. */
export function phaseText(e: Edition): string {
  return {
    draft: '', soon: `Inscrições a partir de ${shortDay(e.entries_from)}`, entries: `Inscrições abertas até ${shortDay(e.entries_until)}`, waiting: `Visitas dos jurados a partir de ${shortDay(e.visits_from)}`,
    visits: `Jurados na rua até ${shortDay(e.visits_until)}`, counting: 'Notas em apuração', finished: 'Resultado publicado',
  }[e.phase]
}

export function HomePage() {
  const nav = useNavigate()
  const near = useNear()
  const [q, setQ] = useState(''); const [area, setArea] = useState({ city: '', hood: '' })
  usePageVisit({ page: 'inicio' })
  const r = useQuery({ queryKey: ['home'], queryFn: () => api<{ data: Home }>('/botecos/inicio', { auth: false }) })
  useSeo({ title: 'Botecos da Quebrada: bares, restaurantes e comida boa perto de você', path: '/', description: 'Ache bares, restaurantes, lanchonetes e espetinhos da quebrada: cardápio, horário, mapa e WhatsApp direto com o dono. E o concurso de comida de boteco.',
    jsonLd: { '@context': 'https://schema.org', '@type': 'WebSite', name: 'Botecos da Quebrada', url: 'https://botecos.daquebrada.app.br/', potentialAction: { '@type': 'SearchAction', target: 'https://botecos.daquebrada.app.br/estabelecimentos?q={busca}', 'query-input': 'required name=busca' } } })
  useEffect(() => { if (near.me) void nav(`/estabelecimentos?lat=${near.me.lat}&lng=${near.me.lng}`) }, [near.me, nav])
  const d = r.data?.data
  const star = d?.featured.find((p) => p.cover) ?? d?.recent.find((p) => p.cover)
  return (
    <>
      <section className="wrap pt-6"><div className="relative overflow-hidden rounded-3xl bg-ink text-paper">
        <div aria-hidden className="absolute -right-10 -top-10 size-72 rounded-full bg-brand/20 blur-2xl" />
        <div className={`relative grid grid-cols-1 items-center gap-8 p-6 sm:p-10 ${star ? 'md:grid-cols-[1.15fr_1fr]' : ''}`}>
          <div className="min-w-0">
            <h1 className="display text-4xl sm:text-6xl">Hoje a gente come <span className="text-brand">onde</span>?</h1>
            <p className="mt-4 max-w-md text-lg text-neutral-300">Bar, restaurante, lanche e espetinho da quebrada, com cardápio, horário e o WhatsApp de quem cozinha.</p>
            <form role="search" onSubmit={(e) => { e.preventDefault(); void nav(`/estabelecimentos${qs({ q: q.trim(), city: area.city, neighborhood: area.hood })}`) }} className="mt-7 max-w-lg space-y-2"><div className="flex gap-2 rounded-2xl bg-paper p-1.5">
              <label className="flex min-w-0 flex-1 items-center gap-2 pl-4 text-ink"><Search className="size-5 shrink-0 text-muted" aria-hidden /><input value={q} onChange={(e) => setQ(e.target.value)} type="search" maxLength={80} placeholder="Torresmo, feijoada, Bar do Zé…" aria-label="Buscar prato, lugar ou bairro" className="min-w-0 flex-1 bg-transparent py-2 outline-none placeholder:text-muted" /></label>
              <button className="btn-primary">Buscar</button></div>
              <AreaFilter city={area.city} hood={area.hood} onChange={setArea} />
            </form>
            <button type="button" onClick={near.locate} disabled={near.busy} className="mt-3 inline-flex min-h-11 items-center gap-2 rounded-lg px-1 font-bold text-brand hover:underline"><LocateFixed className="size-5" aria-hidden />{near.busy ? 'Procurando você…' : 'Mostrar os mais perto de mim'}</button>
            {near.error && <p role="alert" className="mt-1 max-w-md text-sm">{near.error}</p>}
          </div>
          {star && (
            <Link to={`/estabelecimento/${star.slug}`} className="group relative block overflow-hidden rounded-2xl">
              <img src={star.cover!} alt={star.name} className="aspect-[4/3] w-full object-cover transition-transform duration-500 group-hover:scale-[1.03]" />
              <span className="absolute inset-x-0 bottom-0 bg-gradient-to-t from-ink/90 to-transparent p-5 pt-16"><span className="display block text-2xl">{star.name}</span><span className="text-sm text-paper/85">{[star.category.name, star.neighborhood].filter(Boolean).join(' · ')}{star.featured && ` · ${star.featured}`}</span></span>
            </Link>
          )}
        </div>
      </div></section>
      {r.isLoading && <Spinner />}
      {r.error && <div className="wrap py-10"><ErrorNote error={r.error} /></div>}
      {d && <>
        {d.cities.length > 0 && <section aria-label="Escolha a cidade" className="wrap pt-6"><CityTiles cities={d.cities} /></section>}
        <nav aria-label="Categorias" className="wrap pt-6"><ul className="grid grid-cols-3 gap-2 sm:grid-cols-5 lg:grid-cols-8">
          {d.categories.map((c) => <li key={c.slug}><Link to={`/categoria/${c.slug}`} className="flex h-full flex-col items-center gap-2 rounded-2xl bg-white p-3 text-center text-xs font-bold ring-1 ring-black/5 hover:bg-brand"><span className="grid size-11 place-items-center rounded-full bg-mist"><CategoryIcon icon={c.icon} /></span><span>{c.name}{!!c.count && <span className="font-semibold text-muted"> ({c.count})</span>}</span></Link></li>)}
        </ul></nav>
        {(d.featured.length > 1 || (d.featured.length === 1 && d.featured[0]!.id !== star?.id)) && <Section title="Em destaque"><PlaceGrid places={d.featured} /></Section>}
        {d.edition && <ContestBanner e={d.edition} />}
        {d.dishes.length > 0 && <Section title="Novidades no cardápio">
          <ul className="no-bar -mx-4 flex snap-x scroll-px-4 gap-4 overflow-x-auto px-4 pb-2">{d.dishes.map((m) => (
            <li key={m.id} className="w-56 shrink-0 snap-start"><Link to={`/estabelecimento/${m.place.slug}`} className="group block"><img src={m.photo!} alt={m.name} loading="lazy" className="aspect-square w-full rounded-2xl object-cover" /><span className="mt-2 flex justify-between gap-2 font-bold group-hover:underline"><span>{m.name}</span><span className="shrink-0">{brl(m.price_cents)}</span></span><span className="text-sm text-muted">{[m.place.name, m.place.neighborhood].filter(Boolean).join(' · ')}</span></Link></li>
          ))}</ul>
        </Section>}
        <AdBanner />
        {d.recent.length > 0 ? <Section title="Acabaram de chegar" action={<Link to="/estabelecimentos" className="inline-flex min-h-11 items-center gap-1 font-bold hover:underline">Ver os {d.total} lugares <ArrowRight className="size-4" aria-hidden /></Link>}><PlaceGrid places={d.recent} /></Section>
          : <Section title="Quem vai ser o primeiro?"><Empty title="O guia está abrindo as portas">Ainda não há estabelecimentos publicados. Se você tem um bar, restaurante ou lanche, cadastre agora e apareça primeiro.</Empty></Section>}
        <section className="wrap py-8"><div className="flex flex-wrap items-center justify-between gap-6 rounded-3xl bg-ink p-6 text-paper sm:p-10"><div><h2 className="display text-3xl md:text-4xl">Tem um boteco? Bota no mapa.</h2><p className="mt-2 max-w-lg text-neutral-300">O cadastro básico é grátis: página própria, cardápio, botão do WhatsApp e rota no Google Maps.</p></div><Link to="/cadastrar" className="btn-primary">Cadastre seu estabelecimento</Link></div></section>
        <Sponsors list={d.sponsors} />
      </>}
    </>
  )
}

function ContestBanner({ e }: { e: Edition & { participants: number; top: RankRow[] } }) {
  return (
    <section className="wrap py-4"><div className={`grid grid-cols-1 gap-8 rounded-3xl bg-brand p-6 sm:p-10 ${e.top.length ? 'lg:grid-cols-2' : ''}`}>
        <div className="min-w-0 self-center"><p className="font-bold">{phaseText(e)}{e.city ? ` · ${e.city}` : ''}</p><h2 className="display mt-2 text-4xl md:text-5xl">{e.name}</h2>{e.summary && <p className="mt-3 max-w-xl">{e.summary}</p>}
          {e.participants > 0 && <p className="mt-3 font-semibold">{e.participants} {e.participants === 1 ? 'participante' : 'participantes'}</p>}
          <div className="mt-6 flex flex-wrap gap-2"><Link to={`/concurso/${e.slug}`} className="btn-dark">{e.phase === 'finished' ? 'Ver o resultado' : 'Conhecer o concurso'}</Link>{e.accepts_entries && <Link to="/painel" className="btn-line">Inscrever meu boteco</Link>}</div></div>
        {e.top.length > 0 && <div className="min-w-0 rounded-3xl bg-paper px-5 py-3 text-ink"><p className="pt-2 text-sm font-semibold text-muted">{e.phase === 'finished' ? 'Classificação final' : 'Classificação parcial'}</p><RankList rows={e.top} /></div>}
    </div></section>
  )
}
