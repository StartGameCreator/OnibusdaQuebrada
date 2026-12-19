import { create } from 'zustand'
import * as SecureStore from 'expo-secure-store'

/** Token guardado no armazenamento seguro do aparelho (Keystore no Android). */
const KEY = 'mdq-token'

interface AuthState {
  token: string | null
  ready: boolean
  load: () => Promise<void>
  setToken: (t: string) => Promise<void>
  clear: () => Promise<void>
}

export const useAuth = create<AuthState>((set) => ({
  token: null,
  ready: false,
  load: async () => { const t = await SecureStore.getItemAsync(KEY).catch(() => null); set({ token: t, ready: true }) },
  setToken: async (t) => { await SecureStore.setItemAsync(KEY, t); set({ token: t }) },
  clear: async () => { await SecureStore.deleteItemAsync(KEY).catch(() => {}); set({ token: null }) },
}))
