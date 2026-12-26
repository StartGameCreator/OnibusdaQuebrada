import { useCallback, useEffect, useRef, useState, type CSSProperties, type KeyboardEvent, type ReactNode } from 'react'
import { ExternalLink, Loader2, Maximize, Minimize, Pause, Play as PlayIcon, RotateCcw, RotateCw, SkipForward, Volume2, VolumeX } from 'lucide-react'
import { API_URL, ApiError, api } from '@/services/api'
import { clock } from '@/services/format'
import { savePosition } from '@/services/myTv'
import type { Play } from '@/services/types'
import { createEngine, savedVolume, type Engine, type PlayerState } from './engines'

interface Props {
  /** O que tocar. O endereço do vídeo é pedido ao servidor na hora, e só vem se estiver no ar. */
  what: { episode: number; slot?: number } | { stream: number }
  title: string; subtitle?: string | null; art?: string | null
  /** Ponto de partida (continuar assistindo). O ponto da grade, quando houver, vem do servidor e vale mais. */
  start?: number
  onNext?: () => void
  /** Tela mostrada quando o vídeo termina. */
  end?: ReactNode
}
const BEAT = 15_000
const idle = (): PlayerState => ({ status: 'loading', time: 0, duration: null, ...savedVolume(), qualities: [], quality: -1, behind: null })

/** Player único da TV: YouTube, MP4 e HLS com a mesma barra, usável por mouse, toque, teclado e controle remoto. */
export function Player({ what, title, subtitle, art, start = 0, onNext, end }: Props) {
  const root = useRef<HTMLDivElement>(null)
  const screen = useRef<HTMLDivElement>(null)
  const engine = useRef<Engine | null>(null)
  const [src, setSrc] = useState<Play | null>(null)
  const [s, setS] = useState<PlayerState>(idle)
  const [round, setRound] = useState(0)
  const [full, setFull] = useState(false)
  const [quiet, setQuiet] = useState(false)
  const now = useRef(s); now.current = s
  const from = useRef(start)
  const key = 'stream' in what ? `s${what.stream}` : `e${what.episode}:${what.slot ?? ''}`
  const live = 'stream' in what

  // Abre a reprodução e monta o player da fonte
  useEffect(() => {
    let off = false
    setS(idle()); setSrc(null)
    const body = live ? { stream: (what as { stream: number }).stream } : what
    api<{ data: Play }>('/tv/assistir', { method: 'POST', body, auth: false }).then(({ data }) => {
      if (off || !screen.current) return
      setSrc(data)
      setS((x) => ({ ...x, duration: data.duration }))
      const mount = document.createElement('div')
      mount.className = 'size-full [&>iframe]:size-full'
      screen.current.replaceChildren(mount)
      engine.current = createEngine(mount, data, data.offset ?? from.current, (p) => { if (!off) setS((x) => ({ ...x, ...p })) })
    }).catch((e: Error) => { if (!off) setS((x) => ({ ...x, status: 'error', error: e instanceof ApiError ? e.message : 'Sem conexão com a TV. Confira a internet e tente de novo.' })) })
    return () => { off = true; engine.current?.destroy(); engine.current = null }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [key, round])

  // Tempo assistido: só conta com o vídeo andando; vai ao servidor em somas, sem dizer quem é
  useEffect(() => {
    if (!src) return
    let token = src.token, watched = 0, last = performance.now(), sentPos = -1
    const count = () => { const t = performance.now(); if (now.current.status === 'playing') watched += Math.min(5, (t - last) / 1000); last = t }
    const body = () => ({ watched: Math.floor(watched), position: Math.floor(now.current.time), duration: now.current.duration ? Math.max(1, Math.round(now.current.duration)) : undefined })
    const keep = () => { if (!live && now.current.time !== sentPos) { sentPos = now.current.time; savePosition((what as { episode: number }).episode, now.current.time, now.current.duration) } }
    const send = () => {
      count()
      if (watched < 1) return
      const b = body(); watched -= b.watched
      keep()
      void api(`/tv/assistir/${token}`, { method: 'POST', body: b, auth: false }).catch((e) => {
        // Ficou pausado por muito tempo: abre outra contagem e segue
        if (e instanceof ApiError && e.status === 410) void api<{ data: Play }>('/tv/assistir', { method: 'POST', body: what, auth: false }).then((r) => { token = r.data.token }).catch(() => {})
      })
    }
    const leave = () => {
      count()
      if (watched >= 1) { const b = body(); watched -= b.watched; void fetch(`${API_URL}/tv/assistir/${token}`, { method: 'POST', keepalive: true, headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(b) }).catch(() => {}) }
      keep()
    }
    const a = window.setInterval(count, 1000), b = window.setInterval(send, BEAT)
    window.addEventListener('pagehide', leave)
    return () => { window.clearInterval(a); window.clearInterval(b); window.removeEventListener('pagehide', leave); leave() }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [src])

  const toggle = useCallback(() => {
    const st = now.current.status
    if (st === 'playing' || st === 'buffering') engine.current?.pause()
    else if (st === 'paused') engine.current?.play()
  }, [])
  const seek = useCallback((t: number) => { engine.current?.seek(t); setS((x) => ({ ...x, time: Math.max(0, t) })) }, [])
  const again = () => { from.current = 0; setRound((r) => r + 1) }
  const retry = () => { from.current = now.current.time || from.current; setRound((r) => r + 1) }
  const fullscreen = useCallback(() => {
    const el = root.current
    if (document.fullscreenElement) void document.exitFullscreen()
    else if (el?.requestFullscreen) void el.requestFullscreen().catch(() => engine.current?.nativeFullscreen?.())
    else engine.current?.nativeFullscreen?.()
  }, [])

  // Tela cheia: a barra some depois de 4 segundos sem mexer e volta no primeiro toque ou tecla
  useEffect(() => {
    const change = () => { const on = document.fullscreenElement === root.current; setFull(on); if (on) root.current?.querySelector<HTMLElement>('[data-play]')?.focus() }
    document.addEventListener('fullscreenchange', change)
    return () => document.removeEventListener('fullscreenchange', change)
  }, [])
  const playing = s.status === 'playing'
  useEffect(() => {
    if (!full || !playing) { setQuiet(false); return }
    let t = 0
    let hidden = false
    const el = root.current!
    // A barra escondida perde o foco: ele fica no player e volta para o botão quando a barra reaparece
    const hide = () => { hidden = true; el.focus(); setQuiet(true) }
    const wake = (e?: Event) => {
      window.clearTimeout(t); t = window.setTimeout(hide, 4000)
      if (!hidden) return
      hidden = false
      setQuiet(false)
      if (e?.type === 'keydown') { e.preventDefault(); e.stopPropagation() }   // a primeira tecla só traz a barra de volta
      window.setTimeout(() => el.querySelector<HTMLElement>('[data-play]')?.focus())
    }
    wake()
    const evs = ['pointermove', 'pointerdown', 'keydown'] as const
    evs.forEach((k) => el.addEventListener(k, wake))
    return () => { window.clearTimeout(t); evs.forEach((k) => el.removeEventListener(k, wake)) }
  }, [full, playing])

  // Botões do fone, do teclado e do controle remoto
  useEffect(() => {
    const ms = navigator.mediaSession
    if (ms && 'MediaMetadata' in window) {
      ms.metadata = new MediaMetadata({ title, artist: subtitle || 'TV da Quebrada', artwork: art ? [{ src: art }] : [] })
      const acts: [MediaSessionAction, (() => void) | null][] = [['play', () => engine.current?.play()], ['pause', () => engine.current?.pause()], ['nexttrack', onNext ?? null]]
      acts.forEach(([a, f]) => { try { ms.setActionHandler(a, f) } catch { /* ação não aceita aqui */ } })
      return () => { ms.metadata = null; acts.forEach(([a]) => { try { ms.setActionHandler(a, null) } catch { /* idem */ } }) }
    }
  }, [title, subtitle, art, onNext])
  useEffect(() => {
    const k = (e: globalThis.KeyboardEvent) => {
      const code = e.keyCode   // teclas de TVs Tizen e webOS
      if (e.key === 'MediaPlayPause' || code === 10252) toggle()
      else if (e.key === 'MediaPlay' || code === 415) engine.current?.play()
      else if (e.key === 'MediaPause' || e.key === 'MediaStop' || code === 19 || code === 413) engine.current?.pause()
      else return
      e.preventDefault()
    }
    document.addEventListener('keydown', k)
    return () => document.removeEventListener('keydown', k)
  }, [toggle])
  const onKey = (e: KeyboardEvent) => {
    if (e.ctrlKey || e.metaKey || e.altKey) return
    const k = e.key.toLowerCase()
    if (k === 'f') fullscreen()
    else if (k === 'm') engine.current?.setMuted(!s.muted)
    else if (k === 'k') toggle()
    else return
    e.preventDefault()
  }

  const max = s.duration ?? 0
  const at = max ? Math.min(100, (s.time / max) * 100) : 0
  const ended = s.status === 'ended'
  const b = 'grid size-11 shrink-0 sm:size-12 place-items-center rounded-lg hover:bg-white/15'
  return (
    <div ref={root} onKeyDown={onKey} tabIndex={-1} role="group" aria-label={`Player: ${title}`} className={`player overflow-hidden outline-none rounded-xl bg-black ${quiet ? 'player-idle' : ''}`}>
      <div className="player-screen relative aspect-video max-h-[calc(100dvh-12rem)] w-full bg-black">
        <div ref={screen} className={`absolute inset-0 ${ended || s.status === 'error' ? 'hidden' : ''}`} />
        {/* Antes de a fonte aparecer; nunca por cima do vídeo */}
        {!src && s.status === 'loading' && <div className="absolute inset-0 grid place-items-center" role="status"><Loader2 className="size-12 animate-spin text-brand" aria-hidden /><span className="sr-only">Carregando o vídeo…</span></div>}
        {s.status === 'error' && (
          <div className="absolute inset-0 grid place-items-center p-6 text-center" role="alert">
            <div><p className="mx-auto max-w-md text-lg font-semibold">{s.error}</p>
              <div className="mt-5 flex flex-wrap justify-center gap-3"><button type="button" onClick={retry} className="btn-primary">Tentar de novo</button>{s.external && <a href={s.external} target="_blank" rel="noopener" className="btn-soft"><ExternalLink size={18} /> Abrir no YouTube</a>}</div></div>
          </div>
        )}
        {ended && <div className="absolute inset-0 grid place-items-center overflow-y-auto p-4 text-center"><div>{end}<button type="button" onClick={again} className="btn-soft mt-3"><RotateCcw size={18} /> Ver de novo</button></div></div>}
      </div>
      <div className="player-bar bg-panel px-2 pb-2 pt-1 sm:px-4">
        {!live && (
          <div data-keys="x" className="flex items-center gap-3 px-2 text-sm tabular-nums">
            <span aria-hidden>{clock(s.time)}</span>
            <input type="range" className="seek min-w-0 flex-1" style={{ '--at': `${at}%` } as CSSProperties} min={0} max={Math.max(1, Math.floor(max))} step={1} value={Math.min(Math.floor(s.time), Math.max(1, Math.floor(max)))} disabled={!max || !src || ended}
              onKeyDown={(e) => { if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') { e.preventDefault(); seek(Math.min(max, s.time + (e.key === 'ArrowRight' ? 10 : -10))) } }}
              onChange={(e) => seek(Number(e.target.value))} aria-label="Ponto do vídeo" aria-valuetext={`${clock(s.time)} de ${clock(max)}`} />
            <span aria-label={`Duração: ${clock(max)}`}>{max ? clock(max) : '--:--'}</span>
          </div>
        )}
        <div className="flex flex-wrap items-center gap-x-1">
          <button type="button" data-play data-first onClick={toggle} disabled={ended || s.status === 'error'} aria-busy={!src} aria-label={playing || s.status === 'buffering' ? 'Pausar' : 'Reproduzir'} className={`${b} disabled:opacity-40`}>
            {s.status === 'buffering' || (s.status === 'loading' && src) ? <Loader2 className="animate-spin" /> : playing ? <Pause fill="currentColor" /> : <PlayIcon fill="currentColor" />}
          </button>
          {!live && <><button type="button" onClick={() => seek(s.time - 10)} disabled={!max} aria-label="Voltar 10 segundos" className={`${b} disabled:opacity-40`}><RotateCcw size={22} /></button><button type="button" onClick={() => seek(Math.min(max, s.time + 10))} disabled={!max} aria-label="Avançar 10 segundos" className={`${b} disabled:opacity-40`}><RotateCw size={22} /></button></>}
          {onNext && <button type="button" onClick={onNext} aria-label="Próximo episódio" className={b}><SkipForward size={22} /></button>}
          <button type="button" onClick={() => engine.current?.setMuted(!s.muted)} disabled={!src} aria-pressed={s.muted} aria-label={s.muted ? 'Ligar o som' : 'Tirar o som'} className={b}>{s.muted || s.volume === 0 ? <VolumeX size={22} /> : <Volume2 size={22} />}</button>
          <span data-keys="x" className="hidden items-center pointer-fine:flex"><input type="range" className="seek w-24" style={{ '--at': `${(s.muted ? 0 : s.volume) * 100}%` } as CSSProperties} min={0} max={100} step={5} value={Math.round((s.muted ? 0 : s.volume) * 100)} onChange={(e) => engine.current?.setVolume(Number(e.target.value) / 100)} disabled={!src} aria-label="Volume" /></span>
          {live && (s.behind !== null && s.behind > 20
            ? <button type="button" onClick={() => engine.current?.toLive()} className="btn-soft btn-sm ml-1">Voltar ao vivo</button>
            : <span className="ml-2 inline-flex items-center gap-1.5 rounded bg-live px-2 py-0.5 text-sm font-bold"><span className="size-2 rounded-full bg-white" /> Ao vivo</span>)}
          <p className="order-last w-full min-w-0 truncate px-2 text-sm sm:order-none sm:w-auto sm:flex-1"><b>{title}</b>{subtitle && <span className="text-muted"> · {subtitle}</span>}</p>
          {s.qualities.length > 1 && (
            <label className="ml-auto flex items-center"><span className="sr-only">Qualidade</span>
              <select value={s.quality} onChange={(e) => engine.current?.setQuality(Number(e.target.value))} className="h-11 rounded-lg bg-panel-2 px-2 text-sm font-semibold"><option value={-1}>Auto</option>{s.qualities.map((q) => <option key={q.id} value={q.id}>{q.label}</option>)}</select></label>
          )}
          <button type="button" onClick={fullscreen} disabled={!src} aria-label={full ? 'Sair da tela cheia' : 'Tela cheia'} className={`${b} ${s.qualities.length > 1 ? '' : 'ml-auto sm:ml-0'}`}>{full ? <Minimize size={22} /> : <Maximize size={22} />}</button>
        </div>
      </div>
    </div>
  )
}
