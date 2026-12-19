import { create } from 'zustand'
import { persist } from 'zustand/middleware'

/** Até 3 veículos para comparar lado a lado (fica só neste navegador). */
interface CompareState { ids: number[]; toggle: (id: number) => boolean; clear: () => void }

export const useCompare = create<CompareState>()(
  persist(
    (set, get) => ({
      ids: [],
      toggle: (id) => {
        const ids = get().ids
        if (ids.includes(id)) { set({ ids: ids.filter((x) => x !== id) }); return true }
        if (ids.length >= 3) return false
        set({ ids: [...ids, id] })
        return true
      },
      clear: () => set({ ids: [] }),
    }),
    { name: 'cdq-compare' },
  ),
)
