import { describe, expect, it } from 'vitest'
import { entryRedirect } from '../src/app/entry'

describe('tela de entrada do app', () => {
  it('abre na seleção de linhas pelo ícone, link ou site central', () => {
    expect(entryRedirect('/', '', 'navigate')).toBe('/linhas')
    expect(entryRedirect('/', '?origem=pwa', 'navigate')).toBe('/linhas?origem=pwa')
  })

  it('não mexe em link direto nem em quem recarrega ou volta ao Início', () => {
    expect(entryRedirect('/mapa', '', 'navigate')).toBeNull()
    expect(entryRedirect('/auth/retorno', '?code=x', 'navigate')).toBeNull()
    expect(entryRedirect('/', '', 'reload')).toBeNull()
    expect(entryRedirect('/', '', 'back_forward')).toBeNull()
  })
})
