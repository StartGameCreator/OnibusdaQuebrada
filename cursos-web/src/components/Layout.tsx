import { useCallback, useEffect, useState, type FormEvent } from 'react'
import { Link, Outlet, useLocation, useNavigate, useSearchParams } from 'react-router'
import { BookOpenCheck, Briefcase, Building2, Bus, Car, Menu, Music, Newspaper, Radio, Repeat2, Search, ShoppingBag, User, PartyPopper, Landmark, CarTaxiFront, Hammer } from 'lucide-react'
import { Logo } from './Logo'
import { Drawer } from './Drawer'
import { ECOSYSTEM } from '@/ecosystem'
import { useAuthStore } from '@/stores/authStore'
import { MessengerDock } from '@/messenger/MessengerDock'

export function Layout() {
  const [open, setOpen] = useState(false)
  const close = useCallback(() => setOpen(false), [])
  const { pathname } = useLocation()
  const [params] = useSearchParams()
  const navigate = useNavigate()
  const token = useAuthStore((s) => s.token)
  const [q, setQ] = useState(params.get('q') ?? '')
  useEffect(() => { setOpen(false); window.scrollTo(0, 0) }, [pathname])
  useEffect(() => setQ(params.get('q') ?? ''), [params])
  const search = (e: FormEvent) => { e.preventDefault(); navigate(`/?q=${encodeURIComponent(q.trim())}`) }

  return (
    <div className="min-h-dvh bg-mist text-ink">
      <a href="#conteudo" className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-[70] focus:rounded focus:bg-ink focus:px-3 focus:py-2 focus:text-paper">Pular para o conteúdo</a>
      <header className="sticky top-0 z-40 bg-brand shadow-sm">
        <div className="mx-auto flex max-w-7xl flex-wrap items-center gap-2 px-3 py-2 sm:flex-nowrap sm:px-4">
          <button onClick={() => setOpen(true)} aria-label="Abrir menu" aria-expanded={open} className="rounded-lg p-2 hover:bg-black/10"><Menu size={24} /></button>
          <Link to="/" aria-label="Cursos da Quebrada, início"><Logo compact /></Link>
          <form onSubmit={search} role="search" className="order-last w-full sm:order-none sm:mx-4 sm:w-auto sm:flex-1">
            <label className="relative block">
              <span className="sr-only">Buscar curso</span>
              <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="O que você quer aprender? Ex.: elétrica, bolo, Excel" className="h-11 w-full rounded-xl border-2 border-ink bg-white pl-4 pr-12 text-[15px] focus:outline-none" />
              <button className="absolute right-1 top-1 grid size-9 place-items-center rounded-lg bg-ink text-brand" aria-label="Buscar"><Search size={18} /></button>
            </label>
          </form>
          <div className="ml-auto flex items-center gap-1 sm:ml-0">
            {token && <Link to="/meus-cursos" className="inline-flex min-h-10 items-center gap-1 rounded-xl bg-ink px-3 text-sm font-bold text-brand hover:bg-neutral-800"><BookOpenCheck size={16} /> <span className="hidden sm:inline">Meus cursos</span></Link>}
            {!token && <Link to="/entrar" aria-label="Entrar" className="rounded-lg p-2 hover:bg-black/10"><User size={22} /></Link>}
          </div>
        </div>
      </header>

      <Drawer open={open} onClose={close} logged={!!token} />
      <main id="conteudo"><Outlet /></main>

      <footer className="mt-16 bg-ink text-sm text-neutral-300">
        <div className="mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:grid-cols-2 lg:grid-cols-3">
          <div className="space-y-3"><span className="text-paper"><Logo /></span><p className="text-neutral-400">Cursos gratuitos em vídeo, organizados em aulas, para aprender uma profissão ou melhorar a sua. Depois, ofereça seus serviços no {ECOSYSTEM.profissionais.name}.</p></div>
          <div>
            <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Cursos</h2>
            <ul className="space-y-2">
              <li><Link to="/" className="hover:text-brand">Todos os cursos</Link></li>
              <li><Link to="/meus-cursos" className="hover:text-brand">Meus cursos</Link></li>
              <li><Link to="/sobre" className="hover:text-brand">Como funciona</Link></li>
              <li><Link to="/privacidade" className="hover:text-brand">Privacidade</Link></li>
            </ul>
          </div>
          <div>
            <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Daquebrada</h2>
            <ul className="space-y-2">
              <li><a href={ECOSYSTEM.lojas.url} className="flex items-center gap-2 font-bold text-brand"><ShoppingBag size={16} /> {ECOSYSTEM.lojas.name}</a></li>
              <li><a href={ECOSYSTEM.profissionais.url} className="flex items-center gap-2 hover:text-brand"><Briefcase size={16} /> {ECOSYSTEM.profissionais.name}</a></li>
              <li><a href={ECOSYSTEM.eventos.url} className="flex items-center gap-2 hover:text-brand"><PartyPopper size={16} /> {ECOSYSTEM.eventos.name}</a></li>
              <li><a href={ECOSYSTEM.politica.url} className="flex items-center gap-2 hover:text-brand"><Landmark size={16} /> {ECOSYSTEM.politica.name}</a></li>
              <li><a href={ECOSYSTEM.motorista.url} className="flex items-center gap-2 hover:text-brand"><CarTaxiFront size={16} /> {ECOSYSTEM.motorista.name}</a></li><li><a href={ECOSYSTEM.marceneiro.url} className="flex items-center gap-2 hover:text-brand"><Hammer size={16} /> {ECOSYSTEM.marceneiro.name}</a></li>
              <li><a href={ECOSYSTEM.onibus.url} className="flex items-center gap-2 hover:text-brand"><Bus size={16} /> {ECOSYSTEM.onibus.name}</a></li>
              <li><a href={ECOSYSTEM.radio.url} className="flex items-center gap-2 hover:text-brand"><Radio size={16} /> {ECOSYSTEM.radio.name}</a></li>
              <li><a href={ECOSYSTEM.noticias.url} className="flex items-center gap-2 hover:text-brand"><Newspaper size={16} /> {ECOSYSTEM.noticias.name}</a></li>
              <li><a href={ECOSYSTEM.imoveis.url} className="flex items-center gap-2 hover:text-brand"><Building2 size={16} /> {ECOSYSTEM.imoveis.name}</a></li>
              <li><a href={ECOSYSTEM.gambiras.url} className="flex items-center gap-2 hover:text-brand"><Repeat2 size={16} /> {ECOSYSTEM.gambiras.name}</a></li>
              <li><a href={ECOSYSTEM.carangos.url} className="flex items-center gap-2 hover:text-brand"><Car size={16} /> {ECOSYSTEM.carangos.name}</a></li>
              <li><a href={ECOSYSTEM.cultura.url} className="flex items-center gap-2 hover:text-brand"><Music size={16} /> {ECOSYSTEM.cultura.name}</a></li>
            </ul>
          </div>
        </div>
        <p className="border-t border-white/10 py-4 text-center text-xs text-neutral-500">© {new Date().getFullYear()} Cursos da Quebrada · daquebrada.app.br · Os vídeos ficam no YouTube e no Facebook de quem os produziu.</p>
      </footer>
      <MessengerDock app="cursos_site" mobileOffset="bottom-5" />
    </div>
  )
}
