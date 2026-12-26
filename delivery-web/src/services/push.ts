import { api } from './api'

const bytes = (b64: string) => { const s = atob(b64.replace(/-/g, '+').replace(/_/g, '/') + '='.repeat((4 - (b64.length % 4)) % 4)); return Uint8Array.from(s, (c) => c.charCodeAt(0)) }
export const pushPossible = () => 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window

export async function pushOn(): Promise<boolean> {
  if (!pushPossible() || Notification.permission !== 'granted') return false
  return !!(await (await navigator.serviceWorker.getRegistration())?.pushManager.getSubscription())
}
/** Liga os avisos neste aparelho. Só é chamado por um toque da pessoa. */
export async function enablePush(key: string) {
  if ((await Notification.requestPermission()) !== 'granted') throw new Error('Os avisos estão bloqueados neste navegador. Libere nas permissões do site.')
  const reg = await navigator.serviceWorker.register('/sw.js')
  await navigator.serviceWorker.ready
  const sub = (await reg.pushManager.getSubscription()) ?? (await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes(key) }))
  await api('/delivery/avisos/aparelho', { method: 'POST', body: sub.toJSON() })
}
export async function disablePush() {
  const sub = await (await navigator.serviceWorker.getRegistration())?.pushManager.getSubscription()
  if (!sub) return
  await api('/delivery/avisos/aparelho', { method: 'DELETE', body: { endpoint: sub.endpoint } }).catch(() => {})
  await sub.unsubscribe()
}
