import { useEffect, useRef, useState } from 'react'
import maplibregl, { type Map as MlMap, type Marker } from 'maplibre-gl'
import 'maplibre-gl/dist/maplibre-gl.css'
import { Search } from 'lucide-react'
import { DF_CENTER, mapStyle } from '@/mapStyle'
import { priceLabel } from '@/lib'
import type { MapPoint, Purpose } from '@/types'

export interface Pin { id: number; url_path: string; price_cents: number; purpose: Purpose; title: string; bedrooms: number; area_m2: number | null; thumb: string | null; point: MapPoint | null }

/**
 * Mapa de resultados com "etiquetas de preço" (como nos grandes portais). Quando o anunciante
 * não mostra o endereço, o ponto é aproximado (o servidor já desloca ~300 m).
 */
export function MapView({ pins, highlight, onSearchArea, onOpen }: { pins: Pin[]; highlight: number | null; onSearchArea: (bbox: string) => void; onOpen: (path: string) => void }) {
  const el = useRef<HTMLDivElement>(null)
  const map = useRef<MlMap | null>(null)
  const markers = useRef<Map<number, Marker>>(new Map())
  const [moved, setMoved] = useState(false)
  const fitted = useRef(false)

  useEffect(() => {
    if (!el.current || map.current) return
    const m = new maplibregl.Map({ container: el.current, style: mapStyle(), center: DF_CENTER, zoom: 10, attributionControl: { compact: true } })
    m.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right')
    m.on('dragend', () => setMoved(true))
    m.on('zoomend', (e) => { if ((e as { originalEvent?: unknown }).originalEvent) setMoved(true) })
    map.current = m
    return () => { m.remove(); map.current = null; markers.current.clear() }
  }, [])

  useEffect(() => {
    const m = map.current
    if (!m) return
    markers.current.forEach((mk) => mk.remove())
    markers.current.clear()
    const bounds = new maplibregl.LngLatBounds()
    for (const p of pins) {
      if (!p.point) continue
      const node = document.createElement('button')
      node.type = 'button'
      node.className = 'imv-pin'
      node.textContent = priceLabel(p.price_cents, p.purpose, true).replace('/mês', '')
      node.setAttribute('aria-label', `${p.title}, ${priceLabel(p.price_cents, p.purpose)}`)
      const popup = new maplibregl.Popup({ offset: 18, closeButton: false, maxWidth: '240px' }).setDOMContent(popupNode(p, onOpen))
      const mk = new maplibregl.Marker({ element: node }).setLngLat([p.point.lng, p.point.lat]).setPopup(popup).addTo(m)
      markers.current.set(p.id, mk)
      bounds.extend([p.point.lng, p.point.lat])
    }
    if (!fitted.current && !bounds.isEmpty()) {
      m.fitBounds(bounds, { padding: 60, maxZoom: 14, duration: 0 })
      fitted.current = true
    }
  }, [pins, onOpen])

  useEffect(() => {
    markers.current.forEach((mk, id) => mk.getElement().classList.toggle('imv-pin-on', id === highlight))
  }, [highlight])

  const searchHere = () => {
    const b = map.current?.getBounds()
    if (!b) return
    onSearchArea([b.getSouth(), b.getWest(), b.getNorth(), b.getEast()].map((n) => n.toFixed(5)).join(','))
    setMoved(false)
  }

  return (
    <div className="relative size-full">
      <div ref={el} className="size-full" role="application" aria-label="Mapa dos imóveis encontrados" />
      {moved && <button onClick={searchHere} className="absolute left-1/2 top-3 flex -translate-x-1/2 items-center gap-2 rounded-full bg-ink px-4 py-2 text-sm font-bold text-paper shadow-lg"><Search size={16} /> Buscar nesta área</button>}
    </div>
  )
}

function popupNode(p: Pin, onOpen: (path: string) => void): HTMLElement {
  const a = document.createElement('a')
  a.href = p.url_path
  a.className = 'block w-56 text-ink no-underline'
  a.onclick = (e) => { e.preventDefault(); onOpen(p.url_path) }
  if (p.thumb) {
    const img = document.createElement('img')
    img.src = p.thumb
    img.alt = ''
    img.className = 'mb-2 aspect-[4/3] w-full rounded-lg object-cover'
    a.appendChild(img)
  }
  const price = document.createElement('strong')
  price.className = 'block text-base'
  price.textContent = priceLabel(p.price_cents, p.purpose)
  const t = document.createElement('span')
  t.className = 'block text-xs text-neutral-600'
  t.textContent = [p.title, p.bedrooms ? `${p.bedrooms} quartos` : '', p.area_m2 ? `${p.area_m2} m²` : ''].filter(Boolean).join(' · ')
  a.append(price, t)
  return a
}
