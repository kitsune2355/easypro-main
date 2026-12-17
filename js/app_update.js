/* js/app_update.js — อัปเดตแอปเอง เมื่อมีการอัปโหลดไฟล์หน้าเว็บใหม่ขึ้น server (main.php / main2.php)
 *  - เทียบ window.APP_VER (ฝังตอนโหลดหน้า) กับ app_version.php
 *  - กลับเข้าแอปหลังพับไว้ >= 3 นาที (มือถือ / แอปที่ติดตั้ง) และไม่ได้พิมพ์ / แนบไฟล์ค้างในหน้านั้น => แถบ "มีเวอร์ชันใหม่" นับถอยหลัง 5 วิ แล้วโหลดหน้าใหม่ (กลับมาหน้าเดิม — #hash)
 *  - เช็คเมื่อ: กลับเข้าแอป / หน้าต่างได้โฟกัส (แอปบนคอม) / เปลี่ยนเมนู (ทุก 2 นาที) / เปิดค้างไว้ทุก 10 นาที
 *  - กำลังใช้งาน / กรอกข้อมูลค้าง / คอมพิวเตอร์ => แถบ "มีเวอร์ชันใหม่" ให้กดอัปเดตเอง (ไม่ทำให้ข้อมูลที่กรอกหาย)
 *  - แถบบอกเลขเวอร์ชัน (config_ctrl/changelog.php) + ปุ่ม มีอะไรใหม่ แสดงรายการปรับปรุง (กดดู => หยุดนับถอยหลัง)
 *  - หลังโหลดเป็นเวอร์ชันใหม่แล้ว แสดงแถบสั้นๆ "อัปเดตเป็นเวอร์ชันล่าสุดแล้ว" ให้รู้ว่าแอปอัปเดตแล้ว (ทั้งอัปเดตเอง และกดปุ่มอัปเดต)
 */
(function () {
  if (!window.APP_VER || !window.fetch) return;
  const RESUME_RELOAD_MS = 3 * 60000;   // พับแอปนานเท่านี้ขึ้นไป => กลับมาแล้วโหลดใหม่ได้เลย (สั้นกว่านี้อาจกำลังถ่ายรูป/สลับแอปแป๊บเดียว)
  const CHECK_EVERY_MS = 10 * 60000;   // เปิดค้างไว้ต่อเนื่อง (แอปบนคอมไม่ได้ "ซ่อน" ตอนสลับไปหน้าต่างอื่น) — คำขอเล็กมาก
  const AUTO_SEC = 5;                   // กลับเข้าแอปหลังพับนาน => แสดงแถบ + นับถอยหลังแล้วอัปเดตเอง
  const RELOAD_KEY = 'easypro_appver_reload';
  const VER_KEY = 'easypro_appver_label';   // เลขเวอร์ชันที่อัปเดตไป (แสดงในแถบ อัปเดตแล้ว)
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

  function reload(v, ver) {
    try { sessionStorage.setItem(RELOAD_KEY, v); if (ver) sessionStorage.setItem(VER_KEY, ver); else sessionStorage.removeItem(VER_KEY); } catch (e) {}
    location.reload();
  }

  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const TAG = { new: ['ใหม่', '#34d399'], imp: ['ปรับปรุง', '#7dd3fc'], fix: ['แก้ไข', '#fbbf24'] };
  // รายการปรับปรุง (ข้อความ x มาจาก config_ctrl/changelog.php ของระบบเอง — ใส่ <b> ได้)
  function notesHtml(notes) {
    return notes.map(function (r) {
      return '<div style="margin:2px 0 4px;font-weight:700;color:#e2e8f0">' + (r.ver ? 'v' + esc(r.ver) + ' · ' : '') + esc(thDate(r.date)) + '</div>'
        + (r.items || []).map(function (it) {
          const t = TAG[it.t] || ['', '#cbd5e1'];
          return '<div style="display:flex;gap:6px;margin:0 0 5px;color:#cbd5e1"><span style="flex:none;color:' + t[1] + ';font-weight:700">' + t[0] + '</span><span><b style="color:#fff">' + esc(it.a) + '</b> — ' + String(it.x || '') + '</span></div>';
        }).join('');
    }).join('');
  }
  function thDate(ymd) {
    const m = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    const p = String(ymd || '').split('-'); if (p.length !== 3) return ymd || '';
    return (+p[2]) + ' ' + m[+p[1]] + ' ' + ((+p[0]) + 543);
  }

  // แถบลอยด้านล่าง (เหนือแถบเมนูล่างถ้ามี)
  function bar(id) {
    let navH = 0;
    document.querySelectorAll('.bn-ico').forEach(function (n) { const r = n.getBoundingClientRect(); if (r.height) navH = Math.max(navH, window.innerHeight - r.top); });
    const el = document.createElement('div');
    el.id = id;
    el.setAttribute('role', 'status');
    el.style.cssText = 'position:fixed;left:12px;right:12px;bottom:' + (navH ? (navH + 8) + 'px' : 'calc(12px + env(safe-area-inset-bottom))')
      + ';z-index:9996;max-width:420px;margin:0 auto;background:#0f172a;color:#fff;border-radius:16px;padding:10px 12px 10px 14px;display:flex;gap:10px;align-items:center;box-shadow:0 12px 32px rgba(0,0,0,.35);font-size:14px;transition:opacity .3s';
    return el;
  }

  // auto = นับถอยหลัง AUTO_SEC วินาทีแล้วอัปเดตเอง (กด "ไว้ทีหลัง" / เริ่มพิมพ์ => ยกเลิกการนับ) — ผู้ใช้เห็นทุกครั้งว่ามีอัปเดต
  function banner(v, auto, info) {
    if (dismissed === v || document.getElementById('app-update-bar')) return;
    const ver = info && info.ver ? String(info.ver) : '';
    const notes = info && Array.isArray(info.notes) ? info.notes : [];
    const el = bar('app-update-bar');
    el.style.flexWrap = 'wrap';
    el.innerHTML = '<span style="font-size:20px">🔄</span><div style="flex:1;min-width:0;line-height:1.35"><b>มีเวอร์ชันใหม่ของแอป</b>' + (ver ? ' <span style="font-size:12px;color:#7dd3fc;font-weight:600">v' + esc(ver) + '</span>' : '')
      + '<div class="au-sub" style="font-size:12px;color:#94a3b8">บันทึกงานที่ทำค้างไว้ก่อน แล้วกดอัปเดต</div>'
      + (notes.length ? '<button type="button" data-a="notes" style="background:none;border:0;padding:2px 0 0;color:#7dd3fc;font-size:12px;font-weight:600;text-decoration:underline">มีอะไรใหม่ ▾</button>' : '') + '</div>'
      + '<button type="button" data-a="later" aria-label="ปิด" style="background:none;border:0;color:#94a3b8;font-size:13px;padding:6px">ไว้ทีหลัง</button>'
      + '<button type="button" data-a="go" style="background:#0ea5e9;border:0;color:#fff;font-weight:600;font-size:13px;padding:8px 12px;border-radius:10px">อัปเดต</button>'
      + (notes.length ? '<div class="au-notes" hidden style="flex-basis:100%;max-height:min(45vh,320px);overflow:auto;border-top:1px solid #1e293b;padding-top:8px;font-size:12.5px;line-height:1.45">' + notesHtml(notes) + '</div>' : '');
    let timer = null;
    const stop = function () { if (timer) { clearInterval(timer); timer = null; el.querySelector('.au-sub').textContent = 'บันทึกงานที่ทำค้างไว้ก่อน แล้วกดอัปเดต'; } };
    el.addEventListener('click', function (e) {
      const b = e.target.closest('[data-a]'); if (!b) return;
      if (b.dataset.a === 'go') { reload(v, ver); return; }
      if (b.dataset.a === 'notes') {   // อ่านรายการปรับปรุง => หยุดนับถอยหลัง
        stop(); const box = el.querySelector('.au-notes'); box.hidden = !box.hidden;
        b.textContent = box.hidden ? 'มีอะไรใหม่ ▾' : 'ซ่อนรายการ ▴'; return;
      }
      stop(); dismissed = v; el.remove();
    });
    document.body.appendChild(el);
    if (auto) {
      let n = AUTO_SEC;
      const sub = el.querySelector('.au-sub');
      const tick = function () {
        if (busy()) { stop(); return; }
        if (n <= 0) { clearInterval(timer); reload(v, ver); return; }
        sub.textContent = 'อัปเดตอัตโนมัติใน ' + n + ' วินาที';
        n--;
      };
      timer = setInterval(tick, 1000); tick();
    }
  }

  // เพิ่งโหลดใหม่เพราะมีเวอร์ชันใหม่ และหน้านี้เป็นเวอร์ชันนั้นแล้ว => บอกผู้ใช้ 4 วินาที
  //  (ล้างค่าที่จำไว้ได้ — เลขในหน้าตรงกับ server แล้ว จึงไม่วนโหลดซ้ำ)
  function doneToast() {
    let tried = ''; try { tried = sessionStorage.getItem(RELOAD_KEY) || ''; } catch (e) {}
    if (!tried || tried !== String(window.APP_VER)) return;
    let ver = ''; try { ver = sessionStorage.getItem(VER_KEY) || ''; sessionStorage.removeItem(RELOAD_KEY); sessionStorage.removeItem(VER_KEY); } catch (e) {}
    const show = function () {
      const el = bar('app-updated-bar');
      el.innerHTML = '<span style="font-size:18px">✅</span><div style="flex:1;line-height:1.35"><b>อัปเดตเป็นเวอร์ชันล่าสุดแล้ว</b>' + (ver ? ' <span style="font-size:12px;color:#7dd3fc;font-weight:600">v' + esc(ver) + '</span>' : '') + '</div>';
      el.addEventListener('click', function () { el.remove(); });
      document.body.appendChild(el);
      setTimeout(function () { el.style.opacity = '0'; setTimeout(function () { el.remove(); }, 400); }, 4000);
    };
    setTimeout(show, 800);   // รอแถบเมนูล่างวาดเสร็จก่อน (วางแถบเหนือเมนู)
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', doneToast); else doneToast();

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
      let info = null;
      try { info = await (await fetch('app_version.php?notes=1&since=' + encodeURIComponent(String(window.APP_VER)), { cache: 'no-store', credentials: 'same-origin' })).json(); } catch (e) {}
      banner(v, resumed && mobileApp && !busy(), info);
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
  setInterval(function () { if (!document.hidden && Date.now() - lastCheck >= CHECK_EVERY_MS) check(false); }, 60000);
  // แอปบนคอม: สลับไปหน้าต่างอื่นแล้วกลับมา (ไม่มี visibilitychange) => เช็คตอนหน้าต่างได้โฟกัส
  window.addEventListener('focus', function () { if (Date.now() - lastCheck >= 60000) check(false); });
  // มือถือ: เปิดแอปกลับมาจากหน่วยความจำ (bfcache) => นับเหมือนกลับเข้าแอป
  window.addEventListener('pageshow', function (e) { if (e.persisted) check(true); });
  // เปลี่ยนเมนู (main / main2 ใช้ #หน้า) => เช็คถ้าไม่ได้เช็คมา 2 นาที
  window.addEventListener('hashchange', function () { if (Date.now() - lastCheck >= 2 * 60000) check(false); });
  window.easyCheckAppUpdate = check;   // ทดสอบ / เรียกเอง
})();
