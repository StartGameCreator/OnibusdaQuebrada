import { useEffect, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { getEcho } from '@/services/realtime'
import type { LiveVehicle } from '@/types/api'

/**
 * Instantâneo via REST + atualizações via WebSocket (Reverb).
 * Sem WebSocket configurado, faz polling a cada 10 s.
 */
export function useLiveVehicles(lineId?: number) {
  const realtime = getEcho()
  const [vehicles, setVehicles] = useState<Map<number, LiveVehicle>>(new Map())

  const snapshot = useQuery({
    queryKey: ['live', lineId ?? 'all'],
    queryFn: () => api<{ data: LiveVehicle[] }>(`/live/vehicles${lineId ? `?line_id=${lineId}` : ''}`),
    refetchInterval: realtime ? 60_000 : 10_000,
  })

  useEffect(() => {
    if (snapshot.data) setVehicles(new Map(snapshot.data.data.map((v) => [v.vehicle_id, v])))
  }, [snapshot.data])

  useEffect(() => {
    if (!realtime) return
    const name = lineId ? `tracking.line.${lineId}` : 'tracking.live'
    const channel = realtime.channel(name)
    channel.listen('.vehicle.position', (v: LiveVehicle) => {
      setVehicles((prev) => {
        const current = prev.get(v.vehicle_id)
        if (current && new Date(current.recorded_at) >= new Date(v.recorded_at)) return prev
        const next = new Map(prev)
        next.set(v.vehicle_id, { ...v, freshness: undefined, capacity: current?.capacity, onboard: current?.onboard })
        return next
      })
    })
    channel.listen('.vehicle.offline', (e: { vehicle_id: number }) => {
      setVehicles((prev) => {
        if (!prev.has(e.vehicle_id)) return prev
        const next = new Map(prev)
        next.delete(e.vehicle_id)
        return next
      })
    })
    return () => realtime.leave(name)
  }, [realtime, lineId])

  return {
    vehicles: [...vehicles.values()],
    isLoading: snapshot.isLoading,
    error: snapshot.error,
    realtime: !!realtime,
  }
}
