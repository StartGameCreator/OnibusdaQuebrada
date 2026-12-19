import { useEffect } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { fetchNowPlaying, useRadioStore, type RadioInfo } from './radioStore'

/** Carrega a estação e atualiza "tocando agora" a cada 20 s enquanto a rádio estiver tocando. */
export function useRadio() {
  const { setStation, setNowPlaying, playing, station } = useRadioStore()
  const q = useQuery({ queryKey: ['radio'], queryFn: () => api<{ data: RadioInfo | null }>('/radio'), staleTime: 5 * 60_000 })

  useEffect(() => {
    if (q.data) setStation(q.data.data)
  }, [q.data, setStation])

  useEffect(() => {
    const url = station?.nowplaying_api_url
    if (!url) return
    let alive = true
    const tick = () => fetchNowPlaying(url).then((n) => alive && setNowPlaying(n))
    void tick()
    const id = setInterval(tick, playing ? 20_000 : 120_000)
    return () => {
      alive = false
      clearInterval(id)
    }
  }, [station?.nowplaying_api_url, playing, setNowPlaying])

  return { isLoading: q.isLoading }
}
