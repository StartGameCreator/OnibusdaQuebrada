/** As seis barras de cor da TV: uma por canal, na ordem do menu. Assinatura visual do site. */
export const BARS = ['#FFD500', '#35C6D9', '#46C263', '#DE55B6', '#E93A3F', '#4A7BEA'] as const

export function Bars({ className = '', vertical = false }: { className?: string; vertical?: boolean }) {
  return <span aria-hidden className={`flex overflow-hidden ${vertical ? 'flex-col' : ''} ${className}`}>{BARS.map((c) => <span key={c} className="flex-1" style={{ background: c }} />)}</span>
}

/** Televisão com as barras de cor. Mesma geometria do favicon. */
export function LogoMark({ size = 36 }: { size?: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 64 64" aria-hidden="true" className="shrink-0">
      <rect width="64" height="64" rx="16" fill="#FFD500" />
      <path d="M23 9.5 32 18l9-8.5" fill="none" stroke="#171717" strokeWidth="4" strokeLinecap="round" strokeLinejoin="round" />
      <rect x="9" y="17" width="46" height="34" rx="7" fill="#171717" />
      {BARS.map((c, i) => <rect key={c} x={14 + i * 6} y="22" width="6" height="24" fill={c} />)}
      <path d="M20 55h24" stroke="#171717" strokeWidth="4" strokeLinecap="round" />
    </svg>
  )
}

export function Logo() {
  return <span className="inline-flex items-center gap-2.5"><LogoMark /><span className="whitespace-nowrap text-xl font-black tracking-tight max-[370px]:text-base">TV <span className="text-white/60">da</span> Quebrada</span></span>
}
