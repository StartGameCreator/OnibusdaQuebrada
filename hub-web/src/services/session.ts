import { useMutation, useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { useAuthStore, type Me } from '@/stores/authStore'

export function useMe() {
  const token = useAuthStore((s) => s.token)
  const q = useQuery({ queryKey: ['me', token], queryFn: () => api<{ data: Me }>('/me'), enabled: !!token, staleTime: 60_000, retry: false })
  return { me: q.data?.data ?? null, loading: !!token && q.isLoading, logged: !!token }
}

/** Papéis com acesso ao /admin: iguais ao ADMIN_ROLES do frontend (tests/adminAccess.test.ts confere). */
const ADMIN_ROLES = ['super_admin', 'regional_admin', 'transport_company', 'fleet_manager', 'inspector', 'commercial_manager', 'moderator', 'radio_admin', 'news_editor', 'news_reporter', 'culture_advisor', 'woodwork_admin', 'boteco_admin', 'boteco_coordinator', 'mechanic_admin', 'delivery_admin', 'tv_editor', 'tv_contributor']
export const isStaff = (me: Me | null) => !!me && me.roles.some((r) => ADMIN_ROLES.includes(r))

/** Login central: pede ao backend um código de uso único e abre o site já conectado ('painel' abre o painel de controle, no Ônibus). */
export function useHandoff() {
  return useMutation({
    mutationFn: (app: string) => api<{ url: string }>('/auth/handoff', { method: 'POST', body: app === 'painel' ? { app: 'onibus', to: 'painel' } : { app } }),
    onSuccess: ({ url }) => { window.location.assign(url) },
  })
}
