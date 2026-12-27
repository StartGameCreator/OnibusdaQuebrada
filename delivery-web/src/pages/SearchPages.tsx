import { useParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { useCatalog } from '@/services/catalog'
import { cityName } from '@/services/format'
import { Explorer } from '@/components/Explorer'
import { NotFound } from '@/components/NotFound'
import { Spinner } from '@/components/Ui'
import { useSeo } from '@/components/useSeo'

export function SearchPage({ map = false }: { map?: boolean }) {
  useSeo({ title: map ? 'Mapa das lojas | Delivery Food da Quebrada' : 'Lojas com entrega e retirada | Delivery Food da Quebrada', path: map ? '/mapa' : '/lojas', description: 'Ache restaurantes, mercados e lojas por nome, prato, bairro, taxa, tempo e avaliação.' })
  return <div className="wrap pb-16 pt-8"><h1 className="display mb-5 text-4xl">{map ? 'Lojas no mapa' : 'Lojas'}</h1><Explorer key={map ? 'm' : 'l'} start={map ? 'mapa' : 'lista'} /></div>
}

export function CityPage() {
  const { slug = '' } = useParams()
  const r = useQuery({ queryKey: ['city', slug], queryFn: () => api<{ data: { name: string; uf: string; intro: string | null } }>(`/delivery/cidades/${slug}`, { auth: false }), retry: false })
  const c = r.data?.data
  useSeo({ title: c ? `Delivery em ${cityName(c)} | Delivery Food da Quebrada` : 'Delivery Food da Quebrada', path: `/cidade/${slug}`, description: c ? `Restaurantes, mercados e lojas de ${c.name} com entrega e retirada.` : undefined })
  if (r.isLoading) return <Spinner />
  if (!c) return <NotFound />
  return <div className="wrap pb-16 pt-8"><h1 className="display text-4xl">Delivery em {c.name}</h1>{c.intro && <p className="mt-2 max-w-2xl text-muted">{c.intro}</p>}<div className="mt-5"><Explorer key={slug} fixed={{ cidade: slug }} /></div></div>
}

export function CategoryPage() {
  const { slug = '' } = useParams()
  const cat = useCatalog()
  const c = cat?.categories.find((x) => x.slug === slug)
  useSeo({ title: c ? `${c.name} com entrega | Delivery Food da Quebrada` : 'Delivery Food da Quebrada', path: `/categoria/${slug}`, description: c ? `${c.name} perto de você: cardápio, taxa, tempo e avaliações.` : undefined })
  if (!cat) return <Spinner />
  if (!c) return <NotFound />
  return <div className="wrap pb-16 pt-8"><h1 className="display mb-5 text-4xl">{c.name}</h1><Explorer key={slug} fixed={{ categoria: slug }} /></div>
}
