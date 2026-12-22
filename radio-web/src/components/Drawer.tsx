import { useEffect, useRef } from 'react'
import { Link, NavLink } from 'react-router'
import { Building2, Bus, CalendarDays, Car, ExternalLink, Home, ListMusic, Megaphone, MessagesSquare, Music, Newspaper, Play, Repeat2, Shield, ShoppingBag, Tag, User, Wrench, X, GraduationCap, PartyPopper, Landmark, CarTaxiFront, Hammer } from 'lucide-react'
import { Logo } from './Logo'
import { AdminAccess } from './AdminAccess'
import { ECOSYSTEM } from '@/ecosystem'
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

const eco = [
  { ...ECOSYSTEM.onibus, icon: Bus },
  { ...ECOSYSTEM.noticias, icon: Newspaper },
  { ...ECOSYSTEM.imoveis, icon: Building2 },
  { ...ECOSYSTEM.gambiras, icon: Repeat2 },
  { ...ECOSYSTEM.carangos, icon: Car },
  { ...ECOSYSTEM.cultura, icon: Music },
  { ...ECOSYSTEM.profissionais, icon: Wrench }, { ...ECOSYSTEM.cursos, icon: GraduationCap }, { ...ECOSYSTEM.eventos, icon: PartyPopper }, { ...ECOSYSTEM.politica, icon: Landmark }, { ...ECOSYSTEM.motorista, icon: CarTaxiFront }, { ...ECOSYSTEM.marceneiro, icon: Hammer },
  { ...ECOSYSTEM.anuncie, icon: Megaphone },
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
          <a href={ECOSYSTEM.lojas.url} rel="noopener" className="mx-1 mb-1 flex items-center gap-3 rounded-2xl bg-brand p-3 text-ink shadow-lg hover:bg-brand-strong">
            <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-ink text-brand"><ShoppingBag size={20} /></span>
            <span className="min-w-0 flex-1">
              <span className="flex items-center gap-2 font-extrabold">{ECOSYSTEM.lojas.name}<span className="rounded bg-ink px-1.5 text-[10px] uppercase text-brand">{ECOSYSTEM.lojas.badge}</span></span>
              <span className="block text-xs">{ECOSYSTEM.lojas.tagline}</span>
            </span>
            <ExternalLink size={14} />
          </a>
          {eco.map(({ name, url, tagline, icon: Icon }) => (
            <a key={url} href={url} className={`${item} min-h-14 hover:bg-white/10`} rel="noopener">
              <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-white/10"><Icon size={18} className="text-brand" /></span>
              <span className="min-w-0 flex-1"><span className="block">{name}</span><span className="block truncate text-xs font-normal text-neutral-400">{tagline}</span></span>
              <ExternalLink size={14} className="text-neutral-500" />
            </a>
          ))}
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
