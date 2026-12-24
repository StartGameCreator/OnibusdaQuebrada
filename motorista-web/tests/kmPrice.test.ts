import { describe, expect, it } from 'vitest'
import { kmLimitRange, kmMax, kmNudge, withinKmLimit } from '../src/kmPrice'

describe('valor do km', () => {
  it('a régua vai até o dobro do valor atual, entre R$ 10 e R$ 50', () => {
    expect(kmMax(250)).toBe(1000)
    expect(kmMax(780)).toBe(1600)
    expect(kmMax(4000)).toBe(5000)
  })
  it('− e + andam de 10 em 10 centavos e arredondam valor quebrado', () => {
    expect(kmNudge(250, 1, 1000)).toBe(260)
    expect(kmNudge(250, -1, 1000)).toBe(240)
    expect(kmNudge(237, 1, 1000)).toBe(240)
    expect(kmNudge(237, -1, 1000)).toBe(230)
  })
  it('não sai da régua', () => {
    expect(kmNudge(10, -1, 1000)).toBe(10)
    expect(kmNudge(1000, 1, 1000)).toBe(1000)
  })
})

describe('limite do passageiro por km', () => {
  it('mostra só quem cobra até o limite', () => {
    expect([200, 250, 310].filter((v) => withinKmLimit(v, 250))).toEqual([200, 250])
    expect(withinKmLimit(9999, null)).toBe(true)
  })
  it('a régua vai do menor ao maior preço e some quando todos cobram igual', () => {
    expect(kmLimitRange([200, 310, 250], null)).toEqual({ min: 200, max: 310 })
    expect(kmLimitRange([237, 304], null)).toEqual({ min: 240, max: 310 })
    expect(kmLimitRange([200, 200], null)).toBeNull()
    expect(kmLimitRange([], 250)).toBeNull()
  })
  it('o limite escolhido continua na régua se os preços mudarem', () => {
    expect(kmLimitRange([300, 400], 250)).toEqual({ min: 250, max: 400 })
    expect(kmLimitRange([200], 250)).toEqual({ min: 200, max: 260 })
  })
})
