/**
 * Shotgun Golf Pro - Kiosk App Shell Service Worker
 * Enables offline caching and check-in terminal resilience when golf course Wi-Fi is unstable.
 */

const CACHE_NAME = 'shotgun-kiosk-v1';
const OFFLINE_URL = './';

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME).then((cache) => {
            return cache.addAll([
                './',
                '../css/frontend.css',
                './frontend.js',
            ]).catch((err) => {
                // Non-fatal if specific asset paths fail during initial registration
                console.warn('[Shotgun Golf Pro SW] Pre-cache notice:', err);
            });
        }).then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) => {
            return Promise.all(
                keys.filter((key) => key !== CACHE_NAME).map((key) => caches.delete(key))
            );
        }).then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    // Only cache GET requests; AJAX/POST requests are handled via the offline IndexedDB/localStorage queue
    if (event.request.method !== 'GET') {
        return;
    }

    const url = new URL(event.request.url);

    // Bypass caching for admin ajax calls and dynamic nonce refreshes
    if (url.pathname.includes('admin-ajax.php') || url.pathname.includes('wp-json')) {
        return;
    }

    // Network-First with Cache Fallback for navigation requests
    if (event.request.mode === 'navigate') {
        event.respondWith(
            fetch(event.request).then((networkResponse) => {
                if (networkResponse && networkResponse.status === 200) {
                    const cloned = networkResponse.clone();
                    caches.open(CACHE_NAME).then((cache) => cache.put(event.request, cloned));
                }
                return networkResponse;
            }).catch(async () => {
                const cachedResponse = await caches.match(event.request);
                if (cachedResponse) {
                    return cachedResponse;
                }
                return caches.match(OFFLINE_URL);
            })
        );
        return;
    }

    // Cache-First with Network Revalidation for static stylesheets and scripts
    if (url.pathname.endsWith('.css') || url.pathname.endsWith('.js') || url.pathname.endsWith('.svg') || url.pathname.endsWith('.png')) {
        event.respondWith(
            caches.match(event.request).then((cached) => {
                if (cached) {
                    // Revalidate in background
                    fetch(event.request).then((res) => {
                        if (res && res.status === 200) {
                            caches.open(CACHE_NAME).then((cache) => cache.put(event.request, res));
                        }
                    }).catch(() => {});
                    return cached;
                }
                return fetch(event.request).then((res) => {
                    if (res && res.status === 200) {
                        const cloned = res.clone();
                        caches.open(CACHE_NAME).then((cache) => cache.put(event.request, cloned));
                    }
                    return res;
                });
            })
        );
    }
});
