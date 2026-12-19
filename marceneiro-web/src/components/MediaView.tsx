import { useEffect, useState } from 'react'
import { ChevronLeft, ChevronRight, Play, X } from 'lucide-react'
import { Photo } from './Photo'
import type { Media } from '@/types'

/** Miniatura de foto ou vídeo do portfólio. */
export function MediaThumb({ m, className = '' }: { m: Media; className?: string }) {
  if (m.kind === 'photo') return <Photo photo={m} sizes="(min-width: 768px) 25vw, 50vw" className={className} />
  return (
    <div className={`relative grid place-items-center bg-ink ${className}`}>
      {m.video?.thumbnail_url && <img src={m.video.thumbnail_url} alt="" loading="lazy" className="absolute inset-0 size-full object-cover opacity-70" referrerPolicy="no-referrer" />}
      <span className="relative grid size-12 place-items-center rounded-full bg-brand text-ink"><Play size={20} /></span>
      <span className="absolute bottom-1 left-1 rounded bg-black/70 px-1.5 text-[10px] font-bold text-white">{m.video?.label ?? 'Vídeo'}</span>
    </div>
  )
}

/** Visualizador em tela cheia: fotos e vídeos (o vídeo só carrega o player quando aberto). */
export function Lightbox({ items, index, onClose }: { items: Media[]; index: number; onClose: () => void }) {
  const [i, setI] = useState(index)
  useEffect(() => {
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose(); if (e.key === 'ArrowRight') setI((x) => Math.min(items.length - 1, x + 1)); if (e.key === 'ArrowLeft') setI((x) => Math.max(0, x - 1)) }
    document.addEventListener('keydown', k); document.body.style.overflow = 'hidden'
    return () => { document.removeEventListener('keydown', k); document.body.style.overflow = '' }
  }, [items.length, onClose])
  const m = items[i]
  if (!m) return null
  const vertical = m.kind === 'video' && m.video?.aspect === 'portrait'
  return (
    <div role="dialog" aria-modal="true" aria-label="Portfólio" className="fixed inset-0 z-[80] flex flex-col bg-black/95 text-white">
      <div className="flex items-center justify-between p-3"><span className="text-sm">{i + 1} / {items.length}{m.caption ? ` · ${m.caption}` : ''}</span><button onClick={onClose} aria-label="Fechar" className="rounded-full p-2 hover:bg-white/10"><X /></button></div>
      <div className="relative flex flex-1 items-center justify-center px-12 pb-6">
        {m.kind === 'photo' ? <Photo photo={m} sizes="100vw" fit="contain" eager className="h-full max-h-[80dvh] w-full bg-transparent" />
          : m.video ? <iframe src={m.video.embed_url} title={m.caption ?? 'Vídeo do portfólio'} allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowFullScreen referrerPolicy="strict-origin-when-cross-origin"
            className={`${vertical ? 'aspect-[9/16] h-[80dvh]' : 'aspect-video w-full max-w-5xl'} rounded-xl bg-black`} /> : <p>Vídeo indisponível.</p>}
        {i > 0 && <button onClick={() => setI(i - 1)} aria-label="Anterior" className="absolute left-2 rounded-full bg-white/10 p-2 hover:bg-white/20"><ChevronLeft /></button>}
        {i < items.length - 1 && <button onClick={() => setI(i + 1)} aria-label="Próxima" className="absolute right-2 rounded-full bg-white/10 p-2 hover:bg-white/20"><ChevronRight /></button>}
      </div>
    </div>
  )
}
