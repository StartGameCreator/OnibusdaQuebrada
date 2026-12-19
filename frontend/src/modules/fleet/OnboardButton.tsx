import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { LogIn, LogOut } from 'lucide-react'
import { api, ApiError } from '@/services/api'
import { deviceId, getOnboard, setCurrentWait, setOnboard, type CurrentOnboard } from '@/pwa/deviceId'
import type { OnboardInfo } from '@/types/api'

/** Lê a localização uma única vez (não fica rastreando o passageiro). */
function locateOnce(): Promise<GeolocationPosition> {
  return new Promise((resolve, reject) =>
    navigator.geolocation.getCurrentPosition(resolve, reject, { enableHighAccuracy: true, timeout: 15000, maximumAge: 10000 }),
  )
}

/**
 * "Estou neste ônibus" / "Desci". O servidor confere uma vez que o passageiro está perto do ônibus;
 * a posição não é guardada. Conta como usuário do app a bordo até descer ou a viagem acabar.
 */
export function OnboardButton({ vehicleId, prefix }: { vehicleId: number; prefix: string }) {
  const qc = useQueryClient()
  const [current, setCurrent] = useState<CurrentOnboard | null>(getOnboard)
  const [msg, setMsg] = useState<string | null>(null)
  const here = current?.vehicleId === vehicleId

  const board = useMutation({
    mutationFn: async () => {
      let pos: GeolocationPosition
      try {
        pos = await locateOnce()
      } catch {
        throw new Error('Permita a localização para confirmar que você está no ônibus.')
      }
      return api<{ expires_at: string; onboard: OnboardInfo; message: string }>(`/vehicles/${vehicleId}/onboard`, {
        method: 'POST',
        body: { device_id: deviceId(), lat: pos.coords.latitude, lng: pos.coords.longitude, accuracy: pos.coords.accuracy },
      })
    },
    onSuccess: (res) => {
      const o = { vehicleId, prefix, expiresAt: res.expires_at }
      setOnboard(o)
      setCurrentWait(null) // embarcou: sai da contagem do ponto
      setCurrent(o)
      setMsg(res.message)
      qc.invalidateQueries({ queryKey: ['live'] })
      qc.invalidateQueries({ queryKey: ['vehicles'] })
    },
  })

  const leave = useMutation({
    mutationFn: () => api('/vehicles/onboard', { method: 'DELETE', body: { device_id: deviceId() } }),
    onSuccess: () => {
      setOnboard(null)
      setCurrent(null)
      setMsg(null)
      qc.invalidateQueries({ queryKey: ['live'] })
    },
  })

  return (
    <div className="mt-3">
      {here ? (
        <button className="btn-dark w-full" onClick={() => leave.mutate()} disabled={leave.isPending}>
          <LogOut size={18} /> Desci do ônibus
        </button>
      ) : (
        <button className="btn-primary w-full" onClick={() => board.mutate()} disabled={board.isPending}>
          <LogIn size={18} /> Estou neste ônibus
        </button>
      )}
      {msg && <p role="status" className="mt-1 text-xs text-live">{msg}</p>}
      {(board.error || leave.error) && (
        <p role="alert" className="mt-1 text-xs text-alert">{((board.error ?? leave.error) as ApiError).message}</p>
      )}
    </div>
  )
}

/** Exibição padronizada de usuários do app a bordo. */
export function OnboardLabel({ info }: { info?: OnboardInfo | null }) {
  if (!info) return null
  return (
    <span>
      {info.min === 0 ? 'Nenhum usuário do app a bordo' : `${info.label} usuário(s) do app a bordo`}
      {info.percent_of_capacity != null && info.min > 0 && ` · ≈${info.percent_of_capacity}% da capacidade`}
    </span>
  )
}
