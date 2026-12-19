import { useQuery } from '@tanstack/react-query'
import {
  BriefcaseBusiness, Car, GraduationCap, Hammer, HeartPulse, Laptop, PartyPopper, PawPrint, Ruler, Scale, Scissors, Shirt, Sparkles, Truck, Wrench, type LucideIcon,
} from 'lucide-react'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import type { Catalog, Me } from '@/types'

export const brl = (cents: number) => (cents / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL', maximumFractionDigits: cents % 100 ? 2 : 0 })
export const fold = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()

/** "R$ 150" a partir de texto digitado ("150", "1.500,50"). */
export function parseMoney(v: string): number | null {
  const n = Number(v.replace(/[^\d,]/g, '').replace(',', '.'))
  return v.trim() && Number.isFinite(n) && n > 0 ? Math.round(n * 100) : null
}
export const moneyInput = (cents: number | null | undefined) => (cents ? (cents / 100).toLocaleString('pt-BR', { minimumFractionDigits: cents % 100 ? 2 : 0 }) : '')

export function ago(iso: string | null): string {
  if (!iso) return ''
  const m = (Date.now() - new Date(iso).getTime()) / 60000
  if (m < 1) return 'agora'
  if (m < 60) return `há ${Math.floor(m)} min`
  if (m < 1440) return `há ${Math.floor(m / 60)} h`
  if (m < 2880) return 'ontem'
  return new Date(iso).toLocaleDateString('pt-BR', { day: '2-digit', month: 'short' })
}

/** "responde em ~40 min" / "~3 h" / "~1 dia" */
export function responseTime(min: number | null): string | null {
  if (min == null) return null
  if (min < 60) return `~${Math.max(5, Math.round(min / 5) * 5)} min`
  if (min < 1440) return `~${Math.round(min / 60)} h`
  return `~${Math.round(min / 1440)} dia${min >= 2880 ? 's' : ''}`
}

export const when = (iso: string) => new Date(iso).toLocaleString('pt-BR', { weekday: 'short', day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit', timeZone: 'America/Sao_Paulo' })
export const WEEKDAYS = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado']

export function useCatalog() {
  return useQuery({ queryKey: ['catalog'], queryFn: () => api<{ data: Catalog }>('/profissionais/catalog'), staleTime: 30 * 60_000 }).data?.data
}

/** Situação do usuário logado (perfil de profissional, plano e contadores). */
export function useMe() {
  const token = useAuthStore((s) => s.token)
  return useQuery({ queryKey: ['pros-me'], queryFn: () => api<{ data: Me }>('/profissionais/me'), enabled: !!token, refetchInterval: 60_000 })
}

export interface GeoCity { id: number; name: string; uf: string; ibge_code: string | null; center: [number, number] | null; regions: { id: number; name: string }[] }
export function useUfCities(uf: string | null | undefined) {
  return useQuery({ queryKey: ['geo-cities', uf], queryFn: () => api<{ data: GeoCity[] }>(`/geo/states/${uf}/municipalities`), enabled: !!uf && uf.length === 2, staleTime: 60 * 60_000 }).data?.data
}

/** Ícone de cada área (nome guardado no banco). */
export const AREA_ICON: Record<string, LucideIcon> = {
  hammer: Hammer, wrench: Wrench, sparkles: Sparkles, scissors: Scissors, 'heart-pulse': HeartPulse, 'graduation-cap': GraduationCap, 'party-popper': PartyPopper,
  laptop: Laptop, scale: Scale, car: Car, truck: Truck, 'paw-print': PawPrint, shirt: Shirt, ruler: Ruler,
}
export const areaIcon = (name: string | null | undefined): LucideIcon => (name && AREA_ICON[name]) || BriefcaseBusiness

/** Cidade lembrada neste aparelho (para a busca começar perto de você). */
export interface SavedPlace { id: number; name: string; uf: string }
export const savedPlace = (): SavedPlace | null => { try { return JSON.parse(localStorage.getItem('pdq-place') ?? 'null') } catch { return null } }
export const savePlace = (p: SavedPlace | null) => { try { if (p) localStorage.setItem('pdq-place', JSON.stringify(p)); else localStorage.removeItem('pdq-place') } catch { /* sem armazenamento */ } }
