import { useEffect, useMemo, useState, type ReactNode } from 'react'
import { Link, useSearchParams } from 'react-router'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { SlidersHorizontal, X } from 'lucide-react'
import { api } from '@/services/api'
import { CarCard, CardSkeleton } from '@/components/CarCard'
import { useCatalog } from '@/lib'
import type { Card, VehicleType } from '@/types'

interface Result { data: Card[]; meta: { page: number; last_page: number; total: number; facets: { brands: Record<string, number>; types: Record<string, number> } } }

const SORTS = [['relevance', 'Mais relevantes'], ['recent', 'Mais recentes'], ['price_asc', 'Menor preço'], ['price_desc', 'Maior preço'], ['km_asc', 'Menor km'], ['year_desc', 'Mais novos']] as const
const ARRAYS = ['fuel', 'transmission', 'body', 'color', 'feature'] as const

function Section({ title, children }: { title: string; children: ReactNode }) {
  return <fieldset className="border-b border-black/5 py-4"><legend className="mb-2 text-sm font-extrabold">{title}</legend>{children}</fieldset>
}

/** /comprar, /carros e /motos: filtros na URL (link compartilhável), como nos grandes portais. */
export function SearchPage({ preset }: { preset?: VehicleType }) {
  const c = useCatalog()
  const [params, setParams] = useSearchParams()
  const [panel, setPanel] = useState(false)
  const type = (params.get('type') as VehicleType | null) ?? preset ?? null
  const qs = useMemo(() => { const p = new URLSearchParams(params); if (preset && !p.get('type')) p.set('type', preset); return p.toString() }, [params, preset])
  const q = useQuery({ queryKey: ['search', qs], queryFn: () => api<Result>(`/carangos/search?${qs}`), placeholderData: keepPreviousData })
  const total = q.data?.meta.total ?? 0
  const title = type === 'motorcycle' ? 'Motos à venda' : type === 'truck' ? 'Caminhões à venda' : type === 'van' ? 'Utilitários e vans' : type === 'car' ? 'Carros à venda' : 'Veículos à venda'
  useEffect(() => { document.title = `${title} no DF e Entorno | Carangos da Quebrada` }, [title])
  useEffect(() => { document.body.style.overflow = panel ? 'hidden' : ''; return () => { document.body.style.overflow = '' } }, [panel])

  const set = (k: string, v: string | null) => { const p = new URLSearchParams(params); if (v) p.set(k, v); else p.delete(k); p.delete('page'); setParams(p) }
  const toggleArr = (k: (typeof ARRAYS)[number], v: string) => {
    const p = new URLSearchParams(params)
    const cur = p.getAll(`${k}[]`)
    p.delete(`${k}[]`)
    ;(cur.includes(v) ? cur.filter((x) => x !== v) : [...cur, v]).forEach((x) => p.append(`${k}[]`, x))
    p.delete('page')
    setParams(p)
  }
  const has = (k: string, v: string) => params.getAll(`${k}[]`).includes(v)
  const year = new Date().getFullYear() + 1
  const yearsList = Array.from({ length: 40 }, (_, i) => year - i)
  const regions = c?.regions.filter((r) => String(r.municipality_id) === params.get('municipality_id')) ?? []
  const brands = c?.brands.filter((b) => !type || b.types.includes(type)) ?? []
  const bodies = type ? c?.bodies[type] : c?.bodies.car
  const activeCount = [...params.keys()].filter((k) => !['sort', 'page', 'type'].includes(k)).length

  const filters = (
    <div className="text-sm">
      <Section title="Tipo">
        <div className="flex flex-wrap gap-1.5">{c && (Object.entries(c.types) as [VehicleType, string][]).map(([k, v]) => <button key={k} onClick={() => set('type', type === k && !preset ? null : k)} aria-pressed={type === k} className={`chip ${type === k ? 'chip-active' : ''}`}>{v}{q.data?.meta.facets.types[k] ? ` (${q.data.meta.facets.types[k]})` : ''}</button>)}</div>
        <div className="mt-2 flex gap-1.5">{[['', 'Novos e usados'], ['used', 'Usados'], ['new', '0 km']].map(([k, v]) => <button key={k} onClick={() => set('condition', k || null)} aria-pressed={(params.get('condition') ?? '') === k} className={`chip ${(params.get('condition') ?? '') === k ? 'chip-active' : ''}`}>{v}</button>)}</div>
      </Section>
      <Section title="Marca e modelo">
        <select value={params.get('brand') ?? ''} onChange={(e) => { const p = new URLSearchParams(params); e.target.value ? p.set('brand', e.target.value) : p.delete('brand'); p.delete('model'); p.delete('page'); setParams(p) }} className="field" aria-label="Marca">
          <option value="">Todas as marcas</option>{brands.map((b) => <option key={b.slug} value={b.slug}>{b.name}{q.data?.meta.facets.brands[b.slug] ? ` (${q.data.meta.facets.brands[b.slug]})` : ''}</option>)}
        </select>
        {params.get('brand') && <input defaultValue={params.get('model') ?? ''} key={params.get('brand')} onBlur={(e) => set('model', e.target.value.trim() || null)} onKeyDown={(e) => { if (e.key === 'Enter') set('model', (e.target as HTMLInputElement).value.trim() || null) }} placeholder="Modelo (ex.: Onix)" className="field mt-2" aria-label="Modelo" />}
      </Section>
      <Section title="Ano">
        <div className="grid grid-cols-2 gap-2">
          <select value={params.get('year_min') ?? ''} onChange={(e) => set('year_min', e.target.value || null)} className="field" aria-label="Ano de"><option value="">De</option>{yearsList.map((y) => <option key={y}>{y}</option>)}</select>
          <select value={params.get('year_max') ?? ''} onChange={(e) => set('year_max', e.target.value || null)} className="field" aria-label="Ano até"><option value="">Até</option>{yearsList.map((y) => <option key={y}>{y}</option>)}</select>
        </div>
      </Section>
      <Section title="Preço (R$)">
        <div className="grid grid-cols-2 gap-2">
          <input inputMode="numeric" defaultValue={params.get('price_min') ?? ''} key={`pmin${params.get('price_min')}`} onBlur={(e) => set('price_min', e.target.value.replace(/\D/g, '') || null)} placeholder="Mínimo" className="field" aria-label="Preço mínimo" />
          <input inputMode="numeric" defaultValue={params.get('price_max') ?? ''} key={`pmax${params.get('price_max')}`} onBlur={(e) => set('price_max', e.target.value.replace(/\D/g, '') || null)} placeholder="Máximo" className="field" aria-label="Preço máximo" />
        </div>
      </Section>
      <Section title="Quilometragem até">
        <div className="flex flex-wrap gap-1.5">{[20000, 50000, 80000, 120000].map((k) => <button key={k} onClick={() => set('km_max', params.get('km_max') === String(k) ? null : String(k))} aria-pressed={params.get('km_max') === String(k)} className={`chip ${params.get('km_max') === String(k) ? 'chip-active' : ''}`}>{(k / 1000).toLocaleString('pt-BR')} mil km</button>)}</div>
      </Section>
      <Section title="Onde">
        <select value={params.get('municipality_id') ?? ''} onChange={(e) => { const p = new URLSearchParams(params); e.target.value ? p.set('municipality_id', e.target.value) : p.delete('municipality_id'); p.delete('region_id'); p.delete('page'); setParams(p) }} className="field" aria-label="Cidade"><option value="">DF e Entorno</option>{c?.municipalities.map((m) => <option key={m.id} value={m.id}>{m.name} - {m.uf}</option>)}</select>
        {regions.length > 0 && <select value={params.get('region_id') ?? ''} onChange={(e) => set('region_id', e.target.value || null)} className="field mt-2" aria-label="Região"><option value="">Todas as regiões</option>{regions.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}</select>}
      </Section>
      {c && type !== 'motorcycle' && <Section title="Câmbio"><div className="flex flex-wrap gap-1.5">{Object.entries(c.transmissions).map(([k, v]) => <button key={k} onClick={() => toggleArr('transmission', k)} aria-pressed={has('transmission', k)} className={`chip ${has('transmission', k) ? 'chip-active' : ''}`}>{v}</button>)}</div></Section>}
      {c && <Section title="Combustível"><div className="flex flex-wrap gap-1.5">{Object.entries(c.fuels).map(([k, v]) => <button key={k} onClick={() => toggleArr('fuel', k)} aria-pressed={has('fuel', k)} className={`chip ${has('fuel', k) ? 'chip-active' : ''}`}>{v}</button>)}</div></Section>}
      {bodies && <Section title={type === 'motorcycle' ? 'Estilo' : 'Carroceria'}><div className="flex flex-wrap gap-1.5">{Object.entries(bodies).map(([k, v]) => <button key={k} onClick={() => toggleArr('body', k)} aria-pressed={has('body', k)} className={`chip ${has('body', k) ? 'chip-active' : ''}`}>{v}</button>)}</div></Section>}
      {c && <Section title="Cor"><div className="flex flex-wrap gap-1.5">{Object.entries(c.colors).map(([k, v]) => <button key={k} onClick={() => toggleArr('color', k)} aria-pressed={has('color', k)} className={`chip ${has('color', k) ? 'chip-active' : ''}`}>{v}</button>)}</div></Section>}
      {c && <Section title="Itens"><div className="flex flex-wrap gap-1.5">{['air', 'power_steering', 'multimedia', 'rear_camera', 'airbag', 'abs', 'traction_4x4'].map((k) => <button key={k} onClick={() => toggleArr('feature', k)} aria-pressed={has('feature', k)} className={`chip ${has('feature', k) ? 'chip-active' : ''}`}>{c.features[k]}</button>)}</div></Section>}
      <Section title="Negócio">
        <label className="flex min-h-9 items-center gap-2"><input type="checkbox" className="size-4 accent-ink" checked={params.get('trade') === '1'} onChange={(e) => set('trade', e.target.checked ? '1' : null)} /> Aceita troca</label>
        <label className="flex min-h-9 items-center gap-2"><input type="checkbox" className="size-4 accent-ink" checked={params.get('financing') === '1'} onChange={(e) => set('financing', e.target.checked ? '1' : null)} /> Facilita financiamento</label>
        <div className="mt-1 flex gap-1.5">{[['', 'Todos'], ['yes', 'Revendas'], ['no', 'Particulares']].map(([k, v]) => <button key={k} onClick={() => set('dealer', k || null)} aria-pressed={(params.get('dealer') ?? '') === k} className={`chip ${(params.get('dealer') ?? '') === k ? 'chip-active' : ''}`}>{v}</button>)}</div>
      </Section>
    </div>
  )

  return (
    <div className="mx-auto max-w-7xl px-3 py-5 sm:px-4">
      <div className="mb-4 flex flex-wrap items-end gap-3">
        <div className="mr-auto"><h1 className="text-3xl font-black tracking-tight">{title}</h1><p className="text-sm text-neutral-600">{q.isLoading ? 'Buscando…' : `${total.toLocaleString('pt-BR')} oferta(s)`}{params.get('q') && <> para “{params.get('q')}”</>}</p></div>
        <button onClick={() => setPanel(true)} className="btn-ghost min-h-10 border border-neutral-300 bg-white px-3 lg:hidden"><SlidersHorizontal size={18} /> Filtros{activeCount > 0 && ` (${activeCount})`}</button>
        <label className="text-sm"><span className="sr-only">Ordenar</span><select value={params.get('sort') ?? 'relevance'} onChange={(e) => set('sort', e.target.value === 'relevance' ? null : e.target.value)} className="field min-h-10">{SORTS.map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
        {activeCount > 0 && <Link to={preset ? (preset === 'motorcycle' ? '/motos' : '/carros') : '/comprar'} className="text-sm font-bold underline">Limpar filtros</Link>}
      </div>
      <div className="grid gap-6 lg:grid-cols-[280px_1fr]">
        <aside className="hidden self-start rounded-2xl bg-white px-4 ring-1 ring-black/5 lg:sticky lg:top-32 lg:block lg:max-h-[calc(100dvh-9rem)] lg:overflow-y-auto">{filters}</aside>
        <div>
          {!q.isLoading && total === 0 && <div className="rounded-3xl bg-white p-10 text-center"><p className="text-lg font-bold">Nenhum veículo com esses filtros.</p><p className="text-neutral-600">Tente tirar algum filtro ou aumentar o preço.</p></div>}
          <div className={`grid gap-3 sm:grid-cols-2 xl:grid-cols-3 ${q.isFetching && !q.isLoading ? 'opacity-60' : ''}`}>
            {q.isLoading ? Array.from({ length: 6 }, (_, i) => <CardSkeleton key={i} />) : q.data?.data.map((x) => <CarCard key={x.id} c={x} />)}
          </div>
          {q.data && q.data.meta.last_page > 1 && (
            <nav aria-label="Páginas" className="mt-6 flex items-center justify-center gap-2">
              <button disabled={q.data.meta.page <= 1} onClick={() => { const p = new URLSearchParams(params); p.set('page', String(q.data!.meta.page - 1)); setParams(p); window.scrollTo(0, 0) }} className="btn-ghost border border-neutral-300 bg-white">Anterior</button>
              <span className="text-sm">Página {q.data.meta.page} de {q.data.meta.last_page}</span>
              <button disabled={q.data.meta.page >= q.data.meta.last_page} onClick={() => { const p = new URLSearchParams(params); p.set('page', String(q.data!.meta.page + 1)); setParams(p); window.scrollTo(0, 0) }} className="btn-ghost border border-neutral-300 bg-white">Próxima</button>
            </nav>
          )}
        </div>
      </div>
      {panel && (
        <div className="fixed inset-0 z-[55] flex flex-col bg-white lg:hidden" role="dialog" aria-modal="true" aria-label="Filtros">
          <div className="flex items-center justify-between border-b px-4 py-3"><h2 className="text-lg font-black">Filtros</h2><button onClick={() => setPanel(false)} aria-label="Fechar filtros" className="rounded-full p-2 hover:bg-mist"><X /></button></div>
          <div className="flex-1 overflow-y-auto px-4">{filters}</div>
          <div className="border-t p-3 safe-bottom"><button onClick={() => setPanel(false)} className="btn-dark w-full">Ver {total.toLocaleString('pt-BR')} oferta(s)</button></div>
        </div>
      )}
    </div>
  )
}
