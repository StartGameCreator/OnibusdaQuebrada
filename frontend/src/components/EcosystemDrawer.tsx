import { useEffect, useRef } from 'react'
import { Link, NavLink } from 'react-router'
import { AlertTriangle, Bell, Building2, Bus, Car, Download, ExternalLink, Home, Map, Megaphone, Music, Newspaper, Radio, Repeat2, Route, Settings, ShoppingBag, User, Wrench, X, GraduationCap, PartyPopper, Landmark, CarTaxiFront, Hammer } from 'lucide-react'
import { LogoMark } from './Logo'
import { ECOSYSTEM } from '@/ecosystem'
import { useMe } from '@/modules/auth/useMe'
import { ADMIN_ROLES, hasRole } from '@/stores/authStore'

const appLinks = [
  { to: '/', label: 'Início', icon: Home, end: true },
  { to: '/mapa', label: 'Mapa ao vivo', icon: Map },
  { to: '/linhas', label: 'Linhas e horários', icon: Route },
  { to: '/alertas', label: 'Meus alertas', icon: Bell },
  { to: '/ocorrencias', label: 'Ocorrências no trânsito', icon: AlertTriangle },
  { to: '/onibus', label: 'Conheça os ônibus', icon: Bus },
  { to: '/radio', label: 'Rádio no app', icon: Radio },
  { to: '/perfil', label: 'Meu perfil', icon: User },
  { to: '/instalar', label: 'Instalar o app', icon: Download },
]

const others = [
  { ...ECOSYSTEM.radio, icon: Radio },
  { ...ECOSYSTEM.noticias, icon: Newspaper },
  { ...ECOSYSTEM.imoveis, icon: Building2 },
  { ...ECOSYSTEM.gambiras, icon: Repeat2 },
  { ...ECOSYSTEM.carangos, icon: Car },
  { ...ECOSYSTEM.cultura, icon: Music },
  { ...ECOSYSTEM.profissionais, icon: Wrench }, { ...ECOSYSTEM.cursos, icon: GraduationCap }, { ...ECOSYSTEM.eventos, icon: PartyPopper }, { ...ECOSYSTEM.politica, icon: Landmark }, { ...ECOSYSTEM.motorista, icon: CarTaxiFront }, { ...ECOSYSTEM.marceneiro, icon: Hammer },
  { ...ECOSYSTEM.anuncie, icon: Megaphone },
]

/**
 * Menu lateral do Ônibus da Quebrada (desliza da esquerda para a direita): funções do app e o
 * ecossistema Daquebrada, com o Lojas da Quebrada (marketplace oficial) em destaque.
 * Acessível: foco preso, Esc fecha, foco volta ao botão que abriu, sem animação para quem
 * prefere menos movimento.
 */
export function EcosystemDrawer({ open, onClose }: { open: boolean; onClose: () => void }) {
  const panel = useRef<HTMLDivElement>(null)
  const opener = useRef<Element | null>(null)
  const { me } = useMe()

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
  const heading = 'px-3 pb-1 pt-4 text-[11px] font-extrabold uppercase tracking-widest text-neutral-500'

  return (
    <div className={`fixed inset-0 z-[60] ${open ? '' : 'pointer-events-none'}`} aria-hidden={!open}>
      <div className={`absolute inset-0 bg-black/50 transition-opacity duration-300 motion-reduce:transition-none ${open ? 'opacity-100' : 'opacity-0'}`} onClick={onClose} />
      <div
        ref={panel}
        role="dialog"
        aria-modal="true"
        aria-label="Menu Daquebrada"
        inert={!open ? true : undefined}
        className={`absolute inset-y-0 left-0 flex w-[86vw] max-w-sm flex-col overflow-y-auto bg-white text-ink shadow-2xl transition-transform duration-300 ease-out motion-reduce:transition-none dark:bg-neutral-950 dark:text-paper ${open ? 'translate-x-0' : '-translate-x-full'}`}
      >
        <div className="flex items-center justify-between bg-brand px-4 pb-3 pt-[max(0.75rem,env(safe-area-inset-top))] text-ink">
          <span className="flex items-center gap-2 font-extrabold"><LogoMark size={28} /> Ônibus da Quebrada</span>
          <button onClick={onClose} aria-label="Fechar menu" className="rounded-full p-2 hover:bg-black/10"><X size={22} /></button>
        </div>

        {hasRole(me, ...ADMIN_ROLES) && (
          <Link to="/admin" onClick={onClose} className="mx-4 mt-4 flex shrink-0 items-center gap-3 rounded-2xl bg-brand p-3 text-ink hover:bg-brand-strong">
            <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-ink text-brand"><Settings size={20} /></span>
            <span className="min-w-0 font-extrabold">Configurações Administrativas</span>
          </Link>
        )}

        <a href={ECOSYSTEM.lojas.url} rel="noopener" className="mx-4 mt-4 flex items-center gap-3 rounded-2xl bg-ink p-4 text-paper shadow-lg ring-2 ring-brand hover:bg-neutral-800">
          <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-brand text-ink"><ShoppingBag size={22} /></span>
          <span className="min-w-0 flex-1">
            <span className="flex items-center gap-2 font-extrabold">{ECOSYSTEM.lojas.name}<span className="rounded bg-brand px-1.5 text-[10px] uppercase text-ink">{ECOSYSTEM.lojas.badge}</span></span>
            <span className="block text-xs text-neutral-300">{ECOSYSTEM.lojas.tagline}</span>
          </span>
          <ExternalLink size={16} className="text-neutral-400" />
        </a>
        <Link to="/lojas" onClick={onClose} className="mx-4 mt-1 px-1 text-xs font-semibold text-neutral-500 underline">Ofertas e cupons perto de você</Link>

        <nav aria-label="Ônibus da Quebrada" className="px-2">
          <p className={heading}>Ônibus da Quebrada</p>
          {appLinks.map(({ to, label, icon: Icon, end }) => (
            <NavLink key={to} to={to} end={end} onClick={onClose} className={({ isActive }) => `${item} ${isActive ? 'bg-brand text-ink' : 'hover:bg-black/5 dark:hover:bg-white/10'}`}>
              <Icon size={18} /> {label}
            </NavLink>
          ))}
        </nav>

        <nav aria-label="Ecossistema Daquebrada" className="px-2">
          <p className={heading}>Ecossistema Daquebrada</p>
          {others.map(({ name, url, tagline, icon: Icon }) => (
            <a key={url} href={url} rel="noopener" className={`${item} min-h-14 hover:bg-black/5 dark:hover:bg-white/10`}>
              <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-brand/30 dark:bg-white/10"><Icon size={18} /></span>
              <span className="min-w-0 flex-1"><span className="block">{name}</span><span className="block truncate text-xs font-normal text-neutral-500">{tagline}</span></span>
              <ExternalLink size={14} className="text-neutral-400" />
            </a>
          ))}
        </nav>

        <div className="mt-auto space-y-1 px-5 py-5 text-xs text-neutral-500">
          <Link to="/privacidade" onClick={onClose} className="block underline">Privacidade</Link>
          <Link to="/termos" onClick={onClose} className="block underline">Termos de uso</Link>
          <p className="pt-2">Daquebrada · daquebrada.app.br</p>
        </div>
      </div>
    </div>
  )
}
