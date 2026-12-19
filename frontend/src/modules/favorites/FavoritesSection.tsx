import { Link } from 'react-router'
import { Star } from 'lucide-react'
import { ArrivalsCard } from '@/modules/transit/ArrivalsCard'
import { useFavorites } from './useFavorites'

/** Favoritos na tela inicial: linhas (atalho) e pontos (com previsão de chegada). */
export function FavoritesSection() {
  const { favorites } = useFavorites()
  if (!favorites.length) return null
  const lines = favorites.filter((f) => f.type === 'line' && f.line)
  const stops = favorites.filter((f) => f.type === 'stop' && f.stop)

  return (
    <section aria-labelledby="fav" className="space-y-2">
      <h2 id="fav" className="flex items-center gap-1 text-sm font-semibold text-neutral-500"><Star size={14} /> Favoritos</h2>
      {lines.length > 0 && (
        <div className="flex flex-wrap gap-2">
          {lines.map((f) => (
            <Link key={f.id} to={`/linhas/${f.line!.id}`} className="surface flex items-center gap-2 px-3 py-2 text-sm font-semibold">
              <span className="rounded bg-ink px-1.5 text-brand">{f.line!.code}</span>
              <span className="max-w-40 truncate">{f.line!.name}</span>
            </Link>
          ))}
        </div>
      )}
      {stops.map((f) => (
        <div key={f.id} className="surface p-3">
          <p className="mb-2 text-sm font-bold">{f.stop!.name}{f.line_code ? ` · linha ${f.line_code}` : ''}</p>
          <ArrivalsCard stopId={f.stop!.id} lineId={f.line_id ?? undefined} compact />
        </div>
      ))}
    </section>
  )
}
