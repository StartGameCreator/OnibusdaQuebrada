import { describe, expect, it } from 'vitest'
import { ago, dueIn, dueLabel, moneyInput, parseMoney } from '../src/modules/atendimento/common'

describe('CRM: valores e prazos', () => {
  it('entende o valor como a pessoa digita', () => {
    expect(parseMoney('R$ 1.234,56')).toBe(123456)
    expect(parseMoney('1.500')).toBe(150000)
    expect(parseMoney('1500')).toBe(150000)
    expect(parseMoney('80,5')).toBe(8050)
    expect(parseMoney('99.90')).toBe(9990)
    expect(parseMoney(moneyInput(123456789))).toBe(123456789)
  })
  it('vazio é "não informado" e texto é inválido', () => {
    expect(parseMoney('  ')).toBeNull()
    expect(parseMoney('uns mil')).toBeUndefined()
    expect(parseMoney('1,2,3')).toBeUndefined()
    expect(parseMoney('-5')).toBeUndefined()
  })
  it('atalhos de prazo caem no dia certo', () => {
    const sexta = new Date(2026, 11, 25, 16, 20)
    expect(dueIn('hour', sexta)).toBe('2026-12-25T17:20')
    expect(dueIn('tomorrow', sexta)).toBe('2026-12-26T09:00')
    expect(dueIn('monday', sexta)).toBe('2026-12-28T09:00')
    expect(dueIn('monday', new Date(2026, 11, 28, 8))).toBe('2027-01-04T09:00')
    expect(dueIn('monday', new Date(2026, 11, 27, 8))).toBe('2026-12-28T09:00')
  })
  it('mostra o dia por nome quando está perto', () => {
    const now = new Date(2026, 11, 25, 23, 50)
    expect(dueLabel(new Date(2026, 11, 26, 0, 10).toISOString(), now)).toBe('amanhã 00:10')
    expect(dueLabel(new Date(2026, 11, 24, 9).toISOString(), now)).toBe('ontem 09:00')
    expect(dueLabel(new Date(2027, 0, 3, 9).toISOString(), now)).toBe('03/01 09:00')
    expect(ago(new Date(2026, 11, 25, 21, 40).toISOString(), now.getTime())).toBe('há 2 h')
  })
})
