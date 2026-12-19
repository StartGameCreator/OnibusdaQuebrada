import { useEffect, useRef } from 'react'
import maplibregl, { type Map as MlMap, type Marker } from 'maplibre-gl'
import 'maplibre-gl/dist/maplibre-gl.css'
import { DF_CENTER, mapStyle } from '@/modules/maps/mapStyle'

/** Mapa pequeno para escolher uma coordenada com um toque (cadastro de pontos e terminais). */
export function MapPicker({ value, onChange, points = [] }: {
  value: { lat: number; lng: number } | null
  onChange: (p: { lat: number; lng: number }) => void
  points?: Array<{ lat: number; lng: number }>
}) {
  const container = useRef<HTMLDivElement>(null)
  const map = useRef<MlMap | null>(null)
  const marker = useRef<Marker | null>(null)
  const cb = useRef(onChange)
  cb.current = onChange

  useEffect(() => {
    if (!container.current || map.current) return
    const m = new maplibregl.Map({ container: container.current, style: mapStyle(), center: DF_CENTER, zoom: 11, attributionControl: { compact: true } })
    m.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right')
    m.on('click', (e) => cb.current({ lat: Number(e.lngLat.lat.toFixed(7)), lng: Number(e.lngLat.lng.toFixed(7)) }))
    map.current = m
    return () => {
      m.remove()
      map.current = null
    }
  }, [])

  useEffect(() => {
    const m = map.current
    if (!m) return
    const markers = points.map((p) => new maplibregl.Marker({ color: '#737373', scale: 0.6 }).setLngLat([p.lng, p.lat]).addTo(m))
    return () => markers.forEach((mk) => mk.remove())
  }, [points])

  useEffect(() => {
    const m = map.current
    if (!m || !value) return
    marker.current ??= new maplibregl.Marker({ color: '#FFD500' })
    marker.current.setLngLat([value.lng, value.lat]).addTo(m)
  }, [value])

  return <div ref={container} className="h-64 w-full overflow-hidden rounded-xl" role="application" aria-label="Toque no mapa para escolher o local" />
}
