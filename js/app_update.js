/* js/app_update.js — อัปเดตแอปเอง เมื่อมีการอัปโหลดไฟล์หน้าเว็บใหม่ขึ้น server (main.php / main2.php)
 *  - เทียบ window.APP_VER (ฝังตอนโหลดหน้า) กับ app_version.php
 *  - กลับเข้าแอปหลังพับไว้ >= 3 นาที (มือถือ / แอปที่ติดตั้ง) และไม่ได้พิมพ์ / แนบไฟล์ค้างในหน้านั้น => โหลดหน้าใหม่ทันที (กลับมาหน้าเดิม — #hash)
 *  - กำลังใช้งาน / กรอกข้อมูลค้าง / คอมพิวเตอร์ => แถบ "มีเวอร์ชันใหม่" ให้กดอัปเดตเอง (ไม่ทำให้ข้อมูลที่กรอกหาย)
 *  - ระหว่างเปิดใช้งานต่อเนื่อง เช็คทุก 30 นาที
 */
(function () {
  if (!window.APP_VER || !window.fetch) return;
  const RESUME_RELOAD_MS = 3 * 60000;   // พับแอปนานเท่านี้ขึ้นไป => กลับมาแล้วโหลดใหม่ได้เลย (สั้นกว่านี้อาจกำลังถ่ายรูป/สลับแอปแป๊บเดียว)
  const CHECK_EVERY_MS = 30 * 60000;
  const RELOAD_KEY = 'easypro_appver_reload';
  const ua = navigator.userAgent || '';
  const mobileApp = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true
    || /Android|iPhone|iPad|iPod|Mobile/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  let hiddenAt = document.hidden ? Date.now() : 0;
  let lastCheck = Date.now();
  let checking = false;
  let dismissed = '';

  // กรอกข้อมูลค้าง / เปิดหน้าต่างอยู่ => ไม่โหลดใหม่เอง
  //  นับจากการพิมพ์ / แนบไฟล์ของผู้ใช้จริงในหน้าปัจจุบัน (หลายหน้าเติมค่า select / ตัวกรองด้วยสคริปต์ จึงเทียบค่าเริ่มต้นไม่ได้)
  //  เปลี่ยนตัวกรอง / dropdown ไม่นับ (โหลดใหม่แล้วไม่เสียงาน) · เปลี่ยนหน้าใน iframe => เริ่มนับใหม่
  let typedAt = 0;
  function onUserInput(e) {
    if (!e.isTrusted) return;
    const el = e.target;
    if (!el || !el.tagName) return;
    const t = (el.type || '').toLowerCase();
    if (el.tagName === 'INPUT' && t === 'file') { if (el.files && el.files.length) typedAt = Date.now(); return; }
    if (e.type !== 'input') return;
    if (el.isContentEditable || el.tagName === 'TEXTAREA'
      || (el.tagName === 'INPUT' && !/^(search|checkbox|radio|range|color|hidden|button|submit|reset|image)$/.test(t))) {
      if (el.closest && el.closest('.ag-root-wrapper, .ag-popup, [role=search]')) return;   // ช่องค้นหา / ตัวกรองของตาราง
      typedAt = Date.now();
    }
  }
  function watchFrame() {
    const f = document.getElementById('content-iframe');
    if (!f) return;
    const hook = function () {
      typedAt = 0;
      try { const d = f.contentDocument; if (d) { d.addEventListener('input', onUserInput, true); d.addEventListener('change', onUserInput, true); } } catch (e) {}
    };
    f.addEventListener('load', hook);
    hook();
  }
  document.addEventListener('input', onUserInput, true);
  document.addEventListener('change', onUserInput, true);
  watchFrame();

  function busy() {
    try {
      if (typedAt) return true;
      if (document.querySelector('.swal2-container')) return true;
      const f = document.getElementById('content-iframe');
      const d = f && f.contentDocument;
      if (!d) return false;
      if (d.querySelector('.swal2-container')) return true;
      const w = d.defaultView;
      if (w && typeof w.isUserEditingRepairForm === 'function' && w.isUserEditingRepairForm()) return true;   // ลิ้นชัก / หน้าต่างของงานซ่อม
      return false;
    } catch (e) { return true; }
  }

  function reload(v) {
    try { sessionStorage.setItem(RELOAD_KEY, v); } catch (e) {}
    location.reload();
  }

  function banner(v) {
    if (dismissed === v || document.getElementById('app-update-bar')) return;
    let navH = 0;
    document.querySelectorAll('.bn-ico').forEach(function (n) { const r = n.getBoundingClientRect(); if (r.height) navH = Math.max(navH, window.innerHeight - r.top); });
    const el = document.createElement('div');
    el.id = 'app-update-bar';
    el.setAttribute('role', 'status');
    el.style.cssText = 'position:fixed;left:12px;right:12px;bottom:' + (navH ? (navH + 8) + 'px' : 'calc(12px + env(safe-area-inset-bottom))')
      + ';z-index:9996;max-width:420px;margin:0 auto;background:#0f172a;color:#fff;border-radius:16px;padding:10px 12px 10px 14px;display:flex;gap:10px;align-items:center;box-shadow:0 12px 32px rgba(0,0,0,.35);font-size:14px';
    el.innerHTML = '<span style="font-size:20px">🔄</span><div style="flex:1;line-height:1.35"><b>มีเวอร์ชันใหม่ของแอป</b><div style="font-size:12px;color:#94a3b8">บันทึกงานที่ทำค้างไว้ก่อน แล้วกดอัปเดต</div></div>'
      + '<button type="button" data-a="later" aria-label="ปิด" style="background:none;border:0;color:#94a3b8;font-size:13px;padding:6px">ไว้ทีหลัง</button>'
      + '<button type="button" data-a="go" style="background:#0ea5e9;border:0;color:#fff;font-weight:600;font-size:13px;padding:8px 12px;border-radius:10px">อัปเดต</button>';
    el.addEventListener('click', function (e) {
      const b = e.target.closest('[data-a]'); if (!b) return;
      if (b.dataset.a === 'go') { reload(v); return; }
      dismissed = v; el.remove();
    });
    document.body.appendChild(el);
  }

  async function check(resumed) {
    if (checking) return;
    checking = true; lastCheck = Date.now();
    try {
      const r = await fetch('app_version.php', { cache: 'no-store', credentials: 'same-origin' });
      const j = await r.json();
      const v = j && j.v ? String(j.v) : '';
      if (!v || v === String(window.APP_VER)) return;
      let tried = ''; try { tried = sessionStorage.getItem(RELOAD_KEY) || ''; } catch (e) {}
      if (tried === v) return;   // โหลดใหม่ไปแล้วแต่หน้ายังเป็นของเก่า (cache ระหว่างทาง) => ไม่วนโหลด
      if (resumed && mobileApp && !busy()) reload(v);
      else banner(v);
    } catch (e) { /* ออฟไลน์ / server ไม่ตอบ => ไว้รอบหน้า */ }
    finally { checking = false; }
  }

  document.addEventListener('visibilitychange', function () {
    if (document.hidden) { hiddenAt = Date.now(); return; }
    const away = hiddenAt ? Date.now() - hiddenAt : 0;
    hiddenAt = 0;
    if (away >= RESUME_RELOAD_MS) check(true);
    else if (Date.now() - lastCheck >= 60000) check(false);
  });
  setInterval(function () { if (!document.hidden && Date.now() - lastCheck >= CHECK_EVERY_MS) check(false); }, 5 * 60000);
  window.easyCheckAppUpdate = check;   // ทดสอบ / เรียกเอง
})();
