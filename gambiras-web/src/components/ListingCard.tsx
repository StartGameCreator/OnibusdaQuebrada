import { useState, type MouseEvent } from 'react'
import { Link } from 'react-router'
import { Heart, MapPin, Repeat2 } from 'lucide-react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { ago, priceText } from '@/lib'
import { Photo } from './Photo'
import type { Card } from '@/types'

export function FavoriteButton({ id, initial = false, className = '' }: { id: number; initial?: boolean; className?: string }) {
  const token = useAuthStore((s) => s.token)
  const [on, setOn] = useState(initial)
  const qc = useQueryClient()
  const m = useMutation({ mutationFn: () => api<{ data: { favorite: boolean } }>(`/gambiras/me/favorites/${id}`, { method: 'POST' }), onSuccess: (r) => { setOn(r.data.favorite); void qc.invalidateQueries({ queryKey: ['favorites'] }) } })
  const click = (e: MouseEvent) => { e.preventDefault(); e.stopPropagation(); if (!token) { window.location.href = '/entrar?volta=' + encodeURIComponent(location.pathname); return } m.mutate() }
  return (
    <button onClick={click} aria-pressed={on} aria-label={on ? 'Remover dos favoritos' : 'Salvar nos favoritos'} className={`grid size-9 place-items-center rounded-full bg-white/95 shadow hover:scale-105 ${className}`}>
      <Heart size={18} className={on ? 'fill-[#dc3c3d] text-[#dc3c3d]' : 'text-neutral-700'} />
    </button>
  )
}

const DEAL_BADGE: Record<string, string> = { trade: 'bg-ink text-brand', donation: 'bg-[#0aac23] text-white', service: 'bg-[#6a4ce2] text-white' }

/** Cartão no estilo dos classificados: foto quadrada, preço grande, título, bairro e quando entrou. */
export function ListingCard({ c }: { c: Card }) {
  return (
    <article className="group overflow-hidden rounded-2xl bg-white ring-1 ring-black/5 transition-shadow hover:shadow-lg">
      <Link to={c.url_path} className="block">
        <div className="relative">
          <Photo photo={c.cover} sizes="(min-width: 1024px) 260px, (min-width: 640px) 33vw, 50vw" alt={c.title} className="aspect-square" />
          {c.featured && <span className="absolute left-2 top-2 rounded bg-brand px-1.5 text-[11px] font-extrabold uppercase">Destaque</span>}
          {c.deal !== 'sale' && <span className={`absolute bottom-2 left-2 rounded px-1.5 text-[11px] font-extrabold uppercase ${DEAL_BADGE[c.deal] ?? ''}`}>{c.deal_label}</span>}
          {c.deal === 'sale' && c.accepts_trade && <span className="absolute bottom-2 left-2 flex items-center gap-1 rounded bg-ink px-1.5 text-[11px] font-extrabold uppercase text-brand"><Repeat2 size={12} /> Aceita troca</span>}
          <FavoriteButton id={c.id} className="absolute right-2 top-2" />
        </div>
        <div className="space-y-1 p-3">
          <p className={`text-xl font-black tracking-tight ${c.deal === 'donation' ? 'text-[#0a7d1b]' : ''}`}>{priceText(c)}</p>
          <h3 className="line-clamp-2 min-h-[2.5rem] text-sm leading-snug group-hover:underline">{c.title}</h3>
          <p className="flex items-center gap-1 truncate text-xs text-neutral-500"><MapPin size={12} className="shrink-0" />{c.neighborhood || c.region || c.municipality}{c.condition_label && ` · ${c.condition_label}`}</p>
          <p className="text-[11px] text-neutral-400">{ago(c.published_at)}</p>
        </div>
      </Link>
    </article>
  )
}

export function CardSkeleton() {
  return <div className="animate-pulse overflow-hidden rounded-2xl bg-white ring-1 ring-black/5"><div className="aspect-square bg-neutral-200" /><div className="space-y-2 p-3"><div className="h-5 w-20 rounded bg-neutral-200" /><div className="h-4 w-full rounded bg-neutral-200" /></div></div>
}
