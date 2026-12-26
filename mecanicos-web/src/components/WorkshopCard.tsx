import { Link } from 'react-router'
import { BadgeCheck, CalendarCheck, MapPin } from 'lucide-react'
import type { Card, Open } from '@/services/types'
import { km, openText } from '@/services/format'
import { GoogleRating, InnerRating } from './Stars'
import { CategoryIcon } from './Ui'

export function OpenTag({ open }: { open: Open | null }) {
  const t = openText(open)
  return t ? <span className={`text-sm font-semibold ${open!.open ? 'text-ok' : 'text-muted'}`}>{t}</span> : null
}

/** Foto principal; sem foto, o ícone da especialidade (nunca uma foto que não é da oficina). */
export function Cover({ src, icon, alt, className = '', eager = false }: { src: string | null; icon?: string | null; alt: string; className?: string; eager?: boolean }) {
  return src ? <img src={src} alt={alt} loading={eager ? 'eager' : 'lazy'} decoding="async" className={`object-cover ${className}`} />
    : <span className={`grid place-items-center bg-ink text-brand/80 ${className}`} role={alt ? 'img' : undefined} aria-label={alt ? `${alt} (sem foto)` : undefined}><CategoryIcon icon={icon} className="size-12" /></span>
}

export function Verified({ className = '' }: { className?: string }) {
  return <span className={`inline-flex items-center gap-1 text-xs font-bold text-ok ${className}`}><BadgeCheck className="size-4" aria-hidden />Verificada</span>
}

export const area = (w: Card) => [w.neighborhood, w.city].filter(Boolean).join(', ')

export function WorkshopCard({ w }: { w: Card }) {
  const more = w.categories.filter((c) => c.slug !== w.category?.slug).slice(0, 2).map((c) => c.name)
  return (
    <Link to={`/oficina/${w.slug}`} className="surface group flex h-full flex-col overflow-hidden transition-shadow hover:shadow-lg">
      <div className="relative aspect-[4/3] overflow-hidden">
        <Cover src={w.cover} icon={w.category?.icon} alt={w.name} className="size-full transition-transform duration-300 group-hover:scale-[1.03]" />
        {w.sponsored && <span className="absolute left-3 top-3 rounded-full bg-brand px-3 py-1 text-xs font-bold text-ink">Patrocinado</span>}
      </div>
      <div className="flex flex-1 flex-col gap-1.5 p-4">
        <p className="line-clamp-1 text-sm text-muted">{[w.category?.name, ...more].filter(Boolean).join(' · ')}</p>
        <h3 className="display text-xl">{w.name}</h3>
        <div className="flex flex-wrap items-center gap-x-3 gap-y-1"><InnerRating w={w} />{w.verified && <Verified />}</div>
        <GoogleRating g={w.google} />
        <p className="flex items-center gap-1 text-sm text-muted"><MapPin className="size-4 shrink-0" aria-hidden /><span className="truncate">{area(w)}</span>{w.km != null && <b className="ml-auto shrink-0 text-ink">{km(w.km)}</b>}</p>
        <div className="mt-auto flex flex-wrap items-center justify-between gap-2 pt-1"><OpenTag open={w.open} />{w.booking && <span className="inline-flex items-center gap-1 text-xs font-bold"><CalendarCheck className="size-4" aria-hidden />Agenda online</span>}</div>
      </div>
    </Link>
  )
}

export function WorkshopGrid({ list }: { list: Card[] }) {
  return <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">{list.map((w) => <li key={w.id}><WorkshopCard w={w} /></li>)}</ul>
}
