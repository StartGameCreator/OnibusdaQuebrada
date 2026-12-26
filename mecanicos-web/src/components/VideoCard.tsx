import { useState } from 'react'
import { Play } from 'lucide-react'
import type { Video } from '@/services/types'

/** Player oficial do YouTube (modo sem cookies). O iframe só carrega depois do toque e o endereço vem montado do servidor. */
export function VideoCard({ v, big = false, onPlay }: { v: Video; big?: boolean; onPlay?: () => void }) {
  const [on, setOn] = useState(false)
  const safe = v.embed_url.startsWith('https://www.youtube-nocookie.com/embed/')
  return (
    <figure>
      <div className={`relative overflow-hidden rounded-2xl bg-ink ${v.vertical ? 'mx-auto aspect-[9/16] max-h-[70dvh]' : 'aspect-video'}`}>
        {on && safe ? <iframe src={`${v.embed_url}${v.embed_url.includes('?') ? '&' : '?'}autoplay=1`} title={v.title} allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowFullScreen referrerPolicy="strict-origin-when-cross-origin" className="absolute inset-0 size-full" />
          : <button type="button" onClick={() => { setOn(true); onPlay?.() }} aria-label={`Assistir: ${v.title}`} className="group absolute inset-0 size-full">{v.thumbnail_url && <img src={v.thumbnail_url} alt="" loading="lazy" className="size-full object-cover opacity-85" />}<span className="absolute inset-0 grid place-items-center"><span className="grid size-16 place-items-center rounded-full bg-brand text-ink transition group-hover:scale-105"><Play className="size-7 fill-current" aria-hidden /></span></span></button>}
      </div>
      <figcaption className="mt-2"><b className={big ? 'display block text-xl' : 'block'}>{v.title}</b><span className="text-sm text-muted">{v.kind_label}</span>{v.description && <span className="mt-1 block whitespace-pre-line text-sm">{v.description}</span>}</figcaption>
    </figure>
  )
}
