/*
 * عامل الخدمة: يحفظ صفحة نقطة البيع والملفات الثابتة ليفتحها المتصفح عند انقطاع الإنترنت.
 * بقية الصفحات تُطلب من الخادم دائماً (البيانات المالية لا تُعرض من نسخ قديمة).
 */
const CACHE = 'pos-v1';
self.addEventListener('install', e => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(k => k !== CACHE).map(k => caches.delete(k)))).then(() => self.clients.claim())));

self.addEventListener('fetch', e => {
    const req = e.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== location.origin) return;
    const isStatic = /\/(vendor|css|js)\//.test(url.pathname);
    const isPos = req.mode === 'navigate' && url.pathname.endsWith('/sales/new/pos');
    if (isStatic) {
        // الملفات الثابتة: من النسخة المحفوظة مع تحديثها في الخلفية
        e.respondWith(caches.open(CACHE).then(async c => {
            const hit = await c.match(req);
            const net = fetch(req).then(r => { if (r.ok) c.put(req, r.clone()); return r; }).catch(() => hit);
            return hit || net;
        }));
    } else if (isPos) {
        // صفحة نقطة البيع: من الشبكة أولاً، وعند الانقطاع آخر نسخة محفوظة
        e.respondWith(fetch(req).then(r => { if (r.ok && !r.redirected) caches.open(CACHE).then(c => c.put(url.pathname, r.clone())); return r; })
            .catch(() => caches.match(url.pathname).then(r => r || new Response('<meta charset="utf-8"><p dir="rtl" style="font-family:Tahoma;padding:2rem">لا يوجد اتصال، ولم تُحفظ نقطة البيع على هذا الجهاز بعد. افتحها مرة واحدة والإنترنت متاح.</p>', {headers: {'Content-Type': 'text/html; charset=utf-8'}}))));
    }
});
