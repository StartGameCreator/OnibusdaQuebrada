/** Marca do Profissionais: caixa de ferramentas no quadrado amarelo da Daquebrada. */
export function LogoMark({ size = 32 }: { size?: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 32 32" aria-hidden="true">
      <rect width="32" height="32" rx="8" fill="#FFD500" />
      <rect x="10.9" y="7.7" width="10.2" height="6" rx="2.1" fill="#171717" />
      <rect x="13.1" y="9.9" width="5.8" height="3" rx=".7" fill="#FFD500" />
      <rect x="5" y="11.5" width="22" height="14" rx="2.6" fill="#171717" />
      <rect x="5" y="16.6" width="22" height="1.8" fill="#FFD500" />
      <rect x="13.6" y="14.6" width="4.8" height="5.8" rx="1.2" fill="#FFD500" stroke="#171717" strokeWidth="1.2" />
    </svg>
  )
}

export function Logo({ compact = false }: { compact?: boolean }) {
  return (
    <span className="flex items-center gap-2">
      <LogoMark size={compact ? 30 : 36} />
      <span className="leading-none">
        <span className="block text-lg font-black tracking-tight">Profissionais<span className="text-neutral-500"> da </span>Quebrada</span>
        {!compact && <span className="block text-[11px] font-semibold uppercase tracking-widest text-neutral-500">Quem resolve mora perto</span>}
      </span>
    </span>
  )
}
