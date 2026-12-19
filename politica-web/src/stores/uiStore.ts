import { create } from 'zustand'

interface UiState {
  menuOpen: boolean
  /** Abre o menu já com a lista de cidades ("Sua quebrada") expandida. */
  regionPicker: boolean
  openMenu: (regionPicker?: boolean) => void
  closeMenu: () => void
}

export const useUi = create<UiState>()((set) => ({
  menuOpen: false,
  regionPicker: false,
  openMenu: (regionPicker = false) => set({ menuOpen: true, regionPicker }),
  closeMenu: () => set({ menuOpen: false, regionPicker: false }),
}))
