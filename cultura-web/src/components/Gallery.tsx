import { useEffect, useRef, useState } from 'react'
import { ChevronLeft, ChevronRight, Grid3x3, X } from 'lucide-react'
import { Photo } from './Photo'
import type { Photo as P } from '@/types'

/** Galeria: mosaico (1 grande + 4) no desktop, carrossel no celular, tela cheia com teclado e toque. */
export function Gallery({ photos, title }: { photos: P[]; title: string }) {
  const [open, setOpen] = useState<number | null>(null)
  const [i, setI] = useState(0)
  if (photos.length === 0) return <div className="grid aspect-[16/9] place-items-center rounded-2xl bg-mist text-neutral-500">Sem fotos</div>
  return (
    <>
      <div className="relative hidden h-[460px] grid-cols-4 grid-rows-2 gap-2 overflow-hidden rounded-2xl md:grid">
        {photos.slice(0, 5).map((p, k) => (
          <button key={p.id} onClick={() => setOpen(k)} className={`relative ${k === 0 ? 'col-span-2 row-span-2' : ''}`} aria-label={`Abrir foto ${k + 1} de ${photos.length}`}>
            <Photo photo={p} eager={k === 0} sizes={k === 0 ? '(min-width: 1280px) 640px, 50vw' : '320px'} alt={k === 0 ? title : ''} className="size-full transition-opacity hover:opacity-90" />
          </button>
        ))}
        <button onClick={() => setOpen(0)} className="absolute bottom-3 right-3 flex items-center gap-2 rounded-lg bg-white px-3 py-2 text-sm font-bold shadow"><Grid3x3 size={16} /> Ver as {photos.length} fotos</button>
      </div>
      <div className="relative md:hidden">
        <Photo photo={photos[i]} eager sizes="100vw" alt={title} className="aspect-[4/3]" />
        <button onClick={() => setOpen(i)} className="absolute inset-0" aria-label="Abrir fotos em tela cheia" />
        {photos.length > 1 && <>
          <button onClick={() => setI((i - 1 + photos.length) % photos.length)} aria-label="Foto anterior" className="absolute left-2 top-1/2 grid size-9 -translate-y-1/2 place-items-center rounded-full bg-white/90 shadow"><ChevronLeft /></button>
          <button onClick={() => setI((i + 1) % photos.length)} aria-label="Próxima foto" className="absolute right-2 top-1/2 grid size-9 -translate-y-1/2 place-items-center rounded-full bg-white/90 shadow"><ChevronRight /></button>
        </>}
        <span className="absolute bottom-2 right-2 rounded bg-black/60 px-2 py-0.5 text-xs text-white">{i + 1}/{photos.length}</span>
      </div>
      {open !== null && <Lightbox photos={photos} start={open} onClose={() => setOpen(null)} />}
    </>
  )
}

function Lightbox({ photos, start, onClose }: { photos: P[]; start: number; onClose: () => void }) {
  const [i, setI] = useState(start)
  const touch = useRef<number | null>(null)
  const go = (d: number) => setI((x) => (x + d + photos.length) % photos.length)
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose(); if (e.key === 'ArrowLeft') go(-1); if (e.key === 'ArrowRight') go(1) }
    document.addEventListener('keydown', onKey)
    document.body.style.overflow = 'hidden'
    return () => { document.removeEventListener('keydown', onKey); document.body.style.overflow = '' }
  }) // eslint-disable-line react-hooks/exhaustive-deps
  const p = photos[i]
  return (
    <div role="dialog" aria-modal="true" aria-label="Fotos do imóvel" className="fixed inset-0 z-[80] flex flex-col bg-black text-white"
      onTouchStart={(e) => { touch.current = e.touches[0].clientX }} onTouchEnd={(e) => { if (touch.current === null) return; const dx = e.changedTouches[0].clientX - touch.current; if (Math.abs(dx) > 50) go(dx < 0 ? 1 : -1); touch.current = null }}>
      <div className="flex items-center justify-between p-3"><span className="text-sm">{i + 1} de {photos.length}{p.caption && ` · ${p.caption}`}</span><button autoFocus onClick={onClose} aria-label="Fechar" className="rounded-full p-2 hover:bg-white/10"><X /></button></div>
      <div className="relative min-h-0 flex-1">
        <Photo photo={p} sizes="100vw" fit="contain" className="size-full !bg-black" eager />
        <button onClick={() => go(-1)} aria-label="Foto anterior" className="absolute left-3 top-1/2 grid size-12 -translate-y-1/2 place-items-center rounded-full bg-white/15 hover:bg-white/25"><ChevronLeft size={28} /></button>
        <button onClick={() => go(1)} aria-label="Próxima foto" className="absolute right-3 top-1/2 grid size-12 -translate-y-1/2 place-items-center rounded-full bg-white/15 hover:bg-white/25"><ChevronRight size={28} /></button>
      </div>
      <div className="flex gap-1.5 overflow-x-auto p-2">
        {photos.map((ph, k) => <button key={ph.id} onClick={() => setI(k)} aria-label={`Foto ${k + 1}`} className={`h-14 w-20 shrink-0 overflow-hidden rounded ${k === i ? 'ring-2 ring-brand' : 'opacity-60'}`}>{ph.thumb && <img src={ph.thumb} alt="" className="size-full object-cover" loading="lazy" />}</button>)}
      </div>
    </div>
  )
}
