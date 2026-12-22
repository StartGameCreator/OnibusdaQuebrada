import { useEffect, useRef } from 'react'
import { NavLink } from 'react-router'
import {
  BadgePercent, Building2, Bus, Car, CarFront, ClipboardList, ExternalLink, FileCheck2, GraduationCap, Hammer, HandCoins, HelpCircle, History, Home, Landmark, LayoutDashboard, Megaphone,
  Music, Newspaper, PartyPopper, Radio, Repeat2, ScrollText, ShieldCheck, ShoppingBag, Sparkles, Ticket, Wallet, Wrench, X } from 'lucide-react'
import { LogoMark } from './Logo'
import { AdminAccess } from './AdminAccess'
import { ECOSYSTEM } from '@/ecosystem'

const eco = [
  { ...ECOSYSTEM.onibus, icon: Bus }, { ...ECOSYSTEM.radio, icon: Radio }, { ...ECOSYSTEM.noticias, icon: Newspaper }, { ...ECOSYSTEM.imoveis, icon: Building2 },
  { ...ECOSYSTEM.gambiras, icon: Repeat2 }, { ...ECOSYSTEM.carangos, icon: Car }, { ...ECOSYSTEM.cultura, icon: Music }, { ...ECOSYSTEM.profissionais, icon: Wrench },
  { ...ECOSYSTEM.cursos, icon: GraduationCap }, { ...ECOSYSTEM.eventos, icon: PartyPopper }, { ...ECOSYSTEM.politica, icon: Landmark }, { ...ECOSYSTEM.marceneiro, icon: Hammer },
  { ...ECOSYSTEM.anuncie, icon: Megaphone },
]

/** Menu lateral (abre da esquerda para a direita), igual aos outros sites da Daquebrada. */
export function Drawer({ open, onClose, logged, isDriver }: { open: boolean; onClose: () => void; logged: boolean; isDriver: boolean }) {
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
      <div ref={panel} role="dialog" aria-modal="true" aria-label="Menu Motorista da Quebrada" inert={!open ? true : undefined}
        className={`absolute inset-y-0 left-0 flex w-[88vw] max-w-[360px] flex-col overflow-y-auto bg-white text-ink shadow-2xl transition-transform duration-300 ease-out motion-reduce:transition-none ${open ? 'translate-x-0' : '-translate-x-full'}`}>
        <div className="flex items-center justify-between bg-brand px-4 pb-3 pt-[max(0.75rem,env(safe-area-inset-top))]">
          <span className="flex items-center gap-2 font-extrabold"><LogoMark size={28} /> Motorista da Quebrada</span>
          <button onClick={onClose} aria-label="Fechar menu" className="rounded-full p-2 hover:bg-black/10"><X size={22} /></button>
        </div>

        <AdminAccess />
        <nav aria-label="Passageiro" className="px-2">
          <p className={heading}>Viajar e enviar</p>
          <NavLink to="/" end onClick={onClose} className={cls}><Home size={18} /> Pedir corrida</NavLink>
          {logged && <NavLink to="/minhas-corridas" onClick={onClose} className={cls}><History size={18} /> Minhas corridas</NavLink>}
          {logged && <NavLink to="/cupons" onClick={onClose} className={cls}><Ticket size={18} /> Meus cupons</NavLink>}
          <NavLink to="/promocoes" onClick={onClose} className={cls}><BadgePercent size={18} /> Promoções das lojas</NavLink>
          <p className={heading}>Para motoristas</p>
          {isDriver ? <>
            <NavLink to="/painel" end onClick={onClose} className={cls}><LayoutDashboard size={18} /> Dirigir agora</NavLink>
            <NavLink to="/painel/corridas" onClick={onClose} className={cls}><ClipboardList size={18} /> Corridas feitas</NavLink>
            <NavLink to="/painel/ganhos" onClick={onClose} className={cls}><HandCoins size={18} /> Ganhos</NavLink>
            <NavLink to="/painel/cadastro" onClick={onClose} className={cls}><CarFront size={18} /> Cadastro e veículos</NavLink>
            <NavLink to="/painel/documentos" onClick={onClose} className={cls}><FileCheck2 size={18} /> Documentos</NavLink>
            <NavLink to="/painel/precos" onClick={onClose} className={cls}><ScrollText size={18} /> Minha tabela de preços</NavLink>
            <NavLink to="/painel/pagamentos" onClick={onClose} className={cls}><Wallet size={18} /> Pagamentos (Pix e Mercado Pago)</NavLink>
            <NavLink to="/painel/promocoes" onClick={onClose} className={cls}><BadgePercent size={18} /> Promoções com lojistas</NavLink>
          </> : <NavLink to="/seja-motorista" onClick={onClose} className={cls}><Sparkles size={18} /> Seja motorista</NavLink>}
          <p className={heading}>Ajuda</p>
          <NavLink to="/como-funciona" onClick={onClose} className={cls}><HelpCircle size={18} /> Como funciona</NavLink>
          <NavLink to="/seguranca" onClick={onClose} className={cls}><ShieldCheck size={18} /> Segurança</NavLink>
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
