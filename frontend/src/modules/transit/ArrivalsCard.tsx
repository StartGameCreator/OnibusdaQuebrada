import { useQuery } from '@tanstack/react-query'
import { Accessibility, BusFront, Clock } from 'lucide-react'
import { api } from '@/services/api'
import { DemoBadge, FreshnessBadge } from '@/components/Badges'
import { Loading } from '@/components/States'
import { formatDistance } from '@/modules/occurrences/categories'
import type { StopArrivals } from '@/types/api'

/** Previsão de chegada dos ônibus ao ponto (estimativa) + próximas partidas programadas. */
export function ArrivalsCard({ stopId, lineId, compact = false }: { stopId: number; lineId?: number; compact?: boolean }) {
  const q = useQuery({
    queryKey: ['arrivals', stopId, lineId ?? null],
    queryFn: () => api<{ data: StopArrivals }>(`/stops/${stopId}/arrivals${lineId ? `?line_id=${lineId}` : ''}`),
    refetchInterval: 20_000,
  })

  if (q.isLoading) return <Loading label="Calculando previsão…" />
  if (q.error || !q.data) return <p className="text-sm text-alert">Não foi possível calcular a previsão agora.</p>
  const d = q.data.data

  return (
    <div className="space-y-2" aria-live="polite">
      {d.arrivals.length === 0 ? (
        <p className="text-sm text-neutral-600 dark:text-neutral-300">Nenhum ônibus transmitindo localização a caminho deste ponto agora.</p>
      ) : (
        <ul className="space-y-1.5">
          {d.arrivals.slice(0, compact ? 2 : 5).map((a) => (
            <li key={a.vehicle_id} className="flex items-center gap-3 rounded-xl bg-white p-2.5 shadow-sm dark:bg-neutral-800">
              <span className="rounded-lg bg-ink px-2 py-1 text-sm font-bold text-brand">{a.line_code}</span>
              <span className="min-w-0 flex-1 text-sm">
                <span className="block truncate font-semibold">→ {a.destination}</span>
                <span className="flex items-center gap-1 text-xs text-neutral-500">
                  <BusFront size={12} /> {a.vehicle_prefix} · {formatDistance(a.distance_m)}
                  {a.stops_away > 0 && ` · ${a.stops_away} ponto(s) antes`}
                  {a.vehicle_accessible && <Accessibility size={12} aria-label="Acessível" />}
                </span>
                <span className="mt-0.5 flex items-center gap-1">
                  <FreshnessBadge value={a.freshness} />
                  {a.is_demo && <DemoBadge />}
                </span>
              </span>
              <span className="text-right">
                {a.arriving ? (
                  <span className="block text-sm font-extrabold text-live">Chegando</span>
                ) : (
                  <>
                    <span className="block text-xl font-extrabold leading-none">~{a.eta_min} min</span>
                    <span className="text-[11px] text-neutral-500">entre {a.eta_range_min[0]} e {a.eta_range_min[1]} min</span>
                  </>
                )}
              </span>
            </li>
          ))}
        </ul>
      )}

      {d.scheduled.length > 0 && (
        <div className="rounded-xl bg-black/5 p-2.5 text-sm dark:bg-white/10">
          <p className="flex items-center gap-1 text-xs font-semibold text-neutral-500"><Clock size={12} /> Próximas partidas programadas (do terminal)</p>
          {d.scheduled.map((s) => (
            <p key={`${s.line_id}-${s.destination}`} className="mt-1">
              <strong>{s.line_code}</strong> {s.origin} → {s.destination}: {s.departures.join(' · ')}
            </p>
          ))}
        </div>
      )}

      <p className="text-[11px] text-neutral-500">{d.disclaimer}</p>
    </div>
  )
}
