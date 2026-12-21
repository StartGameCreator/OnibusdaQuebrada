import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'

export interface Brand { logo_url: string | null; show_name: boolean }

export const DEFAULT_LOGO = '/logo-lojas-da-quebrada.webp'
const KEY = 'dq-brand'

function cached(): { data: Brand } | undefined {
  try {
    const raw = localStorage.getItem(KEY)
    return raw ? { data: JSON.parse(raw) as Brand } : undefined
  } catch {
    return undefined
  }
}

/** Logo escolhida no painel (Admin → Logo do site). A última fica guardada para não piscar ao abrir. */
export function useBrand(): Brand {
  const q = useQuery({
    queryKey: ['brand'],
    queryFn: async () => {
      const r = await api<{ data: Brand }>('/brand', { auth: false })
      try { localStorage.setItem(KEY, JSON.stringify(r.data)) } catch { /* sem armazenamento */ }
      return r
    },
    placeholderData: cached, staleTime: 5 * 60_000, retry: 1,
  })
  return q.data?.data ?? { logo_url: null, show_name: true }
}
