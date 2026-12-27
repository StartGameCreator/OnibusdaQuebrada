import { useQuery } from '@tanstack/react-query'
import { API_URL, api } from './api'
import type { Catalog } from './types'

export const useCatalog = () => useQuery({ queryKey: ['catalog'], queryFn: () => api<{ data: Catalog }>('/delivery/catalogo', { auth: false }), staleTime: 10 * 60_000 }).data?.data

export const useHoods = (id: number | null | undefined) => useQuery({ queryKey: ['hoods', id], enabled: !!id, queryFn: () => api<{ data: string[] }>(`/delivery/bairros?municipality_id=${id}`, { auth: false }), staleTime: 60_000 }).data?.data ?? []

/** WhatsApp e rota passam pelo servidor: o número da loja não aparece na página. */
export const go = (slug: string, to: 'whatsapp' | 'rota', order?: string) => `${API_URL}/delivery/lojas/${slug}/ir/${to}${order ? `?pedido=${order}` : ''}`
export const visit = (slug: string) => { void api(`/delivery/lojas/${slug}/toque`, { method: 'POST', auth: false }).catch(() => {}) }
