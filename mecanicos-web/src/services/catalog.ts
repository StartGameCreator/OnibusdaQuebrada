import { useQuery } from '@tanstack/react-query'
import { api } from './api'
import type { Catalog, GoogleMark } from './types'

export const useCatalog = () => useQuery({ queryKey: ['catalog'], queryFn: () => api<{ data: Catalog }>('/mecanicos/catalogo', { auth: false }), staleTime: 10 * 60_000 }).data?.data

export const useHoods = (id: number | null | undefined) => useQuery({ queryKey: ['hoods', id], enabled: !!id, queryFn: () => api<{ data: string[] }>(`/mecanicos/bairros?municipality_id=${id}`, { auth: false }), staleTime: 60_000 }).data?.data ?? []

/** Nota do Google, consultada na hora e só enquanto a página está aberta. Desligada, vazia ou fora do ar: null. */
export function useGoogleMark(slug: string | undefined, has: boolean) {
  const on = !!useCatalog()?.google.ratings && has && !!slug
  return useQuery({ queryKey: ['google', slug], enabled: on, queryFn: () => api<{ data: GoogleMark | null }>(`/mecanicos/oficinas/${slug}/google`, { auth: false }), gcTime: 0, staleTime: 60_000, retry: false }).data?.data ?? null
}
