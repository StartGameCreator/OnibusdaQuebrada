import { Link } from 'react-router'
import { Logo } from './Logo'
import { CATEGORIES, SITES } from '@/services/catalog'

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
              <li><Link to="/conheca" className="hover:underline">Conheça a Daquebrada</Link></li>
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
        <nav aria-label="Todos os sites" className="mt-12 border-t border-line pt-8">
          <p className="eyebrow">Todos os sites</p>
          <ul className="mt-4 grid grid-cols-4 gap-x-2 gap-y-4 sm:grid-cols-8">
            {SITES.map((s) => {
              const Icon = s.icon
              return (
                <li key={s.id}>
                  <a href={s.url} title={`${s.name} · ${s.tagline}`} aria-label={s.name} className="group flex flex-col items-center gap-2 text-center text-xs font-medium">
                    <span className="grid h-12 w-12 place-items-center rounded-2xl bg-brand/90 transition-transform duration-200 group-hover:-rotate-6"><Icon className="h-5 w-5" aria-hidden /></span>
                    <span className="group-hover:underline">{s.name.replace(/ da Quebrada$/, '')}</span>
                  </a>
                </li>
              )
            })}
          </ul>
        </nav>
        <p className="mt-12 border-t border-line pt-6 text-xs text-neutral-500">© {new Date().getFullYear()} Daquebrada · DF e Entorno</p>
      </div>
    </footer>
  )
}
