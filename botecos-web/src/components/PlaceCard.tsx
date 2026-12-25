import { Link } from 'react-router'
import { MapPin } from 'lucide-react'
import type { PlaceCard as P, Open } from '@/services/types'
import { km, openText } from '@/services/format'
import { CategoryIcon } from './Ui'

export function OpenTag({ open }: { open: Open | null }) {
  const t = openText(open)
  return t ? <span className={`text-sm font-semibold ${open!.open ? 'text-ok' : 'text-muted'}`}>{t}</span> : null
}

/** Foto de capa; sem foto, o bg-ink com o ícone da categoria (nunca uma foto que não é do lugar). */
export function Cover({ src, icon, alt, className = '' }: { src: string | null; icon?: string | null; alt: string; className?: string }) {
  return src ? <img src={src} alt={alt} loading="lazy" decoding="async" className={`object-cover ${className}`} />
    : <span className={`bg-ink grid place-items-center text-brand/80 ${className}`} role="img" aria-label={`${alt} (sem foto)`}><CategoryIcon icon={icon} className="size-12" /></span>
}

export function PlaceCard({ p }: { p: P }) {
  return (
    <Link to={`/estabelecimento/${p.slug}`} className="surface group flex h-full flex-col overflow-hidden transition-shadow hover:shadow-lg">
      <div className="relative aspect-[4/3] overflow-hidden">
        <Cover src={p.cover} icon={p.category.icon} alt={p.name} className="size-full transition-transform duration-300 group-hover:scale-[1.03]" />
        {p.featured && <span className="absolute left-3 top-3 rounded-full bg-brand px-3 py-1 text-xs font-bold text-ink">{p.featured}</span>}
      </div>
      <div className="flex flex-1 flex-col gap-1 p-4">
        <p className="text-sm text-muted">{p.category.name}</p>
        <h3 className="display text-xl">{p.name}</h3>
        <p className="flex items-center gap-1 text-sm text-muted"><MapPin className="size-4 shrink-0" aria-hidden /><span className="truncate">{[p.neighborhood, p.region && !p.neighborhood?.includes(p.region) ? p.region : p.city].filter(Boolean).join(', ')}</span>{p.km != null && <b className="ml-auto shrink-0 text-ink">{km(p.km)}</b>}</p>
        <div className="mt-auto flex items-center justify-between gap-2 pt-1"><OpenTag open={p.open} />{p.delivery && <span className="text-xs font-semibold text-ink">Entrega</span>}</div>
      </div>
    </Link>
  )
}

export function PlaceGrid({ places }: { places: P[] }) {
  return <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">{places.map((p) => <li key={p.id}><PlaceCard p={p} /></li>)}</ul>
}
