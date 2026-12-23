export type LngLat = [number, number]

export interface RouteVariant {
  direction: number
  route: { type: string; coordinates: LngLat[] } | null
  stops: Array<{ id: number; name: string; lat: number | string; lng: number | string }>
}

/** Trajeto de cada sentido que já tem desenho cadastrado. */
export function routeFeatures(variants: RouteVariant[]): GeoJSON.Feature<GeoJSON.LineString>[] {
  return variants.flatMap((v) =>
    v.route?.type === 'LineString' && v.route.coordinates.length > 1
      ? [{ type: 'Feature' as const, geometry: { type: 'LineString' as const, coordinates: v.route.coordinates }, properties: { direction: v.direction } }]
      : [],
  )
}

/** Paradas da linha, sem repetir as que servem aos dois sentidos. */
export function stopFeatures(variants: RouteVariant[]): GeoJSON.Feature<GeoJSON.Point>[] {
  const unique = new Map(variants.flatMap((v) => v.stops).map((s) => [s.id, s]))
  return [...unique.values()].map((s) => ({
    type: 'Feature' as const,
    geometry: { type: 'Point' as const, coordinates: [Number(s.lng), Number(s.lat)] },
    properties: { name: s.name },
  }))
}

/** Caixa [sudoeste, nordeste] que mostra a linha inteira. */
export function boundsOf(points: LngLat[]): [LngLat, LngLat] | null {
  if (!points.length) return null
  let [w, s] = points[0]
  let [e, n] = points[0]
  for (const [lng, lat] of points) {
    w = Math.min(w, lng); e = Math.max(e, lng)
    s = Math.min(s, lat); n = Math.max(n, lat)
  }
  return [[w, s], [e, n]]
}

export function routeBounds(variants: RouteVariant[]): [LngLat, LngLat] | null {
  return boundsOf([
    ...routeFeatures(variants).flatMap((f) => f.geometry.coordinates as LngLat[]),
    ...stopFeatures(variants).map((f) => f.geometry.coordinates as LngLat),
  ])
}
