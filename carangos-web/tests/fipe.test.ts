import { describe, expect, it } from 'vitest'
import { fipeDiff, fipeDiffText, filterOptions, fuelFromFipe, yearsFor } from '../src/fipe'

const models = [{ code: '1', name: 'Gol 1.0 Flex 12V 5p' }, { code: '2', name: 'Gol 1.6 Flex 5p' }, { code: '3', name: 'Citroën Teste 1.6' }]

describe('Tabela FIPE', () => {
  it('filtra o modelo por palavras em qualquer ordem e sem acento', () => {
    expect(filterOptions(models, 'flex 1.0').map((m) => m.code)).toEqual(['1'])
    expect(filterOptions(models, 'CITROEN').map((m) => m.code)).toEqual(['3'])
    expect(filterOptions(models, '  ')).toHaveLength(3)
  })
  it('no anúncio, só o ano-modelo do veículo (ou 0 km)', () => {
    const years = [{ code: '32000-5', name: '0 km Flex' }, { code: '2020-1', name: '2020 Gasolina' }, { code: '2020-5', name: '2020 Flex' }, { code: '2019-5', name: '2019 Flex' }]
    expect(yearsFor(years, '2020', false).map((y) => y.code)).toEqual(['2020-1', '2020-5'])
    expect(yearsFor(years, '2027', true).map((y) => y.code)).toEqual(['32000-5'])
    expect(yearsFor(years, '', false)).toEqual([])
  })
  it('diferença para a FIPE', () => {
    expect(fipeDiffText(fipeDiff(5_500_000, 5_000_000))).toBe('10% acima da FIPE')
    expect(fipeDiffText(fipeDiff(4_000_000, 5_000_000))).toBe('20% abaixo da FIPE')
    expect(fipeDiffText(fipeDiff(5_000_000, 5_000_000))).toBe('no valor da FIPE')
    expect(fipeDiffText(fipeDiff(37_000_000, 37_106_300))).toBe('menos de 1% abaixo da FIPE')
    expect(fipeDiffText(fipeDiff(5_001_000, 5_000_000))).toBe('menos de 1% acima da FIPE')
  })
  it('combustível do anúncio vem do ano escolhido na FIPE', () => {
    expect(['2020 Flex', '2015 Gasolina', '1990 Álcool', '2022 Diesel', '2024 Elétrico', '2024 Híbrido', '2024'].map(fuelFromFipe)).toEqual(['flex', 'gasoline', 'ethanol', 'diesel', 'electric', 'hybrid', null])
  })
})
