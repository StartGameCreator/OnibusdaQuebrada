import { useState } from 'react'
import { useMutation } from '@tanstack/react-query'
import { BellPlus } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { markHasAlerts } from '@/pwa/push'

/** "Me avise quando faltar X min para o ônibus chegar neste ponto." */
export function ApproachingAlertButton({ stopId, lineId }: { stopId: number; lineId: number }) {
  const [open, setOpen] = useState(false)
  const [minutes, setMinutes] = useState(5)
  const create = useMutation({
    mutationFn: () => api<{ message: string }>('/passenger-alerts', {
      method: 'POST', device: true,
      body: { event: 'approaching', bus_stop_id: stopId, line_id: lineId, minutes_before: minutes },
    }),
    onSuccess: () => { markHasAlerts(); setOpen(false) },
  })

  if (create.isSuccess) return <p role="status" className="text-xs text-live">Aviso criado: você será avisado quando faltar {minutes} min.</p>

  return open ? (
    <div className="flex flex-wrap items-center gap-2 text-xs">
      Avisar quando faltar
      <select className="field min-h-9 w-auto px-2 text-xs" value={minutes} onChange={(e) => setMinutes(Number(e.target.value))} aria-label="Minutos">
        {[2, 3, 5, 8, 10, 15].map((m) => <option key={m} value={m}>{m} min</option>)}
      </select>
      <button className="btn-primary min-h-9 px-3 text-xs" disabled={create.isPending} onClick={() => create.mutate()}>Criar</button>
      {create.error && <span role="alert" className="text-alert">{(create.error as ApiError).message}</span>}
    </div>
  ) : (
    <button className="btn-ghost min-h-9 px-2 text-xs" onClick={() => setOpen(true)}><BellPlus size={14} /> Avise-me quando estiver chegando</button>
  )
}
