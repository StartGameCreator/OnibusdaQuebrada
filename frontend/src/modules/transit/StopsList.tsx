import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Accessibility, Clock, Hand, MapPin } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { deviceId, getCurrentWait, setCurrentWait, type CurrentWait } from '@/pwa/deviceId'
import type { StopInfo, WaitingCount } from '@/types/api'
import { ArrivalsCard } from './ArrivalsCard'
import { FavoriteButton } from '@/modules/favorites/FavoriteButton'
import { ApproachingAlertButton } from '@/modules/alerts/ApproachingAlertButton'

/**
 * Lista de pontos do sentido com o botão "Estou neste ponto".
 * O passageiro não precisa de cadastro; o motorista da linha vê apenas a contagem.
 */
export function StopsList({ stops, lineId }: { stops: StopInfo[]; lineId: number }) {
  const qc = useQueryClient()
  const [wait, setWait] = useState<CurrentWait | null>(getCurrentWait)
  const [msg, setMsg] = useState<string | null>(null)
  const [preview, setPreview] = useState<number | null>(null)

  const checkIn = useMutation({
    mutationFn: (stop: StopInfo) =>
      api<{ expires_at: string; waiting: WaitingCount; message: string }>(`/stops/${stop.id}/waiting`, {
        method: 'POST',
        body: { device_id: deviceId(), line_id: lineId },
      }).then((res) => ({ res, stop })),
    onSuccess: ({ res, stop }) => {
      const w = { stopId: stop.id, stopName: stop.name, lineId, expiresAt: res.expires_at }
      setCurrentWait(w)
      setWait(w)
      setMsg(res.message)
      qc.invalidateQueries({ queryKey: ['line'] })
    },
  })

  const cancel = useMutation({
    mutationFn: () => api('/stops/waiting', { method: 'DELETE', body: { device_id: deviceId() } }),
    onSuccess: () => {
      setCurrentWait(null)
      setWait(null)
      setMsg(null)
      qc.invalidateQueries({ queryKey: ['line'] })
    },
  })

  if (!stops.length) return <p className="mt-3 text-sm text-neutral-500">Pontos de parada ainda não cadastrados para este sentido.</p>

  return (
    <div className="mt-4">
      <h3 className="text-sm font-semibold">Pontos de parada</h3>

      {wait && (
        <div role="status" className="mt-2 rounded-xl bg-brand p-3 text-sm text-ink">
          <p className="font-semibold">Você avisou que está em: {wait.stopName}</p>
          <p className="text-xs">Válido até {new Date(wait.expiresAt).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}.</p>
          <button className="btn mt-2 min-h-10 w-full bg-ink text-sm text-paper" onClick={() => cancel.mutate()} disabled={cancel.isPending}>
            Já embarquei / não estou mais esperando
          </button>
        </div>
      )}
      {wait && stops.some((s) => s.id === wait.stopId) && (
        <section className="mt-2" aria-label="Previsão de chegada">
          <h4 className="mb-1 text-sm font-bold">Previsão de chegada no seu ponto</h4>
          <ArrivalsCard stopId={wait.stopId} lineId={lineId} />
          <ApproachingAlertButton stopId={wait.stopId} lineId={lineId} />
        </section>
      )}
      {msg && !wait && <p className="mt-2 text-sm text-live">{msg}</p>}
      {(checkIn.error || cancel.error) && (
        <p role="alert" className="mt-2 text-sm text-alert">{((checkIn.error ?? cancel.error) as ApiError).message}</p>
      )}

      <ol className="mt-2 space-y-1">
        {stops.map((s, i) => (
          <li key={s.id} className="flex items-center gap-3 rounded-xl bg-mist p-2 dark:bg-neutral-700/60">
            <span className="grid size-7 shrink-0 place-items-center rounded-full bg-ink text-xs font-bold text-brand">{i + 1}</span>
            <span className="min-w-0 flex-1">
              <span className="flex items-center gap-1 truncate text-sm font-medium">
                <MapPin size={14} className="shrink-0" /> {s.name}
                {s.is_accessible && <Accessibility size={14} aria-label="Ponto acessível" />}
              </span>
              <span className="text-xs text-neutral-500">
                {s.waiting.min > 0 ? `${s.waiting.label} pessoa(s) aguardando` : 'Ninguém avisou que está aqui'}
              </span>
            </span>
            <FavoriteButton type="stop" refId={s.id} lineId={lineId} className="shrink-0" />
            <button className="btn-ghost min-h-10 shrink-0 px-2 text-xs" onClick={() => setPreview(preview === s.id ? null : s.id)} aria-expanded={preview === s.id}>
              <Clock size={14} /> Previsão
            </button>
            {wait?.stopId !== s.id && (
              <button
                className="btn min-h-10 shrink-0 bg-ink px-3 text-xs text-paper dark:bg-paper dark:text-ink"
                disabled={checkIn.isPending}
                onClick={() => checkIn.mutate(s)}
                aria-label={`Estou no ponto ${s.name}`}
              >
                <Hand size={14} /> Estou aqui
              </button>
            )}
          </li>
        ))}
      </ol>
      {preview != null && preview !== wait?.stopId && (
        <section className="mt-2 rounded-xl border border-black/10 p-2 dark:border-white/15" aria-label="Previsão do ponto selecionado">
          <h4 className="mb-1 text-sm font-bold">Previsão: {stops.find((s) => s.id === preview)?.name}</h4>
          <ArrivalsCard stopId={preview} lineId={lineId} compact />
          <ApproachingAlertButton stopId={preview} lineId={lineId} />
        </section>
      )}
    </div>
  )
}
