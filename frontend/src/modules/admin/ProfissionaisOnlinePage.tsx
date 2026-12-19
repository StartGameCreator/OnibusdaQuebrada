import { useEffect, useMemo, useRef, useState } from 'react'
import { Link } from 'react-router'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import maplibregl, { type GeoJSONSource, type Map as MlMap } from 'maplibre-gl'
import 'maplibre-gl/dist/maplibre-gl.css'
import { ExternalLink, Loader2, MapPinned, RefreshCw } from 'lucide-react'
import { api } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'
import { DF_CENTER, mapStyle } from '@/modules/maps/mapStyle'
import { ECOSYSTEM } from '@/ecosystem'
import { hasRole, useAuthStore } from '@/stores/authStore'

interface Pt {
  id: number; slug: string; name: string; category: string | null; area: string | null; area_slug: string | null
  municipality: string | null; uf: string | null; ibge_code: string | null; neighborhood: string | null
  lat: number; lng: number; accuracy_m: number | null; presence: 'online' | 'busy' | 'offline'; busy_since: string | null; live_at: string | null; online_since: string | null; verified: boolean; rating: number; reviews: number
}
interface Row { name: string; count: number }
interface Stats { online_now: number; busy_now: number; verified_now: number; weak_signal: number; pros_today: number; sessions_today: number; avg_minutes_today: number; by_area: Row[]; by_uf: Row[]; by_city: Row[]; max_points: number }
interface Catalog { areas: { slug: string; name: string; children: { slug: string; name: string }[] }[]; ufs: { uf: string; name: string }[] }
interface City { id: number; name: string }

const FRESH = '#16a34a'
const BUSY = '#eab308'
const num = (n: number) => n.toLocaleString('pt-BR')
const mins = (iso: string | null) => (iso ? Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 60000)) : null)
const since = (iso: string | null) => { const m = mins(iso); return m === null ? '—' : m < 1 ? 'agora' : m < 60 ? `${m} min` : `${Math.floor(m / 60)} h ${m % 60} min` }

/**
 * Painel: mapa de quem está "Disponível agora" no Profissionais da Quebrada. Ponto ao vivo (~110 m,
 * como é gravado), cor pelo sinal (verde = posição nos últimos 3 min; laranja = sinal fraco, perto de
 * cair). Atualiza a cada 20 s. Sem contatos; a consulta fica na auditoria.
 */
export function ProfissionaisOnlinePage() {
  const [f, setF] = useState({ area: '', category: '', uf: '', municipality_id: '', q: '', verified: false })
  const [text, setText] = useState('')
  const [sel, setSel] = useState<number | null>(null)
  const qs = useMemo(() => {
    const p = new URLSearchParams()
    const c = f.category || f.area
    if (c) p.set('category', c)
    if (f.municipality_id) p.set('municipality_id', f.municipality_id)
    else if (f.uf) p.set('uf', f.uf)
    if (f.q) p.set('q', f.q)
    if (f.verified) p.set('verified', '1')
    return p.toString()
  }, [f])
  const cat = useQuery({ queryKey: ['pros-catalog'], queryFn: () => api<{ data: Catalog }>('/profissionais/catalog'), staleTime: 30 * 60_000 }).data?.data
  const cities = useQuery({ queryKey: ['geo-cities', f.uf], queryFn: () => api<{ data: City[] }>(`/geo/states/${f.uf}/municipalities`), enabled: !!f.uf, staleTime: 60 * 60_000 }).data?.data
  const q = useQuery({ queryKey: ['pros-online', qs], queryFn: () => api<{ data: { points: Pt[]; stats: Stats } }>(`/admin/profissionais/online?${qs}`), placeholderData: keepPreviousData, refetchInterval: 20_000 })
  const d = q.data?.data
  const area = cat?.areas.find((a) => a.slug === f.area)
  const site = ECOSYSTEM.profissionais.url
  const sl = 'rounded-lg border border-neutral-300 bg-white px-2 py-2 text-sm dark:border-neutral-700 dark:bg-neutral-900'

  return (
    <div className="space-y-6">
      <PageHeader title="Profissionais: online agora (mapa)" subtitle="Quem apertou “Estou disponível” e está mandando posição (verde = livre, amarelo = em atendimento). Ponto ao vivo com ~110 m de precisão; some sozinho 10 min sem sinal ou após 12 h. Sem contatos aqui; cada consulta fica na auditoria." />

      <form className="flex flex-wrap items-end gap-2" role="search" aria-label="Filtros do mapa" onSubmit={(e) => { e.preventDefault(); setF({ ...f, q: text.trim() }) }}>
        <input value={text} onChange={(e) => setText(e.target.value)} placeholder="Nome ou serviço" aria-label="Buscar" className={`${sl} w-48`} />
        <select aria-label="Área" value={f.area} onChange={(e) => setF({ ...f, area: e.target.value, category: '' })} className={sl}>
          <option value="">Todas as áreas</option>
          {cat?.areas.map((a) => <option key={a.slug} value={a.slug}>{a.name}</option>)}
        </select>
        {area && <select aria-label="Serviço" value={f.category} onChange={(e) => setF({ ...f, category: e.target.value })} className={`${sl} max-w-56`}>
          <option value="">Todos os serviços</option>
          {area.children.map((c) => <option key={c.slug} value={c.slug}>{c.name}</option>)}
        </select>}
        <select aria-label="Estado (IBGE)" value={f.uf} onChange={(e) => setF({ ...f, uf: e.target.value, municipality_id: '' })} className={sl}>
          <option value="">Brasil (todas as UFs)</option>
          {cat?.ufs.map((u) => <option key={u.uf} value={u.uf}>{u.name}</option>)}
        </select>
        {f.uf && <select aria-label="Município (IBGE)" value={f.municipality_id} onChange={(e) => setF({ ...f, municipality_id: e.target.value })} className={`${sl} max-w-56`}>
          <option value="">Todos os municípios</option>
          {cities?.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
        </select>}
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.verified} onChange={(e) => setF({ ...f, verified: e.target.checked })} /> Verificados</label>
        <button className="rounded-lg bg-neutral-900 px-3 py-2 text-sm font-semibold text-white">Filtrar</button>
        <span className="ml-auto flex items-center gap-1.5 text-xs text-neutral-500" aria-live="polite">{q.isFetching ? <Loader2 size={14} className="animate-spin" /> : <RefreshCw size={14} />} atualiza a cada 20 s</span>
      </form>

      {q.isLoading ? <Loading /> : q.isError ? <ErrorState error={q.error} /> : d && <>
        <div className="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-8">
          <Kpi label="Online agora" value={d.stats.online_now} strong />
          <Kpi label="Livres" value={d.stats.online_now - d.stats.busy_now} />
          <Kpi label="Em atendimento" value={d.stats.busy_now} />
          <Kpi label="Verificados online" value={d.stats.verified_now} />
          <Kpi label="Sinal fraco (> 3 min)" value={d.stats.weak_signal} />
          <Kpi label="Ficaram disponíveis hoje" value={d.stats.pros_today} />
          <Kpi label="Sessões hoje" value={d.stats.sessions_today} />
          <Kpi label="Tempo médio por sessão" value={d.stats.avg_minutes_today} suffix=" min" />
        </div>
        {d.stats.online_now >= d.stats.max_points && <p className="text-sm text-amber-800">Mostrando os {num(d.stats.max_points)} com sinal mais recente. Use os filtros para ver uma região.</p>}

        <div className="grid gap-4 xl:grid-cols-[1fr_340px]">
          <section className="rounded-xl bg-white p-3 ring-1 ring-black/5 dark:bg-neutral-900">
            <OnlineMap points={d.points} filterKey={qs} selected={sel} onSelect={setSel} />
            <ul className="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-neutral-700 dark:text-neutral-300" aria-label="Legenda">
              <li className="inline-flex items-center gap-1.5"><span className="size-3 rounded-full ring-2 ring-white" style={{ background: FRESH }} aria-hidden />Online e livre</li>
              <li className="inline-flex items-center gap-1.5"><span className="size-3 rounded-full ring-2 ring-white" style={{ background: BUSY }} aria-hidden />Online, em atendimento</li>
              <li className="inline-flex items-center gap-1.5"><span className="size-3 rounded-full opacity-40" style={{ background: FRESH }} aria-hidden />Apagado = sinal fraco (3–10 min, pode cair)</li>
              <li className="inline-flex items-center gap-1.5"><span className="size-3 rounded-full bg-neutral-900" aria-hidden />Vários juntos (clique para aproximar)</li>
            </ul>
          </section>
          <section className="max-h-[560px] overflow-y-auto rounded-xl bg-white p-2 ring-1 ring-black/5 dark:bg-neutral-900" aria-label="Lista de quem está online">
            <h2 className="px-2 py-1 text-sm font-bold">Online ({num(d.points.length)})</h2>
            {!d.points.length ? <p className="p-2 text-sm text-neutral-500">Ninguém disponível neste filtro agora.</p> : (
              <ul>{d.points.map((p) => {
                const weak = (mins(p.live_at) ?? 99) > 3
                return (
                  <li key={p.id}><button onClick={() => setSel(p.id)} aria-pressed={sel === p.id} className={`w-full rounded-lg p-2 text-left text-sm hover:bg-neutral-100 dark:hover:bg-neutral-800 ${sel === p.id ? 'bg-green-50 dark:bg-green-950' : ''}`}>
                    <span className="flex items-center gap-1.5 font-semibold"><span className="size-2.5 shrink-0 rounded-full" style={{ background: p.presence === 'busy' ? BUSY : FRESH, opacity: weak ? 0.45 : 1 }} aria-label={`${p.presence === 'busy' ? 'em atendimento' : 'livre'}${weak ? ', sinal fraco' : ''}`} />{p.name}{p.verified && <span className="rounded bg-blue-100 px-1 text-[10px] font-bold text-blue-800">VERIFICADO</span>}</span>
                    <span className="block text-xs text-neutral-600 dark:text-neutral-400">{p.category ?? p.area} · {[p.neighborhood, p.municipality && `${p.municipality} - ${p.uf}`].filter(Boolean).join(', ')}</span>
                    <span className="block text-xs text-neutral-500">{p.presence === 'busy' && <b className="text-amber-700">Em atendimento{p.busy_since ? ` há ${since(p.busy_since)}` : ''} · </b>}Disponível há {since(p.online_since)} · último sinal {since(p.live_at)}{p.accuracy_m ? ` · ±${p.accuracy_m} m` : ''}</span>
                  </button>
                  {sel === p.id && <div className="flex gap-3 px-2 pb-2 text-xs"><a href={`${site}/p/${p.slug}`} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 font-semibold text-blue-700 hover:underline">Ver perfil <ExternalLink size={12} /></a><Link to="/admin/profissionais" className="font-semibold text-blue-700 hover:underline">Moderação</Link>{p.ibge_code && <span className="text-neutral-500">IBGE {p.ibge_code}</span>}</div>}
                  </li>
                )
              })}</ul>
            )}
          </section>
        </div>

        <div className="grid gap-4 lg:grid-cols-3">
          <Table title="Por área" rows={d.stats.by_area} total={d.stats.online_now} />
          <Table title="Por estado" rows={d.stats.by_uf} total={d.stats.online_now} />
          <Table title="Por município (top 30)" rows={d.stats.by_city} total={d.stats.online_now} />
        </div>
        <p className="text-xs text-neutral-500">Estados e municípios pelo cadastro do IBGE (código de 7 dígitos). A posição vem do navegador do profissional enquanto o site está aberto com “Estou disponível” ligado; não há rastreio em segundo plano nem histórico de trajeto.</p>
      </>}
    </div>
  )
}

function OnlineMap({ points, filterKey, selected, onSelect }: { points: Pt[]; filterKey: string; selected: number | null; onSelect: (id: number) => void }) {
  const el = useRef<HTMLDivElement>(null)
  const map = useRef<MlMap | null>(null)
  const [ready, setReady] = useState(false)
  const fitted = useRef<string | null>(null)
  const onSel = useRef(onSelect)
  onSel.current = onSelect

  useEffect(() => {
    if (!el.current) return
    const m = new maplibregl.Map({ container: el.current, style: mapStyle(), center: DF_CENTER, zoom: 9, attributionControl: { compact: true } })
    map.current = m
    m.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right')
    m.on('load', () => {
      m.addSource('on', { type: 'geojson', data: { type: 'FeatureCollection', features: [] }, cluster: true, clusterRadius: 40, clusterMaxZoom: 15 })
      m.addLayer({ id: 'on-cluster', type: 'circle', source: 'on', filter: ['has', 'point_count'], paint: { 'circle-color': '#171717', 'circle-opacity': 0.85, 'circle-stroke-color': FRESH, 'circle-stroke-width': 3, 'circle-radius': ['step', ['get', 'point_count'], 15, 10, 20, 50, 26] } })
      m.addLayer({ id: 'on-cluster-n', type: 'symbol', source: 'on', filter: ['has', 'point_count'], layout: { 'text-field': ['get', 'point_count_abbreviated'], 'text-size': 12, 'text-font': ['Open Sans Semibold'] }, paint: { 'text-color': '#ffffff' } })
      m.addLayer({ id: 'on-pt', type: 'circle', source: 'on', filter: ['!', ['has', 'point_count']], paint: {
        'circle-color': ['case', ['get', 'busy'], BUSY, FRESH], 'circle-opacity': ['case', ['get', 'weak'], 0.45, 1], 'circle-radius': ['case', ['boolean', ['feature-state', 'sel'], false], 11, 7], 'circle-stroke-color': '#ffffff', 'circle-stroke-width': 2,
      } })
      const popup = new maplibregl.Popup({ closeButton: false, closeOnClick: false, offset: 10 })
      m.on('mousemove', 'on-pt', (e) => { const p = e.features?.[0]?.properties; if (!p) return; m.getCanvas().style.cursor = 'pointer'; popup.setLngLat(e.lngLat).setText(String(p.label)).addTo(m) })
      m.on('mouseleave', 'on-pt', () => { m.getCanvas().style.cursor = ''; popup.remove() })
      m.on('click', 'on-pt', (e) => { const id = Number(e.features?.[0]?.properties?.id); if (id) onSel.current(id) })
      m.on('click', 'on-cluster', (e) => {
        const ft = e.features?.[0]
        if (!ft) return
        void (m.getSource('on') as GeoJSONSource).getClusterExpansionZoom(Number(ft.properties?.cluster_id)).then((z) => m.easeTo({ center: (ft.geometry as GeoJSON.Point).coordinates as [number, number], zoom: z }))
      })
      m.on('mouseenter', 'on-cluster', () => { m.getCanvas().style.cursor = 'pointer' })
      m.on('mouseleave', 'on-cluster', () => { m.getCanvas().style.cursor = '' })
      setReady(true)
    })
    return () => { m.remove(); map.current = null }
  }, [])

  useEffect(() => {
    const m = map.current
    if (!m || !ready) return
    ;(m.getSource('on') as GeoJSONSource).setData({ type: 'FeatureCollection', features: points.map((p) => ({
      type: 'Feature', id: p.id,
      properties: { id: p.id, weak: (mins(p.live_at) ?? 99) > 3, busy: p.presence === 'busy', label: `${p.name} · ${p.category ?? p.area ?? ''} · ${p.presence === 'busy' ? 'em atendimento' : 'livre'} · último sinal ${since(p.live_at)}` },
      geometry: { type: 'Point', coordinates: [p.lng, p.lat] },
    })) })
    if (fitted.current !== filterKey) {
      fitted.current = filterKey
      if (points.length === 1) m.easeTo({ center: [points[0].lng, points[0].lat], zoom: 14 })
      else if (points.length > 1) {
        const b = points.reduce((acc, p) => acc.extend([p.lng, p.lat]), new maplibregl.LngLatBounds([points[0].lng, points[0].lat], [points[0].lng, points[0].lat]))
        m.fitBounds(b, { padding: 50, maxZoom: 14 })
      }
    }
  }, [points, ready, filterKey])

  useEffect(() => {
    const m = map.current
    if (!m || !ready) return
    for (const p of points) m.setFeatureState({ source: 'on', id: p.id }, { sel: p.id === selected })
    const p = points.find((x) => x.id === selected)
    if (p) m.easeTo({ center: [p.lng, p.lat], zoom: Math.max(m.getZoom(), 15) })
  }, [selected, ready, points])

  return <div ref={el} className="h-[520px] w-full overflow-hidden rounded-lg" role="application" aria-label="Mapa dos profissionais online agora" />
}

function Kpi({ label, value, suffix = '', strong = false }: { label: string; value: number; suffix?: string; strong?: boolean }) {
  return (
    <div className={`rounded-xl p-3 ring-1 ring-black/5 ${strong ? 'bg-green-50 dark:bg-green-950' : 'bg-white dark:bg-neutral-900'}`}>
      <p className="text-xs font-semibold text-neutral-500">{label}</p>
      <p className="text-2xl font-black tabular-nums">{num(value)}{suffix}</p>
    </div>
  )
}

function Table({ title, rows, total }: { title: string; rows: Row[]; total: number }) {
  return (
    <section className="rounded-xl bg-white p-3 ring-1 ring-black/5 dark:bg-neutral-900">
      <h2 className="mb-2 text-sm font-bold">{title}</h2>
      {!rows.length ? <p className="text-sm text-neutral-500">Ninguém online.</p> : (
        <table className="w-full text-sm"><tbody>
          {rows.map((r) => (
            <tr key={r.name} className="border-t border-neutral-100 dark:border-neutral-800">
              <td className="py-1.5 pr-2">{r.name}</td>
              <td className="w-28 py-1.5"><div className="flex items-center justify-end gap-2"><span className="h-1.5 rounded-full" style={{ background: FRESH, width: `${Math.max(4, Math.round((r.count / Math.max(1, total)) * 64))}px` }} aria-hidden /><span className="tabular-nums">{num(r.count)}</span></div></td>
            </tr>
          ))}
        </tbody></table>
      )}
    </section>
  )
}

/** Cartão para o Painel principal: quantos profissionais estão online agora, com atalho para o mapa. */
export function ProsOnlineWidget() {
  const me = useAuthStore((s) => s.me)
  const allowed = hasRole(me, 'moderator', 'regional_admin', 'commercial_manager', 'super_admin')
  const q = useQuery({ queryKey: ['pros-online', ''], queryFn: () => api<{ data: { points: Pt[]; stats: Stats } }>('/admin/profissionais/online'), enabled: allowed, refetchInterval: 60_000 })
  if (!allowed) return null
  const s = q.data?.data.stats
  return (
    <Link to="/admin/profissionais/online" className="flex items-center gap-3 rounded-xl bg-white p-4 ring-1 ring-black/5 hover:ring-green-600 dark:bg-neutral-900">
      <span className="grid size-11 place-items-center rounded-lg bg-green-600 text-white"><MapPinned size={22} /></span>
      <span className="flex-1">
        <span className="block text-xs font-semibold text-neutral-500">Profissionais online agora</span>
        <span className="text-2xl font-black tabular-nums">{s ? num(s.online_now) : '—'}</span>
        {s && <span className="ml-2 text-xs text-neutral-500">{num(s.pros_today)} ficaram disponíveis hoje</span>}
      </span>
      <span className="text-sm font-semibold text-green-700">Ver mapa →</span>
    </Link>
  )
}
