import { useEffect, useRef } from 'react'
import maplibregl, { type GeoJSONSource, type Map as MlMap, type StyleSpecification } from 'maplibre-gl'
import type { FeatureCollection, Point } from 'geojson'
import 'maplibre-gl/dist/maplibre-gl.css'

/** Mapas do site: lojas (com agrupamento), marcar um ponto e acompanhar a entrega. OpenStreetMap + MapLibre. */
export interface LatLng { lat: number; lng: number }
export interface MapDot extends LatLng { slug: string; name: string; open: boolean }

const OSM: StyleSpecification = {
  version: 8,
  sources: { osm: { type: 'raster', tiles: ['https://tile.openstreetmap.org/{z}/{x}/{y}.png'], tileSize: 256, maxzoom: 19, attribution: '© <a href="https://www.openstreetmap.org/copyright">Colaboradores do OpenStreetMap</a>' } },
  layers: [{ id: 'osm', type: 'raster', source: 'osm' }],
}
const CENTER = { lat: -16.15, lng: -47.95 }   // Entorno Sul: só o ponto de partida enquanto os dados carregam

function create(el: HTMLElement, center: LatLng, zoom: number, cooperative: boolean) {
  const m = new maplibregl.Map({ container: el, style: import.meta.env.VITE_MAP_STYLE_URL || OSM, center, zoom, attributionControl: { compact: true }, cooperativeGestures: cooperative,
    locale: { 'CooperativeGesturesHandler.MobileHelpText': 'Use dois dedos para mover o mapa', 'CooperativeGesturesHandler.WindowsHelpText': 'Use Ctrl + rolagem para aproximar', 'CooperativeGesturesHandler.MacHelpText': 'Use ⌘ + rolagem para aproximar', 'NavigationControl.ZoomIn': 'Aproximar', 'NavigationControl.ZoomOut': 'Afastar' } })
  m.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right')
  return m
}

export function StoresMap({ dots, selected, me = null, onSelect, className = 'size-full' }: { dots: MapDot[]; selected: string | null; me?: LatLng | null; onSelect: (slug: string | null) => void; className?: string }) {
  const el = useRef<HTMLDivElement>(null)
  const map = useRef<MlMap | null>(null)
  const cb = useRef(onSelect); cb.current = onSelect
  const collection = (): FeatureCollection<Point> => ({ type: 'FeatureCollection', features: dots.map((d) => ({ type: 'Feature', geometry: { type: 'Point', coordinates: [d.lng, d.lat] }, properties: { slug: d.slug, open: d.open } })) })
  const data = useRef(collection()); data.current = collection()
  const fit = (m: MlMap) => { if (!dots.length) return; const b = new maplibregl.LngLatBounds(); dots.forEach((d) => b.extend([d.lng, d.lat])); m.fitBounds(b, { padding: 60, maxZoom: 14, duration: 0 }) }
  useEffect(() => {
    if (!el.current) return
    const m = create(el.current, CENTER, 9.5, true); map.current = m
    // Número do grupo desenhado aqui: o estilo do mapa não traz fontes
    m.on('styleimagemissing', ({ id }) => {
      const g = id.startsWith('n-') && !m.hasImage(id) ? Object.assign(document.createElement('canvas'), { width: 80, height: 40 }).getContext('2d') : null
      if (!g) return
      g.fillStyle = '#FFD500'; g.font = '800 28px "Segoe UI", Inter, sans-serif'; g.textAlign = 'center'; g.textBaseline = 'middle'; g.fillText(id.slice(2), 40, 22)
      m.addImage(id, g.getImageData(0, 0, 80, 40), { pixelRatio: 2 })
    })
    m.on('load', () => {
      m.addSource('shops', { type: 'geojson', data: data.current, cluster: true, clusterRadius: 44, clusterMaxZoom: 15 })
      m.addLayer({ id: 'clusters', type: 'circle', source: 'shops', filter: ['has', 'point_count'], paint: { 'circle-color': '#171717', 'circle-stroke-color': '#FFD500', 'circle-stroke-width': 3, 'circle-radius': ['step', ['get', 'point_count'], 16, 10, 21, 50, 27] } })
      m.addLayer({ id: 'dots', type: 'circle', source: 'shops', filter: ['!', ['has', 'point_count']], paint: { 'circle-color': ['case', ['get', 'open'], '#FFD500', '#BDBDBD'], 'circle-stroke-color': '#171717', 'circle-stroke-width': 3, 'circle-radius': 10 } })
      m.addLayer({ id: 'chosen', type: 'circle', source: 'shops', filter: ['==', ['get', 'slug'], ''], paint: { 'circle-color': '#171717', 'circle-stroke-color': '#FFD500', 'circle-stroke-width': 4, 'circle-radius': 14 } })
      m.addLayer({ id: 'counts', type: 'symbol', source: 'shops', filter: ['has', 'point_count'], layout: { 'icon-image': ['concat', 'n-', ['get', 'point_count_abbreviated']], 'icon-allow-overlap': true } })
      m.on('click', (e) => {
        const f = m.queryRenderedFeatures([[e.point.x - 10, e.point.y - 10], [e.point.x + 10, e.point.y + 10]], { layers: ['clusters', 'dots'] })[0]
        if (!f) { cb.current(null); return }
        if (!f.properties.cluster) { cb.current(String(f.properties.slug)); return }
        void (m.getSource('shops') as GeoJSONSource).getClusterExpansionZoom(f.properties.cluster_id as number).then((zoom) => m.easeTo({ center: (f.geometry as Point).coordinates as [number, number], zoom }))
      })
      for (const l of ['clusters', 'dots']) { m.on('mouseenter', l, () => { m.getCanvas().style.cursor = 'pointer' }); m.on('mouseleave', l, () => { m.getCanvas().style.cursor = '' }) }
      fit(m)
    })
    return () => { m.remove(); map.current = null }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])
  useEffect(() => { const m = map.current; if (!m) return; (m.getSource('shops') as GeoJSONSource | undefined)?.setData(data.current); fit(m) }, [dots])   // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { const m = map.current; if (m?.getLayer('chosen')) m.setFilter('chosen', ['==', ['get', 'slug'], selected ?? '']) }, [selected])
  useEffect(() => {
    if (!me || !map.current) return
    const k = new maplibregl.Marker({ color: '#1B66C9' }).setLngLat(me).addTo(map.current)
    return () => { k.remove() }
  }, [me?.lat, me?.lng])   // eslint-disable-line react-hooks/exhaustive-deps
  return <div ref={el} className={className} role="application" aria-label="Mapa das lojas. Para navegar pelo teclado, use a lista." />
}

/** Marcar um lugar: toque no mapa ou arraste o marcador. */
export function PinMap({ value, center, onPick, className = 'h-64 w-full' }: { value: LatLng | null; center?: LatLng | null; onPick: (p: LatLng) => void; className?: string }) {
  const el = useRef<HTMLDivElement>(null)
  const map = useRef<MlMap | null>(null)
  const pin = useRef<maplibregl.Marker | null>(null)
  const cb = useRef(onPick); cb.current = onPick
  const put = (p: LatLng) => {
    if (!map.current) return
    if (!pin.current) { const k = new maplibregl.Marker({ color: '#171717', draggable: true }).setLngLat(p).addTo(map.current); k.on('dragend', () => { const c = k.getLngLat(); cb.current({ lat: c.lat, lng: c.lng }) }); pin.current = k } else pin.current.setLngLat(p)
  }
  useEffect(() => {
    if (!el.current) return
    const m = create(el.current, value ?? center ?? CENTER, value ? 16 : center ? 13 : 9.5, false); map.current = m
    m.on('click', (e) => cb.current({ lat: e.lngLat.lat, lng: e.lngLat.lng }))
    if (value) put(value)
    return () => { m.remove(); map.current = null; pin.current = null }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])
  useEffect(() => { if (value) { const far = !map.current?.getBounds().contains(value); put(value); if (far) map.current?.jumpTo({ center: value, zoom: 16 }) } else { pin.current?.remove(); pin.current = null } }, [value?.lat, value?.lng])   // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { if (center && !value) map.current?.jumpTo({ center, zoom: 13 }) }, [center?.lat, center?.lng])   // eslint-disable-line react-hooks/exhaustive-deps
  return <div ref={el} className={`overflow-hidden rounded-xl ${className}`} role="application" aria-label="Mapa para marcar o lugar. Toque ou arraste o marcador." />
}

export interface TrackPoint extends LatLng { kind: 'store' | 'home' | 'courier'; label: string }
const LETTER = { store: 'L', home: 'C', courier: 'E' }

/** Loja, destino e, quando existe sinal de verdade, o entregador. */
export function TrackMap({ points, className = 'h-72 w-full' }: { points: TrackPoint[]; className?: string }) {
  const el = useRef<HTMLDivElement>(null)
  const map = useRef<MlMap | null>(null)
  const marks = useRef<Record<string, maplibregl.Marker>>({})
  const sync = () => {
    const m = map.current; if (!m) return
    for (const p of points) {
      const had = marks.current[p.kind]
      if (had) { had.setLngLat(p); continue }
      const d = document.createElement('div')
      d.className = `grid size-9 place-items-center rounded-full border-[3px] text-sm font-black shadow-lg ${p.kind === 'courier' ? 'border-ink bg-brand text-ink' : 'border-white bg-ink text-brand'}`
      d.textContent = LETTER[p.kind]; d.title = p.label
      marks.current[p.kind] = new maplibregl.Marker({ element: d }).setLngLat(p).addTo(m)
    }
    for (const k of Object.keys(marks.current)) if (!points.some((p) => p.kind === k)) { marks.current[k]!.remove(); delete marks.current[k] }
  }
  useEffect(() => {
    if (!el.current) return
    const m = create(el.current, points[0] ?? CENTER, 14, true); map.current = m; marks.current = {}
    const b = new maplibregl.LngLatBounds(); points.forEach((p) => b.extend([p.lng, p.lat]))
    if (points.length > 1) m.fitBounds(b, { padding: 50, maxZoom: 15, duration: 0 })
    sync()
    return () => { m.remove(); map.current = null }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])
  useEffect(sync)
  return <div><div ref={el} className={`overflow-hidden rounded-xl ${className}`} role="application" aria-label="Mapa da entrega" /><p className="mt-2 text-xs text-muted">{points.map((p) => `${LETTER[p.kind]}: ${p.label}`).join(' · ')}</p></div>
}
