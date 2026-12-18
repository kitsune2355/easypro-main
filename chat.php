<?php
// chat.php — แชท (เมนู "แชท" ใน main.php) สำหรับเจ้าหน้าที่/ช่าง
//  ซ้าย: ทุกใบงานของหน่วยงานที่มีการแชท (ข้อความล่าสุดก่อน · ทีละ 20 เลื่อนลงโหลดเพิ่ม) — handle_chat_inbox.php
//        ค้นหา เลขที่ใบงาน / ชื่อผู้แจ้ง / ปัญหาที่พบ / ข้อความในแชท · ตัวกรอง ทั้งหมด / ยังไม่อ่าน / ยังคุยได้ (ปิดงานไม่เกิน 3 วัน)
//  ขวา: แชทของงานที่เลือก (js/repair_chat.js · handle_repair_chat.php as=staff) + สรุปใบงาน + ปุ่มเปิดใบงาน
//  chat.php?id=<repair id> เปิดงานนั้นทันที (จากแจ้งเตือน Web Push) · มือถือ: แตะรายการ => หน้าแชท (ปุ่มย้อนกลับ)
//  ฝั่งผู้แจ้ง: my_chats.php (เมนูใน main2.php) include ไฟล์นี้โดยตั้ง $CHAT_AS = 'reporter' — เฉพาะใบงานที่แจ้งด้วยบัญชีนี้
@session_start();
include_once "config_ctrl/checksession.php";
$openId = (int)($_GET['id'] ?? 0);
$chatAs = (isset($CHAT_AS) && $CHAT_AS === 'reporter') ? 'reporter' : 'staff';
$isRep = $chatAs === 'reporter';
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
  <?php include __DIR__ . "/config_ctrl/ux_head.php"; /* มือถือ: ไม่ซูมเอง (iOS) · วันที่ไทยใต้ช่องวันที่ · ตัวหนังสือขั้นต่ำ */ ?>
  <title>แชท</title>
  <script src="https://cdn.tailwindcss.com/3.4.17"></script>
  <script src="https://unpkg.com/lucide@1.94.0/dist/umd/lucide.min.js"></script>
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
    .th { display: flex; gap: 10px; padding: 10px 12px; border-bottom: 1px solid #f1f5f9; cursor: pointer; align-items: flex-start; }
    .th:hover { background: #f8fafc; } .th.on { background: #f0f9ff; }
    .av { flex: none; width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; color: #fff; background: #d97706; font-size: 16px; }
    .th.closed .av { background: #94a3b8; }
    .un { min-width: 20px; height: 20px; padding: 0 6px; border-radius: 9999px; background: #f43f5e; color: #fff; font-size: 11px; font-weight: 700; line-height: 20px; text-align: center; }
    .th.unread .t-last { color: #0f172a; font-weight: 600; }
    .pill { font-size: 10.5px; font-weight: 600; padding: 0 7px; line-height: 18px; border-radius: 9999px; white-space: nowrap; }
    mark { background: #fef08a; color: inherit; border-radius: 3px; padding: 0 1px; }
    .scroll-y { overflow-y: auto; overscroll-behavior: contain; -webkit-overflow-scrolling: touch; }
    @media (max-width: 1023px) { #app.detail-open #left { display: none; } #app:not(.detail-open) #right { display: none; } }
  </style>
</head>
<body>
<div id="app" class="h-full flex flex-col lg:grid lg:grid-cols-[380px_1fr]">
  <!-- รายการแชท -->
  <section id="left" class="flex-1 min-h-0 flex flex-col lg:border-r border-slate-200">
    <div class="flex-none px-3 pt-3 pb-2.5 border-b border-slate-200 space-y-2">
      <div class="flex items-center gap-2">
        <h1 class="flex-1 font-bold text-base flex items-center gap-2"><i data-lucide="messages-square" class="w-5 h-5 text-[#006B9F]"></i><?php echo $isRep ? 'แชทกับช่าง' : 'แชท'; ?></h1>
        <button type="button" id="btn-refresh" class="p-2 -mr-1 rounded-lg text-slate-500 hover:bg-slate-100" title="อัปเดต"><i data-lucide="refresh-cw" class="w-4 h-4"></i></button>
      </div>
      <div class="relative">
        <i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"></i>
        <input id="f-q" type="search" class="inp" placeholder="ค้นหาเลขที่ / ชื่อผู้แจ้ง / ปัญหา / ข้อความ" enterkeyhint="search" autocomplete="off">
        <button type="button" id="q-clear" class="hidden absolute right-2 top-1/2 -translate-y-1/2 p-1 rounded text-slate-400 hover:text-slate-600" aria-label="ล้างคำค้น"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <div id="f-filter" class="seg" role="tablist" aria-label="ตัวกรอง"></div>
    </div>
    <div id="list" class="flex-1 min-h-0 scroll-y"></div>
  </section>

  <!-- แชทของงานที่เลือก -->
  <section id="right" class="flex-1 min-h-0 flex flex-col bg-slate-50">
    <div id="detail" class="flex-1 min-h-0 flex flex-col"></div>
  </section>
</div>

<script>
(function () {
  const $ = id => document.getElementById(id);
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const AS = <?php echo json_encode($chatAs); ?>;   // staff (chat.php) | reporter (my_chats.php)
  const API = 'handle_chat_inbox.php';
  const ST = { pending: ['#fef3c7', '#92400e'], received: ['#e0f2fe', '#075985'], inprogress: ['#dbeafe', '#1e40af'],
               hold: ['#ede9fe', '#5b21b6'], completed: ['#d1fae5', '#065f46'], cancel: ['#ffe4e6', '#9f1239'] };
  const FILTERS = [['all', 'ทั้งหมด', '#006B9F'], ['unread', 'ยังไม่อ่าน', '#e11d48'], ['open', 'ยังคุยได้', '#0284c7']];
  const icons = () => { if (window.lucide) lucide.createIcons(); };
  const wide = () => matchMedia('(min-width: 1024px)').matches;
  const initial = n => esc((String(n || '').trim().replace(/^[เแโใไ]/, '') || '?').charAt(0));
  // ไฮไลต์คำค้น (หลัง escape แล้ว)
  const hl = (s, q) => { const t = esc(s); if (!q) return t; const e = esc(q).replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); return t.replace(new RegExp(e, 'gi'), m => `<mark>${m}</mark>`); };
  const pill = (k, l) => { const c = ST[k] || ['#f1f5f9', '#475569']; return `<span class="pill" style="background:${c[0]};color:${c[1]}">${esc(l)}</span>`; };

  let f = { filter: 'all', q: '' }, counts = { all: 0, unread: 0, open: 0 };
  let items = [], more = false, sel = <?php echo $openId; ?>, loading = false, seq = 0;
  let chat = null, chatFor = 0;

  const get = params => fetch(API + '?' + new URLSearchParams(params), { cache: 'no-store' }).then(r => r.json());
  // ตัวเลขที่เมนูแชทใน main.php
  const badge = () => { try { if (window.parent && window.parent.refreshChatBadge) window.parent.refreshChatBadge(); } catch (e) {} };

  function renderFilter() {
    $('f-filter').innerHTML = FILTERS.map(([k, l, c]) => `<button type="button" role="tab" aria-selected="${f.filter === k}" data-f="${k}" class="${f.filter === k ? 'on' : ''}" style="--c:${c}">${l}<b>${counts[k]}</b></button>`).join('');
  }

  // quiet = รีเฟรชอัตโนมัติ (คงตำแหน่งเลื่อน โหลดเท่าจำนวนที่มีอยู่)
  async function load(append, quiet) {
    const my = ++seq;
    loading = true;
    if (!append && !quiet) $('list').innerHTML = '<div class="py-10 text-center text-sm text-slate-400">กำลังโหลด...</div>';
    const p = { action: 'threads', as: AS, filter: f.filter, q: f.q, offset: append ? items.length : 0 };
    if (quiet) p.limit = Math.min(100, Math.max(20, items.length));
    let r;
    try { r = await get(p); } catch (e) { r = { success: false, error: 'เชื่อมต่อไม่สำเร็จ' }; }
    if (my !== seq) return;
    loading = false;
    if (!r.success) { if (!quiet) $('list').innerHTML = `<div class="py-10 text-center text-sm text-rose-600">${esc(r.error || 'โหลดไม่สำเร็จ')}</div>`; return; }
    // งานที่เปิดอยู่: ข้อความถูกอ่านในหน้านี้แล้ว
    r.items.forEach(it => { if (it.id === sel && chat) it.unread = 0; });
    items = append ? items.concat(r.items) : r.items;
    more = r.more;
    counts = r.counts;
    renderFilter();
    const cur = sel && r.items.find(x => x.id === sel);
    if (cur && chatFor === sel) fillHead(cur);
    const st = $('list').scrollTop;
    renderList();
    if (quiet) $('list').scrollTop = st;
    // จอคอม: ไม่เปิดแชทแรกให้เอง (เปิดแล้วนับว่าอ่าน) — รอผู้ใช้เลือก
  }

  function renderList() {
    if (!items.length) {
      $('list').innerHTML = `<div class="py-14 px-6 text-center text-slate-500"><i data-lucide="message-square-dashed" class="w-9 h-9 mx-auto text-slate-300"></i>
        <p class="mt-2 text-sm">${f.q ? 'ไม่พบแชทตามที่ค้นหา' : f.filter === 'unread' ? 'อ่านครบทุกข้อความแล้ว' : f.filter === 'open' ? 'ไม่มีแชทที่ยังคุยได้' : (AS === 'reporter' ? 'ยังไม่มีการแชทกับช่าง' : 'ยังไม่มีการแชท')}</p>
        ${!f.q && f.filter === 'all' ? '<p class="mt-1 text-xs text-slate-400">' + (AS === 'reporter' ? 'เริ่มคุยกับช่างได้ที่หน้า "ติดตามงานแจ้งซ่อม" — เลือกงาน แล้วพิมพ์ในช่องแชทกับช่าง' : 'ผู้แจ้งส่งข้อความได้จากหน้าติดตามงาน หรือเริ่มคุยจากปุ่ม "แชท" ในหน้าข้อมูลแจ้งซ่อม') + '</p>' : ''}</div>`;
      icons(); return;
    }
    $('list').innerHTML = items.map(it => {
      const who = it.last_mine ? 'คุณ: ' : `${esc(it.last_name)}: `;
      const preview = f.q && it.hit ? `<span class="text-slate-400">พบในแชท:</span> ${hl(it.hit, f.q)}` : who + hl(it.last, f.q);
      return `<div class="th${sel === it.id ? ' on' : ''}${it.unread ? ' unread' : ''}${it.open ? '' : ' closed'}" data-id="${it.id}">
        <div class="av">${initial(it.name)}</div>
        <div class="min-w-0 flex-1">
          <div class="flex items-center gap-2"><b class="text-[14px] truncate">${hl(it.rp, f.q)}</b><span class="text-sm text-slate-600 truncate flex-1">${hl(it.name || '-', f.q)}</span><span class="text-[11px] ${it.unread ? 'text-rose-600 font-semibold' : 'text-slate-400'} whitespace-nowrap">${esc(it.last_time)}</span></div>
          <div class="flex items-center gap-2 mt-0.5"><div class="t-last text-[13px] text-slate-500 truncate flex-1">${preview}</div>${it.unread ? `<span class="un">${it.unread > 99 ? '99+' : it.unread}</span>` : ''}</div>
          <div class="flex items-center gap-1.5 mt-1">${pill(it.status, it.label)}${it.open ? '' : '<span class="pill" style="background:#f1f5f9;color:#64748b">' + (it.wait ? 'รอรับงาน' : 'ปิดแชทแล้ว') + '</span>'}<span class="text-[11px] text-slate-400 truncate">${hl(it.problem, f.q)}</span></div>
        </div></div>`;
    }).join('') + (more ? '<button type="button" id="more" class="w-full py-3 text-sm text-slate-400">กำลังโหลดเพิ่ม...</button>'
      : `<div class="py-3 text-center text-xs text-slate-300">แสดงครบ ${items.length} แชท</div>`);
    watchMore();
  }
  let io = null;
  function watchMore() {
    const btn = $('more'); if (!btn) return;
    if (!('IntersectionObserver' in window)) { btn.textContent = 'โหลดเพิ่ม'; return; }
    if (!io) io = new IntersectionObserver(es => { if (es.some(e => e.isIntersecting) && more && !loading) load(true); }, { root: $('list'), rootMargin: '0px 0px 40px 0px' });
    io.disconnect(); io.observe(btn);
  }

  // ---------- แชทของงานที่เลือก ----------
  function dropChat() { if (chat) chat.destroy(); chat = null; chatFor = 0; }
  function emptyDetail() {
    dropChat();
    $('detail').innerHTML = '<div class="flex-1 flex flex-col items-center justify-center text-center text-slate-400 p-6"><i data-lucide="messages-square" class="w-10 h-10 text-slate-300"></i><p class="mt-2 text-sm">เลือกแชทจากรายการ</p></div>';
    icons();
  }
  function openDetail(id) {
    const it = items.find(x => x.id === id) || { id, rp: '', name: '', problem: '', status: '', label: '' };
    dropChat();
    $('detail').innerHTML = `
      <div class="flex-none bg-white border-b border-slate-200 px-3 sm:px-4 py-2.5 flex items-center gap-2.5">
        <button type="button" id="back" class="lg:hidden p-1.5 -ml-1 rounded-lg text-slate-600 hover:bg-slate-100" aria-label="กลับ"><i data-lucide="chevron-left" class="w-5 h-5"></i></button>
        <div class="av !w-9 !h-9 !text-sm" id="d-av">${initial(it.name)}</div>
        <div class="min-w-0 flex-1">
          <div class="flex items-center gap-2"><b class="truncate" id="d-rp">${esc(it.rp)}</b><span id="d-pill">${it.status ? pill(it.status, it.label) : ''}</span></div>
          <div class="text-xs text-slate-500 truncate" id="d-sub">${esc(it.name ? 'ผู้แจ้ง ' + it.name : '')}${it.problem ? ' · ' + esc(it.problem) : ''}</div>
        </div>
        <a id="d-call" href="#" class="hidden flex-none h-9 px-3 rounded-lg bg-emerald-50 text-emerald-700 hover:bg-emerald-500 hover:text-white text-sm font-semibold inline-flex items-center gap-1.5 transition-colors" aria-label="โทรหาผู้แจ้ง"><i data-lucide="phone" class="w-4 h-4"></i><span class="hidden sm:inline">โทร</span></a>
        <button type="button" id="open-job" class="flex-none h-9 px-3 rounded-lg border border-slate-200 bg-white text-sm text-slate-700 hover:bg-slate-50 inline-flex items-center gap-1.5" title="<?php echo $isRep ? 'ดูรายละเอียดงานในหน้าติดตามงานแจ้งซ่อม' : 'เปิดใบงานในหน้าข้อมูลแจ้งซ่อม'; ?>"><i data-lucide="file-text" class="w-4 h-4"></i><span class="hidden sm:inline"><?php echo $isRep ? 'ดูงาน' : 'เปิดใบงาน'; ?></span></button>
      </div>
      <div id="chat-box" class="flex-1 min-h-0 flex flex-col p-3 sm:p-4 max-w-3xl w-full mx-auto"></div>`;
    icons();
    chatFor = id;
    chat = RepairChat.mount($('chat-box'), {
      id, as: AS,
      // ข้อมูลหัวแชท (งานที่ยังไม่อยู่ในรายการ เช่น เปิดจากแจ้งเตือน) + ข้อความถูกอ่านแล้ว => อัปเดตตัวเลข
      onLoad: j => {
        if (!$('d-rp').textContent && j.rp_format) fillHead({ rp: j.rp_format, name: j.reporter });
        // โทรหาผู้แจ้ง (API ส่งเบอร์เฉพาะฝั่งเจ้าหน้าที่)
        const tel = String(j.reporter_phone || '').replace(/[^\d+]/g, ''), call = $('d-call');
        if (call && tel.length >= 3) { call.classList.remove('hidden'); call.href = 'tel:' + tel; call.title = 'โทรหาผู้แจ้ง ' + j.reporter_phone; }
        const li = items.find(x => x.id === id);
        if (li && li.unread) { counts.unread = Math.max(0, counts.unread - 1); li.unread = 0; renderFilter(); renderList(); }
        badge();
      },
    });
  }
  // หัวแชท: เปิดจากลิงก์ (chat.php?id=) ก่อนรายการโหลดเสร็จ => เติมข้อมูลทีหลัง
  function fillHead(it) {
    if (!$('d-rp')) return;
    $('d-rp').textContent = it.rp || '';
    $('d-av').innerHTML = initial(it.name);
    $('d-sub').textContent = (it.name ? 'ผู้แจ้ง ' + it.name : '') + (it.problem ? ' · ' + it.problem : '');
    if (it.status) $('d-pill').innerHTML = pill(it.status, it.label) + (it.open === false ? ' <span class="pill" style="background:#f1f5f9;color:#64748b">' + (it.wait ? 'รอรับงาน' : 'ปิดแชทแล้ว') + '</span>' : '');
  }
  function select(id) {
    sel = id;
    $('app').classList.toggle('detail-open', !!id);
    document.querySelectorAll('#list .th').forEach(el => el.classList.toggle('on', +el.dataset.id === id));
    if (id) openDetail(id); else emptyDetail();
  }

  // ---------- เหตุการณ์ ----------
  $('f-filter').addEventListener('click', e => { const b = e.target.closest('[data-f]'); if (b && b.dataset.f !== f.filter) { f.filter = b.dataset.f; load(); } });
  let qT = null;
  $('f-q').addEventListener('input', e => {
    $('q-clear').classList.toggle('hidden', !e.target.value);
    clearTimeout(qT); qT = setTimeout(() => { f.q = e.target.value.trim(); load(); }, 350);
  });
  $('q-clear').addEventListener('click', () => { $('f-q').value = ''; $('q-clear').classList.add('hidden'); f.q = ''; load(); $('f-q').focus(); });
  $('btn-refresh').addEventListener('click', () => { load(); if (chat) chat.refresh(); });
  $('list').addEventListener('click', e => {
    if (e.target.closest('#more')) { if (!loading) load(true); return; }
    const r = e.target.closest('[data-id]'); if (r) select(+r.dataset.id);
  });
  $('detail').addEventListener('click', e => {
    if (e.target.closest('#back')) { select(0); return; }
    if (e.target.closest('#open-job') && sel) {
      // ฝั่งช่าง => หน้าข้อมูลแจ้งซ่อม · ฝั่งผู้แจ้ง => ติดตามงานแจ้งซ่อม (my_repairs.php?id=)
      const page = AS === 'reporter' ? 'my_repairs.php' : 'maintenance_info.php';
      if (window.parent && window.parent.navigate && window.parent !== window) { try { if (AS !== 'reporter') sessionStorage.setItem('_edit_id', sel); } catch (x) {} window.parent.navigate(page, '?id=' + sel); }
      else location.href = page + '?id=' + sel;
    }
  });
  // รายการอัปเดตเองทุก 15 วินาที (ข้อความใหม่จากผู้แจ้ง) · กลับมาที่หน้านี้ => อัปเดต
  setInterval(() => { if (!document.hidden && !loading) load(false, true); }, 15000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) load(false, true); });

  renderFilter();
  if (sel) select(sel); else emptyDetail();
  load();
})();
</script>
</body>
</html>
