import { useEffect, useState } from 'react'
import { createPortal } from 'react-dom'
import { Link, NavLink, useLocation } from 'react-router'
import { ArrowRight, Menu, X } from 'lucide-react'
import { AdminAccess } from './AdminAccess'
import { Logo, LogoMark } from './Logo'
import { googleLoginUrl } from '@/services/api'
import { useMe } from '@/services/session'

export function Avatar({ name, url, size = 36 }: { name: string; url: string | null; size?: number }) {
  return url
    ? <img src={url} alt="" width={size} height={size} referrerPolicy="no-referrer" className="rounded-full ring-2 ring-brand" />
    : <span className="grid place-items-center rounded-full bg-brand font-bold text-ink" style={{ width: size, height: size }}>{name.slice(0, 1).toUpperCase()}</span>
}

const LINKS = [
  { to: '/', label: 'Início', end: true },
  { to: '/conheca', label: 'Conheça' },
  { to: '/sobre', label: 'Sobre nós' },
  { to: '/servicos', label: 'Serviços' },
  { to: '/conta-unica', label: 'Uma conta para tudo' },
]

export function Header() {
  const { me, logged } = useMe()
  const [open, setOpen] = useState(false)
  const [scrolled, setScrolled] = useState(false)
  const { pathname } = useLocation()
  useEffect(() => { setOpen(false) }, [pathname])
  useEffect(() => {
    const on = () => setScrolled(window.scrollY > 8)
    on(); window.addEventListener('scroll', on, { passive: true })
    return () => window.removeEventListener('scroll', on)
  }, [])
  useEffect(() => {
    if (!open) return
    const key = (e: KeyboardEvent) => { if (e.key === 'Escape') setOpen(false) }
    document.addEventListener('keydown', key)
    document.body.style.overflow = 'hidden'
    return () => { document.removeEventListener('keydown', key); document.body.style.overflow = '' }
  }, [open])

  const link = ({ isActive }: { isActive: boolean }) =>
    `relative px-3 py-2 text-[15px] transition-colors ${isActive ? 'font-semibold text-ink after:absolute after:inset-x-3 after:-bottom-0.5 after:h-0.5 after:rounded-full after:bg-brand' : 'text-neutral-600 hover:text-ink'}`

  return (
    <header className={`sticky top-0 z-40 transition-[background-color,box-shadow] duration-300 ${scrolled ? 'bg-cream/85 shadow-[0_1px_0_var(--color-line)] backdrop-blur-md' : 'bg-transparent'}`}>
      <div className="mx-auto flex h-20 max-w-6xl items-center gap-4 px-5">
        <Link to="/" aria-label="Daquebrada — início"><Logo /></Link>
        <nav className="ml-auto hidden items-center gap-1 lg:flex" aria-label="Principal">
          {LINKS.map((l) => <NavLink key={l.to} to={l.to} end={l.end} className={link}>{l.label}</NavLink>)}
        </nav>
        <div className="ml-auto flex items-center gap-2 lg:ml-4">
          {logged
            ? <Link to="/conta" className="flex items-center gap-2 rounded-full border border-line bg-white py-1 pl-1 pr-4 text-sm font-semibold hover:border-ink/30">
                {me ? <Avatar name={me.name} url={me.avatar_url} size={30} /> : <span className="h-[30px] w-[30px] animate-pulse rounded-full bg-neutral-200" />}{me?.name.split(' ')[0] ?? 'Minha conta'}</Link>
            : <a href={googleLoginUrl()} className="hidden items-center gap-1.5 rounded-full bg-ink px-5 py-2.5 text-sm font-semibold text-paper transition hover:bg-neutral-800 sm:inline-flex">Entrar <ArrowRight className="h-4 w-4" aria-hidden /></a>}
          <button type="button" onClick={() => setOpen(true)} className="rounded-full p-2 hover:bg-black/5 lg:hidden" aria-label="Abrir menu" aria-expanded={open}><Menu className="h-6 w-6" /></button>
        </div>
      </div>
      {createPortal(
        <div className={`fixed inset-0 z-50 lg:hidden ${open ? '' : 'pointer-events-none'}`} aria-hidden={!open}>
          <div className={`absolute inset-0 bg-ink/40 backdrop-blur-sm transition-opacity duration-300 ${open ? 'opacity-100' : 'opacity-0'}`} onClick={() => setOpen(false)} />
          <div role="dialog" aria-modal="true" aria-label="Menu" inert={!open ? true : undefined}
            className={`absolute inset-y-0 right-0 flex w-[86vw] max-w-sm flex-col overflow-y-auto bg-cream shadow-2xl transition-transform duration-300 ease-out ${open ? 'translate-x-0' : 'translate-x-full'}`}>
            <div className="flex items-center justify-between px-5 py-5"><span className="flex items-center gap-2 font-bold"><LogoMark size={40} /> Daquebrada</span>
              <button type="button" onClick={() => setOpen(false)} aria-label="Fechar menu" className="rounded-full p-2 hover:bg-black/5"><X className="h-6 w-6" /></button></div>
            <AdminAccess className="px-5 pb-4" />
            <nav className="flex flex-col px-3" aria-label="Menu">
              {LINKS.map((l) => <NavLink key={l.to} to={l.to} end={l.end} className={({ isActive }) => `rounded-2xl px-4 py-3.5 text-lg ${isActive ? 'bg-white font-semibold shadow-sm' : 'text-neutral-700'}`}>{l.label}</NavLink>)}
            </nav>
            <div className="mt-auto px-5 pt-5 pb-[max(1.25rem,env(safe-area-inset-bottom))]">{logged
              ? <Link to="/conta" className="btn-dark w-full rounded-full">Minha conta</Link>
              : <a href={googleLoginUrl()} className="btn-dark w-full rounded-full">Entrar com Google</a>}</div>
          </div>
        </div>, document.body)}
    </header>
  )
}
