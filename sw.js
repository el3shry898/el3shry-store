// Service worker للمتجر — شبكة أولاً، والأرقام والأسعار دايمًا من السيرفر.
// الكاش بيستخدم بس للصور والملفات الثابتة عشان المتجر يفتح أسرع،
// وأي صفحة HTML بتيجي من الشبكة (مفيش أسعار قديمة بتتخزن).
const VERSION = 'el3shry-store-v1';
const STATIC_CACHE = VERSION + '-static';

self.addEventListener('install', () => { self.skipWaiting(); });

self.addEventListener('activate', (event) => {
  event.waitUntil((async () => {
    const keys = await caches.keys();
    await Promise.all(keys.filter((k) => k !== STATIC_CACHE).map((k) => caches.delete(k)));
    await self.clients.claim();
  })());
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  // صفحات المتجر والأدمن: شبكة فقط (مفيش نسخة قديمة)
  const isPage = req.mode === 'navigate' || /\.php($|\?)/.test(url.pathname);
  if (isPage) {
    event.respondWith((async () => {
      try {
        return await fetch(req, { cache: 'no-store', credentials: 'same-origin' });
      } catch (e) {
        return new Response(
          '<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8">'
          + '<meta name="viewport" content="width=device-width, initial-scale=1"><title>مفيش إنترنت</title>'
          + '<style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#fbfaf7;'
          + 'font-family:Cairo,system-ui,sans-serif;color:#111;padding:24px;text-align:center}'
          + '.c{max-width:420px;background:#fff;border:1px solid #e9e3d6;border-radius:16px;padding:26px 20px}'
          + 'h1{font-size:1.2rem;margin:0 0 8px}p{color:#6f6b63;margin:0;line-height:1.8}</style></head><body>'
          + '<div class="c"><h1>مفيش اتصال بالإنترنت</h1><p>اتأكد من الشبكة وجرّب تاني.</p></div></body></html>',
          { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' } }
        );
      }
    })());
    return;
  }

  // الصور والملفات الثابتة: كاش سريع، ولو مش موجودة نجيبه من الشبكة
  if (/\.(png|jpe?g|webp|gif|svg|ico|woff2?|css|js)$/.test(url.pathname)) {
    event.respondWith((async () => {
      const cache = await caches.open(STATIC_CACHE);
      const hit = await cache.match(req);
      if (hit) {
        fetch(req).then((res) => { if (res && res.ok) cache.put(req, res.clone()); }).catch(() => {});
        return hit;
      }
      const res = await fetch(req);
      if (res && res.ok) cache.put(req, res.clone());
      return res;
    })());
  }
});
