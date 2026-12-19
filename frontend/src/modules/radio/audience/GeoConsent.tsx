import { useState, useSyncExternalStore } from 'react'
import { MapPin, X } from 'lucide-react'
import { getGeoChoice, setGeoChoice, subscribeGeoChoice } from './listenTracker'

const useGeoChoice = () => useSyncExternalStore(subscribeGeoChoice, getGeoChoice, () => null)

/**
 * Pedido de localização da rádio (arquivo idêntico nos três sites). Aparece só enquanto a rádio
 * toca e só se o ouvinte ainda não respondeu. "Agora não" vale até ele mudar na página de
 * privacidade. O navegador ainda pede a própria permissão depois do "Pode usar".
 */
export function GeoConsent({ show, className = '' }: { show: boolean; className?: string }) {
  const choice = useGeoChoice()
  const [hidden, setHidden] = useState(false)
  if (!show || choice !== null || hidden) return null
  return (
    <div role="region" aria-label="Localização para a audiência da rádio" className={`rounded-2xl bg-ink p-4 text-sm text-paper shadow-xl ring-1 ring-white/10 ${className}`}>
      <div className="flex items-start gap-3">
        <MapPin className="mt-0.5 shrink-0 text-brand" size={20} />
        <div className="min-w-0 flex-1">
          <p className="font-bold">De qual quebrada você está ouvindo?</p>
          <p className="mt-1 text-neutral-300">Se você deixar, a rádio usa sua região aproximada (cerca de 1 km, nunca o endereço) para saber onde está a audiência. Não identificamos você.</p>
          <div className="mt-3 flex flex-wrap gap-2">
            <button onClick={() => setGeoChoice('granted')} className="rounded-lg bg-brand px-3 py-2 font-bold text-ink">Pode usar</button>
            <button onClick={() => setGeoChoice('denied')} className="rounded-lg bg-white/10 px-3 py-2 font-semibold">Agora não</button>
          </div>
        </div>
        <button onClick={() => setHidden(true)} aria-label="Fechar e perguntar depois" className="rounded-full p-1 hover:bg-white/10"><X size={16} /></button>
      </div>
    </div>
  )
}

/** Para a página de privacidade: ver e mudar a escolha a qualquer momento. */
export function GeoConsentToggle() {
  const choice = useGeoChoice()
  return (
    <div className="flex flex-wrap items-center gap-3 rounded-xl border border-neutral-500/30 p-3 text-sm">
      <MapPin size={18} className="shrink-0" />
      <span className="min-w-0 flex-1">Localização aproximada para a audiência da rádio: <b>{choice === 'granted' ? 'permitida' : choice === 'denied' ? 'não permitida' : 'ainda não respondida'}</b></span>
      {choice === 'granted'
        ? <button onClick={() => setGeoChoice('denied')} className="rounded-lg bg-ink px-3 py-1.5 font-semibold text-paper">Parar de usar</button>
        : <button onClick={() => setGeoChoice('granted')} className="rounded-lg bg-brand px-3 py-1.5 font-semibold text-ink">Permitir</button>}
    </div>
  )
}
