import { useEffect, useMemo, useRef, useState } from 'react'
import { useSearchParams } from 'react-router'
import maplibregl, { type GeoJSONSource, type Map as MlMap } from 'maplibre-gl'
import 'maplibre-gl/dist/maplibre-gl.css'
import { Accessibility, X } from 'lucide-react'
import { DemoBadge, FreshnessBadge } from '@/components/Badges'
import { useNow } from '@/hooks/useNow'
import type { LineDetail, LiveVehicle, Occurrence } from '@/types/api'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { STATUS_COLOR } from '@/modules/occurrences/categories'
import { useOccurrenceStream } from '@/modules/occurrences/useOccurrenceStream'
import { classifyFreshness, FRESHNESS_COLOR, timeAgo } from './freshness'
import { DF_CENTER, LABEL_FONT, mapStyle } from './mapStyle'
import { routeBounds, routeFeatures, stopFeatures } from './route'
import { useLiveVehicles } from './useLiveVehicles'
import { FilterBar, useCompanyName, type FleetFilter } from '@/modules/fleet/FilterBar'
import { OnboardButton } from '@/modules/fleet/OnboardButton'
import { OccupancyBar } from '@/modules/fleet/VehiclesCatalogPage'

export function LiveMapPage() {
  const [params] = useSearchParams()
  const lineId = params.get('linha') ? Number(params.get('linha')) : undefined
  const container = useRef<HTMLDivElement>(null)
  const map = useRef<MlMap | null>(null)
  const [ready, setReady] = useState(false)
  const [selectedId, setSelectedId] = useState<number | null>(null)
  const { vehicles: allVehicles, realtime, error } = useLiveVehicles(lineId)
  const [filter, setFilter] = useState<FleetFilter>({ companyId: '', destination: '' })
  const companyName = useCompanyName(filter.companyId)
  const vehicles = useMemo(
    () => allVehicles.filter((v) => (!companyName || v.company_name === companyName) && (!filter.destination || v.destination === filter.destination)),
    [allVehicles, companyName, filter.destination],
  )
  useEffect(() => {
    const id = Number(params.get('onibus'))
    if (id) setSelectedId(id)
  }, [params])
  const now = useNow(5000)

  // Inicializa o mapa uma vez
  useEffect(() => {
    if (!container.current || map.current) return
    const m = new maplibregl.Map({ container: container.current, style: mapStyle(), center: DF_CENTER, zoom: 11, attributionControl: { compact: true } })
    m.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right')
    m.addControl(new maplibregl.GeolocateControl({ positionOptions: { enableHighAccuracy: true }, trackUserLocation: false }), 'top-right')

    m.on('load', () => {
      // Trajeto e paradas da linha aberta (?linha=), por baixo dos ônibus
      m.addSource('line-route', { type: 'geojson', data: { type: 'FeatureCollection', features: [] } })
      m.addLayer({ id: 'line-route-border', type: 'line', source: 'line-route', layout: { 'line-cap': 'round', 'line-join': 'round' }, paint: { 'line-color': '#171717', 'line-width': 8 } })
      m.addLayer({ id: 'line-route', type: 'line', source: 'line-route', layout: { 'line-cap': 'round', 'line-join': 'round' }, paint: { 'line-color': '#FFD500', 'line-width': 4 } })
      m.addSource('line-stops', { type: 'geojson', data: { type: 'FeatureCollection', features: [] } })
      m.addLayer({ id: 'line-stops', type: 'circle', source: 'line-stops', paint: { 'circle-color': '#FFFFFF', 'circle-radius': 6, 'circle-stroke-width': 3, 'circle-stroke-color': '#171717' } })
      m.on('click', 'line-stops', (e) => {
        // Ônibus em cima do ponto: o toque é do ônibus
        if (m.queryRenderedFeatures(e.point, { layers: ['vehicle', 'clusters'] }).length) return
        const name = e.features?.[0]?.properties?.name
        if (name) new maplibregl.Popup({ closeButton: true }).setLngLat(e.lngLat).setText(`Parada: ${name}`).addTo(m)
      })

      // Agrupamento de marcadores para suportar muitos veículos simultâneos
      m.addSource('vehicles', { type: 'geojson', data: { type: 'FeatureCollection', features: [] }, cluster: true, clusterRadius: 40, clusterMaxZoom: 13 })
      m.addLayer({
        id: 'clusters', type: 'circle', source: 'vehicles', filter: ['has', 'point_count'],
        paint: { 'circle-color': '#171717', 'circle-radius': ['step', ['get', 'point_count'], 16, 10, 22, 50, 28], 'circle-stroke-width': 3, 'circle-stroke-color': '#FFD500' },
      })
      m.addLayer({
        id: 'cluster-count', type: 'symbol', source: 'vehicles', filter: ['has', 'point_count'],
        layout: { 'text-field': ['get', 'point_count_abbreviated'], 'text-font': LABEL_FONT, 'text-size': 13 },
        paint: { 'text-color': '#FFFFFF' },
      })
      m.addLayer({
        id: 'vehicle', type: 'circle', source: 'vehicles', filter: ['!', ['has', 'point_count']],
        paint: { 'circle-color': ['get', 'color'], 'circle-radius': 14, 'circle-stroke-width': 3, 'circle-stroke-color': '#FFD500' },
      })
      m.addLayer({
        id: 'vehicle-label', type: 'symbol', source: 'vehicles', filter: ['!', ['has', 'point_count']],
        layout: { 'text-field': ['get', 'line_code'], 'text-font': LABEL_FONT, 'text-size': 10, 'text-allow-overlap': true },
        paint: { 'text-color': '#FFFFFF' },
      })

      // Ocorrências na via (oficiais em vermelho, colaborativas em laranja)
      m.addSource('occurrences', { type: 'geojson', data: { type: 'FeatureCollection', features: [] } })
      m.addLayer({ id: 'occurrences', type: 'circle', source: 'occurrences', paint: { 'circle-radius': 11, 'circle-color': ['get', 'color'], 'circle-stroke-color': '#FFFFFF', 'circle-stroke-width': 2 } })
      m.addLayer({
        id: 'occurrences-icon', type: 'symbol', source: 'occurrences',
        layout: { 'text-field': '!', 'text-font': LABEL_FONT, 'text-size': 14, 'text-allow-overlap': true },
        paint: { 'text-color': '#FFFFFF' },
      })
      m.on('click', 'occurrences', (e) => {
        const p = e.features?.[0]?.properties
        if (!p) return
        new maplibregl.Popup({ closeButton: true })
          .setLngLat(e.lngLat)
          .setText(`${p.label} — ${p.source}`)
          .addTo(m)
      })

      m.on('click', 'vehicle', (e) => setSelectedId(Number(e.features?.[0]?.properties?.vehicle_id)))
      m.on('click', 'clusters', async (e) => {
        const f = e.features?.[0]
        if (!f) return
        const zoom = await (m.getSource('vehicles') as GeoJSONSource).getClusterExpansionZoom(f.properties.cluster_id)
        m.easeTo({ center: (f.geometry as GeoJSON.Point).coordinates as [number, number], zoom })
      })
      for (const layer of ['vehicle', 'clusters', 'line-stops']) {
        m.on('mouseenter', layer, () => (m.getCanvas().style.cursor = 'pointer'))
        m.on('mouseleave', layer, () => (m.getCanvas().style.cursor = ''))
      }
      setReady(true)
    })
    map.current = m
    return () => {
      m.remove()
      map.current = null
    }
  }, [])

  // Atualiza os veículos no mapa; frescor recalculado com o relógio local
  useEffect(() => {
    if (!ready || !map.current) return
    const features = vehicles.map((v) => {
      const freshness = classifyFreshness(v.recorded_at, v.offline_replay, now)
      return {
        type: 'Feature' as const,
        geometry: { type: 'Point' as const, coordinates: [v.lng, v.lat] },
        properties: { vehicle_id: v.vehicle_id, line_code: v.line_code, color: FRESHNESS_COLOR[freshness] },
      }
    })
    ;(map.current.getSource('vehicles') as GeoJSONSource | undefined)?.setData({ type: 'FeatureCollection', features })
  }, [vehicles, ready, now])

  // Ocorrências ativas
  const occurrences = useQuery({ queryKey: ['occurrences'], queryFn: () => api<{ data: Occurrence[] }>('/occurrences'), refetchInterval: 60_000 })
  useOccurrenceStream([['occurrences']])
  useEffect(() => {
    if (!ready || !map.current || !occurrences.data) return
    ;(map.current.getSource('occurrences') as GeoJSONSource | undefined)?.setData({
      type: 'FeatureCollection',
      features: occurrences.data.data.map((o) => ({
        type: 'Feature' as const,
        geometry: { type: 'Point' as const, coordinates: [o.lng, o.lat] },
        properties: { label: o.category_label, source: o.source_label, color: STATUS_COLOR[o.status] ?? '#D97706' },
      })),
    })
  }, [occurrences.data, ready])

  // Trajeto da linha aberta
  const line = useQuery({ queryKey: ['line', String(lineId)], enabled: !!lineId, queryFn: () => api<{ data: LineDetail }>(`/lines/${lineId}`) })
  const variants = lineId ? line.data?.data.variants : undefined
  const fitted = useRef<number | null>(null)
  useEffect(() => {
    const m = map.current
    if (!ready || !m) return
    const list = variants ?? []
    ;(m.getSource('line-route') as GeoJSONSource | undefined)?.setData({ type: 'FeatureCollection', features: routeFeatures(list) })
    ;(m.getSource('line-stops') as GeoJSONSource | undefined)?.setData({ type: 'FeatureCollection', features: stopFeatures(list) })
    const bounds = routeBounds(list)
    if (bounds && lineId && fitted.current !== lineId) {
      fitted.current = lineId
      m.fitBounds(bounds, { padding: { top: 140, bottom: 90, left: 50, right: 50 }, maxZoom: 15, duration: 0 })
    }
  }, [variants, ready, lineId])

  const selected = useMemo(() => vehicles.find((v) => v.vehicle_id === selectedId) ?? null, [vehicles, selectedId])

  return (
    <div className="relative h-[calc(100dvh-4.5rem)]">
      <div ref={container} className="h-full w-full" role="application" aria-label="Mapa de ônibus em tempo real" />

      <FilterBar value={filter} onChange={setFilter} className="absolute inset-x-3 top-3 z-10 pr-12" />

      <div className="surface absolute left-3 top-[4.25rem] px-3 py-2 text-xs">
        {lineId && line.data && <p className="font-semibold">Linha {line.data.data.code} {line.data.data.is_demo && <DemoBadge />}</p>}
        <p className="font-semibold">{vehicles.length} ônibus no mapa</p>
        {variants?.some((v) => v.route && v.route_source === 'tracking') && <p className="text-neutral-500">Trajeto feito pelo rastreio dos ônibus</p>}
        {lineId && line.data && routeFeatures(variants ?? []).length === 0 && <p className="text-neutral-500">Trajeto ainda não cadastrado</p>}
        <p className="text-neutral-500">{realtime ? 'Atualização em tempo real' : 'Atualizando a cada 10 s'}</p>
        {error && <p className="text-alert">Falha ao carregar posições</p>}
      </div>

      <Legend />

      {selected && <VehicleSheet v={selected} now={now} onClose={() => setSelectedId(null)} />}
    </div>
  )
}

function Legend() {
  const items: Array<[string, string]> = [
    [FRESHNESS_COLOR.live, 'Ao vivo (até 30 s)'],
    [FRESHNESS_COLOR.delayed, 'Atrasada (até 2 min)'],
    [FRESHNESS_COLOR.stale, 'Desatualizada'],
  ]
  return (
    <ul className="surface absolute bottom-3 left-3 space-y-1 px-3 py-2 text-xs" aria-label="Legenda">
      {items.map(([color, label]) => (
        <li key={label} className="flex items-center gap-2">
          <span className="size-3 rounded-full" style={{ background: color }} /> {label}
        </li>
      ))}
    </ul>
  )
}

function VehicleSheet({ v, now, onClose }: { v: LiveVehicle; now: Date; onClose: () => void }) {
  const freshness = classifyFreshness(v.recorded_at, v.offline_replay, now)
  return (
    <section aria-label={`Ônibus ${v.vehicle_prefix}`} className="surface absolute inset-x-3 bottom-3 z-10 p-4">
      <button onClick={onClose} className="btn-ghost absolute right-2 top-2 min-h-10 px-2" aria-label="Fechar">
        <X size={18} />
      </button>
      <div className="flex flex-wrap items-center gap-2">
        <span className="rounded-lg bg-ink px-2 py-1 text-sm font-bold text-brand">{v.line_code}</span>
        <FreshnessBadge value={freshness} />
        {v.is_demo && <DemoBadge />}
      </div>
      <h2 className="mt-2 text-lg font-bold leading-tight">
        {v.origin} → {v.destination}
      </h2>
      <p className="text-sm text-neutral-500">{v.line_name}</p>
      <dl className="mt-3 grid grid-cols-2 gap-2 text-sm">
        <div><dt className="text-neutral-500">Empresa</dt><dd className="font-medium">{v.company_name}</dd></div>
        <div><dt className="text-neutral-500">Prefixo</dt><dd className="font-medium">{v.vehicle_prefix}</dd></div>
        <div><dt className="text-neutral-500">Última atualização</dt><dd className="font-medium">{timeAgo(v.recorded_at, now)}</dd></div>
        <div>
          <dt className="text-neutral-500">Acessibilidade</dt>
          <dd className="flex items-center gap-1 font-medium">
            {v.vehicle_accessible ? <><Accessibility size={14} /> Acessível</> : 'Não informado'}
          </dd>
        </div>
      </dl>
      {v.onboard && <OccupancyBar info={v.onboard} />}
      <OnboardButton vehicleId={v.vehicle_id} prefix={v.vehicle_prefix} />
      <p className="mt-2 text-[11px] text-neutral-500">
        "A bordo" conta só usuários do app que tocaram em "Estou neste ônibus" — não é a lotação real. Para a previsão de chegada, abra a linha e toque em "Estou aqui" no seu ponto.
      </p>
    </section>
  )
}
