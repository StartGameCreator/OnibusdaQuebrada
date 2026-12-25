import { Link } from 'react-router'
import { Award } from 'lucide-react'
import type { RankRow } from '@/services/types'
import { score } from '@/services/format'

/** Linha da classificação: posição, prato, casa e a média geral (nunca nota de jurado). */
export function RankList({ rows, byCategory = false }: { rows: RankRow[]; byCategory?: boolean }) {
  return (
    <ol className="divide-y divide-line">
      {rows.map((r) => {
        const n = byCategory ? r.category_position : r.position
        const name = <span className="display line-clamp-2 text-lg sm:text-xl">{r.place.name}</span>
        return (
          <li key={r.id} className="flex items-center gap-3 py-3 sm:gap-4">
            <span className={`display grid size-9 shrink-0 place-items-center rounded-full text-base ${n === 1 ? 'bg-brand text-ink' : n <= 3 ? 'bg-ink text-paper' : 'bg-line/60 text-ink'}`} aria-label={`${n}º lugar`}>{n}º</span>
            {r.photo ? <img src={r.photo} alt={r.dish} loading="lazy" className="size-14 shrink-0 rounded-xl object-cover sm:size-20" /> : <span className="bg-ink size-14 shrink-0 rounded-xl sm:size-20" aria-hidden />}
            <div className="min-w-0 flex-1">
              {r.place.slug ? <Link to={`/estabelecimento/${r.place.slug}`} className="hover:underline">{name}</Link> : name}
              <p className="truncate text-sm text-muted">{[r.dish, r.category].filter(Boolean).join(' · ')}</p>
              {r.awards.length > 0 && <p className="mt-0.5 flex items-center gap-1 text-sm font-semibold text-ink"><Award className="size-4 shrink-0" aria-hidden /><span className="truncate">{r.awards.join(', ')}</span></p>}
            </div>
            <b className="display shrink-0 text-2xl tabular-nums text-ink" aria-label={`Média ${score(r.score)}`}>{score(r.score)}</b>
          </li>
        )
      })}
    </ol>
  )
}
