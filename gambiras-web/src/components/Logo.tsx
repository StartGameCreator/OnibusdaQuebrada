/** Marca do Gambiras: setas de troca no quadrado amarelo da Daquebrada. */
export function LogoMark({ size = 32 }: { size?: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 32 32" aria-hidden="true">
      <rect width="32" height="32" rx="8" fill="#FFD500" />
      <path d="M8 12.5h13.5l-3-3M24 19.5H10.5l3 3" fill="none" stroke="#171717" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  )
}

export function Logo({ compact = false }: { compact?: boolean }) {
  return (
    <span className="flex items-center gap-2">
      <LogoMark size={compact ? 30 : 36} />
      <span className="leading-none">
        <span className="block text-lg font-black tracking-tight">Gambiras<span className="text-neutral-400"> da </span>Quebrada</span>
        {!compact && <span className="block text-[11px] font-semibold uppercase tracking-widest text-neutral-500">Compra · vende · troca · desapega</span>}
      </span>
    </span>
  )
}
