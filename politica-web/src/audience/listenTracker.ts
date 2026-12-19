/**
 * Medição de audiência da Rádio da Quebrada — arquivo idêntico em frontend/src/modules/radio/audience, radio-web/src/audience e news-web/src/audience.
 *
 * - Anônima: um id novo a cada "play"; nada fica guardado que identifique o aparelho.
 * - Origem: qual site/app está tocando (source) e de onde a pessoa chegou (via: utm_source ou
 *   site de referência, reduzido a uma lista fechada; a URL de referência não é enviada).
 * - Localização: só se o ouvinte aceitar o pedido da rádio E o navegador permitir. A posição é
 *   arredondada aqui no aparelho (~1 km) antes de sair; o servidor guarda só a célula aproximada.
 */

type Source = 'onibus_app' | 'radio_site' | 'news_site'
export type GeoChoice = 'granted' | 'denied' | null

interface Config { apiUrl: string; source: Source; getToken?: () => string | null }

const GEO_KEY = 'dq-radio-geo'
const VIA_KEY = 'dq-radio-via'
let cfg: Config | null = null
let session: string | null = null
let timer: ReturnType<typeof setInterval> | null = null
let coords: { lat: number; lng: number } | null = null
let coordsSent = false
const listeners = new Set<() => void>()

const store = {
  get: (k: string) => { try { return localStorage.getItem(k) } catch { return null } },
  set: (k: string, v: string | null) => { try { if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, v) } catch { /* sem armazenamento */ } },
  sget: (k: string) => { try { return sessionStorage.getItem(k) } catch { return null } },
  sset: (k: string, v: string) => { try { sessionStorage.setItem(k, v) } catch { /* sem armazenamento */ } },
}

/** De onde a pessoa chegou, calculado uma vez por visita (primeira página). */
function captureVia(): { via: string; campaign: string | null } {
  const saved = store.sget(VIA_KEY)
  if (saved) { try { return JSON.parse(saved) } catch { /* recalcula */ } }
  const p = new URLSearchParams(location.search)
  const utm = (p.get('utm_source') ?? '').toLowerCase()
  let host = ''
  try { host = document.referrer ? new URL(document.referrer).hostname.toLowerCase() : '' } catch { /* sem referência */ }
  const from = utm || host
  const rules: [RegExp, string][] = [
    [/onibus/, 'onibus'], [/radio\.daquebrada|^radio$/, 'radio'], [/noticias/, 'noticias'], [/lojasdaquebrada|^lojas$/, 'lojas'],
    [/google/, 'google'], [/facebook|fb\.|^fb$/, 'facebook'], [/instagram|^ig$/, 'instagram'], [/whatsapp|wa\.me|^wa$/, 'whatsapp'],
    [/youtube|youtu\.be/, 'youtube'], [/tiktok/, 'tiktok'], [/twitter|t\.co|^x$|x\.com/, 'x'],
  ]
  const sameSite = host !== '' && host === location.hostname
  const via = !from || sameSite ? 'direct' : rules.find(([re]) => re.test(from))?.[1] ?? 'other'
  const r = { via, campaign: p.get('utm_campaign')?.slice(0, 60) ?? null }
  store.sset(VIA_KEY, JSON.stringify(r))
  return r
}

function platform(): 'web' | 'pwa' | 'android' | 'ios' {
  const cap = (globalThis as { Capacitor?: { getPlatform?: () => string } }).Capacitor?.getPlatform?.()
  if (cap === 'android' || cap === 'ios') return cap
  return matchMedia?.('(display-mode: standalone)').matches ? 'pwa' : 'web'
}

function device(): 'mobile' | 'tablet' | 'desktop' {
  const coarse = matchMedia?.('(pointer: coarse)').matches
  if (!coarse) return 'desktop'
  return Math.min(screen.width, screen.height) >= 600 ? 'tablet' : 'mobile'
}

const uuid = () => (crypto.randomUUID ? crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
  const r = (Math.random() * 16) | 0
  return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16)
}))

async function post(path: string, body?: unknown) {
  if (!cfg) return
  const token = cfg.getToken?.()
  await fetch(`${cfg.apiUrl}${path}`, {
    method: 'POST',
    headers: { Accept: 'application/json', ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}), ...(token ? { Authorization: `Bearer ${token}` } : {}) },
    body: body !== undefined ? JSON.stringify(body) : undefined,
  }).catch(() => {})
}

/** Pede a posição ao navegador (baixa precisão) e arredonda no aparelho. */
function readPosition(): Promise<void> {
  return new Promise((resolve) => {
    if (!('geolocation' in navigator)) return resolve()
    navigator.geolocation.getCurrentPosition(
      (p) => { coords = { lat: Math.round(p.coords.latitude * 100) / 100, lng: Math.round(p.coords.longitude * 100) / 100 }; resolve() },
      (e) => { if (e.code === e.PERMISSION_DENIED) setGeoChoice('denied'); resolve() },
      { enableHighAccuracy: false, timeout: 10_000, maximumAge: 30 * 60_000 },
    )
  })
}

export function initListenTracker(c: Config) {
  cfg = c
  captureVia()
  addEventListener('pagehide', () => listenStopped())
}

export const getGeoChoice = (): GeoChoice => (store.get(GEO_KEY) as GeoChoice) ?? null

export function setGeoChoice(choice: GeoChoice) {
  store.set(GEO_KEY, choice)
  if (choice !== 'granted') coords = null
  if (choice === 'granted') void readPosition()
  listeners.forEach((l) => l())
}

/** Para componentes React: avisa quando a escolha de localização muda. */
export function subscribeGeoChoice(fn: () => void) { listeners.add(fn); return () => { listeners.delete(fn) } }

/** Chamar quando o áudio começa de fato a tocar. */
export async function listenStarted() {
  if (!cfg || session) return
  session = uuid()
  if (getGeoChoice() === 'granted' && !coords) await readPosition()
  const { via, campaign } = captureVia()
  coordsSent = !!coords
  await post('/radio/listen', { session_id: session, source: cfg.source, platform: platform(), device: device(), via, campaign, ...(coords ?? {}) })
  timer = setInterval(() => {
    if (!session) return
    const extra = coords && !coordsSent ? coords : undefined
    if (extra) coordsSent = true
    void post(`/radio/listen/${session}/beat`, extra ?? {})
  }, 60_000)
}

/** Chamar ao pausar, parar ou quando o áudio cai de vez. */
export function listenStopped() {
  if (timer) clearInterval(timer)
  timer = null
  // Fim sem corpo e sem cabeçalhos: sendBeacon funciona até com a página fechando
  if (session && cfg) {
    const url = `${cfg.apiUrl}/radio/listen/${session}/end`
    if (!navigator.sendBeacon?.(url)) void fetch(url, { method: 'POST', keepalive: true }).catch(() => {})
  }
  session = null
}
