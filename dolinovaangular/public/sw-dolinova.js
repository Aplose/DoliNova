/*
 * DoliNova service worker — NETWORK-FIRST for every intercepted request.
 *
 * - The cache is only an offline fallback; while online the network always wins and refreshes it.
 * - Gateway calls (POST, `gateway.php`) are never intercepted: offline data lives in IndexedDB.
 * - Works standalone (served next to index.html) or wrapped by PHP `public/sw.php`, which can
 *   `importScripts()` this file (or inline it) and send `Service-Worker-Allowed` so that the scope
 *   covers the module (`/custom/dolinova/`): loader pages (index.php, public/app.php) are then
 *   cached too, and the app opens offline on the third-parties list.
 * - The page also posts {type:'CACHE_URLS', urls:[…]} after the first load so the very first visit
 *   is available offline without a build-time precache manifest.
 */
const VERSION = '0.1.0';
const CACHE = 'dolinova-' + VERSION;

self.addEventListener('install', () => {
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    (async () => {
      const keys = await caches.keys();
      await Promise.all(keys.filter((k) => k.startsWith('dolinova-') && k !== CACHE).map((k) => caches.delete(k)));
      await self.clients.claim();
    })(),
  );
});

self.addEventListener('message', (event) => {
  const data = event.data;
  if (data && data.type === 'CACHE_URLS' && Array.isArray(data.urls)) {
    event.waitUntil(
      (async () => {
        const cache = await caches.open(CACHE);
        await Promise.all(
          data.urls.map(async (u) => {
            try {
              const res = await fetch(u, { cache: 'no-store', credentials: 'same-origin' });
              if (res.ok && res.type === 'basic') {
                await cache.put(u, res);
              }
            } catch (e) {
              /* offline or blocked: ignore */
            }
          }),
        );
      })(),
    );
  }
});

function cacheable(url) {
  return url.origin === self.location.origin && !url.pathname.includes('gateway.php');
}

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') {
    return;
  }
  const url = new URL(req.url);
  if (!cacheable(url)) {
    return;
  }

  event.respondWith(
    (async () => {
      const cache = await caches.open(CACHE);
      try {
        const res = await fetch(req, { cache: 'no-store' });
        // Only keep complete same-origin successful answers (not redirects to the login page).
        if (res.ok && res.type === 'basic' && !res.redirected) {
          cache.put(req, res.clone());
        }
        return res;
      } catch (e) {
        const hit = (await cache.match(req)) || (await cache.match(req, { ignoreSearch: true }));
        if (hit) {
          return hit;
        }
        if (req.mode === 'navigate') {
          // Fallback to any cached loader/shell page.
          const keys = await cache.keys();
          const shell = keys.find((k) => /(index\.php|app\.php|index\.html)(\?|$)/.test(k.url)) || keys.find((k) => k.mode === 'navigate');
          if (shell) {
            return cache.match(shell);
          }
        }
        return new Response('Offline', { status: 503, statusText: 'Offline', headers: { 'Content-Type': 'text/plain' } });
      }
    })(),
  );
});
