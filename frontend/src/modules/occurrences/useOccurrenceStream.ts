import { useEffect } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { getEcho } from '@/services/realtime'

/** Quando chega um alerta novo/alterado pelo WebSocket, recarrega as consultas indicadas. */
export function useOccurrenceStream(queryKeys: unknown[][]) {
  const qc = useQueryClient()
  const key = JSON.stringify(queryKeys)

  useEffect(() => {
    const echo = getEcho()
    if (!echo) return
    const refresh = () => (JSON.parse(key) as unknown[][]).forEach((k) => qc.invalidateQueries({ queryKey: k }))
    const ch = echo.channel('occurrences')
    ch.listen('.occurrence.reported', refresh).listen('.occurrence.updated', refresh).listen('.occurrence.removed', refresh)
    return () => echo.leave('occurrences')
  }, [qc, key])
}
