import { AdBanner } from '@/components/Ads'
import { useEffect, useMemo, useState } from 'react'
import { useSearchParams } from 'react-router'
import { useQuery, keepPreviousData } from '@tanstack/react-query'
import { Crosshair, Filter, Loader2, Search, X } from 'lucide-react'
import { api } from '@/services/api'
import { useCatalog } from '@/lib'
import { Empty, ErrorNote, WorkshopCard } from '@/components/Bits'
import { CityPicker } from '@/components/CityPicker'
import type { WorkshopCard as WC } from '@/types'

const SORTS: Record<string, string> = { relevance: 'Relevância', distance: 'Mais perto', rating: 'Melhor avaliados', price: 'Menor preço inicial', recent: 'Mais novos' }

export function SearchPage() {
  const [sp, setSp] = useSearchParams()
  const catalog = useCatalog()
  const [q, setQ] = useState(sp.get('q') ?? '')
  const [showFilters, setShowFilters] = useState(false)
  const [geoErr, setGeoErr] = useState<string | null>(null)
  const [locating, setLocating] = useState(false)
  useEffect(() => { document.title = 'Buscar marceneiros | Marceneiros da Quebrada' }, [])
  const set = (k: string, v: string | null) => { const n = new URLSearchParams(sp); if (v) n.set(k, v); else n.delete(k); if (k !== 'pagina') n.delete('pagina'); setSp(n, { replace: true }) }
  const specs = sp.getAll('especialidade')
  const params = useMemo(() => {
    const p = new URLSearchParams()
    const map: Record<string, string> = { q: 'q', uf: 'uf', cidade: 'municipality_id', bairro: 'neighborhood', tipo: 'kind', nota: 'min_rating', ate: 'max_price_cents', ordem: 'sort', pagina: 'page', lat: 'lat', lng: 'lng', raio: 'radius_km' }
    Object.entries(map).forEach(([k, a]) => { const v = sp.get(k); if (v) p.set(a, v) })
    if (sp.get('disponivel')) p.set('available', '1')
    specs.forEach((s) => p.append('specialty[]', s))
    return p.toString()
  }, [sp]) // eslint-disable-line react-hooks/exhaustive-deps
  const r = useQuery({ queryKey: ['mcq-search', params], queryFn: () => api<{ data: WC[]; meta: { page: number; last: number; total: number } }>(`/marceneiro/busca?${params}`), placeholderData: keepPreviousData })
  const page = Number(sp.get('pagina') ?? 1)

  /** Localização só quando a pessoa toca no botão, uma única leitura, arredondada e não guardada (regra 6). */
  const nearMe = () => {
    if (!navigator.geolocation) { setGeoErr('Seu navegador não informa a localização.'); return }
    setLocating(true); setGeoErr(null)
    navigator.geolocation.getCurrentPosition((pos) => {
      setLocating(false)
      const n = new URLSearchParams(sp); n.set('lat', pos.coords.latitude.toFixed(3)); n.set('lng', pos.coords.longitude.toFixed(3)); n.set('raio', n.get('raio') ?? '30'); n.set('ordem', 'distance'); n.delete('pagina'); setSp(n, { replace: true })
    }, () => { setLocating(false); setGeoErr('Não foi possível pegar sua localização. Escolha a cidade.') }, { enableHighAccuracy: false, timeout: 10_000, maximumAge: 300_000 })
  }
  const near = !!sp.get('lat')

  const filters = (
    <div className="space-y-4">
      <CityPicker value={sp.get('cidade') ? Number(sp.get('cidade')) : null} onChange={(id, c) => { const n = new URLSearchParams(sp); if (id) { n.set('cidade', String(id)); n.set('uf', c?.uf ?? '') } else { n.delete('cidade') } n.delete('pagina'); setSp(n, { replace: true }) }} />
      <label className="block"><span className="label">Bairro / região</span><input defaultValue={sp.get('bairro') ?? ''} onBlur={(e) => set('bairro', e.target.value.trim() || null)} className="field" placeholder="Ex.: Ceilândia Norte" /></label>
      <div>
        <span className="label">Distância</span>
        {near ? <div className="flex items-center gap-2"><select value={sp.get('raio') ?? '30'} onChange={(e) => set('raio', e.target.value)} className="field">{[5, 10, 20, 30, 50, 100].map((k) => <option key={k} value={k}>Até {k} km de mim</option>)}</select>
          <button onClick={() => { const n = new URLSearchParams(sp); ['lat', 'lng', 'raio'].forEach((k) => n.delete(k)); if (n.get('ordem') === 'distance') n.delete('ordem'); setSp(n, { replace: true }) }} className="btn-ghost px-3" aria-label="Parar de usar minha localização"><X size={16} /></button></div>
          : <button onClick={nearMe} className="btn-ghost w-full" disabled={locating}>{locating ? <Loader2 className="animate-spin" size={16} /> : <Crosshair size={16} />} Perto de mim</button>}
        {geoErr && <p className="mt-1 text-xs text-alert">{geoErr}</p>}
      </div>
      <label className="block"><span className="label">Tipo de profissional</span>
        <select value={sp.get('tipo') ?? ''} onChange={(e) => set('tipo', e.target.value || null)} className="field"><option value="">Todos</option>{catalog && Object.entries(catalog.kinds).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
      <label className="block"><span className="label">Avaliação mínima</span>
        <select value={sp.get('nota') ?? ''} onChange={(e) => set('nota', e.target.value || null)} className="field"><option value="">Qualquer</option><option value="3">3 ou mais</option><option value="4">4 ou mais</option><option value="4.5">4,5 ou mais</option></select></label>
      <label className="block"><span className="label">Preço inicial até</span>
        <select value={sp.get('ate') ?? ''} onChange={(e) => set('ate', e.target.value || null)} className="field"><option value="">Qualquer</option>{[50000, 100000, 300000, 500000, 1000000].map((c) => <option key={c} value={c}>{(c / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL', maximumFractionDigits: 0 })}</option>)}</select></label>
      <label className="flex items-center gap-2 font-semibold"><input type="checkbox" checked={!!sp.get('disponivel')} onChange={(e) => set('disponivel', e.target.checked ? '1' : null)} className="size-5 accent-[#8B5A2B]" /> Só quem está aceitando pedidos</label>
      <fieldset><legend className="label">Especialidades</legend>
        <div className="flex flex-wrap gap-2">{catalog?.specialties.map((s) => { const on = specs.includes(s.slug); return (
          <button key={s.slug} type="button" aria-pressed={on} onClick={() => { const n = new URLSearchParams(sp); const list = on ? specs.filter((x) => x !== s.slug) : [...specs, s.slug]; n.delete('especialidade'); list.forEach((x) => n.append('especialidade', x)); n.delete('pagina'); setSp(n, { replace: true }) }} className={`chip ${on ? 'chip-active' : ''}`}>{s.name}</button>
        ) })}</div>
      </fieldset>
      <button onClick={() => { setQ(''); setSp(new URLSearchParams(), { replace: true }) }} className="btn-ghost w-full">Limpar filtros</button>
    </div>
  )

  return (
    <div className="mx-auto max-w-7xl px-4 py-6">
      <form onSubmit={(e) => { e.preventDefault(); set('q', q.trim() || null) }} data-tour="search-input" className="flex gap-2" role="search">
        <label className="sr-only" htmlFor="sq">Buscar</label>
        <input id="sq" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Nome, especialidade, móvel…" className="field" />
        <button className="btn-dark" aria-label="Buscar"><Search size={18} /></button>
        <button data-tour="search-filters-toggle" type="button" onClick={() => setShowFilters((v) => !v)} className="btn-ghost lg:hidden" aria-expanded={showFilters} aria-label="Filtros"><Filter size={18} /></button>
      </form>
      <AdBanner className="mt-4" />
      <div className="mt-5 grid gap-6 lg:grid-cols-[300px_1fr]">
        <aside data-tour="search-filters" className={`${showFilters ? '' : 'hidden'} surface h-fit p-4 lg:block`} aria-label="Filtros">{filters}</aside>
        <section aria-live="polite">
          <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
            <p className="text-sm muted">{r.data ? `${r.data.meta.total.toLocaleString('pt-BR')} resultado${r.data.meta.total === 1 ? '' : 's'}` : 'Buscando…'}</p>
            <label className="flex items-center gap-2 text-sm"><span className="muted">Ordenar</span>
              <select value={sp.get('ordem') ?? 'relevance'} onChange={(e) => set('ordem', e.target.value === 'relevance' ? null : e.target.value)} className="field min-h-10 w-auto py-1">{Object.entries(SORTS).filter(([k]) => k !== 'distance' || near).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
          </div>
          <ErrorNote error={r.error} />
          {r.data && !r.data.data.length && <Empty title="Nenhuma vitrine com esses filtros.">Tente tirar algum filtro ou buscar em uma cidade vizinha.</Empty>}
          <div data-tour="search-results" className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">{r.data?.data.map((w) => <WorkshopCard key={w.id} w={w} />)}</div>
          {r.data && r.data.meta.last > 1 && (
            <nav aria-label="Páginas" className="mt-6 flex items-center justify-center gap-2">
              <button disabled={page <= 1} onClick={() => set('pagina', String(page - 1))} className="btn-ghost">Anterior</button>
              <span className="text-sm">Página {page} de {r.data.meta.last}</span>
              <button disabled={page >= r.data.meta.last} onClick={() => set('pagina', String(page + 1))} className="btn-ghost">Próxima</button>
            </nav>
          )}
        </section>
      </div>
    </div>
  )
}
