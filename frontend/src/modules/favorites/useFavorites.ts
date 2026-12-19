import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '@/services/api'

export interface FavoriteItem {
  id: number
  type: 'line' | 'stop'
  line?: { id: number; code: string; name: string; color: string | null }
  stop?: { id: number; name: string; lat: number; lng: number }
  line_id?: number | null
  line_code?: string | null
}

/** Favoritos deste aparelho (anônimo). */
export function useFavorites() {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['favorites'], queryFn: () => api<{ data: FavoriteItem[] }>('/favorites', { device: true }), staleTime: 60_000 })

  const add = useMutation({
    mutationFn: (p: { type: 'line' | 'stop'; ref_id: number; line_id?: number }) => api('/favorites', { method: 'POST', device: true, body: p }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['favorites'] }),
  })
  const remove = useMutation({
    mutationFn: (id: number) => api(`/favorites/${id}`, { method: 'DELETE', device: true }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['favorites'] }),
  })

  const find = (type: 'line' | 'stop', refId: number) =>
    q.data?.data.find((f) => f.type === type && (type === 'line' ? f.line?.id : f.stop?.id) === refId)

  const toggle = (type: 'line' | 'stop', refId: number, lineId?: number) => {
    const f = find(type, refId)
    if (f) remove.mutate(f.id)
    else add.mutate({ type, ref_id: refId, line_id: lineId })
  }

  return { favorites: q.data?.data ?? [], isFavorite: (t: 'line' | 'stop', id: number) => !!find(t, id), toggle, busy: add.isPending || remove.isPending }
}
