// Service worker: guarda só a "casca" do site para abrir sem internet e mostra os avisos do pedido.
// Nunca guarda a API (preço, loja aberta e situação do pedido são sempre buscados na hora) e não lê localização.
const CACHE = 'dl-shell-v1'
const SHELL = ['/', '/index.html', '/favicon.svg', '/manifest.webmanifest']

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(SHELL)).then(() => self.skipWaiting()))
})
self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()))
})
self.addEventListener('fetch', (e) => {
  const req = e.request
  const url = new URL(req.url)
  if (req.method !== 'GET' || url.origin !== self.location.origin) return
  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).catch(() => caches.match('/index.html')))
    return
  }
  if (url.pathname.startsWith('/assets/')) {
    e.respondWith(caches.match(req).then((hit) => hit || fetch(req).then((res) => {
      if (res.ok) { const copy = res.clone(); caches.open(CACHE).then((c) => c.put(req, copy)) }
      return res
    })))
  }
})

self.addEventListener('push', (e) => {
  let d = {}
  try { d = e.data.json() } catch { /* aviso vazio */ }
  e.waitUntil(self.registration.showNotification(d.title || 'Delivery Food da Quebrada', { body: d.body || '', icon: '/icon-192.png', badge: '/icon-192.png', data: { url: d.url || '/' }, tag: d.url || undefined }))
})
self.addEventListener('notificationclick', (e) => {
  e.notification.close()
  // Só abre páginas deste site
  let url = new URL('/', self.location.origin)
  try { const u = new URL(e.notification.data?.url || '/', self.location.origin); if (u.origin === self.location.origin) url = u } catch { /* endereço inválido */ }
  e.waitUntil(self.clients.matchAll({ type: 'window' }).then((list) => {
    const c = list.find((x) => 'focus' in x)
    return c ? c.navigate(url.href).then((w) => (w || c).focus()) : self.clients.openWindow(url.href)
  }))
})
