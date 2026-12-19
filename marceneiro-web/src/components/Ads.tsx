import { useEffect, useRef, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { useCatalog } from '@/lib'
import { loadAdsense, underFrequencyCap, useConsent } from './Consent'

/**
 * Anúncio do sistema de publicidade do ecossistema (ADR-069), sempre identificado. No banner, sem campanha própria,
 * entra o AdSense se a equipe ligar no espaço e a pessoa aceitar os cookies (ADR-071).
 */
interface AdItem { creative_id: number; format: string; title: string; body: string | null; image_url: string | null; coupon_code: string | null; advertiser: string; click_url: string; label: string }
interface AdPick extends Partial<AdItem> { type: 'own' | 'adsense'; client?: string; slot?: string; frequency_cap_per_hour?: number }

function useImpression(id: number | undefined, placement: string) {
  const done = useRef<number | null>(null)
  useEffect(() => {
    if (!id || done.current === id) return
    done.current = id
    void api(`/ads/${id}/impression`, { method: 'POST', body: { placement } }).catch(() => {})
  }, [id, placement])
}

function Card({ ad, placement }: { ad: AdItem; placement: string }) {
  useImpression(ad.creative_id, placement)
  return (
    <a href={ad.click_url} target="_blank" rel="noopener noreferrer sponsored" className="surface flex items-center gap-3 p-3 hover:ring-2 hover:ring-brand">
      {ad.image_url && <img src={ad.image_url} alt="" loading="lazy" className="size-16 shrink-0 rounded-lg object-cover" />}
      <span className="min-w-0">
        <span className="block text-[11px] muted">{ad.advertiser} · {ad.label || 'Patrocinado'}</span>
        <span className="block font-black leading-tight">{ad.title}</span>
        {ad.body && <span className="line-clamp-2 block text-sm muted">{ad.body}</span>}
        {ad.coupon_code && <span className="mt-1 inline-block rounded border border-dashed px-1.5 font-mono text-xs">Cupom {ad.coupon_code}</span>}
      </span>
    </a>
  )
}

/** Banner patrocinado (busca, projetos prontos). Some quando não há campanha. */
export function AdBanner({ className = '' }: { className?: string }) {
  const q = useQuery({ queryKey: ['ad', 'marceneiro_banner'], queryFn: () => api<{ data: AdPick | null }>('/ads?placement=marceneiro_banner'), staleTime: 5 * 60_000, retry: false })
  const consent = useConsent((s) => s.ads)
  const ad = q.data?.data
  const [visible, setVisible] = useState(false)
  useEffect(() => { if (ad) setVisible(underFrequencyCap('marceneiro_banner', ad.frequency_cap_per_hour ?? 6)) }, [ad])
  const isAdsense = ad?.type === 'adsense' && !!ad.client && !!ad.slot
  useEffect(() => {
    if (visible && isAdsense && consent === 'accepted') {
      loadAdsense(ad!.client!)
      try { ((window as unknown as { adsbygoogle: unknown[] }).adsbygoogle ||= []).push({}) } catch { /* bloqueador de anúncios */ }
    }
  }, [visible, isAdsense, consent, ad])
  if (!ad || !visible) return null
  if (isAdsense) {
    if (consent !== 'accepted') return null
    return <aside aria-label="Publicidade" className={className}><p className="mb-1 text-center text-[10px] font-semibold uppercase tracking-widest muted">Publicidade</p>
      <ins className="adsbygoogle block min-h-[90px]" data-ad-client={ad.client} data-ad-slot={ad.slot} data-ad-format="auto" data-full-width-responsive="true" /></aside>
  }
  if (ad.type !== 'own' || !ad.click_url || !ad.creative_id) return null
  return <aside aria-label="Publicidade" className={className}><p className="mb-1 text-center text-[10px] font-semibold uppercase tracking-widest muted">Publicidade</p><Card ad={ad as AdItem} placement="marceneiro_banner" /></aside>
}

/** Fornecedores patrocinados no painel (cotações, catálogo). Só quando a equipe ligou a publicidade de fornecedores. */
export function SupplierAds({ className = '' }: { className?: string }) {
  const on = !!useCatalog()?.supplier_ads_enabled
  const q = useQuery({ queryKey: ['ads-list', 'marceneiro_fornecedores'], queryFn: () => api<{ data: AdItem[] }>('/ads/list?placement=marceneiro_fornecedores'), enabled: on, staleTime: 5 * 60_000, retry: false })
  const ads = (q.data?.data ?? []).slice(0, 3)
  if (!on || !ads.length) return null
  return (
    <aside aria-label="Fornecedores patrocinados" className={className}>
      <p className="mb-1 text-[10px] font-semibold uppercase tracking-widest muted">Fornecedores patrocinados</p>
      <div className="grid gap-2 sm:grid-cols-3">{ads.map((a) => <Card key={a.creative_id} ad={a} placement="marceneiro_fornecedores" />)}</div>
    </aside>
  )
}
