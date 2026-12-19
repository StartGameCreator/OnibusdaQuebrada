import type { StyleSpecification } from 'maplibre-gl'

/**
 * Estilo padrão de DESENVOLVIMENTO: tiles raster do OpenStreetMap com atribuição.
 * Os servidores tile.openstreetmap.org têm política de uso justo e NÃO servem para produção com
 * alto volume — em produção, defina VITE_MAP_STYLE_URL com um provedor de tiles contratado ou próprio.
 */
export const DEV_OSM_STYLE: StyleSpecification = {
  version: 8,
  glyphs: 'https://demotiles.maplibre.org/font/{fontstack}/{range}.pbf',
  sources: {
    osm: {
      type: 'raster',
      tiles: ['https://tile.openstreetmap.org/{z}/{x}/{y}.png'],
      tileSize: 256,
      maxzoom: 19,
      attribution: '© <a href="https://www.openstreetmap.org/copyright">Colaboradores do OpenStreetMap</a>',
    },
  },
  layers: [{ id: 'osm', type: 'raster', source: 'osm' }],
}

export const mapStyle = (): string | StyleSpecification => import.meta.env.VITE_MAP_STYLE_URL || DEV_OSM_STYLE

/** Centro inicial: Esplanada dos Ministérios, Brasília. */
export const DF_CENTER: [number, number] = [-47.8828, -15.7939]

export const LABEL_FONT = ['Open Sans Semibold']
