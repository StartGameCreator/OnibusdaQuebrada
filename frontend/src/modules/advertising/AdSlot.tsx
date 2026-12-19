import { useEffect, useRef, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { loadAdsense, underFrequencyCap, useConsent } from './consent'

type Ad =
  | { type: 'own'; placement: string; creative_id: number; format: string; title: string; body: string | null; image_url: string | null; coupon_code: string | null; advertiser: string; click_url: string; label: string; frequency_cap_per_hour: number }
  | { type: 'adsense'; placement: string; client: string; slot: string; label: string; frequency_cap_per_hour: number }

/**
 * Espaço publicitário discreto e sempre identificado ("Patrocinado"/"Publicidade").
 * Não é usado na área operacional. AdSense só carrega com consentimento.
 */
export function AdSlot({ placement, lineId, className = '' }: { placement: 'home_banner' | 'schedule_banner' | 'sponsored_card' | 'line_context' | 'radio'; lineId?: number; className?: string }) {
  const municipalityId = useAuthStore((s) => s.me?.municipality_id)
  const consent = useConsent((s) => s.ads)
  const q = useQuery({
    queryKey: ['ad', placement, municipalityId ?? null, lineId ?? null],
    queryFn: () => api<{ data: Ad | null }>(`/ads?placement=${placement}${municipalityId ? `&municipality_id=${municipalityId}` : ''}${lineId ? `&line_id=${lineId}` : ''}`),
    staleTime: 5 * 60_000,
  })
  const [visible, setVisible] = useState(false)
  const tracked = useRef(false)
  const ad = q.data?.data ?? null

  useEffect(() => {
    if (!ad) return
    setVisible(underFrequencyCap(placement, ad.frequency_cap_per_hour))
  }, [ad, placement])

  useEffect(() => {
    if (!visible || !ad || ad.type !== 'own' || tracked.current) return
    tracked.current = true
    void api(`/ads/${ad.creative_id}/impression`, { method: 'POST', body: { placement } }).catch(() => {})
  }, [visible, ad, placement])

  useEffect(() => {
    if (visible && ad?.type === 'adsense' && consent === 'accepted') {
      loadAdsense(ad.client)
      try { ((window as unknown as { adsbygoogle: unknown[] }).adsbygoogle ||= []).push({}) } catch { /* bloqueador de anúncios */ }
    }
  }, [visible, ad, consent])

  if (!ad || !visible) return null
  if (ad.type === 'adsense' && consent !== 'accepted') return null

  return (
    <aside aria-label={ad.label} className={`surface relative overflow-hidden ${className}`}>
      <span className="absolute right-2 top-1 z-10 rounded bg-black/60 px-1.5 text-[10px] font-semibold uppercase text-white">{ad.label}</span>
      {ad.type === 'adsense' ? (
        <ins className="adsbygoogle block min-h-[90px]" data-ad-client={ad.client} data-ad-slot={ad.slot} data-ad-format="auto" data-full-width-responsive="true" />
      ) : (
        <a href={ad.click_url} target="_blank" rel="noopener noreferrer sponsored" className="flex items-center gap-3 p-3">
          {ad.image_url && <img src={ad.image_url} alt="" className="size-16 shrink-0 rounded-xl object-cover" loading="lazy" />}
          <span className="min-w-0">
            <span className="block truncate font-bold">{ad.title}</span>
            {ad.body && <span className="block text-sm text-neutral-600 dark:text-neutral-300">{ad.body}</span>}
            {ad.coupon_code && <span className="mt-1 inline-block rounded border border-dashed px-2 font-mono text-xs">Cupom {ad.coupon_code}</span>}
            <span className="block text-xs text-neutral-500">{ad.advertiser}</span>
          </span>
        </a>
      )}
    </aside>
  )
}
