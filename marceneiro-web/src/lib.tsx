import { useEffect, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import type { Catalog, MyWorkshop } from '@/types'

export const brl = (cents: number) => (cents / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL', maximumFractionDigits: cents % 100 ? 2 : 0 })
export const fold = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
export const day = (iso: string | null | undefined) => (iso ? new Date(iso).toLocaleDateString('pt-BR', { day: '2-digit', month: 'short', year: 'numeric' }) : '')
export const dateTime = (iso: string | null | undefined) => (iso ? new Date(iso).toLocaleString('pt-BR', { weekday: 'short', day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) : '')
export const clock = (iso: string | null | undefined) => (iso ? new Date(iso).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' }) : '')
export function parseMoney(v: string): number | null {
  const n = Number(v.replace(/[^\d,]/g, '').replace(',', '.'))
  return v.trim() !== '' && Number.isFinite(n) && n >= 0 ? Math.round(n * 100) : null
}
export const moneyInput = (c: number | null | undefined) => (c == null ? '' : (c / 100).toFixed(2).replace('.', ','))

export function useCatalog() {
  return useQuery({ queryKey: ['mcq-catalog'], queryFn: () => api<{ data: Catalog }>('/marceneiro/catalog'), staleTime: 30 * 60_000 }).data?.data
}

export function useMe() {
  const token = useAuthStore((s) => s.token)
  return useQuery({ queryKey: ['mcq-me'], queryFn: () => api<{ data: { workshops: MyWorkshop[]; open_requests: number; unread: number } }>('/marceneiro/eu'), enabled: !!token, refetchInterval: 60_000 })
}

export function useUser() {
  const token = useAuthStore((s) => s.token)
  return useQuery({ queryKey: ['mcq-user', token], queryFn: () => api<{ data: { id: number; name: string; avatar_url?: string | null } }>('/me'), enabled: !!token, staleTime: Infinity, retry: false }).data?.data
}

export interface GeoUf { uf: string; name: string }
export interface GeoCity { id: number; name: string; uf: string; center: [number, number] | null }
export function useUfs() {
  return useQuery({ queryKey: ['geo-ufs'], queryFn: () => api<{ data: GeoUf[] }>('/geo/states'), staleTime: 24 * 3600_000 }).data?.data
}
export function useUfCities(uf: string | null | undefined) {
  return useQuery({ queryKey: ['geo-cities', uf], queryFn: () => api<{ data: GeoCity[] }>(`/geo/states/${uf}/municipalities`), enabled: !!uf && uf.length === 2, staleTime: 3600_000 }).data?.data
}

/** Tema claro/escuro (segue o sistema até a pessoa escolher). */
export function useTheme(): [boolean, () => void] {
  const [dark, setDark] = useState(() => {
    try { const s = localStorage.getItem('mcq-theme'); return s ? s === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches } catch { return false }
  })
  useEffect(() => { document.documentElement.classList.toggle('dark', dark); document.querySelector('meta[name="theme-color"]')?.setAttribute('content', dark ? '#141210' : '#FFD500') }, [dark])
  return [dark, () => setDark((d) => { try { localStorage.setItem('mcq-theme', d ? 'light' : 'dark') } catch { /* */ } return !d })]
}

export const can = (perms: string[] | undefined, p: string) => !!perms && (perms.includes('*') || perms.includes(p) || (p.endsWith('.view') && perms.includes(p.replace(/\.view$/, '.manage'))))
