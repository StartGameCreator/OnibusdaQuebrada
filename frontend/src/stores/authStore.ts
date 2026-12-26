import { create } from 'zustand'
import { persist } from 'zustand/middleware'
import type { Me } from '@/types/api'

interface AuthState {
  token: string | null
  me: Me | null
  setToken: (token: string) => void
  setMe: (me: Me) => void
  clear: () => void
}

export const useAuthStore = create<AuthState>()(
  persist(
    (set) => ({
      token: null,
      me: null,
      setToken: (token) => set({ token }),
      setMe: (me) => set({ me }),
      clear: () => set({ token: null, me: null }),
    }),
    { name: 'odq-auth', partialize: (s) => ({ token: s.token }) },
  ),
)

export const hasRole = (me: Me | null, ...roles: string[]) => !!me && me.roles.some((r) => roles.includes(r))

export const OPERATOR_ROLES = ['driver', 'conductor']
export const ADMIN_ROLES = ['super_admin', 'regional_admin', 'transport_company', 'fleet_manager', 'inspector', 'commercial_manager', 'moderator', 'radio_admin', 'news_editor', 'news_reporter', 'culture_advisor', 'woodwork_admin', 'boteco_admin', 'boteco_coordinator', 'mechanic_admin', 'delivery_admin', 'tv_editor', 'tv_contributor']
