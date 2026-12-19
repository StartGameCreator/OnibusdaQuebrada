import { Link } from 'react-router'
import { Logo } from './Logo'
import { CATEGORIES } from '@/services/catalog'

export function Footer() {
  return (
    <footer className="border-t border-line bg-white">
      <div className="mx-auto max-w-6xl px-5 py-14">
        <div className="grid gap-10 md:grid-cols-[1.3fr_1fr_1fr_1fr]">
          <div>
            <Logo />
            <p className="mt-4 max-w-xs text-sm leading-relaxed text-neutral-600">Tecnologia feita com e para quem vive nas quebradas do DF e Entorno.</p>
          </div>
          <nav aria-label="Institucional">
            <p className="eyebrow">Institucional</p>
            <ul className="mt-3 space-y-2 text-sm">
              <li><Link to="/sobre" className="hover:underline">Sobre nós</Link></li>
              <li><Link to="/servicos" className="hover:underline">Serviços</Link></li>
              <li><Link to="/conta-unica" className="hover:underline">Uma conta para tudo</Link></li>
            </ul>
          </nav>
          <nav aria-label="Áreas">
            <p className="eyebrow">Áreas</p>
            <ul className="mt-3 space-y-2 text-sm">{CATEGORIES.map((c) => <li key={c.id}><Link to={`/servicos/${c.id}`} className="hover:underline">{c.name}</Link></li>)}</ul>
          </nav>
          <nav aria-label="Conta e privacidade">
            <p className="eyebrow">Conta</p>
            <ul className="mt-3 space-y-2 text-sm">
              <li><Link to="/conta" className="hover:underline">Minha conta</Link></li>
              <li><a href="https://onibus.daquebrada.app.br/privacidade" className="hover:underline">Privacidade</a></li>
              <li><a href="https://onibus.daquebrada.app.br/termos" className="hover:underline">Termos de uso</a></li>
            </ul>
          </nav>
        </div>
        <p className="mt-12 border-t border-line pt-6 text-xs text-neutral-500">© {new Date().getFullYear()} Daquebrada · DF e Entorno</p>
      </div>
    </footer>
  )
}
