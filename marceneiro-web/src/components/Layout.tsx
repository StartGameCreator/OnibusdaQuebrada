import { ConsentBanner } from './Consent'
import { TourHost } from '@/tour/Tour'
import { CallManager } from './Calls'
import { useCallback, useEffect, useState } from 'react'
import { Link, NavLink, Outlet, useLocation } from 'react-router'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '@/services/api'
import { Bell, Menu, MessageSquare, Moon, Sun, User, X } from 'lucide-react'
import { Logo } from './Logo'
import { Drawer } from './Drawer'
import { EcosystemGrid } from './EcosystemGrid'
import { useAuthStore } from '@/stores/authStore'
import { MessengerDock } from '@/messenger/MessengerDock'
import { useMe, useTheme, useUser } from '@/lib'
import { useMcEvents } from '@/services/mcEvents'

type Notice = { title: string; body: string; to: string }

export function Layout() {
  const [open, setOpen] = useState(false)
  const close = useCallback(() => setOpen(false), [])
  const { pathname } = useLocation()
  const qc = useQueryClient()
  const token = useAuthStore((s) => s.token)
  const user = useUser()
  const me = useMe().data?.data
  const [dark, toggle] = useTheme()
  const [n, setN] = useState<Notice | null>(null)
  const inbox = useQuery({ queryKey: ['mcq-inbox', 'count'], queryFn: () => api<{ data: { unread: number } }>('/marceneiro/avisos?unread=1'), enabled: !!token, refetchInterval: 120_000 })
  useEffect(() => { setOpen(false); window.scrollTo(0, 0) }, [pathname])

  // Avisos em tempo real (Reverb): pedido novo, mensagem, visita
  useMcEvents(user?.id, (name, e) => {
    void qc.invalidateQueries({ queryKey: ['mcq-me'] })
    const w = Number(e.workshop_id ?? 0)
    const qr = e.quote_request as { title?: string } | undefined
    const msg = e.message as { side?: string; body?: string } | undefined
    if (name === 'mc.lead') { void qc.invalidateQueries({ queryKey: ['mcq-panel'] }); setN({ title: 'Novo pedido de orçamento', body: qr?.title ?? '', to: `/painel/${w}/pedidos` }) }
    if (name === 'mc.lead_status') void qc.invalidateQueries({ queryKey: ['mcq-requests'] })
    if (name === 'mc.message') {
      void qc.invalidateQueries({ queryKey: ['mcq-chat'] })
      const to = msg?.side === 'customer' ? `/painel/${w}/conversas/${e.conversation_id}` : `/conversas/${e.conversation_id}`
      if (!pathname.endsWith(`/conversas/${e.conversation_id}`)) setN({ title: 'Nova mensagem', body: msg?.body ?? '', to })
    }
    if (name === 'mc.visit') {
      void qc.invalidateQueries({ queryKey: ['mcq-visits'] })
      const label: Record<string, string> = { requested: 'Novo pedido de visita técnica', confirmed: 'Sua visita técnica foi confirmada', done: 'Visita marcada como realizada', cancelled: 'Uma visita técnica foi cancelada' }
      setN({ title: label[String(e.status)] ?? 'Visita técnica', body: 'Confira a agenda.', to: w ? `/painel/${w}/agenda` : '/meus-pedidos' })
    }
    if (name === 'mc.quote') setN({ title: 'Você recebeu um orçamento', body: 'Confira os valores e o prazo.', to: `/orcamentos/${e.quote_id}` })
    if (name === 'mc.quote_rejected') setN({ title: 'Orçamento recusado pelo cliente', body: 'Veja o motivo no projeto.', to: `/painel/${w}/vendas` })
    if (name === 'mc.order') {
      void qc.invalidateQueries({ queryKey: ['mcq-sales'] })
      void qc.invalidateQueries({ queryKey: ['mcq-order'] })
      setN(w ? { title: 'Novo pedido', body: 'Um cliente aceitou o orçamento.', to: `/painel/${w}/vendas` } : { title: 'Seu pedido foi atualizado', body: String(e.status_label ?? ''), to: `/minhas-compras/${e.order_id}` })
    }
    if (name === 'mc.notice') { void qc.invalidateQueries({ queryKey: ['mcq-inbox'] }); setN({ title: String(e.title ?? 'Novo aviso'), body: '', to: String(e.link ?? '/avisos') }) }
    if (name === 'mc.workshop_status') { void qc.invalidateQueries({ queryKey: ['mcq-panel'] }); setN({ title: e.status === 'active' ? 'Sua vitrine foi publicada!' : 'Atualização na sua vitrine', body: String(e.note ?? ''), to: `/painel/${w}` }) }
  })
  useEffect(() => { if (!n) return; const t = setTimeout(() => setN(null), 12_000); return () => clearTimeout(t) }, [n])

  const tab = ({ isActive }: { isActive: boolean }) => `shrink-0 border-b-[3px] px-3 py-2 text-sm font-bold ${isActive ? 'border-ink' : 'border-transparent hover:border-black/30'}`
  const firstPanel = me?.workshops[0]

  return (
    <div className="min-h-dvh">
      <a href="#conteudo" className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-[70] focus:rounded focus:bg-ink focus:px-3 focus:py-2 focus:text-paper">Pular para o conteúdo</a>
      <header className="sticky top-0 z-40 bg-brand text-ink shadow-sm">
        <div className="mx-auto flex max-w-7xl items-center gap-2 px-3 py-2 sm:px-4">
          <button data-tour="header-menu" onClick={() => setOpen(true)} aria-label="Abrir menu" aria-expanded={open} className="rounded-lg p-2 hover:bg-black/10"><Menu size={24} /></button>
          <Link to="/" aria-label="Marceneiros da Quebrada, início"><Logo compact /></Link>
          <nav aria-label="Seções" className="ml-4 hidden gap-1 lg:flex">
            <NavLink to="/busca" className={tab}>Encontrar marceneiro</NavLink>
            <NavLink data-tour="nav-prontos" to="/projetos-prontos" className={tab}>Projetos prontos</NavLink>
            <NavLink to={firstPanel ? `/painel/${firstPanel.id}` : '/seja-profissional'} className={tab}>{firstPanel ? 'Minha marcenaria' : 'Seja profissional'}</NavLink>
            <NavLink to="/como-funciona" className={tab}>Como funciona</NavLink>
          </nav>
          <div className="ml-auto flex items-center gap-1">
            <button onClick={toggle} aria-label={dark ? 'Usar tema claro' : 'Usar tema escuro'} className="rounded-lg p-2 hover:bg-black/10">{dark ? <Sun size={20} /> : <Moon size={20} />}</button>
            {token && <Link data-tour="header-chat" to="/conversas" aria-label={`Conversas${me?.unread ? `, ${me.unread} não lidas` : ''}`} className="relative rounded-lg p-2 hover:bg-black/10"><MessageSquare size={21} />
              {!!me?.unread && <span className="absolute right-0.5 top-0.5 grid min-w-4 place-items-center rounded-full bg-ink px-1 text-[10px] font-black text-brand">{me.unread}</span>}</Link>}
            {token && <Link to="/avisos" aria-label={`Avisos${inbox.data?.data.unread ? `, ${inbox.data.data.unread} novos` : ''}`} className="relative rounded-lg p-2 hover:bg-black/10"><Bell size={21} />
              {!!inbox.data?.data.unread && <span className="absolute right-0.5 top-0.5 grid min-w-4 place-items-center rounded-full bg-ink px-1 text-[10px] font-black text-brand">{inbox.data.data.unread}</span>}</Link>}
            <Link data-tour="header-account" to={token ? '/meus-pedidos' : '/entrar'} aria-label={token ? 'Meus pedidos' : 'Entrar'} className="rounded-lg p-2 hover:bg-black/10"><User size={22} /></Link>
          </div>
        </div>
      </header>

      <Drawer open={open} onClose={close} logged={!!token} workshops={me?.workshops ?? []} />
      <main id="conteudo"><Outlet /></main>
      <ConsentBanner />
      <CallManager />
      <TourHost />

      <footer className="mt-16 bg-ink text-sm text-neutral-300">
        <div className="woodgrain h-2" aria-hidden />
        <div className="mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:grid-cols-2 lg:grid-cols-[1.3fr_0.8fr_0.8fr_1.4fr]">
          <div className="space-y-3"><span className="text-paper"><Logo /></span><p className="text-neutral-400">Marketplace de marcenaria: encontre marceneiros, projetistas e montadores da sua região, veja portfólios reais e peça orçamento.</p></div>
          <div>
            <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Clientes</h2>
            <ul className="space-y-2"><li><Link to="/busca" className="hover:text-brand">Encontrar marceneiro</Link></li><li><Link to="/projetos-prontos" className="hover:text-brand">Projetos prontos</Link></li><li><Link to="/meus-pedidos" className="hover:text-brand">Meus pedidos</Link></li><li><Link to="/como-funciona" className="hover:text-brand">Como funciona</Link></li></ul>
          </div>
          <div>
            <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Profissionais</h2>
            <ul className="space-y-2"><li><Link to="/seja-profissional" className="hover:text-brand">Criar minha vitrine</Link></li><li><Link to="/fornecedor" className="hover:text-brand">Sou fornecedor</Link></li><li><Link to="/em-breve" className="hover:text-brand">O que vem por aí</Link></li><li><Link to="/privacidade" className="hover:text-brand">Privacidade (LGPD)</Link></li></ul>
          </div>
          <div className="max-w-sm">
            <h2 className="mb-3 text-xs font-extrabold uppercase tracking-widest text-brand">Daquebrada</h2>
            <EcosystemGrid current="marceneiro" />
          </div>
        </div>
        <p className="border-t border-white/10 py-4 text-center text-xs text-neutral-500">© {new Date().getFullYear()} Marceneiros da Quebrada · daquebrada.app.br · A Daquebrada aproxima clientes e profissionais; o contrato do serviço é entre vocês.</p>
      </footer>
      {n && (
        <div role="status" className="fixed inset-x-0 top-20 z-[45] flex justify-center px-3">
          <div className="flex max-w-md items-start gap-3 rounded-2xl bg-ink p-4 text-paper shadow-2xl">
            <Bell className="mt-0.5 shrink-0 text-brand" size={18} />
            <div className="min-w-0 text-sm"><p className="font-black">{n.title}</p><p className="line-clamp-2">{n.body}</p><Link to={n.to} onClick={() => setN(null)} className="font-bold text-brand underline">Ver agora</Link></div>
            <button onClick={() => setN(null)} aria-label="Fechar aviso" className="rounded p-1 hover:bg-white/10"><X size={16} /></button>
          </div>
        </div>
      )}
      <MessengerDock app="marceneiro_site" mobileOffset="bottom-5" />
    </div>
  )
}
