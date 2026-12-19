import { useCallback, useEffect, useState, type FormEvent } from 'react'
import { Link, NavLink, Outlet, useLocation, useNavigate, useSearchParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { Bell, Building2, Bus, Heart, Inbox, Menu, Music, Newspaper, Plus, Radio, Repeat2, Scale, Search, ShoppingBag, User, Wrench, X, GraduationCap, PartyPopper, Landmark, CarTaxiFront, Hammer } from 'lucide-react'
import { api } from '@/services/api'
import { Logo } from './Logo'
import { Drawer } from './Drawer'
import { ECOSYSTEM } from '@/ecosystem'
import { useAuthStore } from '@/stores/authStore'
import { useCompare } from '@/stores/compareStore'
import { MessengerDock } from '@/messenger/MessengerDock'
import { getEcho } from '@/services/realtime'

/** Aviso em tempo real quando o organizador de um evento em que você marcou "Vou" posta novidade. */
function EventNotices() {
  const me = useAuthStore((s) => s.me)
  const [notice, setNotice] = useState<{ event_id: number; title: string; kind: string; body: string } | null>(null)
  useEffect(() => {
    const echo = getEcho()
    if (!echo || !me) return
    const ch = echo.private(`user.${me.id}`)
    ch.listen('.carangos.event_update', (e: { event_id: number; title: string; kind: string; body: string }) => setNotice(e))
    return () => { ch.stopListening('.carangos.event_update') }
  }, [me])
  if (!notice) return null
  return (
    <div role="status" className="fixed inset-x-0 top-20 z-[45] flex justify-center px-3">
      <div className={`flex max-w-md items-start gap-3 rounded-2xl p-4 shadow-2xl ${notice.kind === 'cancelled' ? 'bg-[#dc3c3d] text-white' : 'bg-ink text-paper'}`}>
        <Bell className="mt-0.5 shrink-0 text-brand" size={18} />
        <div className="min-w-0 text-sm"><p className="font-black">{notice.title}</p><p className="line-clamp-3">{notice.body}</p><Link to={`/antigos/evento/e-${notice.event_id}`} onClick={() => setNotice(null)} className="font-bold underline">Ver evento</Link></div>
        <button onClick={() => setNotice(null)} aria-label="Fechar aviso" className="rounded p-1 hover:bg-white/10"><X size={16} /></button>
      </div>
    </div>
  )
}

/** Barra que aparece quando há veículos escolhidos para comparar. */
function CompareBar() {
  const ids = useCompare((s) => s.ids)
  const clear = useCompare((s) => s.clear)
  const { pathname } = useLocation()
  if (ids.length === 0 || pathname === '/comparar') return null
  return (
    <div className="fixed inset-x-0 bottom-0 z-30 flex justify-center px-3 safe-bottom">
      <div className="mb-2 flex items-center gap-2 rounded-2xl bg-ink px-3 py-2 text-paper shadow-2xl">
        <Scale size={18} className="text-brand" />
        <span className="text-sm font-semibold">{ids.length} de 3 para comparar</span>
        <Link to={`/comparar?ids=${ids.join(',')}`} className="rounded-lg bg-brand px-3 py-1.5 text-sm font-extrabold text-ink">Comparar</Link>
        <button onClick={clear} aria-label="Limpar comparação" className="rounded-lg p-1.5 hover:bg-white/10"><X size={16} /></button>
      </div>
    </div>
  )
}

export function Layout() {
  const [open, setOpen] = useState(false)
  const close = useCallback(() => setOpen(false), [])
  const { pathname } = useLocation()
  const [params] = useSearchParams()
  const navigate = useNavigate()
  const token = useAuthStore((s) => s.token)
  const [q, setQ] = useState(params.get('q') ?? '')
  useEffect(() => { setOpen(false); window.scrollTo(0, 0) }, [pathname])
  useEffect(() => setQ(params.get('q') ?? ''), [params])
  const me = useQuery({ queryKey: ['advertiser'], queryFn: () => api<{ data: unknown; meta: { unread_leads: number } }>('/carangos/me/advertiser'), enabled: !!token, refetchInterval: 60_000 })
  const unread = me.data?.meta.unread_leads ?? 0
  const search = (e: FormEvent) => { e.preventDefault(); navigate(`/comprar?q=${encodeURIComponent(q.trim())}`) }
  const tab = ({ isActive }: { isActive: boolean }) => `shrink-0 border-b-[3px] px-3 py-2 text-sm font-bold ${isActive ? 'border-ink' : 'border-transparent hover:border-black/30'}`

  return (
    <div className="min-h-dvh bg-mist text-ink">
      <a href="#conteudo" className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-[70] focus:rounded focus:bg-ink focus:px-3 focus:py-2 focus:text-paper">Pular para o conteúdo</a>
      <header className="sticky top-0 z-40 bg-brand shadow-sm">
        <div className="mx-auto flex max-w-7xl flex-wrap items-center gap-2 px-3 pt-2 sm:flex-nowrap sm:px-4">
          <button onClick={() => setOpen(true)} aria-label="Abrir menu" aria-expanded={open} className="rounded-lg p-2 hover:bg-black/10"><Menu size={24} /></button>
          <Link to="/" aria-label="Carangos da Quebrada, início"><Logo compact /></Link>
          <form onSubmit={search} role="search" className="order-last w-full sm:order-none sm:mx-4 sm:w-auto sm:flex-1">
            <label className="relative block">
              <span className="sr-only">Buscar veículo</span>
              <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Marca, modelo ou versão. Ex.: Onix LT, CG 160" className="h-11 w-full rounded-xl border-2 border-ink bg-white pl-4 pr-12 text-[15px] focus:outline-none" />
              <button className="absolute right-1 top-1 grid size-9 place-items-center rounded-lg bg-ink text-brand" aria-label="Buscar"><Search size={18} /></button>
            </label>
          </form>
          <div className="ml-auto flex items-center gap-1 sm:ml-0">
            {token && <Link to="/painel/contatos" aria-label={`Contatos recebidos${unread ? `, ${unread} novos` : ''}`} className="relative rounded-lg p-2 hover:bg-black/10"><Inbox size={22} />{unread > 0 && <span className="absolute right-0 top-0 grid min-w-5 place-items-center rounded-full bg-[#dc3c3d] px-1 text-[11px] font-bold text-white">{unread}</span>}</Link>}
            <Link to="/favoritos" aria-label="Favoritos" className="hidden rounded-lg p-2 hover:bg-black/10 sm:block"><Heart size={22} /></Link>
            <Link to={token ? '/painel' : '/entrar'} aria-label={token ? 'Meu painel' : 'Entrar'} className="rounded-lg p-2 hover:bg-black/10"><User size={22} /></Link>
            <Link to="/vender" className="ml-1 inline-flex min-h-10 items-center gap-1 rounded-xl bg-ink px-3 text-sm font-bold text-brand hover:bg-neutral-800"><Plus size={18} /> Vender</Link>
          </div>
        </div>
        <nav aria-label="Seções" className="mx-auto flex max-w-7xl gap-1 overflow-x-auto px-3 sm:px-4">
          <NavLink to="/carros" className={tab}>Carros</NavLink>
          <NavLink to="/motos" className={tab}>Motos</NavLink>
          <NavLink to="/comprar?condition=new" className={tab}>0 km</NavLink>
          <NavLink to="/antigos" className={tab}>Agenda dos Antigos</NavLink>
          <NavLink to="/revendas" className={tab}>Revendas</NavLink>
          <NavLink to="/financiamento" className={tab}>Simular financiamento</NavLink>
          <NavLink to="/tabela-fipe" className={tab}>Tabela FIPE</NavLink>
          <NavLink to="/vender" className={tab}>Vender meu veículo</NavLink>
        </nav>
      </header>

      <Drawer open={open} onClose={close} logged={!!token} />
      <main id="conteudo"><Outlet /></main>

      <footer className="mt-16 bg-ink text-sm text-neutral-300">
        <div className="mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:grid-cols-2 lg:grid-cols-4">
          <div className="space-y-3"><span className="text-paper"><Logo /></span><p className="text-neutral-400">Carro, moto e utilitário de quem é daqui: particulares e revendas do DF e Entorno, com histórico declarado, contato protegido e dicas para não cair em golpe.</p></div>
          <div>
            <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Carangos</h2>
            <ul className="space-y-1.5"><li><Link to="/vender" className="hover:text-brand">Vender meu veículo</Link></li><li><Link to="/antigos" className="hover:text-brand">Agenda dos Antigos</Link></li><li><Link to="/antigos/divulgar" className="hover:text-brand">Divulgar evento</Link></li><li><Link to="/revendas" className="hover:text-brand">Revendas</Link></li><li><Link to="/financiamento" className="hover:text-brand">Simular financiamento</Link></li><li><Link to="/tabela-fipe" className="hover:text-brand">Tabela FIPE</Link></li><li><Link to="/compra-segura" className="hover:text-brand">Compra segura</Link></li><li><Link to="/regras" className="hover:text-brand">Regras para anunciar</Link></li><li><Link to="/privacidade" className="hover:text-brand">Privacidade</Link></li></ul>
          </div>
          <div>
            <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Daquebrada</h2>
            <ul className="space-y-2">
              <li><a href={ECOSYSTEM.lojas.url} className="flex items-center gap-2 font-bold text-paper hover:text-brand"><ShoppingBag size={16} className="text-brand" /> {ECOSYSTEM.lojas.name} <span className="rounded bg-brand px-1 text-[10px] uppercase text-ink">{ECOSYSTEM.lojas.badge}</span></a></li>
              <li><a href={ECOSYSTEM.gambiras.url} className="flex items-center gap-2 hover:text-brand"><Repeat2 size={16} /> {ECOSYSTEM.gambiras.name}</a></li>
              <li><a href={ECOSYSTEM.cultura.url} className="flex items-center gap-2 hover:text-brand"><Music size={16} /> {ECOSYSTEM.cultura.name}</a></li>
              <li><a href={ECOSYSTEM.profissionais.url} className="flex items-center gap-2 hover:text-brand"><Wrench size={16} /> {ECOSYSTEM.profissionais.name}</a></li>
              <li><a href={ECOSYSTEM.cursos.url} className="flex items-center gap-2 hover:text-brand"><GraduationCap size={16} /> {ECOSYSTEM.cursos.name}</a></li>
              <li><a href={ECOSYSTEM.eventos.url} className="flex items-center gap-2 hover:text-brand"><PartyPopper size={16} /> {ECOSYSTEM.eventos.name}</a></li>
              <li><a href={ECOSYSTEM.politica.url} className="flex items-center gap-2 hover:text-brand"><Landmark size={16} /> {ECOSYSTEM.politica.name}</a></li>
              <li><a href={ECOSYSTEM.motorista.url} className="flex items-center gap-2 hover:text-brand"><CarTaxiFront size={16} /> {ECOSYSTEM.motorista.name}</a></li><li><a href={ECOSYSTEM.marceneiro.url} className="flex items-center gap-2 hover:text-brand"><Hammer size={16} /> {ECOSYSTEM.marceneiro.name}</a></li>
              <li><a href={ECOSYSTEM.imoveis.url} className="flex items-center gap-2 hover:text-brand"><Building2 size={16} /> {ECOSYSTEM.imoveis.name}</a></li>
              <li><a href={ECOSYSTEM.onibus.url} className="flex items-center gap-2 hover:text-brand"><Bus size={16} /> {ECOSYSTEM.onibus.name}</a></li>
              <li><a href={ECOSYSTEM.radio.url} className="flex items-center gap-2 hover:text-brand"><Radio size={16} /> {ECOSYSTEM.radio.name}</a></li>
              <li><a href={ECOSYSTEM.noticias.url} className="flex items-center gap-2 hover:text-brand"><Newspaper size={16} /> {ECOSYSTEM.noticias.name}</a></li>
            </ul>
          </div>
          <div>
            <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Peças e acessórios?</h2>
            <p className="text-neutral-400">Peça, roda, som e capacete vão no <a href={ECOSYSTEM.gambiras.url} className="underline">Gambiras da Quebrada</a>. Aqui é só o veículo inteiro.</p>
          </div>
        </div>
        <p className="border-t border-white/10 py-4 text-center text-xs text-neutral-500">© {new Date().getFullYear()} Carangos da Quebrada · daquebrada.app.br · Histórico e dados técnicos são informados pelo anunciante.</p>
      </footer>
      <CompareBar />
      <EventNotices />
      <MessengerDock app="carangos_site" mobileOffset="bottom-20" />
    </div>
  )
}
