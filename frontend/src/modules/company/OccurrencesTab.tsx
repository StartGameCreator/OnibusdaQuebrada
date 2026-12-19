import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { DemoBadge } from '@/components/Badges'
import { Empty, ErrorState, Loading } from '@/components/States'
import { timeAgo } from '@/modules/maps/freshness'
import { formatDistance, iconFor, STATUS_COLOR } from '@/modules/occurrences/categories'
import { useOccurrenceStream } from '@/modules/occurrences/useOccurrenceStream'
import { useNow } from '@/hooks/useNow'
import type { CompanyOccurrence } from '@/types/api'

/** Assistências e situações atípicas no mapa, de qualquer empresa ou motorista. Urgentes da própria empresa primeiro. */
export function OccurrencesTab({ companyId }: { companyId: number }) {
  const now = useNow(30_000)
  const q = useQuery({
    queryKey: ['company', companyId, 'occurrences'],
    queryFn: () => api<{ data: CompanyOccurrence[] }>(`/admin/companies/${companyId}/operations/occurrences`),
    refetchInterval: 30_000,
  })
  useOccurrenceStream([['company', companyId, 'occurrences']])

  if (q.isLoading) return <Loading />
  if (q.error || !q.data) return <ErrorState error={q.error} />
  if (!q.data.data.length) return <Empty title="Nenhuma ocorrência ativa no mapa" />

  return (
    <ul className="space-y-2">
      {q.data.data.map((o) => {
        const Icon = iconFor(o.category)
        return (
          <li key={o.id} className={`surface flex gap-3 p-3 ${o.urgent && o.own_company ? 'ring-2 ring-alert' : ''}`}>
            <span className="grid size-11 shrink-0 place-items-center rounded-full text-white" style={{ background: STATUS_COLOR[o.status] ?? '#D97706' }}>
              <Icon size={22} />
            </span>
            <div className="min-w-0 flex-1 text-sm">
              <p className="font-bold">
                {o.category_label}
                {o.urgent && <span className="ml-2 rounded bg-alert px-1.5 py-0.5 text-[10px] font-bold uppercase text-white">Urgente</span>}
                {o.is_demo && <DemoBadge />}
              </p>
              <p className="text-xs text-neutral-500">
                {o.source_label} · {timeAgo(o.created_at, now)} ·{' '}
                {o.own_company ? <strong className="text-ink dark:text-brand">Sua empresa{o.reporter && ` — ${o.reporter}`}</strong> : (o.reported_by_company ?? 'Outra empresa')}
                {o.line_code && ` · linha ${o.line_code}`}
              </p>
              {o.description && <p className="mt-1">{o.description}</p>}
              {o.nearest_own_vehicle && (
                <p className="mt-1 text-xs">Seu ônibus mais próximo: <strong>{o.nearest_own_vehicle.prefix}</strong> a {formatDistance(o.nearest_own_vehicle.distance_m)}</p>
              )}
              <a className="text-xs underline" href={`https://www.openstreetmap.org/?mlat=${o.lat}&mlon=${o.lng}#map=17/${o.lat}/${o.lng}`} target="_blank" rel="noopener noreferrer">Abrir local</a>
            </div>
          </li>
        )
      })}
    </ul>
  )
}
