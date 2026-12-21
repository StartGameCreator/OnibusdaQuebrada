import { useState } from 'react'
import { DEFAULT_LOGO, useBrand } from '@/services/brand'

/** Logo do site: a enviada no painel ou, sem ela (ou se falhar), a padrão. */
export function LogoMark({ size = 48, className = '' }: { size?: number; className?: string }) {
  const { logo_url } = useBrand()
  const [failed, setFailed] = useState<string | null>(null)
  const src = logo_url && logo_url !== failed ? logo_url : DEFAULT_LOGO
  return <img src={src} alt="" className={`w-auto max-w-full object-contain ${className}`} style={{ height: size }} onError={() => { if (logo_url) setFailed(logo_url) }} />
}

export function Logo() {
  const { show_name } = useBrand()
  return (
    <span className="inline-flex items-center gap-2.5" aria-label="Daquebrada">
      <LogoMark size={52} />
      {show_name && <span className="block text-xl font-bold leading-tight tracking-tight">Da<span className="font-normal">quebrada</span></span>}
    </span>
  )
}
