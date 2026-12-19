import { useEffect } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import type { Me } from '@/types/api'

/** Carrega o usuário autenticado e mantém o store sincronizado. */
export function useMe() {
  const token = useAuthStore((s) => s.token)
  const setMe = useAuthStore((s) => s.setMe)

  const q = useQuery({
    queryKey: ['me', token],
    queryFn: () => api<{ data: Me }>('/me'),
    enabled: !!token,
    staleTime: 60_000,
  })

  useEffect(() => {
    if (q.data) setMe(q.data.data)
  }, [q.data, setMe])

  return { me: q.data?.data ?? null, isLoading: !!token && q.isLoading, isAuthenticated: !!token }
}
