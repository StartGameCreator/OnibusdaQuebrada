import { Link } from 'react-router'
import { EcosystemGrid } from './EcosystemGrid'
import { Logo } from './Logo'

export function Footer() {
  return (
    <footer className="grain bg-ink text-cream/75">
      <div className="h-1.5 pole" aria-hidden />
      <div className="mx-auto grid max-w-7xl gap-10 px-4 py-14 sm:grid-cols-2 lg:grid-cols-[1.3fr_0.8fr_0.8fr_1fr_1.5fr]">
        <div>
          <Logo light />
          <p className="mt-4 max-w-xs text-sm leading-relaxed">A barbearia da quebrada no celular: horário marcado, fila sem ficar esperando na porta e o seu corte no feed.</p>
          <a href="https://daquebrada.app.br" className="mt-4 inline-block text-xs text-brand hover:underline">Parte da Daquebrada · todos os serviços com uma conta</a>
        </div>
        <nav aria-label="Cliente"><p className="kicker text-brand">Cliente</p><ul className="mt-3 space-y-2 text-sm">
          <li><Link to="/barbearias" className="hover:text-cream">Achar barbearia</Link></li><li><Link to="/feed" className="hover:text-cream">Feed de cortes</Link></li>
          <li><Link to="/loja" className="hover:text-cream">Loja</Link></li><li><Link to="/meus-horarios" className="hover:text-cream">Meus horários</Link></li></ul></nav>
        <nav aria-label="Barbearia"><p className="kicker text-brand">Barbearia</p><ul className="mt-3 space-y-2 text-sm">
          <li><Link to="/para-barbearias" className="hover:text-cream">Cadastrar barbearia</Link></li><li><Link to="/painel" className="hover:text-cream">Painel</Link></li></ul></nav>
        <nav aria-label="Conta"><p className="kicker text-brand">Conta</p><ul className="mt-3 space-y-2 text-sm">
          <li><a href="https://daquebrada.app.br/conta" className="hover:text-cream">Minha conta Daquebrada</a></li>
          <li><a href="https://onibus.daquebrada.app.br/privacidade" className="hover:text-cream">Privacidade</a></li>
          <li><a href="https://onibus.daquebrada.app.br/termos" className="hover:text-cream">Termos de uso</a></li></ul></nav>
        <nav aria-label="Ecossistema Daquebrada" className="max-w-sm"><p className="kicker mb-3 text-brand">Daquebrada</p><EcosystemGrid current="barbeiros" /></nav>
      </div>
      <p className="mx-auto max-w-7xl border-t border-white/10 px-4 py-5 text-xs text-cream/50">© {new Date().getFullYear()} Barbeiros da Quebrada · Daquebrada · DF e Entorno</p>
    </footer>
  )
}
