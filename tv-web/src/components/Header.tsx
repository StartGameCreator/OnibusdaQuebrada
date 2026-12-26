import { useCallback, useEffect, useState } from 'react'
import { Link, NavLink, useLocation } from 'react-router'
import { Menu, Search } from 'lucide-react'
import { useCatalog, useNow } from '@/services/queries'
import { Drawer } from './Drawer'
import { Logo } from './Logo'

/** Menu horizontal da TV. Os canais vêm do painel: criou, renomeou ou tirou do menu lá, muda aqui. */
export function Header() {
  const [open, setOpen] = useState(false)
  const close = useCallback(() => setOpen(false), [])
  const { pathname } = useLocation()
  const [top, setTop] = useState(true)
  useEffect(() => setOpen(false), [pathname])
  useEffect(() => { const f = () => setTop(window.scrollY < 24); f(); window.addEventListener('scroll', f, { passive: true }); return () => window.removeEventListener('scroll', f) }, [])
  const channels = useCatalog()?.channels.filter((c) => c.in_menu) ?? []
  const live = !!useNow().data?.live.length
  const nav: [string, string][] = [['/', 'Início'], ...(live ? [['/ao-vivo', 'Ao vivo'] as [string, string]] : []), ...channels.map((c): [string, string] => [`/${c.slug}`, c.name]), ['/programacao', 'Programação'], ['/minha-tv', 'Minha TV']]
  const icon = 'grid size-12 shrink-0 place-items-center rounded-lg hover:bg-white/10'
  return (
    <>
      <header className={`sticky top-0 z-40 transition-colors ${top ? 'bg-night' : 'bg-night/95 shadow-lg shadow-black/40'}`}>
        <div className="wrap flex items-center gap-x-6 pt-2 lg:py-2">
          <Link to="/" aria-label="TV da Quebrada, início" className="rounded-lg"><Logo /></Link>
          <Nav items={nav} className="hidden lg:flex" />
          <div className="ml-auto flex items-center lg:ml-0">
            <Link to="/pesquisa" aria-label="Pesquisar" className={icon}><Search size={24} /></Link>
            <button type="button" onClick={() => setOpen(true)} aria-label="Abrir menu" aria-expanded={open} className={`${icon} -mr-3`}><Menu size={26} /></button>
          </div>
        </div>
        <div className="wrap lg:hidden"><Nav items={nav} className="flex" /></div>
      </header>
      <Drawer open={open} onClose={close} />
    </>
  )
}

function Nav({ items, className }: { items: [string, string][]; className: string }) {
  return (
    <nav aria-label="Principal" className={`no-bar relative min-w-0 flex-1 gap-x-1 overflow-x-auto p-1 xl:gap-x-2 ${className}`}>
      {items.map(([to, l]) => <NavLink key={to} to={to} end={to === '/'} className={({ isActive }) => `flex min-h-11 shrink-0 items-center rounded-lg px-2.5 text-[.95rem] font-semibold ${isActive ? 'text-brand' : 'text-white/80 hover:text-paper'}`}>{to === '/ao-vivo' && <span className="mr-1.5 size-2 rounded-full bg-live" aria-hidden />}{l}</NavLink>)}
    </nav>
  )
}
