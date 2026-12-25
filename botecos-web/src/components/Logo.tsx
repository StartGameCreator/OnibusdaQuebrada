/** Marca: caneca de chopp com colarinho. */
export function LogoMark({ size = 40 }: { size?: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 64 64" aria-hidden="true">
      <path d="M13 27h29v24a6 6 0 0 1-6 6H19a6 6 0 0 1-6-6z" fill="#F6B31B" />
      <path d="M42 31h5a8 8 0 0 1 8 8v5a8 8 0 0 1-8 8h-5v-6h4a3 3 0 0 0 3-3v-3a3 3 0 0 0-3-3h-4z" fill="#F6B31B" />
      <path d="M12 28a7.5 7.5 0 0 1 4-13 10 10 0 0 1 18-2 7.5 7.5 0 0 1 11 7 5.5 5.5 0 0 1-1 9z" fill="#FFF8EA" />
      <path d="M20.5 34v16M27.5 34v16M34.5 34v16" stroke="#DE9A05" strokeWidth="2.6" strokeLinecap="round" />
    </svg>
  )
}

export function Logo() {
  return (
    <span className="inline-flex items-center gap-2" aria-label="Botecos da Quebrada">
      <LogoMark />
      <span className="leading-none text-foam"><span className="display block text-[22px]">Botecos</span><span className="mt-0.5 block text-xs font-semibold text-brand">da Quebrada</span></span>
    </span>
  )
}
