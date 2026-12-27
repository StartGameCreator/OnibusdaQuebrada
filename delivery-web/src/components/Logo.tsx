/** Sacola de entrega em movimento, na linguagem visual do ecossistema (quadrado amarelo, traço preto). Mesma geometria do favicon. */
export function LogoMark({ size = 32, square = true }: { size?: number; square?: boolean }) {
  return (
    <svg width={size} height={size} viewBox="0 0 64 64" aria-hidden="true">
      {square && <rect width="64" height="64" rx="16" fill="#FFD500" />}
      <path d="M28 26v-6a7.5 7.5 0 0 1 15 0v6" fill="none" stroke="#171717" strokeWidth="4.5" strokeLinecap="round" />
      <g fill="#171717"><rect x="19" y="24" width="33" height="30" rx="6" /><rect x="6" y="29" width="9" height="4.5" rx="2.25" /><rect x="10" y="37" width="5" height="4.5" rx="2.25" /><rect x="6" y="45" width="9" height="4.5" rx="2.25" /></g>
      <path d="M27.5 34a8 8 0 0 0 16 0" fill="none" stroke="#FFD500" strokeWidth="4" strokeLinecap="round" />
    </svg>
  )
}

/** `compact`: versão da barra amarela, sem o quadrado e sem a frase. */
export function Logo({ compact = false }: { compact?: boolean }) {
  return (
    <span className="inline-flex items-center gap-2">
      <LogoMark square={!compact} />
      <span className="leading-none">
        <span className="block whitespace-nowrap text-lg font-black tracking-tight max-[400px]:text-base">Delivery Food</span>
        <span className={`block whitespace-nowrap font-bold ${compact ? 'text-xs text-ink/70' : 'text-sm text-neutral-400'}`}>da Quebrada</span>
      </span>
    </span>
  )
}
