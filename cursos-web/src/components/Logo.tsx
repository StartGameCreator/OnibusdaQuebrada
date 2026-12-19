/** Marca dos Cursos: tela com play e capelo, no quadrado amarelo da Daquebrada. */
export function LogoMark({ size = 32 }: { size?: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 32 32" aria-hidden="true">
      <rect width="32" height="32" rx="8" fill="#FFD500" />
      <rect x="5" y="12.2" width="22" height="14" rx="2.6" fill="#171717" />
      <path d="M13.6 15.6v7l6-3.5z" fill="#FFD500" />
      <path d="M16 4.4l9.4 4.1-9.4 4.1-9.4-4.1z" fill="#171717" />
      <path d="M24.6 8.9v3.6" stroke="#171717" strokeWidth="1.4" strokeLinecap="round" />
    </svg>
  )
}

export function Logo({ compact = false }: { compact?: boolean }) {
  return (
    <span className="flex items-center gap-2">
      <LogoMark size={compact ? 30 : 36} />
      <span className="leading-none">
        <span className="block text-lg font-black tracking-tight">Cursos<span className="text-neutral-500"> da </span>Quebrada</span>
        {!compact && <span className="block text-[11px] font-semibold uppercase tracking-widest text-neutral-500">Aprender também é da quebrada</span>}
      </span>
    </span>
  )
}
