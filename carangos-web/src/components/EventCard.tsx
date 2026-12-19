import { Link } from 'react-router'
import { CalendarClock, MapPin, Users } from 'lucide-react'
import { Photo } from './Photo'
import type { EventCard as E } from '@/types'

export const tz = 'America/Sao_Paulo'
export const dayBox = (iso: string) => {
  const d = new Date(iso)
  return {
    day: d.toLocaleDateString('pt-BR', { day: '2-digit', timeZone: tz }),
    month: d.toLocaleDateString('pt-BR', { month: 'short', timeZone: tz }).replace('.', ''),
    weekday: d.toLocaleDateString('pt-BR', { weekday: 'short', timeZone: tz }).replace('.', ''),
    time: d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit', timeZone: tz }),
  }
}
export const fullDate = (iso: string) => new Date(iso).toLocaleString('pt-BR', { weekday: 'long', day: '2-digit', month: 'long', hour: '2-digit', minute: '2-digit', timeZone: tz })

/** Cartão do evento: data em destaque (estilo bilhete), cartaz, lugar e quantos vão. */
export function EventCard({ e, compact = false }: { e: E; compact?: boolean }) {
  const d = dayBox(e.starts_at)
  const off = e.status === 'cancelled'
  return (
    <article className={`group flex overflow-hidden rounded-2xl bg-white ring-1 ring-black/5 transition-shadow hover:shadow-lg ${e.past ? 'opacity-70' : ''}`}>
      <Link to={e.url_path} className="flex min-w-0 flex-1 flex-col sm:flex-row">
        {!compact && <div className="relative sm:w-56 sm:shrink-0"><Photo photo={e.cover} sizes="(min-width: 640px) 224px, 100vw" alt={e.title} className="aspect-[16/10] sm:aspect-auto sm:h-full" />{e.featured && <span className="absolute left-2 top-2 rounded bg-brand px-1.5 text-[11px] font-extrabold uppercase">Destaque</span>}</div>}
        <div className="flex min-w-0 flex-1 gap-3 p-3">
          <div className={`flex w-14 shrink-0 flex-col items-center justify-center self-start rounded-xl py-1.5 ${off ? 'bg-neutral-300 text-neutral-600' : 'bg-ink text-brand'}`} aria-hidden="true">
            <span className="text-[10px] font-bold uppercase">{d.weekday}</span><span className="text-2xl font-black leading-none">{d.day}</span><span className="text-[11px] font-bold uppercase">{d.month}</span>
          </div>
          <div className="min-w-0 flex-1">
            <p className="flex flex-wrap items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-wide text-neutral-500">{e.kind_label}{e.free && <span className="rounded bg-[#0aac23] px-1 text-white">Grátis</span>}{off && <span className="rounded bg-[#dc3c3d] px-1 text-white">Cancelado</span>}</p>
            <h3 className={`line-clamp-2 font-black leading-tight group-hover:underline ${off ? 'line-through' : ''}`}>{e.title}</h3>
            {!compact && <p className="mt-0.5 line-clamp-2 text-sm text-neutral-600">{e.summary}</p>}
            <p className="mt-1 flex flex-wrap gap-x-3 text-xs text-neutral-600"><span className="flex items-center gap-1"><CalendarClock size={12} />{d.time}</span><span className="flex min-w-0 items-center gap-1"><MapPin size={12} className="shrink-0" /><span className="truncate">{e.venue} · {e.region || e.municipality}</span></span>{e.going_count > 0 && <span className="flex items-center gap-1"><Users size={12} />{e.going_count} vão</span>}</p>
          </div>
        </div>
      </Link>
    </article>
  )
}
