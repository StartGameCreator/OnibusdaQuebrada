/** Marca do Marceneiros: esquadro sobre o quadrado amarelo, com veio de madeira. */
export function LogoMark({ size = 32 }: { size?: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 32 32" aria-hidden="true">
      <rect width="32" height="32" rx="8" fill="#FFD500" />
      <path d="M7 7h5v13h13v5H7z" fill="#171717" />
      <path d="M9 9h1.2v13.8H24v1.2H9z" fill="#8B5A2B" />
      <path d="M15 15l8-8 2 2-8 8-3 1z" fill="#8B5A2B" />
      <path d="M23 7l2 2 1.2-1.2-2-2z" fill="#171717" />
    </svg>
  )
}

export function Logo({ compact = false }: { compact?: boolean }) {
  return (
    <span className="flex items-center gap-2">
      <LogoMark size={compact ? 30 : 36} />
      <span className="leading-none">
        <span className="block text-lg font-black tracking-tight">Marceneiros<span className="font-semibold text-wood dark:text-wood-light"> da </span>Quebrada</span>
        {!compact && <span className="block text-[11px] font-semibold uppercase tracking-widest text-neutral-500">Do desenho ao móvel montado</span>}
      </span>
    </span>
  )
}
