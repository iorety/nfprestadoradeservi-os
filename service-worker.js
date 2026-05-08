const CACHE_NAME = 'nova-fase-v2';
const ASSETS_TO_CACHE = [
    './login_local.php',
    './css/style.css',
    './css/dark-mode.css',
    './css/tema-moderno.css',
    './css/app-mobile.css',
    './js/interface-manager.js',
    './js/theme-manager.js',
    './js/user-friendly.js',
    './js/app-mobile.js',
    './js/pwa-install.js',
    './icons/icon-192.png',
    './icons/icon-512.png'
];

// Install - cache essential assets
self.addEventListener('install', event => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then(cache => cache.addAll(ASSETS_TO_CACHE))
            .then(() => self.skipWaiting())
    );
});

// Activate - clean old caches
self.addEventListener('activate', event => {
    event.waitUntil(
        caches.keys().then(keys =>
            Promise.all(
                keys.filter(key => key !== CACHE_NAME)
                    .map(key => caches.delete(key))
            )
        ).then(() => self.clients.claim())
    );
});

// Fetch - network first, fallback to cache
self.addEventListener('fetch', event => {
    // Skip non-GET requests
    if (event.request.method !== 'GET') return;

    event.respondWith(
        fetch(event.request)
            .then(response => {
                // Cache successful responses
                if (response.status === 200) {
                    const responseClone = response.clone();
                    caches.open(CACHE_NAME).then(cache => {
                        cache.put(event.request, responseClone);
                    });
                }
                return response;
            })
            .catch(() => {
                // Fallback to cache when offline
                return caches.match(event.request);
            })
    );
});
