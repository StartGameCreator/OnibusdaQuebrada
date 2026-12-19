/** Marca do Motorista: carro de frente com o pino de localização no quadrado amarelo da Daquebrada. */
export function LogoMark({ size = 32 }: { size?: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 32 32" aria-hidden="true">
      <rect width="32" height="32" rx="8" fill="#FFD500" />
      <path d="M8 18.5l2-5.2c.4-1 1.3-1.6 2.3-1.6h7.4c1 0 1.9.6 2.3 1.6l2 5.2v4.5a1 1 0 0 1-1 1h-1.6a1 1 0 0 1-1-1v-1H11.6v1a1 1 0 0 1-1 1H9a1 1 0 0 1-1-1z" fill="#171717" />
      <path d="M11.3 17.4l1.2-3.2c.1-.3.4-.5.7-.5h5.6c.3 0 .6.2.7.5l1.2 3.2z" fill="#FFD500" />
      <circle cx="11.4" cy="20" r="1.3" fill="#FFD500" /><circle cx="20.6" cy="20" r="1.3" fill="#FFD500" />
      <circle cx="16" cy="7.2" r="2.4" fill="#171717" />
    </svg>
  )
}

export function Logo({ compact = false }: { compact?: boolean }) {
  return (
    <span className="flex items-center gap-2">
      <LogoMark size={compact ? 30 : 36} />
      <span className="leading-none">
        <span className="block text-lg font-black tracking-tight">Motorista<span className="text-neutral-500"> da </span>Quebrada</span>
        {!compact && <span className="block text-[11px] font-semibold uppercase tracking-widest text-neutral-500">Quem leva mora perto</span>}
      </span>
    </span>
  )
}
