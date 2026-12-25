import { useCallback, useEffect, useState } from 'react'
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router'
import { useQueryClient } from '@tanstack/react-query'
import { Bell, Menu, User, X } from 'lucide-react'
import { Logo } from './Logo'
import { Drawer } from './Drawer'
import { EcosystemGrid } from './EcosystemGrid'
import { useAuthStore } from '@/stores/authStore'
import { MessengerDock } from '@/messenger/MessengerDock'
import { useDriver, useUser } from '@/lib'
import { useRideEvents } from '@/services/rideEvents'

type Notice = { title: string; body: string; to: string }

/** Telas cheias (mapa): sem rodapé e sem o Messenger por cima. */
const FULL = ['/', '/painel']

export function Layout() {
  const [open, setOpen] = useState(false)
  const close = useCallback(() => setOpen(false), [])
  const { pathname } = useLocation()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const token = useAuthStore((s) => s.token)
  const user = useUser()
  const driver = useDriver().data?.data
  const [n, setN] = useState<Notice | null>(null)
  const full = FULL.includes(pathname)
  useEffect(() => { setOpen(false); if (!full) window.scrollTo(0, 0) }, [pathname]) // eslint-disable-line react-hooks/exhaustive-deps

  // Avisos que valem em qualquer tela (as telas de corrida tratam os detalhes)
  useRideEvents(user?.id, (name, e) => {
    void qc.invalidateQueries({ queryKey: ['mdq-current'] })
    void qc.invalidateQueries({ queryKey: ['mdq-driver'] })
    if (name === 'ride.requested' && pathname !== '/painel') { setN({ title: 'Nova corrida para você!', body: 'Você tem poucos segundos para aceitar.', to: '/painel' }); navigate('/painel') }
    if (name === 'ride.driver_status') setN({ title: e.status === 'approved' ? 'Cadastro aprovado!' : 'Atualização no seu cadastro', body: e.status === 'approved' ? 'Você já pode ficar disponível.' : String(e.note ?? ''), to: '/painel/cadastro' })
    if (name === 'ride.coupons') setN({ title: 'Você ganhou cupom de loja da quebrada', body: 'Veja em Meus cupons.', to: '/cupons' })
  })
  useEffect(() => { if (!n) return; const t = setTimeout(() => setN(null), 12_000); return () => clearTimeout(t) }, [n])

  const tab = ({ isActive }: { isActive: boolean }) => `shrink-0 border-b-[3px] px-3 py-2 text-sm font-bold ${isActive ? 'border-ink' : 'border-transparent hover:border-black/30'}`

  return (
    <div className="min-h-dvh bg-mist text-ink">
      <a href="#conteudo" className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-[70] focus:rounded focus:bg-ink focus:px-3 focus:py-2 focus:text-paper">Pular para o conteúdo</a>
      <header className="sticky top-0 z-40 bg-brand shadow-sm">
        <div className="mx-auto flex max-w-7xl items-center gap-2 px-3 py-2 sm:px-4">
          <button onClick={() => setOpen(true)} aria-label="Abrir menu" aria-expanded={open} className="rounded-lg p-2 hover:bg-black/10"><Menu size={24} /></button>
          <Link to="/" aria-label="Motorista da Quebrada, início"><Logo compact /></Link>
          <nav aria-label="Seções" className="ml-4 hidden gap-1 md:flex">
            <NavLink to="/" end className={tab}>Pedir corrida</NavLink>
            <NavLink to="/promocoes" className={tab}>Promoções</NavLink>
            <NavLink to={driver ? '/painel' : '/seja-motorista'} className={tab}>{driver ? 'Dirigir' : 'Seja motorista'}</NavLink>
            <NavLink to="/como-funciona" className={tab}>Como funciona</NavLink>
          </nav>
          <div className="ml-auto flex items-center gap-1">
            {driver && <Link to="/painel" className={`hidden items-center gap-1.5 rounded-full px-3 py-1.5 text-sm font-bold sm:inline-flex ${driver.is_online ? 'bg-ink text-brand' : 'bg-black/10'}`}>
              <span className={`size-2 rounded-full ${driver.is_online ? 'bg-[#22c55e]' : 'bg-neutral-500'}`} aria-hidden />{driver.is_online ? 'Disponível' : 'Indisponível'}
            </Link>}
            <Link to={token ? '/minhas-corridas' : '/entrar'} aria-label={token ? 'Minhas corridas' : 'Entrar'} className="rounded-lg p-2 hover:bg-black/10"><User size={22} /></Link>
          </div>
        </div>
      </header>

      <Drawer open={open} onClose={close} logged={!!token} isDriver={!!driver} />
      <main id="conteudo"><Outlet /></main>

      {!full && (
        <footer className="mt-16 bg-ink text-sm text-neutral-300">
          <div className="mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:grid-cols-2 lg:grid-cols-[1.3fr_0.8fr_0.8fr_1.4fr]">
            <div className="space-y-3"><span className="text-paper"><Logo /></span><p className="text-neutral-400">Carro, moto, entregas e fretes com motoristas da sua região. Você escolhe o motorista vendo o preço de cada um e paga direto a ele.</p></div>
            <div>
              <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Passageiro</h2>
              <ul className="space-y-2"><li><Link to="/" className="hover:text-brand">Pedir corrida</Link></li><li><Link to="/promocoes" className="hover:text-brand">Promoções das lojas</Link></li><li><Link to="/como-funciona" className="hover:text-brand">Como funciona</Link></li><li><Link to="/seguranca" className="hover:text-brand">Segurança</Link></li></ul>
            </div>
            <div>
              <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Motorista</h2>
              <ul className="space-y-2"><li><Link to="/seja-motorista" className="hover:text-brand">Seja motorista</Link></li><li><Link to="/painel" className="hover:text-brand">Painel do motorista</Link></li><li><Link to="/privacidade" className="hover:text-brand">Privacidade</Link></li></ul>
            </div>
            <div className="max-w-sm">
              <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Daquebrada</h2>
              <EcosystemGrid current="motorista" />
            </div>
          </div>
          <p className="border-t border-white/10 py-4 text-center text-xs text-neutral-500">© {new Date().getFullYear()} Motorista da Quebrada · daquebrada.app.br · A Daquebrada conecta passageiro e motorista; o pagamento é feito direto ao motorista.</p>
        </footer>
      )}
      {n && (
        <div role="status" className="fixed inset-x-0 top-20 z-[45] flex justify-center px-3">
          <div className="flex max-w-md items-start gap-3 rounded-2xl bg-ink p-4 text-paper shadow-2xl">
            <Bell className="mt-0.5 shrink-0 text-brand" size={18} />
            <div className="min-w-0 text-sm"><p className="font-black">{n.title}</p><p className="line-clamp-2">{n.body}</p><Link to={n.to} onClick={() => setN(null)} className="font-bold text-brand underline">Ver agora</Link></div>
            <button onClick={() => setN(null)} aria-label="Fechar aviso" className="rounded p-1 hover:bg-white/10"><X size={16} /></button>
          </div>
        </div>
      )}
      {!full && <MessengerDock app="motorista_site" mobileOffset="bottom-5" />}
    </div>
  )
}
