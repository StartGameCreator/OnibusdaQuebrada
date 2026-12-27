import { useEffect, useRef } from 'react'
import { getEcho } from './realtime'
import { useMe } from './session'

export type LiveEvent = 'dl.order' | 'dl.offer' | 'dl.position' | 'dl.notice'
/** Avisos na hora pelo WebSocket. Sem ele, cada tela continua conferindo sozinha (refetchInterval). */
export function useLive(events: LiveEvent[], onEvent: (name: LiveEvent, data: Record<string, unknown>) => void) {
  const { me } = useMe()
  const cb = useRef(onEvent); cb.current = onEvent
  const key = events.join()
  useEffect(() => {
    const echo = me ? getEcho() : null
    if (!echo || !me) return
    const ch = echo.private(`user.${me.id}`)
    const list = (key.split(',') as LiveEvent[]).map((n) => [`.${n}`, (d: Record<string, unknown>) => cb.current(n, d)] as const)
    list.forEach(([n, f]) => ch.listen(n, f))
    // O canal é dividido entre telas: tira só os próprios ouvintes
    return () => { list.forEach(([n, f]) => ch.stopListening(n, f)) }
  }, [me, key])
}

/** Toque curto do sistema de som, sem arquivo. Só toca depois de a pessoa interagir com a página. */
export function beep() {
  try {
    const c = new AudioContext(); const g = c.createGain(); g.connect(c.destination)
    ;[0, 0.22, 0.44].forEach((t) => { const o = c.createOscillator(); o.frequency.value = 880; o.connect(g); o.start(c.currentTime + t); o.stop(c.currentTime + t + 0.13) })
    g.gain.value = 0.25; setTimeout(() => void c.close(), 1200)
  } catch { /* navegador bloqueou o som */ }
}
