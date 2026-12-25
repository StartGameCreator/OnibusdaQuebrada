/** Caneca de chopp na linguagem visual do ecossistema (quadrado amarelo, traço preto). Mesma geometria do favicon. */
export function LogoMark({ size = 32, square = true }: { size?: number; square?: boolean }) {
  return (
    <svg width={size} height={size} viewBox="0 0 64 64" aria-hidden="true">
      {square && <rect width="64" height="64" rx="16" fill="#FFD500" />}
      <g fill="#171717">
        <circle cx="19" cy="22" r="6" /><circle cx="27" cy="18" r="7.5" /><circle cx="36" cy="20" r="6.5" /><rect x="13" y="20" width="31" height="8" rx="4" />
        <rect x="34" y="33" width="17" height="16" rx="6" />
      </g>
      <rect x="39" y="38" width="7" height="6" rx="2" fill="#FFD500" />
      <rect x="15" y="31" width="26" height="22" rx="4" fill="#171717" />
      <g fill="#FFD500"><rect x="20.5" y="36" width="3" height="12" rx="1.5" /><rect x="26.5" y="36" width="3" height="12" rx="1.5" /><rect x="32.5" y="36" width="3" height="12" rx="1.5" /></g>
    </svg>
  )
}

/** `compact`: versão da barra amarela, sem o quadrado e sem a frase. */
export function Logo({ compact = false }: { compact?: boolean }) {
  return (
    <span className="inline-flex items-center gap-2">
      <LogoMark square={!compact} />
      <span className="leading-none">
        <span className="block whitespace-nowrap text-lg font-black tracking-tight">Botecos<span className={compact ? 'text-ink/55' : 'text-neutral-400'}> da </span>Quebrada</span>
        {!compact && <span className="mt-1 block text-[11px] font-semibold uppercase tracking-widest text-neutral-400">Comer · beber · concurso</span>}
      </span>
    </span>
  )
}
