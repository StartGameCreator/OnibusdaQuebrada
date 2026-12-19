export function LogoMark({ size = 36 }: { size?: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 64 64" aria-hidden="true">
      <rect width="64" height="64" rx="16" fill="#171717" />
      <circle cx="32" cy="34" r="16" fill="none" stroke="#FFD500" strokeWidth="4" />
      <circle cx="32" cy="34" r="7" fill="#FFD500" />
      <path d="M20 14l24-6" stroke="#FF2E88" strokeWidth="4" strokeLinecap="round" />
    </svg>
  )
}

export function Logo({ compact = false }: { compact?: boolean }) {
  return (
    <span className="inline-flex items-center gap-2" aria-label="Rádio da Quebrada">
      <LogoMark size={compact ? 30 : 40} />
      <span className="leading-tight">
        <span className="block text-lg font-extrabold tracking-tight">
          Rádio <span className="font-normal">da</span> <span className="text-brand">Quebrada</span>
        </span>
        {!compact && <span className="block text-xs text-neutral-400">A voz da quebrada no ar.</span>}
      </span>
    </span>
  )
}
