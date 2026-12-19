import { create } from 'zustand'
import { persist } from 'zustand/middleware'

/** Consentimento de cookies de publicidade (LGPD). AdSense só carrega com "aceito". */
interface ConsentState {
  ads: 'accepted' | 'denied' | null
  set: (v: 'accepted' | 'denied') => void
}

export const useConsent = create<ConsentState>()(
  persist((set) => ({ ads: null, set: (ads) => set({ ads }) }), { name: 'odq-consent' }),
)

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
