import { useEffect, useMemo, useRef, useState } from 'react'
import { useQuery, keepPreviousData } from '@tanstack/react-query'
import maplibregl, { type Map as MlMap } from 'maplibre-gl'
import 'maplibre-gl/dist/maplibre-gl.css'
import { Download, MapPinned } from 'lucide-react'
import { api, API_URL } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'
import { DF_CENTER, mapStyle } from '@/modules/maps/mapStyle'
import { useAuthStore } from '@/stores/authStore'

interface Point { id: number; name: string; slug: string; kind: string; segment: string | null; lat: number; lng: number }
interface CityBubble { municipality_id: number; name: string; uf: string; lat: number; lng: number; count: number }
interface Row { key?: string; uf?: string; municipality_id?: number | null; name?: string; label?: string; ibge_code?: string | null; count: number }
interface MapData {
  points: Point[]; cities: CityBubble[]
  stats: { total: number; with_point: number; city_only: number; no_location: number; hireable: number; verified: number; new_30d: number; teens: number; by_segment: Row[]; by_uf: Row[]; by_city: Row[] }
}
interface Catalog { segments: Record<string, string>; kinds: Record<string, string>; ufs: { uf: string; name: string }[] }
interface City { id: number; name: string }

/**
 * Famílias de segmentos (lista PNAB/MinC) para colorir o mapa: 31 segmentos não cabem em cores
 * distinguíveis, então cada um entra numa das 7 famílias (cor fixa por família, nunca pela posição).
 */
const FAMILIES: { key: string; label: string; color: string; segments: string[] }[] = [
  { key: 'musica', label: 'Música', color: '#257de0', segments: ['musica'] },
  { key: 'cenicas', label: 'Artes cênicas', color: '#f47230', segments: ['teatro', 'danca', 'circo', 'performance'] },
  { key: 'visuais', label: 'Artes visuais, artesanato e design', color: '#00b894', segments: ['artes_visuais', 'artesanato', 'arq_design_moda'] },
  { key: 'tradicoes', label: 'Tradições, patrimônio e memória', color: '#f2a600', segments: ['capoeira', 'festas_populares', 'cultura_alimentar', 'culturas_indigenas', 'matriz_africana', 'trad_populares', 'patrimonio_imaterial', 'patrimonio_material', 'memoria_museus'] },
  { key: 'urbanas', label: 'Culturas urbanas e periféricas', color: '#ee7fac', segments: ['hip_hop', 'cultura_urbana', 'culturas_perifericas', 'cultura_lgbtqiapn', 'cultura_def'] },
  { key: 'letras', label: 'Livro, leitura e humanidades', color: '#008a17', segments: ['livro_leitura', 'humanidades'] },
  { key: 'digital', label: 'Audiovisual, digital e games', color: '#6a4ce2', segments: ['audiovisual', 'cultura_digital', 'cultura_nerd_games'] },
]
const OTHER = { key: 'outros', label: 'Produção, técnica e outros', color: '#8a8a8a' }
const familyOf = (seg: string | null) => FAMILIES.find((f) => seg && f.segments.includes(seg)) ?? OTHER
const num = (n: number) => n.toLocaleString('pt-BR')

/** Painel: mapa dos agentes fazedores de cultura (pontos autorizados + bolhas por município). */
export function CulturaMapPage() {
  const [f, setF] = useState({ segment: '', kind: '', uf: '', municipality_id: '', hire: false, verified: false })
  const qs = useMemo(() => {
    const p = new URLSearchParams()
    for (const [k, v] of Object.entries(f)) if (v) p.set(k, v === true ? '1' : String(v))
    return p.toString()
  }, [f])
  const cat = useQuery({ queryKey: ['cul-catalog'], queryFn: () => api<{ data: Catalog }>('/cultura/catalog'), staleTime: 30 * 60_000 }).data?.data
  const cities = useQuery({ queryKey: ['geo-cities', f.uf], queryFn: () => api<{ data: City[] }>(`/geo/states/${f.uf}/municipalities`), enabled: !!f.uf, staleTime: 60 * 60_000 }).data?.data
  const q = useQuery({ queryKey: ['cul-map', qs], queryFn: () => api<{ data: MapData }>(`/admin/cultura/map?${qs}`), placeholderData: keepPreviousData })
  const [csvErr, setCsvErr] = useState('')
  const csv = async () => {
    setCsvErr('')
    const token = useAuthStore.getState().token
    const res = await fetch(`${API_URL}/admin/cultura/map.csv?${qs}`, { headers: { Accept: 'text/csv', ...(token ? { Authorization: `Bearer ${token}` } : {}) } })
    if (!res.ok) { setCsvErr('Não deu para gerar a planilha agora.'); return }
    const a = Object.assign(document.createElement('a'), { href: URL.createObjectURL(await res.blob()), download: `agentes-culturais-${new Date().toISOString().slice(0, 10)}.csv` })
    a.click()
    URL.revokeObjectURL(a.href)
  }
  const d = q.data?.data
  const sel = 'rounded-lg border border-neutral-300 bg-white px-2 py-2 text-sm dark:border-neutral-700 dark:bg-neutral-900'
  return (
    <div className="space-y-6">
      <PageHeader title="Cultura: mapa dos agentes" subtitle="Onde estão os fazedores de cultura cadastrados. Ponto só de quem autorizou (arredondado em ~1 km); os demais aparecem no centro do município (malha do IBGE). Sem contatos aqui." />

      <div className="flex flex-wrap items-end gap-2" role="group" aria-label="Filtros do mapa">
        <select aria-label="Segmento" value={f.segment} onChange={(e) => setF({ ...f, segment: e.target.value, kind: '' })} className={sel}>
          <option value="">Todos os segmentos</option>
          {cat && (Object.entries(cat.segments) as [string, string][]).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
        </select>
        <select aria-label="Atuação" value={f.kind} onChange={(e) => setF({ ...f, kind: e.target.value })} className={sel}>
          <option value="">Todas as atuações</option>
          {cat && (Object.entries(cat.kinds) as [string, string][]).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
        </select>
        <select aria-label="Estado" value={f.uf} onChange={(e) => setF({ ...f, uf: e.target.value, municipality_id: '' })} className={sel}>
          <option value="">Brasil (todas as UFs)</option>
          {cat?.ufs.map((u) => <option key={u.uf} value={u.uf}>{u.name}</option>)}
        </select>
        {f.uf && <select aria-label="Cidade" value={f.municipality_id} onChange={(e) => setF({ ...f, municipality_id: e.target.value })} className={`${sel} max-w-56`}>
          <option value="">Todas as cidades</option>
          {cities?.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
        </select>}
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.hire} onChange={(e) => setF({ ...f, hire: e.target.checked })} /> Aceita show</label>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.verified} onChange={(e) => setF({ ...f, verified: e.target.checked })} /> Verificados</label>
        <button onClick={() => void csv()} className="ml-auto inline-flex items-center gap-1.5 rounded-lg border border-neutral-300 px-3 py-2 text-sm font-semibold dark:border-neutral-700"><Download size={16} /> Planilha (CSV)</button>
      </div>
      {csvErr && <p role="alert" className="text-sm text-red-700">{csvErr}</p>}

      {q.isLoading ? <Loading /> : q.isError ? <ErrorState error={q.error} /> : d && <>
        <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
          <Kpi label="Agentes no filtro" value={d.stats.total} />
          <Kpi label="Com ponto autorizado" value={d.stats.with_point} hint={d.stats.total ? `${Math.round((d.stats.with_point / d.stats.total) * 100)}%` : undefined} />
          <Kpi label="Só pela cidade" value={d.stats.city_only} hint={d.stats.no_location ? `${num(d.stats.no_location)} sem cidade com centro` : undefined} />
          <Kpi label="Aceitam show" value={d.stats.hireable} />
          <Kpi label="Verificados" value={d.stats.verified} />
          <Kpi label="Novos em 30 dias" value={d.stats.new_30d} />
          <Kpi label="16 e 17 anos" value={d.stats.teens} />
          <Kpi label="Estados com agentes" value={d.stats.by_uf.filter((u) => u.uf !== '—').length} />
        </div>

        <section className="rounded-xl bg-white p-3 ring-1 ring-black/5 dark:bg-neutral-900">
          <AgentsMap points={d.points} cities={d.cities} />
          <ul className="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-neutral-700 dark:text-neutral-300" aria-label="Legenda">
            {[...FAMILIES, OTHER].map((x) => <li key={x.key} className="inline-flex items-center gap-1.5"><span className="size-3 rounded-full ring-2 ring-white" style={{ background: x.color }} aria-hidden />{x.label}</li>)}
            <li className="inline-flex items-center gap-1.5"><span className="size-3.5 rounded-full border-2 border-dashed border-neutral-500" aria-hidden />Município (quem não marcou ponto)</li>
          </ul>
        </section>

        <div className="grid gap-4 lg:grid-cols-3">
          <Table title="Por segmento (PNAB)" rows={d.stats.by_segment.map((r) => [r.label ?? r.key ?? '', r.count])} total={d.stats.total} onPick={(i) => setF({ ...f, segment: d.stats.by_segment[i]?.key ?? '' })} />
          <Table title="Por estado" rows={d.stats.by_uf.map((r) => [r.name ?? r.uf ?? '', r.count])} total={d.stats.total} onPick={(i) => { const uf = d.stats.by_uf[i]?.uf; if (uf && uf !== '—') setF({ ...f, uf, municipality_id: '' }) }} />
          <Table title="Por município (top 30)" rows={d.stats.by_city.map((r) => [`${r.name}${r.uf ? ` - ${r.uf}` : ''}`, r.count])} total={d.stats.total} />
        </div>
        <p className="text-xs text-neutral-500">Segmentos conforme a lista do padrão de dados da Política Nacional Aldir Blanc (MinC); cada perfil pode ter até 4 segmentos, então a soma da tabela de segmentos pode passar do total. Estados e municípios pelo cadastro do IBGE. Cada consulta e exportação fica na auditoria.</p>
      </>}
    </div>
  )
}

function Kpi({ label, value, hint }: { label: string; value: number; hint?: string }) {
  return (
    <div className="rounded-xl bg-white p-3 ring-1 ring-black/5 dark:bg-neutral-900">
      <p className="text-xs font-semibold text-neutral-500">{label}</p>
      <p className="text-2xl font-black tabular-nums">{num(value)}</p>
      {hint && <p className="text-xs text-neutral-500">{hint}</p>}
    </div>
  )
}

function Table({ title, rows, total, onPick }: { title: string; rows: [string, number][]; total: number; onPick?: (i: number) => void }) {
  return (
    <section className="rounded-xl bg-white p-3 ring-1 ring-black/5 dark:bg-neutral-900">
      <h2 className="mb-2 text-sm font-bold">{title}</h2>
      {!rows.length ? <p className="text-sm text-neutral-500">Nada neste filtro.</p> : (
        <table className="w-full text-sm">
          <tbody>
            {rows.map(([name, n], i) => (
              <tr key={`${name}-${i}`} className="border-t border-neutral-100 dark:border-neutral-800">
                <td className="py-1.5 pr-2">{onPick ? <button onClick={() => onPick(i)} className="text-left hover:underline">{name}</button> : name}</td>
                <td className="w-28 py-1.5">
                  <div className="flex items-center justify-end gap-2">
                    <span className="h-1.5 rounded-full bg-[#257de0]" style={{ width: `${Math.max(4, Math.round((n / Math.max(1, total)) * 64))}px` }} aria-hidden />
                    <span className="tabular-nums">{num(n)}</span>
                  </div>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </section>
  )
}

function AgentsMap({ points, cities }: { points: Point[]; cities: CityBubble[] }) {
  const el = useRef<HTMLDivElement>(null)
  const map = useRef<MlMap | null>(null)
  const fitted = useRef(false)
  const pts = useMemo(() => ({
    type: 'FeatureCollection' as const,
    features: points.map((p) => ({ type: 'Feature' as const, properties: { name: p.name, slug: p.slug, kind: p.kind, fam: familyOf(p.segment).label, color: familyOf(p.segment).color }, geometry: { type: 'Point' as const, coordinates: [p.lng, p.lat] } })),
  }), [points])
  const cty = useMemo(() => ({
    type: 'FeatureCollection' as const,
    features: cities.map((c) => ({ type: 'Feature' as const, properties: { name: `${c.name} - ${c.uf}`, count: c.count }, geometry: { type: 'Point' as const, coordinates: [c.lng, c.lat] } })),
  }), [cities])
  const maxCity = Math.max(2, ...cities.map((c) => c.count))

  useEffect(() => {
    if (!el.current || map.current) return
    const m = new maplibregl.Map({ container: el.current, style: mapStyle(), center: DF_CENTER, zoom: 4, attributionControl: { compact: true } })
    m.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right')
    map.current = m
    return () => { m.remove(); map.current = null }
  }, [])

  useEffect(() => {
    const m = map.current
    if (!m) return
    const apply = () => {
      const a = m.getSource('cul-cities') as maplibregl.GeoJSONSource | undefined
      const b = m.getSource('cul-pts') as maplibregl.GeoJSONSource | undefined
      if (a && b) { a.setData(cty); b.setData(pts); m.setPaintProperty('cul-cities', 'circle-radius', ['interpolate', ['linear'], ['get', 'count'], 1, 10, maxCity, 34]) } else {
        m.addSource('cul-cities', { type: 'geojson', data: cty })
        m.addLayer({ id: 'cul-cities', type: 'circle', source: 'cul-cities', paint: {
          'circle-color': '#8a8a8a', 'circle-opacity': 0.18, 'circle-stroke-color': '#5c5c5c', 'circle-stroke-width': 2,
          'circle-radius': ['interpolate', ['linear'], ['get', 'count'], 1, 10, maxCity, 34],
        } })
        m.addSource('cul-pts', { type: 'geojson', data: pts, cluster: true, clusterRadius: 44, clusterMaxZoom: 12 })
        m.addLayer({ id: 'cul-cluster', type: 'circle', source: 'cul-pts', filter: ['has', 'point_count'], paint: {
          'circle-color': '#171717', 'circle-opacity': 0.85, 'circle-stroke-color': '#ffffff', 'circle-stroke-width': 2,
          'circle-radius': ['step', ['get', 'point_count'], 14, 10, 18, 50, 24, 200, 30],
        } })
        m.addLayer({ id: 'cul-cluster-n', type: 'symbol', source: 'cul-pts', filter: ['has', 'point_count'], layout: { 'text-field': ['get', 'point_count_abbreviated'], 'text-size': 12, 'text-font': ['Open Sans Semibold'] }, paint: { 'text-color': '#ffffff' } })
        m.addLayer({ id: 'cul-pt', type: 'circle', source: 'cul-pts', filter: ['!', ['has', 'point_count']], paint: {
          'circle-color': ['get', 'color'], 'circle-radius': 7, 'circle-stroke-color': '#ffffff', 'circle-stroke-width': 2,
        } })
        const popup = new maplibregl.Popup({ closeButton: false, closeOnClick: false, offset: 10 })
        const hover = (layer: string, text: (p: Record<string, unknown>) => string) => {
          m.on('mousemove', layer, (e) => {
            const f = e.features?.[0]
            if (!f) return
            m.getCanvas().style.cursor = 'pointer'
            popup.setLngLat(e.lngLat).setText(text(f.properties ?? {})).addTo(m)
          })
          m.on('mouseleave', layer, () => { m.getCanvas().style.cursor = ''; popup.remove() })
        }
        hover('cul-pt', (p) => `${p.name} · ${p.kind} · ${p.fam}`)
        hover('cul-cities', (p) => `${p.name}: ${num(Number(p.count))} agente(s) sem ponto marcado`)
        hover('cul-cluster', (p) => `${num(Number(p.point_count))} agentes aqui. Clique para aproximar.`)
        m.on('click', 'cul-cluster', (e) => {
          const f = e.features?.[0]
          if (!f) return
          const src = m.getSource('cul-pts') as maplibregl.GeoJSONSource
          void src.getClusterExpansionZoom(Number(f.properties?.cluster_id)).then((z) => m.easeTo({ center: (f.geometry as GeoJSON.Point).coordinates as [number, number], zoom: z }))
        })
      }
      // Enquadra os dados na primeira carga e a cada troca de filtro
      const all = [...points.map((p) => [p.lng, p.lat]), ...cities.map((c) => [c.lng, c.lat])] as [number, number][]
      if (all.length) {
        const bounds = all.reduce((bb, c) => bb.extend(c), new maplibregl.LngLatBounds(all[0], all[0]))
        m.fitBounds(bounds, { padding: 48, maxZoom: 12, duration: fitted.current ? 600 : 0 })
        fitted.current = true
      }
    }
    if (m.isStyleLoaded()) apply()
    else m.once('load', apply)
  }, [pts, cty, maxCity, points, cities])

  return (
    <div className="relative">
      <div ref={el} className="h-[28rem] w-full overflow-hidden rounded-xl" role="application" aria-label="Mapa dos agentes culturais" />
      {!points.length && !cities.length && <p className="absolute inset-x-0 top-4 mx-auto flex w-fit items-center gap-2 rounded-lg bg-white/90 px-3 py-2 text-sm shadow dark:bg-neutral-900/90"><MapPinned size={16} /> Nenhum agente com localização neste filtro.</p>}
    </div>
  )
}
