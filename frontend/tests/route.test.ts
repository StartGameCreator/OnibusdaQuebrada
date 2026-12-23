import { describe, expect, it } from 'vitest'
import { routeBounds, routeFeatures, stopFeatures, type RouteVariant } from '../src/modules/maps/route'

const stop = (id: number, lng: number | string, lat: number | string) => ({ id, name: `P${id}`, lng, lat })
const ida: RouteVariant = { direction: 0, route: { type: 'LineString', coordinates: [[-47.9, -15.8], [-47.8, -15.7]] }, stops: [stop(1, '-47.95', '-15.8')] }
const volta: RouteVariant = { direction: 1, route: null, stops: [stop(1, -47.95, -15.8), stop(2, -47.85, -15.6)] }

describe('trajeto da linha no mapa', () => {
  it('desenha só os sentidos com trajeto cadastrado', () => {
    expect(routeFeatures([ida, volta])).toHaveLength(1)
    expect(routeFeatures([{ ...ida, route: { type: 'LineString', coordinates: [[-47.9, -15.8]] } }])).toHaveLength(0)
  })
  it('não repete a parada usada na ida e na volta e converte coordenada em número', () => {
    const f = stopFeatures([ida, volta])
    expect(f.map((x) => x.properties?.name)).toEqual(['P1', 'P2'])
    expect(stopFeatures([ida])[0].geometry.coordinates).toEqual([-47.95, -15.8])
  })
  it('enquadra trajeto e paradas; sem dado não enquadra', () => {
    expect(routeBounds([ida, volta])).toEqual([[-47.95, -15.8], [-47.8, -15.6]])
    expect(routeBounds([])).toBeNull()
  })
})
