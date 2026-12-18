<?php
// my_repairs.php — ติดตามงานแจ้งซ่อม (เมนูใน main2.php สำหรับผู้แจ้งที่เข้าผ่าน QR Code)
//  รายการ = ใบงานที่แจ้งด้วยบัญชีนี้ทั้งหมด (handle_my_repairs.php) · บัญชีกลางมีผู้แจ้งหลายคน => ค้นหาชื่อผู้แจ้ง / เลขที่ / ปัญหาที่พบ
//  เน้นมือถือ: ช่องค้นหา + ปุ่มสลับสถานะ · แตะรายการ => รายละเอียด (ปุ่มย้อนกลับ) · จอคอม: รายการซ้าย / รายละเอียดขวา (ข้อมูล | ไทม์ไลน์)
@session_start();
include "config_ctrl/checksession.php";
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
  <?php include __DIR__ . "/config_ctrl/ux_head.php"; /* มือถือ: ไม่ซูมเอง (iOS) · วันที่ไทยใต้ช่องวันที่ · ตัวหนังสือขั้นต่ำ */ ?>
  <title>ติดตามงานแจ้งซ่อม</title>
  <script src="https://cdn.tailwindcss.com/3.4.17"></script>
  <script src="https://unpkg.com/lucide@1.94.0/dist/umd/lucide.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <script src="js/repair_chat.js?v=<?php echo (int)@filemtime(__DIR__ . '/js/repair_chat.js'); ?>"></script>
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <style>
    html, body { height: 100%; }
    body { font-family: 'Prompt', sans-serif; background: #fff; color: #0f172a; -webkit-tap-highlight-color: transparent; }
    .inp { border: 1px solid #e2e8f0; border-radius: 10px; padding: 8px 32px 8px 34px; font-size: 14px; outline: none; width: 100%; background: #fff; }
    .inp:focus { box-shadow: 0 0 0 3px rgba(14,165,233,.2); border-color: #7dd3fc; }
    .seg { display: flex; gap: 2px; padding: 3px; background: #f1f5f9; border-radius: 12px; overflow-x: auto; scrollbar-width: none; }
    .seg::-webkit-scrollbar { display: none; }
    .seg button { flex: 1 0 auto; padding: 6px 10px; border-radius: 9px; font-size: 13px; color: #475569; white-space: nowrap; }
    .seg button b { font-weight: 600; margin-left: 3px; color: #94a3b8; }
    .seg button.on { background: #fff; color: #0f172a; font-weight: 600; box-shadow: 0 1px 3px rgba(15,23,42,.12); }
    .seg button.on b { color: var(--c, #006B9F); }
    /* รายการงาน: การ์ดแยกกล่อง เว้นระยะ · ส่วนบน = งานอะไร · เส้นประ · ส่วนล่าง = ที่ไหน / ใคร / เมื่อไร */
    #list { background: #f8fafc; padding: 10px; }
    .row { position: relative; padding: 12px 14px 11px 16px; margin-bottom: 8px; background: #fff; border: 1px solid #e8edf3; border-radius: 14px; cursor: pointer; overflow: hidden; transition: border-color .15s, box-shadow .15s; }
    .row-sub { margin-top: 9px; padding-top: 8px; border-top: 1px dashed #e8edf3; display: grid; gap: 3px; font-size: 11.5px; color: #64748b; }
    .row-sub .ln { display: flex; align-items: center; gap: 6px; min-width: 0; }
    .clamp2 { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    .row::before { content: ''; position: absolute; left: 0; top: 0; bottom: 0; width: 3px; background: var(--c, #cbd5e1); }
    .row:active, .row:hover { border-color: #cbd5e1; box-shadow: 0 2px 8px rgba(15,23,42,.05); }
    .row.on { border-color: #7dd3fc; box-shadow: 0 0 0 3px rgba(14,165,233,.12); }
    .pill { font-size: 11px; font-weight: 600; padding: 1px 8px; border-radius: 9999px; white-space: nowrap; }
    .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; }
    .tl-dot { width: 12px; height: 12px; border-radius: 9999px; flex-shrink: 0; margin-top: 4px; }
    .tl-done { background: #10b981; } .tl-current { background: #0ea5e9; box-shadow: 0 0 0 4px rgba(14,165,233,.2); }
    .tl-todo { background: #e2e8f0; } .tl-cancel { background: #f43f5e; }
    .bar > div { flex: 1; height: 5px; border-radius: 9999px; background: #e2e8f0; }
    .bar > div.done { background: #10b981; } .bar > div.now { background: #0ea5e9; } .bar > div.cancel { background: #f43f5e; }
    /* ข้อมูลใบงาน: ตารางคุณสมบัติ (ไอคอน | หัวข้อ | ค่า) */
    .pr { display: flex; gap: 8px; align-items: flex-start; padding: 7px 0; border-bottom: 1px dashed #eef2f6; font-size: 14px; min-width: 0; }
    .pr-l { width: 104px; flex-shrink: 0; font-size: 13px; color: #64748b; }
    .pr-v { flex: 1; min-width: 0; color: #1e293b; word-break: break-word; }
    .scroll-y { overflow-y: auto; overscroll-behavior: contain; -webkit-overflow-scrolling: touch; }
    @media (max-width: 1023px) { #app.detail-open #left { display: none; } #app:not(.detail-open) #right { display: none; } }
    /* จอคอม: แผงรายละเอียดสูงพอดีจอแม้ข้อมูลน้อย (กล่องข้อมูลใบงาน / ความคืบหน้า ยืดลงถึงขอบล่าง) */
    @media (min-width: 1024px) { #detail { min-height: 100%; display: flex; flex-direction: column; } #detail > .dgrid { flex: 1; } }
    .viewer img, .viewer video { max-width: 100%; max-height: 75vh; margin: 0 auto; border-radius: 12px; background: #000; }
  </style>
</head>
<body>
<div id="app" class="h-full flex flex-col lg:grid lg:grid-cols-[380px_1fr]">
  <!-- รายการ -->
  <section id="left" class="flex-1 min-h-0 flex flex-col lg:border-r border-slate-200">
    <div class="flex-none px-3 pt-3 pb-2.5 border-b border-slate-200 space-y-2">
      <div class="flex items-center gap-2">
        <h1 class="flex-1 font-bold text-base">ติดตามงานแจ้งซ่อม</h1>
        <button type="button" id="btn-refresh" class="p-2 -mr-1 rounded-lg text-slate-500 hover:bg-slate-100" title="อัปเดต"><i data-lucide="refresh-cw" class="w-4 h-4"></i></button>
      </div>
      <div class="relative">
        <i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"></i>
        <input id="f-q" type="search" class="inp" placeholder="ค้นหาชื่อผู้แจ้ง / เลขที่ / ปัญหาที่พบ" enterkeyhint="search" autocomplete="off">
        <button type="button" id="q-clear" class="hidden absolute right-2 top-1/2 -translate-y-1/2 p-1 rounded text-slate-400 hover:text-slate-600" aria-label="ล้างคำค้น"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <div id="f-status" class="seg" role="tablist" aria-label="สถานะ"></div>
    </div>
    <div id="list" class="flex-1 min-h-0 scroll-y"></div>
  </section>

  <!-- รายละเอียด -->
  <section id="right" class="flex-1 min-h-0 scroll-y bg-slate-50">
    <div id="detail" class="p-3 sm:p-5"></div>
  </section>
</div>

<script>
(function () {
  const $ = id => document.getElementById(id);
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const API = 'handle_my_repairs.php';
  const ST = { pending: ['#fef3c7', '#92400e', '#f59e0b'], received: ['#e0f2fe', '#075985', '#0ea5e9'], inprogress: ['#dbeafe', '#1e40af', '#3b82f6'],
               hold: ['#ede9fe', '#5b21b6', '#8b5cf6'], completed: ['#d1fae5', '#065f46', '#10b981'], cancel: ['#ffe4e6', '#9f1239', '#f43f5e'] };
  const STATUS = [['all', 'ทั้งหมด', '#006B9F'], ['open', 'ยังไม่เสร็จ', '#0284c7'], ['completed', 'เสร็จแล้ว', '#059669'], ['cancel', 'ยกเลิก', '#e11d48']];
  const icons = () => { if (window.lucide) lucide.createIcons(); };
  const wide = () => matchMedia('(min-width: 1024px)').matches;
  const pill = (k, l) => { const c = ST[k] || ['#f1f5f9', '#475569']; return `<span class="pill" style="background:${c[0]};color:${c[1]}">${esc(l)}</span>`; };

  // ?status=completed (แจ้งเตือน มีหลายงานรอประเมิน) => เปิดที่แท็บนั้น
  const initSt = new URLSearchParams(location.search).get('status');
  let f = { status: STATUS.some(x => x[0] === initSt) ? initSt : 'all', q: '' }, counts = { all: 0, open: 0, completed: 0, cancel: 0 };
  let items = [], more = false, sel = 0, loading = false, seq = 0, wantEval = 0;

  const get = params => fetch(API + '?' + new URLSearchParams(params), { cache: 'no-store' }).then(r => r.json());

  // ---------- ตัวกรองสถานะ (ปุ่มสลับ) ----------
  function renderStatus() {
    $('f-status').innerHTML = STATUS.map(([k, l, c]) => `<button type="button" role="tab" aria-selected="${f.status === k}" data-s="${k}" class="${f.status === k ? 'on' : ''}" style="--c:${c}">${l}<b>${counts[k]}</b></button>`).join('');
  }

  // ---------- รายการ ----------
  async function load(append) {
    const my = ++seq;
    loading = true;
    if (!append) $('list').innerHTML = '<div class="py-10 text-center text-sm text-slate-400">กำลังโหลด...</div>';
    let r;
    try { r = await get({ action: 'list', status: f.status, q: f.q, offset: append ? items.length : 0 }); } catch (e) { r = { success: false, error: 'เชื่อมต่อไม่สำเร็จ' }; }
    if (my !== seq) return;
    loading = false;
    if (!r.success) { $('list').innerHTML = `<div class="py-10 text-center text-sm text-rose-600">${esc(r.error || 'โหลดไม่สำเร็จ')}</div>`; return; }
    items = append ? items.concat(r.items) : r.items;
    more = r.more;
    counts = r.counts;
    renderStatus();
    renderList();
    if (!append && wide() && (!sel || !items.some(i => i.id === sel)) && items[0]) select(items[0].id);
    if (!append && wide() && !items.length) { sel = 0; emptyDetail(); }
  }
  // การ์ด: สถานที่ (บรรทัดของตัวเอง) · ช่างอยู่ท้ายบรรทัดผู้แจ้ง/วันที่ — สีเทาทั้งหมดให้อ่านสบาย (สถานะดูจากป้ายสีมุมขวา)
  const svg = d => `<svg viewBox="0 0 24 24" class="w-3.5 h-3.5 flex-none text-slate-400" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${d}</svg>`;
  const IC_PIN = svg('<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>');
  const IC_TECH = svg('<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>');
  const IC_USER = svg('<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>');
  const cardLoc = it => it.loc ? `<div class="ln card-loc" title="สถานที่">${IC_PIN}<span class="truncate">${esc(it.loc)}</span></div>` : '';
  const cardTech = it => it.techs ? `<span class="card-tech flex items-center gap-1.5 min-w-0 max-w-[45%]" title="ช่าง: ${esc(it.techs)}">${IC_TECH}<span class="truncate">${esc(it.techs)}</span></span>` : '';
  function renderList() {
    if (!items.length) {
      $('list').innerHTML = `<div class="py-14 px-6 text-center text-slate-500"><i data-lucide="inbox" class="w-9 h-9 mx-auto text-slate-300"></i>
        <p class="mt-2 text-sm">${f.q || f.status !== 'all' ? 'ไม่พบงานตามที่ค้นหา' : 'ยังไม่มีงานแจ้งซ่อมจากบัญชีนี้'}</p></div>`;
      icons(); return;
    }
    $('list').innerHTML = items.map(it => `<div class="row${sel === it.id ? ' on' : ''}" data-id="${it.id}" style="--c:${(ST[it.status] || [])[2] || '#cbd5e1'}">
        <div class="flex items-center justify-between gap-2"><b class="text-[14px] font-semibold tracking-tight">${esc(it.rp)}</b>${pill(it.status, it.label)}</div>
        <div class="text-[13.5px] leading-snug text-slate-700 mt-1 clamp2">${esc(it.detail)}</div>
        <div class="row-sub">
          ${cardLoc(it)}
          <div class="ln justify-between gap-3"><span class="flex items-center gap-1.5 min-w-0">${IC_USER}<span class="truncate">${esc(it.name || '-')} <span class="text-slate-400">· ${esc(it.date)}</span></span></span>${cardTech(it)}</div>
        </div>
      </div>`).join('') + (more ? '<button type="button" id="more" class="w-full py-3 text-sm text-slate-400">กำลังโหลดเพิ่ม...</button>'
        : `<div class="py-3 text-center text-xs text-slate-300">แสดงครบ ${items.length} งาน</div>`);
    watchMore();
  }
  // เลื่อนใกล้ท้ายรายการ => โหลดเพิ่มอีก 10 (ปุ่มยังกดเองได้ ถ้าเบราว์เซอร์ไม่รองรับ)
  let io = null;
  function watchMore() {
    const btn = $('more');
    if (!btn) return;
    if (!('IntersectionObserver' in window)) { btn.textContent = 'โหลดเพิ่ม'; btn.classList.replace('text-slate-400', 'text-[#006B9F]'); return; }
    if (!io) io = new IntersectionObserver(es => { if (es.some(e => e.isIntersecting) && more && !loading) load(true); }, { root: $('list'), rootMargin: '0px 0px 40px 0px' });
    io.disconnect();
    io.observe(btn);
  }

  // ---------- รายละเอียด ----------
  function emptyDetail() {
    dropChat();
    $('detail').innerHTML = '<div class="min-h-[60vh] flex flex-col items-center justify-center text-center text-slate-400"><i data-lucide="mouse-pointer-click" class="w-9 h-9 text-slate-300"></i><p class="mt-2 text-sm">เลือกงานจากรายการ</p></div>';
    icons();
  }
  function bar(d) {
    if (d.status === 'cancel') return '<div class="bar flex gap-1"><div class="done"></div><div class="cancel"></div><div class="cancel"></div><div class="cancel"></div></div>';
    const n = { pending: 1, received: 2, inprogress: 3, hold: 3, completed: 4 }[d.status] || 1;
    return '<div class="bar flex gap-1">' + [1, 2, 3, 4].map(i => `<div class="${i < n || (i === n && d.status === 'completed') ? 'done' : i === n ? 'now' : ''}"></div>`).join('') + '</div>'
      + '<div class="grid grid-cols-4 text-[10px] text-slate-400 mt-1"><span>แจ้งซ่อม</span><span>รับเรื่อง</span><span>กำลังซ่อม</span><span class="text-right">เสร็จ</span></div>';
  }
  // แชทกับช่าง (js/repair_chat.js) — รีเฟรชรายละเอียดงานเดิมใช้กล่องแชทเดิม (ข้อความที่พิมพ์ค้างไม่หาย)
  let chat = null, chatFor = 0, chatEl = null;
  function dropChat() { if (chat) chat.destroy(); chat = null; chatFor = 0; chatEl = null; }
  function mountChat(id) {
    const slot = $('chat-slot'); if (!slot || !window.RepairChat) { dropChat(); return; }   // หน่วยงานปิดแชท => ไม่มีช่องแชท
    if (chat && chatFor === id && chatEl) { slot.appendChild(chatEl); return; }
    dropChat();
    chatEl = document.createElement('div');
    chatEl.className = 'flex-1 min-h-0 flex flex-col';
    slot.appendChild(chatEl);
    chatFor = id;
    chat = RepairChat.mount(chatEl, { id, as: 'reporter' });
  }
  // งานพัก: เหตุผลที่ช่างระบุ · พักตั้งแต่ · วันที่คาดว่ากลับมาทำ (h จาก tk_detail)
  function holdInfo(h) {
    if (!h) return '';
    const row = (k, v, strong) => `<div class="flex gap-2"><span class="text-violet-500 shrink-0 w-[6.5rem]">${k}</span><span class="min-w-0 break-words ${strong ? 'font-semibold' : ''}">${v}</span></div>`;
    return `<div class="text-xs mt-1.5 text-violet-800 space-y-0.5">
        ${h.why ? row('รายละเอียด', esc(h.why)) : ''}
        ${row('พักตั้งแต่', esc(h.since))}
        ${row('คาดว่ากลับมาทำ', h.eta ? esc(h.eta) : '<span class="text-violet-500">ช่างยังไม่ได้ระบุ</span>', !!h.eta)}
      </div>`;
  }
  // งานพัก => ปุ่ม "เตือนช่าง" (handle_repair_remind.php · กดได้ทุก r.hours ชม.)
  function remindHtml(r) {
    if (!r) return '';
    return r.can
      ? `<div class="mt-3 flex items-center gap-3"><button type="button" id="remind" class="shrink-0 h-10 px-4 rounded-xl bg-violet-600 hover:bg-violet-700 active:scale-[.97] text-white text-sm font-semibold inline-flex items-center gap-1.5 shadow-sm"><i data-lucide="bell-ring" class="w-4 h-4"></i>เตือนช่าง</button>
         <span class="text-xs text-violet-700">${r.count ? `เตือนแล้ว ${r.count} ครั้ง · ` : ''}ส่งแจ้งเตือนให้ช่างกลับมาติดตามงานนี้</span></div>`
      : `<div class="mt-3 flex items-center gap-3"><span class="shrink-0 h-10 px-4 rounded-xl bg-white border border-violet-200 text-violet-400 text-sm font-semibold inline-flex items-center gap-1.5"><i data-lucide="bell" class="w-4 h-4"></i>เตือนแล้ว</span>
         <span class="text-xs text-violet-700">เตือนช่างแล้ว ${r.count} ครั้ง · ล่าสุด ${esc(r.last)}<br>เตือนได้อีกครั้ง ${esc(r.next)}</span></div>`;
  }
  // งานเสร็จ => ประเมินความพึงพอใจ (handle_repair_eval.php · ใบงานละ 1 ครั้ง) / ผลที่ประเมินแล้ว
  const EV_LBL = ['', 'ควรปรับปรุง', 'พอใช้', 'ปานกลาง', 'ดี', 'ดีมาก'];
  const stars = n => `<span class="text-amber-400">${'★'.repeat(n)}</span><span class="text-slate-300">${'★'.repeat(5 - n)}</span>`;
  function evalHtml(ev) {
    if (!ev) return '';
    if (ev.done) return `<div id="eval" class="card p-4"><div class="text-sm font-bold">ผลการประเมินของคุณ</div>
        <div class="mt-1 flex items-center gap-2"><span class="text-2xl leading-none tracking-wide">${stars(ev.score)}</span><span class="text-sm font-semibold text-amber-700">${esc(ev.label)}</span></div>
        ${ev.comment ? `<p class="mt-2 text-sm text-slate-700 whitespace-pre-line break-words">“${esc(ev.comment)}”</p>` : ''}
        <div class="mt-1 text-xs text-slate-500">ประเมินเมื่อ ${esc(ev.at)} · ขอบคุณสำหรับการประเมิน</div></div>`;
    return `<div id="eval" class="card p-4 border-amber-200" style="background:#fffbeb"><div class="flex items-center gap-1.5 text-sm font-bold"><i data-lucide="star" class="w-4 h-4 text-amber-500"></i>ประเมินความพึงพอใจ</div>
        <div class="text-xs text-slate-600 mt-0.5">งานซ่อมนี้เป็นอย่างไรบ้าง? ความเห็นของคุณช่วยให้เราบริการได้ดีขึ้น</div>
        <div id="ev-stars" class="mt-3 flex justify-center gap-1">${[1, 2, 3, 4, 5].map(i => `<button type="button" data-s="${i}" class="text-4xl leading-none text-slate-300 px-1 active:scale-90 transition" aria-label="${i} ดาว">★</button>`).join('')}</div>
        <div id="ev-label" class="text-center text-sm font-semibold text-amber-700 h-5 mt-1"></div>
        <textarea id="ev-comment" rows="3" maxlength="1000" placeholder="ความคิดเห็นเพิ่มเติม (ไม่บังคับ)" class="mt-2 w-full rounded-xl border border-slate-200 bg-white p-3 text-sm focus:outline-none focus:border-amber-400"></textarea>
        <button type="button" id="ev-send" disabled class="mt-2 w-full h-11 rounded-xl bg-amber-500 hover:bg-amber-600 disabled:opacity-40 text-white text-sm font-semibold">ส่งการประเมิน</button></div>`;
  }
  let evScore = 0;
  async function sendEval() {
    const id = sel; if (!id || !evScore) return;
    const btn = $('ev-send'); btn.disabled = true; btn.textContent = 'กำลังส่ง...';
    let r; try { r = await fetch('handle_repair_eval.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id, score: evScore, comment: $('ev-comment').value }) }).then(x => x.json()); }
    catch (e) { r = { success: false, error: 'เชื่อมต่อไม่สำเร็จ' }; }
    if (r.success) Swal.fire({ toast: true, position: 'top', icon: 'success', title: 'ขอบคุณสำหรับการประเมิน', showConfirmButton: false, timer: 1800 });
    else Swal.fire({ icon: 'info', title: r.error || 'ส่งการประเมินไม่สำเร็จ', confirmButtonColor: '#006B9F' });
    if (sel === id) loadDetail(id, true);
  }
  function renderDetail(d) {
    evScore = 0;
    const none = t => `<span class="text-slate-400">${t}</span>`;
    const isOpen = !['completed', 'cancel'].includes(d.status);
    // ข้อมูลใบงาน: ตารางกะทัดรัด (บรรทัดละช่อง: ไอคอน | หัวข้อ | ค่า) — ไม่ซ้ำกับหัวใบงาน (ผู้แจ้ง/วันที่แจ้ง) และไทม์ไลน์ (รับเรื่อง/เริ่ม/เสร็จ)
    const cx = d.status === 'cancel';
    // สีเดียวกับหน้าแจ้งซ่อม / ข้อมูลแจ้งซ่อม: ต่ำ เขียว · ปานกลาง น้ำเงิน · สูง เหลืองอำพัน · เร่งด่วนมาก แดง
    const URG = { 'ต่ำ': ['#ecfdf5', '#047857'], 'ปานกลาง': ['#eff6ff', '#1d4ed8'], 'สูง': ['#fffbeb', '#b45309'], 'เร่งด่วนมาก': ['#fef2f2', '#b91c1c'] };
    const val = (v, empty) => v ? esc(v) : none(empty);
    const prop = (icon, label, html) => `<div class="pr"><i data-lucide="${icon}" class="w-4 h-4 text-slate-400 shrink-0 mt-0.5"></i><span class="pr-l">${label}</span><span class="pr-v">${html}</span></div>`;
    const urg = d.urgency ? `<span class="px-2 py-px rounded-full text-xs font-semibold" style="background:${(URG[d.urgency] || ['#f1f5f9'])[0]};color:${(URG[d.urgency] || [, '#475569'])[1]}">${esc(d.urgency)}</span>` : none('—');
    const kv = prop('map-pin', 'สถานที่', val(d.location, 'ไม่ได้ระบุ'))
      + prop('cpu', 'เครื่องจักร', val(d.asset, 'ไม่ได้ระบุ'))
      + prop('tag', 'ประเภทงาน', val(d.job_type, 'รอเจ้าหน้าที่ระบุ'))
      + prop('layers', 'ชนิดการบริการ', val(d.service_type, 'รอเจ้าหน้าที่ระบุ'))
      + prop('zap', 'ความเร่งด่วน', urg)
      + prop('hard-hat', 'ช่าง', val(d.techs.join(', '), cx ? '—' : 'ยังไม่ได้มอบหมาย'))
      + (d.status === 'completed' ? prop('timer', 'ระยะเวลาซ่อม', val(d.duration, '—')) : '');
    // รูป / วิดีโอ: กดแล้วเปิดดูในหน้า (ไม่เปิดแท็บใหม่)
    const thumbs = (arr, cls) => arr.map(u => `<button type="button" data-view-img="${esc(u)}" class="shrink-0"><img src="${esc(u)}" alt="" loading="lazy" class="${cls}" onerror="this.parentElement.remove()"></button>`).join('');
    const videoTile = d.video ? `<button type="button" data-view-video="${esc(d.video)}" class="shrink-0 w-20 h-20 rounded-lg bg-slate-800 text-white flex flex-col items-center justify-center gap-1 text-[11px]"><i data-lucide="play" class="w-6 h-6"></i>วิดีโอ</button>` : '';
    const mediaBefore = d.before.length || d.video
      ? `<div class="flex gap-2 overflow-x-auto pb-1">${thumbs(d.before, 'w-20 h-20 rounded-lg object-cover border border-slate-200')}${videoTile}</div>`
      : `<div class="flex items-center gap-2 rounded-xl bg-slate-50 border border-dashed border-slate-200 px-3 py-3 text-xs text-slate-400"><i data-lucide="image-off" class="w-4 h-4"></i>ไม่ได้แนบรูปภาพหรือวิดีโอตอนแจ้ง</div>`;
    const mediaAfter = d.status === 'completed'
      ? (d.after.length ? `<div class="flex gap-2 overflow-x-auto pb-1">${thumbs(d.after, 'w-20 h-20 rounded-lg object-cover border border-emerald-100')}</div>`
                        : `<div class="text-xs text-slate-400">ช่างไม่ได้แนบรูปหลังซ่อม</div>`)
      : `<div class="text-xs text-slate-400">${d.status === 'cancel' ? 'งานถูกยกเลิก' : 'จะแสดงเมื่อช่างปิดงาน'}</div>`;
    const steps = d.steps.map((s, i) => `<li class="flex gap-3"><div class="flex flex-col items-center"><span class="tl-dot tl-${s.state}"></span>${i < d.steps.length - 1 ? `<span class="w-0.5 flex-1 min-h-[18px] ${s.state === 'done' ? 'bg-emerald-200' : 'bg-slate-200'}"></span>` : ''}</div>
        <div class="pb-3 min-w-0"><div class="text-sm font-semibold ${s.state === 'todo' ? 'text-slate-400' : s.state === 'cancel' ? 'text-rose-600' : ''}">${esc(s.title)}</div>
        ${s.time ? `<div class="text-xs text-slate-500">${esc(s.time)}</div>` : ''}${s.detail ? `<div class="text-xs text-slate-600">${esc(s.detail)}</div>` : ''}</div></li>`).join('');
    const result = d.status === 'completed'
      ? `<div class="rounded-2xl bg-emerald-50 border border-emerald-100 p-4"><div class="flex items-center gap-1.5 text-sm font-bold text-emerald-800"><i data-lucide="circle-check" class="w-4 h-4"></i>ผลการซ่อม</div>
         <p class="text-sm text-emerald-900 mt-1 whitespace-pre-line break-words">${esc(d.solution)}</p></div>`
      : d.status === 'cancel'
      ? `<div class="rounded-2xl bg-rose-50 border border-rose-100 p-4 flex gap-2 text-sm text-rose-800"><i data-lucide="circle-x" class="w-4 h-4 mt-0.5 shrink-0"></i><div><b>งานนี้ถูกยกเลิก</b><div class="text-xs mt-0.5">หากยังมีปัญหา กรุณาแจ้งซ่อมใหม่ที่เมนู "แจ้งซ่อม"</div></div></div>`
      : d.status === 'hold'
      ? `<div class="rounded-2xl bg-violet-50 border border-violet-100 p-4 text-sm text-violet-900"><div class="flex gap-2"><i data-lucide="pause-circle" class="w-4 h-4 mt-0.5 shrink-0"></i><div class="min-w-0"><b>งานพักไว้ชั่วคราว${d.hold ? ' — ' + esc(d.hold.reason) : ''}</b>
         ${holdInfo(d.hold)}</div></div>${remindHtml(d.remind)}</div>`
      : `<div class="rounded-2xl bg-sky-50 border border-sky-100 p-4 flex gap-2 text-sm text-sky-900"><i data-lucide="info" class="w-4 h-4 mt-0.5 shrink-0"></i><div><b>${d.status === 'pending' ? 'รอเจ้าหน้าที่รับเรื่อง' : 'กำลังดำเนินการ'}</b>
         <div class="text-xs mt-0.5 text-sky-800">ผลการซ่อมและรูปหลังซ่อมจะแสดงที่นี่เมื่อช่างปิดงาน · หน้านี้อัปเดตเองเมื่อกลับมาเปิด</div></div></div>`;

    $('detail').innerHTML = `
      <!-- มือถือ: แถบย้อนกลับติดด้านบนขณะเลื่อนดู (ไม่ต้องเลื่อนขึ้นไปกด) · เลื่อนผ่านหัวการ์ดแล้วแสดงเลขที่ใบงานในแถบ -->
      <div id="backbar" class="lg:hidden sticky top-0 z-20 -mx-3 sm:-mx-5 -mt-3 sm:-mt-5 mb-2 px-3 sm:px-5 py-1.5 bg-slate-50 flex items-center gap-2 border-b border-transparent transition-colors">
        <button type="button" id="back" class="-ml-1 inline-flex items-center gap-1 text-sm text-slate-600 py-1.5 pr-2"><i data-lucide="chevron-left" class="w-4 h-4"></i>รายการ</button>
        <span id="backbar-rp" class="ml-auto min-w-0 truncate text-sm font-semibold text-slate-800 opacity-0 transition-opacity">${esc(d.rp)}</span>
      </div>
      <div class="dgrid grid gap-3 xl:grid-cols-[minmax(0,1fr)_320px]">
        <div class="flex flex-col gap-3 min-w-0">
          <div class="card p-4">
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0"><div class="text-xl font-bold leading-tight">${esc(d.rp)}</div><div class="text-xs text-slate-500 mt-0.5">${esc(d.name || '')}${d.name ? ' · ' : ''}แจ้ง ${esc(d.report)}</div></div>
              <span class="px-3 py-1 rounded-full text-sm font-semibold whitespace-nowrap" style="background:${(ST[d.status] || [])[0]};color:${(ST[d.status] || [])[1]}">${esc(d.label)}</span>
            </div>
            <div class="mt-3">${bar(d)}</div>
            <div class="mt-4 text-xs text-slate-400">ปัญหาที่พบ</div>
            <p class="text-[15px] whitespace-pre-line break-words">${esc(d.problem)}</p>
          </div>
          ${result}
          ${d.status === 'completed' ? evalHtml(d.eval) : ''}
          <div class="card p-4"><div class="text-sm font-bold mb-2">รูปภาพ / วิดีโอ</div>
            <div class="grid sm:grid-cols-2 gap-3">
              <div><div class="text-xs text-slate-500 mb-1.5">ตอนแจ้งซ่อม</div>${mediaBefore}</div>
              <div><div class="text-xs text-slate-500 mb-1.5">หลังซ่อม</div>${mediaAfter}</div>
            </div></div>
          <div class="card p-4 flex-1"><div class="flex items-center gap-2 text-sm font-bold mb-1"><i data-lucide="file-text" class="w-4 h-4 text-[#006B9F]"></i>ข้อมูลใบงาน</div><div class="grid md:grid-cols-2 md:gap-x-6">${kv}</div></div>
        </div>
        <div class="flex flex-col gap-3">
          <div class="card p-4"><div class="text-sm font-bold mb-2">ความคืบหน้า</div><ol>${steps}</ol>
            ${isOpen ? '<p class="mt-1 text-[11px] text-slate-400">สถานะอัปเดตทุกครั้งที่กลับมาเปิดหน้านี้ หรือกดปุ่ม ↻</p>' : ''}</div>
          ${d.chat ? `<div class="card p-3 flex flex-col h-[460px]"><div class="flex items-center gap-1.5 text-sm font-bold mb-2"><i data-lucide="messages-square" class="w-4 h-4 text-[#006B9F]"></i>แชทกับช่าง</div><div id="chat-slot" class="flex-1 min-h-0 flex flex-col"></div></div>` : ''}
          ${d.link ? `<div class="flex gap-2">
            <button type="button" id="copy" class="flex-1 h-10 rounded-xl border border-slate-200 bg-white text-sm inline-flex items-center justify-center gap-1.5"><i data-lucide="link" class="w-4 h-4"></i>คัดลอกลิงก์</button>
            ${navigator.share ? '<button type="button" id="share" class="flex-1 h-10 rounded-xl bg-[#006B9F] text-white text-sm inline-flex items-center justify-center gap-1.5"><i data-lucide="share-2" class="w-4 h-4"></i>แชร์</button>' : ''}</div>` : ''}
          <p class="text-[11px] text-slate-400 text-center">อัปเดตล่าสุด ${esc(d.updated)}</p>
        </div>
      </div>`;
    $('detail').dataset.link = d.link || '';
    mountChat(sel);
    icons();
    $('right').dispatchEvent(new Event('scroll'));   // รีเฟรชรายละเอียดขณะเลื่อนลงอยู่ => แถบย้อนกลับคงสภาพ
  }
  async function loadDetail(id, quiet) {
    if (!quiet && chatFor !== id) dropChat();
    if (!quiet) $('detail').innerHTML = '<div class="py-16 text-center text-sm text-slate-400">กำลังโหลด...</div>';
    let r; try { r = await get({ action: 'detail', id }); } catch (e) { r = { success: false, error: 'เชื่อมต่อไม่สำเร็จ' }; }
    if (sel !== id) return;
    if (!r.success) { $('detail').innerHTML = `<div class="py-16 text-center text-sm text-rose-600">${esc(r.error)}</div>`; return; }
    renderDetail(r.data);
    // มาจากปุ่ม "ประเมินงานนี้" ในแชท (my_repairs.php?id=&eval=1) => เลื่อนไปช่องประเมินครั้งแรกที่โหลดงานนั้น
    if (wantEval === id) {
      wantEval = 0;
      const ev = $('eval');
      if (ev) setTimeout(() => { ev.scrollIntoView({ behavior: 'smooth', block: 'center' }); ev.style.boxShadow = '0 0 0 4px rgba(245,158,11,.45)'; setTimeout(() => { ev.style.boxShadow = ''; }, 1800); }, 150);
    }
  }
  function select(id) {
    sel = id;
    $('app').classList.toggle('detail-open', !!id);
    document.querySelectorAll('#list .row').forEach(el => el.classList.toggle('on', +el.dataset.id === id));
    if (id) { $('right').scrollTop = 0; loadDetail(id); } else emptyDetail();
  }

  // ---------- เหตุการณ์ ----------
  $('f-status').addEventListener('click', e => { const b = e.target.closest('[data-s]'); if (b && b.dataset.s !== f.status) { f.status = b.dataset.s; load(); } });
  let qT = null;
  $('f-q').addEventListener('input', e => {
    $('q-clear').classList.toggle('hidden', !e.target.value);
    clearTimeout(qT); qT = setTimeout(() => { f.q = e.target.value.trim(); load(); }, 350);
  });
  $('q-clear').addEventListener('click', () => { $('f-q').value = ''; $('q-clear').classList.add('hidden'); f.q = ''; load(); $('f-q').focus(); });
  $('btn-refresh').addEventListener('click', () => { load(); if (sel) loadDetail(sel, true); });
  $('list').addEventListener('click', e => {
    if (e.target.closest('#more')) { if (!loading) load(true); return; }
    const r = e.target.closest('[data-id]'); if (r) select(+r.dataset.id);
  });
  $('detail').addEventListener('click', e => {
    if (e.target.closest('#back')) { select(0); return; }
    if (e.target.closest('#remind')) { remind(); return; }
    const es = e.target.closest('#ev-stars [data-s]');
    if (es) {
      evScore = +es.dataset.s;
      document.querySelectorAll('#ev-stars [data-s]').forEach(x => { x.classList.toggle('text-amber-400', +x.dataset.s <= evScore); x.classList.toggle('text-slate-300', +x.dataset.s > evScore); });
      $('ev-label').textContent = EV_LBL[evScore]; $('ev-send').disabled = false;
      return;
    }
    if (e.target.closest('#ev-send')) { sendEval(); return; }
    // ดูรูป / วิดีโอในหน้า
    const vi = e.target.closest('[data-view-img]'), vv = e.target.closest('[data-view-video]');
    if (vi || vv) {
      const html = vi ? `<img src="${esc(vi.dataset.viewImg)}" alt="">`
                      : `<video src="${esc(vv.dataset.viewVideo)}" controls autoplay playsinline preload="metadata"></video><div style="font-size:12px;color:#94a3b8;margin-top:8px">ถ้าเล่นไม่ได้ <a href="${esc(vv.dataset.viewVideo)}" target="_blank" rel="noopener" style="color:#0284c7">เปิดไฟล์วิดีโอ</a></div>`;
      Swal.fire({ html: `<div class="viewer">${html}</div>`, showConfirmButton: false, showCloseButton: true, width: 'min(96vw, 900px)', padding: '12px', background: '#0f172a' });
      return;
    }
    const url = $('detail').dataset.link;
    if (e.target.closest('#copy') && url) {
      const ok = () => Swal.fire({ toast: true, position: 'top', icon: 'success', title: 'คัดลอกลิงก์แล้ว', showConfirmButton: false, timer: 1400 });
      if (navigator.clipboard) navigator.clipboard.writeText(url).then(ok, () => prompt('คัดลอกลิงก์นี้', url)); else prompt('คัดลอกลิงก์นี้', url);
    }
    if (e.target.closest('#share') && url) navigator.share({ title: 'ติดตามงานแจ้งซ่อม', url }).catch(() => {});
  });
  // เตือนช่าง (งานพัก)
  async function remind() {
    const id = sel; if (!id) return;
    const c = await Swal.fire({ icon: 'question', title: 'เตือนช่าง?', text: 'ส่งแจ้งเตือนให้ช่างกลับมาติดตามงานที่พักไว้ (เตือนได้วันละ 1 ครั้ง)',
      showCancelButton: true, confirmButtonText: 'เตือนช่าง', cancelButtonText: 'ยกเลิก', confirmButtonColor: '#7c3aed', reverseButtons: true });
    if (!c.isConfirmed) return;
    let r; try { r = await fetch('handle_repair_remind.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id }) }).then(x => x.json()); }
    catch (e) { r = { success: false, error: 'เชื่อมต่อไม่สำเร็จ' }; }
    if (r.success) Swal.fire({ toast: true, position: 'top', icon: 'success', title: 'ส่งการเตือนถึงช่างแล้ว', showConfirmButton: false, timer: 1800 });
    else Swal.fire({ icon: 'info', title: r.error || 'เตือนไม่สำเร็จ', confirmButtonColor: '#006B9F' });
    if (sel === id) loadDetail(id, true);
  }
  // กลับมาที่หน้านี้ => อัปเดต
  //  (กำลังกรอกแบบประเมินค้างไว้ => ไม่โหลดรายละเอียดใหม่ ดาว/ความเห็นไม่หาย)
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) return;
    load();
    const evBusy = evScore || ($('ev-comment') && $('ev-comment').value.trim());
    if (sel && !evBusy) loadDetail(sel, true);
  });

  // แถบย้อนกลับ (มือถือ): เลื่อนลงแล้วมีเส้นใต้ + เลขที่ใบงาน
  $('right').addEventListener('scroll', () => {
    const bb = $('backbar'); if (!bb) return;
    const down = $('right').scrollTop > 60;
    bb.classList.toggle('border-slate-200', down); bb.classList.toggle('border-transparent', !down);
    const rp = $('backbar-rp'); if (rp) rp.classList.toggle('opacity-0', !down);
  }, { passive: true });
  renderStatus(); emptyDetail();
  load();
  // my_repairs.php?id= (ปุ่ม "ดูงาน" จากหน้าแชท) => เปิดรายละเอียดงานนั้น
  const initId = +new URLSearchParams(location.search).get('id') || 0;
  wantEval = initId && new URLSearchParams(location.search).get('eval') === '1' ? initId : 0;
  if (initId) select(initId);
})();
</script>
</body>
</html>
