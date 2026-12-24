/*
 * Aid Tracker offline support, used by the offline distribution page only.
 * - Built files (/build/...) never change name once built: serve from cache when present.
 * - Pages: always ask the network first; if there is no connection, use the copy the
 *   offline page stored. Nothing else is cached, and API calls are never cached.
 */
const CACHE = 'aid-offline-v1';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;
    const url = new URL(request.url);
    if (url.origin !== location.origin) return;

    if (url.pathname.startsWith('/build/')) {
        event.respondWith(caches.match(request).then((hit) => hit || fetch(request)));
        return;
    }
    if (request.mode === 'navigate' && /^\/distributions\/[^/]+\/offline$/.test(url.pathname)) {
        event.respondWith(fetch(request).catch(() => caches.match(url.pathname).then((hit) => hit || Response.error())));
    }
});
