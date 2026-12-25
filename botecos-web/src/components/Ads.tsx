import { useEffect, useRef } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import type { Sponsor } from '@/services/types'

interface Ad { type: 'own' | 'adsense'; creative_id?: number; title?: string; body?: string | null; image_url?: string | null; coupon_code?: string | null; advertiser?: string; click_url?: string; label?: string }

/** Banner do sistema de publicidade do ecossistema, sempre identificado. Sem campanha no ar, não ocupa espaço. */
export function AdBanner() {
  const q = useQuery({ queryKey: ['ad'], queryFn: () => api<{ data: Ad | null }>('/ads?placement=botecos_banner', { auth: false }), staleTime: 5 * 60_000, retry: false })
  const ad = q.data?.data
  const own = ad?.type === 'own' && ad.click_url && ad.creative_id ? ad : null
  const seen = useRef(false)
  useEffect(() => {
    if (!own || seen.current) return
    seen.current = true
    void api(`/ads/${own.creative_id}/impression`, { method: 'POST', body: { placement: 'botecos_banner' }, auth: false }).catch(() => {})
  }, [own])
  if (!own) return null
  return (
    <aside aria-label="Publicidade" className="wrap py-4">
      <a href={own.click_url} target="_blank" rel="noopener noreferrer sponsored" className="card flex items-center gap-4 overflow-hidden p-3 hover:border-wine">
        {own.image_url && <img src={own.image_url} alt="" loading="lazy" className="size-20 shrink-0 rounded-xl object-cover sm:h-24 sm:w-40" />}
        <span className="min-w-0"><span className="block text-xs text-muted">{own.label || 'Patrocinado'} · {own.advertiser}</span><span className="display block text-xl">{own.title}</span>{own.body && <span className="line-clamp-2 block text-sm text-muted">{own.body}</span>}{own.coupon_code && <span className="mt-1 inline-block rounded border border-dashed border-wood px-2 text-sm font-bold">Cupom {own.coupon_code}</span>}</span>
      </a>
    </aside>
  )
}

export function Sponsors({ list }: { list: Sponsor[] }) {
  if (!list.length) return null
  return (
    <aside aria-label="Patrocinadores" className="border-y border-line bg-paper">
      <div className="wrap py-8"><p className="mb-4 text-center text-sm font-semibold text-muted">Patrocinadores</p>
        <ul className="flex flex-wrap items-center justify-center gap-4">{list.map((s) => {
          const inner = s.logo ? <img src={s.logo} alt={s.name} loading="lazy" className={`${s.tier === 'master' ? 'h-16' : 'h-11'} max-w-44 object-contain`} /> : <span className="display text-xl">{s.name}</span>
          return <li key={s.id} title={`${s.name} · ${s.tier_label}`} className="rounded-xl bg-white px-5 py-3">{s.url ? <a href={s.url} target="_blank" rel="noopener noreferrer sponsored">{inner}</a> : inner}</li>
        })}</ul></div>
    </aside>
  )
}
