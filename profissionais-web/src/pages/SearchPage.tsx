import { useEffect, useMemo, useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { BadgeCheck, CalendarCheck, Crosshair, Laptop, Loader2, MapPin, Send, ShieldAlert, SlidersHorizontal, Star, Tag, X } from 'lucide-react'
import { api } from '@/services/api'
import { ProCard } from '@/components/ProCard'
import { Breadcrumb, Empty } from '@/components/Bits'
import { CityPicker } from '@/components/CityPicker'
import { readGps } from '@/components/IbgeLocation'
import { areaIcon, savedPlace, savePlace, useCatalog, useUfCities } from '@/lib'
import type { Category, ProCard as P, Question } from '@/types'

interface Result { data: P[]; meta: { total: number; page: number; last_page: number }; category: (Category & { parent: Category | null; questions: Question[]; children: Category[]; council_label: string | null }) | null }

export function SearchPage() {
  const { slug } = useParams()
  const [params, setParams] = useSearchParams()
  const c = useCatalog()
  const [filtersOpen, setFiltersOpen] = useState(false)
  // Começa perto da cidade lembrada no aparelho
  useEffect(() => {
    const p = savedPlace()
    if (p && !params.get('municipality_id') && !params.get('uf') && !params.get('lat')) { const n = new URLSearchParams(params); n.set('municipality_id', String(p.id)); setParams(n, { replace: true }) }
  }, []) // eslint-disable-line react-hooks/exhaustive-deps
  const qs = useMemo(() => { const p = new URLSearchParams(params); if (slug) p.set('category', slug); return p.toString() }, [params, slug])
  const res = useQuery({ queryKey: ['search', qs], queryFn: () => api<Result>(`/profissionais/search?${qs}`), placeholderData: keepPreviousData })
  const cat = res.data?.category
  const area = cat ? (cat.parent ?? cat) : null
  const place = savedPlace()
  const mid = params.get('municipality_id')
  const cities = useUfCities(place && String(place.id) === mid ? place.uf : null)
  const regions = cities?.find((m) => String(m.id) === mid)?.regions ?? []
  const set = (k: string, v: string | null) => { const p = new URLSearchParams(params); if (v) p.set(k, v); else p.delete(k); p.delete('page'); setParams(p) }
  const toggle = (k: string) => set(k, params.get(k) ? null : '1')
  const [gpsBusy, setGpsBusy] = useState(false)
  const [gpsErr, setGpsErr] = useState<string | null>(null)
  const near = !!params.get('lat')
  const nearMe = async () => {
    setGpsBusy(true); setGpsErr(null)
    try {
      const g = await readGps()
      const p = new URLSearchParams(params); p.set('lat', g.lat.toFixed(3)); p.set('lng', g.lng.toFixed(3)); p.delete('municipality_id'); p.delete('region_id'); p.delete('sort'); p.delete('page'); setParams(p)
    } catch (e) { setGpsErr((e as Error).message) }
    setGpsBusy(false)
  }
  const clearNear = () => { const p = new URLSearchParams(params); p.delete('lat'); p.delete('lng'); p.delete('sort'); setParams(p) }
  useEffect(() => { document.title = `${cat?.name ?? (params.get('q') ? `"${params.get('q')}"` : 'Encontrar profissionais')} | Profissionais da Quebrada` }, [cat?.name, params])
  const page = res.data?.meta.page ?? 1
  const chip = (on: boolean) => `chip ${on ? 'chip-active' : ''}`
  const AreaIcon = areaIcon(area?.icon)

  const filters = (
    <div className="space-y-5">
      <div>
        {near ? <button onClick={clearNear} className="chip chip-active w-full justify-center"><Crosshair size={14} className="mr-1" /> Perto de mim <X size={14} className="ml-1" /></button>
          : <button onClick={() => void nearMe()} disabled={gpsBusy} className="btn-dark min-h-10 w-full text-sm">{gpsBusy ? <Loader2 size={16} className="animate-spin" /> : <Crosshair size={16} />} Perto de mim (GPS)</button>}
        {gpsErr && <p role="alert" className="mt-1 text-xs text-alert">{gpsErr}</p>}
        <p className="mt-1 text-[11px] text-neutral-500">Sua posição só é usada nesta busca, não fica salva.</p>
      </div>
      <div className={`[&_.field]:min-h-10 [&_.field]:text-sm ${near ? 'opacity-50' : ''}`}>
        <CityPicker label="Onde é o serviço?" value={mid ? Number(mid) : null} current={place && String(place.id) === mid ? place : null}
          onChange={(id, m) => { if (id && m) { savePlace({ id, name: m.name, uf: m.uf }) } const p = new URLSearchParams(params); if (id) p.set('municipality_id', String(id)); else p.delete('municipality_id'); p.delete('region_id'); p.delete('page'); setParams(p) }} />
        {regions.length > 0 && <select aria-label="Região administrativa" value={params.get('region_id') ?? ''} onChange={(e) => set('region_id', e.target.value || null)} className="field mt-2"><option value="">Todas as regiões</option>{regions.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}</select>}
      </div>
      <fieldset>
        <legend className="label">Filtrar</legend>
        <div className="flex flex-wrap gap-2">
          <button onClick={() => toggle('available')} className={chip(!!params.get('available'))}><span className="mr-1.5 inline-block size-2 rounded-full bg-ok" /> Disponível agora</button>
          <button onClick={() => toggle('verified')} className={chip(!!params.get('verified'))}><BadgeCheck size={14} className="mr-1" /> Documento conferido</button>
          <button onClick={() => set('min_rating', params.get('min_rating') ? null : '4.5')} className={chip(!!params.get('min_rating'))}><Star size={14} className="mr-1" /> 4,5+ estrelas</button>
          <button onClick={() => toggle('has_prices')} className={chip(!!params.get('has_prices'))}><Tag size={14} className="mr-1" /> Com preços</button>
          <button onClick={() => toggle('bookable')} className={chip(!!params.get('bookable'))}><CalendarCheck size={14} className="mr-1" /> Agenda online</button>
          <button onClick={() => toggle('remote')} className={chip(!!params.get('remote'))}><Laptop size={14} className="mr-1" /> Atende online</button>
        </div>
      </fieldset>
      <label className="block"><span className="label">Ordenar por</span>
        <select value={params.get('sort') ?? (near ? 'distance' : 'relevance')} onChange={(e) => set('sort', e.target.value === (near ? 'distance' : 'relevance') ? null : e.target.value)} className="field min-h-10 text-sm">
          {near && <option value="distance">Mais perto</option>}<option value="relevance">Mais relevantes</option><option value="rating">Melhor avaliados</option><option value="reviews">Mais avaliações</option><option value="jobs">Mais serviços feitos</option><option value="recent">Chegaram agora</option>
        </select>
      </label>
      {c && (
        <nav aria-label="Áreas">
          <p className="label">Áreas</p>
          <ul className="space-y-0.5 text-sm">{c.areas.map((a) => <li key={a.slug}><Link to={`/servicos/${a.slug}${mid ? `?municipality_id=${mid}` : ''}`} className={`block rounded-lg px-2 py-1.5 hover:bg-black/5 ${area?.slug === a.slug ? 'bg-brand font-bold' : ''}`}>{a.name}</Link></li>)}</ul>
        </nav>
      )}
    </div>
  )

  return (
    <div className="mx-auto max-w-7xl px-3 py-6 sm:px-4">
      <Breadcrumb items={[['Início', '/'], ...(area ? [[area.name, cat?.parent ? `/servicos/${area.slug}` : null] as [string, string | null]] : [['Buscar', null] as [string, string | null]]), ...(cat?.parent ? [[cat.name, null] as [string, string | null]] : [])]} />
      <header className="mb-5 flex flex-wrap items-start gap-4">
        {area && <span className="grid size-14 shrink-0 place-items-center rounded-2xl bg-brand"><AreaIcon size={28} /></span>}
        <div className="min-w-0 flex-1">
          <h1 className="text-3xl font-black tracking-tight sm:text-4xl">{cat?.name ?? (params.get('q') ? `Resultados para "${params.get('q')}"` : 'Encontre profissionais')}</h1>
          <p className="text-neutral-600">{res.data ? `${res.data.meta.total.toLocaleString('pt-BR')} profissiona${res.data.meta.total === 1 ? 'l' : 'is'}` : 'Buscando…'}{near ? ' perto de você' : mid && place && String(place.id) === mid ? ` perto de ${place.name} - ${place.uf}` : ''}</p>
        </div>
        <Link to={`/pedir${cat?.parent ? `?servico=${cat.slug}` : ''}`} className="btn-dark"><Send size={18} /> Pedir orçamento para vários</Link>
      </header>
      {cat && !cat.parent && cat.children.length > 0 && (
        <div className="-mx-3 mb-5 flex gap-2 overflow-x-auto px-3 pb-1">{cat.children.map((s) => <Link key={s.slug} to={`/servicos/${s.slug}${mid ? `?municipality_id=${mid}` : ''}`} className="chip">{s.name}</Link>)}</div>
      )}
      {cat?.council && <p className="mb-4 flex items-start gap-2 rounded-2xl bg-white p-3 text-sm shadow-[var(--shadow-fluent)]"><ShieldAlert size={18} className="mt-0.5 shrink-0" /> Serviço regulamentado: só aparecem profissionais com registro no {cat.council_label ?? cat.council} conferido pela equipe.</p>}

      <div className="grid gap-6 lg:grid-cols-[280px_1fr]">
        <aside className="hidden lg:block"><div className="sticky top-32 rounded-3xl bg-white p-4 shadow-[var(--shadow-fluent)]">{filters}</div></aside>
        <div>
          <button onClick={() => setFiltersOpen(true)} className="btn-ghost mb-3 border border-black/10 lg:hidden"><SlidersHorizontal size={18} /> Filtros e cidade</button>
          {filtersOpen && (
            <div role="dialog" aria-modal="true" aria-label="Filtros" className="fixed inset-0 z-[65] flex items-end bg-black/50 lg:hidden" onClick={() => setFiltersOpen(false)}>
              <div className="max-h-[85dvh] w-full overflow-y-auto rounded-t-3xl bg-white p-5 safe-bottom" onClick={(e) => e.stopPropagation()}>
                <div className="mb-3 flex items-center justify-between"><h2 className="text-lg font-black">Filtros</h2><button onClick={() => setFiltersOpen(false)} aria-label="Fechar" className="rounded-full p-1 hover:bg-black/5"><X size={20} /></button></div>
                {filters}
                <button onClick={() => setFiltersOpen(false)} className="btn-dark mt-5 w-full">Ver profissionais</button>
              </div>
            </div>
          )}
          <div className={`space-y-3 transition-opacity ${res.isFetching ? 'opacity-60' : ''}`}>
            {res.data?.data.map((p) => <ProCard key={`${p.sponsored ? 's' : 'o'}-${p.id}`} p={p} wide />)}
          </div>
          {res.data && res.data.data.length === 0 && (
            <Empty title="Ainda não achamos ninguém com esses filtros.">
              <p>Tire algum filtro, aumente a região ou <b>peça um orçamento</b>: avisamos os profissionais que atendem a sua cidade assim que eles chegarem.</p>
              <Link to={`/pedir${cat?.parent ? `?servico=${cat.slug}` : ''}`} className="btn-primary mt-4"><Send size={18} /> Pedir orçamento</Link>
            </Empty>
          )}
          {res.data && res.data.meta.last_page > 1 && (
            <nav aria-label="Páginas" className="mt-6 flex items-center justify-between">
              <button disabled={page <= 1} onClick={() => set('page', String(page - 1))} className="btn-ghost border border-black/10">Anterior</button>
              <span className="text-sm">Página {page} de {res.data.meta.last_page}</span>
              <button disabled={page >= res.data.meta.last_page} onClick={() => { const p = new URLSearchParams(params); p.set('page', String(page + 1)); setParams(p); window.scrollTo(0, 0) }} className="btn-ghost border border-black/10">Próxima</button>
            </nav>
          )}
          <p className="mt-6 flex items-center gap-1 text-xs text-neutral-500"><MapPin size={12} /> "Patrocinado" é destaque pago e sempre aparece marcado. A ordem dos demais vem de avaliações, serviços feitos e selos.</p>
        </div>
      </div>
    </div>
  )
}
