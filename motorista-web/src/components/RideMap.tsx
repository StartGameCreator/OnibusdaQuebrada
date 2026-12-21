import { useEffect, useRef, useState } from 'react'
import maplibregl from 'maplibre-gl'
import 'maplibre-gl/dist/maplibre-gl.css'
import { DF_CENTER, mapStyle } from '@/mapStyle'
import { api } from '@/services/api'

/**
 * Mapa das corridas. Com a chave de navegador do Google (salva pelo superadmin no painel e entregue pela API em
 * /motorista/catalog; VITE_GOOGLE_MAPS_BROWSER_KEY fica só como alternativa de build) usa o Google Maps (JavaScript API); sem a chave, usa o MapLibre
 * com o estilo de VITE_MAP_STYLE_URL. A interface é a mesma: marcadores, rota, enquadrar e "pino no centro" para escolher
 * o ponto arrastando o mapa (como nos apps de corrida).
 */
export type MarkerKind = 'origin' | 'dest' | 'me' | 'car' | 'moto' | 'van' | 'utility' | 'truck' | 'store'
export interface MapMarker { id: string; lat: number; lng: number; kind: MarkerKind; heading?: number | null; title?: string }

interface MapsKeys { key: string | null; mapId: string | null }
let keysPromise: Promise<MapsKeys> | null = null
/** Chave do mapa em tempo de execução: a da API vale por cima da do build; sem resposta, fica a do build. */
function mapsKeys(): Promise<MapsKeys> {
  const built: MapsKeys = { key: import.meta.env.VITE_GOOGLE_MAPS_BROWSER_KEY || null, mapId: import.meta.env.VITE_GOOGLE_MAPS_MAP_ID || null }
  keysPromise ??= api<{ data: { maps_browser_key?: string | null; maps_map_id?: string | null } }>('/motorista/catalog')
    .then((r) => ({ key: r.data.maps_browser_key || built.key, mapId: r.data.maps_map_id || built.mapId }))
    .catch(() => { keysPromise = null; return built })
  return keysPromise
}

/* eslint-disable @typescript-eslint/no-explicit-any */
type Gmaps = any
let gPromise: Promise<Gmaps> | null = null
function loadGoogle(key: string): Promise<Gmaps> {
  if (gPromise) return gPromise
  gPromise = new Promise((resolve, reject) => {
    const w = window as any
    if (w.google?.maps?.Map) { resolve(w.google.maps); return }
    w.__mdqGmaps = () => resolve(w.google.maps)
    const s = document.createElement('script')
    s.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(key)}&v=weekly&language=pt-BR&region=BR&loading=async&callback=__mdqGmaps`
    s.async = true
    s.onerror = () => { gPromise = null; reject(new Error('Google Maps indisponível')) }
    document.head.appendChild(s)
  })
  return gPromise
}

const VEHICLE_PATH: Record<string, string> = {
  car: 'M-6,-11 h12 a3,3 0 0 1 3,3 v16 a3,3 0 0 1 -3,3 h-12 a3,3 0 0 1 -3,-3 v-16 a3,3 0 0 1 3,-3 z',
  moto: 'M-3,-12 h6 a2,2 0 0 1 2,2 v20 a2,2 0 0 1 -2,2 h-6 a2,2 0 0 1 -2,-2 v-20 a2,2 0 0 1 2,-2 z',
}
function svgFor(m: MapMarker): { svg: string; size: number } {
  if (m.kind === 'origin') return { size: 22, svg: '<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22"><circle cx="11" cy="11" r="8" fill="#0A7D1B" stroke="#fff" stroke-width="4"/></svg>' }
  if (m.kind === 'dest') return { size: 22, svg: '<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22"><rect x="3" y="3" width="16" height="16" rx="2" fill="#171717" stroke="#fff" stroke-width="3"/></svg>' }
  if (m.kind === 'me') return { size: 24, svg: '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24"><circle cx="12" cy="12" r="11" fill="#2563eb" fill-opacity=".2"/><circle cx="12" cy="12" r="6" fill="#2563eb" stroke="#fff" stroke-width="2.5"/></svg>' }
  if (m.kind === 'store') return { size: 30, svg: '<svg xmlns="http://www.w3.org/2000/svg" width="30" height="30"><circle cx="15" cy="15" r="13" fill="#FFD500" stroke="#171717" stroke-width="2"/><text x="15" y="20" font-size="14" text-anchor="middle" font-family="sans-serif" font-weight="900" fill="#171717">%</text></svg>' }
  const path = VEHICLE_PATH[m.kind === 'moto' ? 'moto' : 'car']
  const rot = m.heading ?? 0
  return { size: 34, svg: `<svg xmlns="http://www.w3.org/2000/svg" width="34" height="34" viewBox="-17 -17 34 34"><g transform="rotate(${rot})"><path d="${path}" fill="#171717" stroke="#FFD500" stroke-width="2"/><rect x="-4" y="-8" width="8" height="4" rx="1" fill="#FFD500"/></g></svg>` }
}

function htmlEl(m: MapMarker): HTMLElement {
  const { svg } = svgFor(m)
  const el = document.createElement('div')
  el.innerHTML = svg
  el.setAttribute('aria-hidden', 'true')
  if (m.title) el.title = m.title
  return el
}

export function RideMap({ center, zoom = 14, markers = [], route, fitTo, pick = false, onCenter, className = 'h-full w-full', label = 'Mapa' }: {
  center?: { lat: number; lng: number } | null; zoom?: number; markers?: MapMarker[]; route?: [number, number][] | null; fitTo?: { lat: number; lng: number }[] | null
  pick?: boolean; onCenter?: (lat: number, lng: number) => void; className?: string; label?: string
}) {
  const box = useRef<HTMLDivElement>(null)
  const [engine, setEngine] = useState<'google' | 'maplibre' | null>(null)
  const ml = useRef<maplibregl.Map | null>(null)
  const g = useRef<{ maps: Gmaps; map: any; line: any } | null>(null)
  const mk = useRef<Map<string, { obj: any; sig: string }>>(new Map())
  const onCenterRef = useRef(onCenter)
  onCenterRef.current = onCenter
  const pickRef = useRef(pick)
  pickRef.current = pick

  // Cria o mapa
  useEffect(() => {
    if (!box.current) return
    const start = center ?? { lat: DF_CENTER[1], lng: DF_CENTER[0] }
    let cancelled = false
    const markersNow = mk.current
    const makeMapLibre = () => {
      if (cancelled || !box.current) return
      const map = new maplibregl.Map({ container: box.current, style: mapStyle(), center: [start.lng, start.lat], zoom, attributionControl: { compact: true } })
      map.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'bottom-right')
      map.on('moveend', () => { if (pickRef.current) { const c = map.getCenter(); onCenterRef.current?.(c.lat, c.lng) } })
      ml.current = map
      setEngine('maplibre')
    }
    void mapsKeys().then(({ key, mapId }) => {
      if (cancelled) return
      if (!key) { makeMapLibre(); return }
      loadGoogle(key).then((maps) => {
        if (cancelled || !box.current) return
        const map = new maps.Map(box.current, { center: start, zoom, disableDefaultUI: true, zoomControl: true, clickableIcons: false, gestureHandling: 'greedy', ...(mapId ? { mapId } : {}) })
        map.addListener('idle', () => { if (pickRef.current) { const c = map.getCenter(); onCenterRef.current?.(c.lat(), c.lng()) } })
        g.current = { maps, map, line: null }
        setEngine('google')
      }).catch(makeMapLibre)
    })
    return () => {
      cancelled = true
      markersNow.forEach((v) => { try { v.obj.remove?.(); v.obj.setMap?.(null) } catch { /* */ } })
      markersNow.clear()
      ml.current?.remove(); ml.current = null
      g.current = null
    }
  }, []) // eslint-disable-line react-hooks/exhaustive-deps

  // Centro (quando muda de fora)
  const cKey = center ? `${center.lat.toFixed(5)},${center.lng.toFixed(5)}` : ''
  useEffect(() => {
    if (!center) return
    if (engine === 'maplibre' && ml.current) ml.current.easeTo({ center: [center.lng, center.lat], duration: 500 })
    if (engine === 'google' && g.current) g.current.map.panTo(center)
  }, [cKey, engine]) // eslint-disable-line react-hooks/exhaustive-deps

  // Marcadores (só recria o que mudou)
  useEffect(() => {
    if (!engine) return
    const seen = new Set<string>()
    for (const m of markers) {
      seen.add(m.id)
      const sig = `${m.kind}|${m.heading ?? ''}`
      const cur = mk.current.get(m.id)
      if (cur && cur.sig === sig) {
        if (engine === 'maplibre') cur.obj.setLngLat([m.lng, m.lat])
        else cur.obj.setPosition({ lat: m.lat, lng: m.lng })
        continue
      }
      if (cur) { cur.obj.remove?.(); cur.obj.setMap?.(null) }
      let obj: any
      if (engine === 'maplibre' && ml.current) obj = new maplibregl.Marker({ element: htmlEl(m), rotationAlignment: 'map' }).setLngLat([m.lng, m.lat]).addTo(ml.current)
      else if (engine === 'google' && g.current) {
        const { svg, size } = svgFor(m)
        const maps = g.current.maps
        obj = new maps.Marker({ map: g.current.map, position: { lat: m.lat, lng: m.lng }, title: m.title, clickable: false,
          icon: { url: `data:image/svg+xml;charset=UTF-8,${encodeURIComponent(svg)}`, scaledSize: new maps.Size(size, size), anchor: new maps.Point(size / 2, size / 2) } })
      }
      if (obj) mk.current.set(m.id, { obj, sig })
    }
    mk.current.forEach((v, id) => { if (!seen.has(id)) { v.obj.remove?.(); v.obj.setMap?.(null); mk.current.delete(id) } })
  }, [markers, engine])

  // Rota
  const rKey = route ? `${route.length}:${route[0]?.join(',')}:${route[route.length - 1]?.join(',')}` : ''
  useEffect(() => {
    if (!engine) return
    if (engine === 'maplibre' && ml.current) {
      const map = ml.current
      const apply = () => {
        const data = { type: 'Feature' as const, properties: {}, geometry: { type: 'LineString' as const, coordinates: route ?? [] } }
        const src = map.getSource('route') as maplibregl.GeoJSONSource | undefined
        if (src) src.setData(data)
        else {
          map.addSource('route', { type: 'geojson', data })
          map.addLayer({ id: 'route-casing', type: 'line', source: 'route', paint: { 'line-color': '#ffffff', 'line-width': 8 }, layout: { 'line-cap': 'round', 'line-join': 'round' } })
          map.addLayer({ id: 'route', type: 'line', source: 'route', paint: { 'line-color': '#171717', 'line-width': 4.5 }, layout: { 'line-cap': 'round', 'line-join': 'round' } })
        }
      }
      if (map.isStyleLoaded()) apply(); else map.once('load', apply)
    }
    if (engine === 'google' && g.current) {
      g.current.line?.setMap(null)
      g.current.line = route?.length ? new g.current.maps.Polyline({ map: g.current.map, path: route.map(([lng, lat]) => ({ lat, lng })), strokeColor: '#171717', strokeWeight: 5, strokeOpacity: 0.9 }) : null
    }
  }, [rKey, engine]) // eslint-disable-line react-hooks/exhaustive-deps

  // Enquadrar pontos
  const fKey = fitTo?.map((p) => `${p.lat.toFixed(4)},${p.lng.toFixed(4)}`).join('|') ?? ''
  useEffect(() => {
    if (!engine || !fitTo || fitTo.length < 2) return
    const lats = fitTo.map((p) => p.lat), lngs = fitTo.map((p) => p.lng)
    const sw = { lat: Math.min(...lats), lng: Math.min(...lngs) }, ne = { lat: Math.max(...lats), lng: Math.max(...lngs) }
    if (engine === 'maplibre' && ml.current) ml.current.fitBounds([[sw.lng, sw.lat], [ne.lng, ne.lat]], { padding: { top: 60, bottom: 260, left: 40, right: 40 }, maxZoom: 16, duration: 600 })
    if (engine === 'google' && g.current) g.current.map.fitBounds(new g.current.maps.LatLngBounds(sw, ne), { top: 60, bottom: 260, left: 40, right: 40 })
  }, [fKey, engine]) // eslint-disable-line react-hooks/exhaustive-deps

  return (
    <div className={`relative ${className}`}>
      <div ref={box} className="absolute inset-0" role="region" aria-label={label} />
      {pick && (
        <div className="pointer-events-none absolute left-1/2 top-1/2 z-10 -translate-x-1/2 -translate-y-full" aria-hidden>
          <svg width="36" height="48" viewBox="0 0 36 48"><path d="M18 47 C18 47 33 28 33 17 A15 15 0 1 0 3 17 C3 28 18 47 18 47Z" fill="#171717" /><circle cx="18" cy="17" r="6" fill="#FFD500" /></svg>
        </div>
      )}
    </div>
  )
}
