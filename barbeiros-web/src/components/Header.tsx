import { useEffect, useState } from 'react'
import { createPortal } from 'react-dom'
import { Link, NavLink, useLocation } from 'react-router'
import { Bell, CalendarCheck, LayoutDashboard, LogOut, Menu, X } from 'lucide-react'
import { EcosystemGrid } from './EcosystemGrid'
import { Logo, LogoMark } from './Logo'
import { Avatar } from './Ui'
import { googleLoginUrl } from '@/services/api'
import { useLogout, useMe, useNoticeCount } from '@/services/session'

const NAV = [['/barbearias', 'Barbearias'], ['/feed', 'Feed de cortes'], ['/loja', 'Loja'], ['/para-barbearias', 'Para barbearias']] as const

export function Header() {
  const { me, logged } = useMe()
  const unread = useNoticeCount()
  const logout = useLogout()
  const [open, setOpen] = useState(false)
  const [menu, setMenu] = useState(false)
  const { pathname } = useLocation()
  useEffect(() => { setOpen(false); setMenu(false) }, [pathname])
  useEffect(() => {
    if (!open) return
    document.body.style.overflow = 'hidden'
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape') setOpen(false) }
    document.addEventListener('keydown', k)
    return () => { document.body.style.overflow = ''; document.removeEventListener('keydown', k) }
  }, [open])
  const link = ({ isActive }: { isActive: boolean }) => `display px-3 py-2 text-sm font-medium tracking-wider transition-colors ${isActive ? 'text-brand' : 'text-cream/75 hover:text-cream'}`

  return (
    <header className="sticky top-0 z-40 bg-ink text-cream">
      <div className="h-1 pole" aria-hidden />
      <div className="mx-auto flex h-16 max-w-7xl items-center gap-3 px-4">
        <Link to="/" aria-label="Barbeiros da Quebrada — início"><Logo light /></Link>
        <nav className="ml-6 hidden items-center lg:flex" aria-label="Principal">{NAV.map(([to, l]) => <NavLink key={to} to={to} className={link}>{l}</NavLink>)}</nav>
        <div className="ml-auto flex items-center gap-1">
          {logged ? (
            <>
              <Link to="/avisos" className="relative p-2 text-cream/80 hover:text-cream" aria-label={`Avisos${unread ? ` (${unread} novos)` : ''}`}>
                <Bell className="h-5 w-5" />{unread > 0 && <span className="absolute right-1 top-1 grid h-4 min-w-4 place-items-center rounded-full bg-brand px-1 text-[10px] font-bold text-ink">{unread > 9 ? '9+' : unread}</span>}
              </Link>
              <div className="relative hidden sm:block">
                <button type="button" onClick={() => setMenu(!menu)} aria-expanded={menu} className="flex items-center gap-2 py-1 pl-1 pr-2 hover:bg-white/5">
                  {me ? <Avatar name={me.name} url={me.avatar_url} size={30} /> : <span className="h-[30px] w-[30px] animate-pulse rounded-full bg-white/10" />}
                  <span className="text-sm font-medium">{me?.name.split(' ')[0]}</span>
                </button>
                {menu && (
                  <div className="absolute right-0 top-full mt-2 w-56 border border-white/10 bg-coal py-1 shadow-2xl" role="menu">
                    <Link to="/meus-horarios" className="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-white/5" role="menuitem"><CalendarCheck className="h-4 w-4" />Meus horários</Link>
                    <Link to="/painel" className="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-white/5" role="menuitem"><LayoutDashboard className="h-4 w-4" />Painel da barbearia</Link>
                    <button type="button" onClick={() => logout.mutate()} className="flex w-full items-center gap-2 px-4 py-2.5 text-left text-sm hover:bg-white/5" role="menuitem"><LogOut className="h-4 w-4" />Sair</button>
                  </div>
                )}
              </div>
            </>
          ) : <a href={googleLoginUrl()} className="btn-brass btn-sm hidden sm:inline-flex">Entrar</a>}
          <button type="button" onClick={() => setOpen(true)} className="p-2" aria-label="Abrir menu" aria-expanded={open}><Menu className="h-6 w-6" /></button>
        </div>
      </div>
      {createPortal(
        <div className={`fixed inset-0 z-50 ${open ? '' : 'pointer-events-none'}`} aria-hidden={!open}>
          <div className={`absolute inset-0 bg-black/60 transition-opacity ${open ? 'opacity-100' : 'opacity-0'}`} onClick={() => setOpen(false)} />
          <div role="dialog" aria-modal="true" aria-label="Menu" inert={!open ? true : undefined}
            className={`grain absolute inset-y-0 right-0 flex w-[86vw] max-w-sm flex-col overflow-y-auto bg-ink text-cream shadow-2xl transition-transform duration-300 ${open ? 'translate-x-0' : 'translate-x-full'}`}>
            <div className="flex items-center justify-between px-5 py-4"><LogoMark size={32} /><button type="button" onClick={() => setOpen(false)} aria-label="Fechar menu" className="p-2"><X className="h-6 w-6" /></button></div>
            <nav className="flex flex-col px-3" aria-label="Menu">
              {[['/', 'Início'], ...NAV, ...(logged ? [['/meus-horarios', 'Meus horários'], ['/avisos', 'Avisos e ofertas'], ['/painel', 'Painel da barbearia']] : [])].map(([to, l]) =>
                <NavLink key={to} to={to} end={to === '/'} className={({ isActive }) => `display border-b border-white/10 px-3 py-4 text-2xl font-semibold ${isActive ? 'text-brand' : ''}`}>{l}</NavLink>)}
            </nav>
            <nav aria-label="Ecossistema Daquebrada" className="px-5 pt-6"><p className="kicker mb-3 text-brand">Daquebrada</p><EcosystemGrid current="barbeiros" /></nav>
            <div className="mt-auto p-5">{logged ? <button type="button" onClick={() => logout.mutate()} className="btn-line w-full text-cream">Sair</button>
              : <a href={googleLoginUrl()} className="btn-brass w-full">Entrar com Google</a>}</div>
          </div>
        </div>, document.body)}
    </header>
  )
}
