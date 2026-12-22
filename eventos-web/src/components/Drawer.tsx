import { useEffect, useRef } from 'react'
import { NavLink } from 'react-router'
import { Briefcase, Building2, Bus, Calendar, Camera, Car, ExternalLink, GraduationCap, Home, Images, LayoutDashboard, LogIn, Megaphone, Music, Newspaper, Radio, Repeat2, ShieldCheck, ShoppingBag, UserRound, Video, X, Landmark, CarTaxiFront, Hammer } from 'lucide-react'
import { LogoMark } from './Logo'
import { AdminAccess } from './AdminAccess'
import { ECOSYSTEM } from '@/ecosystem'

const eco = [
  { ...ECOSYSTEM.onibus, icon: Bus }, { ...ECOSYSTEM.radio, icon: Radio }, { ...ECOSYSTEM.noticias, icon: Newspaper }, { ...ECOSYSTEM.politica, icon: Landmark }, { ...ECOSYSTEM.motorista, icon: CarTaxiFront }, { ...ECOSYSTEM.marceneiro, icon: Hammer }, { ...ECOSYSTEM.cultura, icon: Music },
  { ...ECOSYSTEM.profissionais, icon: Briefcase }, { ...ECOSYSTEM.cursos, icon: GraduationCap }, { ...ECOSYSTEM.imoveis, icon: Building2 }, { ...ECOSYSTEM.gambiras, icon: Repeat2 },
  { ...ECOSYSTEM.carangos, icon: Car }, { ...ECOSYSTEM.anuncie, icon: Megaphone },
]

/** Menu lateral (abre da esquerda para a direita), igual aos outros sites da Daquebrada, em versão noturna. */
export function Drawer({ open, onClose, logged, canPublish }: { open: boolean; onClose: () => void; logged: boolean; canPublish: boolean }) {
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
  const cls = ({ isActive }: { isActive: boolean }) => `${item} ${isActive ? 'bg-brand text-ink' : 'text-neutral-200 hover:bg-white/10'}`
  const heading = 'px-3 pb-1 pt-4 text-[11px] font-extrabold uppercase tracking-widest text-neutral-500'
  return (
    <div className={`fixed inset-0 z-[60] ${open ? '' : 'pointer-events-none'}`} aria-hidden={!open}>
      <div className={`absolute inset-0 bg-black/70 transition-opacity duration-300 motion-reduce:transition-none ${open ? 'opacity-100' : 'opacity-0'}`} onClick={onClose} />
      <div ref={panel} role="dialog" aria-modal="true" aria-label="Menu Eventos da Quebrada" inert={!open ? true : undefined}
        className={`absolute inset-y-0 left-0 flex w-[88vw] max-w-[360px] flex-col overflow-y-auto bg-neutral-950 text-white shadow-2xl ring-1 ring-white/10 transition-transform duration-300 ease-out motion-reduce:transition-none ${open ? 'translate-x-0' : '-translate-x-full'}`}>
        <div className="flex items-center justify-between bg-brand px-4 pb-3 pt-[max(0.75rem,env(safe-area-inset-top))] text-ink">
          <span className="flex items-center gap-2 font-extrabold"><LogoMark size={28} /> Eventos da Quebrada</span>
          <button onClick={onClose} aria-label="Fechar menu" className="rounded-full p-2 hover:bg-black/10"><X size={22} /></button>
        </div>

        <AdminAccess />
        <nav aria-label="Eventos" className="px-2">
          <p className={heading}>A noite</p>
          <NavLink to="/" end onClick={onClose} className={cls}><Home size={18} /> Início</NavLink>
          <NavLink to="/coberturas" onClick={onClose} className={cls}><Images size={18} /> Coberturas</NavLink>
          <NavLink to="/videos" onClick={onClose} className={cls}><Video size={18} /> Vídeos</NavLink>
          <NavLink to="/agenda" onClick={onClose} className={cls}><Calendar size={18} /> Agenda</NavLink>
          {logged ? <NavLink to="/minhas-fotos" onClick={onClose} className={cls}><UserRound size={18} /> Minhas fotos</NavLink> : <NavLink to="/entrar" onClick={onClose} className={cls}><LogIn size={18} /> Entrar</NavLink>}
          <p className={heading}>Para quem faz a festa</p>
          <NavLink to="/painel" onClick={onClose} className={cls}>{canPublish ? <><LayoutDashboard size={18} /> Meu painel</> : <><Camera size={18} /> Seja fotógrafo ou produtor parceiro</>}</NavLink>
          <NavLink to="/privacidade" onClick={onClose} className={cls}><ShieldCheck size={18} /> Privacidade e remoção de fotos</NavLink>
          <p className={heading}>Daquebrada</p>
          <a href={ECOSYSTEM.lojas.url} className={`${item} bg-brand/15 font-extrabold text-brand`}><ShoppingBag size={18} /> {ECOSYSTEM.lojas.name}<span className="ml-auto rounded bg-brand px-1.5 text-[10px] font-black text-ink">{ECOSYSTEM.lojas.badge}</span></a>
          {eco.map((s) => <a key={s.url} href={s.url} className={`${item} text-neutral-300 hover:bg-white/10`}><s.icon size={18} /> {s.name}<ExternalLink size={13} className="ml-auto text-neutral-500" /></a>)}
        </nav>
        <div className="h-6" />
      </div>
    </div>
  )
}
