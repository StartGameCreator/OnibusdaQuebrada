export function LogoMark({ size = 36 }: { size?: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 64 64" aria-hidden="true">
      <rect width="64" height="64" rx="16" fill="#FFD500" />
      <rect x="15" y="12" width="34" height="38" rx="8" fill="#171717" />
      <rect x="19" y="17" width="26" height="15" rx="3" fill="#FFD500" />
      <circle cx="22.5" cy="40" r="3" fill="#fff" />
      <circle cx="41.5" cy="40" r="3" fill="#fff" />
      <rect x="29" y="38.5" width="6" height="3" rx="1.5" fill="#FFD500" />
      <rect x="18" y="50" width="7" height="5" rx="2" fill="#171717" />
      <rect x="39" y="50" width="7" height="5" rx="2" fill="#171717" />
    </svg>
  )
}

export function Logo({ compact = false }: { compact?: boolean }) {
  return (
    <span className="inline-flex items-center gap-2" aria-label="Ônibus da Quebrada">
      <LogoMark size={compact ? 30 : 40} />
      <span className="leading-tight">
        <span className="block text-lg font-extrabold tracking-tight">
          Ônibus <span className="font-normal">da</span> Quebrada
        </span>
        {!compact && <span className="block text-xs text-neutral-500 dark:text-neutral-400">Conectando pessoas e destinos.</span>}
      </span>
    </span>
  )
}
