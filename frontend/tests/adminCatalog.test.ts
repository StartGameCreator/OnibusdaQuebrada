import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import { GROUPS, PENDING, SECTORS, searchCatalog, sectorsFor } from '../src/modules/admin/catalog'

const read = (p: string) => readFileSync(new URL(`../src/${p}`, import.meta.url), 'utf8')
const screens = SECTORS.flatMap((s) => s.screens)
const router = read('app/router.tsx')
// Bloco "admin" do roteador: caminho → componente
const adminRoutes = [...router.slice(router.indexOf("path: 'admin'")).matchAll(/\{ path: '([^':]+)', element: s\(<(\w+) \/>\)/g)].map((m) => ({ to: `/admin/${m[1]}`, component: m[2]! }))

describe('mapa do painel de controle', () => {
  it('tem todas as telas do /admin, e só telas que existem', () => {
    const internal = screens.map((s) => s.to).filter((t) => t.startsWith('/admin')).sort()
    expect(adminRoutes.length).toBeGreaterThan(35)
    expect(internal).toEqual(adminRoutes.map((r) => r.to).sort())
  })

  it('só aponta para abas que existem na tela', () => {
    for (const s of screens.filter((x) => x.tabs)) {
      const component = adminRoutes.find((r) => r.to === s.to)!.component
      const file = router.match(new RegExp(`const ${component} = lazy\\(\\(\\) => import\\('@/([^']+)'`))![1]
      const source = read(`${file}.tsx`)
      for (const t of s.tabs!) expect(source, `${s.to} › ${t.aba}`).toMatch(new RegExp(`'${t.aba}'|\\b${t.aba}: '`))
    }
  })

  it('não repete setor e dá nome curto para o mosaico', () => {
    expect(new Set(SECTORS.map((s) => s.key)).size).toBe(SECTORS.length)
    for (const s of SECTORS) expect(s.short.length, s.key).toBeLessThanOrEqual(13)
  })

  it('liga cada fila a um setor e a uma tela do mapa', () => {
    for (const [key, p] of Object.entries(PENDING)) {
      const [path, aba] = p.to.split('?aba=')
      const screen = SECTORS.find((s) => s.key === p.sector)?.screens.find((s) => s.to === path)
      expect(screen, key).toBeDefined()
      if (aba) expect(screen!.tabs!.map((t) => t.aba), key).toContain(aba)
    }
    for (const s of SECTORS) expect(GROUPS).toContain(s.group)
  })

  it('mostra a cada papel só o que ele pode abrir', () => {
    expect(sectorsFor(['super_admin'])).toHaveLength(SECTORS.length)
    expect(sectorsFor(['radio_admin']).map((s) => s.key)).toEqual(['radio'])
    expect(sectorsFor(['passenger'])).toEqual([])
    const barber = sectorsFor(['moderator']).find((s) => s.key === 'barbeiros')!
    expect(barber.screens[0]!.tabs!.map((t) => t.aba)).toEqual(['moderacao'])
  })

  it('acha funções sem depender de acento e respeita o papel', () => {
    const all = sectorsFor(['super_admin'])
    expect(searchCatalog(all, 'musicas')[0]!.to).toBe('/admin/radio/motor?aba=musicas')
    expect(searchCatalog(all, 'FATURAS')[0]!.to).toBe('/admin/comercial?aba=faturas')
    expect(searchCatalog(all, 'aprovar cnh').map((h) => h.to)).toContain('/admin/motorista')
    expect(searchCatalog(sectorsFor(['radio_admin']), 'faturas')).toEqual([])
    expect(searchCatalog(all, '  ')).toEqual([])
  })
})
