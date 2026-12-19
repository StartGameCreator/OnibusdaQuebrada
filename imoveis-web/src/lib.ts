import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import type { Catalog, Purpose } from '@/types'

export const brl = (cents: number, opts: { compact?: boolean } = {}) => {
  const v = cents / 100
  if (opts.compact && v >= 1_000_000) return `R$ ${(v / 1_000_000).toLocaleString('pt-BR', { maximumFractionDigits: 2 })} mi`
  if (opts.compact && v >= 10_000) return `R$ ${Math.round(v / 1000).toLocaleString('pt-BR')} mil`
  return v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL', maximumFractionDigits: v % 1 ? 2 : 0 })
}
export const priceLabel = (cents: number, purpose: Purpose, compact = false) => `${brl(cents, { compact })}${purpose === 'rent' ? '/mês' : ''}`
export const plural = (n: number, one: string, many: string) => `${n} ${n === 1 ? one : many}`
export const purposePath = (p: Purpose) => (p === 'rent' ? '/alugar' : '/comprar')

export function useCatalog() {
  return useQuery({ queryKey: ['catalog'], queryFn: () => api<{ data: Catalog }>('/imoveis/catalog'), staleTime: 30 * 60_000 }).data?.data
}

export const KIND_LABEL: Record<string, string> = { owner: 'Proprietário', broker: 'Corretor', agency: 'Imobiliária' }
