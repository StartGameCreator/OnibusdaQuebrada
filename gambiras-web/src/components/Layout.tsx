import { useCallback, useEffect, useState, type FormEvent } from 'react'
import { Link, Outlet, useLocation, useNavigate, useSearchParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { Building2, Bus, Car, Heart, Menu, MessageCircle, Music, Newspaper, Plus, Radio, Search, ShoppingBag, User, Wrench, GraduationCap, PartyPopper, Landmark, CarTaxiFront, Hammer } from 'lucide-react'
import { api } from '@/services/api'
import { Logo } from './Logo'
import { Drawer } from './Drawer'
import { ECOSYSTEM } from '@/ecosystem'
import { useAuthStore } from '@/stores/authStore'
import { MessengerDock } from '@/messenger/MessengerDock'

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
  const me = useQuery({ queryKey: ['gprofile'], queryFn: () => api<{ data: unknown; meta: { unread_chats: number } }>('/gambiras/me/profile'), enabled: !!token, refetchInterval: 30_000 })
  const unread = me.data?.meta.unread_chats ?? 0
  const search = (e: FormEvent) => { e.preventDefault(); navigate(`/busca?q=${encodeURIComponent(q.trim())}`) }
  const chatPage = pathname.startsWith('/chat')

  return (
    <div className="min-h-dvh bg-mist text-ink">
      <a href="#conteudo" className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-[70] focus:rounded focus:bg-ink focus:px-3 focus:py-2 focus:text-paper">Pular para o conteúdo</a>
      <header className="sticky top-0 z-40 bg-brand shadow-sm">
        <div className="mx-auto flex max-w-7xl flex-wrap items-center gap-2 px-3 py-2 sm:flex-nowrap sm:px-4">
          <button onClick={() => setOpen(true)} aria-label="Abrir menu" aria-expanded={open} className="rounded-lg p-2 hover:bg-black/10"><Menu size={24} /></button>
          <Link to="/" aria-label="Gambiras da Quebrada, início"><Logo compact /></Link>
          <form onSubmit={search} role="search" className="order-last w-full sm:order-none sm:mx-4 sm:w-auto sm:flex-1">
            <label className="relative block">
              <span className="sr-only">Buscar</span>
              <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Busque um produto, serviço ou gambira" className="h-11 w-full rounded-xl border-2 border-ink bg-white pl-4 pr-12 text-[15px] focus:outline-none" />
              <button className="absolute right-1 top-1 grid size-9 place-items-center rounded-lg bg-ink text-brand" aria-label="Buscar"><Search size={18} /></button>
            </label>
          </form>
          <div className="ml-auto flex items-center gap-1 sm:ml-0">
            <Link to="/chat" aria-label={`Conversas${unread ? `, ${unread} novas` : ''}`} className="relative rounded-lg p-2 hover:bg-black/10"><MessageCircle size={22} />{unread > 0 && <span className="absolute right-0 top-0 grid min-w-5 place-items-center rounded-full bg-[#dc3c3d] px-1 text-[11px] font-bold text-white">{unread}</span>}</Link>
            <Link to="/favoritos" aria-label="Favoritos" className="hidden rounded-lg p-2 hover:bg-black/10 sm:block"><Heart size={22} /></Link>
            <Link to={token ? '/meus-anuncios' : '/entrar'} aria-label={token ? 'Meus anúncios' : 'Entrar'} className="rounded-lg p-2 hover:bg-black/10"><User size={22} /></Link>
            <Link to="/anunciar" className="ml-1 inline-flex min-h-10 items-center gap-1 rounded-xl bg-ink px-3 text-sm font-bold text-brand hover:bg-neutral-800"><Plus size={18} /> Anunciar</Link>
          </div>
        </div>
      </header>

      <Drawer open={open} onClose={close} logged={!!token} />
      <main id="conteudo"><Outlet /></main>

      {!chatPage && (
        <footer className="mt-16 bg-ink text-sm text-neutral-300">
          <div className="mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:grid-cols-2 lg:grid-cols-4">
            <div className="space-y-3"><span className="text-paper"><Logo /></span><p className="text-neutral-400">Classificados da quebrada: o que não serve mais pra você serve pra alguém aqui perto. Vende, troca ou doa.</p></div>
            <div>
              <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Gambiras</h2>
              <ul className="space-y-1.5"><li><Link to="/anunciar" className="hover:text-brand">Anunciar grátis</Link></li><li><Link to="/busca?deal=trade" className="hover:text-brand">Trocas</Link></li><li><Link to="/busca?deal=donation" className="hover:text-brand">Doações</Link></li><li><Link to="/seguranca" className="hover:text-brand">Negócio seguro</Link></li><li><Link to="/regras" className="hover:text-brand">O que pode anunciar</Link></li><li><Link to="/privacidade" className="hover:text-brand">Privacidade</Link></li></ul>
            </div>
            <div>
              <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Daquebrada</h2>
              <ul className="space-y-2">
                <li><a href={ECOSYSTEM.lojas.url} className="flex items-center gap-2 font-bold text-paper hover:text-brand"><ShoppingBag size={16} className="text-brand" /> {ECOSYSTEM.lojas.name} <span className="rounded bg-brand px-1 text-[10px] uppercase text-ink">{ECOSYSTEM.lojas.badge}</span></a></li>
                <li><a href={ECOSYSTEM.imoveis.url} className="flex items-center gap-2 hover:text-brand"><Building2 size={16} /> {ECOSYSTEM.imoveis.name}</a></li>
                <li><a href={ECOSYSTEM.carangos.url} className="flex items-center gap-2 hover:text-brand"><Car size={16} /> {ECOSYSTEM.carangos.name}</a></li>
                <li><a href={ECOSYSTEM.cultura.url} className="flex items-center gap-2 hover:text-brand"><Music size={16} /> {ECOSYSTEM.cultura.name}</a></li>
                <li><a href={ECOSYSTEM.profissionais.url} className="flex items-center gap-2 hover:text-brand"><Wrench size={16} /> {ECOSYSTEM.profissionais.name}</a></li>
                <li><a href={ECOSYSTEM.cursos.url} className="flex items-center gap-2 hover:text-brand"><GraduationCap size={16} /> {ECOSYSTEM.cursos.name}</a></li>
                <li><a href={ECOSYSTEM.eventos.url} className="flex items-center gap-2 hover:text-brand"><PartyPopper size={16} /> {ECOSYSTEM.eventos.name}</a></li>
                <li><a href={ECOSYSTEM.politica.url} className="flex items-center gap-2 hover:text-brand"><Landmark size={16} /> {ECOSYSTEM.politica.name}</a></li>
                <li><a href={ECOSYSTEM.motorista.url} className="flex items-center gap-2 hover:text-brand"><CarTaxiFront size={16} /> {ECOSYSTEM.motorista.name}</a></li><li><a href={ECOSYSTEM.marceneiro.url} className="flex items-center gap-2 hover:text-brand"><Hammer size={16} /> {ECOSYSTEM.marceneiro.name}</a></li>
                <li><a href={ECOSYSTEM.onibus.url} className="flex items-center gap-2 hover:text-brand"><Bus size={16} /> {ECOSYSTEM.onibus.name}</a></li>
                <li><a href={ECOSYSTEM.radio.url} className="flex items-center gap-2 hover:text-brand"><Radio size={16} /> {ECOSYSTEM.radio.name}</a></li>
                <li><a href={ECOSYSTEM.noticias.url} className="flex items-center gap-2 hover:text-brand"><Newspaper size={16} /> {ECOSYSTEM.noticias.name}</a></li>
              </ul>
            </div>
            <div>
              <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Carro, moto ou imóvel?</h2>
              <p className="text-neutral-400">Imóveis têm espaço próprio no <a href={ECOSYSTEM.imoveis.url} className="underline">Imóveis da Quebrada</a>. Veículos vão no <a href={ECOSYSTEM.carangos.url} className="underline">Carangos da Quebrada</a>; aqui só peças e acessórios.</p>
            </div>
          </div>
          <p className="border-t border-white/10 py-4 text-center text-xs text-neutral-500">© {new Date().getFullYear()} Gambiras da Quebrada · daquebrada.app.br</p>
        </footer>
      )}
      <MessengerDock app="gambiras_site" mobileOffset="bottom-5" />
    </div>
  )
}
