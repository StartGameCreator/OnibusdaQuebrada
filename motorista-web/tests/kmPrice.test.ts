import { describe, expect, it } from 'vitest'
import { kmMax, kmNudge } from '../src/kmPrice'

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
