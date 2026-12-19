import { create } from 'zustand'
import { API_URL } from '@/services/api'
import { useAuthStore } from './authStore'
import { initListenTracker, listenStarted, listenStopped } from '@/audience/listenTracker'

// Audiência: ouvir a rádio pelo portal conta como "news_site"
initListenTracker({ apiUrl: API_URL, source: 'news_site', getToken: () => useAuthStore.getState().token })

interface State {
  src: string | null
  playing: boolean
  loading: boolean
  error: string | null
  setSrc: (s: string | null) => void
  toggle: () => void
  stop: () => void
}

let audio: HTMLAudioElement | null = null
const el = () => (audio ??= Object.assign(new Audio(), { preload: 'none' }))

/** Player da Rádio da Quebrada dentro do portal: continua tocando enquanto a pessoa lê. */
export const useRadioPlayer = create<State>()((set, get) => ({
  src: null,
  playing: false,
  loading: false,
  error: null,
  setSrc: (src) => { if (src !== get().src) set({ src }) },
  toggle: () => {
    if (get().playing || get().loading) return get().stop()
    const src = get().src
    if (!src) return set({ error: 'A rádio não está disponível agora.' })
    const a = el()
    a.src = src + (src.includes('?') ? '&' : '?') + 't=' + Date.now()
    a.onplaying = () => { set({ playing: true, loading: false, error: null }); void listenStarted() }
    a.onerror = () => { listenStopped(); set({ playing: false, loading: false, error: 'Não foi possível conectar à rádio.' }) }
    set({ loading: true, error: null })
    a.play().catch(() => set({ loading: false, playing: false }))
  },
  stop: () => {
    listenStopped()
    const a = el()
    a.onerror = null
    a.pause()
    a.removeAttribute('src')
    a.load()
    set({ playing: false, loading: false, error: null })
  },
}))
