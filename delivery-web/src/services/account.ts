import { useQuery } from '@tanstack/react-query'
import { api } from './api'
import { useMe } from './session'
import type { Account } from './types'

/** O que a pessoa tem no Delivery Food: lojas, cadastro de entregador, avisos não lidos e pontos. */
export function useAccount() {
  const { logged } = useMe()
  return useQuery({ queryKey: ['account'], enabled: logged, queryFn: () => api<{ data: Account }>('/delivery/minha-conta'), staleTime: 60_000, refetchInterval: 3 * 60_000, retry: false }).data?.data
}
