import { describe, expect, it } from 'vitest'
import { classifyFreshness, timeAgo } from '../src/modules/maps/freshness'

const now = new Date('2026-12-01T12:00:00Z')
const ago = (s: number) => new Date(now.getTime() - s * 1000).toISOString()

describe('classifyFreshness', () => {
  it('marca como ao vivo até 30 s', () => {
    expect(classifyFreshness(ago(5), false, now)).toBe('live')
    expect(classifyFreshness(ago(30), false, now)).toBe('live')
  })
  it('marca como atrasada entre 30 s e 2 min', () => {
    expect(classifyFreshness(ago(31), false, now)).toBe('delayed')
    expect(classifyFreshness(ago(120), false, now)).toBe('delayed')
  })
  it('marca como desatualizada após 2 min, mesmo se reenviada offline', () => {
    expect(classifyFreshness(ago(121), false, now)).toBe('stale')
    expect(classifyFreshness(ago(600), true, now)).toBe('stale')
  })
  it('nunca apresenta amostra offline recente como ao vivo', () => {
    expect(classifyFreshness(ago(5), true, now)).toBe('offline_replay')
  })
})

describe('timeAgo', () => {
  it('formata segundos, minutos e horas', () => {
    expect(timeAgo(ago(12), now)).toBe('há 12 s')
    expect(timeAgo(ago(180), now)).toBe('há 3 min')
    expect(timeAgo(ago(7200), now)).toBe('há 2 h')
  })
})
