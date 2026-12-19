import { RefreshCw, WifiOff } from 'lucide-react'
import { useOnlineStatus } from '@/hooks/useOnlineStatus'
import { useSwStore } from '@/pwa/registerServiceWorker'

/** Avisos globais: sem conexão e nova versão disponível. */
export function AppBanners() {
  const online = useOnlineStatus()
  const { updateReady, applyUpdate } = useSwStore()

  return (
    <div className="pointer-events-none fixed inset-x-0 top-2 z-50 flex flex-col items-center gap-2 px-3">
      {!online && (
        <div role="status" className="pointer-events-auto flex items-center gap-2 rounded-xl bg-ink px-4 py-2 text-sm text-white shadow-lg">
          <WifiOff size={16} /> Sem conexão — mostrando apenas dados salvos
        </div>
      )}
      {updateReady && (
        <button onClick={applyUpdate} className="pointer-events-auto flex items-center gap-2 rounded-xl bg-brand px-4 py-2 text-sm font-semibold text-ink shadow-lg">
          <RefreshCw size={16} /> Nova versão disponível — tocar para atualizar
        </button>
      )}
    </div>
  )
}
