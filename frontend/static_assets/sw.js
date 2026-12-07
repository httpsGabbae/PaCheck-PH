const CACHE_VERSION = 'pacheck-ph-static-v3';
const STATIC_PRECACHE_URLS = [
  '/',
  '/manifest.webmanifest',
  '/web_assets/pacheck_ph_favicon_icon.png',
  '/web_assets/pacheck_ph_pin_mark.png',
];

self.addEventListener('install', (installEvent) => {
  installEvent.waitUntil(
    caches
      .open(CACHE_VERSION)
      .then((cache) => cache.addAll(STATIC_PRECACHE_URLS))
      .then(() => self.skipWaiting())
      .catch(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (activateEvent) => {
  activateEvent.waitUntil(
    caches
      .keys()
      .then((cacheNames) =>
        Promise.all(cacheNames.filter((name) => name !== CACHE_VERSION).map((name) => caches.delete(name)))
      )
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (fetchEvent) => {
  const requestUrl = new URL(fetchEvent.request.url);
  if (fetchEvent.request.method !== 'GET' || requestUrl.origin !== self.location.origin) {
    return;
  }
  // Never cache API endpoints, session data, or 24-hour blurred video streams.
  if (requestUrl.pathname.startsWith('/api/')) {
    return;
  }
  if (fetchEvent.request.mode === 'navigate') {
    fetchEvent.respondWith(
      fetch(fetchEvent.request).catch(async () => {
        const cachedShell = await caches.match('/');
        return (
          cachedShell ||
          new Response('PaCheck PH is offline. Reconnect to view live street checks.', {
            status: 503,
            headers: { 'Content-Type': 'text/plain; charset=utf-8' },
          })
        );
      })
    );
    return;
  }
  if (requestUrl.pathname.startsWith('/web_assets/')) {
    fetchEvent.respondWith(
      fetch(fetchEvent.request)
        .then((networkResponse) => {
          if (networkResponse.ok) {
            const responseClone = networkResponse.clone();
            caches.open(CACHE_VERSION).then((cache) => cache.put(fetchEvent.request, responseClone));
          }
          return networkResponse;
        })
        .catch(async () => {
          const cachedAsset = await caches.match(fetchEvent.request);
          return cachedAsset || new Response('', { status: 503 });
        })
    );
  }
});

self.addEventListener('notificationclick', (clickEvent) => {
  clickEvent.notification.close();
  clickEvent.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windowClients) => {
      for (const client of windowClients) {
        if ('focus' in client) {
          return client.focus();
        }
      }
      return self.clients.openWindow('/');
    })
  );
});
