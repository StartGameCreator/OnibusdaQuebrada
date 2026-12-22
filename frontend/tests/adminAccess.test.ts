import { readdirSync, readFileSync, existsSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import { ADMIN_ROLES } from '../src/stores/authStore'

const root = new URL('../../', import.meta.url)
const sites = readdirSync(root).filter((d) => existsSync(new URL(`${d}/src/components/Drawer.tsx`, root)))
const read = (site: string, file: string) => readFileSync(new URL(`${site}/src/components/${file}`, root), 'utf8')

describe('atalho do painel no menu lateral', () => {
  it('está no menu dos 12 sites, com o mesmo arquivo', () => {
    expect(sites).toHaveLength(12)
    for (const s of sites) {
      expect(read(s, 'Drawer.tsx'), s).toContain('<AdminAccess />')
      expect(read(s, 'AdminAccess.tsx'), s).toBe(read(sites[0]!, 'AdminAccess.tsx'))
    }
  })

  it('usa os mesmos papéis que entram no /admin', () => {
    const roles = read(sites[0]!, 'AdminAccess.tsx').match(/ADMIN_ROLES = \[([^\]]+)\]/)![1]!
    expect([...roles.matchAll(/'(\w+)'/g)].map((m) => m[1])).toEqual(ADMIN_ROLES)
  })
})
