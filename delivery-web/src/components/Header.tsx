import { useCallback, useEffect, useState, type FormEvent } from 'react'
import { Link, NavLink, useLocation, useNavigate, useSearchParams } from 'react-router'
import { Bell, ChevronDown, Heart, MapPin, Menu, Search, ShoppingBag, User } from 'lucide-react'
import { googleLoginUrl } from '@/services/api'
import { useAccount } from '@/services/account'
import { cartCount, useActiveCart } from '@/services/cart'
import { usePlace } from '@/services/place'
import { useMe } from '@/services/session'
import { Drawer } from './Drawer'
import { Logo } from './Logo'
import { usePlaceModal } from './PlaceModal'

const NAV = [['/lojas', 'Lojas'], ['/mapa', 'Mapa'], ['/cupons', 'Cupons'], ['/pedidos', 'Meus pedidos'], ['/favoritos', 'Favoritos'], ['/cadastrar', 'Cadastre sua loja']] as const

/** Barra amarela com menu lateral, endereço de entrega, busca, favoritos e sacola. */
export function Header() {
  const { logged } = useMe()
  const acc = useAccount()
  const [open, setOpen] = useState(false)
  const close = useCallback(() => setOpen(false), [])
  const { pathname } = useLocation()
  const [params] = useSearchParams()
  const nav = useNavigate()
  const [q, setQ] = useState(params.get('q') ?? '')
  const place = usePlace((s) => s.place)
  const show = usePlaceModal((s) => s.show)
  const n = cartCount(useActiveCart())
  useEffect(() => setOpen(false), [pathname])
  useEffect(() => setQ(params.get('q') ?? ''), [params])
  // No painel e na área do entregador fica só o menu; as páginas de busca já têm o campo
  const work = pathname.startsWith('/painel') || pathname.startsWith('/entregador')
  const shop = !work && !/^\/(sacola|finalizar|pedido\/|conta|auth)/.test(pathname)
  const search = shop && !/^\/(lojas|busca|mapa|categoria|cidade)/.test(pathname)
  const submit = (e: FormEvent) => { e.preventDefault(); void nav(`/lojas${q.trim() ? `?q=${encodeURIComponent(q.trim())}` : ''}`) }
  const icon = 'relative grid h-11 w-10 shrink-0 place-items-center rounded-lg hover:bg-black/10 sm:w-11'
  const badge = 'absolute right-0 top-0.5 grid min-w-5 place-items-center rounded-full px-1 text-xs font-bold'
  const unread = acc?.unread ?? 0
  return (
    <>
      <header className="no-print sticky top-0 z-40 bg-brand shadow-sm">
        <div className={`wrap flex ${search ? 'flex-wrap lg:flex-nowrap' : ''} items-center px-2 py-2 sm:gap-2 sm:px-4`}>
          <button type="button" onClick={() => setOpen(true)} aria-label="Abrir menu" aria-expanded={open} className={icon}><Menu size={24} /></button>
          <Link to="/" className="min-w-0 overflow-hidden" aria-label="Delivery Food da Quebrada, início"><Logo compact /></Link>
          {shop && <button type="button" onClick={show} className="order-last flex min-h-10 w-full min-w-0 items-center gap-1.5 px-2 text-sm font-semibold lg:order-none lg:ml-3 lg:w-auto lg:max-w-60 lg:rounded-lg lg:hover:bg-black/10"><MapPin size={18} className="shrink-0" aria-hidden /><span className="truncate">{place ? place.label : 'Informe o endereço de entrega'}</span><ChevronDown size={16} className="shrink-0" aria-hidden /></button>}
          {search && (
            <form onSubmit={submit} role="search" className="order-last w-full lg:order-none lg:mx-3 lg:w-auto lg:flex-1">
              <label className="relative block"><span className="sr-only">Buscar loja, prato ou produto</span>
                <input type="search" value={q} onChange={(e) => setQ(e.target.value)} maxLength={80} placeholder="Loja, prato ou produto" className="h-11 w-full rounded-xl border-2 border-ink bg-white pl-4 pr-12 text-base focus:outline-none" />
                <button className="absolute right-1 top-1 grid size-9 place-items-center rounded-lg bg-ink text-brand" aria-label="Buscar"><Search size={18} /></button></label>
            </form>
          )}
          <div className="ml-auto flex items-center sm:gap-1">
            {!work && <Link to="/favoritos" aria-label="Favoritos" className={`${icon} max-sm:hidden`}><Heart size={22} /></Link>}
            {logged && <Link to="/avisos" aria-label={unread ? `Avisos: ${unread} novos` : 'Avisos'} className={icon}><Bell size={22} />{unread > 0 && <span className={`${badge} bg-alert text-white`}>{unread > 9 ? '9+' : unread}</span>}</Link>}
            {logged ? <Link to="/conta" aria-label="Minha conta" className={icon}><User size={22} /></Link> : <a href={googleLoginUrl()} aria-label="Entrar" className={icon}><User size={22} /></a>}
            {!work && <Link to="/sacola" aria-label={`Sacola: ${n} ${n === 1 ? 'item' : 'itens'}`} className={`${icon} bg-ink text-brand hover:bg-neutral-800`}><ShoppingBag size={21} />{n > 0 && <span className={`${badge} -right-1.5 -top-1 bg-alert text-white`}>{n > 99 ? '99+' : n}</span>}</Link>}
          </div>
        </div>
        {shop && <nav aria-label="Principal" className="wrap no-bar flex gap-5 overflow-x-auto text-sm font-bold">{NAV.map(([to, l]) => <NavLink key={to} to={to} className={({ isActive }) => `shrink-0 border-b-[3px] py-2 ${isActive ? 'border-ink' : 'border-transparent hover:border-ink/40'}`}>{l}</NavLink>)}</nav>}
      </header>
      <Drawer open={open} onClose={close} />
    </>
  )
}
