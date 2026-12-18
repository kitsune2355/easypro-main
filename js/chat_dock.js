/* js/chat_dock.js — กล่องแชทงานซ่อม (ฝั่งช่าง) แบบ Messenger · ใช้ RepairChat (js/repair_chat.js)
 *
 * อยู่ที่ main.php (กรอบนอก) => ค้างข้ามหน้า:
 *   window.CHAT_DOCK_CFG = { on: true|false, key: 'ผู้ใช้:หน่วยงาน', frame: 'content-iframe' } แล้วโหลดไฟล์นี้
 *   หน้าในกรอบ (maintenance_info.php) โหลดไฟล์นี้ด้วย => ใช้กล่องของ main.php ตัวเดียวกัน
 *   เปิดหน้าเดี่ยว ๆ (ไม่มี main.php) => สร้างกล่องในหน้านั้นเอง (window.CHAT_DOCK_CFG = { on })
 *
 * ไม่บังการทำงาน:
 *   - เปลี่ยนหน้า => คอม: ย่อเหลือแถบหัว วางในช่องที่เว้นไว้ใต้กรอบเนื้อหา (กรอบหดลง ไม่ทับอะไร) · มือถือ: ซ่อน (จำแท็บไว้)
 *   - หน้าที่บอกระยะด้านล่าง (ChatHost.bottomInset เช่น แถบปุ่มบันทึกของใบงาน) => กล่องอยู่เหนือแถบนั้น
 *   - หน้าต่างยืนยัน (SweetAlert) ในหน้าเนื้อหาเปิด => กล่องหลบชั่วคราว
 *   - หน้าแชท => ไม่แสดงกล่อง (แท็บยังอยู่)
 *   - ต่ำกว่าเมนูด้านบน (แจ้งเตือน / ผู้ใช้) — เมนูเปิดทับกล่องได้
 *   - กด F5 => แท็บเดิมกลับมาเป็นแถบย่อ (sessionStorage แยกตามผู้ใช้/หน่วยงาน)
 *
 * หน้าที่ให้กล่องรู้จัก (ไม่บังคับ): window.ChatHost = {
 *   jobOpen(id)   => true เมื่อใบงานนี้เปิดอยู่ (ซ่อนปุ่ม "เปิดใบงาน")
 *   openJob(row)  => เปิดใบงานในหน้านั้นเลย (ไม่มี => ไปหน้าข้อมูลแจ้งซ่อม ?id=)
 *   bottomInset() => ความสูงแถบด้านล่างที่ห้ามบัง (px ของหน้านั้น)
 *   onSync()      => กล่องเปลี่ยนสถานะ (เช่น อัปเดตตัวเลขบนปุ่มแชท)
 *   followJob(prevId, row) => ผู้ใช้สลับแท็บขณะเปิดดูใบงานของแท็บเดิม — เปลี่ยนใบงานตาม (ถามก่อนถ้ายังไม่บันทึก) }
 *
 * หลายงานพร้อมกัน = แท็บ (ไม่จำกัด · เลื่อนซ้าย-ขวา) — แท็บที่ไม่ได้ดูอยู่ดึงจำนวนข้อความใหม่ทุก 10 วินาที ในคำขอเดียว (unread_many · ไม่นับว่าอ่านแล้ว)
 * ✕ ที่หัวกล่อง = ปิดทุกแท็บ · ✕ บนแท็บ = ปิดเฉพาะงานนั้น · Esc ขณะพิมพ์ = ปิดงานที่ดูอยู่ · "แชททั้งหมด" => หน้าเมนูแชท
 */
(function () {
  // หน้าในกรอบ => ใช้กล่องของ main.php
  try { if (window.parent !== window && window.parent.ChatDock && window.parent.ChatDock.shell) { window.ChatDock = window.parent.ChatDock; return; } } catch (e) {}
  if (window.ChatDock) return;

  const CFG = window.CHAT_DOCK_CFG || {};
  const ON = !!CFG.on;
  const frame = CFG.frame ? document.getElementById(CFG.frame) : null;   // มี = กล่องอยู่ที่ main.php
  const AWAY = ['chat.php'];   // หน้าที่ไม่แสดงกล่อง — หน้าแชทมีกล่องคุยของตัวเองอยู่แล้ว (คู่มือ / การแสดงผล ยังค้างแชทไว้ได้)
  const SK = frame && CFG.key ? 'chatDock:' + CFG.key : '';
  const isMob = () => matchMedia('(max-width: 767px)').matches;
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const same = (a, b) => String(a) === String(b);
  // หน้าเดี่ยวที่อยู่ในกรอบอื่น (ไม่มีกล่องของ main.php) — มือถือขอแสดงเต็มจอจากกรอบนอก
  const frameMax = on => { if (frame) return; try { if (window.parent !== window && typeof parent.setFrameMax === 'function') parent.setFrameMax(on); } catch (e) {} };
  let el = null, box = null, tabs = [], act = null, chat = null, minimized = false, big = false, pushed = false, timer = null;
  let away = false, yielded = false, pageFile = null, keepOpen = false, afterBack = null;
  const cur = () => tabs.find(t => same(t.id, act)) || null;

  // ===== หน้าที่แสดงอยู่ (main.php = หน้าในกรอบ · หน้าเดี่ยว = ตัวเอง) =====
  function hostWin() { if (!frame) return window; try { return frame.contentWindow; } catch (e) { return null; } }
  function host() { try { const w = hostWin(); return w && w.ChatHost ? w.ChatHost : null; } catch (e) { return null; } }
  function hostFile() { try { return hostWin().location.pathname.split('/').pop() || ''; } catch (e) { return ''; } }
  function go(page, q) {
    let nav = null;
    if (frame) nav = window.navigate;
    else { try { if (window.parent !== window) nav = parent.navigate; } catch (e) {} }
    if (typeof nav === 'function') { nav(page, q); return; }
    location.href = page + q;
  }

  // ===== จำแท็บ (F5 แล้วยังอยู่) =====
  function save() {
    if (!SK) return;
    try { sessionStorage.setItem(SK, JSON.stringify({ tabs: tabs.map(t => ({ id: t.id, rp_format: t.rp_format, name: t.name })), act: act, big: big })); } catch (e) {}
  }
  function load() {
    if (!SK) return;
    try {
      const s = JSON.parse(sessionStorage.getItem(SK) || 'null');
      if (!s || !Array.isArray(s.tabs) || !s.tabs.length) return;
      tabs = s.tabs.filter(t => t && t.id).map(t => ({ id: t.id, rp_format: t.rp_format || '', name: t.name || '', unread: 0 }));
      act = tabs.some(t => same(t.id, s.act)) ? s.act : (tabs[0] ? tabs[0].id : null);
      big = !!s.big;
    } catch (e) {}
  }

  function build() {
    const st = document.createElement('style');
    st.textContent = `
#chat_dock{position:fixed;z-index:${frame ? 5 : 10001};background:#fff;display:flex;flex-direction:column}
#chat_dock.hidden,#chat_dock.away{display:none}
#chat_dock.yield:not(.min){visibility:hidden}
#chat_dock .cd-ib{width:30px;height:30px;flex:none;display:inline-flex;align-items:center;justify-content:center;border-radius:8px;color:#64748b}
#chat_dock .cd-ib:hover{background:#f1f5f9;color:#0f172a}
#chat_dock .cd-mob{display:none}
#chat_dock .cd-unread{display:none;min-width:18px;height:18px;padding:0 5px;border-radius:99px;background:#f43f5e;color:#fff;font-size:10px;font-weight:700;line-height:18px;text-align:center}
#chat_dock.min .cd-unread.on{display:inline-block}
#chat_dock .cd-tabs{display:none;align-items:center;gap:2px;padding:6px 6px 6px 8px;border-bottom:1px solid #e2e8f0;background:#f8fafc;flex:none;min-width:0}
#chat_dock .cd-tl{flex:1;min-width:0;display:flex;gap:6px;overflow-x:auto;scrollbar-width:none;scroll-behavior:smooth;overscroll-behavior-x:contain}
#chat_dock .cd-tl::-webkit-scrollbar{display:none}
#chat_dock .cd-arr{display:none;flex:none;width:24px;height:28px;align-items:center;justify-content:center;border-radius:8px;color:#475569}
#chat_dock .cd-arr:hover:not(:disabled){background:#e2e8f0;color:#0f172a}
#chat_dock .cd-arr:disabled{opacity:.25;cursor:default}
#chat_dock .cd-tabs.ovf .cd-arr{display:inline-flex}
#chat_dock.multi .cd-tabs{display:flex}
#chat_dock .cd-tab{flex:none;display:inline-flex;align-items:center;gap:4px;height:28px;padding:0 4px 0 10px;border-radius:99px;border:1px solid #e2e8f0;background:#fff;font-size:12px;font-weight:600;color:#475569;cursor:pointer;white-space:nowrap}
#chat_dock .cd-tab.on{background:#0284c7;border-color:#0284c7;color:#fff}
#chat_dock .cd-tab .cd-tn{min-width:16px;height:16px;padding:0 4px;border-radius:99px;background:#f43f5e;color:#fff;font-size:10px;line-height:16px;text-align:center}
#chat_dock .cd-tab .cd-tx{width:20px;height:20px;display:inline-flex;align-items:center;justify-content:center;border-radius:99px;opacity:.6}
#chat_dock .cd-tab .cd-tx:hover{opacity:1;background:rgba(15,23,42,.08)}
#chat_dock .cd-tab.on .cd-tx:hover{background:rgba(255,255,255,.2)}
#chat_dock .cd-all{flex:none;font-size:12px;font-weight:600;color:#0369a1;padding:0 6px;height:28px;display:inline-flex;align-items:center;gap:3px;white-space:nowrap}
#chat_dock .cd-all:hover{text-decoration:underline}
#chat_dock .cd-foot{flex:none;display:flex;align-items:center;justify-content:flex-end;gap:8px;padding:0 12px 6px;background:#f8fafc}
#chat_dock.multi .cd-foot:not(.tel){display:none}
#chat_dock.multi .cd-foot .cd-all{display:none}
#chat_dock .cd-call{margin-right:auto;min-width:0;height:28px;padding:0 10px 0 8px;border-radius:999px;background:#ecfdf5;color:#047857;font-size:12px;font-weight:600;display:inline-flex;align-items:center;gap:5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;transition:background .15s,color .15s}
#chat_dock .cd-call:hover{background:#10b981;color:#fff}
#chat_dock .cd-call[hidden]{display:none}
html.fs-scaled #chat_dock > *{zoom:var(--fs)}
@media (min-width:768px){
  #chat_dock{border:1px solid #e2e8f0;border-bottom:0;border-radius:14px 14px 0 0;box-shadow:0 10px 40px rgba(15,23,42,.30)}
  #chat_dock.min{height:auto !important;border-bottom:1px solid #e2e8f0;border-radius:12px;box-shadow:0 4px 16px rgba(15,23,42,.22)}
  #chat_dock.min .cd-body,#chat_dock.min .cd-tabs,#chat_dock.min .cd-foot{display:none}
  #chat_dock.min .cd-head{cursor:pointer;border-bottom:0}
  #chat_dock.min [data-a="big"]{display:none}
}
@media (max-width:767px){
  #chat_dock{inset:0 !important;width:auto !important;height:auto !important;z-index:${frame ? 9500 : 10001}}
  #chat_dock .cd-mob{display:inline-flex}
  #chat_dock .cd-desk{display:none}
}`;
    document.head.appendChild(st);
    el = document.createElement('div');
    el.id = 'chat_dock';
    el.className = 'hidden';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-label', 'แชท');
    el.innerHTML = `
      <!-- หัวกล่อง (กะทัดรัด): เลขที่ใบงาน + ผู้แจ้ง · ปุ่มไอคอน เปิดใบงาน / ขยาย / ย่อ / ปิด -->
      <div class="cd-head shrink-0 flex items-center gap-0.5 pl-3 pr-1 py-1.5 border-b border-slate-200" data-a="head">
        <button type="button" class="cd-ib cd-mob -ml-2 mr-0.5" data-a="back" aria-label="กลับ" title="กลับ"><i data-lucide="chevron-left" class="w-5 h-5"></i></button>
        <i data-lucide="messages-square" class="cd-desk w-4 h-4 mr-1.5 shrink-0 text-sky-600"></i>
        <div class="min-w-0 flex-1 leading-tight">
          <div class="flex items-center gap-1.5 min-w-0"><span class="cd-title text-[13px] font-bold text-slate-800 truncate">แชท</span><span class="cd-unread shrink-0"></span></div>
          <div class="cd-sub text-[11px] text-slate-500 truncate"></div>
        </div>
        <button type="button" class="cd-job cd-ib" data-a="job" title="เปิดใบงาน" aria-label="เปิดใบงาน"><i data-lucide="panel-right-open" class="w-4 h-4"></i></button>
        <button type="button" class="cd-ib cd-desk" data-a="big" title="ขยาย" aria-label="ขยาย"><i data-lucide="maximize-2" class="w-4 h-4"></i></button>
        <button type="button" class="cd-ib cd-desk" data-a="min" title="ย่อ" aria-label="ย่อ"><i data-lucide="minus" class="w-4 h-4"></i></button>
        <button type="button" class="cd-ib cd-desk" data-a="close" title="ปิดแชท" aria-label="ปิดแชท"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <div class="cd-tabs">
        <button type="button" class="cd-arr" data-dir="-1" title="แท็บก่อนหน้า" aria-label="แท็บก่อนหน้า"><i data-lucide="chevron-left" class="w-4 h-4"></i></button>
        <div class="cd-tl" role="tablist" aria-label="แชทที่เปิดอยู่"></div>
        <button type="button" class="cd-arr" data-dir="1" title="แท็บถัดไป" aria-label="แท็บถัดไป"><i data-lucide="chevron-right" class="w-4 h-4"></i></button>
        <button type="button" class="cd-all" data-a="all">แชททั้งหมด <i data-lucide="arrow-up-right" class="w-3.5 h-3.5"></i></button>
      </div>
      <div class="cd-body flex-1 min-h-0 flex flex-col p-3 pb-1 bg-slate-50"></div>
      <div class="cd-foot"><a class="cd-call" hidden href="#" aria-label="โทรหาผู้แจ้ง"><i data-lucide="phone" class="w-3.5 h-3.5 shrink-0"></i><span class="truncate"></span></a><button type="button" class="cd-all" data-a="all">แชททั้งหมด <i data-lucide="arrow-up-right" class="w-3.5 h-3.5"></i></button></div>`;
    document.body.appendChild(el);
    box = el.querySelector('.cd-body');
    // แท็บเกินความกว้าง: ลูกศร ‹ › · ล้อเมาส์ (ขึ้น-ลง => ซ้าย-ขวา) · ปัดนิ้ว (มือถือ/ทัชแพดเลื่อนได้อยู่แล้ว)
    const tabsBar = el.querySelector('.cd-tabs'), tl = el.querySelector('.cd-tl');
    tabsBar.addEventListener('wheel', e => {
      if (tl.scrollWidth <= tl.clientWidth) return;
      if (Math.abs(e.deltaY) > Math.abs(e.deltaX)) { e.preventDefault(); tl.style.scrollBehavior = 'auto'; tl.scrollLeft += e.deltaY; tl.style.scrollBehavior = ''; }
    }, { passive: false });
    tl.addEventListener('scroll', updArrows);
    window.addEventListener('resize', () => { layout(); updArrows(); });
    // กรอบเนื้อหาเปลี่ยนขนาด (พับเมนูซ้าย / แถบล่าง / เว้นที่ให้แถบย่อ) => จัดตำแหน่งใหม่
    if (window.ResizeObserver) new ResizeObserver(() => layout()).observe(frame ? frame.parentElement : document.documentElement);
    el.addEventListener('click', e => {
      const ar = e.target.closest('.cd-arr');
      if (ar) { e.stopPropagation(); tl.scrollBy({ left: (+ar.dataset.dir) * Math.max(120, tl.clientWidth * 0.7), behavior: 'smooth' }); return; }
      const x = e.target.closest('.cd-tx');
      if (x) { e.stopPropagation(); closeTab(x.closest('.cd-tab').dataset.id); return; }
      const t = e.target.closest('.cd-tab');
      if (t) { switchTab(t.dataset.id); return; }
      const b = e.target.closest('[data-a]'); if (!b) return;
      const a = b.dataset.a;
      if (a === 'head') { if (minimized) restore(); return; }
      e.stopPropagation();
      if (a === 'back') hide();
      else if (a === 'close') close();   // ทุกแท็บ — ปิดทีละงานใช้ ✕ บนแท็บ
      else if (a === 'min') minimized ? restore() : minimize();
      else if (a === 'big') { big = !big; setIcons(); apply(); updArrows(); save(); }
      else if (a === 'job') openJob();
      else if (a === 'all') openAll();
    });
    // Esc ขณะอยู่ในกล่องแชท => ปิดแชทงานที่ดูอยู่ (ไม่ปิดใบงานด้านหลัง)
    document.addEventListener('keydown', e => {
      if (e.key !== 'Escape' || !isOpen() || !el.contains(document.activeElement)) return;
      e.stopImmediatePropagation(); e.preventDefault();
      if (isMob()) hide(); else if (act != null) closeTab(act);
    }, true);
    // มือถือ: ปุ่มย้อนกลับของเครื่อง/ปัดกลับ => ซ่อนแชท
    window.addEventListener('popstate', () => {
      if (pushed) { pushed = false; if (isOpen()) hide(true); }
      if (afterBack) { const f = afterBack; afterBack = null; f(); }
    });
  }
  function setIcons() {
    const bb = el.querySelector('[data-a="big"]'), mb = el.querySelector('[data-a="min"]');
    bb.innerHTML = `<i data-lucide="${big ? 'minimize-2' : 'maximize-2'}" class="w-4 h-4"></i>`; bb.title = big ? 'ย่อขนาด' : 'ขยาย';
    mb.innerHTML = `<i data-lucide="${minimized ? 'chevron-up' : 'minus'}" class="w-4 h-4"></i>`; mb.title = minimized ? 'เปิดกล่องแชท' : 'ย่อ';
    if (window.lucide) lucide.createIcons();
  }
  const isOpen = () => !!(el && !el.classList.contains('hidden'));
  const showingJob = () => { const c = cur(), h = host(); try { return !!(c && h && h.jobOpen && h.jobOpen(c.id)); } catch (e) { return false; } };
  const short = t => (t.rp_format || ('#' + t.id)).replace(/^.*-(\d+-\d+)$/, '$1');   // DM-6912-9002 => 6912-9002

  // ===== ตำแหน่ง / ขนาด (คอม) — อิงกรอบเนื้อหาของ main.php · หน้าเดี่ยว = ทั้งจอ =====
  function area() {
    if (!frame) return { right: document.documentElement.clientWidth, bottom: window.innerHeight, width: document.documentElement.clientWidth, height: window.innerHeight, fs: 1 };
    const r = frame.parentElement.getBoundingClientRect();
    const fs = frame.offsetWidth ? frame.getBoundingClientRect().width / frame.offsetWidth : 1;   // ขนาดตัวอักษรทั้งโปรแกรม (--fs)
    return { right: r.right, bottom: r.bottom, width: r.width, height: r.height, fs: fs || 1 };
  }
  function layout() {
    if (!isOpen()) return;
    if (isMob()) { ['width', 'height', 'right', 'bottom'].forEach(k => { el.style[k] = ''; }); return; }
    const a = area(), W = document.documentElement.clientWidth, H = window.innerHeight;
    el.style.width = Math.max(260, Math.min((big ? 500 : 380) * a.fs, a.width - 24)) + 'px';
    el.style.right = Math.max(0, W - a.right + 20) + 'px';
    if (minimized) {
      el.style.height = '';
      // แถบย่ออยู่ในช่องที่เว้นไว้ใต้กรอบเนื้อหา (ดู reserve) — หน้าเดี่ยว = ชิดขอบล่างจอ (เว้นที่ด้วย padding ของ body)
      el.style.bottom = (frame ? Math.max(0, H - a.bottom - 6 - el.offsetHeight) : 0) + 'px';
      return;
    }
    let inset = 0; const h = host();
    if (h && h.bottomInset) { try { inset = Math.max(0, +h.bottomInset() || 0) * a.fs; } catch (e) {} }
    const maxH = Math.max(200, a.height - inset - 8);
    el.style.height = (big ? maxH : Math.min(540 * a.fs, maxH)) + 'px';
    el.style.bottom = Math.max(0, H - a.bottom + inset) + 'px';
  }
  // ย่ออยู่ (คอม) => เว้นที่ด้านล่างเท่าความสูงแถบ — กรอบเนื้อหา/หน้าหดลง แถบไม่ทับตาราง ปุ่ม หรือแถบแบ่งหน้า
  function reserve() {
    const on = !!(el && isOpen() && minimized && !away && !isMob());
    if (frame) {
      const wrap = frame.parentElement.parentElement;
      wrap.style.paddingBottom = '';
      if (on) wrap.style.paddingBottom = ((parseFloat(getComputedStyle(wrap).paddingBottom) || 0) + el.offsetHeight + 6) + 'px';
    } else {
      document.body.style.paddingBottom = on ? (el.offsetHeight + 4) + 'px' : '';
      if (typeof gridApi !== 'undefined' && gridApi && typeof gridApi.checkGridSize === 'function') { try { gridApi.checkGridSize(); } catch (e) {} }
    }
  }
  function apply() {
    if (!el) return;
    el.classList.toggle('min', minimized);
    el.classList.toggle('big', big);
    el.classList.toggle('away', away);
    el.classList.toggle('yield', yielded);
    reserve(); layout();
  }

  function renderTabs() {
    el.classList.toggle('multi', tabs.length > 1);
    const xb = el.querySelector('[data-a="close"]'); xb.title = tabs.length > 1 ? 'ปิดแชททั้งหมด (' + tabs.length + ' งาน)' : 'ปิดแชท'; xb.setAttribute('aria-label', xb.title);
    const tl = el.querySelector('.cd-tl');
    tl.innerHTML = tabs.map(t => `
      <div class="cd-tab${same(t.id, act) ? ' on' : ''}" data-id="${esc(t.id)}" role="tab" aria-selected="${same(t.id, act)}" title="${esc(t.rp_format)}${t.name ? ' · ' + esc(t.name) : ''}">
        <span>${esc(short(t))}</span>${t.unread > 0 && !same(t.id, act) ? `<span class="cd-tn">${t.unread > 99 ? '99+' : t.unread}</span>` : ''}
        <span class="cd-tx" title="ปิดแชทนี้" aria-label="ปิดแชทนี้"><i data-lucide="x" class="w-3 h-3"></i></span>
      </div>`).join('');
    const total = tabs.reduce((s, t) => s + (minimized || !same(t.id, act) ? (t.unread || 0) : 0), 0);
    const u = el.querySelector('.cd-unread'); u.textContent = total > 99 ? '99+' : String(total); u.classList.toggle('on', total > 0);
    if (window.lucide) lucide.createIcons();
    updArrows();
    const on = el.querySelector('.cd-tab.on');
    if (on && (on.offsetLeft < tl.scrollLeft || on.offsetLeft + on.offsetWidth > tl.scrollLeft + tl.clientWidth)) tl.scrollLeft = on.offsetLeft - 8;
  }
  // ลูกศรแสดงเมื่อแท็บล้น · จางเมื่อสุดทางซ้าย/ขวาแล้ว
  function updArrows() {
    if (!el) return;
    const bar = el.querySelector('.cd-tabs'), tl = el.querySelector('.cd-tl');
    const ovf = tl.scrollWidth > tl.clientWidth + 1;
    bar.classList.toggle('ovf', ovf);
    const [pv, nx] = bar.querySelectorAll('.cd-arr');
    pv.disabled = !ovf || tl.scrollLeft <= 1;
    nx.disabled = !ovf || tl.scrollLeft + tl.clientWidth >= tl.scrollWidth - 1;
  }
  function sync() {   // ปุ่ม "เปิดใบงาน" แสดงเมื่อใบงานของแชทที่ดูอยู่ยังไม่ได้เปิด · ตำแหน่งตามแถบล่างของหน้า (เช่น ใบงานเปิด/ปิด)
    if (!el) return;
    const c = cur();
    el.querySelector('.cd-title').textContent = c && c.rp_format ? c.rp_format : 'แชท';
    el.querySelector('.cd-sub').textContent = c ? (c.name ? 'ผู้แจ้ง ' + c.name : 'แชทกับผู้แจ้ง') : '';
    el.querySelector('.cd-job').style.display = !c || showingJob() ? 'none' : '';
    // โทรหาผู้แจ้ง: เบอร์จาก API แชท (โหลดแล้วจำไว้ในแท็บ)
    const tel = c && c.tel ? String(c.tel).replace(/[^\d+]/g, '') : '', call = el.querySelector('.cd-call');
    call.hidden = tel.length < 3; call.href = tel.length >= 3 ? 'tel:' + tel : '#';
    call.title = 'โทรหาผู้แจ้ง ' + (c && c.tel ? c.tel : '');
    call.querySelector('span').textContent = 'โทรหาผู้แจ้ง ' + (c && c.tel ? c.tel : '');
    el.querySelector('.cd-foot').classList.toggle('tel', tel.length >= 3);
    layout();
    const h = host(); if (h && h.onSync) { try { h.onSync(); } catch (e) {} }
  }
  function mount() {
    const c = cur(); if (chat || !c) return;
    chat = RepairChat.mount(box, { id: c.id, as: 'staff', onLoad: j => {
      if (j && j.reporter_phone != null && c.tel !== j.reporter_phone) { c.tel = j.reporter_phone; sync(); }
      try { const rb = window.refreshChatBadge || (window.parent !== window && window.parent.refreshChatBadge); if (rb) rb(); } catch (e) {}
    } });
  }
  function unmount() { if (chat) { chat.destroy(); chat = null; } if (box) box.innerHTML = ''; }
  // จำนวนข้อความใหม่ของแท็บที่ไม่ได้ดูอยู่ (ย่ออยู่ = ทุกแท็บ)
  async function pollUnread() {
    const list = tabs.filter(t => minimized || !same(t.id, act));
    for (let i = 0; i < list.length; i += 100) {   // API รับครั้งละ ≤ 100 ใบ
      const part = list.slice(i, i + 100);
      try {
        const j = await fetch('handle_repair_chat.php?action=unread_many&as=staff&ids=' + part.map(t => encodeURIComponent(t.id)).join(','), { cache: 'no-store' }).then(r => r.json());
        if (j.success && j.unread) part.forEach(t => { if (j.unread[t.id] != null) t.unread = j.unread[t.id]; });
      } catch (e) {}
    }
    if (isOpen()) renderTabs();
  }
  function startPoll() { stopPoll(); if (tabs.length > 1 || minimized) { pollUnread(); timer = setInterval(() => { if (!document.hidden) pollUnread(); }, 10000); } }
  function stopPoll() { if (timer) { clearInterval(timer); timer = null; } }
  function activate(id) {
    if (!tabs.some(t => same(t.id, id))) return;
    if (same(id, act) && chat) { chat.focus(); return; }
    unmount();
    act = tabs.find(t => same(t.id, id)).id;
    cur().unread = 0;
    if (!minimized) mount();
    renderTabs(); sync(); startPoll(); save();
    if (!minimized && matchMedia('(pointer:fine)').matches) setTimeout(() => chat && chat.focus(), 150);
  }
  // ผู้ใช้กดสลับแท็บ — เปิดดูใบงานของแท็บเดิมอยู่ => ใบงานเปลี่ยนตามแท็บใหม่ (หน้าเป็นคนถามถ้ามีข้อมูลที่ยังไม่บันทึก)
  //  ปิดแท็บแล้วสลับไปแท็บข้าง ๆ เอง => ใบงานไม่เปลี่ยน
  function switchTab(id) {
    const prev = act, h = host();
    let follow = false;
    try { follow = prev != null && !same(id, prev) && !!(h && h.followJob && h.jobOpen && h.jobOpen(prev)); } catch (e) {}
    activate(id);
    const c = cur();
    if (follow && c) { try { h.followJob(prev, { id: c.id, rp_format: c.rp_format, name: c.name }); } catch (e) {} }
  }
  function show() {
    const was = isOpen();
    el.classList.remove('hidden');
    if (isMob()) {
      frameMax(true);
      document.documentElement.style.overflow = 'hidden';
      if (!was && !pushed) { try { history.pushState({ chatDock: 1 }, ''); pushed = true; } catch (e) {} }
    }
  }
  function open(r) {
    if (!ON || !r || !r.id || !window.RepairChat) return;
    if (!el) build();
    let t = tabs.find(x => same(x.id, r.id));
    if (!t) { t = { id: r.id, rp_format: r.rp_format || '', name: r.name || '', unread: 0 }; tabs.push(t); }
    else { if (r.rp_format) t.rp_format = r.rp_format; if (r.name) t.name = r.name; }
    away = false;
    show();
    if (minimized) { minimized = false; unmount(); }
    setIcons(); apply();
    act = null; activate(t.id);
  }
  function minimize() {
    if (isMob()) return;
    minimized = true;
    unmount(); setIcons(); renderTabs(); apply(); startPoll();
  }
  function restore() {
    minimized = false;
    const c = cur(); if (c) c.unread = 0;
    apply(); mount(); setIcons(); renderTabs(); sync(); startPoll();
    if (matchMedia('(pointer:fine)').matches) setTimeout(() => chat && chat.focus(), 150);
  }
  // ซ่อนกล่อง (มือถือ ‹ / ย้อนกลับ / เปลี่ยนหน้า) — แท็บยังจำไว้ เปิดแชทครั้งต่อไปจะเห็นแท็บเดิม
  function hide(fromPop) {
    if (!el || !isOpen()) return;
    el.classList.add('hidden');
    unmount(); stopPoll(); minimized = false; apply();
    frameMax(false);
    let drawer = false;
    if (!frame) { const d = document.getElementById('ud_drawer'); drawer = !!(d && !d.classList.contains('translate-x-full')); }
    if (!drawer) document.documentElement.style.overflow = '';
    if (pushed && !fromPop) { pushed = false; try { history.back(); } catch (e) {} }
    const h = host(); if (h && h.onSync) { try { h.onSync(); } catch (e) {} }
  }
  function closeTab(id) {
    const i = tabs.findIndex(t => same(t.id, id)); if (i < 0) return;
    tabs.splice(i, 1);
    save();
    if (!tabs.length) { act = null; hide(); return; }
    if (same(id, act)) { act = null; unmount(); activate(tabs[Math.min(i, tabs.length - 1)].id); }
    else { renderTabs(); startPoll(); }
  }
  function close() { tabs = []; act = null; save(); hide(); }   // ปิดทั้งหมด
  // มือถือ: ซ่อนแชท (ย้อนประวัติที่แชทเพิ่มไว้) แล้วค่อยไปหน้าอื่น — ไปพร้อมกันการย้อนจะพาหน้าใหม่กลับ
  function hideThen(fn) {
    if (!pushed) { hide(); fn(); return; }
    afterBack = fn;
    hide();
    setTimeout(() => { if (afterBack) { const f = afterBack; afterBack = null; f(); } }, 600);   // สำรอง: ไม่มี popstate
  }
  function openJob() {
    const c = cur(); if (!c) return;
    const r = { id: c.id, rp_format: c.rp_format, name: c.name };
    const h = host();
    const run = () => {
      if (h && h.openJob) { h.openJob(r); return; }   // อยู่หน้าข้อมูลแจ้งซ่อม => เปิดใบงานเลย กล่องแชทอยู่ต่อ
      go('maintenance_info.php', '?id=' + encodeURIComponent(c.id));   // หน้าอื่น => ไปหน้าข้อมูลแจ้งซ่อม เปิดใบงานนี้
    };
    if (isMob()) { hideThen(run); return; }   // มือถือ: ซ่อนแชทแล้วเปิดใบงาน (ซ้อนกันไม่ได้บนจอเล็ก)
    if (!(h && h.openJob)) keepOpen = true;   // คอม: ไปหน้าข้อมูลแจ้งซ่อมแล้วกล่องแชทไม่ย่อ
    run();
  }
  function openAll() {               // หน้าเมนูแชท (รายการแชททั้งหมด) เปิดที่งานที่ดูอยู่
    const c = cur(), run = () => go('chat.php', c ? '?id=' + encodeURIComponent(c.id) : '');
    if (isMob()) hideThen(run); else run();
  }

  // ===== หน้าในกรอบเปลี่ยน (main.php) =====
  //  หน้าใหม่ => คอม: ย่อ (เว้นเปิดใบงานจากกล่อง) · มือถือ: ซ่อน · หน้าแชท => ไม่แสดงกล่อง
  function onPage() {
    const f = hostFile(), changed = pageFile !== null && f !== pageFile;
    pageFile = f;
    away = AWAY.indexOf(f) >= 0;
    yielded = false;
    if (el && isOpen() && (changed || away) && !keepOpen) {
      if (isMob()) { pushed = false; hide(true); }   // เปลี่ยนหน้าแล้ว — ไม่ย้อนประวัติ (จะพาหน้าใหม่กลับ)
      else if (!minimized) minimize();
    }
    keepOpen = false;
    watchDialogs();
    apply(); sync();
  }
  // หน้าต่างยืนยัน (SweetAlert) ของหน้าเนื้อหาเปิด => กล่องแชท (ที่กางอยู่) หลบชั่วคราว ไม่บังปุ่มยืนยัน
  function watchDialogs() {
    let doc; try { doc = frame ? frame.contentDocument : document; } catch (e) { return; }
    if (!doc || !doc.body || doc.body.__cdWatch) return;
    doc.body.__cdWatch = true;
    const chk = () => {
      const y = !!doc.querySelector('.swal2-container');
      if (y !== yielded) { yielded = y; apply(); }
    };
    new MutationObserver(chk).observe(doc.body, { childList: true });
    chk();
  }

  // เริ่มต้น (main.php): แท็บที่จำไว้ => แถบย่อ (คอม) · มือถือ = ซ่อนไว้ แตะแชทงานไหนจะเห็นแท็บเดิม
  if (frame && ON) {
    load();
    const start = () => {
      if (!tabs.length || !window.RepairChat) return;
      if (!el) build();
      if (isMob()) return;
      minimized = true; el.classList.remove('hidden');
      setIcons(); renderTabs(); sync(); apply(); startPoll();
    };
    if (document.body) start(); else document.addEventListener('DOMContentLoaded', start);
    // หน้าใหม่พร้อมใช้ (DOM โหลดเสร็จ) => จัดกล่องทันที ไม่รอรูปในหน้าโหลดครบ (load ของหน้าที่มีรูปมาก เช่น คู่มือ มาช้าหลายวินาที)
    let lastDoc = null;
    const check = () => {
      let d; try { d = frame.contentDocument; } catch (e) { return; }
      if (!d || d === lastDoc || d.readyState === 'loading' || !d.body || d.location.href === 'about:blank') return;
      lastDoc = d; onPage();
    };
    frame.addEventListener('load', check);
    setInterval(check, 300);
  } else if (!frame) {
    if (document.body) watchDialogs(); else document.addEventListener('DOMContentLoaded', watchDialogs);
  }

  const isOpenFor = id => isOpen() && !minimized && same(act, id);
  const has = id => tabs.some(t => same(t.id, id));
  window.ChatDock = { open, close, closeTab, hide, sync, isOpenFor, has, shell: !!frame };
})();
