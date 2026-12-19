import { useEffect } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { usePlayer } from '@/stores/playerStore'
import type { NowData } from '@/types'

/** "No ar agora": consulta a cada 15 s e atualiza o player e a Media Session (tela de bloqueio). */
export function useNowPlaying() {
  const q = useQuery({ queryKey: ['now'], queryFn: () => api<{ data: NowData | null }>('/radio-web/now'), refetchInterval: 15_000 })
  const now = q.data?.data ?? null
  const setSrc = usePlayer((s) => s.setSrc)

  useEffect(() => { if (now?.stream_url) setSrc(now.stream_url) }, [now?.stream_url, setSrc])

  useEffect(() => {
    if (!now || !('mediaSession' in navigator)) return
    const song = now.now_playing
    navigator.mediaSession.metadata = new MediaMetadata({
      title: now.live.is_live ? `AO VIVO · ${now.live.streamer_name ?? now.name}` : song?.title || now.name,
      artist: song?.artist || now.name,
      album: now.name,
      artwork: song?.art ? [{ src: song.art, sizes: '512x512' }] : [{ src: '/icons/icon-512.png', sizes: '512x512', type: 'image/png' }],
    })
    navigator.mediaSession.setActionHandler('play', () => void usePlayer.getState().play())
    navigator.mediaSession.setActionHandler('pause', () => usePlayer.getState().pause())
  }, [now])

  return { now, isLoading: q.isLoading, error: q.error }
}
