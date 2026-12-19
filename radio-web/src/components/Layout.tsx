import { useEffect, useState } from 'react'
import { Link, NavLink, Outlet, useLocation } from 'react-router'
import { CalendarDays, Home, ListMusic, Menu, MessagesSquare, User } from 'lucide-react'
import { Logo } from './Logo'
import { Drawer } from './Drawer'
import { PlayerBar } from './PlayerBar'
import { Footer } from './Footer'
import { GeoConsent } from '@/audience/GeoConsent'
import { MessengerDock } from '@/messenger/MessengerDock'
import { usePlayer } from '@/stores/playerStore'
import { useMe } from '@/hooks/useMe'

const nav = [
  { to: '/', label: 'Início', icon: Home, end: true },
  { to: '/salas', label: 'Salas', icon: MessagesSquare },
  { to: '/pedidos', label: 'Pedidos', icon: ListMusic },
  { to: '/programacao', label: 'Programação', icon: CalendarDays },
  { to: '/perfil', label: 'Perfil', icon: User },
]

export function Layout() {
  const playing = usePlayer((s) => s.playing)
  useMe()
  const [open, setOpen] = useState(false)
  const { pathname, hash } = useLocation()

  // Âncoras da página inicial (#reportagens, #promocoes, #lojistas) e topo ao trocar de página
  useEffect(() => {
    if (hash) {
      const t = setTimeout(() => document.getElementById(hash.slice(1))?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 120)
      return () => clearTimeout(t)
    }
    window.scrollTo(0, 0)
  }, [pathname, hash])

  return (
    <div className="min-h-dvh bg-ink text-paper">
      <a href="#conteudo" className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-[70] focus:rounded focus:bg-brand focus:px-3 focus:py-2 focus:text-ink">Pular para o conteúdo</a>
      <header className="sticky top-0 z-40 border-b border-white/10 bg-ink/85 backdrop-blur-md">
        <div className="mx-auto flex max-w-6xl items-center gap-3 px-4 py-3">
          <button onClick={() => setOpen(true)} aria-label="Abrir menu" aria-expanded={open} className="rounded-xl p-2 hover:bg-white/10"><Menu /></button>
          <Link to="/" className="mr-auto"><Logo compact /></Link>
          <nav aria-label="Principal" className="hidden gap-1 lg:flex">
            {nav.map(({ to, label, end }) => (
              <NavLink key={to} to={to} end={end} className={({ isActive }) => `rounded-full px-3 py-1.5 text-sm font-semibold ${isActive ? 'bg-brand text-ink' : 'text-neutral-300 hover:bg-white/10'}`}>{label}</NavLink>
            ))}
          </nav>
        </div>
      </header>

      <Drawer open={open} onClose={() => setOpen(false)} />

      <main id="conteudo" className="mx-auto max-w-6xl pb-8">
        <Outlet />
      </main>
      {!/^\/salas\/[^/]+/.test(pathname) && <Footer />}
      <div className="h-36 lg:h-20" aria-hidden="true" />

      <MessengerDock app="radio_site" listening={playing} mobileOffset="bottom-40" desktopOffset="lg:bottom-20" />
      <div className="fixed inset-x-0 bottom-0 z-40">
        <GeoConsent show={playing} className="mx-3 mb-2 sm:mx-auto sm:max-w-md" />
        <PlayerBar />
        <nav aria-label="Navegação" className="grid grid-cols-5 border-t border-white/10 bg-ink pb-[env(safe-area-inset-bottom)] lg:hidden">
          {nav.map(({ to, label, icon: Icon, end }) => (
            <NavLink key={to} to={to} end={end} className={({ isActive }) => `flex flex-col items-center gap-0.5 py-2 text-[11px] font-medium ${isActive ? 'text-brand' : 'text-neutral-400'}`}>
              <Icon size={20} /> {label}
            </NavLink>
          ))}
        </nav>
      </div>
    </div>
  )
}
