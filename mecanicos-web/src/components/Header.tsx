import { useCallback, useEffect, useState, type FormEvent } from 'react'
import { Link, NavLink, useLocation, useNavigate, useSearchParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { Bell, Menu, Plus, Search, User } from 'lucide-react'
import { api, googleLoginUrl } from '@/services/api'
import { useMe } from '@/services/session'
import { Drawer } from './Drawer'
import { Logo } from './Logo'

const NAV = [['/oficinas', 'Oficinas'], ['/meus-agendamentos', 'Meus agendamentos'], ['/cadastrar', 'Cadastre sua oficina']] as const

/** Barra amarela com menu lateral e busca, igual aos outros sites da Daquebrada. */
export function Header() {
  const { logged } = useMe()
  const [open, setOpen] = useState(false)
  const close = useCallback(() => setOpen(false), [])
  const { pathname } = useLocation()
  const [params] = useSearchParams()
  const nav = useNavigate()
  const [q, setQ] = useState(params.get('q') ?? '')
  useEffect(() => setOpen(false), [pathname])
  useEffect(() => setQ(params.get('q') ?? ''), [params])
  const unread = useQuery({ queryKey: ['notices-count'], enabled: logged, queryFn: () => api<{ meta: { unread: number } }>('/mecanicos/avisos'), staleTime: 60_000, refetchInterval: 5 * 60_000, retry: false }).data?.meta.unread ?? 0
  // Início e busca já têm o campo na página; no painel fica só o menu
  const work = pathname.startsWith('/painel')
  const search = !work && pathname !== '/' && !/^\/(oficinas|especialidade)/.test(pathname)
  const submit = (e: FormEvent) => { e.preventDefault(); void nav(`/oficinas${q.trim() ? `?q=${encodeURIComponent(q.trim())}` : ''}`) }
  const icon = 'grid h-11 w-9 shrink-0 place-items-center rounded-lg hover:bg-black/10 sm:w-11'
  return (
    <>
      <header className="no-print sticky top-0 z-40 bg-brand shadow-sm">
        <div className={`wrap flex ${search ? 'flex-wrap' : ''} items-center px-2 py-2 sm:gap-2 sm:flex-nowrap sm:px-4`}>
          <button type="button" onClick={() => setOpen(true)} aria-label="Abrir menu" aria-expanded={open} className={icon}><Menu size={24} /></button>
          <Link to="/" className="min-w-0 flex-1 overflow-hidden sm:flex-none" aria-label="Mecânicos da Quebrada, início"><Logo compact /></Link>
          {search && (
            <form onSubmit={submit} role="search" className="order-last w-full sm:order-none sm:mx-4 sm:w-auto sm:flex-1">
              <label className="relative block">
                <span className="sr-only">Buscar oficina, serviço ou bairro</span>
                <input type="search" value={q} onChange={(e) => setQ(e.target.value)} maxLength={80} placeholder="Oficina, serviço ou bairro" className="h-11 w-full rounded-xl border-2 border-ink bg-white pl-4 pr-12 text-base focus:outline-none" />
                <button className="absolute right-1 top-1 grid size-9 place-items-center rounded-lg bg-ink text-brand" aria-label="Buscar"><Search size={18} /></button>
              </label>
            </form>
          )}
          <div className={`ml-auto flex items-center sm:gap-1 ${search ? 'sm:ml-0' : ''}`}>
            {logged && <Link to="/meus-agendamentos" aria-label={unread ? `Avisos: ${unread} novos` : 'Avisos'} className={`${icon} relative`}><Bell size={22} />{unread > 0 && <span className="absolute right-1 top-1 grid min-w-5 place-items-center rounded-full bg-alert px-1 text-xs font-bold text-white">{unread > 9 ? '9+' : unread}</span>}</Link>}
            {logged ? <Link to="/painel" aria-label="Painel da oficina" className={icon}><User size={22} /></Link> : <a href={googleLoginUrl()} aria-label="Entrar" className={icon}><User size={22} /></a>}
            {!work && <Link to="/cadastrar" className="ml-1 hidden min-h-10 items-center gap-1 rounded-xl bg-ink px-3 text-sm font-bold text-brand hover:bg-neutral-800 sm:inline-flex"><Plus size={18} /> Cadastrar</Link>}
          </div>
        </div>
        {!work && <nav aria-label="Principal" className="wrap no-bar flex gap-5 overflow-x-auto pb-1 text-sm font-bold">{NAV.map(([to, l]) => <NavLink key={to} to={to} className={({ isActive }) => `shrink-0 border-b-[3px] py-2 ${isActive ? 'border-ink' : 'border-transparent hover:border-ink/40'}`}>{l}</NavLink>)}</nav>}
      </header>
      <Drawer open={open} onClose={close} />
    </>
  )
}
