/* js/th_date.js — บอกวันที่แบบไทยใต้ช่องเลือกวันที่ (input type=date)
 * ช่องวันที่ของเบราว์เซอร์แสดงตามภาษาเครื่อง (เช่น 12/18/2026 = เดือน/วัน/ค.ศ.) ซึ่งอ่านสลับได้ง่าย
 * => ใต้ช่องแสดง "พฤ. 18 ธ.ค. 2569" เสมอ · อัปเดตเมื่อเลือกวัน หรือโค้ดตั้งค่า .value
 * ข้าม: ช่องที่ซ่อน · ตัวกรองของตาราง (ag-grid) · ช่องที่ใส่ data-no-th
 * วางที่: config_ctrl/ux_head.php (ใส่ในหน้าเนื้อหา)
 */
(function () {
  if (window.__thDate) return; window.__thDate = 1;
  const M = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
  const D = ['อา.', 'จ.', 'อ.', 'พ.', 'พฤ.', 'ศ.', 'ส.'];
  const fmt = v => {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(v || '')); if (!m) return '';
    const dt = new Date(+m[1], +m[2] - 1, +m[3]);
    return D[dt.getDay()] + ' ' + (+m[3]) + ' ' + M[+m[2] - 1] + ' ' + (+m[1] + 543);
  };
  const skip = el => el.hasAttribute('data-no-th') || el.closest('.ag-root-wrapper, .ag-popup, .ag-filter, [data-no-th]');
  // ใส่ป้ายหลังตัวช่อง — ถ้าช่องอยู่ในแถว flex แนวนอน (มีปุ่ม/ไอคอนข้าง ๆ) ใส่หลังแถวนั้นแทน ไม่ให้แถวเบี้ยว
  function anchorOf(el) {
    let a = el;
    for (let i = 0; i < 4; i++) {
      const p = a.parentElement; if (!p) return a;
      const cs = getComputedStyle(p);
      if (cs.display.includes('grid')) return null;   // เป็นช่องของ grid: เพิ่มของจะกลายเป็นช่องใหม่ => ใช้ title แทน
      if (cs.display.includes('flex') && !cs.flexDirection.startsWith('column')) { a = p; continue; }
      return a;
    }
    return a;
  }
  function attach(el) {
    if (el._thd || el.type !== 'date' || skip(el)) return;
    const a = anchorOf(el);
    let tag = null;
    if (a) {
      tag = document.createElement('div');
      tag.className = 'thd-hint';
      tag.setAttribute('aria-hidden', 'true');
      a.insertAdjacentElement('afterend', tag);
    }
    el._thd = () => {
      const t = fmt(el.value);
      if (tag) { tag.textContent = t; tag.style.display = t ? '' : 'none'; }
      el.title = t ? 'วันที่ ' + t : '';
    };
    el.addEventListener('input', el._thd); el.addEventListener('change', el._thd);
    el._thd();
  }
  // โค้ดในหน้าตั้งค่า el.value = '2026-12-18' (ไม่เกิด event) => ป้ายตามด้วย
  const d = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
  if (d && d.set) Object.defineProperty(HTMLInputElement.prototype, 'value', {
    configurable: true, enumerable: d.enumerable, get() { return d.get.call(this); },
    set(v) { d.set.call(this, v); if (this._thd) this._thd(); }
  });
  const scan = root => (root.querySelectorAll ? root.querySelectorAll('input[type="date"]') : []).forEach(attach);
  const start = () => {
    const st = document.createElement('style');
    st.textContent = '.thd-hint{font-size:11.5px;line-height:1.3;color:#64748b;font-weight:600;margin-top:3px;letter-spacing:0}';
    document.head.appendChild(st);
    scan(document);
    new MutationObserver(ms => ms.forEach(m => m.addedNodes.forEach(n => { if (n.nodeType === 1) { if (n.matches && n.matches('input[type="date"]')) attach(n); else scan(n); } }))).observe(document.body, { childList: true, subtree: true });
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
