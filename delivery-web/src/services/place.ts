import { create } from 'zustand'
import { persist } from 'zustand/middleware'

/**
 * Onde entregar. Fica só neste aparelho: o ponto lido do navegador é arredondado (~100 m) e serve para calcular taxa e
 * tempo. Com endereço guardado na conta, leva também o número dele, usado ao fechar o pedido.
 */
export interface Place { label: string; lat: number; lng: number; municipality_id: number | null; neighborhood: string | null; address_id: number | null }

interface PlaceState { place: Place | null; set: (p: Place | null) => void }
export const usePlace = create<PlaceState>()(persist((set) => ({ place: null, set: (place) => set({ place }) }), { name: 'dl-place' }))

/** Parâmetros da API para taxa, tempo e distância. */
export const at = (p: Place | null) => (p ? { lat: p.lat, lng: p.lng, municipality_id: p.municipality_id, meu_bairro: p.neighborhood } : {})
export const round = (n: number) => Math.round(n * 1000) / 1000
