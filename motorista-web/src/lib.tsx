import { useQuery } from '@tanstack/react-query'
import { Bike, Car, Package, Truck, Users, type LucideIcon } from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import type { Catalog, Category, Driver } from '@/types'

export const brl = (cents: number) => (cents / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })
export const fold = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
export const km = (m: number) => (m < 1000 ? `${Math.round(m / 10) * 10} m` : `${(m / 1000).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} km`)
export const mins = (s: number) => { const m = Math.max(1, Math.round(s / 60)); return m < 60 ? `${m} min` : `${Math.floor(m / 60)} h ${m % 60 ? `${m % 60} min` : ''}`.trim() }
export const clock = (iso: string | null | undefined) => (iso ? new Date(iso).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' }) : '')
export const day = (iso: string | null | undefined) => (iso ? new Date(iso).toLocaleDateString('pt-BR', { day: '2-digit', month: 'short', year: 'numeric' }) : '')

/** "12,50" → 1250 centavos */
export function parseMoney(v: string): number | null {
  const n = Number(v.replace(/[^\d,]/g, '').replace(',', '.'))
  return v.trim() !== '' && Number.isFinite(n) && n >= 0 ? Math.round(n * 100) : null
}
export const moneyInput = (cents: number | null | undefined) => (cents == null ? '' : (cents / 100).toFixed(2).replace('.', ','))

export const CAT_ICON: Record<Category, LucideIcon> = { car: Car, moto: Bike, delivery: Package, xl: Users, freight: Truck }

export function useCatalog() {
  return useQuery({ queryKey: ['mdq-catalog'], queryFn: () => api<{ data: Catalog }>('/motorista/catalog'), staleTime: 30 * 60_000 }).data?.data
}

/** Usuário logado (id para o canal em tempo real). */
export function useUser() {
  const token = useAuthStore((s) => s.token)
  return useQuery({ queryKey: ['mdq-user', token], queryFn: () => api<{ data: { id: number; name: string; avatar_url?: string | null } }>('/me'), enabled: !!token, staleTime: Infinity, retry: false }).data?.data
}

/** Cadastro de motorista do usuário (null se não tem). */
export function useDriver() {
  const token = useAuthStore((s) => s.token)
  return useQuery({ queryKey: ['mdq-driver'], queryFn: () => api<{ data: Driver | null }>('/motorista/painel'), enabled: !!token, refetchInterval: 60_000 })
}

export interface GeoUf { uf: string; name: string }
export interface GeoCity { id: number; name: string; uf: string; center: [number, number] | null }
export function useUfs() {
  return useQuery({ queryKey: ['geo-ufs'], queryFn: () => api<{ data: GeoUf[] }>('/geo/states'), staleTime: 24 * 3600_000 }).data?.data
}
export function useUfCities(uf: string | null | undefined) {
  return useQuery({ queryKey: ['geo-cities', uf], queryFn: () => api<{ data: GeoCity[] }>(`/geo/states/${uf}/municipalities`), enabled: !!uf && uf.length === 2, staleTime: 3600_000 }).data?.data
}

/** GPS só com o app aberto (regra 6: nada em segundo plano). */
export function readGps(): Promise<{ lat: number; lng: number; accuracy: number; heading: number | null }> {
  return new Promise((resolve, reject) => {
    if (!('geolocation' in navigator)) { reject(new Error('Seu aparelho não tem GPS disponível.')); return }
    navigator.geolocation.getCurrentPosition(
      (p) => resolve({ lat: p.coords.latitude, lng: p.coords.longitude, accuracy: Math.round(p.coords.accuracy), heading: p.coords.heading != null && !Number.isNaN(p.coords.heading) ? Math.round(p.coords.heading) % 360 : null }),
      (e) => reject(new Error(e.code === 1 ? 'Permita o acesso à localização para continuar.' : 'Não foi possível pegar sua localização. Tente de novo.')),
      { enableHighAccuracy: true, timeout: 12_000, maximumAge: 5_000 },
    )
  })
}

/** Decodifica a polyline do Google (formato "encoded polyline"). */
export function decodePolyline(str: string): [number, number][] {
  const out: [number, number][] = []
  let i = 0, lat = 0, lng = 0
  while (i < str.length) {
    for (const which of [0, 1]) {
      let shift = 0, result = 0, b: number
      do { b = str.charCodeAt(i++) - 63; result |= (b & 0x1f) << shift; shift += 5 } while (b >= 0x20)
      const d = result & 1 ? ~(result >> 1) : result >> 1
      if (which === 0) lat += d; else lng += d
    }
    out.push([lng / 1e5, lat / 1e5])
  }
  return out
}

export const STATUS_LABEL: Record<string, string> = {
  requested: 'Aguardando o motorista aceitar', accepted: 'Motorista a caminho', arrived: 'O motorista chegou', in_progress: 'Em viagem',
  completed: 'Concluída', cancelled: 'Cancelada', expired: 'Sem resposta', declined: 'Recusada',
}

/** Últimos lugares usados neste aparelho. */
export interface SavedSpot { lat: number; lng: number; address: string }
export const recentSpots = (): SavedSpot[] => { try { return JSON.parse(localStorage.getItem('mdq-recent') ?? '[]') } catch { return [] } }
export const rememberSpot = (s: SavedSpot) => {
  try { localStorage.setItem('mdq-recent', JSON.stringify([s, ...recentSpots().filter((x) => x.address !== s.address)].slice(0, 6))) } catch { /* sem armazenamento */ }
}
