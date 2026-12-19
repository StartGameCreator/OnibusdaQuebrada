import { create } from 'zustand'

interface SwState {
  updateReady: ServiceWorker | null
  applyUpdate: () => void
}

/** Atualização controlada: a nova versão só assume quando o usuário toca em "Atualizar". */
export const useSwStore = create<SwState>((_set, get) => ({
  updateReady: null,
  applyUpdate: () => {
    get().updateReady?.postMessage({ type: 'SKIP_WAITING' })
  },
}))

export function registerServiceWorker() {
  if (!('serviceWorker' in navigator) || import.meta.env.DEV) return

  window.addEventListener('load', async () => {
    const reg = await navigator.serviceWorker.register('/sw.js')

    const track = (worker: ServiceWorker | null) => {
      if (!worker) return
      worker.addEventListener('statechange', () => {
        if (worker.state === 'installed' && navigator.serviceWorker.controller) {
          useSwStore.setState({ updateReady: worker })
        }
      })
    }

    if (reg.waiting && navigator.serviceWorker.controller) useSwStore.setState({ updateReady: reg.waiting })
    reg.addEventListener('updatefound', () => track(reg.installing))

    let reloading = false
    navigator.serviceWorker.addEventListener('controllerchange', () => {
      if (reloading) return
      reloading = true
      window.location.reload()
    })

    setInterval(() => reg.update(), 60 * 60 * 1000)
  })
}
