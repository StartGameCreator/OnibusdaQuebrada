import { useQuery } from '@tanstack/react-query'
import { Link, useParams, useSearchParams } from 'react-router'
import { api, ApiError } from '@/services/api'
import { useCatalog } from '@/services/catalog'
import { cityName } from '@/services/format'
import type { City } from '@/services/types'
import { AdBanner } from '@/components/Ads'
import { Explorer } from '@/components/Explorer'
import { NotFound } from '@/components/NotFound'
import { ErrorNote, Section, Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'
import { CategoryGrid } from './HomePage'

/** /oficinas */
export function SearchPage() {
  const [params] = useSearchParams()
  const q = params.get('q') ?? params.get('cep')
  const title = q ? `Oficinas: ${q}` : 'Oficinas mecânicas'
  useSeo({ title: `${title} | Mecânicos da Quebrada`, description: 'Oficinas mecânicas com fotos, serviços, avaliações, horário, WhatsApp e agendamento online.', path: '/oficinas' })
  return <div className="wrap pb-4 pt-8"><h1 className="display mb-5 text-4xl md:text-5xl">{title}</h1><Explorer /><div className="-mx-4 mt-6"><AdBanner /></div></div>
}

/** /especialidade/:slug */
export function SpecialtyPage() {
  const { slug = '' } = useParams()
  const cat = useCatalog()
  const c = cat?.categories.find((x) => x.slug === slug)
  useSeo({ title: c ? `${c.name}: oficinas perto de você | Mecânicos da Quebrada` : 'Mecânicos da Quebrada', description: c ? `Oficinas que fazem ${c.name.toLowerCase()} com fotos, avaliações de clientes, WhatsApp e agendamento online.` : undefined, path: `/especialidade/${slug}` })
  if (!cat) return <Spinner />
  if (!c) return <NotFound />
  return (
    <>
      <div className="wrap pb-4 pt-8"><p className="text-sm text-muted"><Link to="/oficinas" className="hover:underline">Oficinas</Link></p><h1 className="display mb-5 text-4xl md:text-5xl">{c.name}</h1><Explorer key={slug} fixed={{ categoria: slug }} /></div>
      <Section title="Outras especialidades"><CategoryGrid list={cat.categories.filter((x) => x.slug !== slug)} /></Section>
    </>
  )
}

interface CityData extends City { intro: string | null; neighborhoods: { name: string; count: number }[] }

/** /oficinas/:city */
export function CityPage() {
  const { city: slug = '' } = useParams()
  const cat = useCatalog()
  const r = useQuery({ queryKey: ['city', slug], queryFn: () => api<{ data: CityData }>(`/mecanicos/cidades/${encodeURIComponent(slug)}`, { auth: false }), retry: (n, e) => !(e instanceof ApiError && e.status === 404) && n < 2 })
  const d = r.data?.data
  const name = d ? cityName(d) : ''
  const intro = d?.intro ?? `Oficinas de ${d?.name ?? ''} com fotos, avaliações de clientes, WhatsApp e agendamento online.`
  useSeo({ title: d ? `Oficinas mecânicas em ${name} | Mecânicos da Quebrada` : 'Mecânicos da Quebrada', description: d ? intro : undefined, path: `/oficinas/${slug}`,
    jsonLd: d ? { '@context': 'https://schema.org', '@type': 'CollectionPage', name: `Oficinas mecânicas em ${name}`, url: `https://mecanicos.daquebrada.app.br/oficinas/${slug}`, about: { '@type': 'City', name: d.name, containedInPlace: { '@type': 'State', name: d.uf } } } : null })
  if (r.isLoading) return <Spinner />
  if (r.error instanceof ApiError && r.error.status === 404) return <NotFound />
  if (!d) return <div className="wrap max-w-xl py-24"><ErrorNote error={r.error} /></div>
  const others = cat?.cities.filter((c) => c.slug !== slug) ?? []
  return (
    <>
      <div className="wrap pb-4 pt-8">
        <p className="text-sm text-muted"><Link to="/oficinas" className="hover:underline">Oficinas</Link></p><h1 className="display text-4xl md:text-5xl">Oficinas mecânicas em {name}</h1><p className="mb-5 mt-2 max-w-2xl text-muted">{intro}</p>
        {d.count === 0 ? <div className="surface px-6 py-12 text-center"><p className="display text-2xl">Ainda não há oficina publicada em {d.name}</p><p className="mx-auto mt-3 max-w-md text-sm text-muted">Se a sua fica aqui, cadastre e seja a primeira a aparecer para quem procura.</p><Link to="/cadastrar" className="btn-dark mt-5">Cadastrar minha oficina</Link></div>
          : <>{d.neighborhoods.length > 1 && <nav aria-label="Bairros" className="no-bar -mx-4 mb-4 flex gap-2 overflow-x-auto px-4 py-1">{d.neighborhoods.map((n) => <Link key={n.name} to={`?bairro=${encodeURIComponent(n.name)}`} className="chip">{n.name} ({n.count})</Link>)}</nav>}<Explorer key={slug} fixed={{ cidade: slug }} /></>}
      </div>
      {!!cat && d.count > 0 && <Section title={`Por especialidade em ${d.name}`}><CategoryGrid list={cat.categories} query={`?cidade=${slug}`} /></Section>}
      <AdBanner />
      {others.length > 0 && <Section title="Nas cidades vizinhas"><div className="flex flex-wrap gap-2">{others.map((o) => <Link key={o.slug} to={`/oficinas/${o.slug}`} className="chip">Oficinas em {o.name}</Link>)}</div></Section>}
    </>
  )
}
