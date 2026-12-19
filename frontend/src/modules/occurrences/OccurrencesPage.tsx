import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { DemoBadge } from '@/components/Badges'
import { Empty, ErrorState, Loading, PageHeader } from '@/components/States'
import { timeAgo } from '@/modules/maps/freshness'
import { useNow } from '@/hooks/useNow'
import type { Occurrence } from '@/types/api'
import { iconFor, STATUS_COLOR } from './categories'
import { useOccurrenceStream } from './useOccurrenceStream'

/** Alertas ativos para passageiros, diferenciando informação oficial de relato colaborativo. */
export function OccurrencesPage() {
  const now = useNow(30_000)
  const q = useQuery({ queryKey: ['occurrences'], queryFn: () => api<{ data: Occurrence[] }>('/occurrences'), refetchInterval: 60_000 })
  useOccurrenceStream([['occurrences']])

  return (
    <>
      <PageHeader title="Ocorrências" subtitle="Alertas na via relatados por motoristas e equipes" />
      {q.isLoading && <Loading />}
      {q.error && <ErrorState error={q.error} />}
      {q.data?.data.length === 0 && <Empty title="Nenhum alerta ativo agora" />}
      <ul className="space-y-2 px-4">
        {q.data?.data.map((o) => {
          const Icon = iconFor(o.category)
          return (
            <li key={o.id} className="surface flex gap-3 p-3">
              <span className="grid size-10 shrink-0 place-items-center rounded-full text-white" style={{ background: STATUS_COLOR[o.status] ?? '#D97706' }}>
                <Icon size={20} />
              </span>
              <div className="min-w-0">
                <p className="font-semibold">{o.category_label} {o.line_code && <span className="text-sm text-neutral-500">· linha {o.line_code}</span>} {o.is_demo && <DemoBadge />}</p>
                <p className="text-xs">
                  <span className={o.is_official ? 'font-bold text-alert' : 'text-neutral-500'}>{o.source_label}</span>
                  <span className="text-neutral-500"> · {timeAgo(o.created_at, now)}</span>
                </p>
                {o.description && <p className="mt-1 text-sm">{o.description}</p>}
              </div>
            </li>
          )
        })}
      </ul>
      <p className="px-4 pt-3 text-xs text-neutral-500">Relatos colaborativos podem não ter sido verificados. Alertas expiram automaticamente.</p>
    </>
  )
}
