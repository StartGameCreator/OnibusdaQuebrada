import { Link } from 'react-router'
import { Briefcase, Clock, MapPin, Megaphone } from 'lucide-react'
import { Avatar, LicenseBadge, Stars, VerifiedBadge } from './Bits'
import { PresenceDot, PresenceTag } from './Presence'
import { brl, responseTime } from '@/lib'
import type { ProCard as P } from '@/types'

/** Cartão do profissional na busca e na página inicial. */
export function ProCard({ p, wide = false }: { p: P; wide?: boolean }) {
  const resp = responseTime(p.response_minutes)
  return (
    <Link to={`${p.url_path}${p.sponsored ? '?src=sponsored' : ''}`} className={`group flex gap-3 rounded-3xl bg-white p-4 shadow-[var(--shadow-fluent)] transition-transform hover:-translate-y-0.5 ${wide ? 'sm:p-5' : ''}`}>
      <span className="relative h-fit shrink-0">
        <Avatar photo={p.avatar} name={p.name} size={wide ? 72 : 60} className={wide ? 'size-[72px]' : 'size-[60px]'} />
        {p.presence && <PresenceDot value={p.presence} size={16} className="absolute bottom-0 right-0" />}
      </span>
      <div className="min-w-0 flex-1">
        {p.presence && p.presence !== 'offline' && <PresenceTag value={p.presence} className="mb-1 mr-1" />}
        {p.sponsored && <span className="mb-1 inline-flex items-center gap-1 rounded bg-brand px-1.5 text-[11px] font-extrabold uppercase tracking-wide"><Megaphone size={11} /> Patrocinado</span>}
        <p className="truncate text-lg font-black leading-tight group-hover:underline">{p.name}</p>
        <p className="truncate text-sm text-neutral-600">{[p.category, p.headline].filter(Boolean).join(' · ')}</p>
        <div className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
          {p.reviews > 0 ? <span className="inline-flex items-center gap-1"><Stars value={p.rating} size="text-sm" /><span className="text-neutral-500">({p.reviews})</span></span> : <span className="text-xs font-semibold text-neutral-500">Novo por aqui</span>}
          {p.jobs_done > 0 && <span className="inline-flex items-center gap-1 text-neutral-600"><Briefcase size={13} /> {p.jobs_done} feitos</span>}
          {resp && <span className="inline-flex items-center gap-1 text-neutral-600"><Clock size={13} /> responde {resp}</span>}
        </div>
        <div className="mt-2 flex flex-wrap items-center gap-1.5">
          {p.verified && <VerifiedBadge compact />}
          {p.licensed.map((c) => <LicenseBadge key={c} council={c} />)}
          {p.badge && <span className="rounded-full bg-brand px-2 py-0.5 text-xs font-bold">{p.badge}</span>}
          <span className="inline-flex items-center gap-1 text-xs text-neutral-500"><MapPin size={12} />{p.distance_km != null && <b className="text-ink">a {p.distance_km < 1 ? 'menos de 1' : p.distance_km.toLocaleString('pt-BR', { maximumFractionDigits: p.distance_km < 10 ? 1 : 0 })} km · </b>}{[p.neighborhood, p.region, p.municipality].filter(Boolean).join(', ')}{p.serves_remote && ' · atende online'}</span>
        </div>
        {p.from_price ? <p className="mt-2 text-sm">Serviços a partir de <b>{brl(p.from_price)}</b></p> : null}
      </div>
    </Link>
  )
}
