import { create } from 'zustand'
import { persist } from 'zustand/middleware'

/** Lugar escolhido pelo leitor (IBGE): estado e, se quiser, a cidade. Guardado só neste navegador. */
export interface Place { uf: string; ufName: string; id: number | null; name: string | null }

interface PlaceState {
  place: Place | null
  setPlace: (p: Place | null) => void
}

export const usePlace = create<PlaceState>()(
  persist((set) => ({ place: legacyRegion(), setPlace: (place) => set({ place }) }), { name: 'ndq-place' }),
)

/** Leitor que já tinha escolhido "Sua quebrada" na versão antiga (só DF e Entorno) continua com a cidade. */
function legacyRegion(): Place | null {
  try {
    const old = JSON.parse(localStorage.getItem('ndq-region') ?? 'null')?.state?.region as { id: number; name: string; uf: string } | null
    return old?.id ? { uf: old.uf, ufName: old.uf === 'DF' ? 'Distrito Federal' : old.uf === 'GO' ? 'Goiás' : old.uf, id: old.id, name: old.name } : null
  } catch { return null }
}

export const placePath = (p: Pick<Place, 'uf' | 'id'>) => `/estado/${p.uf.toLowerCase()}${p.id ? `/${p.id}` : ''}`
export const placeLabel = (p: Place) => (p.name ? `${p.name} - ${p.uf}` : p.ufName)
