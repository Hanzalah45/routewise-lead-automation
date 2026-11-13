/*
 * Routewise service worker. It does one job: when a person opens the installed app with no connection, they see a clear "you are offline" page
 * instead of a browser error. It deliberately stores NO customer data: pages, lead lists and API answers are never cached, so a shared or lost
 * phone cannot show an old lead list, and signing out leaves nothing behind. Only the offline page and its icon are kept.
 */
const VERSION = 'rw-offline-v1';
const KEEP = ['/offline.html', '/pwa/icon-192.png', '/favicon.svg'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(VERSION).then((cache) => cache.addAll(KEEP)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== VERSION).map((k) => caches.delete(k)))).then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    // Only page navigations are answered here, and only when the network fails. Everything else goes straight to the network, untouched.
    if (req.mode !== 'navigate') return;
    event.respondWith(fetch(req).catch(() => caches.match('/offline.html')));
});
