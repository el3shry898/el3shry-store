// Service worker للوحة الإدارة — شبكة أولاً، ومن غير أي كاش لصفحات الأدمن.
// الهدف: اللوحة تتثبت كتطبيق على الموبايل، وفي نفس الوقت الأرقام دايمًا حديثة،
// ومفيش صفحة قديمة بتترجع لجلسة خرجت من الحساب.
const VERSION = 'el3shry-admin-v1';

self.addEventListener('install', () => {
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil((async () => {
    // نمسح أي كاش قديم ممكن يكون اتحفظ من نسخة سابقة
    const keys = await caches.keys();
    await Promise.all(keys.map((k) => caches.delete(k)));
    await self.clients.claim();
  })());
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  // أي طلب مش GET (تسجيل، تعديل، حذف) يروح للشبكة زي ما هو — ممنوع نتدخل فيه
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  // شبكة فقط. لو الشبكة وقعت، رسالة قصيرة بدل ما نرجع صفحة قديمة متخزنة.
  event.respondWith((async () => {
    try {
      return await fetch(req, { cache: 'no-store', credentials: 'same-origin' });
    } catch (e) {
      const offline = '<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8">'
        + '<meta name="viewport" content="width=device-width, initial-scale=1"><title>مفيش إنترنت</title>'
        + '<style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#fbfaf7;'
        + 'font-family:Cairo,system-ui,sans-serif;color:#111;padding:24px;text-align:center}'
        + '.c{max-width:420px;background:#fff;border:1px solid #e9e3d6;border-radius:16px;padding:26px 20px}'
        + 'h1{font-size:1.2rem;margin:0 0 8px}p{color:#6f6b63;margin:0;line-height:1.8}</style></head><body>'
        + '<div class="c"><h1>مفيش اتصال بالإنترنت</h1><p>اتأكد من الشبكة وجرّب تاني. '
        + 'اللوحة مش بتشتغل بأرقام قديمة متخزنة.</p></div></body></html>';
      return new Response(offline, {
        status: 503,
        headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' }
      });
    }
  })());
});
