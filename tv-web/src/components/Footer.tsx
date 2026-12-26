import { Link } from 'react-router'
import { useCatalog } from '@/services/queries'
import { EcosystemGrid } from './EcosystemGrid'
import { Bars, Logo } from './Logo'

export function Footer() {
  const c = useCatalog()
  const h = 'mb-2 font-bold', a = 'inline-flex min-h-11 items-center text-muted hover:text-paper'
  return (
    <footer className="mt-16 bg-panel text-sm">
      <Bars className="h-1" />
      <div className="wrap grid gap-8 py-12 sm:grid-cols-2 lg:grid-cols-[1.2fr_1fr_1fr_1.5fr]">
        <div className="space-y-3"><Logo /><p className="max-w-xs text-muted">{c?.slogan ?? 'A televisão da nossa comunidade.'}</p></div>
        <nav aria-label="Canais"><h2 className={h}>Canais</h2><ul>{c?.channels.map((x) => <li key={x.slug}><Link to={`/${x.slug}`} className={a}>{x.name}</Link></li>)}</ul></nav>
        <nav aria-label="Assistir"><h2 className={h}>Assistir</h2><ul><li><Link to="/ao-vivo" className={a}>Ao vivo</Link></li><li><Link to="/programacao" className={a}>Programação da TV</Link></li><li><Link to="/minha-tv" className={a}>Minha TV</Link></li><li><a href="https://onibus.daquebrada.app.br/anuncie" className={a}>Anunciar na TV</a></li></ul></nav>
        <div><h2 className={h}>Daquebrada</h2><EcosystemGrid current="tv" /></div>
      </div>
      <p className="border-t border-line px-4 py-4 text-center text-muted">© {new Date().getFullYear()} TV da Quebrada · <Link to="/privacidade" className="underline-offset-4 hover:underline">Privacidade e remoção de conteúdo</Link> · <a href="https://onibus.daquebrada.app.br/termos" className="underline-offset-4 hover:underline">Termos de uso</a></p>
    </footer>
  )
}
