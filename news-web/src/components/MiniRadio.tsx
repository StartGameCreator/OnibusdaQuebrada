import { Loader2, Pause, Radio } from 'lucide-react'
import { useRadioPlayer } from '@/stores/radioPlayer'
import { GeoConsent } from '@/audience/GeoConsent'
import { ECOSYSTEM } from '@/ecosystem'

/** Barra fixa enquanto a rádio toca no portal (dá para pausar de qualquer página). */
export function MiniRadio() {
  const { playing, loading, stop, error } = useRadioPlayer()
  if (!playing && !loading && !error) return null
  return (
    <div className="fixed inset-x-0 bottom-0 z-40 pb-[env(safe-area-inset-bottom)]">
      <GeoConsent show={playing} className="mx-3 mb-2 sm:mx-auto sm:max-w-md" />
      <div className="mx-auto flex max-w-6xl items-center gap-3 bg-ink px-4 py-2 text-paper sm:rounded-t-xl">
        <Radio size={18} className="shrink-0 text-brand" />
        <a href={`${ECOSYSTEM.radio.url}/?utm_source=noticias`} className="min-w-0 flex-1 truncate text-sm">
          <b>Rádio da Quebrada</b> {error ? `· ${error}` : loading ? '· conectando…' : '· ao vivo enquanto você lê'}
        </a>
        <button onClick={stop} aria-label="Parar a rádio" className="rounded-full p-2 hover:bg-white/10">{loading ? <Loader2 size={18} className="animate-spin" /> : <Pause size={18} />}</button>
      </div>
    </div>
  )
}
