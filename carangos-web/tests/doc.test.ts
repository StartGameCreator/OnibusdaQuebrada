import { describe, expect, it } from 'vitest'
import { maskDoc, validCnpj, validCpf } from '../src/doc'

describe('CPF e CNPJ', () => {
  it('confere os dígitos do CPF', () => {
    expect(validCpf('529.982.247-25')).toBe(true)
    expect(validCpf('52998224725')).toBe(true)
    expect(validCpf('529.982.247-24')).toBe(false)
    expect(validCpf('111.111.111-11')).toBe(false)
    expect(validCpf('123')).toBe(false)
  })
  it('confere os dígitos do CNPJ', () => {
    expect(validCnpj('11.222.333/0001-81')).toBe(true)
    expect(validCnpj('11.222.333/0001-82')).toBe(false)
    expect(validCnpj('00.000.000/0000-00')).toBe(false)
  })
  it('aplica a máscara enquanto digita', () => {
    expect(maskDoc('5299822', 'cpf')).toBe('529.982.2')
    expect(maskDoc('52998224725', 'cpf')).toBe('529.982.247-25')
    expect(maskDoc('11222333000181', 'cnpj')).toBe('11.222.333/0001-81')
    expect(maskDoc('112223', 'cnpj')).toBe('11.222.3')
  })
})
