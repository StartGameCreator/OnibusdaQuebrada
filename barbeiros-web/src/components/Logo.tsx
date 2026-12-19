/** Marca: tesoura em latão sobre o preto da navalha. */
export function LogoMark({ size = 38 }: { size?: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 64 64" aria-hidden="true">
      <rect width="64" height="64" rx="14" fill="#121212" />
      <g fill="none" stroke="#FFD500" strokeWidth="4.5" strokeLinecap="round"><circle cx="20" cy="44" r="7" /><circle cx="44" cy="44" r="7" /><path d="M25 39 47 12M39 39 17 12" /></g>
    </svg>
  )
}

export function Logo({ light = false }: { light?: boolean }) {
  return (
    <span className="inline-flex items-center gap-2.5" aria-label="Barbeiros da Quebrada">
      <LogoMark />
      <span className="leading-none">
        <span className={`display block text-xl font-bold tracking-wide ${light ? 'text-cream' : 'text-ink'}`}>Barbeiros</span>
        <span className={`kicker block text-[9px] ${light ? 'text-brand' : 'text-neutral-500'}`}>da Quebrada</span>
      </span>
    </span>
  )
}
