import { useMutation, useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { useAuthStore, type Me } from '@/stores/authStore'

export function useMe() {
  const token = useAuthStore((s) => s.token)
  const q = useQuery({ queryKey: ['me', token], queryFn: () => api<{ data: Me }>('/me'), enabled: !!token, staleTime: 60_000, retry: false })
  return { me: q.data?.data ?? null, loading: !!token && q.isLoading, logged: !!token }
}

/** Login central: pede ao backend um código de uso único e abre o site já conectado. */
export function useHandoff() {
  return useMutation({
    mutationFn: (app: string) => api<{ url: string }>('/auth/handoff', { method: 'POST', body: { app } }),
    onSuccess: ({ url }) => { window.location.assign(url) },
  })
}
