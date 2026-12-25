import { Link } from 'react-router'
import { EcosystemGrid } from './EcosystemGrid'
import { Logo } from './Logo'
import { useCatalog } from '@/pages/SearchPage'

export function Footer() {
  const cities = useCatalog()?.cities ?? []
  const h = 'mb-3 text-xs font-extrabold uppercase tracking-widest text-brand'
  const a = 'inline-block py-1.5 hover:text-brand'
  return (
    <footer className="no-print mt-16 bg-ink text-sm text-neutral-300">
      <div className="wrap grid gap-8 py-12 sm:grid-cols-2 lg:grid-cols-[1.3fr_1fr_1fr_1.4fr]">
        <div className="space-y-3"><div className="text-paper"><Logo /></div><p className="text-neutral-400">O guia dos bares, restaurantes e lanches da quebrada, feito para levar gente até a porta de quem cozinha.</p><p className="font-semibold text-paper">Beba com moderação. Venda de bebida alcoólica só para maiores de 18 anos.</p></div>
        <nav aria-label="Para quem come"><h2 className={h}>Para quem come</h2><ul><li><Link to="/estabelecimentos" className={a}>Onde comer</Link></li>{cities.map((c) => <li key={c.slug}><Link to={`/${c.slug}`} className={a}>Botecos de {c.name}</Link></li>)}<li><Link to="/mapa" className={a}>Mapa</Link></li><li><Link to="/concurso" className={a}>Concurso</Link></li></ul></nav>
        <nav aria-label="Para quem cozinha"><h2 className={h}>Para quem cozinha</h2><ul><li><Link to="/cadastrar" className={a}>Cadastrar estabelecimento</Link></li><li><Link to="/painel" className={a}>Meu painel</Link></li><li><Link to="/jurado" className={a}>Área do jurado</Link></li><li><a href="https://onibus.daquebrada.app.br/anuncie" className={a}>Anunciar</a></li></ul></nav>
        <div><h2 className={h}>Daquebrada</h2><EcosystemGrid current="botecos" /></div>
      </div>
      <p className="border-t border-white/10 px-4 py-4 text-center text-xs text-neutral-400">© {new Date().getFullYear()} Botecos da Quebrada · <a href="https://onibus.daquebrada.app.br/privacidade" className="hover:underline">Privacidade</a> · <a href="https://onibus.daquebrada.app.br/termos" className="hover:underline">Termos de uso</a></p>
    </footer>
  )
}
