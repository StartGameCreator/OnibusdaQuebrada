import { ConsentBanner } from '@/modules/advertising/ConsentBanner'
import { useCallback, useEffect, useState } from 'react'
import { NavLink, Outlet, useLocation } from 'react-router'
import { Bus, Home, Map, Menu, Radio, User } from 'lucide-react'
import { EcosystemDrawer } from '@/components/EcosystemDrawer'
import { NotificationWatcher } from '@/modules/alerts/NotificationWatcher'
import { MiniPlayer } from '@/modules/radio/MiniPlayer'
import { MessengerDock } from '@/modules/messenger/MessengerDock'
import { useRadioStore } from '@/modules/radio/radioStore'

const tabs = [
  { to: '/', label: 'Início', icon: Home, end: true },
  { to: '/mapa', label: 'Mapa', icon: Map },
  { to: '/linhas', label: 'Linhas', icon: Bus },
  { to: '/radio', label: 'Rádio', icon: Radio },
  { to: '/perfil', label: 'Perfil', icon: User },
]

/** Layout mobile-first para passageiros: menu inferior (5 abas + Menu) e menu lateral do ecossistema. */
export function PassengerLayout() {
  const [menu, setMenu] = useState(false)
  const close = useCallback(() => setMenu(false), [])
  const { pathname } = useLocation()
  useEffect(() => setMenu(false), [pathname])
  const playing = useRadioStore((s) => s.playing)
  return (
    <div className="mx-auto flex min-h-dvh max-w-3xl flex-col">
      <NotificationWatcher />
      <MiniPlayer />
      <ConsentBanner />
      <EcosystemDrawer open={menu} onClose={close} />
      {/* Messenger da Daquebrada (nunca na tela de condução do motorista) */}
      <MessengerDock app="onibus_app" listening={playing} mobileOffset={playing ? 'bottom-44' : 'bottom-24'} desktopOffset={playing ? 'lg:bottom-36' : 'lg:bottom-16'} />
      <main className="flex-1 pb-24">
        <Outlet />
      </main>
      <nav
        aria-label="Navegação principal"
        className="safe-bottom fixed inset-x-0 bottom-0 z-40 border-t border-black/5 bg-white/90 backdrop-blur-md dark:border-white/10 dark:bg-neutral-900/90"
      >
        <ul className="mx-auto grid max-w-3xl grid-cols-6">
          <li>
            <button onClick={() => setMenu(true)} aria-label="Abrir menu" aria-expanded={menu} className="flex min-h-14 w-full flex-col items-center justify-center gap-0.5 text-[11px] font-medium text-neutral-500">
              <span className="rounded-full px-4 py-1"><Menu size={20} /></span>
              Menu
            </button>
          </li>
          {tabs.map(({ to, label, icon: Icon, end }) => (
            <li key={to}>
              <NavLink
                to={to}
                end={end}
                className={({ isActive }) =>
                  `flex min-h-14 flex-col items-center justify-center gap-0.5 text-[11px] font-medium transition-colors ${
                    isActive ? 'text-ink dark:text-brand' : 'text-neutral-500'
                  }`
                }
              >
                {({ isActive }) => (
                  <>
                    <span className={`rounded-full px-4 py-1 transition-colors ${isActive ? 'bg-brand text-ink' : ''}`}>
                      <Icon size={20} strokeWidth={isActive ? 2.5 : 2} />
                    </span>
                    {label}
                  </>
                )}
              </NavLink>
            </li>
          ))}
        </ul>
      </nav>
    </div>
  )
}
