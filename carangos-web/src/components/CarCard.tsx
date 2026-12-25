import { useState, type MouseEvent } from 'react'
import { Link } from 'react-router'
import { BadgeCheck, Check, Gauge, Heart, MapPin, Repeat2, Scale, Share2, TriangleAlert } from 'lucide-react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { useCompare } from '@/stores/compareStore'
import { brl, km, years } from '@/lib'
import { FipeLine } from './FipeLine'
import { Photo } from './Photo'
import type { Card } from '@/types'

export function FavoriteButton({ id, initial = false, className = '' }: { id: number; initial?: boolean; className?: string }) {
  const token = useAuthStore((s) => s.token)
  const [on, setOn] = useState(initial)
  const qc = useQueryClient()
  const m = useMutation({ mutationFn: () => api<{ data: { favorite: boolean } }>(`/carangos/me/favorites/${id}`, { method: 'POST' }), onSuccess: (r) => { setOn(r.data.favorite); void qc.invalidateQueries({ queryKey: ['favorites'] }) } })
  const click = (e: MouseEvent) => { e.preventDefault(); e.stopPropagation(); if (!token) { window.location.href = '/entrar?volta=' + encodeURIComponent(location.pathname); return } m.mutate() }
  return (
    <button onClick={click} aria-pressed={on} aria-label={on ? 'Remover dos favoritos' : 'Salvar nos favoritos'} className={`grid size-9 place-items-center rounded-full bg-white/95 shadow hover:scale-105 ${className}`}>
      <Heart size={18} className={on ? 'fill-[#dc3c3d] text-[#dc3c3d]' : 'text-neutral-700'} />
    </button>
  )
}

export function CompareToggle({ id, className = '' }: { id: number; className?: string }) {
  const ids = useCompare((s) => s.ids)
  const toggle = useCompare((s) => s.toggle)
  const on = ids.includes(id)
  const click = (e: MouseEvent) => { e.preventDefault(); e.stopPropagation(); if (!toggle(id)) alert('Dá para comparar até 3 veículos. Tire um da comparação primeiro.') }
  return (
    <button onClick={click} aria-pressed={on} className={`inline-flex min-h-8 items-center gap-1 rounded-lg px-2 text-xs font-bold ${on ? 'bg-ink text-brand' : 'bg-mist text-ink hover:bg-neutral-200'} ${className}`}>
      <Scale size={14} /> {on ? 'Comparando' : 'Comparar'}
    </button>
  )
}

/** Compartilhar direto do cartão: folha do aparelho no celular; no computador, copia o link. */
export function ShareButton({ c, className = '' }: { c: Pick<Card, 'title' | 'price_cents' | 'url_path'>; className?: string }) {
  const [copied, setCopied] = useState(false)
  const click = (e: MouseEvent) => {
    e.preventDefault(); e.stopPropagation()
    const url = `${location.origin}${c.url_path}`
    if (navigator.share) void navigator.share({ title: c.title, text: `${c.title} · ${brl(c.price_cents)}`, url }).catch(() => {})
    else void navigator.clipboard?.writeText(url).then(() => { setCopied(true); setTimeout(() => setCopied(false), 2000) })
  }
  return (
    <button onClick={click} aria-label={copied ? 'Link copiado' : 'Compartilhar anúncio'} title={copied ? 'Link copiado!' : 'Compartilhar'} className={`grid size-9 place-items-center rounded-full bg-white/95 shadow hover:scale-105 ${className}`}>
      {copied ? <Check size={18} className="text-[#0a7d1b]" /> : <Share2 size={18} className="text-neutral-700" />}
    </button>
  )
}

/** Cartão no estilo dos portais de veículos: foto 4:3, preço grande, ano/km e loja ou particular. */
export function CarCard({ c, horizontal = false }: { c: Card; horizontal?: boolean }) {
  const where = c.neighborhood || c.region || c.municipality
  return (
    <article className={`group overflow-hidden rounded-2xl bg-white ring-1 ring-black/5 transition-shadow hover:shadow-lg ${horizontal ? 'sm:flex' : ''}`}>
      <Link to={c.url_path} className={`relative block ${horizontal ? 'sm:w-72 sm:shrink-0' : ''}`}>
        <Photo photo={c.cover} sizes="(min-width: 1024px) 300px, (min-width: 640px) 45vw, 100vw" alt={c.title} className="aspect-[4/3]" />
        {c.featured && <span className="absolute left-2 top-2 rounded bg-brand px-1.5 text-[11px] font-extrabold uppercase">Destaque</span>}
        {c.condition === 'new' && <span className="absolute bottom-2 left-2 rounded bg-ink px-1.5 text-[11px] font-extrabold uppercase text-brand">0 km</span>}
        <FavoriteButton id={c.id} className="absolute right-2 top-2" />
        <ShareButton c={c} className="absolute right-2 top-12" />
      </Link>
      <div className="flex min-w-0 flex-1 flex-col gap-1 p-3">
        <Link to={c.url_path} className="min-w-0">
          <h3 className="truncate text-[15px] font-black uppercase tracking-tight group-hover:underline">{c.brand} {c.model}</h3>
          <p className="truncate text-xs text-neutral-500">{c.version || ' '}</p>
        </Link>
        <p className="text-2xl font-black tracking-tight">{brl(c.price_cents)}</p>
        <FipeLine c={c} />
        <p className="flex flex-wrap gap-x-3 text-sm text-neutral-700"><span>{years(c)}</span><span className="flex items-center gap-1"><Gauge size={14} />{km(c.km)}</span>{c.transmission_label && <span>{c.transmission_label}</span>}</p>
        <div className="flex flex-wrap gap-1">
          {c.accepts_trade && <span className="inline-flex items-center gap-1 rounded bg-mist px-1.5 text-[11px] font-bold"><Repeat2 size={12} /> Aceita troca</span>}
          {c.history_warnings.length > 0 && <span className="inline-flex items-center gap-1 rounded bg-amber-100 px-1.5 text-[11px] font-bold text-amber-900"><TriangleAlert size={12} /> Ver histórico</span>}
        </div>
        <div className="mt-auto flex items-center justify-between gap-2 border-t border-black/5 pt-2">
          <p className="flex min-w-0 items-center gap-1 truncate text-xs text-neutral-500"><MapPin size={12} className="shrink-0" />{where}{c.dealer ? <span className="ml-1 inline-flex items-center gap-0.5 font-bold text-ink"><BadgeCheck size={12} className="text-[#0a7d1b]" /> Revenda</span> : ' · Particular'}</p>
          <CompareToggle id={c.id} />
        </div>
      </div>
    </article>
  )
}

export function CardSkeleton() {
  return <div className="animate-pulse overflow-hidden rounded-2xl bg-white ring-1 ring-black/5"><div className="aspect-[4/3] bg-neutral-200" /><div className="space-y-2 p-3"><div className="h-4 w-2/3 rounded bg-neutral-200" /><div className="h-6 w-1/2 rounded bg-neutral-200" /><div className="h-4 w-full rounded bg-neutral-200" /></div></div>
}
