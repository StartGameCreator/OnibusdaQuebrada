import { create } from 'zustand'
import { onConsentChange, readConsent, type Consent } from '@/marketing/marketing'

/**
 * Consentimento de cookies de publicidade (LGPD). AdSense só carrega com "aceito".
 * A escolha vem do aviso único de cookies do ecossistema (src/marketing, ADR-089): categoria "Publicidade".
 */
interface ConsentState { ads: 'accepted' | 'denied' | null }

const toAds = (c: Consent | null): ConsentState['ads'] => (c ? (c.marketing ? 'accepted' : 'denied') : null)

export const useConsent = create<ConsentState>()(() => ({ ads: toAds(readConsent()) }))
onConsentChange((c) => useConsent.setState({ ads: toAds(c) }))

let adsenseLoaded = false
export function loadAdsense(client: string) {
  if (adsenseLoaded || !client) return
  adsenseLoaded = true
  const s = document.createElement('script')
  s.async = true
  s.crossOrigin = 'anonymous'
  s.src = `https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=${encodeURIComponent(client)}`
  document.head.appendChild(s)
}

/** Limite de exibições por hora por espaço (controle de frequência no aparelho). */
export function underFrequencyCap(placement: string, capPerHour: number): boolean {
  try {
    const key = `odq-ad-freq-${placement}`
    const now = Date.now()
    const hits = (JSON.parse(localStorage.getItem(key) ?? '[]') as number[]).filter((t) => now - t < 3_600_000)
    if (hits.length >= capPerHour) return false
    localStorage.setItem(key, JSON.stringify([...hits, now]))
    return true
  } catch {
    return true
  }
}
