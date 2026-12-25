import { api } from '@/services/api'

const urlBase64ToUint8Array = (base64: string) => {
  const padding = '='.repeat((4 - (base64.length % 4)) % 4)
  const raw = atob((base64 + padding).replace(/-/g, '+').replace(/_/g, '/'))
  return Uint8Array.from([...raw].map((c) => c.charCodeAt(0)))
}

export type PushResult = 'subscribed' | 'in_app_only' | 'denied' | 'unsupported'

/**
 * Pede permissão de notificação. Com chave VAPID no servidor, assina Web Push (avisa mesmo com o app
 * fechado). Sem ela, as notificações aparecem com o app aberto (e no sistema, se permitido).
 * No iPhone, Web Push só funciona com o app instalado na Tela de Início (iOS 16.4+).
 */
export async function enableNotifications(): Promise<PushResult> {
  if (!('Notification' in window)) return 'unsupported'
  const permission = await Notification.requestPermission()
  if (permission !== 'granted') return 'denied'

  if (!('serviceWorker' in navigator) || !('PushManager' in window)) return 'in_app_only'
  const config = await api<{ webpush_public_key: string | null }>('/config').catch(() => null)
  if (!config?.webpush_public_key) return 'in_app_only'

  const reg = await navigator.serviceWorker.ready
  const sub =
    (await reg.pushManager.getSubscription()) ??
    (await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlBase64ToUint8Array(config.webpush_public_key) }))
  const json = sub.toJSON()
  await api('/push-subscriptions', { method: 'POST', device: true, body: { endpoint: json.endpoint, keys: json.keys } })
  return 'subscribed'
}

/** Mostra notificação do sistema quando o app está aberto e a permissão foi dada. */
export async function showSystemNotification(title: string, body: string, url = '/', tag?: string) {
  if (!('Notification' in window) || Notification.permission !== 'granted') return
  const reg = await navigator.serviceWorker?.getRegistration()
  if (reg) await reg.showNotification(title, { body, tag, icon: '/icons/icon-192.png', data: { url } })
  else new Notification(title, { body, tag, icon: '/icons/icon-192.png' })
}

const HAS_ALERTS_KEY = 'odq-has-alerts'
export const markHasAlerts = () => {
  try { localStorage.setItem(HAS_ALERTS_KEY, '1') } catch { /* sem armazenamento */ }
}
export const hasAlerts = () => {
  try { return localStorage.getItem(HAS_ALERTS_KEY) === '1' } catch { return false }
}
