<?php
// forgot_password.php — ลืมรหัสผ่าน: กรอกอีเมล => รับรหัส OTP ทางอีเมล => ตั้งรหัสผ่านใหม่เอง (ลิงก์จาก login.php)
//  ส่งข้อมูลที่ handle_pw_reset.php (config_ctrl/pw_reset.php) · ตั้งเสร็จเข้าสู่ระบบให้เลย (config_ctrl/checkmember.php)
@session_start();
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>ลืมรหัสผ่าน — EasyPro</title>
  <meta name="robots" content="noindex">
  <link rel="icon" type="image/png" href="img/pwa/icon-192.png">
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Prompt', sans-serif; background: linear-gradient(rgba(0,50,75,.88), rgba(0,25,40,.96)), url('bg_easypro1.jpg') center/cover fixed; }
    #boot { position: fixed; inset: 0; z-index: 50; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 14px; color: rgba(255,255,255,.85); font-size: 14px; }
    #boot img { width: 64px; height: 64px; border-radius: 16px; }
    .spin { width: 20px; height: 20px; border-radius: 9999px; border: 3px solid rgba(255,255,255,.3); border-top-color: #fff; animation: spin .8s linear infinite; display: inline-block; }
    #boot .spin { width: 28px; height: 28px; }
    @keyframes spin { to { transform: rotate(360deg); } }
    #app { visibility: hidden; }
    .inp { width: 100%; height: 3rem; padding: 0 1rem; border-radius: .75rem; background: #f8fafc; border: 1px solid #e2e8f0; font-size: 1rem; }
    .inp:focus { outline: none; background: #fff; border-color: #006B9F; box-shadow: 0 0 0 3px rgba(0,107,159,.15); }
    #f-code { letter-spacing: .6em; text-align: center; font-size: 1.6rem; font-weight: 600; padding-left: 1.6rem; }
    .acc input:checked + div { border-color: #006B9F; background: #f0f9ff; box-shadow: 0 0 0 3px rgba(0,107,159,.12); }
    .acc input:checked + div .dot { border-color: #006B9F; background: radial-gradient(#006B9F 45%, #fff 50%); }
  </style>
<?php include __DIR__ . '/config_ctrl/pwa_head.php'; ?>
</head>
<body class="min-h-screen flex items-start sm:items-center justify-center p-4">
<div id="boot"><img src="img/pwa/icon-192.png" alt=""><div class="spin"></div><div>กำลังโหลด...</div></div>
<script src="https://cdn.tailwindcss.com/3.4.17"></script>
<div id="app" class="w-full max-w-[440px]">
  <div class="bg-white rounded-3xl shadow-[0_20px_50px_rgba(0,0,0,.4)] p-6 sm:p-8">
    <div class="flex items-center gap-4">
      <img src="img/pwa/icon-192.png" alt="EasyPro" class="w-14 h-14 rounded-2xl shadow">
      <div class="min-w-0">
        <h1 class="text-xl font-bold text-slate-900">ลืมรหัสผ่าน</h1>
        <p id="step-label" class="text-sm text-slate-500">ขั้นที่ 1 จาก 3 · กรอกอีเมล</p>
      </div>
    </div>
    <div class="mt-4 grid grid-cols-3 gap-1.5" aria-hidden="true">
      <div data-bar="1" class="h-1.5 rounded-full bg-[#006B9F]"></div>
      <div data-bar="2" class="h-1.5 rounded-full bg-slate-200"></div>
      <div data-bar="3" class="h-1.5 rounded-full bg-slate-200"></div>
    </div>

    <!-- 1) อีเมล -->
    <form id="s1" class="mt-5 space-y-4" novalidate>
      <p class="text-sm text-slate-600">กรอกอีเมลที่ใช้สมัครหรือบันทึกไว้ในบัญชี ระบบจะส่ง<b>รหัส OTP 6 หลัก</b>ไปที่อีเมลนั้น</p>
      <div>
        <label class="block text-sm font-semibold text-slate-700 mb-1.5" for="f-email">อีเมล</label>
        <input id="f-email" type="email" inputmode="email" autocomplete="email" autocapitalize="none" spellcheck="false" maxlength="50" required placeholder="name@example.com" class="inp">
      </div>
      <p class="err hidden rounded-xl bg-rose-50 border border-rose-200 px-3 py-2 text-sm text-rose-800"></p>
      <button type="submit" class="go w-full h-12 rounded-xl bg-[#006B9F] hover:bg-[#004a6f] text-white font-semibold text-base inline-flex items-center justify-center gap-2 disabled:opacity-70">ส่งรหัส OTP</button>
    </form>

    <!-- 2) OTP -->
    <form id="s2" class="mt-5 space-y-4 hidden" novalidate>
      <div class="rounded-2xl bg-sky-50 border border-sky-100 px-4 py-3 text-sm text-sky-900">
        ถ้าอีเมล <b id="to-email" class="break-all"></b> ลงทะเบียนไว้ในระบบ จะได้รับรหัส OTP ภายใน 1–2 นาที · รหัสใช้ได้ <span id="otp-min">10</span> นาที
      </div>
      <div id="otp-ref-wrap" class="hidden flex items-center justify-between gap-3 rounded-xl bg-white border border-slate-200 px-4 py-2.5 text-sm">
        <span class="text-slate-500">รหัสอ้างอิง (Ref)</span>
        <b id="otp-ref" class="text-lg tracking-[.2em] text-slate-900 font-mono"></b>
      </div>
      <p id="otp-ref-hint" class="hidden -mt-2 text-xs text-slate-500">ใช้รหัสจากอีเมลที่มี <b>Ref ตรงกับหน้าจอนี้</b> — ขอรหัสใหม่แล้ว รหัสในอีเมลฉบับก่อนใช้ไม่ได้</p>
      <div>
        <label class="block text-sm font-semibold text-slate-700 mb-1.5" for="f-code">รหัส OTP</label>
        <input id="f-code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required placeholder="••••••" class="inp h-14">
      </div>
      <p class="err hidden rounded-xl bg-rose-50 border border-rose-200 px-3 py-2 text-sm text-rose-800"></p>
      <button type="submit" class="go w-full h-12 rounded-xl bg-[#006B9F] hover:bg-[#004a6f] text-white font-semibold text-base inline-flex items-center justify-center gap-2 disabled:opacity-70">ยืนยันรหัส</button>
      <div class="flex items-center justify-between text-sm">
        <button type="button" id="b-change" class="text-slate-500 hover:text-slate-700">‹ เปลี่ยนอีเมล</button>
        <button type="button" id="b-resend" class="text-[#006B9F] font-semibold disabled:text-slate-400" disabled>ส่งรหัสอีกครั้ง</button>
      </div>
      <p class="text-xs text-slate-400">ไม่ได้รับอีเมล? ดูในกล่อง <b>จดหมายขยะ (Spam / Junk)</b> · ถ้ายังไม่มี อีเมลนี้อาจไม่ได้บันทึกไว้ในบัญชี — ติดต่อผู้ดูแลระบบของหน่วยงาน</p>
    </form>

    <!-- 3) ตั้งรหัสผ่านใหม่ -->
    <form id="s3" class="mt-5 space-y-4 hidden" novalidate autocomplete="on">
      <div id="acc-box">
        <p class="text-sm font-semibold text-slate-700 mb-1.5" id="acc-title">บัญชี</p>
        <div id="acc-list" class="space-y-2"></div>
      </div>
      <input type="text" id="f-user" autocomplete="username" class="hidden" tabindex="-1" aria-hidden="true">
      <div>
        <label class="block text-sm font-semibold text-slate-700 mb-1.5" for="f-pw">รหัสผ่านใหม่</label>
        <div class="relative">
          <input id="f-pw" type="password" autocomplete="new-password" maxlength="72" required class="inp pr-16">
          <button type="button" data-pw="f-pw" class="pw-toggle absolute inset-y-0 right-0 px-4 text-slate-400 hover:text-slate-600 text-sm">แสดง</button>
        </div>
        <p class="mt-1 text-xs text-slate-500">อย่างน้อย 4 ตัวอักษร</p>
      </div>
      <div>
        <label class="block text-sm font-semibold text-slate-700 mb-1.5" for="f-pw2">ยืนยันรหัสผ่านใหม่</label>
        <div class="relative">
          <input id="f-pw2" type="password" autocomplete="new-password" maxlength="72" required class="inp pr-16">
          <button type="button" data-pw="f-pw2" class="pw-toggle absolute inset-y-0 right-0 px-4 text-slate-400 hover:text-slate-600 text-sm">แสดง</button>
        </div>
      </div>
      <p class="err hidden rounded-xl bg-rose-50 border border-rose-200 px-3 py-2 text-sm text-rose-800"></p>
      <button type="submit" class="go w-full h-12 rounded-xl bg-[#006B9F] hover:bg-[#004a6f] text-white font-semibold text-base inline-flex items-center justify-center gap-2 disabled:opacity-70">บันทึกรหัสผ่านใหม่</button>
    </form>

    <!-- ตั้งเสร็จ => เข้าสู่ระบบให้ (หน้าเข้าสู่ระบบเดิม) -->
    <form id="auto-login" method="post" action="config_ctrl/checkmember.php" class="hidden">
      <input type="hidden" name="LogInName"><input type="hidden" name="LogInPassWord">
    </form>

    <div class="mt-6 pt-4 border-t border-slate-100 text-center text-sm text-slate-500">
      นึกออกแล้ว? <a href="login.php" class="text-[#006B9F] font-semibold">กลับไปเข้าสู่ระบบ</a>
    </div>
  </div>
  <p class="text-center text-xs text-white/40 mt-5">EasyPro · PROACTIVE MANAGEMENT CO.,LTD.</p>
</div>

<script>
(function () {
  const $ = id => document.getElementById(id);
  const ready = () => { $('boot').style.display = 'none'; $('app').style.visibility = 'visible'; };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();

  const LABEL = ['', 'กรอกอีเมล', 'กรอกรหัส OTP', 'ตั้งรหัสผ่านใหม่'];
  let email = '', token = '', timer = null;

  function step(n) {
    [1, 2, 3].forEach(i => {
      $('s' + i).classList.toggle('hidden', i !== n);
      document.querySelector('[data-bar="' + i + '"]').className = 'h-1.5 rounded-full ' + (i <= n ? 'bg-[#006B9F]' : 'bg-slate-200');
    });
    $('step-label').textContent = 'ขั้นที่ ' + n + ' จาก 3 · ' + LABEL[n];
    const f = { 1: 'f-email', 2: 'f-code', 3: 'f-pw' }[n];
    setTimeout(() => { const el = $(f); if (el) el.focus(); }, 50);
  }
  function err(form, msg) {
    const p = form.querySelector('.err');
    p.textContent = msg || ''; p.classList.toggle('hidden', !msg);
  }
  function busy(form, on, text) {
    const b = form.querySelector('.go');
    if (!b.dataset.t) b.dataset.t = b.textContent;
    b.disabled = on;
    b.innerHTML = on ? '<span class="spin"></span> ' + text : b.dataset.t;
  }
  async function api(action, body) {
    try {
      const r = await fetch('handle_pw_reset.php?action=' + action, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
      return await r.json();
    } catch (e) { return { success: false, error: 'เชื่อมต่อไม่สำเร็จ ตรวจสอบอินเทอร์เน็ตแล้วลองใหม่' }; }
  }
  // นับถอยหลังปุ่ม "ส่งรหัสอีกครั้ง"
  function cooldown(sec) {
    const b = $('b-resend');
    clearInterval(timer);
    let left = sec;
    const tick = () => {
      if (left <= 0) { clearInterval(timer); b.disabled = false; b.textContent = 'ส่งรหัสอีกครั้ง'; return; }
      b.disabled = true; b.textContent = 'ส่งรหัสอีกครั้ง (' + left + ')'; left--;
    };
    tick(); timer = setInterval(tick, 1000);
  }

  // รหัสอ้างอิงของรหัสล่าสุด (ตรงกับในอีเมล) — ขอรหัสหลายรอบจะได้รู้ว่าต้องใช้อีเมลฉบับไหน
  function setRef(r) {
    if (!r) return;
    $('otp-ref').textContent = r;
    $('otp-ref-wrap').classList.remove('hidden'); $('otp-ref-hint').classList.remove('hidden');
  }
  async function sendCode(form) {
    const j = await api('request', { email: email });
    if (!j.success) {
      if (j.wait) { step(2); $('to-email').textContent = email; setRef(j.ref); cooldown(j.wait); }
      return j.error || 'ส่งรหัสไม่สำเร็จ';
    }
    $('to-email').textContent = email;
    $('otp-min').textContent = j.expires_min || 10;
    setRef(j.ref);
    $('f-code').value = '';
    step(2);
    cooldown(j.cooldown || 60);
    return '';
  }

  // 1) อีเมล
  $('s1').addEventListener('submit', async function (ev) {
    ev.preventDefault(); err(this, '');
    email = $('f-email').value.trim().toLowerCase();
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) { err(this, 'รูปแบบอีเมลไม่ถูกต้อง'); return; }
    busy(this, true, 'กำลังส่งรหัส...');
    const e = await sendCode(this);
    busy(this, false);
    if (e) err($('s1').classList.contains('hidden') ? $('s2') : this, e);
  });

  // 2) OTP
  $('f-code').addEventListener('input', function () {
    this.value = this.value.replace(/\D/g, '').slice(0, 6);
    if (this.value.length === 6) $('s2').requestSubmit ? $('s2').requestSubmit() : $('s2').dispatchEvent(new Event('submit', { cancelable: true }));
  });
  $('s2').addEventListener('submit', async function (ev) {
    ev.preventDefault(); err(this, '');
    const code = $('f-code').value;
    if (code.length !== 6) { err(this, 'กรุณากรอกรหัส OTP 6 หลัก'); return; }
    if (this.dataset.busy) return;
    this.dataset.busy = '1';
    busy(this, true, 'กำลังตรวจรหัส...');
    const j = await api('verify', { email: email, code: code });
    busy(this, false); delete this.dataset.busy;
    if (!j.success) { err(this, j.error || 'รหัสไม่ถูกต้อง'); $('f-code').select(); return; }
    token = j.token;
    showAccounts(j.accounts || []);
    clearInterval(timer);
    step(3);
  });
  $('b-resend').addEventListener('click', async function () {
    err($('s2'), '');
    this.disabled = true; this.textContent = 'กำลังส่ง...';
    const e = await sendCode($('s2'));
    if (e) { err($('s2'), e); if (!/วินาที/.test(e)) { this.disabled = false; this.textContent = 'ส่งรหัสอีกครั้ง'; } }
  });
  $('b-change').addEventListener('click', function () { clearInterval(timer); err($('s2'), ''); step(1); });

  // 3) เลือกบัญชี + รหัสใหม่
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  function showAccounts(list) {
    $('acc-title').textContent = list.length > 1 ? 'อีเมลนี้ใช้กับหลายบัญชี — เลือกบัญชีที่จะตั้งรหัสใหม่' : 'บัญชีของคุณ';
    $('acc-list').innerHTML = list.map((a, i) => `
      <label class="acc block cursor-pointer">
        <input type="radio" name="acc" value="${esc(a.u)}" class="sr-only" ${i === 0 ? 'checked' : ''}>
        <div class="flex items-center gap-3 rounded-xl border border-slate-200 px-3.5 py-2.5">
          <span class="dot w-4 h-4 rounded-full border-2 border-slate-300 shrink-0"></span>
          <div class="min-w-0">
            <div class="text-sm font-semibold text-slate-800">ชื่อผู้ใช้: ${esc(a.u)}</div>
            <div class="text-xs text-slate-500 truncate">${esc(a.name)}${a.ag ? ' · ' + esc(a.ag) : ''}</div>
          </div>
        </div>
      </label>`).join('');
    syncUser();
    $('acc-list').querySelectorAll('input').forEach(r => r.addEventListener('change', syncUser));
  }
  function syncUser() { const r = document.querySelector('input[name="acc"]:checked'); $('f-user').value = r ? r.value : ''; }

  document.querySelectorAll('.pw-toggle').forEach(function (b) {
    b.addEventListener('click', function () {
      const inp = $(b.dataset.pw), show = inp.type === 'password';
      inp.type = show ? 'text' : 'password'; b.textContent = show ? 'ซ่อน' : 'แสดง';
    });
  });

  $('s3').addEventListener('submit', async function (ev) {
    ev.preventDefault(); err(this, '');
    const uid = $('f-user').value, pw = $('f-pw').value.trim(), pw2 = $('f-pw2').value.trim();
    if (!uid) { err(this, 'กรุณาเลือกบัญชี'); return; }
    if (pw.length < 4) { err(this, 'รหัสผ่านต้องมีอย่างน้อย 4 ตัวอักษร'); $('f-pw').focus(); return; }
    if (pw !== pw2) { err(this, 'ยืนยันรหัสผ่านไม่ตรงกัน'); $('f-pw2').focus(); return; }
    busy(this, true, 'กำลังบันทึก...');
    const j = await api('reset', { token: token, user_id: uid, password: pw, password2: pw2 });
    if (!j.success) {
      busy(this, false);
      err(this, j.error || 'บันทึกไม่สำเร็จ');
      if (j.restart) setTimeout(() => { err($('s3'), ''); step(1); }, 2500);
      return;
    }
    busy(this, true, 'ตั้งรหัสผ่านแล้ว กำลังเข้าสู่ระบบ...');
    const al = $('auto-login');
    al.LogInName.value = uid; al.LogInPassWord.value = pw;
    al.submit();
  });

  // ?email=... (จากลิงก์ในหน้าเข้าสู่ระบบ) => กรอกให้
  const q = new URLSearchParams(location.search).get('email');
  if (q) $('f-email').value = q;
  step(1);
})();
</script>
</body>
</html>
