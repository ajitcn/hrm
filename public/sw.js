// Only these public assets enter Cache Storage. Business requests never enter an offline queue.
const scope = self.registration.scope;
const prefix = 'nr-myhr:' + scope + ':';
const version = new URL(self.location.href).searchParams.get('v');
const cacheName = prefix + version;
const offline = new URL('offline.html', scope).href;
const icon = new URL('icons/icon-192.png', scope).href;

self.addEventListener('install', event => {
    event.waitUntil((async () => {
        const cache = await caches.open(cacheName);
        for (const [url, type] of [[offline, 'text/html'], [icon, 'image/png']]) {
            const response = await fetch(url, {credentials: 'omit', redirect: 'error', cache: 'no-store'});
            if (!response.ok || !response.headers.get('content-type')?.startsWith(type)) {
                throw new Error('Offline assets unavailable');
            }
            await cache.put(url, response);
        }
        // Activation never forces an open document to navigate.
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        const names = await caches.keys();
        await Promise.all(names.filter(name => name.startsWith(prefix) && name !== cacheName)
            .map(name => caches.delete(name)));
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', event => {
    const request = event.request;
    if (request.method !== 'GET' || !request.url.startsWith(scope)) return;
    if (request.url === icon && request.destination === 'image') {
        event.respondWith(caches.match(icon, {cacheName}).then(hit => hit || fetch(request)));
        return;
    }
    if (request.mode !== 'navigate') return;
    event.respondWith(fetch(request, {cache: 'no-store'}).catch(async () => {
        const fallback = await caches.match(offline, {cacheName});
        if (!fallback) return Response.error();
        // The address bar still contains the original route, including nested workspace paths.
        const html = (await fallback.text()).replace('./icons/icon-192.png', () => new URL(icon).pathname);
        return new Response(html, {status: 503, headers: {
            'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store',
            'Content-Security-Policy': "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'",
        }});
    }));
});
