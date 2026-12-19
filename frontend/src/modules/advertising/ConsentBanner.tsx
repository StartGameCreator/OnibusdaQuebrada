import { Link } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/services/api'
import { useConsent } from './consent'

/** Pede consentimento para cookies de publicidade só quando o AdSense está configurado. */
export function ConsentBanner() {
  const { ads, set } = useConsent()
  const cfg = useQuery({ queryKey: ['config'], queryFn: () => api<{ adsense_client_id: string | null }>('/config'), staleTime: 3_600_000 })
  if (ads !== null || !cfg.data?.adsense_client_id) return null

  return (
    <div role="dialog" aria-label="Consentimento de cookies" className="fixed inset-x-3 bottom-20 z-50 mx-auto max-w-lg rounded-2xl bg-ink p-4 text-sm text-paper shadow-xl">
      <p>Usamos cookies de parceiros (Google) para exibir anúncios que ajudam a manter o app gratuito. Você pode recusar sem perder nenhuma função. <Link to="/privacidade" className="underline">Saiba mais</Link></p>
      <div className="mt-3 grid grid-cols-2 gap-2">
        <button className="btn bg-white/15" onClick={() => set('denied')}>Recusar</button>
        <button className="btn-primary" onClick={() => set('accepted')}>Aceitar</button>
      </div>
    </div>
  )
}
