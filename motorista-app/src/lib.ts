import { useQuery } from '@tanstack/react-query'
import * as Location from 'expo-location'
import { api } from './api'
import { useAuth } from './stores'
import type { Catalog, Category, Driver } from './types'

export const brl = (cents: number) => `R$ ${(cents / 100).toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.')}`
export const km = (m: number) => (m < 1000 ? `${Math.round(m / 10) * 10} m` : `${(m / 1000).toFixed(1).replace('.', ',')} km`)
export const mins = (s: number) => { const m = Math.max(1, Math.round(s / 60)); return m < 60 ? `${m} min` : `${Math.floor(m / 60)} h ${m % 60 ? `${m % 60} min` : ''}`.trim() }
const pad = (n: number) => String(n).padStart(2, '0')
export const clock = (iso: string | null | undefined) => { if (!iso) return ''; const d = new Date(iso); return `${pad(d.getHours())}:${pad(d.getMinutes())}` }
export const day = (iso: string | null | undefined) => { if (!iso) return ''; const d = new Date(iso); return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()}` }
export function parseMoney(v: string): number | null {
  const n = Number(v.replace(/[^\d,]/g, '').replace(',', '.'))
  return v.trim() !== '' && Number.isFinite(n) && n >= 0 ? Math.round(n * 100) : null
}
export const moneyInput = (cents: number | null | undefined) => (cents == null ? '' : (cents / 100).toFixed(2).replace('.', ','))

export const CAT_ICON: Record<Category, 'car-outline' | 'bicycle-outline' | 'cube-outline' | 'people-outline' | 'bus-outline'> = {
  car: 'car-outline', moto: 'bicycle-outline', delivery: 'cube-outline', xl: 'people-outline', freight: 'bus-outline',
}

export const STATUS_LABEL: Record<string, string> = {
  requested: 'Aguardando o motorista aceitar', accepted: 'Motorista a caminho', arrived: 'O motorista chegou', in_progress: 'Em viagem',
  completed: 'Concluída', cancelled: 'Cancelada', expired: 'Sem resposta', declined: 'Recusada',
}

export function useCatalog() {
  return useQuery({ queryKey: ['mdq-catalog'], queryFn: () => api<{ data: Catalog }>('/motorista/catalog'), staleTime: 30 * 60_000 }).data?.data
}
export function useUser() {
  const token = useAuth((s) => s.token)
  return useQuery({ queryKey: ['mdq-user', token], queryFn: () => api<{ data: { id: number; name: string; email?: string; avatar_url?: string | null } }>('/me'), enabled: !!token, staleTime: Infinity, retry: false }).data?.data
}
export function useDriver() {
  const token = useAuth((s) => s.token)
  return useQuery({ queryKey: ['mdq-driver'], queryFn: () => api<{ data: Driver | null }>('/motorista/painel'), enabled: !!token, refetchInterval: 60_000 })
}
export interface GeoUf { uf: string; name: string }
export interface GeoCity { id: number; name: string; uf: string }
export function useUfs() {
  return useQuery({ queryKey: ['geo-ufs'], queryFn: () => api<{ data: GeoUf[] }>('/geo/states'), staleTime: 24 * 3600_000 }).data?.data
}
export function useUfCities(uf: string | null | undefined) {
  return useQuery({ queryKey: ['geo-cities', uf], queryFn: () => api<{ data: GeoCity[] }>(`/geo/states/${uf}/municipalities`), enabled: !!uf && uf.length === 2, staleTime: 3600_000 }).data?.data
}

/** GPS só com o app aberto (permissão "durante o uso"). */
export async function readGps(): Promise<{ lat: number; lng: number; accuracy: number; heading: number | null }> {
  const p = await Location.requestForegroundPermissionsAsync()
  if (p.status !== 'granted') throw new Error('Permita o acesso à localização para continuar.')
  const pos = await Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.High })
  return { lat: pos.coords.latitude, lng: pos.coords.longitude, accuracy: Math.round(pos.coords.accuracy ?? 0), heading: pos.coords.heading != null && pos.coords.heading >= 0 ? Math.round(pos.coords.heading) % 360 : null }
}

/** Polyline codificada do Google → pontos do mapa. */
export function decodePolyline(str: string): { latitude: number; longitude: number }[] {
  const out: { latitude: number; longitude: number }[] = []
  let i = 0, lat = 0, lng = 0
  while (i < str.length) {
    for (const which of [0, 1]) {
      let shift = 0, result = 0, b: number
      do { b = str.charCodeAt(i++) - 63; result |= (b & 0x1f) << shift; shift += 5 } while (b >= 0x20)
      const d = result & 1 ? ~(result >> 1) : result >> 1
      if (which === 0) lat += d; else lng += d
    }
    out.push({ latitude: lat / 1e5, longitude: lng / 1e5 })
  }
  return out
}

export const errMsg = (e: unknown) => (e ? (e as Error).message : '')
