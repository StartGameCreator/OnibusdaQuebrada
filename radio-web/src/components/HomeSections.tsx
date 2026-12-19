import type { ReactNode } from 'react'
import { useEffect, useRef, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ArrowRight, Copy, ExternalLink, Megaphone, Newspaper, Play, ShoppingBag, Tag } from 'lucide-react'
import { api } from '@/services/api'
import { ECOSYSTEM } from '@/ecosystem'

interface Ad { type: 'own' | 'adsense'; creative_id?: number; title?: string; body?: string | null; image_url?: string | null; coupon_code?: string | null; advertiser?: string; click_url?: string; label?: string }
interface Offer { creative_id: number; format: string; title: string; body: string | null; image_url: string | null; coupon_code: string | null; advertiser: string; click_url: string; label: string }
interface MarketItem { title: string; subtitle?: string | null; image_url?: string | null; link_url: string; price_cents?: number | null; coupon_code?: string | null; kind?: string; distance_m?: number | null }
interface Market { name: string; site_url: string; featured: MarketItem[]; nearby_stores: MarketItem[]; marketplace_offers: MarketItem[]; local_offers: Offer[] }
interface NewsCard { slug: string; title: string; subtitle: string | null; cover_url: string | null; format?: 'article' | 'video'; category: { name: string; color: string } | null; published_at: string; is_breaking: boolean; is_sponsored: boolean }

const brl = (c: number) => (c / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })
const ago = (iso: string) => {
  const m = (Date.now() - new Date(iso).getTime()) / 60000
  return m < 60 ? `há ${Math.max(1, Math.floor(m))} min` : m < 1440 ? `há ${Math.floor(m / 60)} h` : new Date(iso).toLocaleDateString('pt-BR', { day: '2-digit', month: 'short' })
}
const safe = (u?: string | null) => (u && /^https:\/\//i.test(u) ? u : undefined)

export function SectionTitle({ id, icon: Icon, title, kicker, action }: { id: string; icon: typeof Tag; title: string; kicker?: string; action?: ReactNode }) {
  return (
    <div className="mb-4 flex items-end justify-between gap-3">
      <div>
        {kicker && <p className="text-xs font-bold uppercase tracking-widest text-hype">{kicker}</p>}
        <h2 id={id} className="flex items-center gap-2 text-2xl font-extrabold tracking-tight"><Icon className="text-brand" size={22} /> {title}</h2>
      </div>
      {action}
    </div>
  )
}

/** Banner principal do site da rádio (anúncio próprio, sempre identificado; sem AdSense aqui). */
export function SponsorBanner() {
  const q = useQuery({ queryKey: ['ad', 'radio_site_banner'], queryFn: () => api<{ data: Ad | null }>('/ads?placement=radio_site_banner'), staleTime: 5 * 60_000 })
  const ad = q.data?.data
  const seen = useRef(false)
  useEffect(() => {
    if (ad?.type === 'own' && ad.creative_id && !seen.current) {
      seen.current = true
      void api(`/ads/${ad.creative_id}/impression`, { method: 'POST', body: { placement: 'radio_site_banner' } }).catch(() => {})
    }
  }, [ad])
  if (!ad || ad.type !== 'own' || !ad.click_url) return null
  return (
    <aside aria-label="Publicidade" className="px-4">
      <a href={ad.click_url} target="_blank" rel="noopener noreferrer sponsored" className="glow relative flex items-center gap-4 overflow-hidden rounded-2xl bg-gradient-to-r from-wave/40 to-hype/30 p-4">
        <span className="absolute right-2 top-2 rounded bg-black/60 px-1.5 text-[10px] font-bold uppercase">{ad.label ?? 'Patrocinado'}</span>
        {ad.image_url && <img src={ad.image_url} alt="" className="size-20 shrink-0 rounded-xl object-cover sm:size-28" loading="lazy" />}
        <span className="min-w-0">
          <span className="block text-lg font-extrabold leading-tight sm:text-2xl">{ad.title}</span>
          {ad.body && <span className="mt-1 block text-sm text-neutral-200">{ad.body}</span>}
          <span className="mt-1 block text-xs text-neutral-300">{ad.advertiser}{ad.coupon_code && <> · cupom <b className="font-mono text-brand">{ad.coupon_code}</b></>}</span>
        </span>
      </a>
    </aside>
  )
}

/** Reportagens do portal Notícias da Quebrada. */
export function NewsSection() {
  const q = useQuery({ queryKey: ['news-latest'], queryFn: () => api<{ data: NewsCard[] }>('/news/articles?page=1'), staleTime: 5 * 60_000 })
  const items = q.data?.data ?? []
  if (items.length === 0) return null
  const [lead, ...rest] = items
  const href = (n: NewsCard) => `${ECOSYSTEM.noticias.url}/materia/${n.slug}`
  return (
    <section aria-labelledby="reportagens" className="scroll-mt-20 px-4">
      <SectionTitle id="reportagens" icon={Newspaper} kicker="Notícias da Quebrada" title="Reportagens" action={<a href={ECOSYSTEM.noticias.url} className="flex items-center gap-1 text-sm font-semibold text-brand">Ver portal <ArrowRight size={14} /></a>} />
      <div className="grid gap-4 lg:grid-cols-[1.4fr_1fr]">
        <a href={href(lead)} className="group relative block overflow-hidden rounded-2xl bg-white/5">
          {lead.cover_url && <img src={lead.cover_url} alt="" className="aspect-[16/10] w-full object-cover transition-transform duration-500 group-hover:scale-105" loading="lazy" />}
          <span className="absolute inset-0 bg-gradient-to-t from-black/90 via-black/30 to-transparent" />
          {lead.format === 'video' && <span className="absolute right-3 top-3 flex items-center gap-1 rounded-full bg-brand px-2 py-0.5 text-xs font-bold text-ink"><Play size={12} /> Vídeo</span>}
          <span className="absolute inset-x-0 bottom-0 p-4 sm:p-6">
            <span className="text-xs font-bold uppercase tracking-wide text-brand">{lead.is_breaking ? 'Urgente · ' : ''}{lead.category?.name}</span>
            <span className="mt-1 block text-xl font-extrabold leading-tight sm:text-3xl">{lead.title}</span>
            {lead.subtitle && <span className="mt-1 hidden text-sm text-neutral-300 sm:block">{lead.subtitle}</span>}
            <span className="mt-1 block text-xs text-neutral-400">{ago(lead.published_at)}</span>
          </span>
        </a>
        <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-1">
          {rest.slice(0, 4).map((n) => (
            <li key={n.slug}>
              <a href={href(n)} className="group flex gap-3 rounded-2xl bg-white/5 p-2 hover:bg-white/10">
                <span className="relative size-20 shrink-0 overflow-hidden rounded-xl bg-white/10">
                  {n.cover_url && <img src={n.cover_url} alt="" className="size-full object-cover" loading="lazy" />}
                  {n.format === 'video' && <Play size={16} className="absolute inset-0 m-auto drop-shadow" />}
                </span>
                <span className="min-w-0">
                  <span className="text-[11px] font-bold uppercase" style={{ color: n.category?.color === '#FFD500' ? undefined : n.category?.color }}>{n.category?.name}</span>
                  <span className="line-clamp-3 block text-sm font-bold leading-snug group-hover:underline">{n.title}</span>
                  <span className="text-xs text-neutral-500">{ago(n.published_at)}</span>
                </span>
              </a>
            </li>
          ))}
        </ul>
      </div>
    </section>
  )
}

function useMarket() {
  return useQuery({ queryKey: ['marketplace'], queryFn: () => api<{ data: Market }>('/marketplace'), staleTime: 5 * 60_000 })
}

function CouponButton({ code }: { code: string }) {
  const [ok, setOk] = useState(false)
  return (
    <button type="button" onClick={(e) => { e.preventDefault(); void navigator.clipboard?.writeText(code); setOk(true); setTimeout(() => setOk(false), 2000) }}
      className="mt-2 inline-flex items-center gap-1 rounded-lg border border-dashed border-brand px-2 py-1 font-mono text-xs text-brand">
      <Copy size={12} /> {ok ? 'Copiado!' : code}
    </button>
  )
}

/** Promoções: ofertas e cupons de anunciantes locais + ofertas do Lojas da Quebrada. */
export function PromosSection() {
  const q = useMarket()
  const m = q.data?.data
  const local = m?.local_offers ?? []
  const market = (m?.marketplace_offers ?? []).filter((x) => safe(x.link_url))
  if (local.length + market.length === 0) return null
  const track = () => void api('/marketplace/click', { method: 'POST', body: { target: 'offer' } }).catch(() => {})

  return (
    <section aria-labelledby="promocoes" className="scroll-mt-20">
      <div className="px-4"><SectionTitle id="promocoes" icon={Tag} kicker="Economia na quebrada" title="Promoções" /></div>
      <ul className="flex snap-x snap-mandatory gap-3 overflow-x-auto px-4 pb-2 [scrollbar-width:thin]">
        {local.map((o) => (
          <li key={`l${o.creative_id}`} className="w-64 shrink-0 snap-start">
            <a href={o.click_url} target="_blank" rel="noopener noreferrer sponsored" className="flex h-full flex-col overflow-hidden rounded-2xl bg-white/5 hover:bg-white/10">
              <span className="relative block aspect-[4/3] bg-gradient-to-br from-wave/50 to-hype/40">
                {o.image_url && <img src={o.image_url} alt="" className="size-full object-cover" loading="lazy" />}
                <span className="absolute left-2 top-2 rounded bg-black/60 px-1.5 text-[10px] font-bold uppercase">{o.label}</span>
              </span>
              <span className="flex flex-1 flex-col p-3">
                <span className="text-xs text-neutral-400">{o.advertiser}</span>
                <span className="font-bold leading-snug">{o.title}</span>
                {o.body && <span className="mt-1 line-clamp-2 text-sm text-neutral-300">{o.body}</span>}
                {o.coupon_code && <CouponButton code={o.coupon_code} />}
              </span>
            </a>
          </li>
        ))}
        {market.map((o, i) => (
          <li key={`m${i}`} className="w-64 shrink-0 snap-start">
            <a href={o.link_url} target="_blank" rel="noopener noreferrer" onClick={track} className="flex h-full flex-col overflow-hidden rounded-2xl bg-white/5 hover:bg-white/10">
              <span className="relative block aspect-[4/3] bg-white/10">
                {safe(o.image_url) && <img src={o.image_url!} alt="" className="size-full object-cover" loading="lazy" />}
                <span className="absolute left-2 top-2 flex items-center gap-1 rounded bg-brand px-1.5 text-[10px] font-bold uppercase text-ink"><ShoppingBag size={10} /> Lojas da Quebrada</span>
              </span>
              <span className="flex flex-1 flex-col p-3">
                {o.subtitle && <span className="text-xs text-neutral-400">{o.subtitle}</span>}
                <span className="font-bold leading-snug">{o.title}</span>
                {o.price_cents != null && <span className="mt-1 text-lg font-extrabold text-brand">{brl(o.price_cents)}</span>}
                {o.coupon_code && <CouponButton code={o.coupon_code} />}
              </span>
            </a>
          </li>
        ))}
      </ul>
    </section>
  )
}

/** Lojistas locais: anúncios da vitrine do site da rádio + lojas do Lojas da Quebrada. */
export function StoresSection() {
  const ads = useQuery({ queryKey: ['ads-list', 'radio_site_stores'], queryFn: () => api<{ data: Offer[] }>('/ads/list?placement=radio_site_stores'), staleTime: 5 * 60_000 })
  const m = useMarket().data?.data
  const sponsored = ads.data?.data ?? []
  const stores = [...(m?.featured ?? []).filter((x) => !x.kind || x.kind === 'store'), ...(m?.nearby_stores ?? [])].filter((x) => safe(x.link_url)).slice(0, 8)
  const track = () => void api('/marketplace/click', { method: 'POST', body: { target: 'store' } }).catch(() => {})

  return (
    <section aria-labelledby="lojistas" className="scroll-mt-20 px-4">
      <SectionTitle id="lojistas" icon={ShoppingBag} kicker="Compre de quem é daqui" title="Lojistas da quebrada"
        action={<a href={m?.site_url ?? ECOSYSTEM.lojas.url} className="flex items-center gap-1 text-sm font-semibold text-brand" onClick={() => void api('/marketplace/click', { method: 'POST', body: { target: 'site' } }).catch(() => {})}>Lojas da Quebrada <ExternalLink size={14} /></a>} />
      <ul className="grid grid-cols-2 gap-3 md:grid-cols-3 lg:grid-cols-4">
        {sponsored.map((s) => (
          <li key={`s${s.creative_id}`}>
            <a href={s.click_url} target="_blank" rel="noopener noreferrer sponsored" className="group block h-full overflow-hidden rounded-2xl bg-white/5 ring-1 ring-brand/30 hover:bg-white/10">
              <span className="relative block aspect-square bg-white/10">
                {s.image_url && <img src={s.image_url} alt="" className="size-full object-cover transition-transform group-hover:scale-105" loading="lazy" />}
                <span className="absolute left-2 top-2 rounded bg-black/60 px-1.5 text-[10px] font-bold uppercase">{s.label}</span>
              </span>
              <span className="block p-3">
                <span className="block font-bold leading-snug">{s.advertiser}</span>
                <span className="line-clamp-2 text-sm text-neutral-300">{s.title}</span>
                {s.coupon_code && <CouponButton code={s.coupon_code} />}
              </span>
            </a>
          </li>
        ))}
        {stores.map((s, i) => (
          <li key={`m${i}`}>
            <a href={s.link_url} target="_blank" rel="noopener noreferrer" onClick={track} className="group block h-full overflow-hidden rounded-2xl bg-white/5 hover:bg-white/10">
              <span className="block aspect-square bg-white/10">{safe(s.image_url) && <img src={s.image_url!} alt="" className="size-full object-cover transition-transform group-hover:scale-105" loading="lazy" />}</span>
              <span className="block p-3">
                <span className="block font-bold leading-snug">{s.title}</span>
                {s.subtitle && <span className="line-clamp-2 text-sm text-neutral-300">{s.subtitle}</span>}
                {s.distance_m != null && <span className="text-xs text-neutral-500">{(s.distance_m / 1000).toFixed(1).replace('.', ',')} km</span>}
              </span>
            </a>
          </li>
        ))}
        <li>
          <a href={ECOSYSTEM.anuncie.url} className="flex h-full min-h-48 flex-col justify-between rounded-2xl border-2 border-dashed border-brand/50 p-4 hover:bg-brand/10">
            <Megaphone className="text-brand" />
            <span>
              <span className="block text-lg font-extrabold leading-tight">Sua loja aqui</span>
              <span className="mt-1 block text-sm text-neutral-300">Anuncie para quem ouve a rádio, anda de ônibus e lê as notícias da quebrada.</span>
            </span>
            <span className="flex items-center gap-1 text-sm font-bold text-brand">Anunciar <ArrowRight size={14} /></span>
          </a>
        </li>
      </ul>
    </section>
  )
}
