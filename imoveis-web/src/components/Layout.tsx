import { useCallback, useEffect, useState } from 'react'
import { Link, NavLink, Outlet, useLocation } from 'react-router'
import { Building2, Bus, Car, Heart, Menu, Music, Newspaper, Plus, Radio, Repeat2, ShoppingBag, User, Wrench, GraduationCap, PartyPopper, Landmark, CarTaxiFront, Hammer } from 'lucide-react'
import { Logo } from './Logo'
import { Drawer } from './Drawer'
import { ECOSYSTEM } from '@/ecosystem'
import { useAuthStore } from '@/stores/authStore'
import { MessengerDock } from '@/messenger/MessengerDock'

export function Layout() {
  const [open, setOpen] = useState(false)
  const close = useCallback(() => setOpen(false), [])
  const { pathname } = useLocation()
  const token = useAuthStore((s) => s.token)
  useEffect(() => { setOpen(false); if (!pathname.startsWith('/comprar') && !pathname.startsWith('/alugar')) window.scrollTo(0, 0) }, [pathname])
  const tab = ({ isActive }: { isActive: boolean }) => `rounded-lg px-3 py-2 text-sm font-bold ${isActive ? 'bg-ink text-paper' : 'hover:bg-black/5'}`
  const searchPage = pathname.startsWith('/comprar') || pathname.startsWith('/alugar')

  return (
    <div className="min-h-dvh bg-paper text-ink">
      <a href="#conteudo" className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-[70] focus:rounded focus:bg-ink focus:px-3 focus:py-2 focus:text-paper">Pular para o conteúdo</a>
      <header className="sticky top-0 z-40 border-b border-black/10 bg-white/95 backdrop-blur">
        <div className={`mx-auto flex items-center gap-2 px-3 py-2 sm:px-4 ${searchPage ? 'max-w-none' : 'max-w-7xl'}`}>
          <button onClick={() => setOpen(true)} aria-label="Abrir menu" aria-expanded={open} className="flex items-center gap-2 rounded-lg p-2 font-extrabold uppercase hover:bg-black/5"><Menu size={24} /><span className="hidden text-sm sm:inline">Menu</span></button>
          <Link to="/" aria-label="Imóveis da Quebrada, início" className="mr-2"><Logo compact /></Link>
          <nav aria-label="Principal" className="hidden items-center gap-1 md:flex">
            <NavLink to="/comprar" className={tab}>Comprar</NavLink>
            <NavLink to="/alugar" className={tab}>Alugar</NavLink>
          </nav>
          <div className="ml-auto flex items-center gap-1">
            <Link to="/favoritos" aria-label="Favoritos" className="rounded-lg p-2 hover:bg-black/5"><Heart size={22} /></Link>
            <Link to={token ? '/painel' : '/entrar'} aria-label={token ? 'Meus anúncios' : 'Entrar'} className="rounded-lg p-2 hover:bg-black/5"><User size={22} /></Link>
            <Link to="/anunciar" className="btn-primary ml-1 min-h-10 px-3 text-sm"><Plus size={18} /><span className="hidden sm:inline">Anunciar imóvel</span><span className="sm:hidden">Anunciar</span></Link>
          </div>
        </div>
      </header>

      <Drawer open={open} onClose={close} logged={!!token} />

      <main id="conteudo"><Outlet /></main>

      {!searchPage && (
        <footer className="mt-16 bg-ink text-sm text-neutral-300">
          <div className="mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:grid-cols-2 lg:grid-cols-4">
            <div className="space-y-3"><span className="text-paper"><Logo /></span><p className="text-neutral-400">Casas, apartamentos e lotes do DF e Entorno, com fotos leves e anúncios conferidos antes de ir ao ar.</p></div>
            <div>
              <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Imóveis</h2>
              <ul className="space-y-1.5"><li><Link to="/comprar" className="hover:text-brand">Comprar</Link></li><li><Link to="/alugar" className="hover:text-brand">Alugar</Link></li><li><Link to="/anunciar" className="hover:text-brand">Anunciar imóvel</Link></li><li><Link to="/seguranca" className="hover:text-brand">Dicas contra golpes</Link></li><li><Link to="/privacidade" className="hover:text-brand">Privacidade</Link></li></ul>
            </div>
            <div>
              <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Daquebrada</h2>
              <ul className="space-y-2">
                <li><a href={ECOSYSTEM.lojas.url} className="flex items-center gap-2 font-bold text-paper hover:text-brand"><ShoppingBag size={16} className="text-brand" /> {ECOSYSTEM.lojas.name} <span className="rounded bg-brand px-1 text-[10px] uppercase text-ink">{ECOSYSTEM.lojas.badge}</span></a></li>
                <li><a href={ECOSYSTEM.onibus.url} className="flex items-center gap-2 hover:text-brand"><Bus size={16} /> {ECOSYSTEM.onibus.name}</a></li>
                <li><a href={ECOSYSTEM.radio.url} className="flex items-center gap-2 hover:text-brand"><Radio size={16} /> {ECOSYSTEM.radio.name}</a></li>
                <li><a href={ECOSYSTEM.noticias.url} className="flex items-center gap-2 hover:text-brand"><Newspaper size={16} /> {ECOSYSTEM.noticias.name}</a></li>
                <li><a href={ECOSYSTEM.gambiras.url} className="flex items-center gap-2 hover:text-brand"><Repeat2 size={16} /> {ECOSYSTEM.gambiras.name}</a></li>
                <li><a href={ECOSYSTEM.carangos.url} className="flex items-center gap-2 hover:text-brand"><Car size={16} /> {ECOSYSTEM.carangos.name}</a></li>
                <li><a href={ECOSYSTEM.cultura.url} className="flex items-center gap-2 hover:text-brand"><Music size={16} /> {ECOSYSTEM.cultura.name}</a></li>
                <li><a href={ECOSYSTEM.profissionais.url} className="flex items-center gap-2 hover:text-brand"><Wrench size={16} /> {ECOSYSTEM.profissionais.name}</a></li>
                <li><a href={ECOSYSTEM.cursos.url} className="flex items-center gap-2 hover:text-brand"><GraduationCap size={16} /> {ECOSYSTEM.cursos.name}</a></li>
                <li><a href={ECOSYSTEM.eventos.url} className="flex items-center gap-2 hover:text-brand"><PartyPopper size={16} /> {ECOSYSTEM.eventos.name}</a></li>
                <li><a href={ECOSYSTEM.politica.url} className="flex items-center gap-2 hover:text-brand"><Landmark size={16} /> {ECOSYSTEM.politica.name}</a></li>
                <li><a href={ECOSYSTEM.motorista.url} className="flex items-center gap-2 hover:text-brand"><CarTaxiFront size={16} /> {ECOSYSTEM.motorista.name}</a></li><li><a href={ECOSYSTEM.marceneiro.url} className="flex items-center gap-2 hover:text-brand"><Hammer size={16} /> {ECOSYSTEM.marceneiro.name}</a></li>
              </ul>
            </div>
            <div>
              <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Tem um imóvel?</h2>
              <p className="text-neutral-400">Anuncie como proprietário, corretor ou imobiliária. As fotos são otimizadas automaticamente.</p>
              <Link to="/anunciar" className="mt-3 inline-flex items-center gap-2 rounded-lg bg-brand px-3 py-2 font-bold text-ink"><Building2 size={16} /> Anunciar</Link>
            </div>
          </div>
          <p className="border-t border-white/10 py-4 text-center text-xs text-neutral-500">© {new Date().getFullYear()} Imóveis da Quebrada · daquebrada.app.br</p>
        </footer>
      )}
      <MessengerDock app="imoveis_site" mobileOffset="bottom-5" />
    </div>
  )
}
