/* js/push.js — เปิด/ปิดการแจ้งเตือน (Web Push) ของเครื่องนี้ · ใช้กับ sw.js + push_subscribe.php
 *  - แถบชวนเปิดแจ้งเตือนด้านล่างจอ (ปิดได้ — ไม่ถามซ้ำ 7 วัน)
 *  - เปิดจากแอปที่ติดตั้งแล้ว (standalone): หน้าต่างกลางจอขออนุญาตแจ้งเตือนทันที (ไว้ทีหลัง => ถามใหม่วันถัดไป)
 *    เบราว์เซอร์ไม่ให้ถามสิทธิ์เองอัตโนมัติ — ต้องให้ผู้ใช้กดปุ่มก่อน
 *  - iPhone/iPad: แจ้งเตือนใช้ได้เฉพาะตอนเปิดจากไอคอนบนหน้าจอโฮม (ติดตั้งแอปแล้ว) => ไม่แสดงแถบใน Safari
 *  - เปิดไว้แล้ว: ผูกเครื่องกับผู้ใช้/หน่วยงานปัจจุบันใหม่ทุกครั้งที่เปิดหน้า (เปลี่ยนหน่วยงาน / ล็อกอินคนอื่น)
 *  window.EasyPush.state() / enable() / disable() / watch(rpId) / test()
 */
window.EasyPush = (function () {
  const API = 'push_subscribe.php';
  const DISMISS_KEY = 'easypro_push_dismiss';
  const ua = navigator.userAgent || '';
  const isIOS = /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const standalone = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  const supported = () => 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window && (!isIOS || standalone);

  const b64ToU8 = s => { const p = '='.repeat((4 - s.length % 4) % 4); const r = atob((s + p).replace(/-/g, '+').replace(/_/g, '/')); return Uint8Array.from(r, c => c.charCodeAt(0)); };
  const post = body => fetch(API, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }).then(r => r.json());
  // ใช้ service worker ที่ลงทะเบียนไว้แล้ว (pwa_head.php: sw.js?v=…) — ห้ามลงทะเบียนด้วย URL อื่น
  //  (URL ต่างกัน = Chrome ติดตั้ง sw ใหม่ทุกครั้ง และ pushManager.subscribe() ค้างรอไม่จบ => เครื่องไม่ได้สมัครรับแจ้งเตือน)
  const reg = async () => {
    const r = await navigator.serviceWorker.getRegistration();
    if (!r) await navigator.serviceWorker.register(window.EASYPRO_SW || 'sw.js');
    return navigator.serviceWorker.ready;
  };

  async function state() {
    if (!supported()) return 'unsupported';
    if (Notification.permission === 'denied') return 'denied';
    const r = await navigator.serviceWorker.getRegistration();
    const s = r && await r.pushManager.getSubscription();
    return s && Notification.permission === 'granted' ? 'on' : 'off';
  }

  async function enable() {
    if (!supported()) throw new Error(isIOS ? 'บน iPhone ต้องติดตั้งแอปลงหน้าจอโฮมก่อน แล้วเปิดจากไอคอน' : 'เบราว์เซอร์นี้ไม่รองรับการแจ้งเตือน');
    const perm = await Notification.requestPermission();
    if (perm !== 'granted') throw new Error('ไม่ได้รับอนุญาตให้แจ้งเตือน — เปิดได้ที่การตั้งค่าของเบราว์เซอร์ / แอป');
    const k = await fetch(API + '?action=key', { credentials: 'same-origin' }).then(r => r.json());
    if (!k.success) throw new Error(k.error || 'เปิดการแจ้งเตือนไม่ได้');
    const r = await reg();
    let sub = await r.pushManager.getSubscription();
    if (!sub) sub = await r.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64ToU8(k.key) });
    const j = await post({ action: 'subscribe', subscription: sub.toJSON() });
    if (!j.success) throw new Error(j.error || 'บันทึกการแจ้งเตือนไม่สำเร็จ');
    return true;
  }

  async function disable() {
    const r = await navigator.serviceWorker.getRegistration();
    const sub = r && await r.pushManager.getSubscription();
    if (sub) { await post({ action: 'unsubscribe', endpoint: sub.endpoint }).catch(() => {}); await sub.unsubscribe().catch(() => {}); }
  }

  // เครื่องนี้ติดตามงาน rpId (รับแจ้งเตือนข้อความแชทของงาน) — เงียบ ถ้ายังไม่เปิดแจ้งเตือนก็ข้าม
  async function watch(rpId) {
    try {
      if (!supported() || Notification.permission !== 'granted' || !rpId) return false;
      const r = await navigator.serviceWorker.getRegistration();
      const sub = r && await r.pushManager.getSubscription();
      if (!sub) return false;
      const j = await post({ action: 'watch', endpoint: sub.endpoint, rp_id: rpId });
      return !!j.success;
    } catch (e) { return false; }
  }

  // ทดสอบ: ส่งแจ้งเตือนมาที่เครื่องนี้ (ยังไม่เปิด => ขอเปิดก่อน) — คืน {ok, message}
  async function test() {
    if (!supported()) return { ok: false, message: isIOS ? 'บน iPhone ต้องติดตั้งแอปลงหน้าจอโฮม แล้วเปิดจากไอคอนก่อน' : 'เบราว์เซอร์นี้ไม่รองรับการแจ้งเตือน' };
    if (Notification.permission === 'denied') return { ok: false, message: 'เครื่องนี้ปิดการแจ้งเตือนของ EasyPro ไว้ — เปิดได้ที่การตั้งค่าเครื่อง/เบราว์เซอร์ > การแจ้งเตือน' };
    try {
      if ((await state()) !== 'on') await enable();
      const r = await navigator.serviceWorker.getRegistration();
      const sub = r && await r.pushManager.getSubscription();
      if (!sub) return { ok: false, message: 'เปิดการแจ้งเตือนไม่สำเร็จ ลองใหม่อีกครั้ง' };
      await post({ action: 'subscribe', subscription: sub.toJSON() });
      const j = await post({ action: 'test', endpoint: sub.endpoint });
      return j.success ? { ok: true, message: 'ส่งแจ้งเตือนทดสอบแล้ว — ควรเด้งขึ้นภายในไม่กี่วินาที' } : { ok: false, message: j.error || 'ส่งไม่สำเร็จ' };
    } catch (e) { return { ok: false, message: String(e.message || e) }; }
  }

  // เปิดไว้แล้ว => ผูกกับผู้ใช้ปัจจุบันใหม่ (เงียบ)
  async function resync() {
    try {
      if (!supported() || Notification.permission !== 'granted') return;
      const r = await navigator.serviceWorker.getRegistration();
      const sub = r && await r.pushManager.getSubscription();
      if (sub) await post({ action: 'subscribe', subscription: sub.toJSON() });
      else await enable();   // อนุญาตแจ้งเตือนไว้แล้ว (เช่น จากหน้า main.php เดิม) แต่ยังไม่ได้สมัคร => สมัครให้เลย
    } catch (e) { console.warn('EasyPush resync:', e && e.message ? e.message : e); }
  }

  // แอปที่ติดตั้งแล้ว: หน้าต่างขออนุญาตแจ้งเตือน (กดปุ่ม => เบราว์เซอร์ถามสิทธิ์)
  const APP_DISMISS_KEY = 'easypro_push_app_dismiss';
  async function askModal() {
    try {
      if ((await state()) !== 'off' || Notification.permission !== 'default') return;
      if (+(localStorage.getItem(APP_DISMISS_KEY) || 0) > Date.now()) return;
    } catch (e) { return; }
    const ov = document.createElement('div');
    ov.id = 'push-ask';
    ov.setAttribute('role', 'dialog'); ov.setAttribute('aria-modal', 'true');
    ov.style.cssText = 'position:fixed;inset:0;z-index:10000;background:rgba(15,23,42,.55);display:flex;align-items:center;justify-content:center;padding:20px;font-family:inherit';
    ov.innerHTML = '<div style="width:100%;max-width:360px;background:#fff;border-radius:22px;padding:24px 20px 18px;text-align:center;box-shadow:0 20px 50px rgba(0,0,0,.35)">'
      + '<div style="width:64px;height:64px;margin:0 auto 12px;border-radius:20px;background:#e0f2fe;display:flex;align-items:center;justify-content:center;font-size:32px">🔔</div>'
      + '<div style="font-size:18px;font-weight:700;color:#0f172a">เปิดการแจ้งเตือนของแอป</div>'
      + '<div style="font-size:13.5px;color:#475569;margin-top:6px;line-height:1.5">รับแจ้งเตือนทันทีเมื่อมีงานใหม่ ข้อความแชท และความคืบหน้างานซ่อม แม้ปิดแอปหรือล็อกหน้าจออยู่</div>'
      + '<button type="button" data-a="on" style="margin-top:18px;width:100%;height:46px;border:0;border-radius:14px;background:#006B9F;color:#fff;font-size:15px;font-weight:600">อนุญาตการแจ้งเตือน</button>'
      + '<button type="button" data-a="later" style="margin-top:6px;width:100%;height:40px;border:0;background:none;color:#64748b;font-size:14px">ไว้ทีหลัง</button>'
      + '<div data-msg style="display:none;margin-top:8px;font-size:12.5px;line-height:1.45"></div></div>';
    document.body.appendChild(ov);
    const msg = ov.querySelector('[data-msg]');
    ov.addEventListener('click', async e => {
      const a = e.target.closest('[data-a]'); if (!a) return;
      if (a.dataset.a === 'later') { try { localStorage.setItem(APP_DISMISS_KEY, String(Date.now() + 864e5)); } catch (x) {} ov.remove(); return; }
      a.disabled = true; a.textContent = 'กำลังเปิด...';
      try {
        await enable();
        ov.firstChild.innerHTML = '<div style="font-size:40px">✅</div><div style="font-size:16px;font-weight:700;color:#0f172a;margin-top:6px">เปิดการแจ้งเตือนแล้ว</div>';
        setTimeout(() => ov.remove(), 1600);
      } catch (err) {
        a.disabled = false; a.textContent = 'อนุญาตการแจ้งเตือน';
        msg.style.display = 'block'; msg.style.color = '#b91c1c';
        msg.textContent = Notification.permission === 'denied'
          ? 'ถูกปิดการแจ้งเตือนไว้ — เปิดได้ที่ การตั้งค่าเครื่อง > แอป/การแจ้งเตือน > EasyPro (Android: แตะค้างไอคอนแอป > ข้อมูลแอป > การแจ้งเตือน)'
          : String(err.message || err);
      }
    });
  }

  // แถบชวนเปิดแจ้งเตือน
  async function banner() {
    try {
      if ((await state()) !== 'off' || Notification.permission !== 'default') return;
      const until = +(localStorage.getItem(DISMISS_KEY) || 0);
      if (until > Date.now()) return;
    } catch (e) { return; }
    const el = document.createElement('div');
    el.id = 'push-banner';
    el.setAttribute('role', 'dialog');
    // มือถือมีแถบเมนูด้านล่าง (#bottom-nav) => วางเหนือแถบ รวมปุ่มแจ้งซ่อมกลางที่ลอยขึ้นมา (ไม่บังปุ่มเมนู)
    const nav = document.getElementById('bottom-nav');
    let navTop = 0;
    if (nav && nav.offsetHeight && getComputedStyle(nav).display !== 'none') {
      navTop = nav.getBoundingClientRect().top;
      nav.querySelectorAll('.bn-ico').forEach(n => { navTop = Math.min(navTop, n.getBoundingClientRect().top); });
    }
    const navH = navTop ? Math.max(0, window.innerHeight - navTop) : 0;
    el.style.cssText = 'position:fixed;left:12px;right:12px;bottom:' + (navH ? (navH + 8) + 'px' : 'calc(12px + env(safe-area-inset-bottom))') + ';z-index:9995;max-width:420px;margin:0 auto;background:#0f172a;color:#fff;border-radius:16px;padding:12px 14px;display:flex;gap:10px;align-items:center;box-shadow:0 12px 32px rgba(0,0,0,.35);font-size:14px';
    el.innerHTML = '<span style="font-size:22px">🔔</span><div style="flex:1;line-height:1.35"><b>เปิดการแจ้งเตือน</b><div style="font-size:12px;color:#94a3b8">รับแจ้งเมื่อมีงานใหม่และข้อความแชท</div></div>'
      + '<button type="button" data-a="later" style="background:none;border:0;color:#94a3b8;font-size:13px;padding:6px">ไว้ทีหลัง</button>'
      + '<button type="button" data-a="on" style="background:#0ea5e9;border:0;color:#fff;font-weight:600;font-size:13px;padding:8px 12px;border-radius:10px">เปิด</button>';
    document.body.appendChild(el);
    el.addEventListener('click', async e => {
      const a = e.target.closest('[data-a]'); if (!a) return;
      if (a.dataset.a === 'later') { try { localStorage.setItem(DISMISS_KEY, String(Date.now() + 7 * 864e5)); } catch (x) {} el.remove(); return; }
      a.disabled = true; a.textContent = '...';
      try { await enable(); el.innerHTML = '<span style="font-size:20px">✅</span><div style="flex:1">เปิดการแจ้งเตือนแล้ว</div>'; setTimeout(() => el.remove(), 2200); }
      catch (err) { el.innerHTML = '<span style="font-size:20px">⚠️</span><div style="flex:1;font-size:13px">' + String(err.message || err).replace(/</g, '&lt;') + '</div><button type="button" style="background:none;border:0;color:#94a3b8">ปิด</button>'; el.querySelector('button').onclick = () => el.remove(); }
    });
  }

  if (supported()) window.addEventListener('load', () => { resync(); if (standalone) setTimeout(askModal, 800); else setTimeout(banner, 2500); });
  // ปุ่ม "ทดสอบแจ้งเตือน" (เมนูผู้ใช้ main.php / แผ่นบัญชี main2.php)
  window.easyTestPush = async function (btn) {
    const label = btn && btn.querySelector('[data-label]');
    if (label) label.textContent = 'กำลังส่ง...';
    const r = await test();
    if (label) label.textContent = 'ทดสอบแจ้งเตือน';
    if (window.Swal) Swal.fire({ icon: r.ok ? 'success' : 'warning', title: r.ok ? 'ส่งแจ้งเตือนทดสอบแล้ว' : 'ยังรับแจ้งเตือนไม่ได้', text: r.ok ? 'ถ้าไม่เด้งภายใน 10 วินาที ให้ตรวจว่าเครื่องไม่ได้ปิดเสียง/ปิดการแจ้งเตือนของเบราว์เซอร์หรือแอปไว้' : r.message, confirmButtonColor: '#006B9F' });
    else alert(r.message);
  };

  // เครื่องนี้รับ Web Push อยู่ไหม — main.php / main2.php ใช้ลดความถี่การถาม server (push แจ้งให้อัปเดตแทน)
  window.EasyPushOn = false;
  const refreshOn = () => state().then(s => { window.EasyPushOn = s === 'on'; }).catch(() => {});
  if (supported()) { refreshOn(); document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshOn(); }); }

  // sw.js ได้ push ขณะเปิดแอป => ส่งต่อเป็น event 'easypro-push' (detail.tags) ให้หน้านี้ และหน้าใน iframe
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.addEventListener('message', e => {
      const d = e.data;
      if (!d || d.type !== 'easypro-push') return;
      const fire = w => { try { w.dispatchEvent(new w.CustomEvent('easypro-push', { detail: { tags: d.tags || [] } })); } catch (x) {} };
      fire(window);
      document.querySelectorAll('iframe').forEach(f => { try { if (f.contentWindow) fire(f.contentWindow); } catch (x) {} });
    });
    try { navigator.serviceWorker.startMessages(); } catch (x) {}
  }

  return { supported, state, enable, disable, watch, test };
})();
