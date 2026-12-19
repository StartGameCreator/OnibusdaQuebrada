import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import type { Area } from '@/types'

/** Áreas (as mesmas do Profissionais da Quebrada), para filtrar os cursos. */
export function useAreas() {
  return useQuery({ queryKey: ['areas'], queryFn: () => api<{ data: { areas: Area[] } }>('/profissionais/catalog'), staleTime: 60 * 60_000 }).data?.data.areas ?? []
}

export const hm = (min: number) => (min >= 60 ? `${Math.floor(min / 60)} h${min % 60 ? ` ${min % 60} min` : ''}` : `${min} min`)
