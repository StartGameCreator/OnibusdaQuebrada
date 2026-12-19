import { useCallback, useEffect, useState, type FormEvent } from 'react'
import { Link, NavLink, Outlet, useLocation, useNavigate, useSearchParams } from 'react-router'
import { useQueryClient } from '@tanstack/react-query'
import { Bell, Building2, Bus, Car, ClipboardList, Menu, MessagesSquare, Music, Newspaper, Radio, Repeat2, Search, Send, ShoppingBag, User, X, GraduationCap, PartyPopper, Landmark, CarTaxiFront, Hammer } from 'lucide-react'
import { Logo } from './Logo'
import { Drawer } from './Drawer'
import { ECOSYSTEM } from '@/ecosystem'
import { useAuthStore } from '@/stores/authStore'
import { MessengerDock } from '@/messenger/MessengerDock'
import { AvailabilityBar, AvailableButton } from './Availability'
import { getEcho } from '@/services/realtime'
import { useMe } from '@/lib'

type Notice = { kind: string; title: string; body: string; to: string }

/** Avisos em tempo real: pedido novo na área, proposta recebida, mensagem, contratação, avaliação. */
function Notices() {
  const me = useAuthStore((s) => s.me)
  const qc = useQueryClient()
  const [n, setN] = useState<Notice | null>(null)
  useEffect(() => {
    const echo = getEcho()
    if (!echo || !me) return
    const ch = echo.private(`user.${me.id}`)
    const on = (ev: string, make: (e: Record<string, unknown>) => Notice) => ch.listen(`.pros.${ev}`, (e: Record<string, unknown>) => { setN(make(e)); void qc.invalidateQueries({ queryKey: ['pros-me'] }) })
    on('lead', (e) => ({ kind: 'lead', title: e.direct ? 'Pedido direto para você' : 'Pedido novo na sua área', body: `${e.title} · ${e.category ?? ''}${e.municipality ? ` · ${e.municipality}` : ''}`, to: '/painel/pedidos' }))
    on('quote', (e) => ({ kind: 'quote', title: 'Você recebeu uma proposta', body: `${e.pro} respondeu "${e.title}"`, to: `/meus-pedidos/${e.request_id}` }))
    on('message', (e) => ({ kind: 'message', title: 'Mensagem nova', body: `${e.subject}: ${e.preview}`, to: `/mensagens/${e.thread_id}` }))
    on('hired', (e) => ({ kind: 'hired', title: 'Você foi contratado!', body: String(e.title), to: '/painel/servicos' }))
    on('order', (e) => ({ kind: 'order', title: 'Atualização de serviço', body: String(e.title), to: '/mensagens' }))
    on('review', (e) => ({ kind: 'review', title: 'Nova avaliação', body: `Você recebeu ${e.rating} estrela(s).`, to: '/painel/avaliacoes' }))
    return () => { ['lead', 'quote', 'message', 'hired', 'order', 'review'].forEach((x) => ch.stopListening(`.pros.${x}`)) }
  }, [me, qc])
  useEffect(() => { if (!n) return; const t = setTimeout(() => setN(null), 12_000); return () => clearTimeout(t) }, [n])
  if (!n) return null
  return (
    <div role="status" className="fixed inset-x-0 top-20 z-[45] flex justify-center px-3">
      <div className="flex max-w-md items-start gap-3 rounded-2xl bg-ink p-4 text-paper shadow-2xl">
        <Bell className="mt-0.5 shrink-0 text-brand" size={18} />
        <div className="min-w-0 text-sm"><p className="font-black">{n.title}</p><p className="line-clamp-2">{n.body}</p><Link to={n.to} onClick={() => setN(null)} className="font-bold text-brand underline">Ver agora</Link></div>
        <button onClick={() => setN(null)} aria-label="Fechar aviso" className="rounded p-1 hover:bg-white/10"><X size={16} /></button>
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
  const me = useMe().data?.data
  const [q, setQ] = useState(params.get('q') ?? '')
  useEffect(() => { setOpen(false); window.scrollTo(0, 0) }, [pathname])
  useEffect(() => setQ(params.get('q') ?? ''), [params])
  const search = (e: FormEvent) => { e.preventDefault(); navigate(`/buscar?q=${encodeURIComponent(q.trim())}`) }
  const tab = ({ isActive }: { isActive: boolean }) => `shrink-0 border-b-[3px] px-3 py-2 text-sm font-bold ${isActive ? 'border-ink' : 'border-transparent hover:border-black/30'}`
  const unread = me?.counts.unread ?? 0
  const leads = me?.counts.leads ?? 0
  const badge = (n: number) => n > 0 && <span className="absolute right-0 top-0 grid min-w-5 place-items-center rounded-full bg-[#dc3c3d] px-1 text-[11px] font-bold text-white">{n > 99 ? '99+' : n}</span>

  return (
    <div className="min-h-dvh bg-mist text-ink">
      <a href="#conteudo" className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-[70] focus:rounded focus:bg-ink focus:px-3 focus:py-2 focus:text-paper">Pular para o conteúdo</a>
      <header className="sticky top-0 z-40 bg-brand shadow-sm">
        <AvailabilityBar />
        <div className="mx-auto flex max-w-7xl flex-wrap items-center gap-2 px-3 pt-2 sm:flex-nowrap sm:px-4">
          <button onClick={() => setOpen(true)} aria-label="Abrir menu" aria-expanded={open} className="rounded-lg p-2 hover:bg-black/10"><Menu size={24} /></button>
          <Link to="/" aria-label="Profissionais da Quebrada, início"><Logo compact /></Link>
          <form onSubmit={search} role="search" className="order-last w-full sm:order-none sm:mx-4 sm:w-auto sm:flex-1">
            <label className="relative block">
              <span className="sr-only">Buscar profissional ou serviço</span>
              <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Do que você precisa? Ex.: eletricista, diarista, bolo de festa" className="h-11 w-full rounded-xl border-2 border-ink bg-white pl-4 pr-12 text-[15px] focus:outline-none" />
              <button className="absolute right-1 top-1 grid size-9 place-items-center rounded-lg bg-ink text-brand" aria-label="Buscar"><Search size={18} /></button>
            </label>
          </form>
          <div className="ml-auto flex items-center gap-1 sm:ml-0">
            {me?.profile && <span className="hidden md:inline"><AvailableButton /></span>}
            {token && <Link to="/mensagens" aria-label={`Mensagens${unread ? `, ${unread} novas` : ''}`} className="relative rounded-lg p-2 hover:bg-black/10"><MessagesSquare size={22} />{badge(unread)}</Link>}
            {token && <Link to="/meus-pedidos" aria-label="Meus pedidos" className="hidden rounded-lg p-2 hover:bg-black/10 sm:block"><ClipboardList size={22} /></Link>}
            <Link to={me?.profile ? '/painel' : token ? '/meus-pedidos' : '/entrar'} aria-label={me?.profile ? `Meu painel${leads ? `, ${leads} pedidos na área` : ''}` : token ? 'Minha conta' : 'Entrar'} className="relative rounded-lg p-2 hover:bg-black/10"><User size={22} />{me?.profile && badge(leads)}</Link>
            <Link to="/pedir" className="ml-1 inline-flex min-h-10 items-center gap-1 rounded-xl bg-ink px-3 text-sm font-bold text-brand hover:bg-neutral-800"><Send size={16} /> <span className="hidden sm:inline">Pedir orçamento</span><span className="sm:hidden">Pedir</span></Link>
          </div>
        </div>
        <nav aria-label="Seções" className="mx-auto flex max-w-7xl gap-1 overflow-x-auto px-3 sm:px-4">
          <NavLink to="/buscar" className={tab}>Encontrar profissionais</NavLink>
          <NavLink to="/por-cidade" className={tab}>Por estado ou cidade</NavLink>
          <a href={ECOSYSTEM.cursos.url} className="shrink-0 border-b-[3px] border-transparent px-3 py-2 text-sm font-bold hover:border-black/30">Cursos</a>
          <NavLink to="/mapa" className={tab}><span className="mr-1 inline-block size-2 rounded-full bg-[#16a34a] align-middle" aria-hidden />Mapa dos profissionais</NavLink>
          <NavLink to="/pedir" className={tab}>Pedir orçamento grátis</NavLink>
          <NavLink to="/servicos/reformas" className={tab}>Reformas</NavLink>
          <NavLink to="/servicos/servicos-domesticos" className={tab}>Casa</NavLink>
          <NavLink to="/servicos/beleza" className={tab}>Beleza</NavLink>
          <NavLink to="/servicos/eventos" className={tab}>Eventos</NavLink>
          <NavLink to="/servicos/aulas" className={tab}>Aulas</NavLink>
          <NavLink to="/como-funciona" className={tab}>Como funciona</NavLink>
          <NavLink to={me?.profile ? '/painel' : '/seja-profissional'} className={tab}>{me?.profile ? 'Meu painel' : 'Seja profissional'}</NavLink>
        </nav>
      </header>

      <Drawer open={open} onClose={close} logged={!!token} isPro={!!me?.profile} />
      <main id="conteudo"><Outlet /></main>

      <footer className="mt-16 bg-ink text-sm text-neutral-300">
        <div className="mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:grid-cols-2 lg:grid-cols-4">
          <div className="space-y-3"><span className="text-paper"><Logo /></span><p className="text-neutral-400">Pedreiro, diarista, mecânico, professora, fotógrafo, contador: profissionais de todas as áreas perto de você, com orçamento grátis, agenda e avaliações só de quem contratou.</p></div>
          <div>
            <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Contratar</h2>
            <ul className="space-y-2">
              <li><Link to="/pedir" className="hover:text-brand">Pedir orçamento grátis</Link></li>
              <li><Link to="/buscar" className="hover:text-brand">Encontrar profissionais</Link></li>
              <li><Link to="/mapa" className="hover:text-brand">Mapa: online agora</Link></li>
              <li><Link to="/por-cidade" className="hover:text-brand">Por estado ou cidade</Link></li>
              <li><a href={ECOSYSTEM.cursos.url} className="hover:text-brand">Cursos gratuitos</a></li>
              <li><Link to="/como-funciona" className="hover:text-brand">Como funciona</Link></li>
              <li><Link to="/seguranca" className="hover:text-brand">Contratar com segurança</Link></li>
            </ul>
          </div>
          <div>
            <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Trabalhar</h2>
            <ul className="space-y-2">
              <li><Link to="/seja-profissional" className="hover:text-brand">Seja profissional</Link></li>
              <li><Link to="/painel/pedidos" className="hover:text-brand">Pedidos na sua área</Link></li>
              <li><Link to="/regras" className="hover:text-brand">Regras</Link></li>
              <li><Link to="/privacidade" className="hover:text-brand">Privacidade</Link></li>
            </ul>
          </div>
          <div>
            <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Daquebrada</h2>
            <ul className="space-y-2">
              <li><a href={ECOSYSTEM.lojas.url} className="flex items-center gap-2 font-bold text-brand"><ShoppingBag size={16} /> {ECOSYSTEM.lojas.name}</a></li>
              <li><a href={ECOSYSTEM.onibus.url} className="flex items-center gap-2 hover:text-brand"><Bus size={16} /> {ECOSYSTEM.onibus.name}</a></li>
              <li><a href={ECOSYSTEM.radio.url} className="flex items-center gap-2 hover:text-brand"><Radio size={16} /> {ECOSYSTEM.radio.name}</a></li>
              <li><a href={ECOSYSTEM.noticias.url} className="flex items-center gap-2 hover:text-brand"><Newspaper size={16} /> {ECOSYSTEM.noticias.name}</a></li>
              <li><a href={ECOSYSTEM.imoveis.url} className="flex items-center gap-2 hover:text-brand"><Building2 size={16} /> {ECOSYSTEM.imoveis.name}</a></li>
              <li><a href={ECOSYSTEM.gambiras.url} className="flex items-center gap-2 hover:text-brand"><Repeat2 size={16} /> {ECOSYSTEM.gambiras.name}</a></li>
              <li><a href={ECOSYSTEM.carangos.url} className="flex items-center gap-2 hover:text-brand"><Car size={16} /> {ECOSYSTEM.carangos.name}</a></li>
              <li><a href={ECOSYSTEM.cultura.url} className="flex items-center gap-2 hover:text-brand"><Music size={16} /> {ECOSYSTEM.cultura.name}</a></li>
              <li><a href={ECOSYSTEM.cursos.url} className="flex items-center gap-2 hover:text-brand"><GraduationCap size={16} /> {ECOSYSTEM.cursos.name}</a></li>
              <li><a href={ECOSYSTEM.eventos.url} className="flex items-center gap-2 hover:text-brand"><PartyPopper size={16} /> {ECOSYSTEM.eventos.name}</a></li>
              <li><a href={ECOSYSTEM.politica.url} className="flex items-center gap-2 hover:text-brand"><Landmark size={16} /> {ECOSYSTEM.politica.name}</a></li>
              <li><a href={ECOSYSTEM.motorista.url} className="flex items-center gap-2 hover:text-brand"><CarTaxiFront size={16} /> {ECOSYSTEM.motorista.name}</a></li><li><a href={ECOSYSTEM.marceneiro.url} className="flex items-center gap-2 hover:text-brand"><Hammer size={16} /> {ECOSYSTEM.marceneiro.name}</a></li>
            </ul>
          </div>
        </div>
        <p className="border-t border-white/10 py-4 text-center text-xs text-neutral-500">© {new Date().getFullYear()} Profissionais da Quebrada · daquebrada.app.br · A Daquebrada conecta cliente e profissional; preço, prazo e pagamento são combinados direto entre vocês.</p>
      </footer>
      <Notices />
      <MessengerDock app="profissionais_site" mobileOffset="bottom-5" />
    </div>
  )
}
