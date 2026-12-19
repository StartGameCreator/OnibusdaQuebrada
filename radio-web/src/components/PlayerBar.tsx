import { Loader2, Pause, Play, Volume2 } from 'lucide-react'
import { usePlayer } from '@/stores/playerStore'
import { useNowPlaying } from '@/hooks/useNowPlaying'
import { Equalizer } from './States'

/** Player fixo no rodapé, presente em todas as páginas. */
export function PlayerBar() {
  const { now } = useNowPlaying()
  const { playing, loading, error, volume, toggle, setVolume } = usePlayer()
  const song = now?.now_playing
  const title = now?.live.is_live ? `AO VIVO · ${now.live.streamer_name ?? ''}` : song?.title || now?.current_program?.name || now?.name || 'Rádio da Quebrada'
  const subtitle = now?.live.is_live ? song?.text : song?.artist || (now?.is_online === false ? 'Fora do ar no momento' : 'Toque para ouvir')

  return (
    <div className="border-t border-white/10 bg-ink/95 px-3 py-2 text-paper backdrop-blur-md">
      <div className="mx-auto flex max-w-3xl items-center gap-3">
        <img src={song?.art ?? '/icons/icon-192.png'} alt="" className="size-11 shrink-0 rounded-lg object-cover" />
        <div className="min-w-0 flex-1">
          <p className="flex items-center gap-2 truncate text-sm font-bold">
            {now?.live.is_live && <span className="rounded bg-hype px-1.5 text-[10px] font-extrabold uppercase">Ao vivo</span>}
            <span className="truncate">{title}</span>
          </p>
          <p className="truncate text-xs text-neutral-400">{error ?? subtitle}</p>
        </div>
        <Equalizer active={playing} />
        <label className="hidden items-center gap-1 sm:flex">
          <Volume2 size={16} aria-hidden="true" />
          <input type="range" min={0} max={1} step={0.05} value={volume} onChange={(e) => setVolume(Number(e.target.value))} className="w-20 accent-[#FFD500]" aria-label="Volume" />
        </label>
        <button onClick={toggle} className="grid size-12 shrink-0 place-items-center rounded-full bg-brand text-ink active:scale-95" aria-label={playing ? 'Pausar a rádio' : 'Ouvir a rádio'}>
          {loading ? <Loader2 className="animate-spin" /> : playing ? <Pause /> : <Play className="translate-x-0.5" />}
        </button>
      </div>
    </div>
  )
}
