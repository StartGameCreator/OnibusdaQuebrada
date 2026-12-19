import { useCallback, useEffect, useRef, useState } from 'react'
import { api, ApiError } from '@/services/api'
import * as queue from '@/pwa/offlineQueue'
import type { IngestResult, PositionSampleInput } from '@/types/api'
import { geolocationAvailable, hasNativeBackgroundTracking, watchLocation } from '@/native/backgroundTracking'

export type TrackerStatus =
  | 'idle'
  | 'requesting_permission'
  | 'tracking'
  | 'paused_background' // aba/app foi para segundo plano: GPS parou
  | 'offline_buffering' // sem internet: guardando no aparelho
  | 'permission_denied'
  | 'unsupported'
  | 'error'

interface TrackerState {
  status: TrackerStatus
  lastFixAt: Date | null
  lastSentAt: Date | null
  accuracy: number | null
  /** Última posição e velocidade (km/h) do próprio aparelho — usadas no mapa e no bloqueio em movimento */
  position: { lat: number; lng: number } | null
  speedKmh: number | null
  pending: number
  rejectedTotal: number
  message: string | null
}

/**
 * Coleta GPS do celular do profissional SOMENTE com a tela de operação aberta.
 * - watchPosition em alta precisão; envio em lotes no intervalo indicado pelo servidor.
 * - Screen Wake Lock para a tela não apagar (quando suportado).
 * - Ao ir para segundo plano, o navegador pode parar o GPS: mostramos alerta claro.
 * - No app nativo (Capacitor), a coleta continua em segundo plano via plugin (src/native).
 * - Sem conexão: amostras vão para IndexedDB e são reenviadas marcadas como offline.
 */
export function useGpsTracker(sessionId: string | null, intervalS = 5) {
  const [state, setState] = useState<TrackerState>({
    status: 'idle', lastFixAt: null, lastSentAt: null, accuracy: null, position: null, speedKmh: null, pending: 0, rejectedTotal: 0, message: null,
  })
  const buffer = useRef<PositionSampleInput[]>([])
  const wakeLock = useRef<WakeLockSentinel | null>(null)
  const sending = useRef(false)

  const patch = (p: Partial<TrackerState>) => setState((s) => ({ ...s, ...p }))

  const requestWakeLock = useCallback(async () => {
    try {
      if ('wakeLock' in navigator && document.visibilityState === 'visible') {
        wakeLock.current = await navigator.wakeLock.request('screen')
      }
    } catch {
      /* sem suporte ou bateria em modo economia: segue sem wake lock */
    }
  }, [])

  const flush = useCallback(async () => {
    if (!sessionId || sending.current) return
    sending.current = true
    let batch: PositionSampleInput[] = []
    try {
      // 1) Reenvia primeiro o que ficou guardado offline
      if (navigator.onLine) {
        const pending = await queue.peek(sessionId, 100)
        if (pending.length) {
          await api<IngestResult>(`/operational/sessions/${sessionId}/positions`, {
            method: 'POST',
            body: { samples: pending.map(({ id: _id, session_id: _s, ...s }) => s) },
          })
          await queue.remove(pending.map((p) => p.id!))
        }
      }

      // 2) Envia o lote atual
      batch = buffer.current.splice(0)
      if (!batch.length) return
      if (!navigator.onLine) {
        await queue.enqueue(sessionId, batch)
        batch = []
        patch({ status: 'offline_buffering', pending: await queue.pendingCount(sessionId) })
        return
      }
      const res = await api<IngestResult>(`/operational/sessions/${sessionId}/positions`, { method: 'POST', body: { samples: batch } })
      const rejected = Object.values(res.rejected).reduce((a, b) => a + b, 0)
      setState((s) => ({
        ...s,
        status: 'tracking',
        lastSentAt: new Date(),
        rejectedTotal: s.rejectedTotal + rejected,
        message: res.rejected.low_accuracy ? 'Sinal de GPS fraco. Deixe o celular perto do para-brisa.' : null,
      }))
      patch({ pending: await queue.pendingCount(sessionId) })
    } catch (e) {
      if (e instanceof ApiError && e.status === 409) {
        patch({ status: 'error', message: e.message })
        return
      }
      if (e instanceof ApiError && e.status < 500) {
        // Erro de validação do lote: não adianta reenviar
        patch({ message: e.message })
        return
      }
      // Falha de rede/servidor: guarda o lote no aparelho para reenviar depois
      if (batch.length) await queue.enqueue(sessionId, batch).catch(() => {})
      patch({ status: 'offline_buffering', pending: await queue.pendingCount(sessionId).catch(() => 0) })
    } finally {
      sending.current = false
    }
  }, [sessionId])

  // Início/parada do GPS
  useEffect(() => {
    if (!sessionId) return
    if (!geolocationAvailable()) {
      patch({ status: 'unsupported', message: 'Este aparelho não oferece GPS ao navegador.' })
      return
    }
    const native = hasNativeBackgroundTracking()
    patch({ status: 'requesting_permission' })
    requestWakeLock()

    const stopWatch = watchLocation(
      (fix) => {
        buffer.current.push({
          lat: fix.lat,
          lng: fix.lng,
          accuracy: fix.accuracy,
          speed: fix.speedKmh,
          heading: fix.heading,
          recorded_at: new Date(fix.timestamp).toISOString(),
        })
        if (buffer.current.length > 120) buffer.current.splice(0, buffer.current.length - 120)
        setState((s) => ({
          ...s,
          status: s.status === 'requesting_permission' || s.status === 'paused_background' ? 'tracking' : s.status,
          lastFixAt: new Date(),
          accuracy: fix.accuracy,
          position: { lat: fix.lat, lng: fix.lng },
          speedKmh: fix.speedKmh,
        }))
      },
      (err) => {
        if (err.denied) {
          patch({ status: 'permission_denied', message: native ? 'Permita a localização "o tempo todo" nas configurações do app.' : 'Permita o acesso à localização nas configurações do navegador.' })
        } else {
          patch({ message: 'Procurando sinal de GPS…' })
        }
      },
    )

    const tick = setInterval(flush, Math.max(5, intervalS) * 1000)

    const onVisibility = () => {
      if (document.visibilityState === 'hidden') {
        // No app nativo o GPS continua em segundo plano (serviço com notificação)
        if (!native) patch({ status: 'paused_background', message: 'O rastreamento pode parar com a tela bloqueada ou o app em segundo plano.' })
        flush()
      } else {
        requestWakeLock()
        patch({ message: null })
      }
    }
    const onOnline = () => flush()
    document.addEventListener('visibilitychange', onVisibility)
    window.addEventListener('online', onOnline)

    return () => {
      stopWatch()
      clearInterval(tick)
      document.removeEventListener('visibilitychange', onVisibility)
      window.removeEventListener('online', onOnline)
      wakeLock.current?.release().catch(() => {})
      wakeLock.current = null
      buffer.current = []
    }
  }, [sessionId, intervalS, flush, requestWakeLock])

  return { ...state, flush }
}
