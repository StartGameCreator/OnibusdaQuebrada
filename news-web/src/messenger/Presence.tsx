import { Music2 } from 'lucide-react'
import type { Card, Listening, Presence } from './types'

/** Foto ou iniciais, com bolinha verde quando a pessoa está online (e deixou mostrar). */
export function Avatar({ person, presence, size = 40 }: { person: Pick<Card, 'name' | 'photo_url'>; presence?: Presence | null; size?: number }) {
  const initials = person.name.split(/\s+/).filter(Boolean).slice(0, 2).map((p) => p[0]).join('').toUpperCase()
  return (
    <span className="relative inline-block shrink-0" style={{ width: size, height: size }}>
      {person.photo_url
        ? <img src={person.photo_url} alt="" className="size-full rounded-full object-cover" referrerPolicy="no-referrer" />
        : <span className="grid size-full place-items-center rounded-full bg-neutral-900 font-bold text-[#FFD500]" style={{ fontSize: size * 0.38 }}>{initials || '?'}</span>}
      {presence?.online && <span className="absolute bottom-0 right-0 block rounded-full border-2 border-white bg-[#0aac23]" style={{ width: size * 0.3, height: size * 0.3 }} aria-label="online" />}
    </span>
  )
}

export function listeningText(l: Listening): string {
  const song = l.title ? `${l.artist ? `${l.artist} — ` : ''}${l.title}` : l.is_live ? `Ao vivo${l.streamer ? ` com ${l.streamer}` : ''}` : l.station
  return `Ouvindo: ${song}`
}

/**
 * Linha de status no estilo do antigo MSN: em cima, "♫ Ouvindo: Artista — Música" quando a
 * pessoa está com a Rádio da Quebrada tocando; embaixo, de onde ela está conectada.
 */
export function PresenceLines({ presence, compact = false }: { presence: Presence | null | undefined; compact?: boolean }) {
  if (!presence) return null
  return (
    <span className="block min-w-0">
      {presence.listening && (
        <span className={`flex min-w-0 items-center gap-1 font-medium text-[#6a4ce2] ${compact ? 'text-[11px]' : 'text-xs'}`} title={`${listeningText(presence.listening)} · ${presence.listening.station}`}>
          <Music2 size={compact ? 11 : 13} className="shrink-0" aria-hidden="true" />
          <span className="truncate">{listeningText(presence.listening)}</span>
        </span>
      )}
      {!presence.listening && presence.status_text && <span className={`block truncate italic text-neutral-500 ${compact ? 'text-[11px]' : 'text-xs'}`}>{presence.status_text}</span>}
      {(presence.online !== null || presence.where) && (
        <span className={`block truncate text-neutral-500 ${compact ? 'text-[11px]' : 'text-xs'}`}>
          {presence.online === false ? 'Offline' : presence.where ? `Online ${presence.where}` : presence.online ? 'Online' : ''}
        </span>
      )}
    </span>
  )
}
