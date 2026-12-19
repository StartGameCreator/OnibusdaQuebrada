import { useCallback, useEffect, useRef, useState, type KeyboardEvent, type PointerEvent } from 'react'
import { Link } from 'react-router'
import { ChevronLeft, ChevronRight, Pause, Play } from 'lucide-react'
import { timeAgo } from './States'
import type { Card } from '@/types'

const INTERVAL = 6500

/**
 * Carrossel de destaques da capa. Dinâmico: os slides vêm da API (destaques na ordem do editor,
 * completados pelas mais recentes com imagem). Acessível: pausa ao passar o mouse, focar ou trocar
 * de aba; botão de pausa; setas, indicadores, teclado e deslizar com o dedo; sem troca automática
 * para quem prefere menos movimento.
 */
export function Carousel({ slides }: { slides: Card[] }) {
  const [i, setI] = useState(0)
  const [paused, setPaused] = useState(false)
  const [hover, setHover] = useState(false)
  const reduced = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
  const drag = useRef<{ x: number; dx: number } | null>(null)
  const [dx, setDx] = useState(0)
  const n = slides.length
  const go = useCallback((k: number) => setI(((k % n) + n) % n), [n])

  useEffect(() => {
    if (n < 2 || paused || hover || reduced) return
    const t = setInterval(() => { if (document.visibilityState === 'visible') setI((x) => (x + 1) % n) }, INTERVAL)
    return () => clearInterval(t)
  }, [n, paused, hover, reduced])
  useEffect(() => { if (i >= n) setI(0) }, [i, n])

  if (n === 0) return null

  const onKey = (e: KeyboardEvent) => {
    if (e.key === 'ArrowRight') { e.preventDefault(); go(i + 1) }
    if (e.key === 'ArrowLeft') { e.preventDefault(); go(i - 1) }
  }
  const down = (e: PointerEvent) => { if (e.pointerType !== 'mouse') drag.current = { x: e.clientX, dx: 0 } }
  const move = (e: PointerEvent) => { if (drag.current) { drag.current.dx = e.clientX - drag.current.x; setDx(drag.current.dx) } }
  const up = () => {
    if (!drag.current) return
    if (Math.abs(drag.current.dx) > 50) go(i + (drag.current.dx < 0 ? 1 : -1))
    drag.current = null
    setDx(0)
  }

  return (
    <section
      aria-roledescription="carrossel"
      aria-label="Destaques"
      className="group relative overflow-hidden rounded-2xl bg-ink text-paper"
      onMouseEnter={() => setHover(true)}
      onMouseLeave={() => setHover(false)}
      onFocus={() => setHover(true)}
      onBlur={() => setHover(false)}
      onKeyDown={onKey}
    >
      <div
        className="flex touch-pan-y"
        style={{ transform: `translateX(calc(${-i * 100}% + ${dx}px))`, transition: drag.current ? 'none' : reduced ? 'none' : 'transform 500ms ease' }}
        onPointerDown={down} onPointerMove={move} onPointerUp={up} onPointerCancel={up}
        aria-live={paused || hover ? 'polite' : 'off'}
      >
        {slides.map((a, k) => (
          <div key={a.slug} role="group" aria-roledescription="slide" aria-label={`${k + 1} de ${n}`} aria-hidden={k !== i} inert={k !== i ? true : undefined} className="relative w-full shrink-0">
            <Link to={`/materia/${a.slug}`} className="block" draggable={false} tabIndex={k === i ? 0 : -1}>
              <div className="relative aspect-[4/5] sm:aspect-[16/9]">
                {a.cover_url && <img src={a.cover_url} alt={a.cover_caption ?? ''} draggable={false} className="absolute inset-0 size-full object-cover" loading={k === 0 ? 'eager' : 'lazy'} />}
                <div className="absolute inset-0 bg-gradient-to-t from-black/90 via-black/40 to-transparent" />
                {a.format === 'video' && (
                  <span className="absolute right-4 top-4 flex items-center gap-1 rounded-full bg-brand px-3 py-1 text-xs font-extrabold uppercase text-ink">
                    <Play size={12} /> {a.video?.is_live ? 'Ao vivo' : 'Vídeo'}
                  </span>
                )}
                <div className="absolute inset-x-0 bottom-0 space-y-2 p-5 pb-12 sm:p-8 sm:pb-14">
                  <p className="flex flex-wrap items-center gap-2 text-xs font-bold uppercase tracking-wide">
                    {a.is_breaking && <span className="rounded bg-alert px-1.5">Urgente</span>}
                    {a.is_sponsored && <span className="rounded bg-white/20 px-1.5">Patrocinado</span>}
                    {a.category && <span className="text-brand">{a.category.name}</span>}
                    {a.municipality && <span className="font-medium normal-case text-neutral-300">· {a.municipality}</span>}
                  </p>
                  <h2 className="max-w-4xl text-2xl font-extrabold leading-tight tracking-tight sm:text-4xl lg:text-5xl">{a.title}</h2>
                  {a.subtitle && <p className="hidden max-w-3xl text-lg text-neutral-200 sm:block">{a.subtitle}</p>}
                  <p className="text-xs text-neutral-300">{timeAgo(a.published_at)}</p>
                </div>
              </div>
            </Link>
          </div>
        ))}
      </div>

      {n > 1 && (
        <>
          <button type="button" onClick={() => go(i - 1)} aria-label="Destaque anterior" className="absolute left-3 top-1/2 hidden -translate-y-1/2 rounded-full bg-black/50 p-2 opacity-0 transition-opacity focus:opacity-100 group-hover:opacity-100 sm:block"><ChevronLeft /></button>
          <button type="button" onClick={() => go(i + 1)} aria-label="Próximo destaque" className="absolute right-3 top-1/2 hidden -translate-y-1/2 rounded-full bg-black/50 p-2 opacity-0 transition-opacity focus:opacity-100 group-hover:opacity-100 sm:block"><ChevronRight /></button>
          <div className="absolute bottom-4 left-5 right-5 flex items-center gap-3 sm:left-8">
            {!reduced && (
              <button type="button" onClick={() => setPaused(!paused)} aria-label={paused ? 'Retomar a troca automática' : 'Pausar a troca automática'} className="rounded-full bg-black/50 p-1.5">
                {paused ? <Play size={14} /> : <Pause size={14} />}
              </button>
            )}
            <div className="flex gap-1.5" role="group" aria-label="Escolher destaque">
              {slides.map((a, k) => (
                <button key={a.slug} type="button" onClick={() => go(k)} aria-label={`Ir para o destaque ${k + 1}: ${a.title}`} aria-current={k === i ? 'true' : undefined}
                  className={`h-1.5 rounded-full transition-all ${k === i ? 'w-8 bg-brand' : 'w-3 bg-white/50 hover:bg-white/80'}`} />
              ))}
            </div>
          </div>
        </>
      )}
    </section>
  )
}
