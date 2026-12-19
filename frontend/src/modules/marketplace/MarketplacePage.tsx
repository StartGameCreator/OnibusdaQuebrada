import { useEffect, type ReactNode } from 'react'
import { useLocation } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { ExternalLink, MapPin, ShoppingBag, Tag } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { Loading, PageHeader } from '@/components/States'

interface Item { title: string; subtitle?: string | null; image_url?: string | null; link_url: string; price_cents?: number | null; distance_m?: number | null; coupon_code?: string | null; kind?: string }
interface LocalOffer { creative_id: number; title: string; body: string | null; image_url: string | null; coupon_code: string | null; advertiser: string; click_url: string; label: string }
interface Marketplace { name: string; site_url: string; source: 'api' | 'manual'; featured: Item[]; nearby_stores: Item[]; marketplace_offers: Item[]; local_offers: LocalOffer[] }

const brl = (c: number) => (c / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })
const track = (target: string) => void api('/marketplace/click', { method: 'POST', body: { target } }).catch(() => {})

/** Seção "Lojas da Quebrada": acesso ao Marketplace, destaques, lojas próximas, ofertas e cupons. */
export function MarketplacePage() {
  const municipalityId = useAuthStore((s) => s.me?.municipality_id)
  const q = useQuery({ queryKey: ['marketplace', municipalityId ?? null], queryFn: () => api<{ data: Marketplace }>(`/marketplace${municipalityId ? `?municipality_id=${municipalityId}` : ''}`) })
  const { hash } = useLocation()
  useEffect(() => {
    if (hash && q.data) document.getElementById(hash.slice(1))?.scrollIntoView({ behavior: 'smooth' })
  }, [hash, q.data])
  if (q.isLoading) return <Loading />
  const m = q.data?.data
  if (!m) return null

  return (
    <>
      <PageHeader title={m.name} subtitle="Compre de quem é da quebrada" />
      <div className="space-y-5 px-4">
        <a href={m.site_url} target="_blank" rel="noopener noreferrer" onClick={() => track('site')} className="btn-primary w-full">
          <ShoppingBag size={18} /> Abrir o Marketplace <ExternalLink size={14} />
        </a>

        {m.featured.length > 0 && <Grid title="Destaques" items={m.featured} target="featured" />}
        {m.nearby_stores.length > 0 && <Grid title="Lojas perto de você" items={m.nearby_stores} target="store" icon={<MapPin size={14} />} />}
        {m.marketplace_offers.length > 0 && <Grid title="Ofertas do Marketplace" items={m.marketplace_offers} target="offer" />}

        <section id="ofertas" aria-labelledby="ofertas-h">
          <h2 id="ofertas-h" className="mb-2 flex items-center gap-1 font-bold"><Tag size={16} /> Ofertas e cupons do comércio local</h2>
          {m.local_offers.length === 0 ? <p className="text-sm text-neutral-500">Nenhuma oferta na sua região agora.</p> : (
            <ul className="space-y-2">
              {m.local_offers.map((o) => (
                <li key={o.creative_id}>
                  <a href={o.click_url} target="_blank" rel="noopener noreferrer sponsored" className="surface flex gap-3 p-3">
                    {o.image_url && <img src={o.image_url} alt="" className="size-16 rounded-xl object-cover" loading="lazy" />}
                    <span className="min-w-0">
                      <span className="text-[10px] font-semibold uppercase text-neutral-500">{o.label} · {o.advertiser}</span>
                      <span className="block font-bold">{o.title}</span>
                      {o.body && <span className="block text-sm">{o.body}</span>}
                      {o.coupon_code && <span className="mt-1 inline-block rounded border border-dashed px-2 font-mono text-xs">Cupom {o.coupon_code}</span>}
                    </span>
                  </a>
                </li>
              ))}
            </ul>
          )}
        </section>
        <p className="text-xs text-neutral-500">O Marketplace Lojas da Quebrada é uma plataforma independente; compras e pagamentos acontecem lá.</p>
      </div>
    </>
  )
}

function Grid({ title, items, target, icon }: { title: string; items: Item[]; target: string; icon?: ReactNode }) {
  return (
    <section>
      <h2 className="mb-2 flex items-center gap-1 font-bold">{icon}{title}</h2>
      <ul className="grid grid-cols-2 gap-2">
        {items.map((i, k) => (
          <li key={k}>
            <a href={i.link_url} target="_blank" rel="noopener noreferrer" onClick={() => track(target)} className="surface block overflow-hidden">
              {i.image_url && <img src={i.image_url} alt="" className="h-28 w-full object-cover" loading="lazy" />}
              <span className="block p-2 text-sm">
                <span className="block truncate font-semibold">{i.title}</span>
                {i.subtitle && <span className="block truncate text-xs text-neutral-500">{i.subtitle}</span>}
                {i.price_cents != null && <span className="block font-bold">{brl(i.price_cents)}</span>}
                {i.distance_m != null && <span className="block text-xs">{(i.distance_m / 1000).toFixed(1).replace('.', ',')} km</span>}
                {i.coupon_code && <span className="font-mono text-xs">Cupom {i.coupon_code}</span>}
              </span>
            </a>
          </li>
        ))}
      </ul>
    </section>
  )
}
