import { useEffect } from 'react'
import { Link, NavLink, Outlet, useLocation } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { Building2, Bus, Car, MapPin, Menu, Music, Radio, Repeat2, Search, ShoppingBag, Wrench, GraduationCap, PartyPopper, Newspaper, CarTaxiFront, Hammer } from 'lucide-react'
import { api } from '@/services/api'
import { Logo } from './Logo'
import { Drawer } from './Drawer'
import { MiniRadio } from './MiniRadio'
import { MessengerDock } from '@/messenger/MessengerDock'
import { useRadioPlayer } from '@/stores/radioPlayer'
import { ECOSYSTEM } from '@/ecosystem'
import { placeLabel, placePath, usePlace } from '@/stores/regionStore'
import { useUi } from '@/stores/uiStore'
import type { Category } from '@/types'

export function Layout() {
  const cats = useQuery({ queryKey: ['categories'], queryFn: () => api<{ data: Category[] }>('/news/categories'), staleTime: 10 * 60_000 })
  const categories = cats.data?.data ?? []
  const { menuOpen: open, openMenu, closeMenu } = useUi()
  const { pathname } = useLocation()
  const place = usePlace((s) => s.place)
  const radioPlaying = useRadioPlayer((s) => s.playing)
  useEffect(() => { closeMenu(); window.scrollTo(0, 0) }, [pathname, closeMenu])
  const today = new Date().toLocaleDateString('pt-BR', { weekday: 'long', day: 'numeric', month: 'long' })
  const tab = ({ isActive }: { isActive: boolean }) => `relative block whitespace-nowrap px-1 py-2.5 text-[13px] font-bold uppercase tracking-wide ${isActive ? 'text-ink after:absolute after:inset-x-0 after:bottom-0 after:h-1 after:bg-brand dark:text-paper' : 'text-neutral-500 hover:text-ink dark:hover:text-paper'}`

  return (
    <div className="min-h-dvh bg-paper text-ink dark:bg-ink dark:text-paper">
      <a href="#conteudo" className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-[70] focus:rounded focus:bg-ink focus:px-3 focus:py-2 focus:text-paper">Pular para o conteúdo</a>

      <header className="sticky top-0 z-40 shadow-sm">
        <div className="bg-brand text-ink">
          <div className="mx-auto grid max-w-6xl grid-cols-[1fr_auto_1fr] items-center gap-2 px-3 py-2 sm:py-3">
            <button onClick={() => openMenu()} aria-label="Abrir menu" aria-expanded={open} className="flex items-center gap-2 justify-self-start rounded-lg px-2 py-2 font-extrabold uppercase tracking-wide hover:bg-black/10">
              <Menu size={26} /> <span className="hidden text-sm sm:inline">Menu</span>
            </button>
            <Link to="/" aria-label="Política da Quebrada, capa"><Logo compact /></Link>
            <div className="flex items-center gap-1 justify-self-end">
              <Link to={place ? placePath(place) : '/'} onClick={(e) => { if (!place) { e.preventDefault(); openMenu(true) } }} className="flex max-w-[44vw] items-center gap-1 rounded-lg px-2 py-2 text-sm font-bold hover:bg-black/10">
                <MapPin size={16} className="shrink-0" /> <span className="hidden truncate sm:inline">{place ? placeLabel(place) : 'Estado e cidade'}</span><span className="sm:hidden">{place ? (place.id ? place.name?.split(' ')[0] : place.uf) : 'Local'}</span>
              </Link>
              <Link to="/busca" aria-label="Buscar" className="rounded-lg p-2 hover:bg-black/10"><Search size={22} /></Link>
            </div>
          </div>
        </div>
        <nav aria-label="Editorias" className="border-b border-black/10 bg-paper/95 backdrop-blur dark:border-white/10 dark:bg-ink/95">
          <ul className="mx-auto flex max-w-6xl gap-5 overflow-x-auto px-4 [scrollbar-width:none]">
            <li><NavLink to="/" end className={tab}>Capa</NavLink></li>
            <li><NavLink to="/ultimas" className={tab}>Últimas</NavLink></li>
            <li><NavLink to="/videos" className={tab}>Vídeos</NavLink></li>
            <li><NavLink to="/estados" className={tab}>Estados</NavLink></li>
            <li><NavLink to="/nacional" className={tab}>Nacional</NavLink></li>
            {categories.map((c) => <li key={c.slug}><NavLink to={`/editoria/${c.slug}`} className={tab}>{c.name}</NavLink></li>)}
          </ul>
        </nav>
      </header>

      <Drawer open={open} onClose={closeMenu} categories={categories} />

      <p className="mx-auto max-w-6xl px-4 pt-3 text-xs capitalize text-neutral-500">{today} · {place ? placeLabel(place) : 'Brasil'}</p>
      <main id="conteudo" className="mx-auto max-w-6xl px-4 pb-16 pt-3">
        <Outlet />
      </main>

      <footer className="bg-ink text-sm text-neutral-300">
        <div className="mx-auto grid max-w-6xl gap-8 px-4 py-12 sm:grid-cols-2 lg:grid-cols-4">
          <div className="space-y-3">
            <span className="text-paper"><Logo /></span>
            <p className="text-neutral-400">Política explicada a partir das quebradas: da câmara da sua cidade ao Congresso, com filtro por estado e cidade (IBGE). Apartidário: a opinião é de quem assina.</p>
          </div>
          <div>
            <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Editorias</h2>
            <ul className="space-y-1.5">{categories.map((c) => <li key={c.slug}><Link to={`/editoria/${c.slug}`} className="hover:text-brand">{c.name}</Link></li>)}<li><Link to="/videos" className="hover:text-brand">Vídeos</Link></li></ul>
          </div>
          <div>
            <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Portal</h2>
            <ul className="space-y-1.5">
              <li><Link to="/envie-sua-pauta" className="hover:text-brand">Envie sua pauta</Link></li>
              <li><Link to="/expediente" className="hover:text-brand">Expediente e política editorial</Link></li>
              <li><Link to="/privacidade" className="hover:text-brand">Privacidade</Link></li>
              <li><Link to="/estados" className="hover:text-brand">Política por estado</Link></li>
              <li><a href="https://api.daquebrada.app.br/api/v1/news/feed.xml?portal=politica" className="hover:text-brand">RSS</a></li>
            </ul>
          </div>
          <div>
            <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Daquebrada</h2>
            <ul className="space-y-2">
              <li><a href={ECOSYSTEM.lojas.url} className="flex items-center gap-2 font-bold text-paper hover:text-brand"><ShoppingBag size={16} className="text-brand" /> {ECOSYSTEM.lojas.name} <span className="rounded bg-brand px-1 text-[10px] uppercase text-ink">{ECOSYSTEM.lojas.badge}</span></a></li>
              <li><a href={ECOSYSTEM.noticias.url} className="flex items-center gap-2 hover:text-brand"><Newspaper size={16} /> {ECOSYSTEM.noticias.name}</a></li>
              <li><a href={ECOSYSTEM.onibus.url} className="flex items-center gap-2 hover:text-brand"><Bus size={16} /> {ECOSYSTEM.onibus.name}</a></li>
              <li><a href={ECOSYSTEM.radio.url} className="flex items-center gap-2 hover:text-brand"><Radio size={16} /> {ECOSYSTEM.radio.name}</a></li>
              <li><a href={ECOSYSTEM.imoveis.url} className="flex items-center gap-2 hover:text-brand"><Building2 size={16} /> {ECOSYSTEM.imoveis.name}</a></li>
              <li><a href={ECOSYSTEM.gambiras.url} className="flex items-center gap-2 hover:text-brand"><Repeat2 size={16} /> {ECOSYSTEM.gambiras.name}</a></li>
              <li><a href={ECOSYSTEM.carangos.url} className="flex items-center gap-2 hover:text-brand"><Car size={16} /> {ECOSYSTEM.carangos.name}</a></li>
              <li><a href={ECOSYSTEM.cultura.url} className="flex items-center gap-2 hover:text-brand"><Music size={16} /> {ECOSYSTEM.cultura.name}</a></li>
              <li><a href={ECOSYSTEM.profissionais.url} className="flex items-center gap-2 hover:text-brand"><Wrench size={16} /> {ECOSYSTEM.profissionais.name}</a></li>
              <li><a href={ECOSYSTEM.cursos.url} className="flex items-center gap-2 hover:text-brand"><GraduationCap size={16} /> {ECOSYSTEM.cursos.name}</a></li>
              <li><a href={ECOSYSTEM.eventos.url} className="flex items-center gap-2 hover:text-brand"><PartyPopper size={16} /> {ECOSYSTEM.eventos.name}</a></li>
              <li><a href={ECOSYSTEM.motorista.url} className="flex items-center gap-2 hover:text-brand"><CarTaxiFront size={16} /> {ECOSYSTEM.motorista.name}</a></li><li><a href={ECOSYSTEM.marceneiro.url} className="flex items-center gap-2 hover:text-brand"><Hammer size={16} /> {ECOSYSTEM.marceneiro.name}</a></li>
              <li><a href={ECOSYSTEM.anuncie.url} className="mt-2 inline-flex rounded-lg bg-brand px-3 py-2 font-bold text-ink">Anuncie no portal</a></li>
            </ul>
          </div>
        </div>
        <p className="border-t border-white/10 py-4 text-center text-xs text-neutral-500">© {new Date().getFullYear()} Política da Quebrada · daquebrada.app.br · Estados e municípios: IBGE</p>
      </footer>
      <MiniRadio />
      <MessengerDock app="politica_site" listening={radioPlaying} mobileOffset={radioPlaying ? 'bottom-20' : 'bottom-5'} desktopOffset={radioPlaying ? 'lg:bottom-12' : ''} />
    </div>
  )
}
