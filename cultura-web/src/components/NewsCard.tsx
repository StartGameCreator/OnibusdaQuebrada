import { ExternalLink, Landmark } from 'lucide-react'
import { API_URL } from '@/services/api'
import type { NewsItem } from '@/types'

const date = (iso: string) => new Date(iso).toLocaleDateString('pt-BR', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'America/Sao_Paulo' })

/** Notícia de site oficial: título, resumo curto e link para a íntegra no site da fonte. */
export function NewsCard({ n, compact = false }: { n: NewsItem; compact?: boolean }) {
  const where = [n.source.scope_label, n.source.municipality, n.source.uf].filter(Boolean).join(' · ')
  return (
    <article className="rounded-2xl bg-white p-4 ring-1 ring-black/5">
      <p className="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-neutral-600">
        <span className="inline-flex items-center gap-1 font-bold text-ink"><Landmark size={13} aria-hidden /> {n.source.name}</span>
        <span aria-hidden>·</span><time dateTime={n.published_at}>{date(n.published_at)}</time>
        {!compact && where && <><span aria-hidden>·</span><span>{where}</span></>}
      </p>
      <h3 className={`mt-1 font-black leading-snug ${compact ? 'text-base' : 'text-lg'}`}>
        <a href={`${API_URL}/cultura/news/${n.id}/go`} target="_blank" rel="noopener noreferrer nofollow" className="hover:underline">{n.title}</a>
      </h3>
      {!compact && n.summary && <p className="mt-1 text-sm text-neutral-700">{n.summary}</p>}
      <a href={`${API_URL}/cultura/news/${n.id}/go`} target="_blank" rel="noopener noreferrer nofollow" className="mt-2 inline-flex items-center gap-1 text-sm font-bold underline">
        Ler no site da fonte <ExternalLink size={14} aria-hidden /><span className="sr-only"> (abre em outra aba)</span>
      </a>
    </article>
  )
}
