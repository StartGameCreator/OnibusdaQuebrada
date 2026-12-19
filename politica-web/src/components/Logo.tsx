/** Marca do Política: prédio com colunas (casas legislativas), no quadrado amarelo da Daquebrada. */
export function LogoMark({ size = 36 }: { size?: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 64 64" aria-hidden="true">
      <rect width="64" height="64" rx="16" fill="#FFD500" />
      <path d="M32 9 52 20H12z" fill="#171717" />
      <rect x="12" y="22" width="40" height="4" rx="1" fill="#171717" />
      <rect x="16" y="28" width="5" height="17" rx="1" fill="#171717" />
      <rect x="25.5" y="28" width="5" height="17" rx="1" fill="#171717" />
      <rect x="33.5" y="28" width="5" height="17" rx="1" fill="#171717" />
      <rect x="43" y="28" width="5" height="17" rx="1" fill="#171717" />
      <rect x="10" y="47" width="44" height="5" rx="1.5" fill="#171717" />
    </svg>
  )
}

export function Logo({ compact = false }: { compact?: boolean }) {
  return (
    <span className="inline-flex items-center gap-2" aria-label="Política da Quebrada">
      <LogoMark size={compact ? 30 : 40} />
      <span className="leading-tight">
        <span className="block text-lg font-extrabold tracking-tight">Política <span className="font-normal">da</span> Quebrada</span>
        {!compact && <span className="block text-xs text-neutral-500 dark:text-neutral-400">Da câmara da sua cidade ao Congresso.</span>}
      </span>
    </span>
  )
}
