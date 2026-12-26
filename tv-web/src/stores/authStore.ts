import { create } from 'zustand'
import { persist } from 'zustand/middleware'

export interface Me { id: number; name: string; email: string; avatar_url: string | null; roles: string[] }

interface AuthState { token: string | null; me: Me | null; setToken: (t: string) => void; clear: () => void }

export const useAuthStore = create<AuthState>()(
  persist((set) => ({ token: null, me: null, setToken: (token) => set({ token }), clear: () => set({ token: null, me: null }) }), { name: 'tv-auth', partialize: (s) => ({ token: s.token }) }),
)
