import { lazy, Suspense, useEffect, useMemo, useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { List, Map as MapIcon, MapPin, Search, SlidersHorizontal, X } from 'lucide-react'
import { api, qs } from '@/services/api'
import { useCatalog, useHoods } from '@/services/catalog'
import { cityName, plural } from '@/services/format'
import { at, usePlace } from '@/services/place'
import type { Card, Offer, Paged } from '@/services/types'
import { usePlaceModal } from './PlaceModal'
import { OfferCard, StoreCard, StoreGrid } from './StoreCard'
import { Empty, ErrorNote, Field, Modal, Pager, Spinner } from './Ui'

const StoresMap = lazy(() => import('./Maps').then((m) => ({ default: m.StoresMap })))
const KEYS = ['q', 'categoria', 'cidade', 'bairro', 'nota', 'minimo', 'abertas', 'gratis', 'promocoes', 'entrega', 'retirada', 'ordem'] as const
type Key = (typeof KEYS)[number]

/** Busca de lojas e produtos, em lista ou mapa. Os filtros ficam no endereço da página; o lugar de entrega, não. */
export function Explorer({ fixed = {}, start = 'lista' }: { fixed?: { cidade?: string; categoria?: string }; start?: 'mapa' | 'lista' }) {
  const [params, setParams] = useSearchParams()
  const cat = useCatalog()
  const place = usePlace((s) => s.place)
  const show = usePlaceModal((s) => s.show)
  const [text, setText] = useState(params.get('q') ?? '')
  const [filters, setFilters] = useState(false)
  useEffect(() => setText(params.get('q') ?? ''), [params])
  const set = (v: Partial<Record<Key | 'ver', string | null>>) => {
    const n = new URLSearchParams(params); n.delete('page')
    for (const [k, x] of Object.entries(v)) { if (x) n.set(k, x); else n.delete(k) }
    setParams(n, { replace: true, preventScrollReset: true })
  }
  const f: Record<string, string | null> = { ...Object.fromEntries(KEYS.map((k) => [k, params.get(k)])), ...fixed }
  const view = params.get('ver') === 'mapa' || params.get('ver') === 'lista' ? params.get('ver')! : start
  const page = Number(params.get('page') ?? 1) || 1
  const list = useQuery({ queryKey: ['stores', f, page, at(place)], enabled: view === 'lista', queryFn: () => api<Paged<Card>>(`/delivery/lojas${qs({ ...f, ...at(place), page })}`, { auth: false }), placeholderData: keepPreviousData })
  const map = useQuery({ queryKey: ['stores-map', { ...f, ordem: null }], enabled: view === 'mapa', queryFn: () => api<{ data: Card[] }>(`/delivery/mapa${qs({ ...f, ordem: null })}`, { auth: false }), placeholderData: keepPreviousData })
  const items = useQuery({ queryKey: ['offers', f.q, f.cidade, f.categoria, at(place)], enabled: view === 'lista' && (f.q?.trim().length ?? 0) >= 2 && page === 1, queryFn: () => api<{ data: Offer[] }>(`/delivery/produtos${qs({ q: f.q, cidade: f.cidade, categoria: f.categoria, ...at(place) })}`, { auth: false }) })
  const hoods = useHoods(cat?.cities.find((c) => c.slug === f.cidade)?.id)
  const extra = [f.bairro, f.nota, f.minimo, f.ordem, f.retirada, !fixed.cidade && f.cidade, !fixed.categoria && f.categoria].filter(Boolean).length
  const any = extra > 0 || ['q', 'abertas', 'gratis', 'promocoes', 'entrega'].some((k) => f[k])
  const toggle = (k: Key, label: string) => <button type="button" aria-pressed={!!f[k]} onClick={() => set({ [k]: f[k] ? null : '1' })} className={`chip ${f[k] ? 'chip-active' : ''}`}>{label}</button>
  const goPage = (n: number) => { const x = new URLSearchParams(params); x.set('page', String(n)); setParams(x); document.getElementById('resultado')?.scrollIntoView() }
  const clear = () => { setParams(params.get('ver') ? { ver: params.get('ver')! } : {}, { replace: true, preventScrollReset: true }); setFilters(false) }
  const q = view === 'mapa' ? map : list
  const rows = q.data?.data ?? []
  const total = view === 'mapa' ? rows.length : list.data?.meta.total ?? 0
  const select = (label: string, k: Key, any: string, options: [string, string][]) => <Field label={label}><select value={f[k] ?? ''} onChange={(e) => set({ [k]: e.target.value || null, ...(k === 'cidade' ? { bairro: null } : {}) })} className="field"><option value="">{any}</option>{options.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></Field>
  const segment = (v: 'mapa' | 'lista', Icon: typeof List, l: string) => <button type="button" aria-pressed={view === v} onClick={() => set({ ver: v === start ? null : v })} className={`inline-flex min-h-10 items-center gap-1.5 rounded-lg px-4 text-sm font-bold ${view === v ? 'bg-ink text-paper' : 'hover:bg-black/5'}`}><Icon className="size-4" aria-hidden />{l}</button>
  return (
    <div>
      <form role="search" onSubmit={(e) => { e.preventDefault(); set({ q: text.trim() || null }) }} className="flex max-w-2xl gap-2">
        <label className="field flex min-w-0 flex-1 items-center gap-2 py-1"><Search className="size-5 shrink-0 text-muted" aria-hidden /><input type="search" value={text} onChange={(e) => setText(e.target.value)} maxLength={80} placeholder="Loja, prato, produto ou bairro" aria-label="Buscar loja, prato, produto, categoria, cidade ou bairro" className="min-w-0 flex-1 bg-transparent py-1 outline-none" /></label>
        <button className="btn-dark">Buscar</button>
      </form>
      <button type="button" onClick={show} className="mt-3 inline-flex min-h-10 max-w-full items-center gap-1.5 text-sm font-semibold"><MapPin className="size-4 shrink-0" aria-hidden /><span className="truncate underline">{place ? `Entregar em ${place.label}` : 'Informe o endereço para ver taxa e tempo'}</span></button>
      <div className="no-bar -mx-4 mt-1 flex gap-2 overflow-x-auto px-4 py-1">
        <button type="button" onClick={() => setFilters(true)} className={`chip ${extra ? 'chip-active' : ''}`}><SlidersHorizontal className="size-4" aria-hidden />Filtros{extra ? ` (${extra})` : ''}</button>
        {toggle('abertas', 'Aberta agora')}{toggle('gratis', 'Entrega grátis')}{toggle('promocoes', 'Promoções')}{place && toggle('entrega', 'Entrega aqui')}
        {any && <button type="button" onClick={clear} className="chip border-transparent bg-transparent underline"><X className="size-4" aria-hidden />Limpar</button>}
      </div>
      <div id="resultado" className="mb-3 mt-3 flex scroll-mt-40 flex-wrap items-center justify-between gap-3"><p className="text-sm text-muted" aria-live="polite">{q.data && plural(total, 'loja', 'lojas')}</p><div role="group" aria-label="Ver como" className="flex rounded-xl bg-white p-1 ring-1 ring-black/5">{segment('lista', List, 'Lista')}{segment('mapa', MapIcon, 'Mapa')}</div></div>
      {q.error ? <ErrorNote error={q.error} /> : q.isLoading ? <Spinner /> : view === 'mapa' ? <MapPane rows={rows} me={place} /> : (
        <>
          {!!items.data?.data.length && <section className="mb-8"><h2 className="display mb-3 text-2xl">Produtos</h2><ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">{items.data.data.slice(0, 9).map((p) => <li key={p.id}><OfferCard p={p} /></li>)}</ul></section>}
          {rows.length > 0 ? <>{!!items.data?.data.length && <h2 className="display mb-3 text-2xl">Lojas</h2>}<StoreGrid list={rows} /></> : <Empty title="Nenhuma loja com esses filtros">Tente outra palavra ou tire um filtro. Conhece uma loja boa da região? <Link to="/cadastrar" className="font-bold underline">Chame para se cadastrar</Link>.</Empty>}
          <Pager meta={list.data?.meta} page={page} onPage={goPage} />
        </>
      )}
      <Modal open={filters} onClose={() => setFilters(false)} title="Filtros">
        <div className="space-y-4">
          {!fixed.categoria && select('Categoria', 'categoria', 'Todas', (cat?.categories ?? []).map((c) => [c.slug, c.name]))}
          {!fixed.cidade && select('Cidade', 'cidade', 'Todas', (cat?.cities ?? []).map((c) => [c.slug, cityName(c)]))}
          {f.cidade && select('Bairro da loja', 'bairro', 'Todos', hoods.map((h) => [h, h]))}
          <div className="grid grid-cols-2 gap-3">{select('Avaliação', 'nota', 'Qualquer', [['3', '3 ou mais'], ['4', '4 ou mais'], ['4.5', '4,5 ou mais']])}{select('Pedido mínimo', 'minimo', 'Qualquer', [['10', 'Até R$ 10'], ['20', 'Até R$ 20'], ['30', 'Até R$ 30'], ['50', 'Até R$ 50']])}</div>
          {select('Ordenar por', 'ordem', place ? 'Mais perto' : 'Recomendadas', [...(place ? [['relevancia', 'Recomendadas'], ['taxa', 'Menor taxa']] as [string, string][] : []), ['tempo', 'Menor tempo'], ['nota', 'Melhor avaliadas'], ['pedidos', 'Mais pedidas'], ['novidades', 'Novidades']])}
          {!place && <p className="text-sm text-muted">Para ordenar por distância ou taxa, <button type="button" onClick={() => { setFilters(false); show() }} className="font-semibold underline">informe o endereço</button>.</p>}
          <div className="flex flex-wrap gap-2">{toggle('retirada', 'Tem retirada')}</div>
          <div className="flex gap-2 pt-1"><button type="button" onClick={() => setFilters(false)} className="btn-dark flex-1">Ver lojas</button><button type="button" onClick={clear} className="btn-line">Limpar</button></div>
        </div>
      </Modal>
    </div>
  )
}

function MapPane({ rows, me }: { rows: Card[]; me: { lat: number; lng: number } | null }) {
  const [slug, setSlug] = useState<string | null>(null)
  const dots = useMemo(() => rows.filter((s) => s.lat != null && s.lng != null).map((s) => ({ slug: s.slug, name: s.name, lat: s.lat!, lng: s.lng!, open: s.open.ok })), [rows])
  const s = rows.find((x) => x.slug === slug)
  return (
    <div>
      <div className="relative h-[70dvh] min-h-96 overflow-hidden rounded-2xl bg-line/50">
        <Suspense fallback={<Spinner label="Abrindo o mapa…" />}><StoresMap dots={dots} selected={slug} me={me} onSelect={setSlug} /></Suspense>
        {!dots.length && <p className="absolute inset-x-4 top-4 mx-auto max-w-sm rounded-xl bg-paper p-3 text-center text-sm font-semibold shadow-lg">Nenhuma loja no mapa com esses filtros.</p>}
        {s && <div className="absolute inset-x-3 bottom-8 z-10 sm:inset-x-auto sm:left-4 sm:w-80"><button type="button" onClick={() => setSlug(null)} aria-label="Fechar" className="absolute left-2 top-2 z-20 grid size-10 place-items-center rounded-full bg-ink/80 text-paper"><X className="size-5" /></button><StoreCard s={s} /></div>}
      </div>
      <p className="mt-2 text-sm text-muted">Amarelo: aberta agora. Cinza: fechada.</p>
    </div>
  )
}
