import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { Bell, X } from 'lucide-react'
import { api } from '@/services/api'
import { hasAlerts, showSystemNotification } from '@/pwa/push'
import type { AppNotificationItem } from '@/types/api'

const SEEN_KEY = 'odq-last-notification'

/**
 * Busca avisos do passageiro a cada 30 s (somente se ele criou algum alerta) e mostra
 * uma faixa no topo + notificação do sistema, se permitida. Funciona sem Web Push.
 */
export function NotificationWatcher() {
  const enabled = hasAlerts()
  const q = useQuery({
    queryKey: ['notifications'],
    queryFn: () => api<{ unread: number; data: AppNotificationItem[] }>('/notifications', { device: true }),
    enabled,
    refetchInterval: 30_000,
  })
  const [toast, setToast] = useState<AppNotificationItem | null>(null)
  const lastSeen = useRef<number>(Number(localStorage.getItem(SEEN_KEY) ?? 0))

  useEffect(() => {
    const newest = q.data?.data.find((n) => !n.read)
    if (!newest || newest.id <= lastSeen.current) return
    lastSeen.current = newest.id
    localStorage.setItem(SEEN_KEY, String(newest.id))
    setToast(newest)
    navigator.vibrate?.([200, 100, 200])
    void showSystemNotification(newest.title, newest.body, newest.data?.url ?? '/alertas')
  }, [q.data])

  if (!toast) return null
  return (
    <div role="alert" className="fixed inset-x-3 top-3 z-50 mx-auto max-w-lg rounded-2xl bg-ink p-4 text-paper shadow-xl">
      <div className="flex items-start gap-3">
        <Bell className="mt-0.5 shrink-0 text-brand" size={20} />
        <div className="min-w-0 flex-1">
          <p className="font-bold">{toast.title}</p>
          <p className="text-sm text-neutral-300">{toast.body}</p>
          {toast.data?.url && <Link to={toast.data.url} onClick={() => setToast(null)} className="mt-1 inline-block text-sm font-semibold text-brand underline">Ver no mapa</Link>}
        </div>
        <button onClick={() => setToast(null)} aria-label="Fechar aviso" className="btn-ghost min-h-9 px-2"><X size={18} /></button>
      </div>
    </div>
  )
}
