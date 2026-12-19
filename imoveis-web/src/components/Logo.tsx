/** Marca do Imóveis da Quebrada: casa preta no quadrado amarelo da Daquebrada. */
export function LogoMark({ size = 32 }: { size?: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 32 32" aria-hidden="true">
      <rect width="32" height="32" rx="8" fill="#FFD500" />
      <path d="M7 15.5 16 8l9 7.5V24a1 1 0 0 1-1 1h-5.5v-6h-5v6H8a1 1 0 0 1-1-1z" fill="#171717" />
    </svg>
  )
}

export function Logo({ compact = false }: { compact?: boolean }) {
  return (
    <span className="flex items-center gap-2">
      <LogoMark size={compact ? 30 : 36} />
      <span className="leading-none">
        <span className="block text-lg font-black tracking-tight">Imóveis<span className="text-neutral-400"> da </span>Quebrada</span>
        {!compact && <span className="block text-[11px] font-semibold uppercase tracking-widest text-neutral-500">DF e Entorno</span>}
      </span>
    </span>
  )
}
