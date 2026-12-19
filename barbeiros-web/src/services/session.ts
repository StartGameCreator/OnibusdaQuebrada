import { useMutation, useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'

export interface Me { id: number; name: string; email: string; avatar_url: string | null; roles: string[] }

export function useMe() {
  const token = useAuthStore((s) => s.token)
  const q = useQuery({ queryKey: ['me', token], queryFn: () => api<{ data: Me }>('/me'), enabled: !!token, staleTime: 60_000, retry: false })
  return { me: q.data?.data ?? null, logged: !!token, loading: !!token && q.isLoading }
}

export function useNoticeCount() {
  const { logged } = useMe()
  const q = useQuery({ queryKey: ['bb-notices'], queryFn: () => api<{ unread: number }>('/barbeiros/avisos'), enabled: logged, refetchInterval: 60_000 })
  return q.data?.unread ?? 0
}

export function useLogout() {
  const clear = useAuthStore((s) => s.clear)
  return useMutation({ mutationFn: () => api('/auth/logout', { method: 'POST' }), onSettled: () => { clear(); window.location.assign('/') } })
}
