import { useEffect, useRef, useState } from 'react'
import maplibregl, { type GeoJSONSource, type Map as MlMap } from 'maplibre-gl'
import 'maplibre-gl/dist/maplibre-gl.css'
import { DF_CENTER, LABEL_FONT, mapStyle } from '@/modules/maps/mapStyle'
import { FRESHNESS_COLOR } from '@/modules/maps/freshness'
import { STATUS_COLOR } from '@/modules/occurrences/categories'
import type { DriverOverview } from '@/types/api'

type FC = GeoJSON.FeatureCollection
const empty: FC = { type: 'FeatureCollection', features: [] }

/**
 * Mapa da tela do motorista: rota da própria linha (amarela), outras linhas da empresa (cinza),
 * pontos com passageiros aguardando, ônibus da empresa e ocorrências. Somente leitura: não
 * exige toques durante a condução; acompanha o ônibus automaticamente.
 */
export function DriverMap({ data, me }: { data: DriverOverview | undefined; me: { lat: number; lng: number } | null }) {
  const container = useRef<HTMLDivElement>(null)
  const map = useRef<MlMap | null>(null)
  const [ready, setReady] = useState(false)
  const fitted = useRef(false)

  useEffect(() => {
    if (!container.current || map.current) return
    const m = new maplibregl.Map({
      container: container.current, style: mapStyle(), center: DF_CENTER, zoom: 13,
      attributionControl: { compact: true }, dragRotate: false, pitchWithRotate: false,
    })
    m.on('load', () => {
      const src = (id: string) => m.addSource(id, { type: 'geojson', data: empty })
      ;['company-routes', 'route', 'stops', 'fleet', 'occurrences', 'me'].forEach(src)

      m.addLayer({ id: 'company-routes', type: 'line', source: 'company-routes', paint: { 'line-color': '#737373', 'line-width': 3, 'line-opacity': 0.5 } })
      m.addLayer({ id: 'route-casing', type: 'line', source: 'route', paint: { 'line-color': '#171717', 'line-width': 9 }, layout: { 'line-cap': 'round', 'line-join': 'round' } })
      m.addLayer({ id: 'route', type: 'line', source: 'route', paint: { 'line-color': '#FFD500', 'line-width': 5 }, layout: { 'line-cap': 'round', 'line-join': 'round' } })

      m.addLayer({
        id: 'stops', type: 'circle', source: 'stops',
        paint: {
          'circle-radius': ['case', ['>', ['get', 'min'], 0], 13, 6],
          'circle-color': ['case', ['>', ['get', 'min'], 0], '#2563EB', '#FFFFFF'],
          'circle-stroke-color': '#171717', 'circle-stroke-width': 2,
        },
      })
      m.addLayer({
        id: 'stops-count', type: 'symbol', source: 'stops', filter: ['>', ['get', 'min'], 0],
        layout: { 'text-field': ['get', 'label'], 'text-font': LABEL_FONT, 'text-size': 12, 'text-allow-overlap': true },
        paint: { 'text-color': '#FFFFFF' },
      })

      m.addLayer({ id: 'fleet', type: 'circle', source: 'fleet', paint: { 'circle-radius': 12, 'circle-color': ['get', 'color'], 'circle-stroke-color': '#FFFFFF', 'circle-stroke-width': 2 } })
      m.addLayer({
        id: 'fleet-label', type: 'symbol', source: 'fleet',
        layout: { 'text-field': ['get', 'line_code'], 'text-font': LABEL_FONT, 'text-size': 9, 'text-allow-overlap': true },
        paint: { 'text-color': '#FFFFFF' },
      })

      m.addLayer({ id: 'occurrences', type: 'circle', source: 'occurrences', paint: { 'circle-radius': 15, 'circle-color': ['get', 'color'], 'circle-stroke-color': '#FFFFFF', 'circle-stroke-width': 3 } })
      m.addLayer({
        id: 'occurrences-icon', type: 'symbol', source: 'occurrences',
        layout: { 'text-field': '!', 'text-font': LABEL_FONT, 'text-size': 18, 'text-allow-overlap': true },
        paint: { 'text-color': '#FFFFFF' },
      })

      m.addLayer({ id: 'me-halo', type: 'circle', source: 'me', paint: { 'circle-radius': 18, 'circle-color': '#FFD500', 'circle-opacity': 0.35 } })
      m.addLayer({ id: 'me', type: 'circle', source: 'me', paint: { 'circle-radius': 9, 'circle-color': '#171717', 'circle-stroke-color': '#FFD500', 'circle-stroke-width': 3 } })
      setReady(true)
    })
    map.current = m
    return () => {
      m.remove()
      map.current = null
    }
  }, [])

  // Dados do servidor
  useEffect(() => {
    const m = map.current
    if (!ready || !m || !data) return
    const set = (id: string, fc: FC) => (m.getSource(id) as GeoJSONSource | undefined)?.setData(fc)
    const line = (coordinates: [number, number][], props = {}) => ({ type: 'Feature' as const, properties: props, geometry: { type: 'LineString' as const, coordinates } })
    const point = (lng: number, lat: number, props: Record<string, unknown>) => ({ type: 'Feature' as const, properties: props, geometry: { type: 'Point' as const, coordinates: [lng, lat] } })

    set('company-routes', { type: 'FeatureCollection', features: data.company_routes.filter((r) => r.coordinates.length > 1).map((r) => line(r.coordinates)) })
    set('route', { type: 'FeatureCollection', features: data.route.coordinates.length > 1 ? [line(data.route.coordinates)] : [] })
    set('stops', { type: 'FeatureCollection', features: data.stops.map((s) => point(s.lng, s.lat, { label: s.waiting.label, min: s.waiting.min })) })
    set('fleet', { type: 'FeatureCollection', features: data.fleet.map((v) => point(v.lng, v.lat, { line_code: v.line_code, color: FRESHNESS_COLOR[v.freshness] })) })
    set('occurrences', { type: 'FeatureCollection', features: data.occurrences.map((o) => point(o.lng, o.lat, { color: STATUS_COLOR[o.status] ?? '#D97706' })) })

    if (!fitted.current && data.route.coordinates.length > 1) {
      const b = new maplibregl.LngLatBounds()
      data.route.coordinates.forEach((c) => b.extend(c))
      m.fitBounds(b, { padding: 40, duration: 0 })
      fitted.current = true
    }
  }, [data, ready])

  // Posição do próprio ônibus: o mapa acompanha
  useEffect(() => {
    const m = map.current
    if (!ready || !m || !me) return
    ;(m.getSource('me') as GeoJSONSource | undefined)?.setData({
      type: 'FeatureCollection',
      features: [{ type: 'Feature', properties: {}, geometry: { type: 'Point', coordinates: [me.lng, me.lat] } }],
    })
    m.easeTo({ center: [me.lng, me.lat], duration: 800 })
  }, [me, ready])

  return <div ref={container} className="h-[42dvh] w-full overflow-hidden rounded-2xl" role="img" aria-label="Mapa da rota com pontos, ônibus da empresa e ocorrências" />
}
