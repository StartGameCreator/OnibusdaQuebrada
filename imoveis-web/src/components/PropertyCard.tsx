import { useState, type MouseEvent } from 'react'
import { Link } from 'react-router'
import { Bath, BedDouble, Car, ChevronLeft, ChevronRight, Heart, Maximize2 } from 'lucide-react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { brl, priceLabel } from '@/lib'
import { Photo } from './Photo'
import type { Card } from '@/types'

export function Features({ p, size = 15 }: { p: Pick<Card, 'area_m2' | 'bedrooms' | 'bathrooms' | 'parking' | 'suites'>; size?: number }) {
  const items = [
    p.area_m2 ? { icon: Maximize2, text: `${p.area_m2} m²`, label: 'Área' } : null,
    p.bedrooms ? { icon: BedDouble, text: `${p.bedrooms}${p.suites ? ` (${p.suites} suíte${p.suites > 1 ? 's' : ''})` : ''}`, label: 'Quartos' } : null,
    p.bathrooms ? { icon: Bath, text: String(p.bathrooms), label: 'Banheiros' } : null,
    p.parking ? { icon: Car, text: String(p.parking), label: 'Vagas' } : null,
  ].filter(Boolean) as { icon: typeof Bath; text: string; label: string }[]
  return (
    <ul className="flex flex-wrap gap-x-4 gap-y-1 text-sm text-neutral-700">
      {items.map(({ icon: Icon, text, label }) => <li key={label} className="flex items-center gap-1" title={label}><Icon size={size} className="text-neutral-500" aria-hidden="true" /><span className="sr-only">{label}: </span>{text}</li>)}
    </ul>
  )
}

export function FavoriteButton({ id, initial = false, className = '' }: { id: number; initial?: boolean; className?: string }) {
  const token = useAuthStore((s) => s.token)
  const [on, setOn] = useState(initial)
  const qc = useQueryClient()
  const m = useMutation({ mutationFn: () => api<{ data: { favorite: boolean } }>(`/imoveis/me/favorites/${id}`, { method: 'POST' }), onSuccess: (r) => { setOn(r.data.favorite); void qc.invalidateQueries({ queryKey: ['favorites'] }) } })
  const click = (e: MouseEvent) => { e.preventDefault(); e.stopPropagation(); if (!token) { window.location.href = '/entrar?volta=' + encodeURIComponent(location.pathname + location.search); return } m.mutate() }
  return (
    <button onClick={click} aria-pressed={on} aria-label={on ? 'Remover dos favoritos' : 'Salvar nos favoritos'} className={`grid size-9 place-items-center rounded-full bg-white/90 shadow hover:scale-105 ${className}`}>
      <Heart size={18} className={on ? 'fill-[#dc3c3d] text-[#dc3c3d]' : 'text-neutral-700'} />
    </button>
  )
}

/** Cartão de imóvel no padrão dos grandes portais: fotos navegáveis, preço, custos e características. */
export function PropertyCard({ p, horizontal = false, onHover }: { p: Card; horizontal?: boolean; onHover?: (id: number | null) => void }) {
  const [i, setI] = useState(0)
  const photos = p.photos.length ? p.photos : p.cover ? [p.cover] : []
  const go = (d: number) => (e: MouseEvent) => { e.preventDefault(); e.stopPropagation(); setI((x) => (x + d + photos.length) % photos.length) }
  const where = [p.neighborhood, p.region && p.region !== p.neighborhood ? p.region : null, p.municipality].filter(Boolean).join(', ')
  return (
    <article onMouseEnter={() => onHover?.(p.id)} onMouseLeave={() => onHover?.(null)}
      className={`group overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-black/5 transition-shadow hover:shadow-lg ${horizontal ? 'sm:grid sm:grid-cols-[minmax(0,44%)_1fr]' : ''}`}>
      <Link to={p.url_path} className="relative block" aria-label={p.title}>
        <Photo photo={photos[i]} sizes={horizontal ? '(min-width: 640px) 360px, 100vw' : '(min-width: 1024px) 380px, (min-width: 640px) 50vw, 100vw'} className={horizontal ? 'aspect-[4/3] sm:h-full sm:aspect-auto' : 'aspect-[4/3]'} />
        {photos.length > 1 && (
          <>
            <button onClick={go(-1)} aria-label="Foto anterior" className="absolute left-2 top-1/2 grid size-8 -translate-y-1/2 place-items-center rounded-full bg-white/90 opacity-0 shadow transition-opacity group-hover:opacity-100 focus:opacity-100"><ChevronLeft size={18} /></button>
            <button onClick={go(1)} aria-label="Próxima foto" className="absolute right-2 top-1/2 grid size-8 -translate-y-1/2 place-items-center rounded-full bg-white/90 opacity-0 shadow transition-opacity group-hover:opacity-100 focus:opacity-100"><ChevronRight size={18} /></button>
            <span className="absolute bottom-2 left-1/2 flex -translate-x-1/2 gap-1" aria-hidden="true">{photos.map((_, k) => <span key={k} className={`size-1.5 rounded-full ${k === i ? 'bg-white' : 'bg-white/50'}`} />)}</span>
          </>
        )}
        <span className="absolute left-2 top-2 flex gap-1">
          {p.featured && <span className="rounded-md bg-brand px-2 py-0.5 text-[11px] font-extrabold uppercase text-ink">Destaque</span>}
          <span className="rounded-md bg-black/70 px-2 py-0.5 text-[11px] font-bold text-white">{p.purpose === 'rent' ? 'Aluguel' : 'Venda'}</span>
        </span>
        <FavoriteButton id={p.id} className="absolute right-2 top-2" />
        {p.photos_count > 0 && <span className="absolute bottom-2 right-2 rounded bg-black/60 px-1.5 text-[11px] text-white">{p.photos_count} fotos</span>}
      </Link>
      <Link to={p.url_path} className="block space-y-2 p-4">
        <p className="text-xs font-semibold uppercase tracking-wide text-neutral-500">{p.type_label}{p.advertiser_kind === 'owner' && ' · direto com o proprietário'}</p>
        <p className="text-2xl font-black tracking-tight">{priceLabel(p.price_cents, p.purpose)}</p>
        {p.condo_fee_cents ? <p className="-mt-1 text-xs text-neutral-500">Condomínio {brl(p.condo_fee_cents)}</p> : null}
        <h3 className="line-clamp-2 font-semibold leading-snug group-hover:underline">{p.title}</h3>
        <Features p={p} />
        <p className="truncate text-sm text-neutral-500">{where}</p>
      </Link>
    </article>
  )
}

export function CardSkeleton() {
  return <div className="animate-pulse overflow-hidden rounded-2xl bg-white ring-1 ring-black/5"><div className="aspect-[4/3] bg-neutral-200" /><div className="space-y-2 p-4"><div className="h-3 w-24 rounded bg-neutral-200" /><div className="h-6 w-36 rounded bg-neutral-200" /><div className="h-4 w-full rounded bg-neutral-200" /></div></div>
}
