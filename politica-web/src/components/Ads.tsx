import { useEffect, useRef } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { usePlace } from '@/stores/regionStore'

export interface AdItem { creative_id: number; format: string; title: string; body: string | null; image_url: string | null; coupon_code: string | null; advertiser: string; click_url: string; label: string }
interface AdPick extends Partial<AdItem> { type: 'own' | 'adsense' }

/** Conta a exibição uma vez por anúncio exibido (agregado, sem identificar o leitor). */
function useImpression(id: number | undefined, placement: string) {
  const done = useRef<number | null>(null)
  useEffect(() => {
    if (!id || done.current === id) return
    done.current = id
    void api(`/ads/${id}/impression`, { method: 'POST', body: { placement } }).catch(() => {})
  }, [id, placement])
}

/** Banner do portal: só anúncios próprios, sempre identificados. Sem AdSense no portal. */
export function AdBanner({ className = '' }: { className?: string }) {
  const region = usePlace((s) => s.place)
  const q = useQuery({
    queryKey: ['ad', 'news_banner', region?.id ?? null],
    queryFn: () => api<{ data: AdPick | null }>(`/ads?placement=news_banner${region?.id ? `&municipality_id=${region.id}` : ''}`),
    staleTime: 5 * 60_000,
  })
  const ad = q.data?.data
  const own = ad?.type === 'own' && ad.click_url ? ad : null
  useImpression(own?.creative_id, 'news_banner')
  if (!own) return null
  return (
    <aside aria-label="Publicidade" className={className}>
      <p className="mb-1 text-center text-[10px] font-semibold uppercase tracking-widest text-neutral-400">Publicidade</p>
      <a href={own.click_url} target="_blank" rel="noopener noreferrer sponsored" className="flex items-center gap-4 overflow-hidden rounded-xl border border-black/10 bg-mist p-3 hover:border-brand dark:border-white/10 dark:bg-neutral-900">
        {own.image_url && <img src={own.image_url} alt="" loading="lazy" className="size-20 shrink-0 rounded-lg object-cover sm:size-24" />}
        <span className="min-w-0">
          <span className="block text-xs text-neutral-500">{own.advertiser} · {own.label ?? 'Patrocinado'}</span>
          <span className="block text-lg font-extrabold leading-tight">{own.title}</span>
          {own.body && <span className="mt-0.5 line-clamp-2 block text-sm text-neutral-600 dark:text-neutral-300">{own.body}</span>}
          {own.coupon_code && <span className="mt-1 inline-block rounded border border-dashed border-ink px-1.5 font-mono text-xs dark:border-paper">Cupom {own.coupon_code}</span>}
        </span>
      </a>
    </aside>
  )
}

/** Cards patrocinados intercalados no feed (espaço news_feed). */
export function useFeedAds() {
  const region = usePlace((s) => s.place)
  return useQuery({
    queryKey: ['ads-list', 'news_feed', region?.id ?? null],
    queryFn: () => api<{ data: AdItem[] }>(`/ads/list?placement=news_feed${region?.id ? `&municipality_id=${region.id}` : ''}`),
    staleTime: 5 * 60_000,
  }).data?.data ?? []
}

export function FeedAd({ ad }: { ad: AdItem }) {
  useImpression(ad.creative_id, 'news_feed')
  return (
    <a href={ad.click_url} target="_blank" rel="noopener noreferrer sponsored" className="grid gap-4 py-6 sm:grid-cols-[1fr_minmax(0,40%)]">
      <span className="order-2 sm:order-1">
        <span className="text-xs font-bold uppercase tracking-wide text-neutral-500">{ad.label} · {ad.advertiser}</span>
        <span className="mt-1 block text-xl font-extrabold leading-tight hover:underline sm:text-2xl">{ad.title}</span>
        {ad.body && <span className="mt-2 block text-neutral-600 dark:text-neutral-300">{ad.body}</span>}
        {ad.coupon_code && <span className="mt-2 inline-block rounded border border-dashed border-ink px-2 py-0.5 font-mono text-sm dark:border-paper">Cupom {ad.coupon_code}</span>}
      </span>
      {ad.image_url && <img src={ad.image_url} alt="" loading="lazy" className="order-1 aspect-[16/10] w-full rounded-lg object-cover sm:order-2" />}
    </a>
  )
}
