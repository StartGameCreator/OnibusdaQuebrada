import { Link } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import type { CityLink } from '@/services/types'
import { useCatalog } from '@/pages/SearchPage'

export const useHoods = (municipalityId: number | null | undefined) => useQuery({ queryKey: ['hoods', municipalityId], enabled: !!municipalityId, queryFn: () => api<{ data: string[] }>(`/botecos/bairros?municipality_id=${municipalityId}`, { auth: false }), staleTime: 60_000 }).data?.data ?? []

/** Filtro por cidade e bairro. A cidade vai no endereço pelo nome da página (luziania); o bairro só abre com a cidade escolhida. */
export function AreaFilter({ city, hood, onChange, className = '' }: { city: string; hood: string; onChange: (v: { city: string; hood: string }) => void; className?: string }) {
  const cities = useCatalog()?.cities ?? []
  const hoods = useHoods(cities.find((c) => c.slug === city)?.id)
  return (
    <div className={`grid grid-cols-2 gap-2 ${className}`}>
      <select aria-label="Cidade" value={city} onChange={(e) => onChange({ city: e.target.value, hood: '' })} className="field min-w-0 text-ellipsis"><option value="">Todas as cidades</option>{cities.map((c) => <option key={c.slug} value={c.slug}>{c.full_name}</option>)}</select>
      <select aria-label="Bairro" value={hood} disabled={!city} onChange={(e) => onChange({ city, hood: e.target.value })} className="field min-w-0 text-ellipsis disabled:text-muted"><option value="">{city ? 'Todos os bairros' : 'Bairro'}</option>{hood && !hoods.includes(hood) && <option>{hood}</option>}{hoods.map((h) => <option key={h}>{h}</option>)}</select>
    </div>
  )
}

/** As entradas das cidades: uma para cada, do mesmo tamanho, com foto de um lugar de lá quando existe. */
export function CityTiles({ cities }: { cities: (CityLink & { count: number; cover: string | null; cover_of: string | null })[] }) {
  return (
    <ul className="grid grid-cols-2 gap-3 lg:grid-cols-4">{cities.map((c) => (
      <li key={c.slug}><Link to={`/${c.slug}`} className="group relative flex aspect-[4/3] flex-col justify-end overflow-hidden rounded-2xl bg-ink p-4 text-paper sm:p-5">
        {c.cover && <img src={c.cover} alt="" loading="lazy" title={c.cover_of ?? undefined} className="absolute inset-0 size-full object-cover opacity-60 transition-transform duration-500 group-hover:scale-[1.04]" />}
        <span aria-hidden className="absolute inset-0 bg-gradient-to-t from-ink via-ink/50 to-transparent" />
        <span className="relative text-sm font-semibold">Botecos de</span>
        <span className="display relative text-xl group-hover:text-brand sm:text-2xl">{c.name}</span>
        <span className="relative mt-1 text-sm text-paper/85">{c.count ? `${c.count} ${c.count === 1 ? 'lugar' : 'lugares'}` : 'Cadastros abertos'}</span>
      </Link></li>
    ))}</ul>
  )
}
