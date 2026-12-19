import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import type { Card, Catalog } from '@/types'

export const brl = (cents: number) => (cents / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL', maximumFractionDigits: cents % 100 ? 2 : 0 })
export const km = (n: number) => `${n.toLocaleString('pt-BR')} km`
export const years = (c: Pick<Card, 'year_manufacture' | 'year_model'>) => `${c.year_manufacture}/${c.year_model}`

export function ago(iso: string | null): string {
  if (!iso) return ''
  const m = (Date.now() - new Date(iso).getTime()) / 60000
  if (m < 60) return `há ${Math.max(1, Math.floor(m))} min`
  if (m < 1440) return `há ${Math.floor(m / 60)} h`
  if (m < 2880) return 'ontem'
  return new Date(iso).toLocaleDateString('pt-BR', { day: '2-digit', month: 'short' })
}

export function useCatalog() {
  return useQuery({ queryKey: ['catalog'], queryFn: () => api<{ data: Catalog }>('/carangos/catalog'), staleTime: 30 * 60_000 }).data?.data
}

/** "R$ 55.000" a partir de texto digitado ("55.000", "55000,50"). */
export function parseMoney(v: string): number | null {
  const n = Number(v.replace(/[^\d,]/g, '').replace(',', '.'))
  return v.trim() && Number.isFinite(n) && n > 0 ? Math.round(n * 100) : null
}

/** Parcela pela Tabela Price. Sem taxa informada, não calcula (nenhuma taxa é inventada aqui). */
export function installment(principalCents: number, monthlyRatePct: number, months: number): number | null {
  if (principalCents <= 0 || months <= 0 || !Number.isFinite(monthlyRatePct) || monthlyRatePct < 0) return null
  const i = monthlyRatePct / 100
  if (i === 0) return Math.round(principalCents / months)
  return Math.round((principalCents * i) / (1 - Math.pow(1 + i, -months)))
}

export const HISTORY_WARN_TEXT: Record<string, string> = {
  auction: 'Veio de leilão: o seguro pode ser mais caro ou recusado e o valor de revenda costuma ser menor. Peça o laudo.',
  salvage: 'Recuperado de sinistro: peça o laudo de vistoria cautelar e confira a estrutura com um mecânico de confiança.',
  financed: 'Ainda financiado (alienação fiduciária): a transferência só sai depois de quitar. Combine a quitação no banco, nunca por fora.',
}
