import type { Play } from '@/services/types'

export interface PlayerState {
  status: 'loading' | 'playing' | 'paused' | 'buffering' | 'ended' | 'error'
  time: number; duration: number | null; volume: number; muted: boolean
  /** Qualidades que a fonte oferece (só HLS com mais de uma); o YouTube escolhe sozinho. */
  qualities: { id: number; label: string }[]; quality: number
  /** Segundos atrás do ponto ao vivo; null quando não dá para saber. */
  behind: number | null
  error?: string; external?: string
}
export interface Engine {
  play(): void; pause(): void; seek(s: number): void; setVolume(v: number): void; setMuted(m: boolean): void
  setQuality(id: number): void; toLive(): void
  /** Tela cheia do próprio vídeo, para o iPhone, que não aceita a do contêiner. */
  nativeFullscreen?(): void
  destroy(): void
}
type Emit = (s: Partial<PlayerState>) => void

/** Volume guardado entre um vídeo e outro. */
const KEY = 'tv-volume'
export const savedVolume = () => { try { const v = JSON.parse(localStorage.getItem(KEY) ?? 'null') as { v: number; m: boolean } | null; return { volume: typeof v?.v === 'number' ? Math.min(1, Math.max(0, v.v)) : 1, muted: !!v?.m } } catch { return { volume: 1, muted: false } } }
export const keepVolume = (v: number, m: boolean) => { try { localStorage.setItem(KEY, JSON.stringify({ v, m })) } catch { /* modo privado */ } }

/** Arquivo MP4 ou lista HLS no elemento de vídeo do navegador. O arquivo vem direto da fonte, nunca pelo servidor do site. */
function fileEngine(box: HTMLElement, src: Play, start: number, emit: Emit): Engine {
  const v = document.createElement('video')
  v.playsInline = true
  v.preload = 'metadata'
  v.className = 'size-full bg-black object-contain'
  v.tabIndex = -1
  box.replaceChildren(v)
  const vol = savedVolume()
  v.volume = vol.volume; v.muted = vol.muted
  let dead = false
  let hls: import('hls.js').default | null = null
  const fail = (error: string) => { if (!dead) emit({ status: 'error', error }) }
  const live = src.live
  const edge = () => (hls?.liveSyncPosition ?? (v.seekable.length ? v.seekable.end(v.seekable.length - 1) : null))
  const on = <K extends keyof HTMLVideoElementEventMap>(k: K, f: () => void) => v.addEventListener(k, () => { if (!dead) f() })
  on('playing', () => emit({ status: 'playing' }))
  on('pause', () => { if (!v.ended) emit({ status: 'paused' }) })
  on('waiting', () => emit({ status: 'buffering' }))
  on('ended', () => emit({ status: 'ended' }))
  on('durationchange', () => emit({ duration: Number.isFinite(v.duration) ? v.duration : null }))
  on('volumechange', () => { keepVolume(v.volume, v.muted); emit({ volume: v.volume, muted: v.muted }) })
  on('timeupdate', () => { const e = live ? edge() : null; emit({ time: v.currentTime, behind: e === null ? null : Math.max(0, e - v.currentTime) }) })
  on('error', () => { if (v.error && !hls) fail(v.error.code === 4 ? 'Este aparelho não conseguiu abrir o vídeo, ou o arquivo saiu do ar.' : 'A conexão com o vídeo caiu. Tente de novo.') })
  let seeked = false
  on('loadedmetadata', () => { if (!seeked && start > 0 && !live) v.currentTime = Math.min(start, Math.max(0, v.duration - 2)); seeked = true })
  const play = () => { void v.play().catch((e: Error) => { if (!dead && e.name === 'NotAllowedError') emit({ status: 'paused' }) }) }

  if (src.provider === 'hls') {
    void import('hls.js').then(({ default: Hls }) => {
      if (dead) return
      if (!Hls.isSupported()) {
        if (!v.canPlayType('application/vnd.apple.mpegurl')) return fail('Este navegador não abre este tipo de transmissão. Tente em outro aparelho.')
        v.src = src.ref; play(); return
      }
      hls = new Hls({ startPosition: live ? -1 : start || -1, capLevelToPlayerSize: true })
      let recovered = 0, retries = 0
      hls.on(Hls.Events.MANIFEST_PARSED, (_e, d) => {
        const q = d.levels.map((l, id) => ({ id, label: l.height ? `${l.height}p` : `${Math.round(l.bitrate / 1000)} kbps`, h: l.height || l.bitrate })).sort((a, b) => b.h - a.h)
        emit({ qualities: q.length > 1 ? q.map(({ id, label }) => ({ id, label })) : [], quality: -1 })
        play()
      })
      hls.on(Hls.Events.FRAG_LOADED, () => { retries = 0 })
      hls.on(Hls.Events.ERROR, (_e, d) => {
        if (!d.fatal || dead) return
        if (d.type === Hls.ErrorTypes.MEDIA_ERROR && recovered++ < 2) return hls!.recoverMediaError()
        if (d.type === Hls.ErrorTypes.NETWORK_ERROR && retries++ < 4) { emit({ status: 'buffering' }); window.setTimeout(() => { if (!dead) hls?.loadSource(src.ref) }, 2500 * retries); return }
        fail(live ? 'O sinal da transmissão caiu. Tente de novo em alguns instantes.' : 'Não foi possível carregar o vídeo.')
      })
      hls.loadSource(src.ref)
      hls.attachMedia(v)
    }).catch(() => fail('Não foi possível abrir o player. Recarregue a página.'))
  } else { v.src = src.ref; play() }

  return {
    play, pause: () => v.pause(),
    seek: (s) => { v.currentTime = Math.max(0, Number.isFinite(v.duration) ? Math.min(s, v.duration) : s) },
    setVolume: (x) => { v.muted = x === 0; v.volume = x }, setMuted: (m) => { v.muted = m },
    setQuality: (id) => { if (hls) { hls.currentLevel = id; emit({ quality: id }) } },
    toLive: () => { const e = edge(); if (e !== null) v.currentTime = e; play() },
    nativeFullscreen: () => (v as HTMLVideoElement & { webkitEnterFullscreen?: () => void }).webkitEnterFullscreen?.(),
    destroy: () => { dead = true; hls?.destroy(); v.pause(); v.removeAttribute('src'); v.load(); v.remove() },
  }
}

interface YtPlayer {
  playVideo(): void; pauseVideo(): void; seekTo(s: number, ahead: boolean): void; setVolume(v: number): void; getVolume(): number; mute(): void; unMute(): void; isMuted(): boolean
  getCurrentTime(): number; getDuration(): number; destroy(): void
}
interface YtApi { Player: new (el: HTMLElement, o: object) => YtPlayer }
let ytApi: Promise<YtApi> | null = null
/** Script oficial do player do YouTube. Só é buscado depois que a pessoa toca em Assistir. */
const youtubeApi = () => (ytApi ??= new Promise<YtApi>((ok, no) => {
  const w = window as unknown as { YT?: YtApi; onYouTubeIframeAPIReady?: () => void }
  if (w.YT?.Player) return ok(w.YT)
  const bad = () => { ytApi = null; no(new Error('yt')) }
  const t = window.setTimeout(bad, 15_000)
  w.onYouTubeIframeAPIReady = () => { window.clearTimeout(t); ok(w.YT!) }
  document.head.append(Object.assign(document.createElement('script'), { src: 'https://www.youtube.com/iframe_api', async: true, onerror: () => { window.clearTimeout(t); bad() } }))
}))

const YT_ERRORS: Record<number, string> = { 2: 'O endereço deste vídeo não é válido.', 5: 'O YouTube não conseguiu tocar este vídeo aqui.', 100: 'Este vídeo foi removido ou ficou privado no YouTube.', 101: 'O dono deste vídeo só permite assistir no YouTube.', 150: 'O dono deste vídeo só permite assistir no YouTube.' }

/** Player oficial do YouTube, com os controles dele e sem nada por cima. A nossa barra fica embaixo do vídeo. */
function youtubeEngine(box: HTMLElement, src: Play, start: number, emit: Emit): Engine {
  const slot = document.createElement('div')
  box.replaceChildren(slot)
  let p: YtPlayer | null = null, dead = false, tick = 0
  const external = `https://www.youtube.com/watch?v=${encodeURIComponent(src.ref)}`
  const fail = (error: string, link = true) => { if (!dead) emit({ status: 'error', error, external: link ? external : undefined }) }
  youtubeApi().then((yt) => {
    if (dead) return
    const vol = savedVolume()
    new yt.Player(slot, {
      width: '100%', height: '100%', videoId: src.ref, host: 'https://www.youtube-nocookie.com',
      playerVars: { autoplay: 1, controls: 1, playsinline: 1, rel: 0, hl: 'pt-BR', start: src.live ? undefined : Math.floor(start) || undefined, origin: window.location.origin },
      events: {
        onReady: (e: { target: YtPlayer }) => {
          if (dead) return e.target.destroy()
          p = e.target
          p.setVolume(vol.volume * 100); if (vol.muted) p.mute()
          p.playVideo()
          tick = window.setInterval(() => {
            if (!p) return
            const d = p.getDuration()
            emit({ time: p.getCurrentTime() || 0, duration: src.live ? null : d || null, volume: p.getVolume() / 100, muted: p.isMuted() })
          }, 500)
        },
        // -1 não iniciado, 0 fim, 1 tocando, 2 pausado, 3 carregando, 5 pronto
        onStateChange: (e: { data: number }) => { const s = ({ [-1]: 'paused', 0: 'ended', 1: 'playing', 2: 'paused', 3: 'buffering', 5: 'paused' } as const)[e.data as 0]; if (s && !dead) emit({ status: s }) },
        onError: (e: { data: number }) => fail(YT_ERRORS[e.data] ?? 'O YouTube não conseguiu tocar este vídeo.'),
      },
    })
  }).catch(() => fail('Não foi possível falar com o YouTube. Confira a internet ou o bloqueador de anúncios e tente de novo.'))
  const keep = () => { if (p) keepVolume(p.getVolume() / 100, p.isMuted()) }
  return {
    play: () => p?.playVideo(), pause: () => p?.pauseVideo(), seek: (s) => p?.seekTo(s, true),
    setVolume: (v) => { if (!p) return; p.setVolume(v * 100); if (v > 0) p.unMute(); else p.mute(); keepVolume(v, v === 0); emit({ volume: v, muted: v === 0 }) },
    setMuted: (m) => { if (!p) return; if (m) p.mute(); else p.unMute(); emit({ muted: m }); window.setTimeout(keep, 200) },
    setQuality: () => {}, toLive: () => { p?.seekTo(p.getDuration(), true); p?.playVideo() },
    destroy: () => { dead = true; window.clearInterval(tick); try { p?.destroy() } catch { /* já saiu da tela */ } box.replaceChildren() },
  }
}

export const createEngine = (box: HTMLElement, src: Play, start: number, emit: Emit): Engine => (src.provider === 'youtube' ? youtubeEngine : fileEngine)(box, src, start, emit)
