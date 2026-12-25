import { useEffect, useRef } from 'react'
import maplibregl, { type GeoJSONSource, type Map as MlMap, type StyleSpecification } from 'maplibre-gl'
import type { FeatureCollection, Point } from 'geojson'
import 'maplibre-gl/dist/maplibre-gl.css'

/** Mapas em OpenStreetMap + MapLibre (padrão do ecossistema). Em produção, VITE_MAP_STYLE_URL aponta para o provedor de tiles. */
const OSM: StyleSpecification = {
  version: 8,
  sources: { osm: { type: 'raster', tiles: ['https://tile.openstreetmap.org/{z}/{x}/{y}.png'], tileSize: 256, maxzoom: 19, attribution: '© <a href="https://www.openstreetmap.org/copyright">Colaboradores do OpenStreetMap</a>' } },
  layers: [{ id: 'osm', type: 'raster', source: 'osm' }],
}
const style = () => import.meta.env.VITE_MAP_STYLE_URL || OSM
export interface MapPoint { slug: string; name: string; category: string | null; neighborhood: string | null; lat: number; lng: number; open: boolean | null; cover: string | null }

function newMap(el: HTMLElement, center: [number, number], zoom: number, cooperative = false) {
  const m = new maplibregl.Map({ container: el, style: style(), center, zoom, attributionControl: { compact: true }, cooperativeGestures: cooperative,
    locale: { 'CooperativeGesturesHandler.MobileHelpText': 'Use dois dedos para mover o mapa', 'CooperativeGesturesHandler.WindowsHelpText': 'Use Ctrl + rolagem para aproximar', 'CooperativeGesturesHandler.MacHelpText': 'Use ⌘ + rolagem para aproximar', 'NavigationControl.ZoomIn': 'Aproximar', 'NavigationControl.ZoomOut': 'Afastar' } })
  m.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right')
  return m
}

/** Um ponto só (página do estabelecimento) ou, com onPick, marcador que o dono arrasta. */
export function PointMap({ lat, lng, label, onPick, className = 'h-64' }: { lat: number; lng: number; label: string; onPick?: (lat: number, lng: number) => void; className?: string }) {
  const el = useRef<HTMLDivElement>(null)
  const map = useRef<MlMap | null>(null); const marker = useRef<maplibregl.Marker | null>(null)
  const cb = useRef(onPick); cb.current = onPick
  const editable = !!onPick
  useEffect(() => {
    if (!el.current) return
    const m = newMap(el.current, [lng, lat], 16, !editable); map.current = m
    const k = new maplibregl.Marker({ color: '#171717', draggable: editable }).setLngLat([lng, lat]).addTo(m); marker.current = k
    if (editable) {
      const send = () => { const p = k.getLngLat(); cb.current?.(p.lat, p.lng) }
      k.on('dragend', send)
      m.on('click', (e) => { k.setLngLat(e.lngLat); send() })
    }
    return () => { m.remove(); map.current = null }
    // O mapa nasce uma vez; mudanças de ponto entram no efeito de baixo
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [editable])
  useEffect(() => {
    const p = marker.current?.getLngLat()
    if (!p || (Math.abs(p.lat - lat) < 1e-6 && Math.abs(p.lng - lng) < 1e-6)) return
    marker.current!.setLngLat([lng, lat]); map.current?.easeTo({ center: [lng, lat] })
  }, [lat, lng])
  return <div ref={el} className={`w-full overflow-hidden rounded-2xl ${className}`} role="application" aria-label={label} />
}

const escape = (s: string) => s.replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`)

/** Todos os estabelecimentos, agrupados quando estão juntos. */
export function PlacesMap({ points, me, onOpen, cooperative = false }: { points: MapPoint[]; me: { lat: number; lng: number } | null; onOpen: (slug: string) => void; cooperative?: boolean }) {
  const el = useRef<HTMLDivElement>(null)
  const map = useRef<MlMap | null>(null)
  const open = useRef(onOpen); open.current = onOpen
  const data = useRef<FeatureCollection<Point>>({ type: 'FeatureCollection', features: [] })
  data.current = { type: 'FeatureCollection', features: points.map((p) => ({ type: 'Feature', geometry: { type: 'Point', coordinates: [p.lng, p.lat] }, properties: p })) }

  const fit = (m: MlMap) => {
    if (!points.length) return
    const b = new maplibregl.LngLatBounds(); points.forEach((p) => b.extend([p.lng, p.lat]))
    m.fitBounds(b, { padding: 60, maxZoom: 15, duration: 0 })
  }
  useEffect(() => {
    if (!el.current) return
    const m = newMap(el.current, [-47.95, -16.15], 9.5, cooperative); map.current = m
    if (cooperative) fit(m)
    m.on('styleimagemissing', ({ id }) => {
      const g = id.startsWith('n-') && !m.hasImage(id) ? Object.assign(document.createElement('canvas'), { width: 80, height: 40 }).getContext('2d') : null
      if (!g) return
      g.fillStyle = '#FFD500'; g.font = '800 28px "Segoe UI", Inter, sans-serif'; g.textAlign = 'center'; g.textBaseline = 'middle'; g.fillText(id.slice(2), 40, 22)
      m.addImage(id, g.getImageData(0, 0, 80, 40), { pixelRatio: 2 })
    })
    m.on('load', () => {
      m.addSource('places', { type: 'geojson', data: data.current, cluster: true, clusterRadius: 44, clusterMaxZoom: 15 })
      m.addLayer({ id: 'clusters', type: 'circle', source: 'places', filter: ['has', 'point_count'], paint: { 'circle-color': '#171717', 'circle-stroke-color': '#FFD500', 'circle-stroke-width': 3, 'circle-radius': ['step', ['get', 'point_count'], 16, 10, 21, 50, 27] } })
      m.addLayer({ id: 'points', type: 'circle', source: 'places', filter: ['!', ['has', 'point_count']], paint: { 'circle-color': '#FFD500', 'circle-stroke-color': '#171717', 'circle-stroke-width': 3, 'circle-radius': 10 } })
      // Número do grupo desenhado aqui: o estilo do mapa não traz fontes
      m.addLayer({ id: 'counts', type: 'symbol', source: 'places', filter: ['has', 'point_count'], layout: { 'icon-image': ['concat', 'n-', ['get', 'point_count_abbreviated']], 'icon-allow-overlap': true } })
      m.on('click', 'clusters', (e) => {
        const f = e.features?.[0]; if (!f) return
        void (m.getSource('places') as GeoJSONSource).getClusterExpansionZoom(f.properties.cluster_id as number).then((zoom) => m.easeTo({ center: (f.geometry as Point).coordinates as [number, number], zoom }))
      })
      m.on('click', 'points', (e) => {
        const f = e.features?.[0]; if (!f) return
        const p = f.properties as unknown as MapPoint
        const box = document.createElement('div')
        box.innerHTML = `${p.cover ? `<img src="${escape(p.cover)}" alt="" style="width:220px;height:110px;object-fit:cover;display:block">` : ''}<div style="padding:12px 14px;width:220px"><p style="font-weight:800;font-size:15px">${escape(p.name)}</p><p style="font-size:13px;color:#525252">${escape([p.category, p.neighborhood].filter(Boolean).join(' · '))}</p><button type="button" style="margin-top:8px;font-weight:700;text-decoration:underline;font-size:14px;min-height:32px">Ver cardápio e contato</button></div>`
        box.querySelector('button')!.addEventListener('click', () => open.current(p.slug))
        new maplibregl.Popup({ offset: 14, maxWidth: 'none' }).setLngLat((f.geometry as Point).coordinates as [number, number]).setDOMContent(box).addTo(m)
      })
      for (const l of ['clusters', 'points']) { m.on('mouseenter', l, () => { m.getCanvas().style.cursor = 'pointer' }); m.on('mouseleave', l, () => { m.getCanvas().style.cursor = '' }) }
    })
    return () => { m.remove(); map.current = null }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])
  useEffect(() => {
    const m = map.current; if (!m) return
    const src = m.getSource('places') as GeoJSONSource | undefined
    src?.setData(data.current); fit(m)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [points])
  useEffect(() => {
    if (!me || !map.current) return
    const k = new maplibregl.Marker({ color: '#1B66C9' }).setLngLat([me.lng, me.lat]).addTo(map.current)
    map.current.easeTo({ center: [me.lng, me.lat], zoom: 13 })
    return () => { k.remove() }
  }, [me])
  return <div ref={el} className="size-full" role="application" aria-label="Mapa dos estabelecimentos" />
}
