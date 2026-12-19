import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import type { Catalog, Me } from '@/types'

export function useCatalog() {
  return useQuery({ queryKey: ['ev-catalog'], queryFn: () => api<{ data: Catalog }>('/eventos/catalog'), staleTime: 30 * 60_000 }).data?.data
}

export function useMe() {
  const token = useAuthStore((s) => s.token)
  return useQuery({ queryKey: ['ev-me'], queryFn: () => api<{ data: Me }>('/eventos/me'), enabled: !!token })
}

export function useUfCities(uf: string) {
  return useQuery({ queryKey: ['geo-cities', uf], queryFn: () => api<{ data: { id: number; name: string }[] }>(`/geo/states/${uf}/municipalities`), enabled: !!uf, staleTime: 60 * 60_000 }).data?.data
}

export function useStates() {
  return useQuery({ queryKey: ['geo-states'], queryFn: () => api<{ data: { uf: string; name: string }[] }>('/geo/states'), staleTime: 24 * 3600_000 }).data?.data ?? []
}

const TZ = 'America/Sao_Paulo'
export const day = (iso: string | null) => (iso ? new Date(iso.length === 10 ? `${iso}T12:00:00-03:00` : iso).toLocaleDateString('pt-BR', { day: '2-digit', month: 'short', year: 'numeric', timeZone: TZ }).replace('.', '') : '')
export const weekday = (iso: string) => new Date(iso).toLocaleDateString('pt-BR', { weekday: 'short', timeZone: TZ }).replace('.', '')
export const dayNum = (iso: string) => new Date(iso).toLocaleDateString('pt-BR', { day: '2-digit', timeZone: TZ })
export const monthShort = (iso: string) => new Date(iso).toLocaleDateString('pt-BR', { month: 'short', timeZone: TZ }).replace('.', '')
export const hour = (iso: string) => new Date(iso).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit', timeZone: TZ }).replace(':00', 'h').replace(':', 'h')
export const longDate = (iso: string) => new Date(iso).toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: 'long', timeZone: TZ })
export const ago = (iso: string) => {
  const s = (Date.now() - new Date(iso).getTime()) / 1000
  if (s < 60) return 'agora'
  if (s < 3600) return `há ${Math.floor(s / 60)} min`
  if (s < 86400) return `há ${Math.floor(s / 3600)} h`
  return day(iso)
}
export const mb = (b: number) => (b >= 1e9 ? `${(b / 1e9).toFixed(1)} GB` : `${(b / 1e6).toFixed(1)} MB`)
