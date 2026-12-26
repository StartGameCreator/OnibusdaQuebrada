import { useEffect } from 'react'
import { keepPreviousData, useInfiniteQuery, useQuery } from '@tanstack/react-query'
import { api, qs } from './api'
import type { Block, Card, Catalog, GuideItem, Now, Program, Ref, Stream } from './types'

const open = { auth: false }

export const useCatalog = () => useQuery({ queryKey: ['catalog'], queryFn: () => api<{ data: Catalog }>('/tv/catalogo', open), staleTime: 5 * 60_000, gcTime: Infinity }).data?.data
export const useTz = () => useCatalog()?.timezone ?? 'America/Sao_Paulo'
export const useHome = () => useQuery({ queryKey: ['home'], queryFn: () => api<{ data: { blocks: Block[] } }>('/tv/inicio', open).then((r) => r.data.blocks), staleTime: 60_000 })
/** Ao vivo e no ar: conferido de novo a cada 30 segundos enquanto a tela está aberta. */
export const useNow = () => useQuery({ queryKey: ['now'], queryFn: () => api<{ data: Now }>('/tv/agora', open).then((r) => r.data), staleTime: 15_000, refetchInterval: 30_000 })

export interface ChannelPage extends Ref { description: string | null; icon: string | null; image: string | null; categories: Ref[]; programs: Card[] }
export const useChannel = (slug: string, sub: string) => useInfiniteQuery({
  queryKey: ['channel', slug, sub], initialPageParam: 1, staleTime: 60_000,
  queryFn: ({ pageParam }) => api<{ data: ChannelPage; meta: { total: number; last_page: number } }>(`/tv/canais/${encodeURIComponent(slug)}${qs({ categoria: sub, pagina: pageParam })}`, open),
  getNextPageParam: (last, _all, page) => (page < last.meta.last_page ? page + 1 : undefined),
})
export const useProgram = (slug: string) => useQuery({ queryKey: ['program', slug], queryFn: () => api<{ data: Program }>(`/tv/programas/${encodeURIComponent(slug)}`, open).then((r) => r.data), staleTime: 60_000 })
export const useStream = (id: number) => useQuery({ queryKey: ['stream', id], queryFn: () => api<{ data: Stream }>(`/tv/ao-vivo/${id}`, open).then((r) => r.data), staleTime: 15_000, refetchInterval: 30_000 })
export interface GuideAnswer { data: GuideItem[]; meta: { today: string; timezone: string; now: string } }
export const useGuide = (de: string, dias: number, canal: string, categoria: string) => useQuery({
  queryKey: ['guide', de, dias, canal, categoria], queryFn: () => api<GuideAnswer>(`/tv/programacao${qs({ de, dias, canal, categoria })}`, open), staleTime: 30_000, refetchInterval: 60_000, placeholderData: keepPreviousData,
})
export const useSearch = (q: string) => useQuery({ queryKey: ['search', q], enabled: q.length >= 2, queryFn: () => api<{ data: Card[] }>(`/tv/busca${qs({ q })}`, open).then((r) => r.data), staleTime: 60_000, placeholderData: keepPreviousData })

/** Conta a visita (só a soma do dia; o servidor tira robôs e repetições). */
export function useVisit(canal?: string) {
  useEffect(() => { void api('/tv/visitas', { method: 'POST', body: canal ? { canal } : {}, auth: false }).catch(() => {}) }, [canal])
}
