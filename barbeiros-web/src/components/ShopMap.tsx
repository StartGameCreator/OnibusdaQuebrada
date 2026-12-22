import { useEffect, useRef } from 'react'
import maplibregl, { type StyleSpecification } from 'maplibre-gl'
import 'maplibre-gl/dist/maplibre-gl.css'

/**
 * Mapa da barbearia (OpenStreetMap + MapLibre, padrão do ecossistema). O ponto vem do cadastro:
 * lido do link do Google Meu Negócio ou marcado pelo dono. Em produção, VITE_MAP_STYLE_URL aponta
 * para o provedor de tiles; sem ele, usa os tiles do OpenStreetMap com atribuição.
 */
const OSM: StyleSpecification = {
  version: 8,
  sources: { osm: { type: 'raster', tiles: ['https://tile.openstreetmap.org/{z}/{x}/{y}.png'], tileSize: 256, maxzoom: 19,
    attribution: '© <a href="https://www.openstreetmap.org/copyright">Colaboradores do OpenStreetMap</a>' } },
  layers: [{ id: 'osm', type: 'raster', source: 'osm' }],
}

export function ShopMap({ lat, lng, name }: { lat: number; lng: number; name: string }) {
  const el = useRef<HTMLDivElement>(null)
  useEffect(() => {
    if (!el.current) return
    const m = new maplibregl.Map({ container: el.current, style: import.meta.env.VITE_MAP_STYLE_URL || OSM, center: [lng, lat], zoom: 16,
      attributionControl: { compact: true }, cooperativeGestures: true })
    m.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right')
    new maplibregl.Marker({ color: '#171717' }).setLngLat([lng, lat]).addTo(m)
    return () => m.remove()
  }, [lat, lng])
  return <div ref={el} className="h-56 w-full overflow-hidden" role="application" aria-label={`Mapa com a localização da ${name}`} />
}
