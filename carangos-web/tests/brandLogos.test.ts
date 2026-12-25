import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import { brandLogo } from '../src/brandLogos'

const seeder = readFileSync(new URL('../../backend/database/seeders/CarangosSeeder.php', import.meta.url), 'utf8')
const slug = (s: string) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/\s+/g, '-')

describe('Logos das marcas', () => {
  it('toda marca mais buscada do cadastro inicial tem logo', () => {
    const popular = [...seeder.matchAll(/\['([^']+)', (?:\$\w+|\[[^\]]*\]), true\]/g)].map((m) => slug(m[1]))
    expect(popular).toHaveLength(11)
    expect(popular.filter((s) => !brandLogo(s))).toEqual([])
  })
  it('marca sem arquivo fica sem logo (a tela mostra as iniciais)', () => {
    expect(brandLogo('outra')).toBeUndefined()
  })
})
