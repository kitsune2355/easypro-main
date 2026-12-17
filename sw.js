/* sw.js — Service Worker ของแอป EasyPro (PWA)
 *  - ทำให้ติดตั้งลงมือถือได้ + หน้าออฟไลน์เมื่อไม่มีเน็ต
 *  - ไม่ cache หน้า/ข้อมูลของระบบ (PHP) — ดึงจาก server ทุกครั้ง => อัปโหลดไฟล์ใหม่ขึ้น server แล้วแอปเป็นเวอร์ชันใหม่ทันที
 *  - Web Push: push ไม่มีเนื้อหา (ไม่ต้องเข้ารหัส payload ฝั่ง PHP 7.x) => ดึงข้อความจาก push_pull.php แล้วแสดงแจ้งเตือน
 *  เปลี่ยน VERSION เมื่อแก้ไฟล์นี้หรือหน้า offline.html
 */
const VERSION = 'easypro-sw-4';
const OFFLINE_URL = 'offline.html';
const PRECACHE = [OFFLINE_URL, 'img/pwa/icon-192.png', 'img/pwa/icon-512.png'];

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(VERSION).then((c) => c.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k !== VERSION).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

// เปิดหน้า (navigation) => ดึงจาก server เสมอ · ไม่มีเน็ต => หน้าออฟไลน์ · คำขออื่นปล่อยผ่านตามปกติ
self.addEventListener('fetch', (e) => {
  if (e.request.mode !== 'navigate') return;
  e.respondWith(fetch(e.request).catch(() => caches.match(OFFLINE_URL)));
});

// ---------- Web Push ----------
self.addEventListener('push', (e) => {
  e.waitUntil((async () => {
    let items = [];
    try {
      const sub = await self.registration.pushManager.getSubscription();
      if (sub) {
        const r = await fetch('push_pull.php', {
          method: 'POST', credentials: 'include', cache: 'no-store',
          headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ endpoint: sub.endpoint }),
        });
        const j = await r.json();
        items = (j && j.items) || [];
      }
    } catch (err) { items = []; }
    // ไม่มีข้อความรอ (แสดงไปแล้ว) — Chrome บังคับให้ทุก push ต้องแสดงแจ้งเตือน
    //  => แสดงแจ้งเตือนล่าสุดที่ยังค้างอยู่ซ้ำแบบเงียบ (แทนที่ตัวเดิม ไม่เด้งเพิ่ม) · ไม่มีค้างเลยค่อยใช้ข้อความกลาง
    if (!items.length) {
      const shown = await self.registration.getNotifications().catch(() => []);
      const last = shown[shown.length - 1];
      if (last) {
        return self.registration.showNotification(last.title, {
          body: last.body, tag: last.tag || 'easypro', renotify: false, silent: true,
          icon: 'img/pwa/icon-192.png', badge: 'img/pwa/icon-192.png', data: last.data,
        });
      }
      items = [{ title: 'EasyPro', body: 'มีการแจ้งเตือนใหม่', url: 'main.php', tag: 'easypro' }];
    }
    // tag ขึ้นต้น "!" = แทนที่แจ้งเตือนเดิมของ tag นั้นแบบเงียบ (ไม่มีเสียง/สั่น) — เช่น "ช่างอีกคนตอบแล้ว" (handle_repair_chat.php)
    const tagOf = (it) => String(it.tag || '').replace(/^!/, '');
    await Promise.all(items.slice(0, 3).map((it) => {
      const quiet = String(it.tag || '').charAt(0) === '!', tag = tagOf(it);
      return self.registration.showNotification(it.title || 'EasyPro', {
        body: it.body || '', tag: tag || undefined, renotify: !!tag && !quiet, silent: quiet,
        icon: 'img/pwa/icon-192.png', badge: 'img/pwa/icon-192.png', data: { url: it.url || 'main.php' },
      });
    }));
    // แอปเปิดอยู่ => บอกหน้าเว็บให้อัปเดตกระดิ่ง / แชท / ตารางงานทันที (js/push.js ส่งต่อให้หน้าใน iframe)
    //  หน้าเว็บจึงไม่ต้องถาม server ถี่ๆ
    {
      const wins = await self.clients.matchAll({ type: 'window', includeUncontrolled: true }).catch(() => []);
      const tags = items.map(tagOf);
      wins.forEach((w) => { if (w.frameType !== 'nested') w.postMessage({ type: 'easypro-push', tags }); });
    }
  })());
});

// แตะแจ้งเตือน => เปิดแอป (มีหน้าต่างเปิดอยู่แล้ว => ใช้หน้าต่างนั้น)
self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  const url = new URL((e.notification.data && e.notification.data.url) || 'main.php', self.registration.scope).href;
  e.waitUntil((async () => {
    const wins = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    for (const w of wins) {
      if (w.url.startsWith(self.registration.scope) && 'focus' in w) { await w.navigate(url).catch(() => {}); return w.focus(); }
    }
    return self.clients.openWindow(url);
  })());
});
