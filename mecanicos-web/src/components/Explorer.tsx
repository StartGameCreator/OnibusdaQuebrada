import { lazy, Suspense, useEffect, useMemo, useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { List, LocateFixed, Map as MapIcon, Search, SlidersHorizontal, X } from 'lucide-react'
import { api, qs } from '@/services/api'
import { useCatalog, useGoogleMark, useHoods } from '@/services/catalog'
import { cityName, km, plural } from '@/services/format'
import { useNear } from '@/services/near'
import type { Card } from '@/services/types'
import { go } from '@/services/visit'
import { GoogleRating, InnerRating } from './Stars'
import { area, Cover, OpenTag, Verified, WorkshopGrid } from './WorkshopCard'
import { Empty, ErrorNote, Field, Modal, Spinner, Zap } from './Ui'

const WorkshopsMap = lazy(() => import('./WorkshopsMap').then((m) => ({ default: m.WorkshopsMap })))

const KEYS = ['q', 'categoria', 'cidade', 'bairro', 'cep', 'nota', 'nota_google', 'verificadas', 'agenda', 'abertas', 'lat', 'lng', 'raio', 'ordem'] as const
type Key = (typeof KEYS)[number]
type Page = { data: Card[]; meta: { total: number; page: number; last: number; google_limit?: number } }
const CEP = /^\d{5}-?\d{3}$/

function meters(a: { lat: number; lng: number }, w: Card): number | null {
  if (w.lat == null || w.lng == null) return null
  const r = Math.PI / 180, x = Math.sin(((w.lat - a.lat) * r) / 2) ** 2 + Math.cos(a.lat * r) * Math.cos(w.lat * r) * Math.sin(((w.lng - a.lng) * r) / 2) ** 2
  return 12742 * Math.asin(Math.sqrt(x))
}

/**
 * Busca de oficinas em mapa ou lista. Os filtros ficam no endereço, então a busca pode ser compartilhada.
 * `fixed` prende a cidade ou a especialidade da página (que vai no caminho, não no filtro).
 */
export function Explorer({ fixed = {}, start = 'lista', mapClass = 'h-[70dvh] min-h-96' }: { fixed?: { cidade?: string; categoria?: string }; start?: 'mapa' | 'lista'; mapClass?: string }) {
  const [params, setParams] = useSearchParams()
  const cat = useCatalog()
  const near = useNear()
  const [text, setText] = useState(params.get('cep') ?? params.get('q') ?? '')
  const [filters, setFilters] = useState(false)
  useEffect(() => setText(params.get('cep') ?? params.get('q') ?? ''), [params])
  const set = (v: Partial<Record<Key | 'ver', string | null>>) => {
    const n = new URLSearchParams(params); n.delete('page')
    for (const [k, x] of Object.entries(v)) { if (x) n.set(k, x); else n.delete(k) }
    setParams(n, { replace: true, preventScrollReset: true })
  }
  useEffect(() => { if (near.me) set({ lat: String(near.me.lat), lng: String(near.me.lng) }) }, [near.me])   // eslint-disable-line react-hooks/exhaustive-deps
  const f: Record<string, string | null> = { ...Object.fromEntries(KEYS.map((k) => [k, params.get(k)])), ...fixed }
  const view = params.get('ver') === 'mapa' ? 'mapa' : params.get('ver') === 'lista' ? 'lista' : start
  const page = Number(params.get('page') ?? 1) || 1
  const [lat, lng] = [f.lat, f.lng]
  const me = useMemo(() => (lat && lng ? { lat: Number(lat), lng: Number(lng) } : null), [lat, lng])
  const byGoogle = !!f.nota_google || f.ordem === 'google'
  const list = useQuery({ queryKey: ['shops', f, page], enabled: view === 'lista' || byGoogle, queryFn: () => api<Page>(`/mecanicos/oficinas${qs({ ...f, page })}`, { auth: false }), placeholderData: keepPreviousData, gcTime: byGoogle ? 0 : undefined })
  const all = useQuery({ queryKey: ['shops-map', { ...f, raio: null, ordem: null }], enabled: view === 'mapa' && !byGoogle, queryFn: () => api<{ data: Card[]; meta: { total: number; shown: number } }>(`/mecanicos/mapa${qs({ ...f, raio: null, ordem: null })}`, { auth: false }), placeholderData: keepPreviousData })
  const cities = cat?.cities ?? []
  const hoods = useHoods(cities.find((c) => c.slug === f.cidade)?.id)
  const submit = (e: React.FormEvent) => { e.preventDefault(); const t = text.trim(); set(CEP.test(t) ? { cep: t, q: null } : { q: t || null, cep: null }) }
  const extra = [f.bairro, f.nota, f.nota_google, f.ordem, !fixed.cidade && f.cidade, !fixed.categoria && f.categoria].filter(Boolean).length
  const any = extra > 0 || ['q', 'cep', 'verificadas', 'agenda', 'abertas', 'lat'].some((k) => f[k])
  const toggle = (k: Key, label: string) => <button type="button" aria-pressed={!!f[k]} onClick={() => set({ [k]: f[k] ? null : '1' })} className={`chip ${f[k] ? 'chip-active' : ''}`}>{label}</button>
  const goPage = (n: number) => { const x = new URLSearchParams(params); x.set('page', String(n)); setParams(x); document.getElementById('resultado')?.scrollIntoView() }
  const clear = () => { near.clear(); setParams(params.get('ver') ? { ver: params.get('ver')! } : {}, { replace: true, preventScrollReset: true }); setFilters(false) }
  const q = view === 'mapa' && !byGoogle ? all : list
  const rows = q.data?.data ?? []
  const select = (label: string, k: Key, any: string, options: [string, string][]) => <Field label={label}><select value={f[k] ?? ''} onChange={(e) => set({ [k]: e.target.value || null, ...(k === 'cidade' ? { bairro: null } : {}) })} className="field"><option value="">{any}</option>{options.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></Field>
  const segment = (v: 'mapa' | 'lista', Icon: typeof List, l: string) => <button type="button" aria-pressed={view === v} onClick={() => set({ ver: v === start ? null : v })} className={`inline-flex min-h-10 items-center gap-1.5 rounded-lg px-4 text-sm font-bold ${view === v ? 'bg-ink text-paper' : 'hover:bg-black/5'}`}><Icon className="size-4" aria-hidden />{l}</button>
  return (
    <div>
      <form role="search" onSubmit={submit} className="flex max-w-2xl gap-2">
        <label className="field flex min-w-0 flex-1 items-center gap-2 py-1"><Search className="size-5 shrink-0 text-muted" aria-hidden /><input type="search" value={text} onChange={(e) => setText(e.target.value)} maxLength={80} placeholder="Oficina, serviço, bairro ou CEP" aria-label="Buscar por nome, serviço, cidade, bairro ou CEP" className="min-w-0 flex-1 bg-transparent py-1 outline-none" /></label>
        <button className="btn-dark">Buscar</button>
      </form>
      <div className="no-bar -mx-4 mt-3 flex gap-2 overflow-x-auto px-4 py-1">
        <button type="button" onClick={() => setFilters(true)} className={`chip ${extra ? 'chip-active' : ''}`}><SlidersHorizontal className="size-4" aria-hidden />Filtros{extra ? ` (${extra})` : ''}</button>
        <button type="button" aria-pressed={!!me} disabled={near.busy} onClick={() => { if (me) { near.clear(); set({ lat: null, lng: null, raio: null }) } else near.locate() }} className={`chip ${me ? 'chip-active' : ''}`}><LocateFixed className="size-4" aria-hidden />{near.busy ? 'Procurando…' : 'Perto de mim'}</button>
        {toggle('abertas', 'Aberta agora')}{toggle('agenda', 'Agenda online')}{toggle('verificadas', 'Verificada')}
        {any && <button type="button" onClick={clear} className="chip border-transparent bg-transparent underline"><X className="size-4" aria-hidden />Limpar</button>}
      </div>
      {near.error && <p role="alert" className="mt-2 text-sm font-medium text-alert">{near.error}</p>}
      <div id="resultado" className="mb-3 mt-3 flex scroll-mt-40 flex-wrap items-center justify-between gap-3">
        <p className="text-sm text-muted" aria-live="polite">{q.data && plural(q.data.meta.total, 'oficina', 'oficinas')}{me && view === 'lista' && ` em até ${f.raio ?? 30} km de você`}{byGoogle && list.data?.meta.google_limit && ` (consultamos a nota no Google de até ${list.data.meta.google_limit} oficinas por busca)`}</p>
        <div role="group" aria-label="Ver como" className="flex rounded-xl bg-white p-1 ring-1 ring-black/5">{segment('mapa', MapIcon, 'Mapa')}{segment('lista', List, 'Lista')}</div>
      </div>
      {q.error ? <ErrorNote error={q.error} /> : q.isLoading ? <Spinner /> : view === 'mapa' ? <MapPane rows={rows} me={me} className={mapClass} />
        : !rows.length ? <Empty title="Nenhuma oficina com esses filtros">{me ? 'Aumente a distância nos filtros ou tire a localização.' : 'Tente outro serviço, outro bairro ou tire um filtro.'} Conhece uma oficina boa? <Link to="/cadastrar" className="font-bold underline">Chame o dono para se cadastrar</Link>.</Empty>
          : <WorkshopGrid list={rows} />}
      {view === 'lista' && list.data && list.data.meta.last > 1 && <nav aria-label="Páginas" className="mt-8 flex items-center justify-center gap-3"><button type="button" disabled={page <= 1} onClick={() => goPage(page - 1)} className="btn-line btn-sm">Anterior</button><span className="text-sm">{page} de {list.data.meta.last}</span><button type="button" disabled={page >= list.data.meta.last} onClick={() => goPage(page + 1)} className="btn-line btn-sm">Próxima</button></nav>}

      <Modal open={filters} onClose={() => setFilters(false)} title="Filtros">
        <div className="space-y-4">
          {!fixed.categoria && select('Especialidade', 'categoria', 'Todas', (cat?.categories ?? []).map((c) => [c.slug, c.name]))}
          {!fixed.cidade && select('Cidade', 'cidade', 'Todas', cities.map((c) => [c.slug, cityName(c)]))}
          {f.cidade && select('Bairro', 'bairro', 'Todos', hoods.map((h) => [h, h]))}
          <div className="grid grid-cols-2 gap-3">
            {select('Nota no Da Quebrada', 'nota', 'Qualquer', [['3', '3 ou mais'], ['4', '4 ou mais'], ['4.5', '4,5 ou mais']])}
            {cat?.google.ratings && select('Nota no Google', 'nota_google', 'Qualquer', [['3', '3 ou mais'], ['4', '4 ou mais'], ['4.5', '4,5 ou mais']])}
            {me && select('Distância', 'raio', 'Até 30 km', [['5', 'Até 5 km'], ['10', 'Até 10 km'], ['20', 'Até 20 km'], ['50', 'Até 50 km'], ['100', 'Até 100 km']])}
          </div>
          {select('Ordenar por', 'ordem', me ? 'Mais perto' : 'Recomendadas', [...(me ? [['perto', 'Mais perto'] as [string, string]] : []), ['nota', 'Melhor avaliadas'], ...(cat?.google.ratings ? [['google', 'Melhor nota no Google'] as [string, string]] : []), ['popular', 'Mais procuradas'], ['recentes', 'Mais recentes']])}
          <div className="flex gap-2 pt-1"><button type="button" onClick={() => setFilters(false)} className="btn-dark flex-1">Ver oficinas</button><button type="button" onClick={clear} className="btn-line">Limpar</button></div>
        </div>
      </Modal>
    </div>
  )
}

function MapPane({ rows, me, className }: { rows: Card[]; me: { lat: number; lng: number } | null; className: string }) {
  const [slug, setSlug] = useState<string | null>(null)
  const dots = useMemo(() => rows.filter((w) => w.lat != null && w.lng != null).map((w) => ({ slug: w.slug, name: w.name, lat: w.lat!, lng: w.lng! })), [rows])
  const w = rows.find((x) => x.slug === slug)
  return (
    <div className={`relative overflow-hidden rounded-2xl bg-line/50 ${className}`}>
      <Suspense fallback={<Spinner label="Abrindo o mapa…" />}><WorkshopsMap dots={dots} selected={slug} me={me} onSelect={setSlug} cooperative label="Mapa das oficinas. Para navegar pelo teclado, use a lista." /></Suspense>
      {!dots.length && <p className="absolute inset-x-4 top-4 mx-auto max-w-sm rounded-xl bg-paper p-3 text-center text-sm font-semibold shadow-lg">Nenhuma oficina no mapa com esses filtros.</p>}
      {w && <MarkerCard key={w.slug} w={w} km={me ? meters(me, w) : null} onClose={() => setSlug(null)} />}
    </div>
  )
}

/** Cartão do marcador: tudo para decidir sem sair do mapa. */
function MarkerCard({ w, km: far, onClose }: { w: Card; km: number | null; onClose: () => void }) {
  const live = useGoogleMark(w.slug, w.has_google && !w.google)
  return (
    <article aria-label={w.name} className="absolute inset-x-3 bottom-8 z-10 flex max-h-[85%] flex-col overflow-y-auto rounded-2xl bg-paper shadow-xl sm:inset-x-auto sm:left-4 sm:w-80">
      <button type="button" onClick={onClose} aria-label="Fechar" className="absolute right-2 top-2 z-10 grid size-10 place-items-center rounded-full bg-ink/75 text-paper"><X className="size-5" /></button>
      <Cover src={w.cover} icon={w.category?.icon} alt={w.name} className="h-32 w-full shrink-0" />
      <div className="space-y-1.5 p-4">
        {w.sponsored && <p className="text-xs font-bold">Patrocinado</p>}
        <h3 className="display text-xl">{w.name}</h3>
        <p className="line-clamp-2 text-sm text-muted">{w.categories.map((c) => c.name).join(' · ')}</p>
        <div className="flex flex-wrap items-center gap-x-3 gap-y-1"><InnerRating w={w} />{w.verified && <Verified />}</div>
        <GoogleRating g={w.google ?? live} />
        <p className="text-sm">{[w.address, area(w)].filter(Boolean).join(' · ')}{far != null && <b> · {km(far)}</b>}</p>
        <OpenTag open={w.open} />
        <div className="flex gap-2 pt-2">{w.has_whatsapp && <a href={go(w.slug, 'whatsapp')} target="_blank" rel="noopener" className="btn-zap btn-sm flex-1"><Zap />WhatsApp</a>}<Link to={`/oficina/${w.slug}`} className="btn-dark btn-sm flex-1">Ver oficina</Link></div>
      </div>
    </article>
  )
}
