import { useState } from 'react'
import { Play } from 'lucide-react'
import { isTrustedEmbed, type VideoInfo } from './videoEmbed'

/**
 * Vídeo do YouTube ou do Facebook dentro da página. Mostra a capa com botão de play e só
 * carrega o iframe do provedor quando o leitor toca (página mais leve e sem cookies de
 * terceiros antes do clique). Mantenha este arquivo idêntico em frontend/ e news-web/.
 */
export function VideoPlayer({ video, poster, title, autoLoad = false }: { video: VideoInfo; poster?: string | null; title: string; autoLoad?: boolean }) {
  const [on, setOn] = useState(autoLoad)
  if (!isTrustedEmbed(video.embed_url)) return null
  const vertical = video.provider === 'facebook' && video.watch_url.includes('/reel/')
  const img = poster ?? video.thumbnail_url
  const src = video.embed_url + (video.provider === 'youtube' && !autoLoad ? '&autoplay=1' : '')

  return (
    <div className={`relative overflow-hidden rounded-2xl bg-ink ${vertical ? 'mx-auto aspect-[9/16] max-w-sm' : 'aspect-video w-full'}`}>
      {on ? (
        <iframe
          src={src}
          title={title}
          className="absolute inset-0 size-full border-0"
          loading="lazy"
          allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
          allowFullScreen
          referrerPolicy="strict-origin-when-cross-origin"
        />
      ) : (
        <button type="button" onClick={() => setOn(true)} className="group absolute inset-0 grid place-items-center" aria-label={`Assistir: ${title}`}>
          {img && <img src={img} alt="" className="absolute inset-0 size-full object-cover opacity-80 transition-opacity group-hover:opacity-100" loading="lazy" />}
          <span className="relative grid size-20 place-items-center rounded-full bg-brand text-ink shadow-xl transition-transform group-hover:scale-110"><Play size={36} className="translate-x-0.5" /></span>
          <span className="absolute bottom-3 left-3 right-3 flex items-center justify-between text-xs text-white drop-shadow">
            <span>{video.is_live ? <b className="rounded bg-alert px-1.5 uppercase">Ao vivo</b> : 'Vídeo'}</span>
            <span>Reproduzido pelo {video.provider === 'youtube' ? 'YouTube' : 'Facebook'}</span>
          </span>
        </button>
      )}
    </div>
  )
}
