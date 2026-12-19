import { useEffect, useRef } from 'react'
import { getEcho } from './realtime'

export const RIDE_EVENTS = ['ride.requested', 'ride.accepted', 'ride.arrived', 'ride.started', 'ride.completed', 'ride.cancelled', 'ride.expired', 'ride.declined',
  'ride.driver_location', 'ride.message', 'ride.coupons', 'ride.driver_status'] as const
export type RideEventName = (typeof RIDE_EVENTS)[number]

/**
 * Eventos das corridas no canal pessoal user.{id}. Devolve true se o tempo real estiver ativo; sem Reverb as telas
 * consultam a API a cada poucos segundos.
 */
export function useRideEvents(userId: number | undefined, on: (name: RideEventName, payload: Record<string, unknown>) => void): boolean {
  const cb = useRef(on)
  cb.current = on
  const echo = getEcho()
  useEffect(() => {
    if (!echo || !userId) return
    const ch = echo.private(`user.${userId}`)
    RIDE_EVENTS.forEach((n) => ch.listen(`.${n}`, (e: Record<string, unknown>) => cb.current(n, e)))
    return () => { RIDE_EVENTS.forEach((n) => ch.stopListening(`.${n}`)) }
  }, [echo, userId])
  return !!echo && !!userId
}
