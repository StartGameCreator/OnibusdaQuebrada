import type { ReactNode } from 'react'
import { Link } from 'react-router'
import { ExternalLink } from 'lucide-react'
import { isExternal } from './catalog'

/** Link do painel: tela interna navega; painel de outro site abre em nova aba e mostra o ícone. */
export function AdminLink({ to, className, onClick, children }: { to: string; className?: string; onClick?: () => void; children: ReactNode }) {
  if (!isExternal(to)) return <Link to={to} className={className} onClick={onClick}>{children}</Link>
  return (
    <a href={to} target="_blank" rel="noopener" className={className} onClick={onClick}>
      {children} <ExternalLink size={13} className="inline shrink-0 opacity-60" aria-label="(abre em outra aba)" />
    </a>
  )
}
