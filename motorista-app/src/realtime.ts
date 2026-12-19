import { useEffect, useRef } from 'react'
import Echo from 'laravel-echo'
import Pusher from 'pusher-js/react-native'
import { API_URL } from './api'
import { useAuth } from './stores'

let echo: Echo<'reverb'> | null = null

/** WebSocket do Laravel Reverb (canal privado user.{id}). Sem chave configurada, as telas consultam a API. */
export function getEcho(): Echo<'reverb'> | null {
  const key = process.env.EXPO_PUBLIC_REVERB_APP_KEY
  if (!key) return null
  if (echo) return echo
  const scheme = process.env.EXPO_PUBLIC_REVERB_SCHEME ?? 'https'
  echo = new Echo({
    broadcaster: 'reverb',
    key,
    Pusher,
    wsHost: process.env.EXPO_PUBLIC_REVERB_HOST ?? 'api.daquebrada.app.br',
    wsPort: Number(process.env.EXPO_PUBLIC_REVERB_PORT ?? 443),
    wssPort: Number(process.env.EXPO_PUBLIC_REVERB_PORT ?? 443),
    forceTLS: scheme === 'https',
    enabledTransports: ['ws', 'wss'],
    authorizer: (channel: { name: string }) => ({
      authorize: (socketId: string, callback: (error: Error | null, data: { auth: string; channel_data?: string; shared_secret?: string } | null) => void) => {
        const token = useAuth.getState().token
        fetch(`${API_URL}/broadcasting/auth`, {
          method: 'POST',
          headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) },
          body: JSON.stringify({ socket_id: socketId, channel_name: channel.name }),
        })
          .then((r) => (r.ok ? r.json() : Promise.reject(new Error(`auth ${r.status}`))))
          .then((data) => callback(null, data))
          .catch((e: Error) => callback(e, null))
      },
    }),
  } as never)
  return echo
}

export const RIDE_EVENTS = ['ride.requested', 'ride.accepted', 'ride.arrived', 'ride.started', 'ride.completed', 'ride.cancelled', 'ride.expired', 'ride.declined',
  'ride.driver_location', 'ride.message', 'ride.coupons', 'ride.driver_status'] as const
export type RideEventName = (typeof RIDE_EVENTS)[number]

export function useRideEvents(userId: number | undefined, on: (name: RideEventName, payload: Record<string, unknown>) => void): boolean {
  const cb = useRef(on)
  cb.current = on
  const e = getEcho()
  useEffect(() => {
    if (!e || !userId) return
    const ch = e.private(`user.${userId}`)
    RIDE_EVENTS.forEach((n) => ch.listen(`.${n}`, (p: Record<string, unknown>) => cb.current(n, p)))
    return () => { RIDE_EVENTS.forEach((n) => ch.stopListening(`.${n}`)) }
  }, [e, userId])
  return !!e && !!userId
}
