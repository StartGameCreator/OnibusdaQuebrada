import { create } from 'zustand'
import { persist } from 'zustand/middleware'

/** Lugar escolhido pelo leitor (IBGE): estado e, se quiser, a cidade. Guardado só neste navegador. */
export interface Place { uf: string; ufName: string; id: number | null; name: string | null }

interface PlaceState {
  place: Place | null
  setPlace: (p: Place | null) => void
}

export const usePlace = create<PlaceState>()(
  persist((set) => ({ place: null, setPlace: (place) => set({ place }) }), { name: 'pol-place' }),
)

export const placePath = (p: Pick<Place, 'uf' | 'id'>) => `/estado/${p.uf.toLowerCase()}${p.id ? `/${p.id}` : ''}`
export const placeLabel = (p: Place) => (p.name ? `${p.name} - ${p.uf}` : p.ufName)
