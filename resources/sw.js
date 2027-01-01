/*
 * Service worker of klxm/routes – only for the installed web app and visitors who came back.
 * Pages: network first, then the copy, else the offline page. Own static files: cache first.
 * Never stored: backend, API calls, forms, private answers (logged-in users), editing modes.
 */
const VERSION = '__VERSION__';
const CACHE = 'routes-' + VERSION;
const BASE = __BASE__;
const OFFLINE = __OFFLINE__;
const SKIP = /^\/(redaxo|sw\.js|manifest\.webmanifest)(\/|$|\?)/;
const STATIC = /^\/(assets|media|favicon\.|icon-|apple-touch-icon)/;

self.addEventListener('install', e => {
  e.waitUntil(caches.open(CACHE).then(c => c.addAll([OFFLINE])).then(() => self.skipWaiting()));
});

self.addEventListener('activate', e => {
  e.waitUntil(caches.keys()
    .then(keys => Promise.all(keys.filter(k => k.startsWith('routes-') && k !== CACHE).map(k => caches.delete(k))))
    .then(() => self.clients.claim()));
});

const storable = res => res && res.ok && res.type === 'basic' && !/no-store|private/i.test(res.headers.get('Cache-Control') || '');

self.addEventListener('fetch', e => {
  const req = e.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== location.origin) return;
  const path = url.pathname.slice(BASE.length) || '/';
  if (SKIP.test(path) || url.searchParams.has('rex-api-call') || url.searchParams.has('edit')) return;

  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).then(res => {
      if (storable(res) && !url.search) { const copy = res.clone(); caches.open(CACHE).then(c => c.put(url.pathname, copy)); }
      return res;
    }).catch(() => caches.match(url.pathname).then(hit => hit || caches.match(OFFLINE))));
    return;
  }

  if (STATIC.test(path)) {
    e.respondWith(caches.match(req).then(hit => hit || fetch(req).then(res => {
      if (storable(res)) { const copy = res.clone(); caches.open(CACHE).then(c => c.put(req, copy)); }
      return res;
    })));
  }
});
