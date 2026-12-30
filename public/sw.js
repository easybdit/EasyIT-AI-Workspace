// Small service worker: makes the app installable and shows an offline note.
// It never caches chats or API answers, only the offline page.
const OFFLINE = '/offline.html';
self.addEventListener('install', (e) => {
    e.waitUntil(caches.open('easyit-v1').then((c) => c.add(OFFLINE)));
    self.skipWaiting();
});
self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()));
self.addEventListener('fetch', (e) => {
    if (e.request.mode === 'navigate') {
        e.respondWith(fetch(e.request).catch(() => caches.match(OFFLINE)));
    }
});
