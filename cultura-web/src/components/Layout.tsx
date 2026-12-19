import { useCallback, useEffect, useState, type FormEvent } from 'react'
import { Link, NavLink, Outlet, useLocation, useNavigate, useSearchParams } from 'react-router'
import { useQueryClient } from '@tanstack/react-query'
import { Bell, Building2, Bus, Car, Menu, Newspaper, Radio, Repeat2, Search, ShoppingBag, User, Wrench, X, GraduationCap, PartyPopper, Landmark, CarTaxiFront, Hammer } from 'lucide-react'
import { Logo } from './Logo'
import { Drawer } from './Drawer'
import { ECOSYSTEM } from '@/ecosystem'
import { useAuthStore } from '@/stores/authStore'
import { useMe } from '@/lib'
import { MessengerDock } from '@/messenger/MessengerDock'
import { getEcho } from '@/services/realtime'

const NOTICE: Record<string, (p: Record<string, unknown>) => [string, string]> = {
  'cultura.booking': () => ['Novo pedido de show', '/painel/orcamentos'],
  'cultura.booking_reply': (p) => [`${p.name} respondeu seu pedido`, '/meus-pedidos'],
  'cultura.comment': (p) => ['Comentaram na sua publicação', `/post/${p.post_id}`],
  'cultura.follow': () => ['Você tem um novo seguidor', '/painel'],
  'cultura.post': (p) => [`${p.name} publicou`, `/post/${p.post_id}`],
  'cultura.group_request': (p) => [`Pedido para entrar em ${p.name}`, '/grupos'],
  'cultura.group_approved': (p) => [`Você entrou em ${p.name}`, '/grupos'],
  'cultura.show_changed': (p) => [`Mudança no show: ${p.title}`, '/agenda'],
  'cultura.show_cancelled': (p) => [`Show cancelado: ${p.title}`, '/agenda'],
  'cultura.project_note': (p) => [`Mensagem da assessoria: ${p.title}`, `/projetos/${p.project_id}`],
  'cultura.advisory_updated': (p) => ['Seu projeto avançou na assessoria', `/projetos/${p.project_id}`],
}

/** Avisos em tempo real da rede (pedido de show, comentário, assessoria…). Sem Reverb, os painéis mostram ao abrir. */
function Notices() {
  const me = useAuthStore((s) => s.me)
  const qc = useQueryClient()
  const [n, setN] = useState<[string, string] | null>(null)
  useEffect(() => {
    const echo = getEcho()
    if (!echo || !me) return
    const ch = echo.private(`user.${me.id}`)
    for (const [name, fn] of Object.entries(NOTICE)) ch.listen(`.${name}`, (p: Record<string, unknown>) => { setN(fn(p)); void qc.invalidateQueries({ queryKey: ['cme'] }) })
    return () => { for (const name of Object.keys(NOTICE)) ch.stopListening(`.${name}`) }
  }, [me, qc])
  if (!n) return null
  return (
    <div role="status" className="fixed inset-x-0 top-24 z-[45] flex justify-center px-3">
      <div className="flex max-w-md items-center gap-3 rounded-2xl bg-ink p-3 pl-4 text-paper shadow-2xl">
        <Bell size={18} className="shrink-0 text-brand" /><Link to={n[1]} onClick={() => setN(null)} className="text-sm font-bold underline">{n[0]}</Link>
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
  const search = (e: FormEvent) => { e.preventDefault(); navigate(`/artistas?q=${encodeURIComponent(q.trim())}`) }
  const tab = ({ isActive }: { isActive: boolean }) => `shrink-0 border-b-[3px] px-3 py-2 text-sm font-bold ${isActive ? 'border-ink' : 'border-transparent hover:border-black/30'}`
  const pending = me?.counts.new_bookings ?? 0

  return (
    <div className="min-h-dvh bg-mist text-ink">
      <a href="#conteudo" className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-[70] focus:rounded focus:bg-ink focus:px-3 focus:py-2 focus:text-paper">Pular para o conteúdo</a>
      <header className="sticky top-0 z-40 bg-brand shadow-sm">
        <div className="mx-auto flex max-w-7xl flex-wrap items-center gap-2 px-3 pt-2 sm:flex-nowrap sm:px-4">
          <button onClick={() => setOpen(true)} aria-label="Abrir menu" aria-expanded={open} className="rounded-lg p-2 hover:bg-black/10"><Menu size={24} /></button>
          <Link to="/" aria-label="Cultura da Quebrada, início"><Logo compact /></Link>
          <form onSubmit={search} role="search" className="order-last w-full sm:order-none sm:mx-4 sm:w-auto sm:flex-1">
            <label className="relative block">
              <span className="sr-only">Buscar artistas</span>
              <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Ache banda, músico, artesão, artista…" className="h-11 w-full rounded-xl border-2 border-ink bg-white pl-4 pr-12 text-[15px] focus:outline-none" />
              <button className="absolute right-1 top-1 grid size-9 place-items-center rounded-lg bg-ink text-brand" aria-label="Buscar"><Search size={18} /></button>
            </label>
          </form>
          <div className="ml-auto flex items-center gap-1 sm:ml-0">
            <Link to={token ? '/painel' : '/entrar'} aria-label={token ? `Meu painel${pending ? `, ${pending} pedidos novos` : ''}` : 'Entrar'} className="relative rounded-lg p-2 hover:bg-black/10"><User size={22} />{pending > 0 && <span className="absolute right-0 top-0 grid min-w-5 place-items-center rounded-full bg-[#FF2E88] px-1 text-[11px] font-bold text-white">{pending}</span>}</Link>
            <Link to={me?.profile ? me.profile.url_path : '/painel'} className="ml-1 inline-flex min-h-10 items-center gap-1 rounded-xl bg-ink px-3 text-sm font-bold text-brand hover:bg-neutral-800">{me?.profile ? 'Meu perfil' : 'Criar perfil'}</Link>
          </div>
        </div>
        <nav aria-label="Seções" className="mx-auto flex max-w-7xl gap-1 overflow-x-auto px-3 sm:px-4">
          <NavLink to="/" end className={tab}>Início</NavLink>
          <NavLink to="/feed" className={tab}>Feed</NavLink>
          <NavLink to="/artistas" className={tab}>Artistas</NavLink>
          <NavLink to="/artistas?hire=1" className={tab}>Contratar show</NavLink>
          <NavLink to="/agenda" className={tab}>Agenda</NavLink>
          <NavLink to="/noticias" className={tab}>Notícias</NavLink>
          <NavLink to="/grupos" className={tab}>Grupos</NavLink>
          <NavLink to="/incentivo" className={tab}>Incentivo à cultura</NavLink>
        </nav>
      </header>

      <Drawer open={open} onClose={close} logged={!!token} />
      <main id="conteudo"><Outlet /></main>

      <footer className="mt-16 bg-ink text-sm text-neutral-300">
        <div className="mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:grid-cols-2 lg:grid-cols-4">
          <div className="space-y-3"><span className="text-paper"><Logo /></span><p className="text-neutral-400">A rede da cultura independente do DF e Entorno: quem faz música, arte, artesanato, dança e poesia na quebrada, num lugar só.</p></div>
          <div>
            <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Cultura</h2>
            <ul className="space-y-1.5"><li><Link to="/painel" className="hover:text-brand">Criar meu perfil</Link></li><li><Link to="/artistas?hire=1" className="hover:text-brand">Contratar show</Link></li><li><Link to="/agenda" className="hover:text-brand">Agenda de shows</Link></li><li><Link to="/noticias" className="hover:text-brand">Notícias da cultura</Link></li><li><Link to="/grupos" className="hover:text-brand">Grupos</Link></li><li><Link to="/incentivo" className="hover:text-brand">Incentivo à cultura e assessoria</Link></li><li><Link to="/regras" className="hover:text-brand">Regras da rede</Link></li><li><Link to="/privacidade" className="hover:text-brand">Privacidade</Link></li></ul>
          </div>
          <div>
            <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Daquebrada</h2>
            <ul className="space-y-2">
              <li><a href={ECOSYSTEM.lojas.url} className="flex items-center gap-2 font-bold text-paper hover:text-brand"><ShoppingBag size={16} className="text-brand" /> {ECOSYSTEM.lojas.name} <span className="rounded bg-brand px-1 text-[10px] uppercase text-ink">{ECOSYSTEM.lojas.badge}</span></a></li>
              <li><a href={ECOSYSTEM.radio.url} className="flex items-center gap-2 hover:text-brand"><Radio size={16} /> {ECOSYSTEM.radio.name}</a></li>
              <li><a href={ECOSYSTEM.noticias.url} className="flex items-center gap-2 hover:text-brand"><Newspaper size={16} /> {ECOSYSTEM.noticias.name}</a></li>
              <li><a href={ECOSYSTEM.gambiras.url} className="flex items-center gap-2 hover:text-brand"><Repeat2 size={16} /> {ECOSYSTEM.gambiras.name}</a></li>
              <li><a href={ECOSYSTEM.carangos.url} className="flex items-center gap-2 hover:text-brand"><Car size={16} /> {ECOSYSTEM.carangos.name}</a></li>
              <li><a href={ECOSYSTEM.profissionais.url} className="flex items-center gap-2 hover:text-brand"><Wrench size={16} /> {ECOSYSTEM.profissionais.name}</a></li>
              <li><a href={ECOSYSTEM.cursos.url} className="flex items-center gap-2 hover:text-brand"><GraduationCap size={16} /> {ECOSYSTEM.cursos.name}</a></li>
              <li><a href={ECOSYSTEM.eventos.url} className="flex items-center gap-2 hover:text-brand"><PartyPopper size={16} /> {ECOSYSTEM.eventos.name}</a></li>
              <li><a href={ECOSYSTEM.politica.url} className="flex items-center gap-2 hover:text-brand"><Landmark size={16} /> {ECOSYSTEM.politica.name}</a></li>
              <li><a href={ECOSYSTEM.motorista.url} className="flex items-center gap-2 hover:text-brand"><CarTaxiFront size={16} /> {ECOSYSTEM.motorista.name}</a></li><li><a href={ECOSYSTEM.marceneiro.url} className="flex items-center gap-2 hover:text-brand"><Hammer size={16} /> {ECOSYSTEM.marceneiro.name}</a></li>
              <li><a href={ECOSYSTEM.imoveis.url} className="flex items-center gap-2 hover:text-brand"><Building2 size={16} /> {ECOSYSTEM.imoveis.name}</a></li>
              <li><a href={ECOSYSTEM.onibus.url} className="flex items-center gap-2 hover:text-brand"><Bus size={16} /> {ECOSYSTEM.onibus.name}</a></li>
            </ul>
          </div>
          <div>
            <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Vende seu artesanato?</h2>
            <p className="text-neutral-400">A vitrine fica aqui; a venda pode ser no <a href={ECOSYSTEM.lojas.url} className="underline">{ECOSYSTEM.lojas.name}</a>, o marketplace oficial da Daquebrada.</p>
          </div>
        </div>
        <p className="border-t border-white/10 py-4 text-center text-xs text-neutral-500">© {new Date().getFullYear()} Cultura da Quebrada · daquebrada.app.br · Cachês são informados pelos próprios artistas.</p>
      </footer>
      <Notices />
      <MessengerDock app="cultura_site" mobileOffset="bottom-5" />
    </div>
  )
}
