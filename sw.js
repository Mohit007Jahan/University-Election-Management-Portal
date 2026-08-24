/**
 * University Election Management Platform (UEMP)
 * PWA Service Worker
 */

const CACHE_NAME = 'uemp-cache-v1';
const ASSETS_TO_CACHE = [
  '/',
  '/assets/css/styles.css',
  '/assets/js/main.js',
  '/assets/images/logo_192.png',
  '/assets/images/logo_512.png',
  '/Public/offline.html'
];

// Install event - Cache core shell assets
self.addEventListener('install', (e) => {
  e.waitUntil(
    caches.open(CACHE_NAME).then((cache) => {
      return cache.addAll(ASSETS_TO_CACHE);
    })
  );
  self.skipWaiting();
});

// Activate event - Clean up old caches
self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches.keys().then((keys) => {
      return Promise.all(
        keys.map((key) => {
          if (key !== CACHE_NAME) {
            return caches.delete(key);
          }
        })
      );
    })
  );
  self.clients.claim();
});

// Fetch event - Cache-first / Network-fallback with Offline page fallback
self.addEventListener('fetch', (e) => {
  // Only handle GET requests
  if (e.request.method !== 'GET') return;

  e.respondWith(
    fetch(e.request)
      .then((response) => {
        // Cache successful network responses dynamically if needed
        return response;
      })
      .catch(() => {
        // Network failed, lookup local cache
        return caches.match(e.request).then((cachedResponse) => {
          if (cachedResponse) {
            return cachedResponse;
          }

          // If request is for an HTML page navigation, return the offline fallback page
          if (e.request.mode === 'navigate' || (e.request.headers.get('accept') && e.request.headers.get('accept').includes('text/html'))) {
            return caches.match('/Public/offline.html');
          }

          return new Response('Network error and asset not cached.', {
            status: 503,
            statusText: 'Service Unavailable',
            headers: new Headers({ 'Content-Type': 'text/plain' })
          });
        });
      })
  );
});
