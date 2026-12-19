/** Marca do Eventos: câmera com brilho, no quadrado amarelo da Daquebrada. */
export function LogoMark({ size = 32 }: { size?: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 32 32" aria-hidden="true">
      <rect width="32" height="32" rx="8" fill="#FFD500" />
      <rect x="11.2" y="8.6" width="7.6" height="4" rx="1.4" fill="#171717" />
      <rect x="4.6" y="11.2" width="22.8" height="15.2" rx="3" fill="#171717" />
      <circle cx="16" cy="18.8" r="4.9" fill="#FFD500" />
      <circle cx="16" cy="18.8" r="2.4" fill="#171717" />
      <path d="M25.2 3.6l.9 2.3 2.3.9-2.3.9-.9 2.3-.9-2.3-2.3-.9 2.3-.9z" fill="#171717" />
    </svg>
  )
}

export function Logo({ compact = false }: { compact?: boolean }) {
  return (
    <span className="flex items-center gap-2">
      <LogoMark size={compact ? 30 : 36} />
      <span className="leading-none">
        <span className="block text-lg font-black tracking-tight text-white">Eventos<span className="text-neutral-400"> da </span><span className="text-brand">Quebrada</span></span>
        {!compact && <span className="block text-[11px] font-semibold uppercase tracking-widest text-neutral-400">A noite da quebrada em fotos</span>}
      </span>
    </span>
  )
}
