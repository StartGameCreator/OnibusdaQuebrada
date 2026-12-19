import { useEffect, useMemo, useState } from 'react'
import { useParams, useSearchParams } from 'react-router'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { SlidersHorizontal, X } from 'lucide-react'
import { api } from '@/services/api'
import { CardSkeleton, ListingCard } from '@/components/ListingCard'
import { CatIcon, useCatalog } from '@/lib'
import type { Card } from '@/types'

const SORTS: [string, string][] = [['recent', 'Mais recentes'], ['price_asc', 'Menor preço'], ['price_desc', 'Maior preço']]

/** Busca com filtros na URL; categoria pela rota /categoria/:slug. */
export function SearchPage() {
  const { slug } = useParams()
  const [params, setParams] = useSearchParams()
  const c = useCatalog()
  const [panel, setPanel] = useState(false)
  const f = useMemo(() => { const o: Record<string, string | string[]> = {}; params.forEach((v, k) => { if (k === 'condition') o[k] = [...((o[k] as string[]) ?? []), v]; else o[k] = v }); if (slug) o.category = slug; return o }, [params, slug])
  const qs = useMemo(() => { const p = new URLSearchParams(); Object.entries(f as Record<string, string | string[]>).forEach(([k, v]) => Array.isArray(v) ? v.forEach((x) => p.append(`${k}[]`, String(x))) : v && p.set(k, String(v))); return p.toString() }, [f])
  const page = Number(params.get('page') ?? 1)
  const q = useQuery({ queryKey: ['search', qs], queryFn: () => api<{ data: Card[]; meta: { page: number; last_page: number; total: number; facets: { categories: Record<string, number> } } }>(`/gambiras/search?${qs}`), placeholderData: keepPreviousData })
  const set = (k: string, v: string | string[] | null) => { const p = new URLSearchParams(params); p.delete(k); p.delete('page'); if (Array.isArray(v)) v.forEach((x) => p.append(k, x)); else if (v) p.set(k, v); setParams(p, { replace: true }) }
  const cat = c?.categories.find((k) => k.slug === slug)
  const s = (k: string) => (typeof f[k] === 'string' ? (f[k] as string) : '')
  const conds = Array.isArray(f.condition) ? f.condition : []
  const title = f.q ? `"${f.q}"` : cat ? cat.name : f.deal === 'trade' ? 'Gambiras (trocas)' : f.deal === 'donation' ? 'Desapega: doações' : f.deal === 'service' ? 'Serviços da quebrada' : 'Todos os anúncios'
  useEffect(() => { document.title = `${title} | Gambiras da Quebrada` }, [title])

  const filters = c && (
    <div className="space-y-5 text-sm">
      <fieldset><legend className="mb-2 font-bold">Tipo de negócio</legend>
        <div className="flex flex-wrap gap-1.5">{[['', 'Todos'], ['sale', 'Venda'], ['trade', 'Gambira'], ['donation', 'Doação'], ['service', 'Serviço']].map(([v, l]) => <button key={v} onClick={() => set('deal', v || null)} aria-pressed={s('deal') === v} className={`rounded-full border px-3 py-1.5 ${s('deal') === v ? 'border-ink bg-ink text-paper' : 'border-neutral-300 bg-white'}`}>{l}</button>)}</div>
      </fieldset>
      <fieldset><legend className="mb-2 font-bold">Preço (R$)</legend>
        <div className="grid grid-cols-2 gap-2"><input inputMode="numeric" placeholder="Mín." value={s('price_min')} onChange={(e) => set('price_min', e.target.value.replace(/\D/g, '') || null)} className="h-10 rounded-lg border border-neutral-300 px-3" aria-label="Preço mínimo" /><input inputMode="numeric" placeholder="Máx." value={s('price_max')} onChange={(e) => set('price_max', e.target.value.replace(/\D/g, '') || null)} className="h-10 rounded-lg border border-neutral-300 px-3" aria-label="Preço máximo" /></div>
      </fieldset>
      <fieldset><legend className="mb-2 font-bold">Estado</legend>
        {Object.entries(c.conditions).map(([k, v]) => <label key={k} className="flex items-center gap-2 py-0.5"><input type="checkbox" className="size-4 accent-ink" checked={conds.includes(k)} onChange={() => set('condition', conds.includes(k) ? conds.filter((x) => x !== k) : [...conds, k])} /> {v}</label>)}
      </fieldset>
      <label className="block font-bold">Cidade<select value={s('municipality_id')} onChange={(e) => { set('municipality_id', e.target.value || null) }} className="mt-1 h-10 w-full rounded-lg border border-neutral-300 bg-white px-2 font-normal"><option value="">Todo o DF e Entorno</option>{c.municipalities.map((m) => <option key={m.id} value={m.id}>{m.name} - {m.uf}</option>)}</select></label>
      {s('municipality_id') && c.regions.some((r) => String(r.municipality_id) === s('municipality_id')) && (
        <label className="block font-bold">Região<select value={s('region_id')} onChange={(e) => set('region_id', e.target.value || null)} className="mt-1 h-10 w-full rounded-lg border border-neutral-300 bg-white px-2 font-normal"><option value="">Todas</option>{c.regions.filter((r) => String(r.municipality_id) === s('municipality_id')).map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}</select></label>
      )}
      <fieldset><legend className="mb-2 font-bold">Entrega</legend>{Object.entries(c.delivery).map(([k, v]) => <label key={k} className="flex items-center gap-2 py-0.5"><input type="radio" name="delivery" className="size-4 accent-ink" checked={s('delivery') === k} onChange={() => set('delivery', k)} /> {v}</label>)}{s('delivery') && <button className="mt-1 text-xs underline" onClick={() => set('delivery', null)}>qualquer</button>}</fieldset>
      <fieldset><legend className="mb-2 font-bold">Categorias</legend>
        <ul className="space-y-0.5">{c.categories.map((k) => <li key={k.slug}><a href={`/categoria/${k.slug}?${params}`} className={`flex items-center gap-2 rounded-lg px-2 py-1 hover:bg-white ${slug === k.slug ? 'bg-white font-bold' : ''}`}><CatIcon name={k.icon} size={16} />{k.name}<span className="ml-auto text-xs text-neutral-400">{q.data?.meta.facets.categories[k.slug] ?? ''}</span></a></li>)}</ul>
      </fieldset>
    </div>
  )

  return (
    <div className="mx-auto grid max-w-7xl gap-6 px-3 py-6 sm:px-4 lg:grid-cols-[260px_1fr]">
      <aside className="hidden lg:block">{filters}</aside>
      <section>
        <div className="mb-4 flex flex-wrap items-center gap-2">
          <h1 className="mr-auto text-2xl font-black tracking-tight">{title}<span className="ml-2 text-base font-semibold text-neutral-500">{q.data ? `${q.data.meta.total.toLocaleString('pt-BR')} anúncios` : ''}</span></h1>
          <button onClick={() => setPanel(true)} className="flex h-10 items-center gap-2 rounded-xl border border-neutral-300 bg-white px-3 text-sm font-bold lg:hidden"><SlidersHorizontal size={16} /> Filtros</button>
          <select value={s('sort') || 'recent'} onChange={(e) => set('sort', e.target.value === 'recent' ? null : e.target.value)} className="h-10 rounded-xl border border-neutral-300 bg-white px-2 text-sm font-semibold" aria-label="Ordenar">{SORTS.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select>
        </div>
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">{q.isLoading ? Array.from({ length: 12 }).map((_, i) => <CardSkeleton key={i} />) : q.data?.data.map((x) => <ListingCard key={x.id} c={x} />)}</div>
        {q.isSuccess && q.data.meta.total === 0 && <div className="rounded-3xl bg-white p-10 text-center"><p className="text-lg font-bold">Nada por aqui ainda.</p><p className="mt-1 text-neutral-600">Tente outras palavras, tire filtros ou anuncie você mesmo.</p></div>}
        {q.data && q.data.meta.last_page > 1 && (
          <nav aria-label="Páginas" className="mt-6 flex items-center justify-center gap-2">
            <button disabled={page <= 1} onClick={() => { const p = new URLSearchParams(params); p.set('page', String(page - 1)); setParams(p) }} className="btn-ghost border border-neutral-300 bg-white">Anterior</button>
            <span className="text-sm">Página {page} de {q.data.meta.last_page}</span>
            <button disabled={page >= q.data.meta.last_page} onClick={() => { const p = new URLSearchParams(params); p.set('page', String(page + 1)); setParams(p) }} className="btn-ghost border border-neutral-300 bg-white">Próxima</button>
          </nav>
        )}
      </section>
      {panel && (
        <div className="fixed inset-0 z-[60] flex" role="dialog" aria-modal="true" aria-label="Filtros">
          <div className="absolute inset-0 bg-black/40" onClick={() => setPanel(false)} />
          <div className="relative ml-auto flex h-full w-full max-w-sm flex-col bg-mist">
            <div className="flex items-center justify-between bg-white px-4 py-3"><h2 className="text-lg font-black">Filtros</h2><button onClick={() => setPanel(false)} aria-label="Fechar filtros" className="rounded-full p-2"><X /></button></div>
            <div className="min-h-0 flex-1 overflow-y-auto p-4">{filters}</div>
            <div className="bg-white p-3"><button className="btn-dark w-full" onClick={() => setPanel(false)}>Ver {q.data?.meta.total ?? 0} anúncios</button></div>
          </div>
        </div>
      )}
    </div>
  )
}
