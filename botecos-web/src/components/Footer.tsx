import { Link } from 'react-router'
import { Logo } from './Logo'

export function Footer() {
  const a = 'inline-block py-1.5 hover:text-foam'
  return (
    <footer className="no-print bg-ink text-foam/75">
      <div className="balcao h-3" aria-hidden />
      <div className="wrap grid gap-8 py-12 sm:grid-cols-2 lg:grid-cols-[1.6fr_1fr_1fr_1fr]">
        <div><Logo /><p className="mt-4 max-w-xs text-sm">O guia dos bares, restaurantes e lanches da quebrada, feito para levar gente até a porta de quem cozinha.</p><p className="mt-3 text-sm font-semibold text-foam">Beba com moderação. Venda de bebida alcoólica só para maiores de 18 anos.</p></div>
        <nav aria-label="Para quem come" className="text-sm"><p className="font-bold text-brand">Para quem come</p><ul className="mt-2"><li><Link to="/estabelecimentos" className={a}>Onde comer</Link></li><li><Link to="/mapa" className={a}>Mapa</Link></li><li><Link to="/concurso" className={a}>Concurso</Link></li></ul></nav>
        <nav aria-label="Para quem cozinha" className="text-sm"><p className="font-bold text-brand">Para quem cozinha</p><ul className="mt-2"><li><Link to="/cadastrar" className={a}>Cadastrar estabelecimento</Link></li><li><Link to="/painel" className={a}>Meu painel</Link></li><li><Link to="/jurado" className={a}>Área do jurado</Link></li><li><a href="https://onibus.daquebrada.app.br/anuncie" className={a}>Anunciar</a></li></ul></nav>
        <nav aria-label="Daquebrada" className="text-sm"><p className="font-bold text-brand">Daquebrada</p><ul className="mt-2"><li><a href="https://daquebrada.app.br" className={a}>Todos os sites</a></li><li><a href="https://onibus.daquebrada.app.br/privacidade" className={a}>Privacidade</a></li><li><a href="https://onibus.daquebrada.app.br/termos" className={a}>Termos de uso</a></li></ul></nav>
      </div>
    </footer>
  )
}
