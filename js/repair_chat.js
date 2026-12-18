/* js/repair_chat.js — กล่องแชทรายใบงาน (ข้อความอย่างเดียว) · API: handle_repair_chat.php
 *  const chat = RepairChat.mount(el, { id, t, as: 'reporter'|'staff', onCount, onLoad })
 *    id = repair_requests.id (ล็อกอิน) หรือ t = โทเคนติดตามงาน (track.php ไม่ต้องล็อกอิน)
 *    ดึงข้อความใหม่ทุก 5 วินาทีขณะหน้าจอเปิดอยู่ · chat.destroy() เมื่อปิด
 *  ผู้แจ้งส่งได้เฉพาะข้อความ (ไม่มีแนบรูป) · คุยต่อได้ 3 วันหลังปิดงาน (เซิร์ฟเวอร์ตัดสิน)
 *  สถานะใต้ข้อความฝั่งเรา (แสดงเฉพาะข้อความล่าสุด + ที่กำลังส่ง/ส่งไม่สำเร็จ): 🕓 กำลังส่ง · ✓ ส่งแล้ว · ✓✓ อ่านแล้ว N (แตะ/ชี้ = ใครอ่านแล้ว — receipts จาก action=list)
 *  ส่งไม่สำเร็จ => ข้อความค้างไว้ "ส่งไม่สำเร็จ · ส่งอีกครั้ง · ลบ" (เน็ตกลับมา => ส่งใหม่ให้เอง)
 *    ทุกข้อความมีรหัส ck — ส่งซ้ำหลังเน็ตหลุดตอนรอคำตอบ เซิร์ฟเวอร์ไม่บันทึกซ้ำ
 */
window.RepairChat = (function () {
  const API = (document.currentScript && document.currentScript.dataset.api) || 'handle_repair_chat.php';
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const linkify = s => esc(s).replace(/(https?:\/\/[^\s<]+)/g, '<a href="$1" target="_blank" rel="noopener">$1</a>').replace(/\n/g, '<br>');

  let cssDone = false;
  function css() {
    if (cssDone) return; cssDone = true;
    const st = document.createElement('style');
    st.textContent = `
.rc{display:flex;flex-direction:column;flex:1;min-height:0;height:100%;font-family:inherit;color:#0f172a}
.rc-note{flex:none;font-size:12px;padding:6px 10px;border-radius:10px;margin-bottom:8px;display:flex;gap:6px;align-items:center}
.rc-note.ok{background:#f0f9ff;color:#0369a1}.rc-note.closed{background:#f1f5f9;color:#475569}
.rc-list{flex:1;min-height:120px;overflow-y:auto;overscroll-behavior:contain;padding:4px 2px;display:flex;flex-direction:column;gap:6px}
.rc-empty{margin:auto;text-align:center;color:#94a3b8;font-size:13px;padding:16px 8px;line-height:1.5}
.rc-day{align-self:center;font-size:11px;font-weight:500;color:#64748b;background:#eef2f7;padding:2px 12px;border-radius:99px;margin:8px 0 2px}
.rc-row{display:flex;gap:6px;max-width:86%;align-items:flex-end}
.rc-row.me{align-self:flex-end;flex-direction:row-reverse}.rc-row.them{align-self:flex-start}
.rc-col{display:flex;flex-direction:column;min-width:0}
.rc-row.me .rc-col{align-items:flex-end}.rc-row.them .rc-col{align-items:flex-start}
.rc-av{flex:none;width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:#fff;margin-bottom:2px}
.rc-av.staff{background:#0369a1}.rc-av.reporter{background:#d97706}
.rc-row.cont .rc-av{visibility:hidden}.rc-row.cont .rc-meta{display:none}
.rc-meta{font-size:11px;color:#94a3b8;margin:0 6px 2px;display:flex;gap:4px;align-items:center;flex-wrap:wrap}
.rc-meta b{color:#334155;font-weight:600}
.rc-tag{font-size:9.5px;padding:0 6px;border-radius:99px;line-height:16px;font-weight:600}
.rc-tag.staff{background:#e0f2fe;color:#075985}.rc-tag.reporter{background:#fef3c7;color:#92400e}
.rc-b{padding:7px 11px;border-radius:16px;font-size:14px;line-height:1.45;word-break:break-word;white-space:normal}
.rc-row.me .rc-b{background:#0284c7;color:#fff;border-bottom-right-radius:5px}
.rc-row.me .rc-b a{color:#e0f2fe}
.rc-row.them .rc-b{background:#fff;border:1px solid #e2e8f0;border-bottom-left-radius:5px}
.rc-row.pending .rc-b{opacity:.6}
.rc-form{flex:none;display:flex;gap:6px;align-items:flex-end;margin-top:8px}
.rc-form textarea{flex:1;resize:none;border:1px solid #cbd5e1;border-radius:18px;padding:8px 13px;font:inherit;font-size:14px;line-height:1.4;max-height:120px;min-height:38px;outline:none;background:#fff}
.rc-form textarea:focus{border-color:#0ea5e9;box-shadow:0 0 0 3px rgba(14,165,233,.15)}
.rc-send{flex:none;width:38px;height:38px;border-radius:50%;border:0;background:#0284c7;color:#fff;display:flex;align-items:center;justify-content:center;cursor:pointer}
.rc-send:disabled{background:#cbd5e1;cursor:default}
.rc-err{font-size:12px;color:#e11d48;margin-top:4px;min-height:0}
.rc-rcpt{font-size:10.5px;line-height:14px;color:#94a3b8;margin:2px 6px 0;display:flex;align-items:center;gap:3px;flex-wrap:wrap;justify-content:flex-end;max-width:100%}
.rc-rcpt:empty{display:none}
.rc-row.me[data-id]:not(.rc-last) .rc-rcpt{display:none}
.rc-rcpt svg{width:13px;height:13px;flex:none}
.rc-rcpt.read{color:#0284c7;cursor:pointer}
.rc-rcpt .rc-by{display:none;width:100%;text-align:right;color:#64748b}
.rc-rcpt.open .rc-by{display:block}
/* ช่างขอให้ประเมิน (handle_repair_eval_request.php): ผู้แจ้ง = ปุ่มใต้ข้อความทวง · ช่าง = แถบ "ขอให้ประเมิน" */
.rc-evbtn{display:none;margin:5px 4px 0;font:inherit;font-size:13px;font-weight:600;color:#fff;background:#f59e0b;border:0;border-radius:99px;padding:6px 14px;cursor:pointer;box-shadow:0 1px 2px rgba(0,0,0,.1)}
.rc-evbtn:hover{background:#d97706}.rc.ev-on .rc-evbtn{display:inline-flex;gap:4px;align-items:center}
.rc-evq{flex:none;font-size:12px;padding:6px 10px;border-radius:10px;margin-bottom:8px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;background:#fffbeb;color:#92400e;border:1px solid #fde68a}
.rc-evq[hidden]{display:none}.rc-evq span{flex:1;min-width:150px}
.rc-evq button{flex:none;font:inherit;font-size:12px;font-weight:600;color:#fff;background:#f59e0b;border:0;border-radius:99px;padding:4px 12px;cursor:pointer}
.rc-evq button:disabled{background:#fcd34d;cursor:default}
@keyframes rcFlash{0%,100%{box-shadow:0 0 0 0 rgba(245,158,11,0)}50%{box-shadow:0 0 0 6px rgba(245,158,11,.45)}}
.rc-rcpt.fail{color:#e11d48}
.rc-rcpt button{font:inherit;font-weight:600;color:#0369a1;background:none;border:0;padding:0 2px;cursor:pointer;text-decoration:underline}
.rc-row.failed .rc-b{opacity:.75;outline:1.5px solid #fda4af;outline-offset:1px}
@media (max-height:480px){.rc-note{display:none}.rc-list{min-height:60px}.rc-form{margin-top:6px}.rc-form textarea{max-height:84px}}`;
    document.head.appendChild(st);
  }

  function mount(el, opt) {
    css();
    opt = opt || {};
    const as = opt.as === 'staff' ? 'staff' : 'reporter';
    const q = opt.t ? 't=' + encodeURIComponent(opt.t) : 'id=' + encodeURIComponent(opt.id);
    let last = 0, timer = null, dead = false, busy = false, open = true, loaded = false;
    const seen = new Set();

    el.innerHTML = `<div class="rc">
      <div class="rc-note ok" hidden></div>
      <div class="rc-evq" hidden></div>
      <div class="rc-list"><div class="rc-empty">กำลังโหลด...</div></div>
      <form class="rc-form" autocomplete="off">
        <textarea rows="1" maxlength="1000" placeholder="${as === 'staff' ? 'พิมพ์ข้อความถึงผู้แจ้ง...' : 'พิมพ์ข้อความถึงช่าง...'}"></textarea>
        <button type="submit" class="rc-send" disabled aria-label="ส่ง"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4z"/></svg></button>
      </form>
      <div class="rc-err"></div>
    </div>`;
    const note = el.querySelector('.rc-note'), evq = el.querySelector('.rc-evq'), list = el.querySelector('.rc-list'),
      form = el.querySelector('.rc-form'), ta = form.querySelector('textarea'), btn = form.querySelector('.rc-send'),
      err = el.querySelector('.rc-err');

    const atBottom = () => list.scrollHeight - list.scrollTop - list.clientHeight < 60;
    const toBottom = () => { list.scrollTop = list.scrollHeight; };
    // กล่องข้อความหด (คีย์บอร์ดเปิด / หมุนจอ) => ถ้าเดิมอยู่ล่างสุด ให้ยังเห็นข้อความล่าสุด · ถ้ากำลังเลื่อนดูข้อความเก่าอยู่ ไม่ดึงลง
    let pinned = true;
    list.addEventListener('scroll', () => { pinned = atBottom(); }, { passive: true });
    if (window.ResizeObserver) new ResizeObserver(() => { if (pinned) toBottom(); }).observe(list);
    const fit = () => { ta.style.height = 'auto'; ta.style.height = Math.min(ta.scrollHeight, 120) + 'px'; };
    const sync = () => { btn.disabled = !open || !ta.value.trim(); };

    // ชื่อผู้ส่ง + ป้าย ช่าง/ผู้แจ้ง ทุกข้อความ · ข้อความของฉันชิดขวา คนอื่นชิดซ้าย (มีวงกลมอักษรแรกของชื่อ)
    // ข้อความติดกันจากคนเดียวกันภายใน 5 นาที => ซ่อนชื่อซ้ำ
    // วันที่: ตัวคั่นกลางจอเมื่อเปลี่ยนวัน ("วันนี้" / "เมื่อวาน" / "16 ธ.ค. 69") · แต่ละข้อความแสดงแค่เวลา
    let prev = null, lastDay = '';
    const TH_M = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    const ymd = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    const dayKey = m => /^\d{4}-\d{2}-\d{2}/.test(String(m.at || '')) ? String(m.at).slice(0, 10) : '';
    function dayLabel(k) {
      const now = new Date(), y = new Date(now); y.setDate(now.getDate() - 1);
      if (k === ymd(now)) return 'วันนี้';
      if (k === ymd(y)) return 'เมื่อวาน';
      const [Y, M, D] = k.split('-').map(Number);
      return D + ' ' + TH_M[M - 1] + (Y === now.getFullYear() ? '' : ' ' + String(Y + 543).slice(-2));
    }
    const hhmm = m => { const t = String(m.at || '').match(/\d{2}:\d{2}/); return t ? t[0] + ' น.' : (m.time || ''); };
    // สถานะใต้ข้อความฝั่งเรา
    const SV = p => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">' + p + '</svg>';
    const IC = {
      wait: SV('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'),
      sent: SV('<path d="M4.5 12.5 9.5 17.5 19.5 7"/>'),
      read: SV('<path d="M1.5 12.5 6 17 16 7"/><path d="M11 16 12 17 22.5 6.5"/>'),
    };
    function setRcpt(row, st) {
      const r = row && row.querySelector('.rc-rcpt'); if (!r) return;
      const key = JSON.stringify(st); if (r.dataset.k === key) return; r.dataset.k = key;
      r.className = 'rc-rcpt' + (st.k === 'read' ? ' read' : '') + (st.k === 'fail' ? ' fail' : '') + (r.classList.contains('open') && st.k === 'read' ? ' open' : '');
      if (st.k === 'wait') { r.innerHTML = IC.wait + 'กำลังส่ง…'; r.title = ''; }
      else if (st.k === 'sent') { r.innerHTML = IC.sent + 'ส่งแล้ว'; r.title = 'ส่งแล้ว — ยังไม่มีใครเปิดอ่าน'; }
      else if (st.k === 'read') {
        const by = (st.by || []).join(', ');
        r.innerHTML = IC.read + 'อ่านแล้ว ' + st.n + '<span class="rc-by">' + esc(by) + '</span>';
        r.title = 'อ่านโดย: ' + by;
      } else if (st.k === 'fail') {
        r.innerHTML = '⚠ ส่งไม่สำเร็จ' + (st.err ? ' — ' + esc(st.err) : '') + ' · <button type="button" data-rc="retry">ส่งอีกครั้ง</button> · <button type="button" data-rc="del">ลบ</button>';
        r.title = '';
      }
    }
    const rcptOf = x => x && x.n > 0 ? { k: 'read', n: x.n, by: x.by || [] } : { k: 'sent' };
    let receipts = {};
    // สถานะ ส่งแล้ว/อ่านแล้ว แสดงเฉพาะข้อความล่าสุดของฝั่งเรา
    function markLast() {
      const rows = list.querySelectorAll('.rc-row.me[data-id]');
      rows.forEach((r, i) => r.classList.toggle('rc-last', i === rows.length - 1));
    }
    function bubble(m, pending) {
      const d = document.createElement('div');
      const side = m.side || as;
      const name = m.name || (m.mine ? 'ฉัน' : '');
      const key = (m.mine ? 'me' : 'them') + '|' + side + '|' + name;
      const ts = m.at ? Date.parse(String(m.at).replace(' ', 'T')) : Date.now();
      const cont = !pending && prev && prev.key === key && ts - prev.ts < 5 * 60000;
      if (!pending) prev = { key, ts };
      d.className = 'rc-row ' + (m.mine ? 'me' : 'them') + (pending ? ' pending' : '') + (cont ? ' cont' : '');
      if (m.id) d.dataset.id = m.id;
      const tag = `<span class="rc-tag ${side}">${side === 'staff' ? 'ช่าง' : 'ผู้แจ้ง'}</span>`;
      const meta = m.mine ? `${hhmm(m) ? esc(hhmm(m)) + ' · ' : ''}<b>${esc(name)}</b>${tag}` : `<b>${esc(name)}</b>${tag} · ${esc(hhmm(m))}`;
      d.innerHTML = (m.mine ? '' : `<div class="rc-av ${side}">${esc((name.trim().replace(/^[เแโใไ]/, '') || '?').charAt(0))}</div>`)
        + `<div class="rc-col"><div class="rc-meta">${meta}</div><div class="rc-b">${linkify(m.body)}</div>`
        + (m.kind === 'eval' && as === 'reporter' ? '<button type="button" class="rc-evbtn" data-rce="eval">⭐ ประเมินงานนี้</button>' : '')
        + `${m.mine ? '<div class="rc-rcpt"></div>' : ''}</div>`;
      if (m.mine) setRcpt(d, pending ? { k: 'wait' } : rcptOf(receipts[m.id]));
      return d;
    }
    function add(msgs) {
      if (!msgs.length) return;
      const stick = atBottom() || !loaded;
      const empty = list.querySelector('.rc-empty'); if (empty) empty.remove();
      msgs.forEach(m => {
        if (seen.has(m.id)) return;
        seen.add(m.id); last = Math.max(last, m.id);
        // ข้อความที่ค้าง "กำลังส่ง/ส่งไม่สำเร็จ" แต่จริงๆ ถึงเซิร์ฟเวอร์แล้ว (คำตอบหาย) => เอากล่องค้างออก
        if (m.ck) list.querySelectorAll('.rc-row.pending, .rc-row.failed').forEach(x => { if (x._ck === m.ck) x.remove(); });
        const k = dayKey(m);
        if (k && k !== lastDay) {   // วันใหม่ => ตัวคั่นวัน (และเริ่มนับกลุ่มชื่อใหม่)
          lastDay = k; prev = null;
          const sep = document.createElement('div');
          sep.className = 'rc-day'; sep.textContent = dayLabel(k);
          list.appendChild(sep);
        }
        list.appendChild(bubble(m));
      });
      // ข้อความที่กำลังส่ง/ส่งไม่สำเร็จ อยู่ท้ายสุดเสมอ
      list.querySelectorAll('.rc-row.pending, .rc-row.failed').forEach(x => list.appendChild(x));
      markLast();
      if (stick) toBottom();
      if (opt.onCount) opt.onCount(seen.size);
    }
    function setOpen(j) {
      open = !!j.open;
      note.hidden = false;
      if (open) {
        note.className = 'rc-note ok';
        note.textContent = j.closed ? `งานปิดแล้ว — คุยต่อได้ถึง ${j.until}` : (as === 'staff' ? 'คุยกับผู้แจ้งเรื่องงานนี้ — ผู้แจ้งได้รับแจ้งเตือนถ้าเปิดไว้' : 'สอบถาม/แจ้งข้อมูลเพิ่มเติมกับช่างได้ที่นี่');
      } else if (j.wait) {   // ยังไม่มีช่างกดรับงาน
        note.className = 'rc-note closed';
        note.textContent = as === 'staff' ? '🔒 งานนี้ยังไม่มีช่างรับงาน — กดรับงานก่อนจึงแชทกับผู้แจ้งได้' : '🔒 รอช่างรับงาน — เมื่อช่างกดรับงานแล้วจะแชทกับช่างได้ที่นี่';
      } else {
        note.className = 'rc-note closed';
        note.textContent = `🔒 แชทปิดแล้วเมื่อ ${j.until || "-"} (คุยได้ 3 วันหลังปิดงาน) — ดูประวัติการคุยได้ แต่ส่งข้อความใหม่ไม่ได้`;
      }
      form.style.display = open ? '' : 'none';
      sync();
    }

    // ซ่อมเสร็จ ยังไม่ประเมิน: ผู้แจ้ง => ปุ่ม "ประเมินงานนี้" ใต้ข้อความทวงของช่าง (ประเมินแล้ว => ปุ่มหาย)
    //  ช่าง => แถบ "ขอให้ประเมิน" (ทวงได้วันละครั้ง สูงสุด 3 ครั้ง — นับรวมทุกคน)
    let evBusy = false;
    function setEval(j) {
      el.querySelector('.rc').classList.toggle('ev-on', !!j.eval_wait);
      if (as !== 'staff' || evBusy) return;
      const s = j.evalreq;
      evq.hidden = !s;
      if (!s) return;
      const done = s.count ? `ทวงแล้ว ${s.count}/${s.max}` + (s.log.length ? ` · ล่าสุด ${esc(s.log[s.log.length - 1].by)} ${esc(s.last)}` : '') : '';
      const msg = s.full ? `⭐ ผู้แจ้งยังไม่ประเมิน · ${done} — ครบแล้ว ไม่ส่งเพิ่ม`
        : !s.can ? `⭐ ผู้แจ้งยังไม่ประเมิน · ${done} · ทวงได้อีก ${esc(s.next)}`
        : `⭐ ผู้แจ้งยังไม่ประเมินงานนี้` + (done ? ` · ${done}` : '');
      evq.innerHTML = `<span>${msg}</span>` + (s.can ? '<button type="button" data-rce="req">ขอให้ประเมิน</button>' : '');
    }
    evq.addEventListener('click', async e => {
      const b = e.target.closest('[data-rce="req"]'); if (!b || evBusy) return;
      if (!confirm('ส่งแจ้งเตือนขอให้ผู้แจ้งช่วยประเมินงานนี้?\n(ทวงได้วันละ 1 ครั้ง สูงสุด 3 ครั้งต่องาน — ข้อความจะขึ้นในแชทนี้ด้วย)')) return;
      evBusy = true; b.disabled = true; b.textContent = 'กำลังส่ง...';
      let j = null;
      try { j = await fetch('handle_repair_eval_request.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: opt.id }) }).then(r => r.json()); }
      catch (x) { j = { success: false, error: 'เชื่อมต่อไม่ได้' }; }
      evBusy = false;
      if (!j.success) { err.textContent = j.error || 'ส่งไม่สำเร็จ'; b.disabled = false; b.textContent = 'ขอให้ประเมิน'; }
      if (opt.onEvalReq) opt.onEvalReq(j);
      poll();
    });
    // ผู้แจ้งแตะ "ประเมินงานนี้" => เลื่อนไปที่ช่องประเมินในหน้าเดียวกัน (track.php / my_repairs.php)
    //  หน้าที่ไม่มีช่องประเมิน (หน้าแชทรวม chat.php) => เปิดงานนั้นในหน้าติดตามงานแจ้งซ่อม แล้วเลื่อนไปช่องประเมินให้ (my_repairs.php?id=&eval=1)
    function goEval() {
      const t = document.getElementById('eval');
      if (t) { t.scrollIntoView({ behavior: 'smooth', block: 'center' }); t.style.animation = 'none'; void t.offsetWidth; t.style.animation = 'rcFlash 1s ease 2'; return; }
      if (opt.t) { location.href = 'track.php?t=' + encodeURIComponent(opt.t) + '#eval'; return; }
      if (!opt.id) return;
      const qs = '?id=' + encodeURIComponent(opt.id) + '&eval=1';
      let host = null; try { if (window.parent !== window && window.parent.navigate) host = window.parent; } catch (x) {}
      if (host) host.navigate('my_repairs.php', qs); else location.href = 'my_repairs.php' + qs;
    }

    async function poll() {
      if (dead || busy) return;
      if (!document.body.contains(el)) { destroy(); return; }
      busy = true;
      try {
        const r = await fetch(`${API}?action=list&as=${as}&${q}&after=${last}`, { credentials: 'same-origin', cache: 'no-store' });
        const j = await r.json();
        if (!j.success) throw new Error(j.error || 'โหลดแชทไม่สำเร็จ');
        if (!j.messages.length && !list.querySelector('.rc-row')) {   // ไม่มีข้อความ: ข้อความตามสถานะแชท (แทน "กำลังโหลด...") · อัปเดตเมื่อสถานะเปลี่ยน เช่น ช่างกดรับงาน
          const sub = j.wait ? (as === 'staff' ? 'แชทได้หลังกดรับงาน' : 'แชทได้เมื่อช่างกดรับงานแล้ว')
            : !j.open ? 'แชทของงานนี้ปิดแล้ว'
            : (as === 'staff' ? 'เริ่มคุยกับผู้แจ้งได้เลย' : 'มีคำถามหรือข้อมูลเพิ่มเติม พิมพ์ถึงช่างได้เลย');
          list.innerHTML = `<div class="rc-empty">ยังไม่มีข้อความ<br>${sub}</div>`;
        }
        add(j.messages);
        if (j.receipts) {   // อ่านแล้ว/ส่งแล้ว ของข้อความฝั่งเรา (อัปเดตทุกครั้งที่ดึง)
          receipts = j.receipts;
          list.querySelectorAll('.rc-row.me[data-id]').forEach(row => setRcpt(row, rcptOf(receipts[row.dataset.id])));
        }
        setOpen(j);
        setEval(j);
        if (opt.onLoad && (!loaded || j.messages.length)) opt.onLoad(j);   // โหลดครั้งแรก / มีข้อความใหม่ (ถูกทำเครื่องหมายอ่านแล้ว)
        loaded = true; err.textContent = '';
      } catch (e) {
        if (!loaded) list.innerHTML = `<div class="rc-empty">${esc(e.message)}</div>`;
      } finally { busy = false; }
    }

    const newCk = () => Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10);
    // ส่ง 1 ข้อความ (tmp = กล่องข้อความที่แสดงไว้แล้ว) — ไม่สำเร็จ => ค้างไว้พร้อม "ส่งอีกครั้ง / ลบ"
    async function deliver(tmp) {
      const body = tmp._body, ck = tmp._ck;
      tmp.classList.remove('failed'); tmp.classList.add('pending'); tmp._net = false;
      setRcpt(tmp, { k: 'wait' });
      try {
        const payload = { action: 'send', as, body, ck };
        if (opt.t) payload.t = opt.t; else payload.id = opt.id;
        let r;
        try { r = await fetch(API, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) }); }
        catch (x) { tmp._net = true; throw new Error('เชื่อมต่อไม่ได้'); }
        let j = null; try { j = await r.json(); } catch (x) {}
        if (!j) { tmp._net = r.status >= 500 || r.status === 0; throw new Error('เซิร์ฟเวอร์ไม่ตอบ (' + r.status + ')'); }
        if (!j.success) throw new Error(j.error || 'ส่งไม่สำเร็จ');
        tmp.remove();
        add([j.message]);
        toBottom();
        // ผู้แจ้งที่ล็อกอิน: เครื่องนี้ติดตามงาน => ได้แจ้งเตือนเมื่อช่างตอบ (ถ้าเปิดแจ้งเตือนไว้)
        if (as === 'reporter' && opt.id) { try { const EP = (window.top && window.top.EasyPush) || window.EasyPush; if (EP) EP.watch(opt.id); } catch (x) {} }
      } catch (x) {
        if (!document.body.contains(tmp)) return;
        tmp.classList.remove('pending'); tmp.classList.add('failed');
        const bot = atBottom();
        setRcpt(tmp, { k: 'fail', err: x.message });
        if (bot) toBottom();
      }
    }
    async function send(e) {
      e.preventDefault();
      const body = ta.value.trim();
      if (!body || !open) return;
      err.textContent = '';
      const empty = list.querySelector('.rc-empty'); if (empty) empty.remove();
      const tmp = bubble({ mine: true, side: as, name: 'ฉัน', body, time: '' }, true);
      tmp._body = body; tmp._ck = newCk();
      list.appendChild(tmp); toBottom();
      ta.value = ''; fit(); sync();
      await deliver(tmp);
      sync();
    }
    // ส่งอีกครั้ง / ลบ ข้อความที่ส่งไม่สำเร็จ · แตะ "อ่านแล้ว N" => ดูชื่อคนที่อ่าน
    list.addEventListener('click', e => {
      if (e.target.closest('[data-rce="eval"]')) { goEval(); return; }
      const b = e.target.closest('[data-rc]');
      if (b) { const row = b.closest('.rc-row'); if (b.dataset.rc === 'retry') deliver(row); else row.remove(); return; }
      const rr = e.target.closest('.rc-rcpt.read'); if (rr) rr.classList.toggle('open');
    });
    // เน็ตกลับมา => ส่งข้อความที่ค้างเพราะเชื่อมต่อไม่ได้ให้เอง
    const onOnline = () => list.querySelectorAll('.rc-row.failed').forEach(row => { if (row._net) deliver(row); });
    window.addEventListener('online', onOnline);

    ta.addEventListener('input', () => { fit(); sync(); });
    ta.addEventListener('keydown', e => {
      // Enter = ส่ง (จอคอม) · Shift+Enter = ขึ้นบรรทัด · มือถือ Enter ขึ้นบรรทัด
      if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && matchMedia('(pointer:fine)').matches) { e.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', { cancelable: true })); }
    });
    form.addEventListener('submit', send);
    const onVis = () => { if (!document.hidden) poll(); };
    document.addEventListener('visibilitychange', onVis);

    poll();
    timer = setInterval(() => { if (!document.hidden) poll(); }, 5000);

    function destroy() {
      dead = true; clearInterval(timer);
      document.removeEventListener('visibilitychange', onVis);
      window.removeEventListener('online', onOnline);
    }
    return { destroy, refresh: poll, focus: () => ta.focus() };
  }

  return { mount };
})();
