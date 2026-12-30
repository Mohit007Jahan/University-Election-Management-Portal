/**
 * University Election Management Platform (UEMP)
 * PWA Service Worker — Static Asset Cache Only (Never caches dynamic HTML/CSRF/votes)
 */

const CACHE_NAME = 'uemp-assets-v5';
const ASSETS_TO_CACHE = [
  '/assets/css/styles.css',
  '/assets/css/ux-polish.css',
  '/assets/js/main.js',
  '/assets/images/logo_192.png',
  '/assets/images/logo_512.png',
  '/Public/offline.html'
];

// Install event - Pre-cache static shell assets only (never '/' or dynamic HTML)
self.addEventListener('install', (e) => {
  e.waitUntil(
    caches.open(CACHE_NAME).then((cache) => cache.addAll(ASSETS_TO_CACHE))
  );
  self.skipWaiting();
});

// Activate event - Evict previous cache versions (including legacy uemp-cache-v1)
self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((key) => key !== CACHE_NAME).map((key) => caches.delete(key)))
    )
  );
  self.clients.claim();
});

// Fetch event:
// - Cache-First for versioned static files under /assets/
// - Network-Only for HTML navigations, authenticated routes, auth/vote/admin APIs, and non-GET requests
self.addEventListener('fetch', (e) => {
  if (e.request.method !== 'GET') return;

  const url = new URL(e.request.url);
  if (url.origin !== self.location.origin) return;

  const isStaticAsset = url.pathname.startsWith('/assets/');
  const isCodeAsset = url.pathname.startsWith('/assets/css/') || url.pathname.startsWith('/assets/js/');
  const isSensitivePath =
    url.pathname.includes('/auth/') ||
    url.pathname.includes('/vote/') ||
    url.pathname.includes('/votes/') ||
    url.pathname.includes('/admin/') ||
    url.pathname.includes('/superadmin/') ||
    url.pathname.includes('/commissioner/') ||
    url.pathname.includes('/user/');

  // Network-First for CSS/JS so updates take effect immediately without stale cache bugs
  if (isCodeAsset && !isSensitivePath) {
    e.respondWith(
      fetch(e.request)
        .then((response) => {
          if (response && response.status === 200) {
            const copy = response.clone();
            caches.open(CACHE_NAME).then((cache) => cache.put(e.request, copy));
          }
          return response;
        })
        .catch(() => caches.match(e.request))
    );
    return;
  }

  // Cache-First for immutable static images/icons under /assets/
  if (isStaticAsset && !isSensitivePath) {
    e.respondWith(
      caches.match(e.request).then((cached) => {
        if (cached) return cached;
        return fetch(e.request).then((response) => {
          if (response && response.status === 200) {
            const copy = response.clone();
            caches.open(CACHE_NAME).then((cache) => cache.put(e.request, copy));
          }
          return response;
        });
      })
    );
    return;
  }

  // Network-Only for dynamic HTML / sensitive routes; show offline page on navigation failure
  e.respondWith(
    fetch(e.request).catch(() => {
      const acceptsHtml = (e.request.headers.get('accept') || '').includes('text/html');
      if (e.request.mode === 'navigate' || acceptsHtml) {
        return caches.match('/Public/offline.html');
      }
      return new Response('Network error and resource not cached.', {
        status: 503,
        statusText: 'Service Unavailable',
        headers: new Headers({ 'Content-Type': 'text/plain' })
      });
    })
  );
});
