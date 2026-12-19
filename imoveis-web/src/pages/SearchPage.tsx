import { useCallback, useEffect, useMemo, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { List, Map as MapIcon, SlidersHorizontal, X } from 'lucide-react'
import { api } from '@/services/api'
import { CardSkeleton, PropertyCard } from '@/components/PropertyCard'
import { Filters, type F } from '@/components/Filters'
import { MapView, type Pin } from '@/components/MapView'
import { PlaceInput, usePlaces } from '@/components/SearchBox'
import { useCatalog } from '@/lib'
import type { Card, Purpose, SearchMeta } from '@/types'

const SORTS: [string, string][] = [['relevance', 'Mais relevantes'], ['recent', 'Mais recentes'], ['price_asc', 'Menor preço'], ['price_desc', 'Maior preço'], ['area_desc', 'Maior área']]
const MULTI = ['types', 'amenities']

/** Resultados com filtros na URL (dá para compartilhar a busca), lista + mapa como nos grandes portais. */
export function SearchPage({ purpose }: { purpose: Purpose }) {
  const [params, setParams] = useSearchParams()
  const navigate = useNavigate()
  const c = useCatalog()
  const places = usePlaces()
  const [view, setView] = useState<'list' | 'map'>('list')
  const [filtersOpen, setFiltersOpen] = useState(false)
  const [hover, setHover] = useState<number | null>(null)

  const f: F = useMemo(() => {
    const o: F = { purpose }
    params.forEach((v, k) => { if (k === 'page') return; if (MULTI.includes(k)) o[k] = [...((o[k] as string[]) ?? []), v]; else o[k] = v })
    return o
  }, [params, purpose])
  const qs = useMemo(() => {
    const p = new URLSearchParams()
    Object.entries(f).forEach(([k, v]) => (Array.isArray(v) ? v.forEach((x) => p.append(`${k}[]`, x)) : v && p.set(k, v)))
    return p.toString()
  }, [f])

  const set = useCallback((k: string, v: string | string[] | null) => {
    const p = new URLSearchParams(params)
    p.delete(k)
    if (Array.isArray(v)) v.forEach((x) => p.append(k, x))
    else if (v) p.set(k, v)
    p.delete('page')
    setParams(p, { replace: true })
  }, [params, setParams])

  const page = Number(params.get('page') ?? 1)
  const list = useQuery({ queryKey: ['search', qs, page], queryFn: () => api<{ data: Card[]; meta: SearchMeta }>(`/imoveis/search?${qs}&page=${page}`), placeholderData: keepPreviousData })
  const pins = useQuery({ queryKey: ['map', qs], queryFn: () => api<{ data: Pin[] }>(`/imoveis/map?${qs}`), placeholderData: keepPreviousData })
  const total = list.data?.meta.total ?? 0

  const placeLabel = useMemo(() => {
    if (f.region_id) return places.find((p) => p.kind === 'region' && String(p.id) === f.region_id)?.label ?? ''
    if (f.municipality_id) return places.find((p) => p.kind === 'municipality' && String(p.id) === f.municipality_id)?.label ?? ''
    return (f.q as string) ?? ''
  }, [f, places])
  const [placeText, setPlaceText] = useState(placeLabel)
  useEffect(() => setPlaceText(placeLabel), [placeLabel])

  const where = placeLabel ? ` em ${placeLabel.split(' - ')[0]}` : ' no DF e Entorno'
  const typeNames = (Array.isArray(f.types) ? f.types : []).map((t) => c?.types[t]).filter(Boolean)
  const heading = `${total.toLocaleString('pt-BR')} ${typeNames.length === 1 ? typeNames[0]!.toLowerCase() + (total === 1 ? '' : 's') : total === 1 ? 'imóvel' : 'imóveis'} ${purpose === 'rent' ? 'para alugar' : 'à venda'}${where}`
  useEffect(() => { document.title = `${heading} | Imóveis da Quebrada` }, [heading])

  const active = Object.keys(f).filter((k) => !['purpose', 'sort', 'page', 'q', 'municipality_id', 'region_id', 'bbox'].includes(k)).length
  const switchPurpose = (p: Purpose) => navigate(`${p === 'rent' ? '/alugar' : '/comprar'}?${params}`)

  return (
    <div className="flex h-[calc(100dvh-57px)] flex-col">
      <div className="z-20 border-b border-neutral-200 bg-white px-3 py-2 sm:px-4">
        <div className="flex flex-wrap items-center gap-2">
          <div className="flex rounded-xl bg-mist p-1">
            {(['sale', 'rent'] as Purpose[]).map((p) => <button key={p} onClick={() => switchPurpose(p)} aria-pressed={purpose === p} className={`rounded-lg px-3 py-1.5 text-sm font-extrabold ${purpose === p ? 'bg-ink text-paper' : ''}`}>{p === 'sale' ? 'Comprar' : 'Alugar'}</button>)}
          </div>
          <div className="min-w-56 flex-1 sm:max-w-md">
            <PlaceInput value={placeText}
              onText={(t) => { setPlaceText(t); if (!t) { const p = new URLSearchParams(params); ['q', 'municipality_id', 'region_id', 'bbox', 'page'].forEach((k) => p.delete(k)); setParams(p, { replace: true }) } }}
              onPick={(pl) => { const p = new URLSearchParams(params); ['q', 'municipality_id', 'region_id', 'bbox', 'page'].forEach((k) => p.delete(k)); p.set(pl.kind === 'region' ? 'region_id' : 'municipality_id', String(pl.id)); setParams(p, { replace: true }) }} />
          </div>
          <button onClick={() => setFiltersOpen(true)} className="flex h-12 items-center gap-2 rounded-xl border border-neutral-300 px-3 text-sm font-bold hover:border-ink">
            <SlidersHorizontal size={18} /> Filtros{active > 0 && <span className="grid size-5 place-items-center rounded-full bg-brand text-[11px] text-ink">{active}</span>}
          </button>
          <select value={(f.sort as string) ?? 'relevance'} onChange={(e) => set('sort', e.target.value === 'relevance' ? null : e.target.value)} aria-label="Ordenar" className="h-12 rounded-xl border border-neutral-300 bg-white px-3 text-sm font-semibold">
            {SORTS.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
          </select>
          {f.bbox && <button onClick={() => set('bbox', null)} className="flex items-center gap-1 rounded-full bg-brand px-3 py-1.5 text-xs font-bold">Área do mapa <X size={14} /></button>}
        </div>
      </div>

      <div className="flex min-h-0 flex-1">
        <section className={`min-w-0 flex-1 overflow-y-auto bg-mist px-3 py-4 sm:px-4 lg:max-w-[880px] ${view === 'map' ? 'max-lg:hidden' : ''}`} aria-labelledby="res-h">
          <h1 id="res-h" className="mb-3 text-xl font-black tracking-tight sm:text-2xl">{list.isLoading ? 'Buscando imóveis…' : heading}</h1>
          <div className="grid gap-4 sm:grid-cols-2">
            {list.isLoading ? Array.from({ length: 6 }).map((_, i) => <CardSkeleton key={i} />) : list.data?.data.map((p) => <PropertyCard key={p.id} p={p} onHover={setHover} />)}
          </div>
          {list.isSuccess && total === 0 && (
            <div className="rounded-2xl bg-white p-8 text-center">
              <p className="text-lg font-bold">Nenhum imóvel com esses filtros.</p>
              <p className="mt-1 text-neutral-600">Tente aumentar a faixa de preço, tirar algum filtro ou buscar em outra região.</p>
              <button className="btn-dark mt-4" onClick={() => setParams(new URLSearchParams(), { replace: true })}>Limpar filtros</button>
            </div>
          )}
          {list.data && list.data.meta.last_page > 1 && (
            <nav aria-label="Páginas" className="mt-6 flex items-center justify-center gap-2">
              <button disabled={page <= 1} onClick={() => set('page', String(page - 1))} className="btn-ghost border border-neutral-300 bg-white">Anterior</button>
              <span className="text-sm">Página {page} de {list.data.meta.last_page}</span>
              <button disabled={page >= list.data.meta.last_page} onClick={() => { const p = new URLSearchParams(params); p.set('page', String(page + 1)); setParams(p) }} className="btn-ghost border border-neutral-300 bg-white">Próxima</button>
            </nav>
          )}
        </section>
        <aside className={`relative min-w-0 flex-1 ${view === 'list' ? 'max-lg:hidden' : ''}`} aria-label="Mapa">
          <MapView pins={pins.data?.data ?? []} highlight={hover} onOpen={(path) => navigate(path)} onSearchArea={(bbox) => set('bbox', bbox)} />
        </aside>
      </div>

      <button onClick={() => setView(view === 'list' ? 'map' : 'list')} className="fixed bottom-24 left-1/2 z-30 flex -translate-x-1/2 items-center gap-2 rounded-full bg-ink px-5 py-3 font-bold text-paper shadow-xl lg:hidden">
        {view === 'list' ? <><MapIcon size={18} /> Ver no mapa</> : <><List size={18} /> Ver lista</>}
      </button>

      {filtersOpen && (
        <div className="fixed inset-0 z-[60] flex" role="dialog" aria-modal="true" aria-label="Filtros">
          <div className="absolute inset-0 bg-black/40" onClick={() => setFiltersOpen(false)} />
          <div className="relative ml-auto flex h-full w-full max-w-md flex-col bg-white">
            <div className="flex items-center justify-between border-b border-neutral-200 px-4 py-3"><h2 className="text-lg font-black">Filtros</h2><button onClick={() => setFiltersOpen(false)} aria-label="Fechar filtros" className="rounded-full p-2 hover:bg-mist"><X /></button></div>
            <div className="min-h-0 flex-1 overflow-y-auto p-4"><Filters f={f} set={set} facets={list.data?.meta.facets} /></div>
            <div className="flex gap-2 border-t border-neutral-200 p-3">
              <button className="btn-ghost flex-1 border border-neutral-300" onClick={() => { const p = new URLSearchParams(); ['q', 'municipality_id', 'region_id', 'sort'].forEach((k) => params.get(k) && p.set(k, params.get(k)!)); setParams(p, { replace: true }) }}>Limpar</button>
              <button className="btn-dark flex-1" onClick={() => setFiltersOpen(false)}>Ver {total.toLocaleString('pt-BR')} imóveis</button>
            </div>
          </div>
        </div>
      )}
    </div>
  )
}
