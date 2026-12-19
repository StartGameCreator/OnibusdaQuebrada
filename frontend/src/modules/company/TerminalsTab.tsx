import { useMemo, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { Empty, ErrorState, Loading } from '@/components/States'
import type { TerminalEvent } from '@/types/api'

const today = () => new Date().toLocaleDateString('sv-SE', { timeZone: 'America/Sao_Paulo' }) // AAAA-MM-DD
const hhmm = (iso: string) => new Date(iso).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })

/** Check-in (entrada) e check-out (saída) dos ônibus nas rodoviárias/terminais, detectados por GPS. */
export function TerminalsTab({ companyId }: { companyId: number }) {
  const [date, setDate] = useState(today)
  const [terminal, setTerminal] = useState('')
  const q = useQuery({
    queryKey: ['company', companyId, 'terminal-events', date],
    queryFn: () => api<{ data: TerminalEvent[] }>(`/admin/companies/${companyId}/operations/terminal-events?date=${date}`),
    refetchInterval: 30_000,
  })

  const terminals = useMemo(() => [...new Map((q.data?.data ?? []).map((e) => [e.terminal_id, e.terminal])).entries()], [q.data])
  const rows = (q.data?.data ?? []).filter((e) => !terminal || String(e.terminal_id) === terminal)
  const inside = rows.filter((e) => !e.check_out).length

  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-end gap-2">
        <label><span className="label">Dia</span><input type="date" className="field min-h-11" value={date} max={today()} onChange={(e) => setDate(e.target.value)} /></label>
        <label><span className="label">Terminal</span>
          <select className="field min-h-11" value={terminal} onChange={(e) => setTerminal(e.target.value)}>
            <option value="">Todos</option>
            {terminals.map(([id, name]) => <option key={id} value={id}>{name}</option>)}
          </select>
        </label>
        <p className="ml-auto text-sm"><strong>{rows.length}</strong> entradas · <strong>{inside}</strong> ônibus no terminal agora</p>
      </div>

      {q.isLoading && <Loading />}
      {q.error && <ErrorState error={q.error} />}
      {q.data && rows.length === 0 && <Empty title="Nenhuma entrada em terminal neste dia" />}

      {rows.length > 0 && (
        <div className="overflow-x-auto">
          <table className="w-full min-w-[640px] text-left text-sm">
            <thead className="text-xs uppercase text-neutral-500">
              <tr><th className="p-2">Terminal</th><th className="p-2">Ônibus</th><th className="p-2">Linha</th><th className="p-2">Check-in</th><th className="p-2">Check-out</th><th className="p-2">Permanência</th></tr>
            </thead>
            <tbody>
              {rows.map((e) => (
                <tr key={e.id} className="border-t border-black/5 dark:border-white/10">
                  <td className="p-2">{e.terminal}</td>
                  <td className="p-2 font-semibold">{e.vehicle_prefix}</td>
                  <td className="p-2">{e.line_code}</td>
                  <td className="p-2 tabular-nums">{hhmm(e.check_in)}</td>
                  <td className="p-2 tabular-nums">{e.check_out ? hhmm(e.check_out) : <span className="font-semibold text-live">no terminal</span>}</td>
                  <td className="p-2 tabular-nums">{e.dwell_min != null ? `${e.dwell_min} min` : '—'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      <p className="text-xs text-neutral-500">Registro automático quando o ônibus entra/sai do raio de 150 m do terminal, pelo GPS da operação. Terminais precisam estar cadastrados com coordenadas.</p>
    </div>
  )
}
