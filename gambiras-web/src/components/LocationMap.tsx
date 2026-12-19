import { useEffect, useRef } from 'react'
import maplibregl from 'maplibre-gl'
import 'maplibre-gl/dist/maplibre-gl.css'
import { mapStyle } from '@/mapStyle'
type MapPoint = { lat: number; lng: number; exact: boolean; radius_m?: number }

/** Localização no anúncio: ponto exato (se o anunciante permitiu) ou círculo aproximado. */
export function LocationMap({ point }: { point: MapPoint }) {
  const el = useRef<HTMLDivElement>(null)
  useEffect(() => {
    if (!el.current) return
    const m = new maplibregl.Map({ container: el.current, style: mapStyle(), center: [point.lng, point.lat], zoom: point.exact ? 15 : 14, attributionControl: { compact: true }, cooperativeGestures: true })
    m.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right')
    if (point.exact) {
      new maplibregl.Marker({ color: '#171717' }).setLngLat([point.lng, point.lat]).addTo(m)
    } else {
      m.on('load', () => {
        const r = point.radius_m ?? 300
        const ring = Array.from({ length: 65 }, (_, k) => {
          const a = (k / 64) * 2 * Math.PI
          return [point.lng + (r * Math.sin(a)) / (111320 * Math.cos((point.lat * Math.PI) / 180)), point.lat + (r * Math.cos(a)) / 111320]
        })
        m.addSource('area', { type: 'geojson', data: { type: 'Feature', properties: {}, geometry: { type: 'Polygon', coordinates: [ring] } } })
        m.addLayer({ id: 'area-fill', type: 'fill', source: 'area', paint: { 'fill-color': '#FFD500', 'fill-opacity': 0.3 } })
        m.addLayer({ id: 'area-line', type: 'line', source: 'area', paint: { 'line-color': '#171717', 'line-width': 2, 'line-dasharray': [2, 2] } })
      })
    }
    return () => m.remove()
  }, [point])
  return <div ref={el} className="h-72 w-full overflow-hidden rounded-2xl" role="application" aria-label={point.exact ? 'Localização' : 'Região aproximada do anúncio'} />
}
