import { useQuery } from '@tanstack/react-query'
import { ExternalLink } from 'lucide-react'
import { api } from '@/services/api'
import { ErrorState, Loading, PageHeader } from '@/components/States'
import { useTab } from '@/modules/admin/useTab'
import { box, plain, Tabs } from '@/modules/admin/botecos'
import { Categories, Cities, Commercial, Integrations, Marketing, Numbers, PaymentsTab, ReportsTab, SettingsTab } from './delivery/Commercial'
import { Audit, Couriers, Orders, People, Reports, Reviews, Stores, Tickets } from './delivery/Operation'
import { A, SITE, soft, type Overview } from './delivery/shared'

type Aba = 'resumo' | 'lojas' | 'entregadores' | 'pedidos' | 'atendimento' | 'avaliacoes' | 'denuncias' | 'categorias' | 'pagamentos' | 'comercial' | 'divulgacao' | 'relatorios' | 'usuarios' | 'integracoes' | 'configuracoes' | 'auditoria'
const TABS: [Aba, string, string[]][] = [['resumo', 'Indicadores', []], ['lojas', 'Lojas', ['stores', 'marketing', 'commercial']], ['entregadores', 'Entregadores', ['couriers']], ['pedidos', 'Pedidos', ['orders']], ['atendimento', 'Atendimento', ['support']], ['avaliacoes', 'Avaliações', ['moderation']], ['denuncias', 'Denúncias', ['moderation']], ['categorias', 'Categorias e cidades', ['catalog']],
  ['pagamentos', 'Pagamentos', ['payments']], ['comercial', 'Comissão, planos e acerto', ['commercial']], ['divulgacao', 'Cupons e banners', ['marketing']], ['relatorios', 'Relatórios', ['reports']], ['usuarios', 'Usuários', ['people']], ['integracoes', 'Integrações', ['payments']], ['configuracoes', 'Configurações', ['settings']], ['auditoria', 'Auditoria', ['audit']]]

/** Delivery Food da Quebrada (ADR-107). O servidor diz o que cada papel pode; aqui só se esconde o que não abre. */
export function DeliveryAdminPage() {
  const [tab, setTab] = useTab<Aba>('resumo', TABS.map((t) => t[0]))
  const o = useQuery({ queryKey: ['dl-admin', 'resumo'], queryFn: () => api<{ data: Overview }>(A) })
  if (o.isLoading) return <Loading />
  if (o.error) return <ErrorState error={o.error} />
  const d = o.data!.data
  const tabs = TABS.filter(([, , need]) => !need.length || need.some((p) => d.perms.includes(p)))
  const now = tabs.some((t) => t[0] === tab) ? tab : 'resumo'
  return (
    <div className="space-y-4">
      <PageHeader title="Delivery Food da Quebrada" subtitle="Lojas, pedidos, entregadores, pagamentos e números." action={<a href={SITE} target="_blank" rel="noopener" className={plain}><ExternalLink size={14} /> Abrir site</a>} />
      <Tabs tabs={tabs.map(([k, l]) => [k, l])} tab={now} onTab={setTab} />
      {now === 'resumo' && <Summary d={d} />}{now === 'lojas' && <Stores d={d} />}{now === 'entregadores' && <Couriers d={d} />}{now === 'pedidos' && <Orders d={d} />}{now === 'atendimento' && <Tickets />}{now === 'avaliacoes' && <Reviews />}{now === 'denuncias' && <Reports />}
      {now === 'categorias' && <><Categories icons={d.lists.icons} /><Cities /></>}{now === 'pagamentos' && <PaymentsTab d={d} />}{now === 'comercial' && <Commercial />}{now === 'divulgacao' && <Marketing />}{now === 'relatorios' && <ReportsTab />}
      {now === 'usuarios' && <People isSuper={d.perms.includes('audit')} />}{now === 'integracoes' && <Integrations />}{now === 'configuracoes' && <SettingsTab />}{now === 'auditoria' && <Audit />}
    </div>
  )
}

function Summary({ d }: { d: Overview }) {
  const s = d.stores, c = d.couriers, end = ['delivered', 'cancelled', 'refunded']
  const cards: [string, number][] = [['Lojas aprovadas', s.approved ?? 0], ['Lojas para analisar', (s.pending ?? 0) + (s.reviewing ?? 0)], ['Entregadores aprovados', c.approved ?? 0], ['Entregadores para analisar', c.pending ?? 0], ['Entregadores disponíveis agora', d.couriers_online], ['Pedidos em andamento', Object.entries(d.orders).reduce((a, [k, n]) => a + (end.includes(k) ? 0 : n), 0)], ['Pedidos entregues', d.orders.delivered ?? 0], ['Reembolsos pedidos', d.refunds_waiting], ['Conversas esperando', d.open_tickets], ['Denúncias abertas', d.open_reports]]
  return <div className="space-y-4"><div className="grid grid-cols-2 gap-3 md:grid-cols-5">{cards.map(([l, v]) => <div key={l} className={box}><p className="text-2xl font-black tabular-nums">{v.toLocaleString('pt-BR')}</p><p className={soft}>{l}</p></div>)}</div>{d.month && <><h2 className="font-bold">Últimos 30 dias</h2><Numbers d={d.month} /></>}</div>
}
