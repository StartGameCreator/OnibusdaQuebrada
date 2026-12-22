import { useEffect, useRef } from 'react'
import { NavLink } from 'react-router'
import {
  BadgeCheck, Building2, Bus, CalendarDays, Car, ClipboardList, CreditCard, ExternalLink, Heart, HelpCircle, Home, Inbox, LayoutDashboard, Megaphone, MessagesSquare, Music, Newspaper,
  Radio, Repeat2, ScrollText, Search, Send, ShieldCheck, ShoppingBag, Sparkles, Star, Wrench, X, MapPinned, MapPin, GraduationCap, PartyPopper, Landmark, CarTaxiFront, Hammer } from 'lucide-react'
import { LogoMark } from './Logo'
import { AdminAccess } from './AdminAccess'
import { ECOSYSTEM } from '@/ecosystem'
import { areaIcon, useCatalog } from '@/lib'

const eco = [
  { ...ECOSYSTEM.onibus, icon: Bus }, { ...ECOSYSTEM.radio, icon: Radio }, { ...ECOSYSTEM.noticias, icon: Newspaper }, { ...ECOSYSTEM.imoveis, icon: Building2 },
  { ...ECOSYSTEM.gambiras, icon: Repeat2 }, { ...ECOSYSTEM.carangos, icon: Car }, { ...ECOSYSTEM.cultura, icon: Music }, { ...ECOSYSTEM.eventos, icon: PartyPopper }, { ...ECOSYSTEM.politica, icon: Landmark }, { ...ECOSYSTEM.motorista, icon: CarTaxiFront }, { ...ECOSYSTEM.marceneiro, icon: Hammer }, { ...ECOSYSTEM.anuncie, icon: Megaphone },
]

/** Menu lateral (abre da esquerda para a direita), igual aos outros sites da Daquebrada. */
export function Drawer({ open, onClose, logged, isPro }: { open: boolean; onClose: () => void; logged: boolean; isPro: boolean }) {
  const c = useCatalog()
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
      <div ref={panel} role="dialog" aria-modal="true" aria-label="Menu Profissionais da Quebrada" inert={!open ? true : undefined}
        className={`absolute inset-y-0 left-0 flex w-[88vw] max-w-[360px] flex-col overflow-y-auto bg-white text-ink shadow-2xl transition-transform duration-300 ease-out motion-reduce:transition-none ${open ? 'translate-x-0' : '-translate-x-full'}`}>
        <div className="flex items-center justify-between bg-brand px-4 pb-3 pt-[max(0.75rem,env(safe-area-inset-top))]">
          <span className="flex items-center gap-2 font-extrabold"><LogoMark size={28} /> Profissionais da Quebrada</span>
          <button onClick={onClose} aria-label="Fechar menu" className="rounded-full p-2 hover:bg-black/10"><X size={22} /></button>
        </div>

        <AdminAccess />
        <nav aria-label="Profissionais" className="px-2">
          <p className={heading}>Contratar</p>
          <NavLink to="/" end onClick={onClose} className={cls}><Home size={18} /> Início</NavLink>
          <NavLink to="/buscar" onClick={onClose} className={cls}><Search size={18} /> Encontrar profissionais</NavLink>
          <NavLink to="/mapa" onClick={onClose} className={cls}><MapPinned size={18} /> Mapa dos profissionais</NavLink>
          <NavLink to="/por-cidade" onClick={onClose} className={cls}><MapPin size={18} /> Por estado ou cidade</NavLink>
          <a href={ECOSYSTEM.cursos.url} className={`${item} hover:bg-black/5`}><GraduationCap size={18} /> Cursos gratuitos<ExternalLink size={13} className="ml-auto text-neutral-400" /></a>
          <NavLink to="/pedir" onClick={onClose} className={cls}><Send size={18} /> Pedir orçamento grátis</NavLink>
          {logged && <NavLink to="/meus-pedidos" onClick={onClose} className={cls}><ClipboardList size={18} /> Meus pedidos e propostas</NavLink>}
          {logged && <NavLink to="/meus-servicos" onClick={onClose} className={cls}><Star size={18} /> Serviços contratados</NavLink>}
          {logged && <NavLink to="/mensagens" onClick={onClose} className={cls}><MessagesSquare size={18} /> Mensagens</NavLink>}
          <NavLink to="/favoritos" onClick={onClose} className={cls}><Heart size={18} /> Favoritos</NavLink>
          <p className={heading}>Para profissionais</p>
          {isPro ? <>
            <NavLink to="/painel" end onClick={onClose} className={cls}><LayoutDashboard size={18} /> Meu painel</NavLink>
            <NavLink to="/painel/pedidos" onClick={onClose} className={cls}><Inbox size={18} /> Pedidos na minha área</NavLink>
            <NavLink to="/painel/agenda" onClick={onClose} className={cls}><CalendarDays size={18} /> Agenda</NavLink>
            <NavLink to="/painel/selos" onClick={onClose} className={cls}><BadgeCheck size={18} /> Selos e registro</NavLink>
            <NavLink to="/painel/plano" onClick={onClose} className={cls}><CreditCard size={18} /> Plano e créditos</NavLink>
          </> : <NavLink to="/seja-profissional" onClick={onClose} className={cls}><Sparkles size={18} /> Seja profissional</NavLink>}
          <p className={heading}>Ajuda</p>
          <NavLink to="/como-funciona" onClick={onClose} className={cls}><HelpCircle size={18} /> Como funciona</NavLink>
          <NavLink to="/seguranca" onClick={onClose} className={cls}><ShieldCheck size={18} /> Contratar com segurança</NavLink>
          <NavLink to="/regras" onClick={onClose} className={cls}><ScrollText size={18} /> Regras</NavLink>
        </nav>
        {c && (
          <nav aria-label="Áreas" className="px-2">
            <p className={heading}>Áreas</p>
            {c.areas.map((a) => { const Icon = areaIcon(a.icon); return <NavLink key={a.slug} to={`/servicos/${a.slug}`} onClick={onClose} className={cls}><Icon size={18} /> {a.name}</NavLink> })}
          </nav>
        )}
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
        <div className="space-y-2 px-5 py-5 text-sm text-neutral-500"><NavLink to="/privacidade" onClick={onClose} className="block hover:underline"><Wrench size={12} className="mr-1 inline" />Privacidade</NavLink><p className="text-xs">Daquebrada · daquebrada.app.br</p></div>
      </div>
    </div>
  )
}
