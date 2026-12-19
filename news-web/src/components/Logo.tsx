export function LogoMark({ size = 36 }: { size?: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 64 64" aria-hidden="true">
      <rect width="64" height="64" rx="16" fill="#FFD500" />
      <rect x="14" y="14" width="36" height="36" rx="5" fill="#171717" />
      <rect x="19" y="20" width="26" height="5" rx="1.5" fill="#FFD500" />
      <rect x="19" y="30" width="12" height="14" rx="1.5" fill="#fff" />
      <rect x="34" y="30" width="11" height="3" rx="1.5" fill="#fff" />
      <rect x="34" y="36" width="11" height="3" rx="1.5" fill="#fff" />
      <rect x="34" y="42" width="8" height="2.5" rx="1.25" fill="#fff" />
    </svg>
  )
}

export function Logo({ compact = false }: { compact?: boolean }) {
  return (
    <span className="inline-flex items-center gap-2" aria-label="Notícias da Quebrada">
      <LogoMark size={compact ? 30 : 40} />
      <span className="leading-tight">
        <span className="block text-lg font-extrabold tracking-tight">Notícias <span className="font-normal">da</span> Quebrada</span>
        {!compact && <span className="block text-xs text-neutral-500 dark:text-neutral-400">O DF e Entorno contado a partir das quebradas.</span>}
      </span>
    </span>
  )
}
