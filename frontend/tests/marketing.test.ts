import { beforeEach, describe, expect, it, vi } from 'vitest'

// Ambiente mínimo de navegador (o vitest roda em "node")
const scripts: string[] = []
let cookie = ''
function fakeBrowser(hostname = 'noticias.daquebrada.app.br') {
  scripts.length = 0
  cookie = ''
  const win = new EventTarget() as EventTarget & Record<string, unknown>
  vi.stubGlobal('window', win)
  vi.stubGlobal('location', { hostname, protocol: 'https:', origin: `https://${hostname}`, pathname: '/', reload: vi.fn() })
  vi.stubGlobal('history', { pushState: vi.fn(), replaceState: vi.fn() })
  vi.stubGlobal('document', {
    title: 'Teste',
    get cookie() { return cookie },
    set cookie(v: string) { cookie = v.split(';')[0]; (globalThis as Record<string, unknown>).__lastCookie = v },
    createElement: () => ({}) as Record<string, unknown>,
    head: { appendChild: (s: { src: string }) => { scripts.push(s.src) } },
  })
  return win
}

const cfg = {
  site: 'noticias', active: true,
  analytics: { ga4: 'G-TESTE123', clarity: 'abc123defg' },
  marketing: { meta_pixel: '123456789012345', tiktok_pixel: 'CABCDEFGHIJ1234567' },
}

describe('tags de marketing (ADR-089)', () => {
  beforeEach(() => { vi.resetModules(); vi.unstubAllGlobals() })

  it('exclui telas operacionais, painéis e links com token', async () => {
    fakeBrowser()
    const { isExcluded, COMMON_EXCLUDE } = await import('../src/marketing/marketing')
    const ex = [...COMMON_EXCLUDE, '/operacao', '/fila']
    expect(isExcluded('/operacao', ex)).toBe(true)
    expect(isExcluded('/operacao/viagem/3', ex)).toBe(true)
    expect(isExcluded('/admin/marketing', ex)).toBe(true)
    expect(isExcluded('/auth/retorno', ex)).toBe(true)
    expect(isExcluded('/fila/abc123', ex)).toBe(true)
    expect(isExcluded('/operacoes-especiais', ex)).toBe(false)
    expect(isExcluded('/materia/tal', ex)).toBe(false)
    expect(isExcluded('/', ex)).toBe(false)
  })

  it('guarda a escolha num cookie do domínio, valendo para todos os sites', async () => {
    fakeBrowser()
    const { readConsent, writeConsent } = await import('../src/marketing/marketing')
    expect(readConsent()).toBeNull()
    writeConsent({ analytics: true, marketing: false })
    expect(readConsent()).toEqual({ analytics: true, marketing: false })
    expect(String((globalThis as Record<string, unknown>).__lastCookie)).toContain('domain=.daquebrada.app.br')
  })

  it('só carrega a categoria consentida', async () => {
    const win = fakeBrowser()
    const { startTags } = await import('../src/marketing/marketing')
    startTags(cfg, { analytics: true, marketing: false })
    expect(scripts.some((s) => s.includes('googletagmanager.com/gtag/js?id=G-TESTE123'))).toBe(true)
    expect(scripts.some((s) => s.includes('clarity.ms'))).toBe(true)
    expect(scripts.some((s) => s.includes('facebook') || s.includes('tiktok'))).toBe(false)
    expect(win.fbq).toBeUndefined()

    startTags(cfg, { analytics: true, marketing: true })
    expect(scripts.some((s) => s.includes('connect.facebook.net'))).toBe(true)
    expect(scripts.some((s) => s.includes('analytics.tiktok.com') && s.includes('CABCDEFGHIJ1234567'))).toBe(true)
    // não carrega duas vezes
    const n = scripts.length
    startTags(cfg, { analytics: true, marketing: true })
    expect(scripts.length).toBe(n)
  })

  it('nada carrega quando o site está desligado no painel', async () => {
    fakeBrowser()
    const { startTags } = await import('../src/marketing/marketing')
    startTags({ ...cfg, active: false }, { analytics: true, marketing: true })
    expect(scripts).toHaveLength(0)
  })

  it('page view vai sem query string', async () => {
    const win = fakeBrowser()
    const { startTags, trackPageView } = await import('../src/marketing/marketing')
    startTags(cfg, { analytics: true, marketing: false })
    trackPageView('/materia/tal')
    const layer = win.dataLayer as unknown[]
    const pv = layer.map((x) => Array.from(x as ArrayLike<unknown>)).find((a) => a[0] === 'event' && a[1] === 'page_view') as [string, string, { page_location: string }]
    expect(pv[2].page_location).toBe('https://noticias.daquebrada.app.br/materia/tal')
  })
})
