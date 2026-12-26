import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'

export interface PresentationVideo { embed_url: string; watch_url: string; thumbnail_url: string; caption: string | null }

/** Vídeos da apresentação, colados no painel (Admin → Vídeos da apresentação). Só vêm os espaços preenchidos (ADR-106). */
export function usePresentationVideos() {
  const q = useQuery({
    queryKey: ['presentation'],
    queryFn: () => api<{ data: Record<string, PresentationVideo> }>('/presentation', { auth: false }),
    staleTime: 60_000, retry: 1,
  })
  return { videos: q.data?.data ?? {}, loading: q.isLoading }
}
