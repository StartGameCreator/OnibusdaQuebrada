import { useEffect, useRef } from 'react'
import { NavLink } from 'react-router'
import { Bell, Bike, Heart, Home, LayoutDashboard, LogIn, LogOut, MapPin, MapPinned, Plus, ReceiptText, Store, TicketPercent, User, X } from 'lucide-react'
import { LogoMark } from './Logo'
import { AdminAccess } from './AdminAccess'
import { EcosystemGrid } from './EcosystemGrid'
import { CategoryIcon } from './Ui'
import { googleLoginUrl } from '@/services/api'
import { useLogout, useMe } from '@/services/session'
import { useCatalog } from '@/services/catalog'

/** Menu lateral (abre da esquerda para a direita), igual aos outros sites da Daquebrada. */
export function Drawer({ open, onClose }: { open: boolean; onClose: () => void }) {
  const c = useCatalog()
  const { me, logged } = useMe()
  const logout = useLogout()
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
    <div className={`no-print fixed inset-0 z-[60] ${open ? '' : 'pointer-events-none'}`} aria-hidden={!open}>
      <div className={`absolute inset-0 bg-black/50 transition-opacity duration-300 motion-reduce:transition-none ${open ? 'opacity-100' : 'opacity-0'}`} onClick={onClose} />
      <div ref={panel} role="dialog" aria-modal="true" aria-label="Menu Delivery Food da Quebrada" inert={!open ? true : undefined}
        className={`absolute inset-y-0 left-0 flex w-[88vw] max-w-[360px] flex-col overflow-y-auto bg-white text-ink transition-transform duration-300 ease-out motion-reduce:transition-none ${open ? 'translate-x-0 shadow-2xl' : '-translate-x-full'}`}>
        <div className="flex items-center justify-between bg-brand px-4 pb-3 pt-[max(0.75rem,env(safe-area-inset-top))]">
          <span className="flex items-center gap-2 font-extrabold"><LogoMark size={28} /> Delivery Food da Quebrada</span>
          <button onClick={onClose} aria-label="Fechar menu" className="rounded-full p-2 hover:bg-black/10"><X size={22} /></button>
        </div>

        <AdminAccess />
        <nav aria-label="Delivery Food" className="px-2">
          <p className={heading}>Delivery Food</p>
          <NavLink to="/" end onClick={onClose} className={cls}><Home size={18} /> Início</NavLink>
          <NavLink to="/lojas" end onClick={onClose} className={cls}><Store size={18} /> Lojas</NavLink>
          <NavLink to="/mapa" onClick={onClose} className={cls}><MapPinned size={18} /> Mapa</NavLink>
          <NavLink to="/cupons" onClick={onClose} className={cls}><TicketPercent size={18} /> Cupons</NavLink>
          <NavLink to="/pedidos" onClick={onClose} className={cls}><ReceiptText size={18} /> Meus pedidos</NavLink>
          <NavLink to="/favoritos" onClick={onClose} className={cls}><Heart size={18} /> Favoritos</NavLink>
          {logged && <><NavLink to="/avisos" onClick={onClose} className={cls}><Bell size={18} /> Avisos</NavLink><NavLink to="/conta" onClick={onClose} className={cls}><User size={18} /> Minha conta</NavLink></>}
          <p className={heading}>Trabalhe com a gente</p>
          <NavLink to="/cadastrar" onClick={onClose} className={cls}><Plus size={18} /> Cadastrar loja</NavLink>
          <NavLink to="/painel" onClick={onClose} className={cls}><LayoutDashboard size={18} /> Painel da loja</NavLink>
          <NavLink to="/entregador" onClick={onClose} className={cls}><Bike size={18} /> Entregador</NavLink>
          {logged ? <button type="button" onClick={() => logout.mutate()} className={`${item} w-full hover:bg-black/5`}><LogOut size={18} /> Sair{me ? ` (${me.name.split(' ')[0]})` : ''}</button>
            : <a href={googleLoginUrl()} className={`${item} hover:bg-black/5`}><LogIn size={18} /> Entrar com Google</a>}
        </nav>
        {!!c?.cities.length && (
          <nav aria-label="Cidades" className="px-2">
            <p className={heading}>Cidades</p>
            {c.cities.map((k) => <NavLink key={k.slug} to={`/cidade/${k.slug}`} onClick={onClose} className={cls}><MapPin size={18} /> {k.name}/{k.uf}</NavLink>)}
          </nav>
        )}
        {c && (
          <nav aria-label="Categorias" className="px-2">
            <p className={heading}>Categorias</p>
            {c.categories.map((k) => <NavLink key={k.slug} to={`/categoria/${k.slug}`} onClick={onClose} className={cls}><CategoryIcon icon={k.icon} className="size-[18px]" /> {k.name}</NavLink>)}
          </nav>
        )}
        <nav aria-label="Ecossistema Daquebrada" className="mt-3 bg-ink px-2 pb-3 text-paper">
          <p className={`${heading} text-neutral-400`}>Ecossistema Daquebrada</p>
          <EcosystemGrid current="delivery" />
        </nav>
        <div className="space-y-2 px-5 py-5 text-sm text-neutral-500"><a href="/privacidade" className="block hover:underline">Privacidade</a><p className="text-xs">Daquebrada · daquebrada.app.br</p></div>
      </div>
    </div>
  )
}
