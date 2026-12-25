import { useMutation, useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { useAuthStore, type Me } from '@/stores/authStore'

export function useMe() {
  const token = useAuthStore((s) => s.token)
  const q = useQuery({ queryKey: ['messenger-auth-me', token], queryFn: () => api<{ data: Me }>('/me'), enabled: !!token, staleTime: 60_000, retry: false })
  return { me: q.data?.data ?? null, logged: !!token, loading: !!token && q.isLoading }
}

export function useLogout() {
  const clear = useAuthStore((s) => s.clear)
  return useMutation({ mutationFn: () => api('/auth/logout', { method: 'POST' }), onSettled: () => { clear(); window.location.assign('/') } })
}
