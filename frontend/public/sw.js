/* Service Worker — Ônibus da Quebrada
 *
 * Responsabilidades: cache do app shell, cache de consultas de linhas/horários (rede primeiro),
 * página offline e atualização controlada (o app pede SKIP_WAITING quando o usuário aceita).
 *
 * NÃO obtém GPS: Service Workers não têm acesso à Geolocation API. O rastreamento só acontece
 * com a tela operacional aberta em primeiro plano.
 * NUNCA serve posições de veículos do cache (/live/ é sempre rede).
 */
const VERSION = 'v0.1.0'
const SHELL_CACHE = `odq-shell-${VERSION}`
const DATA_CACHE = `odq-data-${VERSION}`
const SHELL = ['/', '/index.html', '/offline.html', '/manifest.webmanifest', '/favicon.svg', '/icons/icon-192.png']

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(SHELL_CACHE).then((c) => c.addAll(SHELL)))
})

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k.startsWith('odq-') && ![SHELL_CACHE, DATA_CACHE].includes(k)).map((k) => caches.delete(k))),
    ).then(() => self.clients.claim()),
  )
})

self.addEventListener('message', (event) => {
  if (event.data?.type === 'SKIP_WAITING') self.skipWaiting()
})

const isCacheableApi = (url) => /\/api\/v1\/(lines|municipalities|config)(\/|\?|$)/.test(url.pathname)

self.addEventListener('fetch', (event) => {
  const { request } = event
  if (request.method !== 'GET') return
  const url = new URL(request.url)

  // Tempo real e dados autenticados: sempre rede, sem cache
  if (url.pathname.includes('/api/v1/live/') || url.pathname.includes('/api/v1/operational/') || request.headers.has('Authorization')) {
    return
  }

  // Linhas e horários: rede primeiro, cache como reserva offline
  if (isCacheableApi(url)) {
    event.respondWith(
      fetch(request)
        .then((res) => {
          if (res.ok) {
            const copy = res.clone()
            caches.open(DATA_CACHE).then((c) => c.put(request, copy))
          }
          return res
        })
        .catch(() => caches.match(request).then((hit) => hit || Response.json({ error: 'offline' }, { status: 503 }))),
    )
    return
  }

  // Navegação SPA: rede primeiro, depois shell em cache, depois página offline
  if (request.mode === 'navigate') {
    event.respondWith(
      fetch(request).catch(async () => (await caches.match('/index.html')) || caches.match('/offline.html')),
    )
    return
  }

  // Estáticos do próprio site: cache primeiro
  if (url.origin === self.location.origin) {
    event.respondWith(
      caches.match(request).then(
        (hit) =>
          hit ||
          fetch(request).then((res) => {
            if (res.ok && (url.pathname.startsWith('/assets/') || url.pathname.startsWith('/icons/'))) {
              const copy = res.clone()
              caches.open(SHELL_CACHE).then((c) => c.put(request, copy))
            }
            return res
          }),
      ),
    )
  }
})

// Web Push (Fase 2): estrutura pronta para exibir notificações enviadas pelo backend
self.addEventListener('push', (event) => {
  const data = event.data ? event.data.json() : {}
  event.waitUntil(
    self.registration.showNotification(data.title || 'Ônibus da Quebrada', {
      body: data.body || '',
      icon: '/icons/icon-192.png',
      badge: '/icons/icon-192.png',
      data: { url: data.url || '/alertas' },
    }),
  )
})

self.addEventListener('notificationclick', (event) => {
  event.notification.close()
  event.waitUntil(self.clients.openWindow(event.notification.data?.url || '/'))
})
