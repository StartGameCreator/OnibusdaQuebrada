import { useState } from 'react'

/** Posição lida uma vez, só quando a pessoa toca no botão, e arredondada (~100 m). Não fica guardada. */
export function useNear() {
  const [me, setMe] = useState<{ lat: number; lng: number } | null>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const locate = () => {
    if (!navigator.geolocation) { setError('Este navegador não informa a localização. Use o filtro de bairro.'); return }
    setBusy(true); setError(null)
    navigator.geolocation.getCurrentPosition(
      (p) => { setBusy(false); setMe({ lat: Math.round(p.coords.latitude * 1000) / 1000, lng: Math.round(p.coords.longitude * 1000) / 1000 }) },
      (e) => { setBusy(false); setError(e.code === 1 ? 'A localização está bloqueada neste navegador. Libere nas permissões do site ou filtre pelo bairro.' : 'Não consegui achar a sua localização agora. Tente de novo ou filtre pelo bairro.') },
      { enableHighAccuracy: false, timeout: 12_000, maximumAge: 60_000 },
    )
  }
  return { me, busy, error, locate, clear: () => setMe(null) }
}
