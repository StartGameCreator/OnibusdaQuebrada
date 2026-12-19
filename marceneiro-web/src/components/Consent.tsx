import { Link } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { create } from 'zustand'
import { persist } from 'zustand/middleware'
import { api } from '@/services/api'

/** Consentimento de cookies de publicidade (LGPD). O AdSense só carrega com "aceito" (ADR-071). */
interface ConsentState { ads: 'accepted' | 'denied' | null; set: (v: 'accepted' | 'denied') => void }
export const useConsent = create<ConsentState>()(persist((set) => ({ ads: null, set: (ads) => set({ ads }) }), { name: 'mcq-consent' }))

let loaded = false
export function loadAdsense(client: string) {
  if (loaded || !client) return
  loaded = true
  const s = document.createElement('script')
  s.async = true
  s.crossOrigin = 'anonymous'
  s.src = `https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=${encodeURIComponent(client)}`
  document.head.appendChild(s)
}

export function underFrequencyCap(placement: string, capPerHour: number): boolean {
  try {
    const key = `mcq-ad-freq-${placement}`
    const now = Date.now()
    const hits = (JSON.parse(localStorage.getItem(key) ?? '[]') as number[]).filter((t) => now - t < 3_600_000)
    if (hits.length >= capPerHour) return false
    localStorage.setItem(key, JSON.stringify([...hits, now]))
    return true
  } catch {
    return true
  }
}

/** Só aparece quando o AdSense está configurado na plataforma. Recusar não tira nenhuma função. */
export function ConsentBanner() {
  const { ads, set } = useConsent()
  const cfg = useQuery({ queryKey: ['config'], queryFn: () => api<{ adsense_client_id: string | null }>('/config'), staleTime: 3_600_000, retry: false })
  if (ads !== null || !cfg.data?.adsense_client_id) return null
  return (
    <div role="dialog" aria-label="Consentimento de cookies" className="fixed inset-x-3 bottom-4 z-50 mx-auto max-w-lg rounded-2xl bg-ink p-4 text-sm text-paper shadow-xl">
      <p>Usamos cookies de parceiros (Google) para exibir anúncios que ajudam a manter o site gratuito. Você pode recusar sem perder nenhuma função. <Link to="/privacidade" className="underline">Saiba mais</Link></p>
      <div className="mt-3 grid grid-cols-2 gap-2">
        <button className="btn-ghost bg-white/15 text-paper" onClick={() => set('denied')}>Recusar</button>
        <button className="btn-primary" onClick={() => set('accepted')}>Aceitar</button>
      </div>
    </div>
  )
}
