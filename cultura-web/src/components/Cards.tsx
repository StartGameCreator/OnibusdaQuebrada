import { Link } from 'react-router'
import { CalendarClock, Lock, MapPin, Ticket, Users } from 'lucide-react'
import { Photo } from './Photo'
import { Avatar, Verified } from './Bits'
import { brl, when } from '@/lib'
import type { ArtistCard as A, Group, Show } from '@/types'

/** Cartão de artista: capa, foto, linguagem, cidade e cachê "a partir de" quando aceita convites. */
export function ArtistCard({ a }: { a: A }) {
  return (
    <article className="group overflow-hidden rounded-2xl bg-white ring-1 ring-black/5 transition-shadow hover:shadow-lg">
      <Link to={a.url_path} className="block">
        <div className="relative h-24 bg-gradient-to-br from-brand to-[#FF2E88]">{a.cover && <Photo photo={a.cover} sizes="320px" className="absolute inset-0 h-full" />}</div>
        <div className="-mt-8 px-4 pb-4">
          <Avatar src={a.avatar?.thumb} name={a.name} size={64} className="ring-4 ring-white" />
          <h3 className="mt-2 flex items-center gap-1 font-black leading-tight group-hover:underline">{a.name}<Verified on={a.verified} /></h3>
          <p className="text-xs font-bold uppercase tracking-wide text-neutral-500">{a.kind_label}</p>
          <p className="truncate text-xs text-neutral-500">{a.segment_label && <span>{a.segment_label}</span>}{(a.region || a.municipality) && ` · ${a.region || a.municipality}${a.uf ? `/${a.uf}` : ''}`}</p>
          {a.headline && <p className="mt-1 line-clamp-2 text-sm text-neutral-700">{a.headline}</p>}
          {a.tags.length > 0 && <p className="mt-2 flex flex-wrap gap-1">{a.tags.slice(0, 3).map((t) => <span key={t.key} className="rounded-full bg-mist px-2 py-0.5 text-[11px] font-bold">{t.label}</span>)}</p>}
          <p className="mt-2 flex items-center justify-between text-xs text-neutral-500"><span>{a.followers_count} seguidor(es)</span>{a.hireable && <span className="rounded bg-ink px-1.5 py-0.5 font-bold text-brand">{a.fee_from_cents ? `Show a partir de ${brl(a.fee_from_cents)}` : 'Aceita convites'}</span>}</p>
        </div>
      </Link>
    </article>
  )
}

export function ShowCard({ s, showArtist = true }: { s: Show; showArtist?: boolean }) {
  const d = new Date(s.starts_at)
  const off = s.status === 'cancelled'
  return (
    <article className={`flex gap-3 rounded-2xl bg-white p-3 ring-1 ring-black/5 ${s.past ? 'opacity-60' : ''}`}>
      <div className={`flex w-14 shrink-0 flex-col items-center justify-center self-start rounded-xl py-1.5 ${off ? 'bg-neutral-300 text-neutral-600' : 'bg-ink text-brand'}`} aria-hidden="true">
        <span className="text-[10px] font-bold uppercase">{d.toLocaleDateString('pt-BR', { weekday: 'short', timeZone: 'America/Sao_Paulo' }).replace('.', '')}</span>
        <span className="text-2xl font-black leading-none">{d.toLocaleDateString('pt-BR', { day: '2-digit', timeZone: 'America/Sao_Paulo' })}</span>
        <span className="text-[11px] font-bold uppercase">{d.toLocaleDateString('pt-BR', { month: 'short', timeZone: 'America/Sao_Paulo' }).replace('.', '')}</span>
      </div>
      <div className="min-w-0 flex-1">
        {showArtist && s.artist && <Link to={s.artist.url_path} className="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wide text-neutral-500 hover:underline"><Avatar src={s.artist.avatar} name={s.artist.name} size={18} />{s.artist.name}</Link>}
        <h3 className={`font-black leading-tight ${off ? 'line-through' : ''}`}>{s.title}</h3>
        <p className="mt-0.5 flex flex-wrap gap-x-3 text-xs text-neutral-600"><span className="flex items-center gap-1"><CalendarClock size={12} />{when(s.starts_at)}</span><span className="flex items-center gap-1"><MapPin size={12} />{s.venue} · {s.region || s.municipality}</span></p>
        <p className="mt-1 flex flex-wrap items-center gap-2 text-xs">
          {off ? <span className="rounded bg-[#dc3c3d] px-1.5 font-bold text-white">Cancelado</span> : s.free ? <span className="rounded bg-[#0aac23] px-1.5 font-bold text-white">Grátis</span> : s.ticket_info && <span className="flex items-center gap-1"><Ticket size={12} />{s.ticket_info}</span>}
          {s.ticket_url && !off && <a href={s.ticket_url} target="_blank" rel="noopener noreferrer nofollow" className="font-bold underline">Ingresso</a>}
          {s.going_count > 0 && <span className="flex items-center gap-1 text-neutral-500"><Users size={12} />{s.going_count} vão</span>}
        </p>
      </div>
    </article>
  )
}

export function GroupCard({ g }: { g: Group }) {
  return (
    <Link to={g.url_path} className="flex gap-3 rounded-2xl bg-white p-4 ring-1 ring-black/5 hover:ring-ink">
      <Avatar src={g.avatar?.thumb} name={g.name} size={48} className="rounded-xl" />
      <span className="min-w-0 flex-1">
        <b className="flex items-center gap-1">{g.name}{g.visibility === 'closed' && <Lock size={14} aria-label="Grupo fechado" />}</b>
        <span className="line-clamp-2 block text-sm text-neutral-600">{g.description}</span>
        <span className="mt-1 block text-xs text-neutral-500">{g.members_count} participante(s) · {g.posts_count} publicação(ões){g.my_status === 'active' && ' · você participa'}{g.my_status === 'pending' && ' · aguardando aprovação'}</span>
      </span>
    </Link>
  )
}
