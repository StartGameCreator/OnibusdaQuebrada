import { Link } from 'react-router'
import { useCatalog } from '@/services/catalog'
import { EcosystemGrid } from './EcosystemGrid'
import { Logo } from './Logo'

export function Footer() {
  const cities = useCatalog()?.cities ?? []
  const h = 'mb-3 text-xs font-extrabold uppercase tracking-widest text-brand'
  const a = 'inline-block py-1.5 hover:text-brand'
  return (
    <footer className="no-print mt-16 bg-ink text-sm text-neutral-300">
      <div className="wrap grid gap-8 py-12 sm:grid-cols-2 lg:grid-cols-[1.3fr_1fr_1fr_1.4fr]">
        <div className="space-y-3"><div className="text-paper"><Logo /></div><p className="text-neutral-400">Oficinas da quebrada no mapa, com fotos, avaliações de clientes e horário marcado pelo celular.</p></div>
        <nav aria-label="Para quem dirige"><h2 className={h}>Para quem dirige</h2><ul><li><Link to="/oficinas" className={a}>Achar oficina</Link></li>{cities.map((c) => <li key={c.slug}><Link to={`/oficinas/${c.slug}`} className={a}>Oficinas em {c.name}</Link></li>)}<li><Link to="/meus-agendamentos" className={a}>Meus agendamentos</Link></li></ul></nav>
        <nav aria-label="Para quem conserta"><h2 className={h}>Para quem conserta</h2><ul><li><Link to="/cadastrar" className={a}>Cadastrar oficina</Link></li><li><Link to="/painel" className={a}>Painel da oficina</Link></li><li><a href="https://onibus.daquebrada.app.br/anuncie" className={a}>Anunciar</a></li></ul></nav>
        <div><h2 className={h}>Daquebrada</h2><EcosystemGrid current="mecanicos" /></div>
      </div>
      <p className="border-t border-white/10 px-4 py-4 text-center text-xs text-neutral-400">© {new Date().getFullYear()} Mecânicos da Quebrada · <Link to="/privacidade" className="hover:underline">Privacidade</Link> · <a href="https://onibus.daquebrada.app.br/termos" className="hover:underline">Termos de uso</a></p>
    </footer>
  )
}
