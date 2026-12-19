import { create } from 'zustand'
import { API_URL } from '@/services/api'
import { useAuthStore } from '@/stores/authStore'
import { initListenTracker, listenStarted, listenStopped } from './audience/listenTracker'

// Audiência: este app conta como "onibus_app" (web, PWA ou app Android/iOS)
initListenTracker({ apiUrl: API_URL, source: 'onibus_app', getToken: () => useAuthStore.getState().token })

export interface RadioProgram { id: number; name: string; host: string | null; weekday: number; starts_at: string; ends_at: string; description?: string | null }

export interface RadioInfo {
  id: number
  name: string
  stream_url: string
  nowplaying_api_url: string | null
  logo_url: string | null
  description: string | null
  current_program: { id: number; name: string; host: string | null; starts_at: string; ends_at: string } | null
  programs: RadioProgram[]
}

export interface NowPlaying { title: string | null; artist: string | null; art: string | null; live: boolean; streamer: string | null }

interface RadioState {
  station: RadioInfo | null
  playing: boolean
  loading: boolean
  error: string | null
  volume: number
  nowPlaying: NowPlaying | null
  setStation: (s: RadioInfo | null) => void
  play: () => Promise<void>
  pause: () => void
  setVolume: (v: number) => void
  setNowPlaying: (n: NowPlaying | null) => void
}

/** Um único <audio> para o app inteiro: o player continua tocando ao navegar entre telas. */
let audio: HTMLAudioElement | null = null
const getAudio = () => {
  if (!audio) {
    audio = new Audio()
    audio.preload = 'none'
  }
  return audio
}

export const useRadioStore = create<RadioState>((set, get) => ({
  station: null,
  playing: false,
  loading: false,
  error: null,
  volume: 0.8,
  nowPlaying: null,
  setStation: (station) => set({ station }),
  // Só toca após toque do usuário (sem reprodução automática)
  play: async () => {
    const s = get().station
    if (!s) return
    const a = getAudio()
    if (a.src !== s.stream_url) a.src = s.stream_url
    a.volume = get().volume
    set({ loading: true, error: null })
    try {
      await a.play()
      set({ playing: true, loading: false })
      void listenStarted()
      a.onpause = () => { listenStopped(); set({ playing: false }) }
      a.onerror = () => { listenStopped(); set({ playing: false, error: 'Transmissão indisponível no momento.' }) }
      if ('mediaSession' in navigator) {
        navigator.mediaSession.setActionHandler('play', () => void get().play())
        navigator.mediaSession.setActionHandler('pause', () => get().pause())
      }
    } catch {
      set({ loading: false, playing: false, error: 'Não foi possível iniciar a rádio.' })
    }
  },
  pause: () => {
    listenStopped()
    getAudio().onerror = null
    getAudio().pause()
    // Libera a conexão do stream ao pausar (rádio ao vivo não tem "continuar de onde parou")
    getAudio().removeAttribute('src')
    getAudio().load()
    set({ playing: false })
  },
  setVolume: (v) => {
    getAudio().volume = v
    set({ volume: v })
  },
  setNowPlaying: (nowPlaying) => {
    set({ nowPlaying })
    const s = get().station
    if ('mediaSession' in navigator && s) {
      navigator.mediaSession.metadata = new MediaMetadata({
        title: nowPlaying?.title ?? s.current_program?.name ?? s.name,
        artist: nowPlaying?.artist ?? s.name,
        album: 'Ônibus da Quebrada',
        artwork: [{ src: nowPlaying?.art ?? s.logo_url ?? '/icons/icon-512.png', sizes: '512x512' }],
      })
    }
  },
}))

/** Lê a API "Now Playing" do AzuraCast (formato público padrão). */
export async function fetchNowPlaying(url: string): Promise<NowPlaying | null> {
  try {
    const r = await fetch(url)
    if (!r.ok) return null
    const d = await r.json()
    const song = d?.now_playing?.song
    return {
      title: song?.title ?? null,
      artist: song?.artist ?? null,
      art: song?.art ?? null,
      live: !!d?.live?.is_live,
      streamer: d?.live?.streamer_name || null,
    }
  } catch {
    return null
  }
}
