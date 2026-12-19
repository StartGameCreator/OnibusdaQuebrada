import { create } from 'zustand'

/** Estado da interface do Messenger: painel aberto, janelas de conversa e perfil em destaque. */
interface UiState {
  panelOpen: boolean
  windows: number[]                 // conversas abertas (no desktop até 2 janelas, como no LinkedIn)
  minimized: number[]
  profileId: number | null
  typing: Record<number, number>    // conversa → horário do último "digitando"
  togglePanel: (open?: boolean) => void
  openConversation: (id: number) => void
  closeConversation: (id: number) => void
  toggleMinimize: (id: number) => void
  showProfile: (id: number | null) => void
  setTyping: (conv: number) => void
}

export const useMessengerUi = create<UiState>()((set) => ({
  panelOpen: false,
  windows: [],
  minimized: [],
  profileId: null,
  typing: {},
  togglePanel: (open) => set((s) => ({ panelOpen: open ?? !s.panelOpen })),
  openConversation: (id) => set((s) => ({
    windows: [id, ...s.windows.filter((w) => w !== id)].slice(0, typeof window !== 'undefined' && window.innerWidth < 1024 ? 1 : 2),
    minimized: s.minimized.filter((m) => m !== id),
    profileId: null,
  })),
  closeConversation: (id) => set((s) => ({ windows: s.windows.filter((w) => w !== id), minimized: s.minimized.filter((m) => m !== id) })),
  toggleMinimize: (id) => set((s) => ({ minimized: s.minimized.includes(id) ? s.minimized.filter((m) => m !== id) : [...s.minimized, id] })),
  showProfile: (id) => set({ profileId: id }),
  setTyping: (conv) => set((s) => ({ typing: { ...s.typing, [conv]: Date.now() } })),
}))
