import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import { useAuthStore } from '@/stores/authStore'
import { API_URL } from './api'

let echo: Echo<'reverb'> | null = null

/**
 * Conexão WebSocket com o Laravel Reverb. Retorna null se não configurado (as telas usam polling).
 * Canais privados (company.{id}, user.{id}) são autorizados em /api/v1/broadcasting/auth com o token atual.
 */
export function getEcho(): Echo<'reverb'> | null {
  const key = import.meta.env.VITE_REVERB_APP_KEY
  if (!key) return null
  if (echo) return echo

  ;(window as unknown as { Pusher: typeof Pusher }).Pusher = Pusher
  const scheme = import.meta.env.VITE_REVERB_SCHEME ?? 'https'
  echo = new Echo({
    broadcaster: 'reverb',
    key,
    wsHost: import.meta.env.VITE_REVERB_HOST ?? window.location.hostname,
    wsPort: Number(import.meta.env.VITE_REVERB_PORT ?? 80),
    wssPort: Number(import.meta.env.VITE_REVERB_PORT ?? 443),
    forceTLS: scheme === 'https',
    enabledTransports: ['ws', 'wss'],
    authorizer: (channel: { name: string }) => ({
      authorize: (socketId: string, callback: (error: Error | null, data: { auth: string; channel_data?: string; shared_secret?: string } | null) => void) => {
        const token = useAuthStore.getState().token
        fetch(`${API_URL}/broadcasting/auth`, {
          method: 'POST',
          headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) },
          body: JSON.stringify({ socket_id: socketId, channel_name: channel.name }),
        })
          .then((r) => (r.ok ? r.json() : Promise.reject(new Error(`auth ${r.status}`))))
          .then((data) => callback(null, data))
          .catch((e: Error) => callback(e, null))
      },
    }),
  })
  return echo
}
