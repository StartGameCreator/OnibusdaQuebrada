import { useEffect, useRef } from 'react'
import { NavLink } from 'react-router'
import { Building2, Bus, CalendarDays, Car, Compass, ExternalLink, FileText, Handshake, Home, Inbox, LayoutDashboard, Megaphone, Newspaper, Radio, Repeat2, ScrollText, Search, Send, ShoppingBag, Users, Wrench, X, GraduationCap, PartyPopper, Landmark, CarTaxiFront, Hammer } from 'lucide-react'
import { LogoMark } from './Logo'
import { AdminAccess } from './AdminAccess'
import { ECOSYSTEM } from '@/ecosystem'

const eco = [
  { ...ECOSYSTEM.onibus, icon: Bus }, { ...ECOSYSTEM.radio, icon: Radio }, { ...ECOSYSTEM.noticias, icon: Newspaper },
  { ...ECOSYSTEM.imoveis, icon: Building2 }, { ...ECOSYSTEM.gambiras, icon: Repeat2 }, { ...ECOSYSTEM.carangos, icon: Car }, { ...ECOSYSTEM.profissionais, icon: Wrench }, { ...ECOSYSTEM.cursos, icon: GraduationCap }, { ...ECOSYSTEM.eventos, icon: PartyPopper }, { ...ECOSYSTEM.politica, icon: Landmark }, { ...ECOSYSTEM.motorista, icon: CarTaxiFront }, { ...ECOSYSTEM.marceneiro, icon: Hammer }, { ...ECOSYSTEM.anuncie, icon: Megaphone },
]

/** Menu lateral (abre da esquerda para a direita), igual aos outros sites da Daquebrada. */
export function Drawer({ open, onClose, logged }: { open: boolean; onClose: () => void; logged: boolean }) {
  const panel = useRef<HTMLDivElement>(null)
  const opener = useRef<Element | null>(null)
  useEffect(() => {
    if (!open) return
    opener.current = document.activeElement
    document.body.style.overflow = 'hidden'
    panel.current?.querySelector<HTMLElement>('button, a')?.focus()
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose()
      if (e.key !== 'Tab' || !panel.current) return
      const f = panel.current.querySelectorAll<HTMLElement>('a[href], button:not([disabled])')
      const first = f[0], last = f[f.length - 1]
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus() }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus() }
    }
    document.addEventListener('keydown', onKey)
    return () => { document.body.style.overflow = ''; document.removeEventListener('keydown', onKey); (opener.current as HTMLElement | null)?.focus?.() }
  }, [open, onClose])
  const item = 'flex min-h-11 items-center gap-3 rounded-lg px-3 text-[15px] font-semibold'
  const cls = ({ isActive }: { isActive: boolean }) => `${item} ${isActive ? 'bg-brand text-ink' : 'hover:bg-black/5'}`
  const heading = 'px-3 pb-1 pt-4 text-[11px] font-extrabold uppercase tracking-widest text-neutral-500'
  return (
    <div className={`fixed inset-0 z-[60] ${open ? '' : 'pointer-events-none'}`} aria-hidden={!open}>
      <div className={`absolute inset-0 bg-black/50 transition-opacity duration-300 motion-reduce:transition-none ${open ? 'opacity-100' : 'opacity-0'}`} onClick={onClose} />
      <div ref={panel} role="dialog" aria-modal="true" aria-label="Menu Cultura da Quebrada" inert={!open ? true : undefined}
        className={`absolute inset-y-0 left-0 flex w-[88vw] max-w-[360px] flex-col overflow-y-auto bg-white text-ink shadow-2xl transition-transform duration-300 ease-out motion-reduce:transition-none ${open ? 'translate-x-0' : '-translate-x-full'}`}>
        <div className="flex items-center justify-between bg-brand px-4 pb-3 pt-[max(0.75rem,env(safe-area-inset-top))]">
          <span className="flex items-center gap-2 font-extrabold"><LogoMark size={28} /> Cultura da Quebrada</span>
          <button onClick={onClose} aria-label="Fechar menu" className="rounded-full p-2 hover:bg-black/10"><X size={22} /></button>
        </div>

        <AdminAccess />
        <nav aria-label="Cultura" className="px-2">
          <p className={heading}>Descobrir</p>
          <NavLink to="/" end onClick={onClose} className={cls}><Home size={18} /> Início</NavLink>
          <NavLink to="/feed" onClick={onClose} className={cls}><Compass size={18} /> Feed</NavLink>
          <NavLink to="/artistas" onClick={onClose} className={cls}><Search size={18} /> Artistas</NavLink>
          <NavLink to="/artistas?hire=1" onClick={onClose} className={cls}><Handshake size={18} /> Contratar show</NavLink>
          <NavLink to="/agenda" onClick={onClose} className={cls}><CalendarDays size={18} /> Agenda de shows</NavLink>
          <NavLink to="/noticias" onClick={onClose} className={cls}><Newspaper size={18} /> Notícias da cultura</NavLink>
          <NavLink to="/grupos" onClick={onClose} className={cls}><Users size={18} /> Grupos</NavLink>
          <p className={heading}>Incentivo à cultura</p>
          <NavLink to="/incentivo" onClick={onClose} className={cls}><ScrollText size={18} /> Leis, editais e assessoria</NavLink>
          {logged && <NavLink to="/projetos" onClick={onClose} className={cls}><FileText size={18} /> Meus projetos</NavLink>}
          {logged && <>
            <p className={heading}>Meu espaço</p>
            <NavLink to="/painel" end onClick={onClose} className={cls}><LayoutDashboard size={18} /> Meu perfil de artista</NavLink>
            <NavLink to="/painel/orcamentos" onClick={onClose} className={cls}><Inbox size={18} /> Pedidos de show recebidos</NavLink>
            <NavLink to="/meus-pedidos" onClick={onClose} className={cls}><Send size={18} /> Pedidos que fiz</NavLink>
            <NavLink to="/painel/shows" onClick={onClose} className={cls}><CalendarDays size={18} /> Meus shows</NavLink>
          </>}
          <NavLink to="/regras" onClick={onClose} className={cls}><ScrollText size={18} /> Regras da rede</NavLink>
        </nav>
        <nav aria-label="Ecossistema Daquebrada" className="mt-3 bg-ink px-2 pb-3 text-paper">
          <p className={`${heading} text-neutral-400`}>Ecossistema Daquebrada</p>
          <a href={ECOSYSTEM.lojas.url} rel="noopener" className="mx-1 mb-1 flex items-center gap-3 rounded-xl bg-brand p-3 text-ink hover:bg-brand-strong">
            <span className="grid size-10 shrink-0 place-items-center rounded-lg bg-ink text-brand"><ShoppingBag size={20} /></span>
            <span className="min-w-0 flex-1"><span className="flex items-center gap-2 font-extrabold">{ECOSYSTEM.lojas.name}<span className="rounded bg-ink px-1.5 text-[10px] uppercase text-brand">{ECOSYSTEM.lojas.badge}</span></span><span className="block text-xs">{ECOSYSTEM.lojas.tagline}</span></span>
            <ExternalLink size={14} />
          </a>
          {eco.map(({ name, url, tagline, icon: Icon }) => (
            <a key={url} href={url} rel="noopener" className={`${item} min-h-14 hover:bg-white/10`}>
              <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-brand text-ink"><Icon size={18} /></span>
              <span className="min-w-0 flex-1"><span className="block">{name}</span><span className="block truncate text-xs font-normal text-neutral-400">{tagline}</span></span>
              <ExternalLink size={14} className="text-neutral-500" />
            </a>
          ))}
        </nav>
        <div className="space-y-2 px-5 py-5 text-sm text-neutral-500"><NavLink to="/privacidade" onClick={onClose} className="block hover:underline">Privacidade</NavLink><p className="text-xs">Daquebrada · daquebrada.app.br</p></div>
      </div>
    </div>
  )
}
