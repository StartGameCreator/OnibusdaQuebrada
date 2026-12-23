import { useEffect, useRef } from 'react'
import { Link, NavLink } from 'react-router'
import { CalendarDays, Home, ListMusic, MessagesSquare, Newspaper, Play, Shield, ShoppingBag, Tag, User, X } from 'lucide-react'
import { Logo } from './Logo'
import { AdminAccess } from './AdminAccess'
import { EcosystemGrid } from './EcosystemGrid'
import { usePlayer } from '@/stores/playerStore'
import { useChatMe } from '@/hooks/useMe'

const radioLinks = [
  { to: '/', label: 'Início', icon: Home, end: true },
  { to: '/salas', label: 'Salas de bate-papo', icon: MessagesSquare },
  { to: '/pedidos', label: 'Peça sua música', icon: ListMusic },
  { to: '/programacao', label: 'Programação', icon: CalendarDays },
  { to: '/#reportagens', label: 'Reportagens', icon: Newspaper },
  { to: '/#promocoes', label: 'Promoções', icon: Tag },
  { to: '/#lojistas', label: 'Lojistas da quebrada', icon: ShoppingBag },
  { to: '/perfil', label: 'Meu perfil', icon: User },
]

/**
 * Menu lateral que desliza da esquerda para a direita: funções da rádio e o ecossistema
 * Daquebrada. Acessível: foco preso no menu, Esc fecha, foco volta ao botão que abriu,
 * página de fundo sem rolagem e sem animação para quem prefere menos movimento.
 */
export function Drawer({ open, onClose }: { open: boolean; onClose: () => void }) {
  const panel = useRef<HTMLDivElement>(null)
  const opener = useRef<Element | null>(null)
  const { playing, toggle } = usePlayer()
  const isMod = !!useChatMe().data?.data.is_moderator

  useEffect(() => {
    if (!open) return
    opener.current = document.activeElement
    document.body.style.overflow = 'hidden'
    panel.current?.querySelector<HTMLElement>('button, a')?.focus()
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose()
      if (e.key !== 'Tab' || !panel.current) return
      const f = panel.current.querySelectorAll<HTMLElement>('a[href], button:not([disabled])')
      if (!f.length) return
      const first = f[0], last = f[f.length - 1]
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus() }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus() }
    }
    document.addEventListener('keydown', onKey)
    return () => {
      document.body.style.overflow = ''
      document.removeEventListener('keydown', onKey)
      ;(opener.current as HTMLElement | null)?.focus?.()
    }
  }, [open, onClose])

  const item = 'flex min-h-11 items-center gap-3 rounded-xl px-3 text-sm font-semibold transition-colors'

  return (
    <div className={`fixed inset-0 z-[60] ${open ? '' : 'pointer-events-none'}`} aria-hidden={!open}>
      <div className={`absolute inset-0 bg-black/60 backdrop-blur-sm transition-opacity duration-300 motion-reduce:transition-none ${open ? 'opacity-100' : 'opacity-0'}`} onClick={onClose} />
      <div
        ref={panel}
        role="dialog"
        aria-modal="true"
        aria-label="Menu Daquebrada"
        inert={!open ? true : undefined}
        className={`absolute inset-y-0 left-0 flex w-[86vw] max-w-sm flex-col overflow-y-auto bg-ink text-paper shadow-2xl transition-transform duration-300 ease-out motion-reduce:transition-none ${open ? 'translate-x-0' : '-translate-x-full'}`}
      >
        <div className="hero-gradient flex items-center justify-between px-4 pb-4 pt-[max(1rem,env(safe-area-inset-top))]">
          <Logo compact />
          <button onClick={onClose} aria-label="Fechar menu" className="rounded-full bg-white/10 p-2"><X size={20} /></button>
        </div>

        <AdminAccess />

        <div className="px-4 py-3">
          <button onClick={toggle} className="btn-primary w-full"><Play size={18} /> {playing ? 'Pausar a rádio' : 'Ouvir ao vivo'}</button>
        </div>

        <nav aria-label="Rádio" className="px-2">
          <p className="px-3 pb-1 pt-2 text-[11px] font-bold uppercase tracking-widest text-neutral-500">Rádio da Quebrada</p>
          {radioLinks.map(({ to, label, icon: Icon, end }) => (
            <NavLink key={to} to={to} end={end} onClick={onClose} className={({ isActive }) => `${item} ${isActive && !to.includes('#') ? 'bg-brand text-ink' : 'hover:bg-white/10'}`}>
              <Icon size={18} /> {label}
            </NavLink>
          ))}
          {isMod && <NavLink to="/moderacao" onClick={onClose} className={({ isActive }) => `${item} ${isActive ? 'bg-brand text-ink' : 'hover:bg-white/10'}`}><Shield size={18} /> Moderação</NavLink>}
        </nav>

        <nav aria-label="Ecossistema Daquebrada" className="mt-4 px-2">
          <p className="px-3 pb-1 text-[11px] font-bold uppercase tracking-widest text-neutral-500">Ecossistema Daquebrada</p>
          <EcosystemGrid current="radio" />
        </nav>

        <div className="mt-auto space-y-1 px-5 py-5 text-xs text-neutral-500">
          <Link to="/regras" onClick={onClose} className="block underline">Regras das salas</Link>
          <Link to="/privacidade" onClick={onClose} className="block underline">Privacidade</Link>
          <p className="pt-2">Daquebrada · daquebrada.app.br</p>
        </div>
      </div>
    </div>
  )
}
