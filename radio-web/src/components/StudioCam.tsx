import { useEffect, useRef, useState } from 'react'
import { ExternalLink, Play, Radio, Video, VideoOff } from 'lucide-react'
import type { NowData, StudioVideo } from '@/types'

/**
 * Janela de vídeo do locutor (câmera do estúdio), no topo da página da rádio.
 * Desktop: logo abaixo do menu superior, centralizada. Celular: de ponta a ponta, no topo do site.
 *
 * O vídeo fica sempre sem som: o áudio do locutor já sai pelo player da rádio (evita som em dobro).
 * Players de fora (YouTube, Vimeo…) só carregam depois do toque, como nos outros sites do ecossistema.
 */
export function StudioCam({ now }: { now: NowData }) {
  const video = now.video ?? null
  const onAir = now.live.is_live ? `Ao vivo com ${now.live.streamer_name ?? 'o locutor'}` : now.current_program?.name ?? 'No ar agora'
  const host = now.current_program?.host && now.current_program.host !== now.live.streamer_name ? now.current_program.host : null

  return (
    <section aria-label="Estúdio ao vivo" className="lg:px-4">
      <div className="relative mx-auto aspect-video w-full overflow-hidden bg-black lg:max-w-3xl lg:rounded-3xl lg:shadow-2xl lg:ring-1 lg:ring-white/10">
        {video?.kind === 'embed' && video.embed_url && <EmbedPlayer video={video} label={onAir} />}
        {video && (video.kind === 'hls' || video.kind === 'file') && video.src && <StreamPlayer video={video} />}
        {video?.kind === 'link' && video.watch_url && <LiveLink video={video} logo={now.logo_url} />}
        {!video && <CameraOff name={now.name} logo={now.logo_url} />}

        {/* Selo do estúdio: sempre por cima, sem tapar os controles do player */}
        <div className="pointer-events-none absolute left-3 top-3 flex max-w-[80%] items-center gap-2 text-xs font-bold uppercase tracking-wider">
          {video
            ? <span className="flex items-center gap-1 rounded-full bg-hype px-2 py-1 text-white shadow"><Radio size={12} /> {video.title || 'Estúdio ao vivo'}</span>
            : <span className="flex items-center gap-1 rounded-full bg-black/60 px-2 py-1 text-neutral-300"><VideoOff size={12} /> Câmera desligada</span>}
        </div>
      </div>
      <p className="mx-auto flex items-center gap-2 px-4 pt-2 text-sm text-neutral-400 lg:max-w-3xl lg:px-1">
        <Video size={14} className="shrink-0 text-brand" />
        <span className="truncate"><b className="text-paper">{onAir}</b>{host ? ` · com ${host}` : ''}</span>
      </p>
    </section>
  )
}

function EmbedPlayer({ video, label }: { video: StudioVideo; label: string }) {
  const [open, setOpen] = useState(false)
  useEffect(() => setOpen(false), [video.embed_url])

  if (open) {
    return (
      <iframe
        src={video.embed_url!}
        title={`Vídeo do estúdio — ${label}`}
        className="absolute inset-0 size-full"
        allow="autoplay; encrypted-media; picture-in-picture; fullscreen"
        referrerPolicy="strict-origin-when-cross-origin"
        allowFullScreen
      />
    )
  }
  return (
    <button onClick={() => setOpen(true)} className="group absolute inset-0 flex flex-col items-center justify-center gap-3 bg-gradient-to-br from-wave/60 via-black to-hype/40 text-white">
      {video.thumbnail_url && <img src={video.thumbnail_url} alt="" className="absolute inset-0 size-full object-cover opacity-50" />}
      <span className="relative flex size-16 items-center justify-center rounded-full bg-brand text-ink shadow-xl transition group-hover:scale-105 sm:size-20"><Play size={32} className="ml-1" /></span>
      <span className="relative text-sm font-semibold sm:text-base">Ver o estúdio ao vivo</span>
      <span className="relative px-4 text-center text-[11px] text-neutral-300">{video.label} · sem som, o áudio é o do player da rádio</span>
    </button>
  )
}

function StreamPlayer({ video }: { video: StudioVideo }) {
  const ref = useRef<HTMLVideoElement>(null)
  const [failed, setFailed] = useState(false)

  useEffect(() => {
    const el = ref.current
    if (!el || !video.src) return
    setFailed(false)
    let destroy: (() => void) | undefined
    let cancelled = false
    const nativeHls = el.canPlayType('application/vnd.apple.mpegurl') !== ''
    if (video.kind === 'file' || nativeHls) {
      el.src = video.src
      void el.play().catch(() => undefined)
    } else {
      // Chrome/Firefox no computador não tocam HLS sozinhos: hls.js só é baixado nesse caso
      void import('hls.js').then(({ default: Hls }) => {
        if (cancelled) return
        if (!Hls.isSupported()) { setFailed(true); return }
        const hls = new Hls({ liveDurationInfinity: true })
        hls.on(Hls.Events.ERROR, (_e, d) => { if (d.fatal) setFailed(true) })
        hls.loadSource(video.src!)
        hls.attachMedia(el)
        void el.play().catch(() => undefined)
        destroy = () => hls.destroy()
      })
    }
    return () => { cancelled = true; destroy?.(); el.removeAttribute('src'); el.load() }
  }, [video.src, video.kind])

  return (
    <>
      <video ref={ref} className="absolute inset-0 size-full object-cover" muted autoPlay playsInline controls onError={() => setFailed(true)} aria-label="Vídeo do estúdio" />
      {failed && (
        <p role="status" className="absolute inset-x-0 bottom-0 bg-black/80 p-3 text-center text-sm text-neutral-200">
          A câmera do estúdio está sem sinal agora. A rádio continua no ar pelo player.
        </p>
      )}
    </>
  )
}

function CameraOff({ name, logo }: { name: string; logo: string | null }) {
  return (
    <div className="hero-gradient absolute inset-0 flex flex-col items-center justify-center gap-3 p-6 text-center">
      <img src={logo ?? '/icons/icon-192.png'} alt="" className="size-16 rounded-2xl object-cover shadow-xl sm:size-24" />
      <p className="text-lg font-extrabold sm:text-2xl">{name}</p>
      <p className="max-w-sm text-xs text-neutral-300 sm:text-sm">A câmera do estúdio aparece aqui quando o locutor estiver no ar com vídeo.</p>
    </div>
  )
}

/** Live em plataforma que não deixa embutir (TikTok): cartão com botão que abre a live lá. */
function LiveLink({ video, logo }: { video: StudioVideo; logo: string | null }) {
  return (
    <div className="absolute inset-0 flex flex-col items-center justify-center gap-3 bg-gradient-to-br from-hype/50 via-black to-wave/50 p-6 text-center text-white">
      <img src={logo ?? '/icons/icon-192.png'} alt="" className="size-14 rounded-2xl object-cover shadow-xl sm:size-20" />
      <p className="text-lg font-extrabold sm:text-2xl">{video.label}</p>
      <a href={video.watch_url!} target="_blank" rel="noopener noreferrer nofollow" className="flex items-center gap-2 rounded-full bg-brand px-5 py-3 font-bold text-ink shadow-xl transition hover:scale-105">
        Assistir no TikTok <ExternalLink size={16} />
      </a>
      <p className="max-w-sm text-[11px] text-neutral-300">O TikTok não deixa mostrar a live dentro de outros sites: ela abre no app ou no site do TikTok. O som da rádio continua aqui no player.</p>
    </div>
  )
}