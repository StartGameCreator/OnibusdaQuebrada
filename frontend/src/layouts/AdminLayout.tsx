import { useEffect, useRef } from 'react'
import { NavLink, Outlet } from 'react-router'
import { Menu, X } from 'lucide-react'
import { MessengerDock } from '@/modules/messenger/MessengerDock'
import { useRadioStore } from '@/modules/radio/radioStore'
import { Logo } from '@/components/Logo'
import { hasRole, useAuthStore } from '@/stores/authStore'
import { MeetingBanner } from '@/modules/admin/MeetingsPage'
import { AdminMenu } from '@/modules/admin/AdminMenu'

/** Painel de controle: menu por setor fixo no computador e em gaveta no celular (telas em modules/admin/catalog.ts). */
export function AdminLayout() {
  const me = useAuthStore((s) => s.me)
  const playing = useRadioStore((s) => s.playing)
  const newsroom = hasRole(me, 'news_editor', 'news_reporter', 'super_admin')
  const drawer = useRef<HTMLDialogElement>(null)
  const close = () => drawer.current?.close()
  // Girar o aparelho ou alargar a janela com a gaveta aberta: ela fecha, porque o menu fixo aparece
  useEffect(() => {
    const wide = window.matchMedia('(min-width: 768px)')
    const onChange = () => { if (wide.matches) drawer.current?.close() }
    wide.addEventListener('change', onChange)
    return () => wide.removeEventListener('change', onChange)
  }, [])

  return (
    <div className="min-h-dvh md:grid md:grid-cols-[272px_1fr]">
      <header className="sticky top-0 z-30 flex items-center justify-between border-b border-black/5 bg-white/95 px-4 py-2 backdrop-blur-md md:hidden dark:border-white/10 dark:bg-neutral-900/95">
        <NavLink to="/"><Logo compact /></NavLink>
        <button type="button" onClick={() => drawer.current?.showModal()} className="btn-ghost min-h-11 px-3"><Menu size={20} /> Menu</button>
      </header>
      <dialog ref={drawer} aria-label="Menu do painel" onClick={(e) => { if (e.target === e.currentTarget) close() }}
        className="m-0 h-dvh max-h-none w-[min(20rem,88vw)] max-w-none overflow-y-auto overscroll-contain bg-white p-4 text-ink backdrop:bg-black/50 md:hidden dark:bg-neutral-900 dark:text-paper">
        <button type="button" onClick={close} className="btn-ghost mb-2 min-h-11 px-3"><X size={20} /> Fechar</button>
        <AdminMenu onNavigate={close} />
      </dialog>
      <aside className="sticky top-0 hidden h-dvh overflow-y-auto border-r border-black/5 bg-white/80 p-4 backdrop-blur-md md:block dark:border-white/10 dark:bg-neutral-900/80">
        <NavLink to="/" className="mb-4 block"><Logo compact /></NavLink>
        <AdminMenu />
      </aside>
      <main className="min-w-0 p-4 md:p-8">
        {newsroom && <MeetingBanner />}
        <MessengerDock app="admin" listening={playing} />
        <Outlet />
      </main>
    </div>
  )
}
