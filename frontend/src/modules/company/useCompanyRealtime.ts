import { useEffect } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { getEcho } from '@/services/realtime'

/** Canal privado da empresa: mensagens novas atualizam a central em tempo real. */
export function useCompanyRealtime(companyId: number | null) {
  const qc = useQueryClient()
  useEffect(() => {
    const echo = getEcho()
    if (!echo || !companyId) return
    const name = `company.${companyId}`
    echo.private(name).listen('.message.sent', () => {
      qc.invalidateQueries({ queryKey: ['company', companyId, 'conversations'] })
      qc.invalidateQueries({ queryKey: ['company', companyId, 'thread'] })
    })
    return () => echo.leave(name)
  }, [companyId, qc])
}

/** Canal privado do profissional: mensagens da central chegam na hora. */
export function useUserRealtime(userId: number | null | undefined, onMessage: () => void) {
  useEffect(() => {
    const echo = getEcho()
    if (!echo || !userId) return
    const name = `user.${userId}`
    echo.private(name).listen('.message.sent', onMessage)
    return () => echo.leave(name)
  }, [userId, onMessage])
}
