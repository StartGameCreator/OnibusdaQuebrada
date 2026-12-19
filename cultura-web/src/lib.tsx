import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import type { Catalog, Me } from '@/types'

export const tz = 'America/Sao_Paulo'
export const brl = (cents: number) => (cents / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL', maximumFractionDigits: cents % 100 ? 2 : 0 })
export const parseMoney = (v: string): number | null => { const n = Number(v.replace(/[^\d,]/g, '').replace(',', '.')); return v.trim() && Number.isFinite(n) && n >= 0 ? Math.round(n * 100) : null }
export const fee = (from: number | null, to: number | null) => (from ? `a partir de ${brl(from)}${to ? ` até ${brl(to)}` : ''}` : 'cachê sob consulta')
export const when = (iso: string) => new Date(iso).toLocaleString('pt-BR', { weekday: 'short', day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit', timeZone: tz })

export function ago(iso: string | null): string {
  if (!iso) return ''
  const m = (Date.now() - new Date(iso).getTime()) / 60000
  if (m < 60) return `há ${Math.max(1, Math.floor(m))} min`
  if (m < 1440) return `há ${Math.floor(m / 60)} h`
  if (m < 2880) return 'ontem'
  return new Date(iso).toLocaleDateString('pt-BR', { day: '2-digit', month: 'short' })
}

export function useCatalog() {
  return useQuery({ queryKey: ['catalog'], queryFn: () => api<{ data: Catalog }>('/cultura/catalog'), staleTime: 30 * 60_000 }).data?.data
}

/** Meu cadastro na rede (participante + perfil de artista). */
export function useMe() {
  const token = useAuthStore((s) => s.token)
  return useQuery({ queryKey: ['cme'], queryFn: () => api<{ data: Me }>('/cultura/me'), enabled: !!token, staleTime: 30_000 })
}

/** Tipo do link → cor do selo (redes, música, vídeo). */
export const PLATFORM_COLOR: Record<string, string> = {
  instagram: '#E1306C', tiktok: '#000000', facebook: '#1877F2', x: '#000000', threads: '#000000', kwai: '#FF7500', youtube: '#FF0000', vimeo: '#1AB7EA',
  spotify: '#1DB954', deezer: '#A238FF', apple_music: '#FA243C', youtube_music: '#FF0000', soundcloud: '#FF5500', bandcamp: '#1DA0C3', amazon_music: '#00A8E1',
  tidal: '#000000', audiomack: '#FFA200', behance: '#1769FF', site: '#171717',
}

/** Cidade oficial do IBGE (todas as do estado, não só as atendidas pelo Ônibus). */
export interface GeoCity { id: number; name: string; uf: string; ibge_code: string | null; center: [number, number] | null; regions: { id: number; name: string }[] }

/** Municípios de uma UF (lista do IBGE importada com `geo:ibge`). */
export function useUfCities(uf: string | null | undefined) {
  return useQuery({ queryKey: ['geo-cities', uf], queryFn: () => api<{ data: GeoCity[] }>(`/geo/states/${uf}/municipalities`), enabled: !!uf && uf.length === 2, staleTime: 60 * 60_000 }).data?.data
}

/** Tira acento e caixa para a busca de cidade ("sao joao" acha "São João"). */
export const fold = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
