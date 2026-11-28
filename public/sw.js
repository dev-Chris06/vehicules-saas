const version = 'vehicles-static-v2';
const offline = '/hors-ligne.html';

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(version).then((cache) => cache.addAll([offline, '/assets/app.css'])));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys().then((keys) =>
        Promise.all(keys.filter((key) => key.startsWith('vehicles-static-') && key !== version).map((key) => caches.delete(key)))
    ));
});

self.addEventListener('fetch', (event) => {
    if (event.request.method !== 'GET' || new URL(event.request.url).origin !== self.location.origin) {
        return;
    }

    if (event.request.mode === 'navigate') {
        event.respondWith(fetch(event.request).catch(() => caches.match(offline)));
    } else if (new URL(event.request.url).pathname === '/assets/app.css') {
        event.respondWith(fetch(event.request).catch(() => caches.match(event.request)));
    }
});
