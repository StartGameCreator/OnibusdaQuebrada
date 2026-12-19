import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'

export interface UF { uf: string; name: string; region?: string }
export interface Town { id: number; name: string }

/** Estados do IBGE (27 UFs). */
export function useStates() {
  return useQuery({ queryKey: ['geo-states'], queryFn: () => api<{ data: UF[] }>('/geo/states'), staleTime: 24 * 3600_000 })
}

/** Municípios do IBGE de uma UF. */
export function useTowns(uf: string | null | undefined) {
  return useQuery({ queryKey: ['geo-towns', uf], queryFn: () => api<{ data: Town[] }>(`/geo/states/${uf}/municipalities`), enabled: !!uf, staleTime: 24 * 3600_000 })
}

export interface Places { states?: { uf: string; total: number }[]; national?: number; uf?: string; state_total?: number; municipalities?: { id: number; name: string; total: number }[] }

/** Onde há matérias (contagem por UF ou por cidade dentro da UF). */
export function usePlaces(uf?: string | null) {
  return useQuery({ queryKey: ['news-places', uf ?? 'br'], queryFn: () => api<{ data: Places }>(`/news/places${uf ? `?uf=${uf}` : ''}`), staleTime: 5 * 60_000 })
}
