import { useEffect, useMemo, useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { AtSign, Loader2, MapPin, Search, X } from 'lucide-react'
import { api } from '@/services/api'
import { longDate, useCatalog } from '@/lib'
import { CoverageCard, Empty, EventTile, Img, SectionTitle } from '@/components/Cards'
import type { Coverage, EventCard, Paged, Partner } from '@/types'

const sel = 'min-h-11 rounded-xl border border-white/15 bg-neutral-900 px-3 text-sm font-semibold text-white'

function Pager({ page, last, onPage }: { page: number; last: number; onPage: (p: number) => void }) {
  if (last <= 1) return null
  return (
    <nav className="mt-8 flex items-center justify-center gap-3" aria-label="Páginas">
      <button disabled={page <= 1} onClick={() => onPage(page - 1)} className="btn bg-white/10 text-white disabled:opacity-30">Anterior</button>
      <span className="text-sm text-neutral-400">Página {page} de {last}</span>
      <button disabled={page >= last} onClick={() => onPage(page + 1)} className="btn bg-white/10 text-white disabled:opacity-30">Próxima</button>
    </nav>
  )
}

function useFilters() {
  const [sp, setSp] = useSearchParams()
  const set = (patch: Record<string, string | null>) => {
    const n = new URLSearchParams(sp)
    for (const [k, v] of Object.entries(patch)) { if (v) n.set(k, v); else n.delete(k) }
    if (!('pagina' in patch)) n.delete('pagina')
    setSp(n, { replace: true })
  }
  return [sp, set] as const
}

/** /coberturas e /videos */
export function CoveragesPage({ videos = false }: { videos?: boolean }) {
  const cat = useCatalog()
  const [sp, set] = useFilters()
  const q = sp.get('q') ?? '', city = sp.get('cidade') ?? '', month = sp.get('mes') ?? '', page = Number(sp.get('pagina') ?? 1)
  const [text, setText] = useState(q)
  useEffect(() => setText(q), [q])
  const params = new URLSearchParams({ ...(q && { q }), ...(city && { municipality_id: city }), ...(month && { mes: month }), ...(videos && { video: '1' }), page: String(page) })
  const res = useQuery({ queryKey: ['ev-coverages', params.toString()], queryFn: () => api<Paged<Coverage>>(`/eventos/coberturas?${params}`), placeholderData: keepPreviousData })
  const months = useMemo(() => Array.from({ length: 12 }, (_, i) => { const d = new Date(); d.setDate(1); d.setMonth(d.getMonth() - i); return { v: `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`, l: d.toLocaleDateString('pt-BR', { month: 'long', year: 'numeric' }) } }), [])
  useEffect(() => { document.title = `${videos ? 'Vídeos' : 'Coberturas'} | Eventos da Quebrada` }, [videos])

  return (
    <div className="mx-auto max-w-7xl px-4 py-8">
      <SectionTitle title={videos ? 'Vídeos das festas' : 'Coberturas'} />
      <form role="search" onSubmit={(e) => { e.preventDefault(); set({ q: text.trim() || null }) }} className="mb-6 flex flex-wrap gap-2">
        <label className="relative min-w-[220px] flex-1"><span className="sr-only">Buscar</span>
          <Search size={18} className="absolute left-3 top-3.5 text-neutral-500" />
          <input value={text} onChange={(e) => setText(e.target.value)} placeholder="Festa, lugar ou fotógrafo" className={`${sel} w-full pl-10`} />
        </label>
        <select aria-label="Cidade" value={city} onChange={(e) => set({ cidade: e.target.value || null })} className={sel}>
          <option value="">Todas as cidades</option>
          {cat?.cities.map((c) => <option key={c.id} value={c.id}>{c.name} - {c.uf}</option>)}
        </select>
        <select aria-label="Mês" value={month} onChange={(e) => set({ mes: e.target.value || null })} className={sel}>
          <option value="">Qualquer data</option>
          {months.map((m) => <option key={m.v} value={m.v}>{m.l}</option>)}
        </select>
        {(q || city || month) && <button type="button" onClick={() => { setText(''); set({ q: null, cidade: null, mes: null }) }} className="inline-flex min-h-11 items-center gap-1 rounded-xl px-3 text-sm text-neutral-300 hover:bg-white/10"><X size={16} /> Limpar</button>}
      </form>
      {res.isLoading ? <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{[0, 1, 2, 3, 4, 5].map((i) => <div key={i} className="aspect-[4/3] animate-pulse rounded-2xl bg-neutral-900" />)}</div>
        : res.isError ? <p role="alert" className="text-red-400">{(res.error as Error).message}</p>
        : !res.data?.data.length ? <Empty>Nenhuma cobertura com esses filtros.</Empty>
        : <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{res.data.data.map((c) => <CoverageCard key={c.id} c={c} />)}</div>}
      {res.data && <Pager page={page} last={res.data.meta.last_page} onPage={(p) => set({ pagina: String(p) })} />}
    </div>
  )
}

/** /agenda — próximos eventos, agrupados por dia. */
export function AgendaPage() {
  const cat = useCatalog()
  const [sp, set] = useFilters()
  const city = sp.get('cidade') ?? '', genre = sp.get('genero') ?? '', from = sp.get('de') ?? '', page = Number(sp.get('pagina') ?? 1)
  const params = new URLSearchParams({ ...(city && { municipality_id: city }), ...(genre && { genero: genre }), ...(from && { de: from }), page: String(page) })
  const res = useQuery({ queryKey: ['ev-agenda', params.toString()], queryFn: () => api<Paged<EventCard>>(`/eventos/agenda?${params}`), placeholderData: keepPreviousData })
  useEffect(() => { document.title = 'Agenda | Eventos da Quebrada' }, [])
  const groups = (res.data?.data ?? []).reduce<{ key: string; items: EventCard[] }[]>((acc, e) => {
    const k = longDate(e.starts_at)
    const last = acc[acc.length - 1]
    if (last?.key === k) last.items.push(e); else acc.push({ key: k, items: [e] })
    return acc
  }, [])

  return (
    <div className="mx-auto max-w-5xl px-4 py-8">
      <SectionTitle title="Agenda" />
      <div className="mb-6 flex flex-wrap gap-2">
        <select aria-label="Cidade" value={city} onChange={(e) => set({ cidade: e.target.value || null })} className={sel}>
          <option value="">Todas as cidades</option>
          {cat?.cities.map((c) => <option key={c.id} value={c.id}>{c.name} - {c.uf}</option>)}
        </select>
        <select aria-label="Estilo" value={genre} onChange={(e) => set({ genero: e.target.value || null })} className={sel}>
          <option value="">Todos os estilos</option>
          {cat && Object.entries(cat.genres).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
        </select>
        <label className="flex items-center gap-2 text-sm text-neutral-400">A partir de <input type="date" value={from} onChange={(e) => set({ de: e.target.value || null })} className={`${sel} [color-scheme:dark]`} /></label>
      </div>
      {res.isLoading ? <Loader2 className="animate-spin text-brand" /> : !groups.length ? <Empty>Nenhum evento com esses filtros. <Link to="/painel" className="font-bold text-brand underline">Produtor? Divulgue o seu.</Link></Empty> : (
        <div className="space-y-8">{groups.map((g) => (
          <section key={g.key}>
            <h2 className="sticky top-[108px] z-10 mb-3 bg-[#0B0B0B]/95 py-2 text-lg font-black capitalize text-brand backdrop-blur">{g.key}</h2>
            <div className="grid gap-3 sm:grid-cols-2">{g.items.map((e) => <EventTile key={e.id} e={e} wide />)}</div>
          </section>
        ))}</div>
      )}
      {res.data && <Pager page={page} last={res.data.meta.last_page} onPage={(p) => set({ pagina: String(p) })} />}
    </div>
  )
}

/** /parceiro/:slug — perfil do fotógrafo ou produtor. */
export function PartnerPage() {
  const { slug = '' } = useParams()
  const q = useQuery({ queryKey: ['ev-partner', slug], queryFn: () => api<{ data: Partner & { coverages: Coverage[]; events: EventCard[] } }>(`/eventos/parceiros/${slug}`) })
  const p = q.data?.data
  useEffect(() => { if (p) document.title = `${p.name} | Eventos da Quebrada` }, [p])
  if (q.isLoading) return <div className="p-10"><Loader2 className="animate-spin text-brand" /></div>
  if (!p) return <div className="mx-auto max-w-3xl px-4 py-16"><Empty>Perfil não encontrado.</Empty></div>
  return (
    <div className="mx-auto max-w-7xl px-4 py-8">
      <header className="mb-10 flex flex-wrap items-center gap-5">
        {p.avatar ? <Img p={p.avatar} sizes="128px" className="size-28 rounded-full object-cover ring-4 ring-brand" /> : <span className="grid size-28 place-items-center rounded-full bg-brand text-4xl font-black text-ink">{p.name[0]}</span>}
        <div className="min-w-0 flex-1">
          <p className="text-xs font-bold uppercase tracking-widest text-brand">{p.kind_label}</p>
          <h1 className="text-4xl font-black tracking-tight text-white">{p.name}</h1>
          <p className="mt-1 flex flex-wrap gap-x-4 text-sm text-neutral-400">{p.city && <span><MapPin size={14} className="mr-1 inline" />{p.city}</span>}{p.instagram && <a href={`https://instagram.com/${p.instagram}`} target="_blank" rel="noopener noreferrer nofollow" className="font-semibold text-brand hover:underline"><AtSign size={14} className="mr-0.5 inline" />{p.instagram}</a>}</p>
          {p.bio && <p className="mt-2 max-w-2xl text-neutral-300">{p.bio}</p>}
        </div>
      </header>
      {p.events.length > 0 && <section className="mb-12"><SectionTitle title="Próximos eventos" /><div className="grid gap-3 sm:grid-cols-2">{p.events.map((e) => <EventTile key={e.id} e={e} wide />)}</div></section>}
      <section><SectionTitle title="Coberturas" />{!p.coverages.length ? <Empty>Nenhuma cobertura publicada ainda.</Empty> : <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{p.coverages.map((c) => <CoverageCard key={c.id} c={c} />)}</div>}</section>
    </div>
  )
}
