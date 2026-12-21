/**
 * Tags de marketing do ecossistema (ADR-089). Arquivo idêntico em todos os sites (pasta src/marketing/).
 *
 * - Os IDs vêm da API (/marketing/tags/{site}), editados pelo superadmin em Admin → Integrações de marketing.
 * - Nada carrega antes do consentimento (LGPD). "Medição" (Analytics, Clarity) e "Publicidade" (Ads, pixels) são
 *   escolhas separadas, guardadas num cookie do domínio daquebrada.app.br: a escolha vale para todos os sites.
 * - Nunca carrega nem conta página nas rotas excluídas (telas operacionais, painéis, login, links com token).
 * - A página enviada às plataformas vai sem query string nem #, para não vazar códigos de login ou tokens.
 */

const API_URL = ((import.meta.env.VITE_API_URL as string | undefined) ?? 'http://127.0.0.1:8000/api/v1').replace(/\/$/, '')
const COOKIE = 'dq_consent'
const CONSENT_EVENT = 'dq-consent'
const OPEN_EVENT = 'dq-consent-open'
const ROUTE_EVENT = 'dq-route'

export interface MarketingConfig {
  site: string
  active: boolean
  analytics: { ga4?: string; clarity?: string }
  marketing: { gtm?: string; google_ads?: string; adsense?: string; uet?: string; meta_pixel?: string; tiktok_pixel?: string; pinterest?: string; linkedin?: string; x_pixel?: string }
}
export interface Consent { analytics: boolean; marketing: boolean }

/** Rotas que nunca recebem tag, em todos os sites (prefixo de caminho). */
export const COMMON_EXCLUDE = ['/admin', '/painel', '/auth', '/entrar', '/convite', '/viagem', '/fila/', '/imprimir', '/messenger', '/mensagens', '/conversas']
// Tipos soltos de propósito: APIs globais das plataformas (gtag, fbq, ttq…)
type AnyFn = (...args: any[]) => void
type W = Window & Record<string, any>
const w = (): W => window as unknown as W

export async function fetchMarketingConfig(site: string): Promise<MarketingConfig | null> {
  try {
    const res = await fetch(`${API_URL}/marketing/tags/${encodeURIComponent(site)}`, { headers: { Accept: 'application/json' } })
    if (!res.ok) return null
    return ((await res.json()) as { data: MarketingConfig }).data
  } catch {
    return null
  }
}

export function hasAnalytics(c: MarketingConfig) { return Object.keys(c.analytics ?? {}).length > 0 }
export function hasMarketing(c: MarketingConfig) { return Object.keys(c.marketing ?? {}).length > 0 }

// ---------- consentimento ----------

function cookieDomain(): string {
  return location.hostname === 'daquebrada.app.br' || location.hostname.endsWith('.daquebrada.app.br') ? '; domain=.daquebrada.app.br' : ''
}

export function readConsent(): Consent | null {
  const m = document.cookie.match(/(?:^|;\s*)dq_consent=v1\.a([01])\.m([01])/)
  return m ? { analytics: m[1] === '1', marketing: m[2] === '1' } : null
}

export function writeConsent(c: Consent) {
  const before = readConsent()
  const secure = location.protocol === 'https:' ? '; secure' : ''
  document.cookie = `${COOKIE}=v1.a${c.analytics ? 1 : 0}.m${c.marketing ? 1 : 0}; max-age=${180 * 86400}; path=/; samesite=lax${cookieDomain()}${secure}`
  window.dispatchEvent(new CustomEvent(CONSENT_EVENT, { detail: c }))
  // Retirar um consentimento: recarrega para descarregar o que já estava rodando
  if (before && ((before.analytics && !c.analytics) || (before.marketing && !c.marketing))) location.reload()
}

export function onConsentChange(cb: (c: Consent | null) => void): () => void {
  const h = () => cb(readConsent())
  window.addEventListener(CONSENT_EVENT, h)
  return () => window.removeEventListener(CONSENT_EVENT, h)
}

/** Abre as preferências de cookies (use num link "Cookies" do rodapé ou da página de privacidade). */
export function openConsentPreferences() { window.dispatchEvent(new Event(OPEN_EVENT)) }
export function onOpenPreferences(cb: () => void): () => void {
  window.addEventListener(OPEN_EVENT, cb)
  return () => window.removeEventListener(OPEN_EVENT, cb)
}

// ---------- rotas (SPA) ----------

let historyPatched = false
/** Avisa a cada troca de página do React Router (pushState/replaceState/voltar). */
export function onRouteChange(cb: (path: string) => void): () => void {
  if (!historyPatched) {
    historyPatched = true
    for (const k of ['pushState', 'replaceState'] as const) {
      const orig = history[k].bind(history)
      history[k] = ((...args: Parameters<History['pushState']>) => { orig(...args); window.dispatchEvent(new Event(ROUTE_EVENT)) }) as History['pushState']
    }
    window.addEventListener('popstate', () => window.dispatchEvent(new Event(ROUTE_EVENT)))
  }
  const h = () => cb(location.pathname)
  window.addEventListener(ROUTE_EVENT, h)
  return () => window.removeEventListener(ROUTE_EVENT, h)
}

export function isExcluded(path: string, exclude: string[]) {
  return exclude.some((p) => (p.endsWith('/') ? path.startsWith(p) : path === p || path.startsWith(`${p}/`)))
}

// ---------- carregadores ----------

function script(src: string) {
  const s = document.createElement('script')
  s.async = true
  s.src = src
  document.head.appendChild(s)
}

const loaded = { analytics: false, marketing: false }

function gtagReady(c: Consent): AnyFn {
  const win = w()
  if (!win.gtag) {
    win.dataLayer = win.dataLayer || []
    // gtag precisa do objeto "arguments", não de um array
    win.gtag = function gtag() { win.dataLayer.push(arguments) }
    win.gtag('consent', 'default', { analytics_storage: 'denied', ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied' })
    win.gtag('js', new Date())
  }
  const g: AnyFn = win.gtag
  g('consent', 'update', {
    analytics_storage: c.analytics ? 'granted' : 'denied',
    ad_storage: c.marketing ? 'granted' : 'denied', ad_user_data: c.marketing ? 'granted' : 'denied', ad_personalization: c.marketing ? 'granted' : 'denied',
  })
  return g
}

function loadGoogle(id: string, c: Consent) {
  const g = gtagReady(c)
  if (!w().__dqGtagScript) { w().__dqGtagScript = true; script(`https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(id)}`) }
  // page_view vai à mão a cada troca de página (sem query string); a configuração não manda nada sozinha
  g('config', id, { send_page_view: false })
}

function loadAnalytics(cfg: MarketingConfig, c: Consent) {
  const a = cfg.analytics
  if (a.ga4) loadGoogle(a.ga4, c)
  if (a.clarity) {
    const win = w()
    win.clarity = win.clarity || function clarity() {
      (win.clarity.q = win.clarity.q || []).push(arguments)
    }
    script(`https://www.clarity.ms/tag/${encodeURIComponent(a.clarity)}`)
    win.clarity('consent')
  }
}

function loadMarketing(cfg: MarketingConfig, c: Consent) {
  const m = cfg.marketing
  const win = w()
  if (m.google_ads) loadGoogle(m.google_ads, c)
  if (m.gtm) {
    gtagReady(c)
    win.dataLayer.push({ 'gtm.start': Date.now(), event: 'gtm.js' })
    script(`https://www.googletagmanager.com/gtm.js?id=${encodeURIComponent(m.gtm)}`)
  }
  if (m.meta_pixel && !win.fbq) {
    const n = function fbq(...args: unknown[]) { n.callMethod ? n.callMethod(...args) : n.queue.push(args) } as AnyFn & { callMethod?: AnyFn; queue: unknown[]; push: AnyFn; loaded: boolean; version: string; disablePushState?: boolean }
    n.push = n; n.loaded = true; n.version = '2.0'; n.queue = []
    n.disablePushState = true // as páginas vão à mão (e nunca nas rotas excluídas)
    win.fbq = n; win._fbq = win._fbq || n
    script('https://connect.facebook.net/en_US/fbevents.js')
    win.fbq('init', m.meta_pixel)
  }
  if (m.tiktok_pixel && !win.ttq) {
    // Snippet oficial do TikTok, reescrito sem eval
    const ttq = (win.ttq = win.ttq || [])
    win.TiktokAnalyticsObject = 'ttq'
    ttq.methods = ['page', 'track', 'identify', 'instances', 'debug', 'on', 'off', 'once', 'ready', 'alias', 'group', 'enableCookie', 'disableCookie', 'holdConsent', 'revokeConsent', 'grantConsent']
    ttq.setAndDefer = (t: W, e: string) => { t[e] = (...args: unknown[]) => { t.push([e, ...args]) } }
    for (const k of ttq.methods as string[]) ttq.setAndDefer(ttq, k)
    ttq.instance = (t: string) => { const e = ttq._i[t] || []; for (const k of ttq.methods as string[]) ttq.setAndDefer(e, k); return e }
    ttq.load = (e: string, n?: object) => {
      const r = 'https://analytics.tiktok.com/i18n/pixel/events.js'
      ttq._i = ttq._i || {}; ttq._i[e] = []; ttq._i[e]._u = r
      ttq._t = ttq._t || {}; ttq._t[e] = Date.now()
      ttq._o = ttq._o || {}; ttq._o[e] = n || {}
      script(`${r}?sdkid=${encodeURIComponent(e)}&lib=ttq`)
    }
    ttq.load(m.tiktok_pixel)
  }
  if (m.uet) {
    win.uetq = win.uetq || []
    const s = document.createElement('script')
    s.async = true
    s.src = 'https://bat.bing.com/bat.js'
    s.onload = () => {
      const UET = win.UET as (new (o: object) => { push: AnyFn }) | undefined
      if (UET) { const q = new UET({ ti: m.uet, enableAutoSpaTracking: false, q: win.uetq }); q.push('pageLoad'); win.uetq = q }
    }
    document.head.appendChild(s)
  }
  if (m.pinterest && !win.pintrk) {
    const p = function pintrk(...args: unknown[]) { p.queue.push(Array.prototype.slice.call(args)) } as AnyFn & { queue: unknown[]; version: string }
    p.queue = []; p.version = '3.0'
    win.pintrk = p
    script('https://s.pinimg.com/ct/core.js')
    win.pintrk('load', m.pinterest)
  }
  if (m.linkedin) {
    win._linkedin_partner_id = m.linkedin
    win._linkedin_data_partner_ids = win._linkedin_data_partner_ids || []
    win._linkedin_data_partner_ids.push(m.linkedin)
    script('https://snap.licdn.com/li.lms-analytics/insight.min.js')
  }
  if (m.x_pixel && !win.twq) {
    const t = function twq(...args: unknown[]) { t.exe ? t.exe(...args) : t.queue.push(args) } as AnyFn & { exe?: AnyFn; queue: unknown[]; version: string }
    t.version = '1.1'; t.queue = []
    win.twq = t
    script('https://static.ads-twitter.com/uwt.js')
    win.twq('config', m.x_pixel)
  }
}

/** Carrega o que o consentimento permite (cada categoria uma vez só). */
export function startTags(cfg: MarketingConfig, c: Consent) {
  if (!cfg.active) return
  if (c.analytics && !loaded.analytics && hasAnalytics(cfg)) { loaded.analytics = true; loadAnalytics(cfg, c) }
  if (c.marketing && !loaded.marketing && hasMarketing(cfg)) { loaded.marketing = true; loadMarketing(cfg, c) }
}

/** Uma página vista, em todas as tags carregadas. Sem query string nem #. */
export function trackPageView(path: string) {
  const win = w()
  const url = `${location.origin}${path}`
  if (win.gtag) win.gtag('event', 'page_view', { page_location: url, page_path: path, page_title: document.title })
  if (win.dataLayer) win.dataLayer.push({ event: 'dq_page_view', page_path: path, page_location: url })
  if (win.fbq) win.fbq('track', 'PageView')
  if (win.ttq && typeof win.ttq.page === 'function') win.ttq.page()
  if (win.uetq && typeof win.uetq.push === 'function') win.uetq.push('event', 'page_view', { page_path: path })
  if (win.pintrk) win.pintrk('page')
}

/** Clarity grava a sessão: para nas rotas excluídas e volta fora delas. */
export function setRecording(on: boolean) {
  const win = w()
  if (win.clarity) win.clarity(on ? 'start' : 'stop')
}
