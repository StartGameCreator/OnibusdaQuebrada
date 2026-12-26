import { useEffect, useLayoutEffect, useRef, useState, type ReactNode } from 'react'
import { Link, useLocation } from 'react-router'
import { ChevronLeft, ChevronRight, Clock, ListVideo } from 'lucide-react'
import { useCatalog } from '@/services/queries'
import { length, plural } from '@/services/format'
import { resumeAt } from '@/services/myTv'
import type { Card, EpisodeCard, Ref } from '@/services/types'
import { BARS } from './Logo'
import { LiveBadge, Rating } from './Ui'

export function useChannelColor(slug?: string | null) {
  const i = useCatalog()?.channels.findIndex((c) => c.slug === slug) ?? -1
  return BARS[i < 0 ? 0 : i % BARS.length]!
}

/** Capa 16:9. Sem imagem, entra o título sobre a cor do canal: nunca uma foto que não é do programa. */
export function Art({ src, title, channel, eager = false, className = '' }: { src: string | null; title: string; channel?: Ref | null; eager?: boolean; className?: string }) {
  const color = useChannelColor(channel?.slug)
  const [bad, setBad] = useState(false)
  useEffect(() => setBad(false), [src])
  return (
    <span className={`relative block aspect-video overflow-hidden bg-panel-2 ${className}`}>
      {src && !bad ? <img src={src} alt="" loading={eager ? 'eager' : 'lazy'} decoding="async" referrerPolicy="strict-origin-when-cross-origin" onError={() => setBad(true)} className="size-full object-cover" />
        : <span aria-hidden className="flex size-full items-end p-4"><span className="absolute inset-y-0 right-0 w-1/5" style={{ background: color }} /><span className="display line-clamp-3 max-w-[72%] text-lg">{title}</span></span>}
    </span>
  )
}

const positions = new Map<string, number>()
/** Fileira horizontal: arrasta no toque, anda com as setas do controle, tem botões no mouse e volta aonde estava. */
export function Row({ title, link, id, children }: { title: string; link?: string; id: string; children: ReactNode }) {
  const ref = useRef<HTMLUListElement>(null)
  const { key } = useLocation()
  const spot = `${key}:${id}`
  const [ends, setEnds] = useState([true, true])
  useLayoutEffect(() => { if (ref.current) ref.current.scrollLeft = positions.get(spot) ?? 0 }, [spot])
  useEffect(() => {
    const el = ref.current
    if (!el) return
    const look = () => { if (!el.isConnected || !el.clientWidth) return; positions.set(spot, el.scrollLeft); setEnds([el.scrollLeft < 8, el.scrollLeft + el.clientWidth > el.scrollWidth - 8]) }
    const ro = new ResizeObserver(look)
    ro.observe(el); el.addEventListener('scroll', look, { passive: true })
    return () => { ro.disconnect(); el.removeEventListener('scroll', look) }
  }, [spot])
  const go = (d: number) => ref.current?.scrollBy({ left: d * ref.current.clientWidth * 0.8, behavior: 'smooth' })
  const arrow = 'absolute top-0 z-10 hidden h-full w-12 place-items-center bg-night/70 opacity-0 transition-opacity group-hover/row:opacity-100 pointer-fine:grid'
  return (
    <section aria-label={title} className="py-4">
      <div className="wrap flex items-baseline justify-between gap-4"><h2 className="display text-xl sm:text-2xl">{title}</h2>{link && <Link to={link} data-spot={`${id}:mais`} className="flex min-h-11 shrink-0 items-center gap-1 whitespace-nowrap text-sm font-semibold text-muted hover:text-paper">Ver tudo <ChevronRight size={16} /></Link>}</div>
      <div className="group/row relative">
        {!ends[0] && <button type="button" tabIndex={-1} aria-hidden onClick={() => go(-1)} className={`${arrow} left-0`}><ChevronLeft /></button>}
        <ul ref={ref} data-row className="no-bar relative flex snap-x scroll-px-4 gap-3 overflow-x-auto overflow-y-hidden px-4 py-3 sm:scroll-px-8 sm:gap-4 sm:px-8 lg:scroll-px-12 lg:px-12">{children}</ul>
        {!ends[1] && <button type="button" tabIndex={-1} aria-hidden onClick={() => go(1)} className={`${arrow} right-0`}><ChevronRight /></button>}
      </div>
    </section>
  )
}

const inRow = 'w-[70vw] shrink-0 snap-start sm:w-[42vw] md:w-[30vw] lg:w-[23vw] 2xl:w-[18.5vw]'

export function ProgramCard({ p, spot, grid = false, rank, eager }: { p: Card; spot: string; grid?: boolean; rank?: number; eager?: boolean }) {
  const info = p.kind === 'series' ? plural(p.episodes ?? 0, 'episódio', 'episódios') : p.duration ? length(p.duration) : null
  return (
    <li className={grid ? '' : inRow}>
      <Link to={`/programa/${p.slug}`} data-spot={`${spot}:${p.slug}`} className="card-link block">
        <span className="card-art relative block overflow-hidden rounded-lg">
          <Art src={p.cover} title={p.title} channel={p.category} eager={eager} />
          {rank && <span className="display absolute bottom-0 left-0 rounded-tr-lg bg-night px-3 py-1 text-3xl text-brand"><span className="sr-only">Posição </span>{rank}</span>}
          {info && <span className="absolute bottom-2 right-2 inline-flex items-center gap-1 rounded bg-night/85 px-1.5 py-0.5 text-xs font-semibold">{p.kind === 'series' ? <ListVideo size={13} aria-hidden /> : <Clock size={13} aria-hidden />}{info}</span>}
        </span>
        <span className="mt-2.5 block"><span className="line-clamp-2 font-bold leading-snug">{p.title}</span><span className="mt-1 flex items-center gap-2 text-sm text-muted"><Rating value={p.rating} /><span className="truncate">{p.subcategory?.name ?? p.category?.name}</span></span>{p.sponsor && <span className="mt-1 block truncate text-xs text-muted">Patrocinado por {p.sponsor}</span>}</span>
      </Link>
    </li>
  )
}

export function ContinueCard({ e, spot, grid = false, action }: { e: EpisodeCard; spot: string; grid?: boolean; action?: ReactNode }) {
  const at = resumeAt(e), len = e.length ?? e.duration
  const single = e.program.kind === 'single'
  return (
    <li className={grid ? '' : inRow}>
      <Link to={`/programa/${e.program.slug}${single ? '' : `/${e.slug}`}`} data-spot={`${spot}:${e.id}`} className="card-link block">
        <span className="card-art relative block overflow-hidden rounded-lg"><Art src={e.cover ?? e.program.cover} title={e.title} channel={e.program.category} />
          {!!len && <span className="absolute inset-x-0 bottom-0 h-1.5 bg-white/30"><span className="block h-full bg-brand" style={{ width: `${at ? Math.min(100, (at / len) * 100) : 100}%` }} /></span>}</span>
        <span className="mt-2.5 block"><span className="line-clamp-2 font-bold leading-snug">{single ? e.program.title : e.title}</span><span className="mt-1 block truncate text-sm text-muted">{at && len ? `${/^1 min$/.test(length(len - at)) ? 'Falta' : 'Faltam'} ${length(len - at)}` : 'Já assistido'}{single ? '' : ` · ${e.program.title}`}</span></span>
      </Link>
      {action}
    </li>
  )
}

/** Cartão largo do que está acontecendo ou vai acontecer. */
export function NowCard({ to, spot, art, title, channel, badge, note, progress }: { to: string; spot: string; art: string | null; title: string; channel: Ref | null; badge: ReactNode; note: ReactNode; progress?: number }) {
  return (
    <li className={inRow}>
      <Link to={to} data-spot={spot} className="card-link block">
        <span className="card-art relative block overflow-hidden rounded-lg"><Art src={art} title={title} channel={channel} /><span className="absolute left-2 top-2">{badge}</span>{progress !== undefined && <span className="absolute inset-x-0 bottom-0 h-1.5 bg-white/30"><span className="block h-full bg-paper" style={{ width: `${progress}%` }} /></span>}</span>
        <span className="mt-2.5 block"><span className="line-clamp-2 font-bold leading-snug">{title}</span><span className="mt-1 block truncate text-sm text-muted">{note}</span></span>
      </Link>
    </li>
  )
}
export const TimeBadge = ({ children }: { children: ReactNode }) => <span className="inline-block rounded bg-night/90 px-2 py-0.5 text-sm font-bold">{children}</span>
export { LiveBadge }
