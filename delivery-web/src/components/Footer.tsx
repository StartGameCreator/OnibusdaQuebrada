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
        <div className="space-y-3"><div className="text-paper"><Logo /></div><p className="text-neutral-400">As lojas do seu bairro com entrega ou retirada. Cada loja recebe o pagamento na própria conta.</p></div>
        <nav aria-label="Para pedir"><h2 className={h}>Para pedir</h2><ul><li><Link to="/lojas" className={a}>Todas as lojas</Link></li>{cities.map((c) => <li key={c.slug}><Link to={`/cidade/${c.slug}`} className={a}>Delivery em {c.name}</Link></li>)}<li><Link to="/cupons" className={a}>Cupons</Link></li><li><Link to="/pedidos" className={a}>Meus pedidos</Link></li></ul></nav>
        <nav aria-label="Para vender e entregar"><h2 className={h}>Para vender e entregar</h2><ul><li><Link to="/cadastrar" className={a}>Cadastrar loja</Link></li><li><Link to="/painel" className={a}>Painel da loja</Link></li><li><Link to="/entregador" className={a}>Ser entregador</Link></li><li><a href="https://onibus.daquebrada.app.br/anuncie" className={a}>Anunciar</a></li></ul></nav>
        <div><h2 className={h}>Daquebrada</h2><EcosystemGrid current="delivery" /></div>
      </div>
      <p className="border-t border-white/10 px-4 py-4 text-center text-xs text-neutral-400">© {new Date().getFullYear()} Delivery Food da Quebrada · <Link to="/privacidade" className="hover:underline">Privacidade</Link> · <a href="https://onibus.daquebrada.app.br/termos" className="hover:underline">Termos de uso</a></p>
    </footer>
  )
}
