/* Ukladá iba statické súbory. Stránky ani údaje hry sa do cache nikdy nedostanú. */
'use strict';
const CACHE = 'poker-' + new URL(self.location).searchParams.get('v');
const OFFLINE = ['offline.html', 'assets/css/app.css', 'assets/fonts/sofia-sans-latin.woff2', 'assets/fonts/sofia-sans-latin-ext.woff2', 'assets/fonts/sofia-sans-extra-condensed-latin.woff2'];

self.addEventListener('install', e => {
  e.waitUntil(caches.open(CACHE).then(c => c.addAll(OFFLINE.map(u => new Request(u, { cache: 'reload' })))).then(() => self.skipWaiting()));
});
self.addEventListener('activate', e => {
  e.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(k => k.startsWith('poker-') && k !== CACHE).map(k => caches.delete(k)))).then(() => self.clients.claim()));
});
self.addEventListener('fetch', e => {
  const url = new URL(e.request.url);
  if (e.request.method !== 'GET' || url.origin !== self.location.origin) return;
  if (e.request.mode === 'navigate') {
    e.respondWith(fetch(e.request).catch(() => caches.match('offline.html')));
  } else if (url.pathname.includes('/assets/')) {
    e.respondWith(caches.open(CACHE).then(async c => {
      const hit = await c.match(e.request);
      if (hit) return hit;
      const res = await fetch(e.request);
      if (res.ok) c.put(e.request, res.clone());
      return res;
    }));
  }
});
