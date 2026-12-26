const offlinePage = '/pwa/offline.html'
const offlineCache = 'madhive-offline'
const appearanceAssets = ['/design-system/tokens.css', '/design-system/themes.css', '/design-system/appearance.js']
const appPages = new Set(['/', '/login', '/piloto', '/discovery'])

self.addEventListener('install', event => {
  event.waitUntil(
    caches.open(offlineCache).then(cache =>
      cache.addAll([offlinePage, ...appearanceAssets].map(path => new Request(path, { cache: 'reload' })))
    )
  )
})

self.addEventListener('fetch', event => {
  const { request } = event
  const url = new URL(request.url)

  if (request.method === 'GET' && url.origin === self.location.origin && appearanceAssets.includes(url.pathname)) {
    // As páginas usam URLs versionadas. A página offline precisa de uma cópia por caminho.
    const online = fetch(request)
    if (url.searchParams.has('v')) {
      event.waitUntil(online.then(response => {
        if (!response.ok || response.redirected) return
        const copy = response.clone()
        return caches.open(offlineCache).then(cache => cache.put(url.pathname, copy))
      }).catch(() => {
        // Sem rede ou espaço, a cópia anterior continua disponível.
      }))
    }
    event.respondWith(online.catch(() => caches.open(offlineCache).then(cache => cache.match(url.pathname))))
    return
  }

  if (request.mode !== 'navigate' || request.method !== 'GET' ||
      url.origin !== self.location.origin || !appPages.has(url.pathname)) {
    return
  }

  // Apenas a tela offline e seus recursos públicos são armazenados. O conteúdo do usuário não entra no cache.
  event.respondWith(
    fetch(request).catch(async error => {
      const cache = await caches.open(offlineCache)
      const fallback = await cache.match(offlinePage)

      if (!fallback) throw error
      return fallback
    })
  )
})
