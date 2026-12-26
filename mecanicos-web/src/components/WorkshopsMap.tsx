import { useEffect, useRef, useState } from 'react'
import maplibregl, { type GeoJSONSource, type Map as MlMap, type StyleSpecification } from 'maplibre-gl'
import type { FeatureCollection, Point } from 'geojson'
import 'maplibre-gl/dist/maplibre-gl.css'
import { useCatalog } from '@/services/catalog'

/**
 * Mapa com dois motores e a mesma interface. Padrão do ecossistema: OpenStreetMap + MapLibre. Quando a equipe liga a chave
 * de navegador do Google, usa o Google Maps: os termos do Google não deixam mostrar a nota de lá junto de outro mapa, por isso,
 * nesse caso, uma falha do Google mostra um aviso em vez de cair no outro mapa.
 */
export interface MapDot { slug: string; lat: number; lng: number; name: string }
interface LatLng { lat: number; lng: number }
interface Props { dots: MapDot[]; selected?: string | null; me?: LatLng | null; onSelect?: (slug: string | null) => void; onPick?: (p: LatLng) => void; cooperative?: boolean; className?: string; label: string }

const OSM: StyleSpecification = {
  version: 8,
  sources: { osm: { type: 'raster', tiles: ['https://tile.openstreetmap.org/{z}/{x}/{y}.png'], tileSize: 256, maxzoom: 19, attribution: '© <a href="https://www.openstreetmap.org/copyright">Colaboradores do OpenStreetMap</a>' } },
  layers: [{ id: 'osm', type: 'raster', source: 'osm' }],
}
const CENTER = { lat: -16.15, lng: -47.95 }   // Entorno Sul: só o ponto de partida enquanto as oficinas carregam

export function WorkshopsMap(p: Props) {
  const cat = useCatalog()
  if (!cat) return <div className={`animate-pulse bg-line/60 ${p.className ?? 'size-full'}`} />
  return cat.google.maps_key ? <GoogleEngine {...p} mapKey={cat.google.maps_key} mapId={cat.google.map_id} /> : <LibreEngine {...p} />
}

// ---------------------------------------------------------------- MapLibre

function LibreEngine({ dots, selected = null, me = null, onSelect, onPick, cooperative = false, className = 'size-full', label }: Props) {
  const el = useRef<HTMLDivElement>(null)
  const map = useRef<MlMap | null>(null)
  const pin = useRef<maplibregl.Marker | null>(null)
  const cb = useRef({ onSelect, onPick }); cb.current = { onSelect, onPick }
  const single = !onSelect
  const collection = (): FeatureCollection<Point> => ({ type: 'FeatureCollection', features: dots.map((d) => ({ type: 'Feature', geometry: { type: 'Point', coordinates: [d.lng, d.lat] }, properties: { slug: d.slug, name: d.name } })) })
  const data = useRef(collection()); data.current = collection()
  const chosen = useRef(selected); chosen.current = selected
  const fit = (m: MlMap) => {
    if (single || !dots.length) return
    const b = new maplibregl.LngLatBounds(); dots.forEach((d) => b.extend([d.lng, d.lat]))
    m.fitBounds(b, { padding: 60, maxZoom: 14, duration: 0 })
  }
  useEffect(() => {
    if (!el.current) return
    const first = single ? dots[0] : undefined
    const m = new maplibregl.Map({ container: el.current, style: import.meta.env.VITE_MAP_STYLE_URL || OSM, center: first ?? CENTER, zoom: first ? 16 : 9.5, attributionControl: { compact: true }, cooperativeGestures: cooperative,
      locale: { 'CooperativeGesturesHandler.MobileHelpText': 'Use dois dedos para mover o mapa', 'CooperativeGesturesHandler.WindowsHelpText': 'Use Ctrl + rolagem para aproximar', 'CooperativeGesturesHandler.MacHelpText': 'Use ⌘ + rolagem para aproximar', 'NavigationControl.ZoomIn': 'Aproximar', 'NavigationControl.ZoomOut': 'Afastar' } })
    map.current = m
    m.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right')
    if (single) {
      const k = new maplibregl.Marker({ color: '#171717', draggable: !!onPick }).setLngLat(first ?? CENTER).addTo(m); pin.current = k
      if (onPick) {
        const send = () => { const c = k.getLngLat(); cb.current.onPick?.({ lat: c.lat, lng: c.lng }) }
        k.on('dragend', send); m.on('click', (e) => { k.setLngLat(e.lngLat); send() })
      }
      return () => { m.remove(); map.current = null }
    }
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
      m.addLayer({ id: 'dots', type: 'circle', source: 'shops', filter: ['!', ['has', 'point_count']], paint: { 'circle-color': '#FFD500', 'circle-stroke-color': '#171717', 'circle-stroke-width': 3, 'circle-radius': 10 } })
      m.addLayer({ id: 'chosen', type: 'circle', source: 'shops', filter: ['==', ['get', 'slug'], chosen.current ?? ''], paint: { 'circle-color': '#171717', 'circle-stroke-color': '#FFD500', 'circle-stroke-width': 4, 'circle-radius': 14 } })
      m.addLayer({ id: 'counts', type: 'symbol', source: 'shops', filter: ['has', 'point_count'], layout: { 'icon-image': ['concat', 'n-', ['get', 'point_count_abbreviated']], 'icon-allow-overlap': true } })
      m.on('click', (e) => {
        // Área de toque maior que o ponto, para o dedo
        const box: [maplibregl.PointLike, maplibregl.PointLike] = [[e.point.x - 10, e.point.y - 10], [e.point.x + 10, e.point.y + 10]]
        const f = m.queryRenderedFeatures(box, { layers: ['clusters', 'dots'] })[0]
        if (!f) { cb.current.onSelect?.(null); return }
        if (!f.properties.cluster) { cb.current.onSelect?.(String(f.properties.slug)); return }
        void (m.getSource('shops') as GeoJSONSource).getClusterExpansionZoom(f.properties.cluster_id as number).then((zoom) => m.easeTo({ center: (f.geometry as Point).coordinates as [number, number], zoom }))
      })
      for (const l of ['clusters', 'dots']) { m.on('mouseenter', l, () => { m.getCanvas().style.cursor = 'pointer' }); m.on('mouseleave', l, () => { m.getCanvas().style.cursor = '' }) }
      fit(m)
    })
    return () => { m.remove(); map.current = null }
    // O mapa nasce uma vez; o que muda entra nos efeitos de baixo
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])
  const at = single ? dots[0] : undefined
  useEffect(() => {
    if (!at || !pin.current) return
    const c = pin.current.getLngLat()
    if (Math.abs(c.lat - at.lat) < 1e-6 && Math.abs(c.lng - at.lng) < 1e-6) return
    pin.current.setLngLat(at); map.current?.easeTo({ center: at })
  }, [at?.lat, at?.lng])   // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => {
    const m = map.current; if (!m || single) return
    ;(m.getSource('shops') as GeoJSONSource | undefined)?.setData(data.current); fit(m)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [dots])
  useEffect(() => { const m = map.current; if (m?.getLayer('chosen')) m.setFilter('chosen', ['==', ['get', 'slug'], selected ?? '']) }, [selected])
  useEffect(() => {
    if (!me || !map.current) return
    const k = new maplibregl.Marker({ color: '#1B66C9' }).setLngLat(me).addTo(map.current)
    map.current.easeTo({ center: me, zoom: 12 })
    return () => { k.remove() }
  }, [me])
  return <div ref={el} className={className} role="application" aria-label={label} />
}

// ---------------------------------------------------------------- Google Maps

/* eslint-disable @typescript-eslint/no-explicit-any */
let loading: Promise<any> | null = null
function loadGoogle(key: string): Promise<any> {
  loading ??= new Promise((ok, fail) => {
    const w = window as any
    w.__meGmaps = () => ok(w.google.maps)
    w.gm_authFailure = () => { loading = null; fail(new Error('Chave do Google Maps recusada')) }
    const s = document.createElement('script')
    s.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(key)}&v=weekly&language=pt-BR&region=BR&loading=async&callback=__meGmaps`
    s.async = true
    s.onerror = () => { loading = null; fail(new Error('Google Maps indisponível')) }
    document.head.append(s)
  })
  return loading
}
const dotIcon = (maps: any, on: boolean, fill?: string) => {
  const r = on ? 14 : 10, s = (r + 3) * 2
  return { url: `data:image/svg+xml;charset=UTF-8,${encodeURIComponent(`<svg xmlns="http://www.w3.org/2000/svg" width="${s}" height="${s}"><circle cx="${s / 2}" cy="${s / 2}" r="${r}" fill="${fill ?? (on ? '#171717' : '#FFD500')}" stroke="${on ? '#FFD500' : fill ? '#fff' : '#171717'}" stroke-width="3"/></svg>`)}`, scaledSize: new maps.Size(s, s), anchor: new maps.Point(s / 2, s / 2) }
}

function GoogleEngine({ dots, selected = null, me = null, onSelect, onPick, cooperative = false, className = 'size-full', label, mapKey, mapId }: Props & { mapKey: string; mapId: string | null }) {
  const el = useRef<HTMLDivElement>(null)
  const [g, setG] = useState<{ maps: any; map: any } | null>(null)
  const [failed, setFailed] = useState(false)
  const cb = useRef({ onSelect, onPick }); cb.current = { onSelect, onPick }
  const marks = useRef(new Map<string, any>())
  const single = !onSelect
  useEffect(() => {
    let off = false
    loadGoogle(mapKey).then((maps) => {
      if (off || !el.current) return
      const first = single ? dots[0] : undefined
      const map = new maps.Map(el.current, { center: first ? { lat: first.lat, lng: first.lng } : CENTER, zoom: first ? 16 : 10, streetViewControl: false, mapTypeControl: false, fullscreenControl: false, clickableIcons: false, gestureHandling: cooperative ? 'cooperative' : 'greedy', ...(mapId ? { mapId } : {}) })
      map.addListener('click', (e: any) => { if (cb.current.onPick) cb.current.onPick({ lat: e.latLng.lat(), lng: e.latLng.lng() }); else cb.current.onSelect?.(null) })
      setG({ maps, map })
    }).catch(() => { if (!off) setFailed(true) })
    return () => { off = true; marks.current.forEach((m) => m.setMap(null)); marks.current.clear() }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])
  const key = dots.map((d) => `${d.slug}:${d.lat}:${d.lng}`).join('|')
  useEffect(() => {
    if (!g) return
    marks.current.forEach((m) => m.setMap(null)); marks.current.clear()
    const b = new g.maps.LatLngBounds()
    for (const d of dots) {
      const m = new g.maps.Marker({ map: g.map, position: { lat: d.lat, lng: d.lng }, title: d.name, draggable: !!onPick, ...(single ? {} : { icon: dotIcon(g.maps, d.slug === selected) }) })
      if (!single) m.addListener('click', () => cb.current.onSelect?.(d.slug))
      if (onPick) m.addListener('dragend', () => { const c = m.getPosition(); cb.current.onPick?.({ lat: c.lat(), lng: c.lng() }) })
      marks.current.set(d.slug, m); b.extend({ lat: d.lat, lng: d.lng })
    }
    if (single) { if (dots[0]) g.map.panTo({ lat: dots[0].lat, lng: dots[0].lng }) }
    else if (dots.length > 1) g.map.fitBounds(b, 60)
    else if (dots[0]) { g.map.setCenter({ lat: dots[0].lat, lng: dots[0].lng }); g.map.setZoom(14) }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [g, key])
  useEffect(() => { if (g && !single) marks.current.forEach((m, slug) => { m.setIcon(dotIcon(g.maps, slug === selected)); m.setZIndex(slug === selected ? 10 : 1) }) }, [g, selected, single])
  useEffect(() => {
    if (!g || !me) return
    const m = new g.maps.Marker({ map: g.map, position: me, title: 'Você está aqui', icon: dotIcon(g.maps, false, '#1B66C9') })
    g.map.setCenter(me); g.map.setZoom(12)
    return () => m.setMap(null)
  }, [g, me])
  if (failed) return <div className={`grid place-items-center bg-line/50 p-6 text-center text-sm text-muted ${className}`}><p>O mapa do Google não abriu agora. {single && dots[0] ? <a className="font-bold underline" target="_blank" rel="noopener" href={`https://www.google.com/maps/search/?api=1&query=${dots[0].lat},${dots[0].lng}`}>Abrir o local no Google Maps</a> : 'Use a lista para ver as oficinas.'}</p></div>
  return <div ref={el} className={className} role="application" aria-label={label} />
}
