import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { Empty, ErrorState, Loading } from '@/components/States'
import type { TripTimeRow } from '@/types/api'

const PERIODS: Array<[string, string]> = [
  ['madrugada', 'Madrugada (0–5h)'],
  ['pico_manha', 'Pico manhã (6–8h)'],
  ['entre_picos', 'Entre picos (9–15h)'],
  ['pico_tarde', 'Pico tarde (16–19h)'],
  ['noite', 'Noite (20–23h)'],
]

/** Tempo médio de percurso entre terminais, por linha/sentido e período do dia. */
export function TripTimesTab({ companyId }: { companyId: number }) {
  const [days, setDays] = useState(30)
  const q = useQuery({
    queryKey: ['company', companyId, 'trip-times', days],
    queryFn: () => api<{ data: TripTimeRow[] }>(`/admin/companies/${companyId}/operations/trip-times?days=${days}`),
  })

  return (
    <div className="space-y-3">
      <label className="inline-block"><span className="label">Período analisado</span>
        <select className="field min-h-11" value={days} onChange={(e) => setDays(Number(e.target.value))}>
          {[7, 15, 30, 90].map((d) => <option key={d} value={d}>Últimos {d} dias</option>)}
        </select>
      </label>

      {q.isLoading && <Loading />}
      {q.error && <ErrorState error={q.error} />}
      {q.data?.data.length === 0 && <Empty title="Ainda não há viagens completas registradas">Uma viagem é contada da saída de um terminal até a chegada ao terminal seguinte.</Empty>}

      {!!q.data?.data.length && (
        <div className="overflow-x-auto">
          <table className="w-full min-w-[900px] text-left text-sm">
            <thead className="text-xs uppercase text-neutral-500">
              <tr>
                <th className="p-2">Linha</th><th className="p-2">Percurso</th><th className="p-2">Viagens</th>
                <th className="p-2">Média</th><th className="p-2">Mediana</th><th className="p-2">Mín–Máx</th>
                {PERIODS.map(([, l]) => <th key={l} className="p-2">{l}</th>)}
              </tr>
            </thead>
            <tbody>
              {q.data.data.map((r) => (
                <tr key={r.variant_id} className="border-t border-black/5 dark:border-white/10">
                  <td className="p-2 font-bold">{r.line_code}</td>
                  <td className="p-2">{r.route}</td>
                  <td className="p-2 tabular-nums">{r.trips}</td>
                  <td className="p-2 text-base font-extrabold tabular-nums">{fmt(r.avg_min)}</td>
                  <td className="p-2 tabular-nums">{fmt(r.median_min)}</td>
                  <td className="p-2 tabular-nums">{fmt(r.min_min)} – {fmt(r.max_min)}</td>
                  {PERIODS.map(([k]) => (
                    <td key={k} className="p-2 tabular-nums">{r.by_period[k] ? <>{fmt(r.by_period[k]!.avg_min)} <span className="text-xs text-neutral-500">({r.by_period[k]!.trips})</span></> : '—'}</td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  )
}

const fmt = (min: number) => (min >= 60 ? `${Math.floor(min / 60)}h${String(Math.round(min % 60)).padStart(2, '0')}` : `${Math.round(min)} min`)
