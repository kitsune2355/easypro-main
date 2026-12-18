<?php
// register.php — สมัครสมาชิกผ่านลิงก์เชิญของหน่วยงาน (register.php?t=โทเคน · สร้างที่ ตั้งค่าข้อมูล → ข้อมูลผู้ใช้งาน)
//  ผู้ใช้งานทั่วไป (ผู้แจ้งซ่อม) ของหน่วยงานในลิงก์ · ใช้ได้ทันที — สมัครเสร็จล็อกอินให้เลย (config_ctrl/checkmember.php)
//  ส่งข้อมูลที่ handle_register.php — กดสมัคร => ส่งรหัส OTP ไปที่อีเมล => กรอกรหัสแล้วจึงสร้างบัญชี (ยืนยันว่าอีเมลใช้ได้จริง)
@session_start();
include 'config_ctrl/connect.php';
require_once __DIR__ . '/config_ctrl/user_invite.php';

$token = (string)($_GET['t'] ?? '');
$chk = !empty($connect) ? inv_check($connect, $token) : ['ok' => false, 'error' => 'เชื่อมต่อฐานข้อมูลไม่สำเร็จ ลองใหม่อีกครั้ง'];
$e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>สมัครสมาชิก — EasyPro</title>
<?php // การ์ดตัวอย่างลิงก์ (LINE / Facebook / Messenger)
  $ogBase = preg_replace('#/register\.php.*$#', '/', inv_register_url($token));
  $ogTitle = 'สมัครสมาชิก EasyPro' . ($chk['ok'] ? ' — ' . $chk['agency']['name'] : '');
  $ogDesc = 'สมัครเพื่อแจ้งซ่อม ติดตามงาน และคุยกับช่างได้ด้วยบัญชีของคุณเอง'; ?>
  <meta name="description" content="<?php echo $e($ogDesc); ?>">
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="EasyPro">
  <meta property="og:title" content="<?php echo $e($ogTitle); ?>">
  <meta property="og:description" content="<?php echo $e($ogDesc); ?>">
  <meta property="og:image" content="<?php echo $e($ogBase . 'img/pwa/icon-512.png'); ?>">
  <meta property="og:image:width" content="512">
  <meta property="og:image:height" content="512">
  <meta name="twitter:card" content="summary">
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
        <h1 class="text-xl font-bold text-slate-900">สมัครสมาชิก</h1>
        <p class="text-sm text-slate-500 truncate"><?php echo $chk['ok'] ? $e($chk['agency']['name']) : 'EasyPro'; ?></p>
      </div>
    </div>

<?php if (!$chk['ok']): ?>
    <div class="mt-6 rounded-2xl bg-rose-50 border border-rose-200 p-4 text-sm text-rose-900">
      <b>สมัครสมาชิกไม่ได้</b>
      <p class="mt-1 text-rose-800"><?php echo $e($chk['error']); ?></p>
    </div>
    <a href="login.php" class="mt-6 w-full h-11 rounded-xl bg-[#006B9F] text-white font-semibold inline-flex items-center justify-center">ไปหน้าเข้าสู่ระบบ</a>
<?php else: ?>
    <p class="mt-4 text-sm text-slate-600">สมัครเพื่อแจ้งซ่อม ติดตามงาน และคุยกับช่างได้ด้วยบัญชีของคุณเอง</p>

    <form id="rg" class="mt-5 space-y-4" novalidate autocomplete="on">
      <div class="grid grid-cols-2 gap-3">
        <div class="min-w-0">
          <label class="block text-sm font-semibold text-slate-700 mb-1.5" for="f-fname">ชื่อ</label>
          <input id="f-fname" name="fname" type="text" autocomplete="given-name" maxlength="100" required placeholder="เช่น สมชาย"
            class="w-full h-12 px-4 rounded-xl bg-slate-50 border border-slate-200 text-base focus:outline-none focus:ring-2 focus:ring-[#006B9F]/20 focus:border-[#006B9F] focus:bg-white">
          <p class="err hidden mt-1 text-xs text-rose-600" data-for="fname"></p>
        </div>
        <div class="min-w-0">
          <label class="block text-sm font-semibold text-slate-700 mb-1.5" for="f-lname">นามสกุล</label>
          <input id="f-lname" name="lname" type="text" autocomplete="family-name" maxlength="100" required placeholder="เช่น ใจดี"
            class="w-full h-12 px-4 rounded-xl bg-slate-50 border border-slate-200 text-base focus:outline-none focus:ring-2 focus:ring-[#006B9F]/20 focus:border-[#006B9F] focus:bg-white">
          <p class="err hidden mt-1 text-xs text-rose-600" data-for="lname"></p>
        </div>
      </div>
      <div>
        <label class="block text-sm font-semibold text-slate-700 mb-1.5" for="f-tel">เบอร์โทร</label>
        <input id="f-tel" name="tel" type="tel" inputmode="numeric" autocomplete="tel" maxlength="12" required placeholder="0xxxxxxxxx"
          class="w-full h-12 px-4 rounded-xl bg-slate-50 border border-slate-200 text-base focus:outline-none focus:ring-2 focus:ring-[#006B9F]/20 focus:border-[#006B9F] focus:bg-white">
        <p class="err hidden mt-1 text-xs text-rose-600" data-for="tel"></p>
      </div>
      <div>
        <label class="block text-sm font-semibold text-slate-700 mb-1.5" for="f-email">อีเมล</label>
        <input id="f-email" name="email" type="email" inputmode="email" autocomplete="email" autocapitalize="none" spellcheck="false" maxlength="50" required placeholder="name@example.com" aria-describedby="h-email"
          class="w-full h-12 px-4 rounded-xl bg-slate-50 border border-slate-200 text-base focus:outline-none focus:ring-2 focus:ring-[#006B9F]/20 focus:border-[#006B9F] focus:bg-white">
        <p id="h-email" class="mt-1 text-xs text-slate-500">กดสมัครแล้วระบบส่งรหัสยืนยันไปที่อีเมลนี้ · ใช้รับรหัสเมื่อลืมรหัสผ่านด้วย</p>
        <p class="err hidden mt-1 text-xs text-rose-600" data-for="email"></p>
      </div>
      <div>
        <label class="block text-sm font-semibold text-slate-700 mb-1.5" for="f-username">ชื่อผู้ใช้ (ใช้เข้าสู่ระบบ)</label>
        <input id="f-username" name="username" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="20" required placeholder="เช่น somchai.j" aria-describedby="h-username"
          class="w-full h-12 px-4 rounded-xl bg-slate-50 border border-slate-200 text-base focus:outline-none focus:ring-2 focus:ring-[#006B9F]/20 focus:border-[#006B9F] focus:bg-white">
        <p id="h-username" class="mt-1 text-xs text-slate-500">ภาษาอังกฤษหรือตัวเลข 4–20 ตัว ไม่เว้นวรรค (ใช้ . - _ ได้)</p>
        <p class="err hidden mt-1 text-xs text-rose-600" data-for="username"></p>
      </div>
      <div>
        <label class="block text-sm font-semibold text-slate-700 mb-1.5" for="f-password">รหัสผ่าน</label>
        <div class="relative">
          <input id="f-password" name="password" type="password" autocomplete="new-password" maxlength="72" required aria-describedby="h-password"
            class="w-full h-12 pl-4 pr-16 rounded-xl bg-slate-50 border border-slate-200 text-base focus:outline-none focus:ring-2 focus:ring-[#006B9F]/20 focus:border-[#006B9F] focus:bg-white">
          <button type="button" data-pw="f-password" class="pw-toggle absolute inset-y-0 right-0 px-4 text-slate-400 hover:text-slate-600" aria-label="แสดงรหัสผ่าน" title="แสดงรหัสผ่าน">
            <svg class="eye-on" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg>
            <svg class="eye-off hidden" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49"/><path d="M14.084 14.158a3 3 0 0 1-4.242-4.242"/><path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143"/><path d="m2 2 20 20"/></svg>
          </button>
        </div>
        <p id="h-password" class="mt-1 text-xs text-slate-500">อย่างน้อย 4 ตัวอักษร</p>
        <p class="err hidden mt-1 text-xs text-rose-600" data-for="password"></p>
      </div>
      <div>
        <label class="block text-sm font-semibold text-slate-700 mb-1.5" for="f-password2">ยืนยันรหัสผ่าน</label>
        <div class="relative">
          <input id="f-password2" name="password2" type="password" autocomplete="new-password" maxlength="72" required
            class="w-full h-12 pl-4 pr-16 rounded-xl bg-slate-50 border border-slate-200 text-base focus:outline-none focus:ring-2 focus:ring-[#006B9F]/20 focus:border-[#006B9F] focus:bg-white">
          <button type="button" data-pw="f-password2" class="pw-toggle absolute inset-y-0 right-0 px-4 text-slate-400 hover:text-slate-600" aria-label="แสดงรหัสผ่าน" title="แสดงรหัสผ่าน">
            <svg class="eye-on" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg>
            <svg class="eye-off hidden" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49"/><path d="M14.084 14.158a3 3 0 0 1-4.242-4.242"/><path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143"/><path d="m2 2 20 20"/></svg>
          </button>
        </div>
        <p class="err hidden mt-1 text-xs text-rose-600" data-for="password2"></p>
      </div>

      <p id="form-err" class="hidden rounded-xl bg-rose-50 border border-rose-200 px-3 py-2 text-sm text-rose-800"></p>

      <button type="submit" id="btn" class="w-full h-12 rounded-xl bg-[#006B9F] hover:bg-[#004a6f] text-white font-semibold text-base inline-flex items-center justify-center gap-2 disabled:opacity-70">
        <span id="btn-text">สมัครสมาชิก</span>
      </button>
      <p class="text-xs text-slate-400 text-center">ลืมรหัสผ่านภายหลัง กด <b>ลืมรหัสผ่าน?</b> ที่หน้าเข้าสู่ระบบ แล้วใช้รหัส OTP ที่ส่งไปอีเมลนี้</p>
    </form>

    <!-- ขั้นที่ 2: ยืนยันอีเมลด้วยรหัส OTP (handle_register.php ส่งรหัสไปที่อีเมล — ยืนยันแล้วจึงสร้างบัญชี) -->
    <form id="otp-box" class="mt-5 space-y-4 hidden" novalidate>
      <div class="rounded-2xl bg-sky-50 border border-sky-100 px-4 py-3 text-sm text-sky-900">
        ส่งรหัสยืนยัน 6 หลักไปที่ <b id="otp-email" class="break-all"></b> แล้ว — กรอกรหัสเพื่อยืนยันว่าอีเมลนี้ใช้ได้จริง (รหัสใช้ได้ <span id="otp-min">10</span> นาที)
      </div>
      <div id="otp-ref-wrap" class="hidden flex items-center justify-between gap-3 rounded-xl bg-white border border-slate-200 px-4 py-2.5 text-sm">
        <span class="text-slate-500">รหัสอ้างอิง (Ref)</span>
        <b id="otp-ref" class="text-lg tracking-[.2em] text-slate-900 font-mono"></b>
      </div>
      <p id="otp-ref-hint" class="hidden -mt-2 text-xs text-slate-500">ใช้รหัสจากอีเมลที่มี <b>Ref ตรงกับหน้าจอนี้</b> — ขอรหัสใหม่แล้ว รหัสในอีเมลฉบับก่อนใช้ไม่ได้</p>
      <div>
        <label class="block text-sm font-semibold text-slate-700 mb-1.5" for="f-code">รหัสยืนยันจากอีเมล</label>
        <input id="f-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="••••••"
          class="w-full h-14 px-4 rounded-xl bg-slate-50 border border-slate-200 text-center text-2xl font-semibold tracking-[.6em] focus:outline-none focus:ring-2 focus:ring-[#006B9F]/20 focus:border-[#006B9F] focus:bg-white">
      </div>
      <p id="otp-err" class="hidden rounded-xl bg-rose-50 border border-rose-200 px-3 py-2 text-sm text-rose-800"></p>
      <button type="submit" id="otp-btn" class="w-full h-12 rounded-xl bg-[#006B9F] hover:bg-[#004a6f] text-white font-semibold text-base inline-flex items-center justify-center gap-2 disabled:opacity-70">ยืนยันและสมัครสมาชิก</button>
      <div class="flex items-center justify-between text-sm">
        <button type="button" id="otp-back" class="text-slate-500 hover:text-slate-700">‹ แก้ไขข้อมูล / อีเมล</button>
        <button type="button" id="otp-resend" class="text-[#006B9F] font-semibold disabled:text-slate-400" disabled>ส่งรหัสอีกครั้ง</button>
      </div>
      <p class="text-xs text-slate-400">ไม่ได้รับอีเมล? ดูในกล่อง <b>จดหมายขยะ (Spam / Junk)</b> หรือกด แก้ไขข้อมูล เพื่อตรวจว่าพิมพ์อีเมลถูกต้อง</p>
    </form>

    <!-- สมัครเสร็จ => ล็อกอินให้ (หน้าเข้าสู่ระบบเดิม) -->
    <form id="auto-login" method="post" action="config_ctrl/checkmember.php" class="hidden">
      <input type="hidden" name="LogInName"><input type="hidden" name="LogInPassWord">
    </form>

    <div class="mt-6 pt-4 border-t border-slate-100 text-center text-sm text-slate-500">
      มีบัญชีแล้ว? <a href="login.php" class="text-[#006B9F] font-semibold">เข้าสู่ระบบ</a>
    </div>
<?php endif; ?>
  </div>
  <p class="text-center text-xs text-white/40 mt-5">EasyPro · PROACTIVE MANAGEMENT CO.,LTD.</p>
</div>

<script>
(function () {
  const $ = id => document.getElementById(id);
  const ready = () => { $('boot').style.display = 'none'; $('app').style.visibility = 'visible'; };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();

  const form = $('rg');
  if (!form) return;
  const TOKEN = <?php echo json_encode($token); ?>;

  // ไอคอนตา: แสดง/ซ่อนรหัสผ่านของช่องนั้น
  document.querySelectorAll('.pw-toggle').forEach(function (b) {
    b.addEventListener('click', function () {
      const inp = $(b.dataset.pw), show = inp.type === 'password';
      inp.type = show ? 'text' : 'password';
      b.querySelector('.eye-on').classList.toggle('hidden', show); b.querySelector('.eye-off').classList.toggle('hidden', !show);
      b.title = show ? 'ซ่อนรหัสผ่าน' : 'แสดงรหัสผ่าน'; b.setAttribute('aria-label', b.title);
    });
  });
  $('f-username').addEventListener('input', function () { this.value = this.value.replace(/\s/g, ''); });
  $('f-tel').addEventListener('input', function () { this.value = this.value.replace(/[^\d]/g, '').slice(0, 10); });

  function clearErrors() {
    form.querySelectorAll('.err').forEach(p => { p.textContent = ''; p.classList.add('hidden'); });
    form.querySelectorAll('input').forEach(i => i.classList.remove('border-rose-400'));
    $('form-err').classList.add('hidden');
  }
  function showError(msg, field) {
    const p = field && form.querySelector('.err[data-for="' + field + '"]');
    if (p) {
      p.textContent = msg; p.classList.remove('hidden');
      const inp = form.querySelector('[name="' + field + '"]');
      if (inp) { inp.classList.add('border-rose-400'); inp.focus(); }
    } else { $('form-err').textContent = msg; $('form-err').classList.remove('hidden'); }
  }
  // ตรวจเบื้องต้นในเครื่อง (server ตรวจซ้ำ)
  function localCheck(d) {
    if (!d.fname.trim()) return ['กรุณากรอกชื่อ', 'fname'];
    if (!d.lname.trim()) return ['กรุณากรอกนามสกุล', 'lname'];
    if (!/^0\d{8,9}$/.test(d.tel)) return ['เบอร์โทรไม่ถูกต้อง (ตัวเลข 9–10 หลัก ขึ้นต้นด้วย 0)', 'tel'];
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(d.email)) return ['กรุณากรอกอีเมลให้ถูกต้อง (ใช้รับรหัสเมื่อลืมรหัสผ่าน)', 'email'];
    if (!/^[A-Za-z0-9._-]{4,20}$/.test(d.username)) return ['ชื่อผู้ใช้ใช้ได้เฉพาะภาษาอังกฤษ ตัวเลข และ . - _ ยาว 4–20 ตัว ไม่เว้นวรรค', 'username'];
    if (d.password.length < 4) return ['รหัสผ่านต้องมีอย่างน้อย 4 ตัวอักษร', 'password'];
    if (d.password !== d.password2) return ['ยืนยันรหัสผ่านไม่ตรงกัน', 'password2'];
    return null;
  }
  function busy(on, text) {
    $('btn').disabled = on;
    $('btn-text').innerHTML = on ? '<span class="spin"></span> ' + text : 'สมัครสมาชิก';
  }

  async function post(d) {
    try {
      return await fetch('handle_register.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(d) }).then(r => r.json());
    } catch (e) { return { success: false, error: 'เชื่อมต่อไม่สำเร็จ ตรวจสอบอินเทอร์เน็ตแล้วลองใหม่' }; }
  }

  // ---- ขั้นที่ 2: รหัส OTP ยืนยันอีเมล ----
  const otp = $('otp-box');
  let pending = null, timer = null;
  function otpErr(msg) { $('otp-err').textContent = msg || ''; $('otp-err').classList.toggle('hidden', !msg); }
  function cooldown(sec) {
    const b = $('otp-resend'); clearInterval(timer); let left = sec;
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
  function showOtp(d, j) {
    pending = d;
    $('otp-email').textContent = j.email || d.email;
    $('otp-min').textContent = j.expires_min || 10;
    setRef(j.ref);
    $('f-code').value = ''; otpErr('');
    form.classList.add('hidden'); otp.classList.remove('hidden');
    cooldown(j.cooldown || 60);
    setTimeout(() => $('f-code').focus(), 50);
  }
  function backToForm(msg, field) {
    clearInterval(timer);
    otp.classList.add('hidden'); form.classList.remove('hidden'); busy(false);
    if (msg) showError(msg, field);
  }
  $('otp-back').addEventListener('click', () => backToForm());
  $('f-code').addEventListener('input', function () {
    this.value = this.value.replace(/\D/g, '').slice(0, 6);
    if (this.value.length === 6) otp.requestSubmit ? otp.requestSubmit() : otp.dispatchEvent(new Event('submit', { cancelable: true }));
  });
  $('otp-resend').addEventListener('click', async function () {
    otpErr(''); this.disabled = true; this.textContent = 'กำลังส่ง...';
    const j = await post(pending);
    if (j.success && j.otp_sent) { setRef(j.ref); $('f-code').value = ''; cooldown(j.cooldown || 60); return; }
    otpErr(j.error || 'ส่งรหัสไม่สำเร็จ');
    if (j.wait) cooldown(j.wait); else { this.disabled = false; this.textContent = 'ส่งรหัสอีกครั้ง'; }
  });
  otp.addEventListener('submit', async function (ev) {
    ev.preventDefault();
    const code = $('f-code').value;
    if (code.length !== 6) { otpErr('กรุณากรอกรหัส 6 หลักจากอีเมล'); return; }
    if (otp.dataset.busy) return;
    otp.dataset.busy = '1'; otpErr('');
    const b = $('otp-btn'); b.disabled = true; b.innerHTML = '<span class="spin"></span> กำลังยืนยัน...';
    const j = await post(Object.assign({}, pending, { code: code }));
    delete otp.dataset.busy;
    if (!j || !j.success) {
      b.disabled = false; b.textContent = 'ยืนยันและสมัครสมาชิก';
      if (j && j.field && j.field !== 'code') { backToForm(j.error, j.field); return; }   // เช่น ชื่อผู้ใช้ถูกใช้ไปแล้วระหว่างรอรหัส
      otpErr((j && j.error) || 'ยืนยันไม่สำเร็จ'); $('f-code').select();
      return;
    }
    // สมัครแล้ว => เข้าสู่ระบบให้เลย
    b.innerHTML = '<span class="spin"></span> สมัครสำเร็จ กำลังเข้าสู่ระบบ...';
    const al = $('auto-login');
    al.LogInName.value = pending.username;
    al.LogInPassWord.value = pending.password;
    al.submit();
  });

  form.addEventListener('submit', async function (ev) {
    ev.preventDefault();
    clearErrors();
    const d = { t: TOKEN, fname: $('f-fname').value, lname: $('f-lname').value, tel: $('f-tel').value, email: $('f-email').value.trim(), username: $('f-username').value.trim(), password: $('f-password').value.trim(), password2: $('f-password2').value.trim() };
    const bad = localCheck(d);
    if (bad) { showError(bad[0], bad[1]); return; }
    busy(true, 'กำลังส่งรหัสยืนยันไปที่อีเมล...');
    const j = await post(d);
    if (j && j.success && j.otp_sent) { showOtp(d, j); return; }
    if (j && j.wait && pending && pending.email === d.email) { showOtp(d, { email: d.email, cooldown: j.wait, ref: j.ref }); otpErr(j.error); return; }
    busy(false); showError((j && j.error) || 'สมัครสมาชิกไม่สำเร็จ', j && j.field);
  });
})();
</script>
</body>
</html>
