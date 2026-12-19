import { useEffect, useRef } from 'react'
import { getEcho } from './realtime'

export const MC_EVENTS = ['mc.lead', 'mc.lead_status', 'mc.message', 'mc.visit', 'mc.workshop_status', 'mc.quote', 'mc.quote_rejected', 'mc.order', 'mc.call', 'mc.notice'] as const
export type McEventName = (typeof MC_EVENTS)[number]

/** Eventos do Marceneiros no canal pessoal user.{id}. Sem Reverb, as telas consultam a API de tempos em tempos. */
export function useMcEvents(userId: number | undefined, on: (name: McEventName, payload: Record<string, unknown>) => void): boolean {
  const cb = useRef(on)
  cb.current = on
  const echo = getEcho()
  useEffect(() => {
    if (!echo || !userId) return
    const ch = echo.private(`user.${userId}`)
    MC_EVENTS.forEach((n) => ch.listen(`.${n}`, (e: Record<string, unknown>) => cb.current(n, e)))
    return () => { MC_EVENTS.forEach((n) => ch.stopListening(`.${n}`)) }
  }, [echo, userId])
  return !!echo && !!userId
}
