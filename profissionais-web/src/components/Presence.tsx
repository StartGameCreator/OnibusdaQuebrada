export type Presence = 'online' | 'busy' | 'offline'

/** Cores e textos das 3 situações. A cor nunca vem sozinha: sempre com o texto (ou rótulo para leitor de tela). */
export const PRESENCE: Record<Presence, { label: string; short: string; color: string; bg: string; text: string; hint: string }> = {
  online: { label: 'Online agora', short: 'Online', color: '#16a34a', bg: '#e6f4ea', text: '#0f6b2f', hint: 'Disponível e livre para atender' },
  busy: { label: 'Indisponível', short: 'Indisponível', color: '#eab308', bg: '#fef6d8', text: '#7a5a00', hint: 'Online, mas em atendimento agora' },
  offline: { label: 'Off-line', short: 'Off-line', color: '#dc2626', bg: '#fdecec', text: '#9b1c1c', hint: 'Não está online agora' },
}

/** Bolinha (verde, amarela ou vermelha) para pôr sobre a foto. */
export function PresenceDot({ value, size = 14, className = '' }: { value: Presence; size?: number; className?: string }) {
  const p = PRESENCE[value]
  return (
    <span role="img" aria-label={p.label} title={`${p.label} · ${p.hint}`} className={`inline-block shrink-0 rounded-full border-2 border-white ${className}`} style={{ width: size, height: size, background: p.color }}>
      {value === 'online' && <span className="block size-full animate-ping rounded-full opacity-50 motion-reduce:hidden" style={{ background: p.color }} />}
    </span>
  )
}

/** Etiqueta com bolinha e texto. */
export function PresenceTag({ value, className = '' }: { value: Presence; className?: string }) {
  const p = PRESENCE[value]
  return (
    <span className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-bold ${className}`} style={{ background: p.bg, color: p.text }}>
      <span className="size-2 rounded-full" style={{ background: p.color }} aria-hidden /> {p.label}
    </span>
  )
}
