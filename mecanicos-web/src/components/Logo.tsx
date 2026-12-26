/** Carro no elevador, na linguagem visual do ecossistema (quadrado amarelo, traço preto). Mesma geometria do favicon. */
export function LogoMark({ size = 32, square = true }: { size?: number; square?: boolean }) {
  return (
    <svg width={size} height={size} viewBox="0 0 64 64" aria-hidden="true">
      {square && <rect width="64" height="64" rx="16" fill="#FFD500" />}
      <g fill="#171717"><path d="M12 31.5c0-3 1.9-5.3 4.8-5.8l4.4-.8 4.7-6.2a6 6 0 0 1 4.8-2.4h7.4a6 6 0 0 1 4.9 2.6l4.1 5.9 1.8.4a5 5 0 0 1 4 4.9v4.2a2 2 0 0 1-2 2H14a2 2 0 0 1-2-2z"/><rect x="9" y="42" width="46" height="5" rx="2.5"/><rect x="28" y="46" width="8" height="9" rx="1.5"/></g><path d="M31 20.3h-.3a2 2 0 0 0-1.6.8l-2.9 3.8H31zM34.5 20.3v4.6h7.7l-2.5-3.7a2 2 0 0 0-1.7-.9z" fill="#FFD500"/><g fill="#171717" stroke="#FFD500" strokeWidth="2.5"><circle cx="21.5" cy="36" r="5"/><circle cx="43.5" cy="36" r="5"/></g>
    </svg>
  )
}

/** `compact`: versão da barra amarela, sem o quadrado e sem a frase. */
export function Logo({ compact = false }: { compact?: boolean }) {
  return (
    <span className="inline-flex items-center gap-2">
      <LogoMark square={!compact} />
      <span className="leading-none">
        <span className="block whitespace-nowrap text-lg font-black tracking-tight max-[380px]:text-base">Mecânicos<span className={compact ? 'text-ink/55' : 'text-neutral-400'}> da </span>Quebrada</span>
        {!compact && <span className="mt-1 block text-[11px] font-semibold uppercase tracking-widest text-neutral-400">Achar · comparar · agendar</span>}
      </span>
    </span>
  )
}
