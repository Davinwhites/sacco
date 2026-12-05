const CACHE_NAME = 'awoye-static-v1';
const PRECACHE_URLS = [
    '/offline.html',
    '/app.css',
    '/images/icons/icon-192.png',
    '/images/icons/icon-512.png'
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then((cache) => cache.addAll(PRECACHE_URLS))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys
                .filter((key) => key.startsWith('awoye-static-') && key !== CACHE_NAME)
                .map((key) => caches.delete(key))))
            .then(() => self.clients.claim())
    );
});

function isAllowedStaticAsset(request, url) {
    if (url.origin !== self.location.origin || request.method !== 'GET' || request.mode === 'navigate') {
        return false;
    }

    const path = url.pathname;
    const allowedPath = path === '/app.css'
        || path.startsWith('/build/')
        || path.startsWith('/css/')
        || path.startsWith('/js/')
        || path.startsWith('/images/icons/');
    const allowedExtension = /\.(?:css|js|mjs|png|jpe?g|svg|webp|woff2?)$/i.test(path);

    return allowedPath && allowedExtension;
}

function isCacheableStaticResponse(response) {
    if (!response.ok || response.type !== 'basic') {
        return false;
    }

    const contentType = response.headers.get('content-type') || '';
    return !contentType.toLowerCase().includes('text/html');
}

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(async () => {
                const offlinePage = await caches.match('/offline.html');
                if (offlinePage) {
                    return offlinePage;
                }
                throw new Error('Offline fallback is unavailable.');
            })
        );
        return;
    }

    if (isAllowedStaticAsset(request, url)) {
        event.respondWith(
            caches.open(CACHE_NAME).then(async (cache) => {
                try {
                    const response = await fetch(request);
                    if (isCacheableStaticResponse(response)) {
                        await cache.put(request, response.clone());
                    }
                    return response;
                } catch (error) {
                    const cached = await cache.match(request);
                    if (cached) {
                        return cached;
                    }
                    throw error;
                }
            })
        );
    }
});
