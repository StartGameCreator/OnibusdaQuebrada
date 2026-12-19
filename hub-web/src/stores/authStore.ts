import { create } from 'zustand'
import { persist } from 'zustand/middleware'

export interface Me {
  id: number; name: string; email: string; avatar_url: string | null; roles: string[]
  memberships: { id: number; company_name: string | null; position: string; status: string }[]
}

interface AuthState {
  token: string | null
  setToken: (t: string) => void
  clear: () => void
}

export const useAuthStore = create<AuthState>()(
  persist((set) => ({ token: null, setToken: (token) => set({ token }), clear: () => set({ token: null }) }), { name: 'dq-hub-auth' }),
)
