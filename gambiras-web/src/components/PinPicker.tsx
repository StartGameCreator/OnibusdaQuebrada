import { useEffect, useRef } from 'react'
import maplibregl, { type Map as MlMap, type Marker } from 'maplibre-gl'
import 'maplibre-gl/dist/maplibre-gl.css'
import { DF_CENTER, mapStyle } from '@/mapStyle'

/** Toque no mapa (ou arraste o marcador) para marcar onde fica o imóvel. */
export function PinPicker({ value, center, onChange }: { value: { lat: number; lng: number } | null; center: [number, number] | null; onChange: (p: { lat: number; lng: number }) => void }) {
  const el = useRef<HTMLDivElement>(null)
  const map = useRef<MlMap | null>(null)
  const marker = useRef<Marker | null>(null)
  const cb = useRef(onChange)
  cb.current = onChange
  useEffect(() => {
    if (!el.current || map.current) return
    const m = new maplibregl.Map({ container: el.current, style: mapStyle(), center: value ? [value.lng, value.lat] : center ?? DF_CENTER, zoom: value ? 15 : 12, attributionControl: { compact: true } })
    m.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right')
    m.on('click', (e) => cb.current({ lat: Number(e.lngLat.lat.toFixed(7)), lng: Number(e.lngLat.lng.toFixed(7)) }))
    map.current = m
    return () => { m.remove(); map.current = null; marker.current = null }
  }, []) // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { if (center && !value) map.current?.flyTo({ center, zoom: 12 }) }, [center]) // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => {
    const m = map.current
    if (!m || !value) return
    if (!marker.current) {
      marker.current = new maplibregl.Marker({ color: '#171717', draggable: true }).setLngLat([value.lng, value.lat]).addTo(m)
      marker.current.on('dragend', () => { const p = marker.current!.getLngLat(); cb.current({ lat: Number(p.lat.toFixed(7)), lng: Number(p.lng.toFixed(7)) }) })
    } else marker.current.setLngLat([value.lng, value.lat])
  }, [value])
  return <div ref={el} className="h-72 w-full overflow-hidden rounded-xl" role="application" aria-label="Mapa: toque para marcar o imóvel" />
}
