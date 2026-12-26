import { Star } from 'lucide-react'
import type { Card, GoogleMark } from '@/services/types'
import { one, plural } from '@/services/format'

/** Estrelas cheias até a nota (com meia estrela por recorte). O número sempre aparece ao lado, então as estrelas são decoração. */
export function Stars({ value, className = 'size-4' }: { value: number; className?: string }) {
  return (
    <span className="relative inline-flex shrink-0" aria-hidden>
      <span className="flex text-line">{[1, 2, 3, 4, 5].map((i) => <Star key={i} className={`${className} fill-current`} strokeWidth={0} />)}</span>
      <span className="absolute inset-y-0 left-0 flex overflow-hidden text-brand-strong" style={{ width: `${(value / 5) * 100}%` }}>{[1, 2, 3, 4, 5].map((i) => <Star key={i} className={`${className} shrink-0 fill-current`} strokeWidth={0} />)}</span>
    </span>
  )
}

/** Nota dos clientes do Da Quebrada. Nunca se mistura com a do Google. */
export function InnerRating({ w, long = false }: { w: Pick<Card, 'rating' | 'reviews'>; long?: boolean }) {
  if (w.rating == null) return <span className="text-sm text-muted">Sem avaliações ainda</span>
  return <span className="inline-flex items-center gap-1.5 text-sm"><Stars value={w.rating} /><b>{one(w.rating)}</b><span className="text-muted">({long ? `${plural(w.reviews, 'avaliação', 'avaliações')} no Da Quebrada` : w.reviews})</span></span>
}

/** Nota do Google, com a identificação que o Google exige. */
export function GoogleRating({ g }: { g: GoogleMark | null | undefined }) {
  if (g?.rating == null) return null
  return <span className="inline-flex items-center gap-1.5 text-sm"><Star className="size-4 fill-ink" strokeWidth={0} aria-hidden /><b>{one(g.rating)}</b><span className="text-muted">({g.count.toLocaleString('pt-BR')})</span><span translate="no" className="text-xs text-[#5E5E5E]">Google Maps</span></span>
}
