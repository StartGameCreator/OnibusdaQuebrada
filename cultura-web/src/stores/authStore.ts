import { create } from 'zustand'
import { persist } from 'zustand/middleware'

export interface Me { id: number; name: string; roles: string[] }

interface AuthState {
  token: string | null
  me: Me | null
  setToken: (token: string) => void
  setMe: (me: Me | null) => void
  clear: () => void
}

/** Chave própria ("culq-auth"): a sessão do Cultura é independente da dos outros sites. */
export const useAuthStore = create<AuthState>()(
  persist(
    (set) => ({
      token: null,
      me: null,
      setToken: (token) => set({ token }),
      setMe: (me) => set({ me }),
      clear: () => set({ token: null, me: null }),
    }),
    { name: 'culq-auth', partialize: (s) => ({ token: s.token }) },
  ),
)
