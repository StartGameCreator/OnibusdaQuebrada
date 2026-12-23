import { useEffect, useRef, useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import maplibregl, { type GeoJSONSource, type Map as MlMap } from 'maplibre-gl'
import 'maplibre-gl/dist/maplibre-gl.css'
import { Eraser, Undo2 } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { ErrorState, Loading } from '@/components/States'
import type { LineDetail } from '@/types/api'
import { DF_CENTER, mapStyle } from '@/modules/maps/mapStyle'
import { boundsOf, stopFeatures, type LngLat } from '@/modules/maps/route'

type Variant = Omit<LineDetail['variants'][number], 'next_departures' | 'schedules' | 'stops'> & {
  stops: Array<{ id: number; name: string; lat: number; lng: number }>; route_trips: number | null; route_updated_at: string | null
}
interface Generated { status: 'updated' | 'unchanged' | 'protected' | 'not_enough'; trips: number; needed: number }

/** Ida e volta de uma linha, com o trajeto desenhado no mapa. Fica dentro de cada linha do painel. */
export function LineVariantsEditor({ line }: { line: { id: number; validation_status: string } }) {
  const [open, setOpen] = useState(false)
  return (
    <details className="w-full" onToggle={(e) => setOpen(e.currentTarget.open)}>
      <summary className="cursor-pointer text-sm font-semibold">Sentidos e trajeto</summary>
      {open && <Variants line={line} />}
    </details>
  )
}

function Variants({ line }: { line: { id: number; validation_status: string } }) {
  const q = useQuery({ queryKey: ['admin', 'line', line.id], queryFn: () => api<{ data: { variants: Variant[] } }>(`/admin/lines/${line.id}`) })
  const [selected, setSelected] = useState<number | 'new' | null>(null)

  if (q.isLoading) return <Loading />
  if (q.error || !q.data) return <ErrorState error={q.error} />
  const variants = q.data.data.variants
  const current = selected === 'new' ? null : (variants.find((v) => v.id === selected) ?? variants[0] ?? null)

  return (
    <div className="mt-3 space-y-3">
      <div role="tablist" aria-label="Sentidos da linha" className="flex flex-wrap gap-1">
        {variants.map((v) => (
          <button key={v.id} role="tab" aria-selected={current?.id === v.id} onClick={() => setSelected(v.id)} className={`btn min-h-10 px-3 text-sm ${current?.id === v.id ? 'bg-brand text-ink' : 'bg-black/5 dark:bg-white/10'}`}>
            {v.direction_label}: {v.headsign || v.destination}
          </button>
        ))}
        <button role="tab" aria-selected={!current} onClick={() => setSelected('new')} className={`btn min-h-10 px-3 text-sm ${!current ? 'bg-brand text-ink' : 'bg-black/5 dark:bg-white/10'}`}>Novo sentido</button>
      </div>
      <VariantForm
        key={current ? `${current.id}-${current.route_updated_at}` : 'new'} lineId={line.id} variant={current} validated={line.validation_status === 'validated'}
        nextDirection={variants.some((v) => v.direction === 0) ? 1 : 0} onSaved={setSelected}
      />
    </div>
  )
}

function VariantForm({ lineId, variant, validated, nextDirection, onSaved }: {
  lineId: number; variant: Variant | null; validated: boolean; nextDirection: number; onSaved: (id: number) => void
}) {
  const qc = useQueryClient()
  const [form, setForm] = useState({
    direction: variant?.direction ?? nextDirection, origin: variant?.origin ?? '', destination: variant?.destination ?? '',
    headsign: variant?.headsign ?? '', itinerary_text: variant?.itinerary_text ?? '',
  })
  const [route, setRoute] = useState<LngLat[]>(variant?.route?.coordinates ?? [])
  const [routeChanged, setRouteChanged] = useState(false)
  const changeRoute = (next: (r: LngLat[]) => LngLat[]) => { setRoute(next); setRouteChanged(true) }

  const save = useMutation({
    mutationFn: () => {
      const { direction, ...text } = form
      return api<{ data: { id: number } }>(variant ? `/admin/variants/${variant.id}` : `/admin/lines/${lineId}/variants`, {
        method: variant ? 'PUT' : 'POST',
        body: {
          ...text, headsign: form.headsign || null, itinerary_text: form.itinerary_text || null,
          ...(variant ? {} : { direction }),
          ...(routeChanged ? { route_geojson: route.length ? { type: 'LineString', coordinates: route } : null } : {}),
        },
      })
    },
    onSuccess: async (res) => {
      setRouteChanged(false)
      await Promise.all([qc.invalidateQueries({ queryKey: ['line', String(lineId)] }), qc.invalidateQueries({ queryKey: ['admin', 'line', lineId] }), qc.invalidateQueries({ queryKey: ['admin', 'lines'] })])
      onSaved(res.data.id)
    },
  })
  const generate = useMutation({
    mutationFn: () => api<{ data: Generated }>(`/admin/variants/${variant!.id}/route`, { method: 'POST' }),
    onSuccess: (res) => { if (res.data.status === 'updated') return qc.invalidateQueries({ queryKey: ['admin', 'line', lineId] }) },
  })
  const submit = (e: FormEvent) => { e.preventDefault(); save.mutate() }

  return (
    <form onSubmit={submit} className="grid gap-3 sm:grid-cols-2">
      {!variant && (
        <label className="sm:col-span-2"><span className="label">Sentido</span>
          <select className="field" value={form.direction} onChange={(e) => setForm({ ...form, direction: Number(e.target.value) })}>
            <option value={0}>Ida</option><option value={1}>Volta</option>
          </select>
        </label>
      )}
      <label><span className="label">Sai de</span><input className="field" required value={form.origin} onChange={(e) => setForm({ ...form, origin: e.target.value })} /></label>
      <label><span className="label">Vai para</span><input className="field" required value={form.destination} onChange={(e) => setForm({ ...form, destination: e.target.value })} /></label>
      <label className="sm:col-span-2"><span className="label">Letreiro (opcional)</span><input className="field" value={form.headsign} onChange={(e) => setForm({ ...form, headsign: e.target.value })} /></label>
      <label className="sm:col-span-2"><span className="label">Ruas por onde passa (opcional)</span><textarea className="field" rows={3} value={form.itinerary_text} onChange={(e) => setForm({ ...form, itinerary_text: e.target.value })} /></label>

      <div className="space-y-2 sm:col-span-2">
        <p className="label">Trajeto no mapa</p>
        <RouteDrawer route={route} stops={variant?.stops ?? []} onAdd={(p) => changeRoute((r) => [...r, p])} />
        <div className="flex flex-wrap items-center gap-2 text-sm">
          <button type="button" className="btn-ghost min-h-10 px-3" disabled={!route.length} onClick={() => changeRoute((r) => r.slice(0, -1))}><Undo2 size={16} /> Desfazer</button>
          <button type="button" className="btn-ghost min-h-10 px-3" disabled={!route.length} onClick={() => changeRoute(() => [])}><Eraser size={16} /> Limpar trajeto</button>
          <span className="text-neutral-500">{route.length} ponto(s)</span>
        </div>
        {variant && <RouteOrigin variant={variant} pending={generate.isPending} result={generate.data?.data} error={generate.error as ApiError | null} onGenerate={() => generate.mutate()} />}
        <p className="text-xs text-neutral-500">Para corrigir à mão, toque no mapa seguindo as ruas, na ordem em que o ônibus passa. Aproxime o mapa e marque cada curva: os pontos são ligados em linha reta. Siga a fonte oficial da linha.</p>
        {validated && routeChanged && <p className="text-xs text-delayed">Ao salvar um trajeto diferente, a linha volta para "Aguardando validação".</p>}
      </div>
      {save.error && <p role="alert" className="text-sm text-alert sm:col-span-2">{(save.error as ApiError).message}</p>}
      {save.isSuccess && !routeChanged && <p role="status" className="text-sm text-live sm:col-span-2">Salvo.</p>}
      <button className="btn-primary sm:col-span-2" disabled={save.isPending || (routeChanged && route.length === 1)}>{variant ? 'Salvar sentido' : 'Cadastrar sentido'}</button>
    </form>
  )
}

function RouteOrigin({ variant, pending, result, error, onGenerate }: { variant: Variant; pending: boolean; result?: Generated; error: ApiError | null; onGenerate: () => void }) {
  const tracked = variant.route_source === 'tracking'
  return (
    <div className="space-y-2 rounded-xl bg-black/5 p-3 text-sm dark:bg-white/10">
      <p>
        {!variant.route && 'Sem trajeto. Ele é gerado sozinho, toda madrugada, quando pelo menos 3 viagens passam pelo mesmo caminho.'}
        {variant.route && tracked && `Gerado pelo rastreio: ${variant.route_trips} viagens${variant.route_updated_at ? `, em ${new Date(variant.route_updated_at).toLocaleDateString('pt-BR')}` : ''}.`}
        {variant.route && !tracked && 'Trajeto cadastrado pela equipe ou importado. O rastreio não altera; para gerar de novo, limpe o trajeto e salve.'}
      </p>
      {(!variant.route || tracked) && <button type="button" className="btn-ghost min-h-10 px-3" disabled={pending} onClick={onGenerate}>{pending ? 'Gerando…' : 'Gerar pelo rastreio agora'}</button>}
      {result?.status === 'not_enough' && <p role="status" className="text-delayed">Ainda não dá para gerar: {result.trips} viagem(ns) aproveitável(is) nos últimos 30 dias; são precisas {result.needed} pelo mesmo caminho.</p>}
      {result?.status === 'unchanged' && <p role="status">O trajeto continua igual ao das últimas viagens.</p>}
      {error && <p role="alert" className="text-alert">{error.message}</p>}
    </div>
  )
}

function RouteDrawer({ route, stops, onAdd }: { route: LngLat[]; stops: Variant['stops']; onAdd: (p: LngLat) => void }) {
  const container = useRef<HTMLDivElement>(null)
  const map = useRef<MlMap | null>(null)
  const [ready, setReady] = useState(false)
  const add = useRef(onAdd)
  add.current = onAdd
  const initial = useRef(boundsOf([...route, ...stops.map((s): LngLat => [Number(s.lng), Number(s.lat)])]))

  useEffect(() => {
    if (!container.current || map.current) return
    const m = new maplibregl.Map({
      container: container.current, style: mapStyle(), attributionControl: { compact: true },
      ...(initial.current ? { bounds: initial.current, fitBoundsOptions: { padding: 40, maxZoom: 16 } } : { center: DF_CENTER, zoom: 11 }),
    })
    m.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right')
    m.getCanvas().style.cursor = 'crosshair'
    m.on('click', (e) => add.current([Number(e.lngLat.lng.toFixed(6)), Number(e.lngLat.lat.toFixed(6))]))
    m.on('load', () => {
      m.addSource('route', { type: 'geojson', data: { type: 'FeatureCollection', features: [] } })
      m.addLayer({ id: 'route-border', type: 'line', source: 'route', layout: { 'line-cap': 'round', 'line-join': 'round' }, paint: { 'line-color': '#171717', 'line-width': 8 } })
      m.addLayer({ id: 'route', type: 'line', source: 'route', layout: { 'line-cap': 'round', 'line-join': 'round' }, paint: { 'line-color': '#FFD500', 'line-width': 4 } })
      m.addSource('stops', { type: 'geojson', data: { type: 'FeatureCollection', features: [] } })
      m.addLayer({ id: 'stops', type: 'circle', source: 'stops', paint: { 'circle-color': '#FFFFFF', 'circle-radius': 6, 'circle-stroke-width': 3, 'circle-stroke-color': '#171717' } })
      m.addSource('ends', { type: 'geojson', data: { type: 'FeatureCollection', features: [] } })
      m.addLayer({ id: 'ends', type: 'circle', source: 'ends', paint: { 'circle-color': ['get', 'color'], 'circle-radius': 7, 'circle-stroke-width': 2, 'circle-stroke-color': '#FFFFFF' } })
      setReady(true)
    })
    map.current = m
    return () => { m.remove(); map.current = null }
  }, [])

  useEffect(() => {
    if (!ready || !map.current) return
    const set = (id: string, features: GeoJSON.Feature[]) => (map.current!.getSource(id) as GeoJSONSource).setData({ type: 'FeatureCollection', features })
    set('route', route.length > 1 ? [{ type: 'Feature', geometry: { type: 'LineString', coordinates: route }, properties: {} }] : [])
    set('stops', stopFeatures([{ direction: 0, route: null, stops }]))
    // Começo em verde, último ponto marcado em vermelho
    set('ends', route.length ? [...(route.length > 1 ? [{ p: route[route.length - 1], color: '#DC2626' }] : []), { p: route[0], color: '#16A34A' }]
      .map(({ p, color }) => ({ type: 'Feature', geometry: { type: 'Point', coordinates: p }, properties: { color } })) : [])
  }, [route, stops, ready])

  return <div ref={container} className="h-96 w-full overflow-hidden rounded-xl" role="application" aria-label="Toque no mapa para desenhar o trajeto" />
}
