import { useMemo, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { LocateFixed } from 'lucide-react'
import { api, qs } from '@/services/api'
import { useNear } from '@/services/near'
import { usePageVisit } from '@/services/visit'
import { AreaFilter } from '@/components/Area'
import { PlacesMap, type MapPoint } from '@/components/PlacesMap'
import { ErrorNote } from '@/components/Ui'
import { useCatalog } from '@/pages/SearchPage'
import { useSeo } from '@/components/useSeo'

export default function MapPage() {
  const nav = useNavigate()
  const near = useNear()
  const cat = useCatalog()
  const [category, setCategory] = useState(''); const [open, setOpen] = useState(false)
  const [params, setParams] = useSearchParams()
  const area = { city: params.get('city') ?? '', hood: params.get('neighborhood') ?? '' }
  usePageVisit({ page: 'mapa' })
  const r = useQuery({ queryKey: ['map', category, area.city, area.hood], queryFn: () => api<{ data: MapPoint[]; meta: { total: number; shown: number } }>(`/botecos/mapa${qs({ category, city: area.city, neighborhood: area.hood })}`, { auth: false }) })
  const points = useMemo(() => (r.data?.data ?? []).filter((p) => !open || p.open), [r.data, open])
  useSeo({ title: 'Mapa dos botecos e restaurantes da quebrada | Botecos da Quebrada', description: 'Veja no mapa os bares, restaurantes e lanches da quebrada e trace a rota.', path: '/mapa' })
  return (
    <div className="flex h-full flex-col">
      <h1 className="sr-only">Mapa dos estabelecimentos</h1>
      <div className="z-10 border-b border-line bg-paper pt-2"><div className="wrap flex flex-wrap items-center gap-2 pb-2">
        <AreaFilter {...area} onChange={(v) => setParams({ ...(v.city ? { city: v.city } : {}), ...(v.hood ? { neighborhood: v.hood } : {}) }, { replace: true })} className="w-full sm:w-96" />
        <select aria-label="Categoria" value={category} onChange={(e) => setCategory(e.target.value)} className="field w-auto max-w-[60vw]"><option value="">Todas as categorias</option>{cat?.categories.map((c) => <option key={c.slug} value={c.slug}>{c.name}</option>)}</select>
        <button type="button" aria-pressed={open} onClick={() => setOpen(!open)} className={`chip ${open ? 'chip-active' : ''}`}>Aberto agora</button>
        <button type="button" onClick={near.locate} disabled={near.busy} className="chip"><LocateFixed className="size-4" aria-hidden />{near.busy ? 'Procurando…' : 'Onde estou'}</button>
        <span className="text-sm text-muted" aria-live="polite">{r.data && `${points.length} no mapa`}{r.data && r.data.meta.total > r.data.meta.shown && ` (os ${r.data.meta.shown} mais recentes)`}</span>
      </div>{(near.error || r.error) && <div className="wrap pb-2"><ErrorNote error={r.error ?? new Error(near.error!)} /></div>}</div>
      <div className="min-h-0 flex-1"><PlacesMap points={points} me={near.me} onOpen={(slug) => nav(`/estabelecimento/${slug}`)} /></div>
    </div>
  )
}
