/** Marca da Cultura: nota musical no quadrado amarelo, com o pingo rosa da rádio. */
export function LogoMark({ size = 32 }: { size?: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 32 32" aria-hidden="true">
      <rect width="32" height="32" rx="8" fill="#FFD500" />
      <path d="M13 23.5V9.2l10-2.2v13.3" fill="none" stroke="#171717" strokeWidth="2.6" strokeLinejoin="round" />
      <circle cx="10.3" cy="23.4" r="3.4" fill="#171717" />
      <circle cx="20.3" cy="20.4" r="3.4" fill="#171717" />
      <circle cx="25.5" cy="26" r="2.2" fill="#FF2E88" />
    </svg>
  )
}

export function Logo({ compact = false }: { compact?: boolean }) {
  return (
    <span className="flex items-center gap-2">
      <LogoMark size={compact ? 30 : 36} />
      <span className="leading-none">
        <span className="block text-lg font-black tracking-tight">Cultura<span className="text-neutral-400"> da </span>Quebrada</span>
        {!compact && <span className="block text-[11px] font-semibold uppercase tracking-widest text-neutral-500">Música · arte · cena independente</span>}
      </span>
    </span>
  )
}
