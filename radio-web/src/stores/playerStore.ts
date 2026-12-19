import { create } from 'zustand'
import { API_URL } from '@/services/api'
import { useAuthStore } from './authStore'
import { initListenTracker, listenStarted, listenStopped } from '@/audience/listenTracker'

// Audiência: este site conta como "radio_site"
initListenTracker({ apiUrl: API_URL, source: 'radio_site', getToken: () => useAuthStore.getState().token })

/**
 * Um único elemento de áudio para o site todo: a rádio continua tocando ao trocar de página.
 * Sem autoplay (o navegador exige um toque). Se o streaming cair, tenta reconectar.
 */
interface PlayerState {
  src: string | null
  playing: boolean
  loading: boolean
  error: string | null
  volume: number
  setSrc: (src: string | null) => void
  play: () => Promise<void>
  pause: () => void
  toggle: () => void
  setVolume: (v: number) => void
}

let audio: HTMLAudioElement | null = null
let retries = 0
let retryTimer: ReturnType<typeof setTimeout> | null = null

function el(): HTMLAudioElement {
  if (!audio) {
    audio = new Audio()
    audio.preload = 'none'
  }
  return audio
}

const savedVolume = (() => { try { return Number(localStorage.getItem('rdq-volume') ?? '0.9') } catch { return 0.9 } })()

export const usePlayer = create<PlayerState>()((set, get) => ({
  src: null,
  playing: false,
  loading: false,
  error: null,
  volume: savedVolume,
  setSrc: (src) => {
    if (src === get().src) return
    set({ src })
    if (get().playing) void get().play()
  },
  play: async () => {
    const { src, volume } = get()
    if (!src) { set({ error: 'A rádio ainda não está configurada.' }); return }
    const a = el()
    a.volume = volume
    // Para rádio ao vivo, recarregar o endereço evita tocar áudio "atrasado" do buffer
    a.src = src + (src.includes('?') ? '&' : '?') + 't=' + Date.now()
    a.onplaying = () => { retries = 0; set({ playing: true, loading: false, error: null }); void listenStarted() }
    a.onwaiting = () => set({ loading: true })
    a.onerror = () => {
      if (!get().playing && !get().loading) return
      if (retries < 5) {
        retries++
        set({ loading: true, error: 'Sinal instável, reconectando…' })
        retryTimer = setTimeout(() => void get().play(), 3000)
      } else {
        listenStopped()
        set({ playing: false, loading: false, error: 'Não foi possível conectar à rádio. Tente de novo em instantes.' })
      }
    }
    set({ loading: true, error: null })
    try {
      await a.play()
    } catch {
      set({ loading: false, playing: false, error: 'Toque no play para ouvir.' })
    }
  },
  pause: () => {
    listenStopped()
    if (retryTimer) clearTimeout(retryTimer)
    const a = el()
    a.onerror = null
    a.pause()
    a.removeAttribute('src')
    a.load()
    set({ playing: false, loading: false })
  },
  toggle: () => (get().playing || get().loading ? get().pause() : void get().play()),
  setVolume: (v) => {
    el().volume = v
    try { localStorage.setItem('rdq-volume', String(v)) } catch { /* sem armazenamento */ }
    set({ volume: v })
  },
}))
