/** Marca do Carangos: carro de perfil no quadrado amarelo da Daquebrada. */
export function LogoMark({ size = 32 }: { size?: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 32 32" aria-hidden="true">
      <rect width="32" height="32" rx="8" fill="#FFD500" />
      <path d="M4.5 20.5v-3.2c0-.7.4-1.2 1-1.4l2.8-1 3-4.1c.4-.5.9-.8 1.5-.8h7.6c.6 0 1.1.3 1.5.7l3.3 4 2.4.8c.6.2 1 .8 1 1.4v3.6z" fill="#171717" />
      <path d="M12.6 11.6h3.4v3.4H10z M17.5 11.6h3l2.6 3.4h-5.6z" fill="#FFD500" />
      <circle cx="10" cy="21" r="3" fill="#171717" stroke="#FFD500" strokeWidth="1.6" />
      <circle cx="22" cy="21" r="3" fill="#171717" stroke="#FFD500" strokeWidth="1.6" />
    </svg>
  )
}

export function Logo({ compact = false }: { compact?: boolean }) {
  return (
    <span className="flex items-center gap-2">
      <LogoMark size={compact ? 30 : 36} />
      <span className="leading-none">
        <span className="block text-lg font-black tracking-tight">Carangos<span className="text-neutral-400"> da </span>Quebrada</span>
        {!compact && <span className="block text-[11px] font-semibold uppercase tracking-widest text-neutral-500">Carros · motos · utilitários</span>}
      </span>
    </span>
  )
}
