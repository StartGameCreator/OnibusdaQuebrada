/** Marca da Daquebrada: o mesmo quadrado amarelo dos sites, com "DQ". */
export function LogoMark({ size = 36 }: { size?: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 64 64" aria-hidden="true">
      <rect width="64" height="64" rx="16" fill="#FFD500" />
      <path d="M14 46V18h10c8 0 13 5 13 14s-5 14-13 14z" fill="#171717" />
      <path d="M21 39V25h3c4 0 6 2.5 6 7s-2 7-6 7z" fill="#FFD500" />
      <circle cx="45" cy="32" r="9" fill="none" stroke="#171717" strokeWidth="5" />
      <path d="M48 38l6 8" stroke="#171717" strokeWidth="5" strokeLinecap="round" />
    </svg>
  )
}

export function Logo({ light = false }: { light?: boolean }) {
  return (
    <span className="inline-flex items-center gap-2" aria-label="Daquebrada">
      <LogoMark size={36} />
      <span className="leading-tight">
        <span className={`block text-xl font-bold tracking-tight ${light ? 'text-paper' : ''}`}>Da<span className="font-normal">quebrada</span></span>
      </span>
    </span>
  )
}
