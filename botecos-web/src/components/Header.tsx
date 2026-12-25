import { useEffect, useState } from 'react'
import { Link, NavLink, useLocation } from 'react-router'
import { Menu, X } from 'lucide-react'
import { Logo } from './Logo'
import { googleLoginUrl } from '@/services/api'
import { useLogout, useMe } from '@/services/session'

const NAV = [['/estabelecimentos', 'Onde comer'], ['/mapa', 'Mapa'], ['/concurso', 'Concurso']] as const

export function Header() {
  const { me, logged } = useMe()
  const logout = useLogout()
  const [open, setOpen] = useState(false)
  const { pathname } = useLocation()
  useEffect(() => setOpen(false), [pathname])
  const link = ({ isActive }: { isActive: boolean }) => `rounded-full px-3 py-2 text-sm font-semibold ${isActive ? 'text-brand' : 'text-foam/85 hover:text-foam'}`
  const account = logged ? <><NavLink to="/painel" className={link}>Meu estabelecimento</NavLink><button type="button" onClick={() => logout.mutate()} className="rounded-full px-3 py-2 text-left text-sm font-semibold text-foam/70 hover:text-foam">Sair{me ? ` (${me.name.split(' ')[0]})` : ''}</button></>
    : <a href={googleLoginUrl()} className="rounded-full px-3 py-2 text-sm font-semibold text-foam/85 hover:text-foam">Entrar</a>
  return (
    <header className="no-print relative z-40">
      <div className="bg-wine">
        <div className="wrap flex h-16 items-center gap-2">
          <Link to="/" aria-label="Botecos da Quebrada, página inicial"><Logo /></Link>
          <nav className="ml-6 hidden items-center md:flex" aria-label="Principal">{NAV.map(([to, l]) => <NavLink key={to} to={to} className={link}>{l}</NavLink>)}</nav>
          <div className="ml-auto hidden items-center gap-1 md:flex">{account}{!logged && <Link to="/cadastrar" className="btn-gold btn-sm ml-2">Cadastre seu boteco</Link>}</div>
          <button type="button" onClick={() => setOpen(!open)} aria-expanded={open} aria-controls="menu" className="ml-auto grid size-11 place-items-center rounded-full text-foam md:hidden" aria-label={open ? 'Fechar menu' : 'Abrir menu'}>{open ? <X /> : <Menu />}</button>
        </div>
        {open && <nav id="menu" className="wrap flex flex-col gap-1 pb-4 md:hidden" aria-label="Menu">{NAV.map(([to, l]) => <NavLink key={to} to={to} className={({ isActive }) => `display rounded-xl px-3 py-3 text-2xl ${isActive ? 'text-brand' : 'text-foam'}`}>{l}</NavLink>)}<div className="my-2 h-px bg-foam/15" />{account}<Link to="/cadastrar" className="btn-gold mt-2">Cadastre seu estabelecimento</Link></nav>}
      </div>
      <div className="toldo -mb-[26px]" aria-hidden />
    </header>
  )
}
