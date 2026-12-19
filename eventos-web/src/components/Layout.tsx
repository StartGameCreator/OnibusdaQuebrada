import { useCallback, useEffect, useState, type FormEvent } from 'react'
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router'
import { Briefcase, Bus, Camera, GraduationCap, Menu, Music, Newspaper, Radio, Search, ShoppingBag, User, Landmark, CarTaxiFront, Hammer } from 'lucide-react'
import { Logo } from './Logo'
import { Drawer } from './Drawer'
import { ECOSYSTEM } from '@/ecosystem'
import { useAuthStore } from '@/stores/authStore'
import { useMe } from '@/lib'
import { MessengerDock } from '@/messenger/MessengerDock'

export function Layout() {
  const [open, setOpen] = useState(false)
  const close = useCallback(() => setOpen(false), [])
  const { pathname } = useLocation()
  const navigate = useNavigate()
  const token = useAuthStore((s) => s.token)
  const me = useMe().data?.data
  const [q, setQ] = useState('')
  useEffect(() => { setOpen(false); window.scrollTo(0, 0) }, [pathname])
  const search = (e: FormEvent) => { e.preventDefault(); navigate(`/coberturas?q=${encodeURIComponent(q.trim())}`) }
  const tab = ({ isActive }: { isActive: boolean }) => `shrink-0 border-b-[3px] px-3 py-2 text-sm font-bold ${isActive ? 'border-brand text-white' : 'border-transparent text-neutral-400 hover:text-white'}`

  return (
    <div className="min-h-dvh bg-[#0B0B0B] text-neutral-100">
      <a href="#conteudo" className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-[70] focus:rounded focus:bg-brand focus:px-3 focus:py-2 focus:text-ink">Pular para o conteúdo</a>
      <header className="sticky top-0 z-40 border-b border-white/10 bg-[#0B0B0B]/90 backdrop-blur-md">
        <div className="mx-auto flex max-w-7xl flex-wrap items-center gap-2 px-3 py-2 sm:flex-nowrap sm:px-4">
          <button onClick={() => setOpen(true)} aria-label="Abrir menu" aria-expanded={open} className="rounded-lg p-2 text-white hover:bg-white/10"><Menu size={24} /></button>
          <Link to="/" aria-label="Eventos da Quebrada, início"><Logo compact /></Link>
          <form onSubmit={search} role="search" className="order-last w-full sm:order-none sm:mx-4 sm:w-auto sm:flex-1">
            <label className="relative block">
              <span className="sr-only">Buscar festa, lugar ou fotógrafo</span>
              <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar festa, lugar ou fotógrafo" className="h-11 w-full rounded-xl border border-white/15 bg-white/5 pl-4 pr-12 text-[15px] text-white placeholder:text-neutral-500 focus:border-brand focus:outline-none" />
              <button className="absolute right-1 top-1 grid size-9 place-items-center rounded-lg bg-brand text-ink" aria-label="Buscar"><Search size={18} /></button>
            </label>
          </form>
          <div className="ml-auto flex items-center gap-1 sm:ml-0">
            {me?.can_create && <Link to="/painel" className="inline-flex min-h-10 items-center gap-1 rounded-xl bg-brand px-3 text-sm font-bold text-ink"><Camera size={16} /> <span className="hidden sm:inline">Publicar</span></Link>}
            {token ? <Link to="/minhas-fotos" aria-label="Minhas fotos" className="rounded-lg p-2 text-white hover:bg-white/10"><User size={22} /></Link> : <Link to="/entrar" aria-label="Entrar" className="rounded-lg p-2 text-white hover:bg-white/10"><User size={22} /></Link>}
          </div>
        </div>
        <nav aria-label="Seções" className="mx-auto flex max-w-7xl gap-1 overflow-x-auto px-3 sm:px-4">
          <NavLink to="/" end className={tab}>Destaques</NavLink>
          <NavLink to="/coberturas" className={tab}>Coberturas</NavLink>
          <NavLink to="/videos" className={tab}>Vídeos</NavLink>
          <NavLink to="/agenda" className={tab}>Agenda</NavLink>
          <NavLink to="/painel" className={tab}>{me?.can_create ? 'Meu painel' : 'Seja parceiro'}</NavLink>
        </nav>
      </header>

      <Drawer open={open} onClose={close} logged={!!token} canPublish={!!me?.can_create} />
      <main id="conteudo"><Outlet /></main>

      <footer className="mt-16 border-t border-white/10 bg-black text-sm text-neutral-400">
        <div className="mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:grid-cols-2 lg:grid-cols-4">
          <div className="space-y-3 lg:col-span-2"><Logo /><p>As festas da quebrada contadas em fotos e vídeos, com capricho, e a agenda do que vem por aí. Apareceu numa foto e não quer? <Link to="/privacidade" className="font-semibold text-brand underline">Peça a remoção</Link>: ela sai do ar na hora.</p></div>
          <div>
            <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Eventos</h2>
            <ul className="space-y-2">
              <li><Link to="/coberturas" className="hover:text-white">Coberturas</Link></li>
              <li><Link to="/videos" className="hover:text-white">Vídeos</Link></li>
              <li><Link to="/agenda" className="hover:text-white">Agenda</Link></li>
              <li><Link to="/painel" className="hover:text-white">Fotógrafos e produtores</Link></li>
              <li><Link to="/privacidade" className="hover:text-white">Privacidade e remoção</Link></li>
            </ul>
          </div>
          <div>
            <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Daquebrada</h2>
            <ul className="space-y-2">
              <li><a href={ECOSYSTEM.lojas.url} className="flex items-center gap-2 font-bold text-brand"><ShoppingBag size={16} /> {ECOSYSTEM.lojas.name}</a></li>
              <li><a href={ECOSYSTEM.radio.url} className="flex items-center gap-2 hover:text-white"><Radio size={16} /> {ECOSYSTEM.radio.name}</a></li>
              <li><a href={ECOSYSTEM.noticias.url} className="flex items-center gap-2 hover:text-white"><Newspaper size={16} /> {ECOSYSTEM.noticias.name}</a></li>
              <li><a href={ECOSYSTEM.politica.url} className="flex items-center gap-2 hover:text-white"><Landmark size={16} /> {ECOSYSTEM.politica.name}</a></li>
              <li><a href={ECOSYSTEM.motorista.url} className="flex items-center gap-2 hover:text-white"><CarTaxiFront size={16} /> {ECOSYSTEM.motorista.name}</a></li><li><a href={ECOSYSTEM.marceneiro.url} className="flex items-center gap-2 hover:text-white"><Hammer size={16} /> {ECOSYSTEM.marceneiro.name}</a></li>
              <li><a href={ECOSYSTEM.cultura.url} className="flex items-center gap-2 hover:text-white"><Music size={16} /> {ECOSYSTEM.cultura.name}</a></li>
              <li><a href={ECOSYSTEM.onibus.url} className="flex items-center gap-2 hover:text-white"><Bus size={16} /> {ECOSYSTEM.onibus.name}</a></li>
              <li><a href={ECOSYSTEM.profissionais.url} className="flex items-center gap-2 hover:text-white"><Briefcase size={16} /> {ECOSYSTEM.profissionais.name}</a></li>
              <li><a href={ECOSYSTEM.cursos.url} className="flex items-center gap-2 hover:text-white"><GraduationCap size={16} /> {ECOSYSTEM.cursos.name}</a></li>
            </ul>
          </div>
        </div>
        <p className="border-t border-white/10 py-4 text-center text-xs text-neutral-500">© {new Date().getFullYear()} Eventos da Quebrada · daquebrada.app.br · Fotos com crédito de quem fotografou.</p>
      </footer>
      <MessengerDock app="eventos_site" mobileOffset="bottom-5" />
    </div>
  )
}
