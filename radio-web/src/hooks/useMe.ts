import { useEffect } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { useAuthStore, type Me } from '@/stores/authStore'
import type { ChatMe } from '@/types'

export function useMe() {
  const token = useAuthStore((s) => s.token)
  const setMe = useAuthStore((s) => s.setMe)
  const q = useQuery({ queryKey: ['me', token], queryFn: () => api<{ data: Me }>('/me'), enabled: !!token, staleTime: 5 * 60_000 })
  useEffect(() => { if (q.data) setMe(q.data.data) }, [q.data, setMe])
  return { me: token ? q.data?.data ?? null : null, loading: !!token && q.isLoading }
}

/** Perfil do chat (apelido, regras, idade, moderação). */
export function useChatMe() {
  const token = useAuthStore((s) => s.token)
  return useQuery({ queryKey: ['chat-me', token], queryFn: () => api<{ data: ChatMe }>('/radio-web/chat/me'), enabled: !!token })
}
