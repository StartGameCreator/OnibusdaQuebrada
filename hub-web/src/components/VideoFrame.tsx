import { useState } from 'react'
import { Play } from 'lucide-react'
import type { PresentationVideo } from '@/services/presentation'

/** Capa do vídeo; o player do YouTube (modo sem cookies) só carrega depois do toque. */
export function VideoFrame({ video, title, className = '' }: { video: PresentationVideo; title: string; className?: string }) {
  const [playing, setPlaying] = useState(false)
  return (
    <div className={`relative aspect-video overflow-hidden rounded-3xl bg-ink shadow-[0_30px_60px_-30px_rgb(0_0_0/0.45)] ${className}`}>
      {playing
        ? <iframe src={`${video.embed_url}&autoplay=1`} title={title} className="absolute inset-0 h-full w-full" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowFullScreen referrerPolicy="strict-origin-when-cross-origin" />
        : (
          <button type="button" onClick={() => setPlaying(true)} aria-label={`Assistir: ${title}`} className="group absolute inset-0 h-full w-full text-left focus-visible:outline-offset-[-6px]">
            <img src={video.thumbnail_url} alt="" loading="lazy" className="absolute inset-0 h-full w-full object-cover" />
            <span className="absolute inset-0 bg-gradient-to-t from-ink/80 via-ink/10 to-transparent" aria-hidden />
            <span className="absolute inset-x-0 bottom-0 flex items-center gap-3 p-4 text-paper sm:p-6">
              <span className="grid h-14 w-14 shrink-0 place-items-center rounded-full bg-brand text-ink transition-transform duration-200 group-hover:scale-105"><Play className="ml-0.5 h-6 w-6 fill-current" aria-hidden /></span>
              <span className="font-semibold leading-snug sm:text-lg">{title}</span>
            </span>
          </button>
        )}
    </div>
  )
}
