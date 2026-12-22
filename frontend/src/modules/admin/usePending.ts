import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { PENDING } from './catalog'

/** Filas de todos os setores que a pessoa pode tratar, atualizadas a cada minuto. */
export function usePending() {
  const q = useQuery({
    queryKey: ['admin', 'pending'],
    queryFn: () => api<{ data: Record<string, number>; generated_at: string }>('/admin/pending'),
    refetchInterval: 60_000,
  })
  const counts = q.data?.data ?? {}
  const items = Object.entries(counts).filter(([k, n]) => n > 0 && PENDING[k]).map(([k, n]) => ({ key: k, count: n, ...PENDING[k]! }))
  const bySector: Record<string, number> = {}
  for (const i of items) bySector[i.sector] = (bySector[i.sector] ?? 0) + i.count
  return { ...q, items, bySector }
}
