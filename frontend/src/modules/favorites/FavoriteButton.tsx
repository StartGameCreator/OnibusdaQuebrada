import { Star } from 'lucide-react'
import { useFavorites } from './useFavorites'

export function FavoriteButton({ type, refId, lineId, className = '' }: { type: 'line' | 'stop'; refId: number; lineId?: number; className?: string }) {
  const { isFavorite, toggle, busy } = useFavorites()
  const on = isFavorite(type, refId)
  return (
    <button
      onClick={() => toggle(type, refId, lineId)}
      disabled={busy}
      aria-pressed={on}
      aria-label={on ? 'Remover dos favoritos' : 'Adicionar aos favoritos'}
      className={`btn-ghost min-h-10 px-2 ${className}`}
    >
      <Star size={18} className={on ? 'fill-brand text-brand' : ''} />
    </button>
  )
}
