import { Link } from 'react-router'
import { Pause, Radio } from 'lucide-react'
import { useRadioStore } from './radioStore'
import { GeoConsent } from './audience/GeoConsent'

/** Player persistente acima do menu inferior enquanto a rádio estiver tocando. */
export function MiniPlayer() {
  const { station, playing, nowPlaying, pause } = useRadioStore()
  if (!station || !playing) return null
  return (
    <>
    <GeoConsent show className="fixed inset-x-3 bottom-[calc(7rem+env(safe-area-inset-bottom))] z-30 mx-auto max-w-md" />
    <div className="fixed inset-x-0 bottom-[calc(3.5rem+env(safe-area-inset-bottom))] z-30 mx-auto flex max-w-3xl items-center gap-3 bg-ink px-4 py-2 text-paper">
      <Radio size={18} className="shrink-0 text-brand" />
      <Link to="/radio" className="min-w-0 flex-1 truncate text-sm">
        <strong>{station.name}</strong>{nowPlaying?.title ? ` · ${nowPlaying.title}` : ''}
      </Link>
      <button onClick={pause} className="btn-ghost min-h-10 px-2 text-paper" aria-label="Pausar rádio"><Pause size={18} /></button>
    </div>
    </>
  )
}
