import { useState } from 'react'
import { Link } from 'react-router'
import { Play } from 'lucide-react'
import { VideoPlayer } from './VideoPlayer'
import { timeAgo } from './States'
import type { Card } from '@/types'

/** Faixa "Vídeos" da capa: assiste ali mesmo; tocar em outro vídeo da lista troca o player. */
export function VideoStrip({ videos }: { videos: Card[] }) {
  const playable = videos.filter((v) => v.video)
  const [cur, setCur] = useState(0)
  if (playable.length === 0) return null
  const v = playable[Math.min(cur, playable.length - 1)]

  return (
    <section aria-labelledby="videos-h" className="rounded-2xl bg-ink p-4 text-paper sm:p-6">
      <div className="mb-4 flex items-end justify-between">
        <h2 id="videos-h" className="flex items-center gap-2 text-xl font-extrabold"><Play className="text-brand" /> Vídeos</h2>
        <Link to="/videos" className="text-sm font-semibold underline">Ver todos</Link>
      </div>
      <div className="grid gap-5 lg:grid-cols-[2fr_1fr]">
        <div className="space-y-2">
          <VideoPlayer key={v.slug} video={v.video!} poster={v.cover_url} title={v.title} />
          <Link to={`/materia/${v.slug}`} className="block text-lg font-bold leading-snug hover:underline">{v.title}</Link>
          {v.subtitle && <p className="text-sm text-neutral-300">{v.subtitle}</p>}
        </div>
        <ul className="space-y-2 lg:max-h-[28rem] lg:overflow-y-auto" aria-label="Outros vídeos">
          {playable.map((x, k) => (
            <li key={x.slug}>
              <button type="button" onClick={() => setCur(k)} aria-current={k === cur ? 'true' : undefined}
                className={`flex w-full gap-3 rounded-xl p-2 text-left ${k === cur ? 'bg-white/15' : 'hover:bg-white/10'}`}>
                <span className="relative aspect-video w-32 shrink-0 overflow-hidden rounded-lg bg-neutral-800">
                  {x.cover_url && <img src={x.cover_url} alt="" loading="lazy" className="size-full object-cover" />}
                  <Play size={18} className="absolute inset-0 m-auto text-white drop-shadow" />
                </span>
                <span className="min-w-0">
                  <span className="line-clamp-2 text-sm font-semibold">{x.title}</span>
                  <span className="text-xs text-neutral-400">{x.video?.is_live ? 'Ao vivo' : timeAgo(x.published_at)}</span>
                </span>
              </button>
            </li>
          ))}
        </ul>
      </div>
    </section>
  )
}
