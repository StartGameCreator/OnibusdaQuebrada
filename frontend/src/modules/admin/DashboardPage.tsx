import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { ErrorState, Loading } from '@/components/States'
import { ProsOnlineWidget } from '@/modules/admin/ProfissionaisOnlinePage'

type Metrics = Record<string, number | null>

const CARDS: Array<[key: string, label: string]> = [
  ['vehicles_live_now', 'Ônibus transmitindo agora'],
  ['vehicles_in_operation', 'Sessões operacionais ativas'],
  ['lines_monitored', 'Linhas monitoradas agora'],
  ['trips_today', 'Operações iniciadas hoje'],
  ['users_total', 'Usuários cadastrados'],
  ['passengers_active_30d', 'Usuários ativos (30 dias)'],
  ['drivers', 'Motoristas'],
  ['conductors', 'Cobradores'],
  ['companies', 'Empresas'],
  ['vehicles', 'Ônibus cadastrados'],
  ['lines_total', 'Linhas cadastradas'],
  ['municipalities', 'Municípios atendidos'],
]

const PENDING: Array<[string, string]> = [
  ['memberships_pending', 'Vínculos aguardando aprovação'],
  ['vehicles_pending_approval', 'Veículos aguardando aprovação'],
  ['lines_pending_validation', 'Linhas aguardando validação'],
]

const FUTURE: Array<[string, string]> = [
  ['occurrences', 'Ocorrências'],
  ['advertisers_active', 'Anunciantes ativos'],
  ['ad_revenue', 'Receita publicitária'],
  ['radio_audience', 'Audiência da rádio'],
  ['marketplace_clicks', 'Acessos ao Marketplace'],
]

export function DashboardPage() {
  const q = useQuery({
    queryKey: ['admin', 'dashboard'],
    queryFn: () => api<{ data: Metrics; generated_at: string }>('/admin/dashboard'),
    refetchInterval: 30_000,
  })

  if (q.isLoading) return <Loading />
  if (q.error || !q.data) return <ErrorState error={q.error} />
  const m = q.data.data

  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-2xl font-extrabold">Painel administrativo</h1>
        <p className="text-sm text-neutral-500">Atualizado {new Date(q.data.generated_at).toLocaleTimeString('pt-BR')}</p>
      </header>

      <ProsOnlineWidget />

      <section aria-label="Pendências" className="grid gap-3 sm:grid-cols-3">
        {PENDING.map(([k, label]) => (
          <div key={k} className={`rounded-2xl p-4 ${m[k] ? 'bg-brand text-ink' : 'surface'}`}>
            <p className="text-3xl font-extrabold tabular-nums">{m[k] ?? 0}</p>
            <p className="text-sm">{label}</p>
          </div>
        ))}
      </section>

      <section aria-label="Indicadores" className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        {CARDS.map(([k, label]) => (
          <div key={k} className="surface p-4">
            <p className="text-2xl font-bold tabular-nums">{(m[k] ?? 0).toLocaleString('pt-BR')}</p>
            <p className="text-xs text-neutral-500">{label}</p>
          </div>
        ))}
      </section>

      <section aria-label="Próximas fases">
        <h2 className="mb-2 text-sm font-semibold text-neutral-500">Disponível nas próximas fases</h2>
        <div className="flex flex-wrap gap-2">
          {FUTURE.map(([k, label]) => (
            <span key={k} className="rounded-full border border-dashed border-neutral-400 px-3 py-1 text-xs text-neutral-500">{label}</span>
          ))}
        </div>
      </section>
    </div>
  )
}
