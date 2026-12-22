import { useEffect, useRef } from 'react'
import { NavLink } from 'react-router'
import { Bell, Box as Cube, Building2, Bus, Car, CarTaxiFront, ClipboardList, ExternalLink, FileBox, GraduationCap, Hammer, HelpCircle, Home, Landmark, LayoutDashboard, Megaphone, MessageSquare, Music, Newspaper, PartyPopper, Radio, Repeat2, Search, ShieldCheck, ShoppingBag, ShoppingCart, Sparkles, Truck, Wand2, Wrench, X } from 'lucide-react'
import { LogoMark } from './Logo'
import { AdminAccess } from './AdminAccess'
import { ECOSYSTEM } from '@/ecosystem'
import type { MyWorkshop } from '@/types'

const eco = [
  { ...ECOSYSTEM.onibus, icon: Bus }, { ...ECOSYSTEM.radio, icon: Radio }, { ...ECOSYSTEM.noticias, icon: Newspaper }, { ...ECOSYSTEM.imoveis, icon: Building2 },
  { ...ECOSYSTEM.gambiras, icon: Repeat2 }, { ...ECOSYSTEM.carangos, icon: Car }, { ...ECOSYSTEM.cultura, icon: Music }, { ...ECOSYSTEM.profissionais, icon: Wrench },
  { ...ECOSYSTEM.cursos, icon: GraduationCap }, { ...ECOSYSTEM.eventos, icon: PartyPopper }, { ...ECOSYSTEM.politica, icon: Landmark }, { ...ECOSYSTEM.motorista, icon: CarTaxiFront },
  { ...ECOSYSTEM.anuncie, icon: Megaphone },
]

/** Menu lateral (abre da esquerda para a direita), igual aos outros sites da Daquebrada. */
export function Drawer({ open, onClose, logged, workshops }: { open: boolean; onClose: () => void; logged: boolean; workshops: MyWorkshop[] }) {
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
  const cls = ({ isActive }: { isActive: boolean }) => `${item} ${isActive ? 'bg-brand text-ink' : 'hover:bg-black/5 dark:hover:bg-white/10'}`
  const heading = 'px-3 pb-1 pt-4 text-[11px] font-extrabold uppercase tracking-widest text-neutral-500'
  return (
    <div className={`fixed inset-0 z-[60] ${open ? '' : 'pointer-events-none'}`} aria-hidden={!open}>
      <div className={`absolute inset-0 bg-black/50 transition-opacity duration-300 motion-reduce:transition-none ${open ? 'opacity-100' : 'opacity-0'}`} onClick={onClose} />
      <div ref={panel} role="dialog" aria-modal="true" aria-label="Menu Marceneiros da Quebrada" inert={!open ? true : undefined}
        className={`absolute inset-y-0 left-0 flex w-[88vw] max-w-[360px] flex-col overflow-y-auto bg-white text-ink shadow-2xl transition-transform duration-300 ease-out motion-reduce:transition-none dark:bg-neutral-900 dark:text-paper ${open ? 'translate-x-0' : '-translate-x-full'}`}>
        <div className="flex items-center justify-between bg-brand px-4 pb-3 pt-[max(0.75rem,env(safe-area-inset-top))] text-ink">
          <span className="flex items-center gap-2 font-extrabold"><LogoMark size={28} /> Marceneiros da Quebrada</span>
          <button onClick={onClose} aria-label="Fechar menu" className="rounded-full p-2 hover:bg-black/10"><X size={22} /></button>
        </div>

        <AdminAccess />
        <nav aria-label="Marceneiros" className="px-2">
          <p className={heading}>Encontrar</p>
          <NavLink to="/" end onClick={onClose} className={cls}><Home size={18} /> Início</NavLink>
          <NavLink to="/busca" onClick={onClose} className={cls}><Search size={18} /> Buscar marceneiros</NavLink>
          <NavLink to="/assistente" onClick={onClose} className={cls}><Wand2 size={18} /> Assistente de projeto</NavLink>
          <NavLink to="/projetos-prontos" onClick={onClose} className={cls}><FileBox size={18} /> Projetos prontos</NavLink>
          {logged && <NavLink to="/meus-pedidos" onClick={onClose} className={cls}><ClipboardList size={18} /> Meus pedidos e visitas</NavLink>}
          {logged && <NavLink to="/meus-projetos" onClick={onClose} className={cls}><Cube size={18} /> Meus projetos</NavLink>}
          {logged && <NavLink to="/meu-portal" onClick={onClose} className={cls}><LayoutDashboard size={18} /> Meu portal</NavLink>}
          {logged && <NavLink to="/minhas-compras" onClick={onClose} className={cls}><ShoppingCart size={18} /> Minhas compras</NavLink>}
          {logged && <NavLink to="/conversas" onClick={onClose} className={cls}><MessageSquare size={18} /> Conversas</NavLink>}
          {logged && <NavLink to="/avisos" onClick={onClose} className={cls}><Bell size={18} /> Avisos</NavLink>}
          <p className={heading}>Para profissionais</p>
          {workshops.map((w) => <NavLink key={w.id} to={`/painel/${w.id}`} onClick={onClose} className={cls}><LayoutDashboard size={18} /> <span className="truncate">{w.trade_name}</span></NavLink>)}
          <NavLink to="/seja-profissional" onClick={onClose} className={cls}><Sparkles size={18} /> {workshops.length ? 'Criar outra vitrine' : 'Seja profissional'}</NavLink>
          <NavLink to="/fornecedor" onClick={onClose} className={cls}><Truck size={18} /> Sou fornecedor</NavLink>
          <NavLink to="/em-breve" onClick={onClose} className={cls}><Hammer size={18} /> O que vem por aí</NavLink>
          <p className={heading}>Ajuda</p>
          <NavLink to="/como-funciona" onClick={onClose} className={cls}><HelpCircle size={18} /> Como funciona</NavLink>
          <NavLink to="/privacidade" onClick={onClose} className={cls}><ShieldCheck size={18} /> Privacidade e segurança</NavLink>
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
        <p className="px-5 py-5 text-xs text-neutral-500">Daquebrada · daquebrada.app.br</p>
      </div>
    </div>
  )
}
