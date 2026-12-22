import { NavLink, Outlet } from 'react-router'
import { Building2, BusFront, CalendarClock, CreditCard, ExternalLink, FileText, FileUp, Headphones, HeartPulse, Image as ImageIcon, KeyRound, ChartNoAxesCombined, LayoutDashboard, MapPin, MapPinned, Megaphone, MessagesSquare, Newspaper, Radar, Radio, Route, Rss, ShieldAlert, ShoppingBag, TriangleAlert, Video, Wrench, GraduationCap, PartyPopper, CarTaxiFront, Hammer, Scissors } from 'lucide-react'
import { ECOSYSTEM } from '@/ecosystem'
import { MessengerDock } from '@/modules/messenger/MessengerDock'
import { useRadioStore } from '@/modules/radio/radioStore'
import { Logo } from '@/components/Logo'
import { hasRole, useAuthStore } from '@/stores/authStore'
import { MeetingBanner } from '@/modules/admin/MeetingsPage'

const items = [
  { to: '/admin', label: 'Painel', icon: LayoutDashboard, end: true },
  { to: '/admin/saude', label: 'Saúde do Sistema', icon: HeartPulse, superOnly: true },
  { to: '/admin/logo', label: 'Logo do site', icon: ImageIcon, superOnly: true },
  { to: '/admin/google', label: 'Chaves do Google', icon: KeyRound, superOnly: true },
  { to: '/admin/marketing', label: 'Integrações de marketing', icon: ChartNoAxesCombined, superOnly: true },
  { to: '/admin/operacao', label: 'Central de operação', icon: Radar },
  { to: '/admin/empresas', label: 'Empresas', icon: Building2 },
  { to: '/admin/veiculos', label: 'Veículos', icon: BusFront },
  { to: '/admin/linhas', label: 'Linhas', icon: Route },
  { to: '/admin/pontos', label: 'Terminais e pontos', icon: MapPin },
  { to: '/admin/horarios', label: 'Horários e feriados', icon: CalendarClock },
  { to: '/admin/importacoes', label: 'Importar GTFS', icon: FileUp },
  { to: '/admin/ocorrencias', label: 'Ocorrências', icon: TriangleAlert },
  { to: '/admin/radio', label: 'Rádio web', icon: Radio, end: true },
  { to: '/admin/radio/motor', label: 'Rádio: AzuraCast e salas', icon: Radio },
  { to: '/admin/radio/servicos', label: 'Rádio: relatórios e serviços', icon: Radio },
  { to: '/admin/radio/audiencia', label: 'Rádio: audiência', icon: Headphones },
  { to: '/admin/noticias', label: 'Notícias: redação', icon: Newspaper },
  { to: '/admin/reunioes', label: 'Reuniões (Google Meet)', icon: Video },
  { to: '/admin/rede', label: 'Rede de profissionais', icon: MessagesSquare },
  { to: '/admin/moderacao', label: 'Moderação da rede', icon: ShieldAlert },
  { to: '/admin/messenger', label: 'Messenger: denúncias', icon: ShieldAlert },
  { to: '/admin/imoveis', label: 'Imóveis: moderação', icon: Building2 },
  { to: '/admin/gambiras', label: 'Gambiras: moderação', icon: ShieldAlert },
  { to: '/admin/carangos', label: 'Carangos: moderação', icon: ShieldAlert },
  { to: '/admin/cultura', label: 'Cultura: moderação', icon: ShieldAlert, end: true },
  { to: '/admin/cultura/assessoria', label: 'Cultura: assessoria', icon: FileText },
  { to: '/admin/cultura/mapa', label: 'Cultura: mapa dos agentes', icon: MapPinned },
  { to: '/admin/cultura/noticias', label: 'Cultura: notícias (RSS)', icon: Rss },
  { to: '/admin/profissionais', label: 'Profissionais: moderação', icon: ShieldAlert, end: true },
  { to: '/admin/profissionais/online', label: 'Profissionais: online agora (mapa)', icon: MapPinned },
  { to: '/admin/cursos', label: 'Cursos (vídeos e aulas)', icon: GraduationCap },
  { to: '/admin/eventos', label: 'Eventos (coberturas e agenda)', icon: PartyPopper },
  { to: '/admin/motorista', label: 'Motorista: motoristas, radar e promoções', icon: CarTaxiFront },
  { to: '/admin/marcenaria', label: 'Marceneiros: vitrines e regras', icon: Hammer },
  { to: '/admin/barbeiros', label: 'Barbeiros: barbearias, feed e loja', icon: Scissors },
  { to: '/admin/profissionais/cobranca', label: 'Profissionais: planos e cobrança', icon: CreditCard },
  { to: '/admin/profissionais/areas', label: 'Profissionais: áreas e serviços', icon: Wrench },
  { to: '/admin/comercial', label: 'Comercial e anúncios', icon: Megaphone },
  { to: '/admin/marketplace', label: 'Lojas da Quebrada', icon: ShoppingBag },
]

export function AdminLayout() {
  const me = useAuthStore((s) => s.me)
  const playing = useRadioStore((s) => s.playing)
  const newsroom = hasRole(me, 'news_editor', 'news_reporter', 'super_admin')
  return (
    <div className="min-h-dvh md:grid md:grid-cols-[240px_1fr]">
      <aside className="border-b border-black/5 bg-white/80 p-4 backdrop-blur-md dark:border-white/10 dark:bg-neutral-900/80 md:min-h-dvh md:border-b-0 md:border-r">
        <NavLink to="/" className="mb-4 block">
          <Logo compact />
        </NavLink>
        <nav aria-label="Administração" className="flex gap-1 overflow-x-auto md:flex-col">
          {items.filter((i) => !('superOnly' in i) || hasRole(me, 'super_admin')).map(({ to, label, icon: Icon, end }) => (
            <NavLink
              key={to}
              to={to}
              end={end}
              className={({ isActive }) =>
                `flex min-h-11 shrink-0 items-center gap-2 rounded-xl px-3 text-sm font-medium ${
                  isActive ? 'bg-brand text-ink' : 'hover:bg-black/5 dark:hover:bg-white/10'
                }`
              }
            >
              <Icon size={18} /> {label}
            </NavLink>
          ))}
        </nav>
        <nav aria-label="Ecossistema Daquebrada" className="mt-6 hidden border-t border-black/5 pt-4 md:block dark:border-white/10">
          <p className="px-3 pb-1 text-[11px] font-bold uppercase tracking-widest text-neutral-500">Ecossistema</p>
          <a href={ECOSYSTEM.lojas.url} target="_blank" rel="noopener" className="flex min-h-11 items-center gap-2 rounded-xl bg-ink px-3 text-sm font-semibold text-paper hover:bg-neutral-800">
            <ShoppingBag size={18} className="text-brand" /> {ECOSYSTEM.lojas.name} <span className="ml-auto rounded bg-brand px-1 text-[10px] uppercase text-ink">{ECOSYSTEM.lojas.badge}</span>
          </a>
          {[ECOSYSTEM.radio, ECOSYSTEM.noticias, ECOSYSTEM.imoveis, ECOSYSTEM.gambiras, ECOSYSTEM.carangos, ECOSYSTEM.cultura, ECOSYSTEM.profissionais, ECOSYSTEM.cursos, ECOSYSTEM.eventos, ECOSYSTEM.politica, ECOSYSTEM.motorista, ECOSYSTEM.marceneiro].map((e) => (
            <a key={e.url} href={e.url} target="_blank" rel="noopener" className="flex min-h-10 items-center gap-2 rounded-xl px-3 text-sm hover:bg-black/5 dark:hover:bg-white/10">
              <ExternalLink size={16} /> {e.name}
            </a>
          ))}
        </nav>
      </aside>
      <main className="min-w-0 p-4 md:p-8">
        {newsroom && <MeetingBanner />}
        <MessengerDock app="admin" listening={playing} />
        <Outlet />
      </main>
    </div>
  )
}
