import type { ReactNode } from 'react'
import { Link } from 'react-router'
import { Calendar, Camera, Heart, Images, MapPin, PlayCircle, Ticket } from 'lucide-react'
import { day, dayNum, hour, monthShort, weekday } from '@/lib'
import type { Coverage, EventCard, Photo } from '@/types'

/** Imagem WebP com miniatura borrada enquanto carrega. */
export function Img({ p, sizes = '(min-width:1024px) 33vw, 100vw', className = '', alt = '', eager = false }: { p: Photo; sizes?: string; className?: string; alt?: string; eager?: boolean }) {
  return (
    <img src={p.url ?? undefined} srcSet={p.srcset || undefined} sizes={sizes} alt={alt || p.caption || ''} loading={eager ? 'eager' : 'lazy'} decoding="async"
      style={p.placeholder ? { backgroundImage: `url(${p.placeholder})`, backgroundSize: 'cover' } : undefined} className={className} />
  )
}

export function CoverageCard({ c, big = false }: { c: Coverage; big?: boolean }) {
  return (
    <Link to={c.url_path} className="group block overflow-hidden rounded-2xl bg-neutral-900 ring-1 ring-white/10 transition hover:ring-brand">
      <div className={`relative overflow-hidden ${big ? 'aspect-[16/10]' : 'aspect-[4/3]'}`}>
        {c.cover ? <Img p={c.cover} className="size-full object-cover transition duration-500 group-hover:scale-105" />
          : c.video_thumb ? <img src={c.video_thumb} alt="" loading="lazy" className="size-full object-cover" />
          : <div className="grid size-full place-items-center bg-gradient-to-br from-neutral-800 to-black"><Camera size={40} className="text-brand" /></div>}
        <span className="absolute inset-0 bg-gradient-to-t from-black/85 via-black/10 to-transparent" />
        <span className="absolute left-3 top-3 flex gap-1.5">
          {c.featured && <span className="rounded-full bg-brand px-2 py-0.5 text-[11px] font-black uppercase text-ink">Destaque</span>}
          {c.has_video && <span className="inline-flex items-center gap-1 rounded-full bg-black/70 px-2 py-0.5 text-[11px] font-bold text-white"><PlayCircle size={12} /> Vídeo</span>}
        </span>
        <div className="absolute inset-x-0 bottom-0 p-3 sm:p-4">
          <p className="text-xs font-bold uppercase tracking-wide text-brand">{[day(c.happened_on), c.city].filter(Boolean).join(' · ')}</p>
          <h3 className={`mt-0.5 line-clamp-2 font-black leading-tight text-white ${big ? 'text-2xl sm:text-3xl' : 'text-lg'}`}>{c.title}</h3>
          {big && c.subtitle && <p className="mt-1 line-clamp-2 text-neutral-200">{c.subtitle}</p>}
        </div>
      </div>
      <div className="flex items-center gap-3 px-3 py-2 text-xs text-neutral-400 sm:px-4">
        {c.photos_count > 0 && <span className="inline-flex items-center gap-1"><Images size={13} /> {c.photos_count} fotos</span>}
        {c.likes > 0 && <span className="inline-flex items-center gap-1"><Heart size={13} /> {c.likes}</span>}
        {c.venue && <span className="inline-flex min-w-0 items-center gap-1 truncate"><MapPin size={13} /> {c.venue}</span>}
        {c.credit && <span className="ml-auto truncate">📷 {c.credit}</span>}
      </div>
    </Link>
  )
}

export function EventTile({ e, wide = false }: { e: EventCard; wide?: boolean }) {
  return (
    <Link to={e.url_path} className={`group flex overflow-hidden rounded-2xl bg-neutral-900 ring-1 ring-white/10 transition hover:ring-brand ${wide ? 'flex-row' : 'flex-col'}`}>
      <div className={`relative shrink-0 overflow-hidden bg-black ${wide ? 'w-28 sm:w-36' : 'aspect-[4/5]'}`}>
        {e.flyer ? <Img p={e.flyer} sizes="300px" className="size-full object-cover transition duration-500 group-hover:scale-105" /> : <div className="grid size-full min-h-28 place-items-center bg-gradient-to-br from-brand/30 to-black"><Calendar size={32} className="text-brand" /></div>}
        {!wide && (
          <span className="absolute left-2 top-2 rounded-xl bg-brand px-2 py-1 text-center leading-none text-ink">
            <span className="block text-[10px] font-black uppercase">{monthShort(e.starts_at)}</span>
            <span className="block text-xl font-black">{dayNum(e.starts_at)}</span>
          </span>
        )}
        {e.cancelled && <span className="absolute inset-x-0 top-1/2 -translate-y-1/2 -rotate-6 bg-red-600 py-1 text-center text-sm font-black uppercase text-white">Cancelado</span>}
      </div>
      <div className="min-w-0 flex-1 p-3">
        <p className="text-xs font-bold uppercase tracking-wide text-brand">{weekday(e.starts_at)} · {wide ? `${dayNum(e.starts_at)} ${monthShort(e.starts_at)} · ` : ''}{hour(e.starts_at)}</p>
        <h3 className="line-clamp-2 font-black leading-tight text-white">{e.title}</h3>
        <p className="mt-1 truncate text-sm text-neutral-400"><MapPin size={13} className="mr-1 inline" />{e.venue}{e.city ? ` · ${e.city}` : ''}</p>
        <p className="mt-1 flex flex-wrap items-center gap-1 text-xs text-neutral-400">
          {e.price_text && <span className="inline-flex items-center gap-1 rounded bg-white/10 px-1.5 py-0.5 font-semibold text-neutral-200"><Ticket size={12} /> {e.price_text}</span>}
          {e.genres.slice(0, 2).map((g) => <span key={g.slug} className="rounded bg-white/5 px-1.5 py-0.5">{g.name}</span>)}
          {e.age_rating && e.age_rating !== 'L' && <span className="rounded border border-white/20 px-1 font-bold">{e.age_rating}+</span>}
        </p>
      </div>
    </Link>
  )
}

export function SectionTitle({ title, to, cta = 'Ver tudo' }: { title: string; to?: string; cta?: string }) {
  return (
    <div className="mb-4 flex items-end justify-between gap-3">
      <h2 className="flex items-center gap-2 text-2xl font-black tracking-tight text-white sm:text-3xl"><span className="h-7 w-1.5 rounded-full bg-brand" aria-hidden />{title}</h2>
      {to && <Link to={to} className="shrink-0 text-sm font-bold text-brand hover:underline">{cta} →</Link>}
    </div>
  )
}

export function Empty({ children }: { children: ReactNode }) {
  return <p className="rounded-2xl bg-neutral-900 p-6 text-neutral-400 ring-1 ring-white/10">{children}</p>
}
