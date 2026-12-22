import { create } from 'zustand'
import { persist } from 'zustand/middleware'

/** Rádio por cidade em edição no painel (vale para todas as telas da rádio). */
export interface AdminStation {
  id: number; name: string; slug: string; description: string | null; logo_url: string | null; stream_url: string
  is_active: boolean; is_default: boolean; sort: number; municipality_id: number | null; city: string | null; uf: string | null
  azuracast_base_url: string | null; azuracast_station: string | null; has_api_key: boolean; health_status: string
  programs: { id: number; name: string; host: string | null; weekday: number; starts_at: string; ends_at: string; description: string | null }[]
}

export const useRadioStation = create<{ id: number | null; set: (id: number | null) => void }>()(
  persist((set) => ({ id: null, set: (id) => set({ id }) }), { name: 'odq-admin-radio-station' }),
)

/** Acrescenta `station_id` da rádio escolhida ao endereço da API (sem escolha, o servidor usa a padrão). */
export function withStation(path: string): string {
  const id = useRadioStation.getState().id
  if (!id) return path
  return `${path}${path.includes('?') ? '&' : '?'}station_id=${id}`
}
