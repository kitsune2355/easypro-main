<?php
// install.php — หน้าติดตั้งแอป EasyPro (PWA) · เปิดได้โดยไม่ต้องล็อกอิน · ส่งลิงก์ / QR ของหน้านี้ให้ผู้ใช้
//  Android / Chrome / Edge: ปุ่มติดตั้ง (beforeinstallprompt) · iPhone/iPad Safari: ขั้นตอน "เพิ่มไปยังหน้าจอโฮม"
//  เปิดในแอปอื่น (LINE / Facebook) หรือ Chrome บน iPhone => แนะนำให้เปิดด้วย Safari / Chrome
//  แอปดึงหน้าเว็บจาก server เสมอ => อัปเดตระบบเมื่อไร เครื่องที่ติดตั้งไว้ได้เวอร์ชันใหม่ทันที
@session_start();
// https ตรง หรือผ่าน proxy / CDN (Cloudflare ฯลฯ) — ลิงก์ / QR ที่แจกต้องเป็น https ถึงจะติดตั้งเป็นแอปได้
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
      || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
      || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
$selfUrl = ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '') . strtok($_SERVER['REQUEST_URI'] ?? '/install.php', '?');
$qr = 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=' . urlencode($selfUrl);
$isQr = !empty($_SESSION['is_qr_user']);
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>ติดตั้งแอป EasyPro</title>
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Prompt', sans-serif; background: linear-gradient(rgba(0,50,75,.88), rgba(0,25,40,.96)), url('../es/bg_easypro1.jpg') center/cover fixed; }
    .step { display: flex; gap: 12px; align-items: flex-start; }
    .step b.n { flex-shrink: 0; width: 26px; height: 26px; border-radius: 9999px; background: #006B9F; color: #fff; font-size: 13px; display: flex; align-items: center; justify-content: center; }
    .ic { display: inline-flex; vertical-align: -3px; width: 18px; height: 18px; color: #0284c7; }
    /* กำลังโหลด: แสดงทันที (CSS ในหน้า ไม่ต้องรอ Tailwind จาก CDN ซึ่งช้าบนมือถือ) */
    #boot { position: fixed; inset: 0; z-index: 50; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 14px; color: rgba(255,255,255,.85); font-size: 14px; }
    #boot img { width: 64px; height: 64px; border-radius: 16px; box-shadow: 0 8px 24px rgba(0,0,0,.35); }
    .spin { width: 22px; height: 22px; border-radius: 9999px; border: 3px solid rgba(0,107,159,.2); border-top-color: #006B9F; animation: spin .8s linear infinite; flex-shrink: 0; }
    #boot .spin { width: 28px; height: 28px; border-color: rgba(255,255,255,.25); border-top-color: #fff; }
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
      <img src="img/pwa/icon-192.png" alt="EasyPro" class="w-16 h-16 rounded-2xl shadow">
      <div>
        <h1 class="text-xl font-bold text-slate-900">ติดตั้งแอป EasyPro</h1>
        <p class="text-sm text-slate-500"><?php echo $isQr ? 'แจ้งซ่อมและติดตามงานได้จากหน้าจอโฮม' : 'ระบบแจ้งซ่อมและบำรุงรักษา บนหน้าจอโฮม'; ?></p>
      </div>
    </div>

    <ul class="mt-5 space-y-1.5 text-sm text-slate-600">
      <li>✓ เปิดได้จากไอคอนบนหน้าจอ เต็มจอเหมือนแอป</li>
      <li>✓ อัปเดตอัตโนมัติ ไม่ต้องดาวน์โหลดใหม่</li>
      <li>✓ รับแจ้งเตือนงานและข้อความ (เปิดได้หลังติดตั้ง)</li>
      <li>✓ ฟรี ไม่ต้องผ่าน App Store / Play Store</li>
    </ul>

    <!-- กำลังตรวจสอบเครื่อง (Android รอปุ่มติดตั้งจาก Chrome ได้ถึง 2.5 วินาที) — ซ่อนเมื่อแสดงวิธีติดตั้งแล้ว -->
    <div id="v-checking" class="mt-6 flex items-center justify-center gap-3 rounded-2xl bg-slate-50 border border-slate-100 p-4 text-sm text-slate-600">
      <div class="spin"></div><span id="checking-text">กำลังตรวจสอบว่าเครื่องนี้ติดตั้งแอปได้...</span>
    </div>

    <!-- ลิงก์ไม่ใช่ https: Chrome ติดตั้งเป็นแอปไม่ได้ (ได้แค่ทางลัดเปิดเว็บ) · iPhone ไม่มีแจ้งเตือน -->
    <div id="v-insecure" class="hidden mt-6 rounded-2xl bg-rose-50 border border-rose-200 p-4 text-sm text-rose-900">
      <b>ลิงก์นี้ไม่ปลอดภัย (http) — ติดตั้งเป็นแอปไม่ได้</b>
      <p class="mt-1 text-rose-800">เบราว์เซอร์จะสร้างได้แค่ "ทางลัด" ที่เปิดเว็บใน Chrome และรับแจ้งเตือนไม่ได้ ต้องเปิดหน้านี้ผ่านลิงก์ที่ขึ้นต้นด้วย <b>https://</b></p>
      <a id="insecure-https" href="#" class="mt-3 w-full h-10 rounded-xl bg-rose-600 text-white font-medium inline-flex items-center justify-center">ลองเปิดด้วย https://</a>
    </div>

    <!-- ติดตั้งแล้ว / เปิดจากแอป -->
    <div id="v-installed" class="hidden mt-6 rounded-2xl bg-emerald-50 border border-emerald-100 p-4 text-sm text-emerald-800">
      <b>ติดตั้งแล้ว</b> — คุณกำลังใช้งานผ่านแอป <a href="app.php" class="underline font-semibold">ไปหน้าหลัก</a>
    </div>

    <!-- Android / Chrome / Edge -->
    <div id="v-prompt" class="hidden mt-6">
      <button type="button" id="btn-install" class="w-full h-12 rounded-xl bg-[#006B9F] text-white font-semibold shadow hover:opacity-90">ติดตั้งแอป</button>
      <p class="mt-2 text-xs text-slate-400 text-center">กดแล้วเลือก "ติดตั้ง" ไอคอนจะอยู่บนหน้าจอโฮม</p>
    </div>

    <!-- Android แต่ยังไม่มีปุ่ม (เบราว์เซอร์ยังไม่พร้อม / ติดตั้งไปแล้ว) -->
    <div id="v-android" class="hidden mt-6 space-y-3 text-sm text-slate-700">
      <div class="step"><b class="n">1</b><div>กดเมนู <b>⋮</b> มุมขวาบนของ Chrome</div></div>
      <div class="step"><b class="n">2</b><div>เลือก <b>"ติดตั้งแอป"</b> หรือ <b>"เพิ่มลงในหน้าจอหลัก"</b></div></div>
      <div class="step"><b class="n">3</b><div>กด <b>"ติดตั้ง"</b> แล้วเปิดแอปจากไอคอน EasyPro</div></div>
    </div>

    <!-- iPhone / iPad Safari -->
    <div id="v-ios" class="hidden mt-6 space-y-3 text-sm text-slate-700">
      <div class="step"><b class="n">1</b><div>กดปุ่ม <b>แชร์</b>
        <svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12"/><path d="m8 7 4-4 4 4"/><path d="M8 11H6a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2h-2"/></svg>
        ที่แถบด้านล่าง (iPad: มุมขวาบน)</div></div>
      <div class="step"><b class="n">2</b><div>เลื่อนลงแล้วเลือก <b>"เพิ่มไปยังหน้าจอโฮม"</b>
        <svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="4"/><path d="M12 8v8M8 12h8"/></svg></div></div>
      <div class="step"><b class="n">3</b><div>กด <b>"เพิ่ม"</b> มุมขวาบน แล้วเปิดแอปจากไอคอน EasyPro</div></div>
      <p class="text-xs text-slate-400">แจ้งเตือนบน iPhone ต้องใช้ iOS 16.4 ขึ้นไป และเปิดจากไอคอนบนหน้าจอโฮม</p>
    </div>

    <!-- เปิดในแอปอื่น / Chrome บน iPhone -->
    <div id="v-open" class="hidden mt-6 rounded-2xl bg-amber-50 border border-amber-100 p-4 text-sm text-amber-900">
      <b id="open-title">กรุณาเปิดหน้านี้ด้วยเบราว์เซอร์</b>
      <p id="open-text" class="mt-1"></p>
      <button type="button" id="btn-copy" class="mt-3 w-full h-10 rounded-xl bg-white border border-amber-200 font-medium">คัดลอกลิงก์</button>
    </div>

    <!-- คอมพิวเตอร์: สแกน QR ด้วยมือถือ -->
    <div id="v-desktop" class="hidden mt-6 text-center">
      <p class="text-sm text-slate-600">สแกน QR นี้ด้วยมือถือเพื่อติดตั้งแอป</p>
      <img src="<?php echo htmlspecialchars($qr, ENT_QUOTES, 'UTF-8'); ?>" alt="QR ติดตั้งแอป" width="180" height="180" class="mx-auto mt-3 rounded-xl border border-slate-200 p-2">
      <p class="mt-2 text-xs text-slate-400 break-all"><?php echo htmlspecialchars($selfUrl, ENT_QUOTES, 'UTF-8'); ?></p>
      <!-- ส่งต่อให้ผู้ใช้: คัดลอกลิงก์ไปวางใน LINE / อีเมล หรือบันทึกรูป QR ไปพิมพ์ติดประกาศ -->
      <div class="mt-3 flex gap-2">
        <button type="button" id="btn-copy-desk" class="flex-1 h-10 rounded-xl bg-[#006B9F] text-white text-sm font-medium">คัดลอกลิงก์ติดตั้ง</button>
        <a href="<?php echo htmlspecialchars('https://api.qrserver.com/v1/create-qr-code/?size=600x600&margin=20&format=png&data=' . urlencode($selfUrl), ENT_QUOTES, 'UTF-8'); ?>" download="easypro-install-qr.png" target="_blank" rel="noopener" class="flex-1 h-10 rounded-xl border border-slate-200 text-sm text-slate-700 inline-flex items-center justify-center">บันทึกรูป QR</a>
      </div>
      <script>
        document.getElementById('btn-copy-desk').addEventListener('click', function () {
          const url = <?php echo json_encode($selfUrl); ?>, btn = this;
          const done = function () { btn.textContent = 'คัดลอกแล้ว ✓'; setTimeout(function () { btn.textContent = 'คัดลอกลิงก์ติดตั้ง'; }, 1800); };
          if (navigator.clipboard) navigator.clipboard.writeText(url).then(done, function () { prompt('คัดลอกลิงก์นี้', url); }); else prompt('คัดลอกลิงก์นี้', url);
        });
      </script>
    </div>

    <div class="mt-6 pt-4 border-t border-slate-100 text-center">
      <a href="app.php" id="go-web" class="text-sm text-[#006B9F] font-medium">ใช้งานผ่านเว็บต่อ ›</a>
    </div>
  </div>
  <p class="text-center text-xs text-white/40 mt-5">EasyPro · PROACTIVE MANAGEMENT CO.,LTD.</p>
</div>

<script>
(function () {
  const ua = navigator.userAgent || '';
  const $ = id => document.getElementById(id);
  // หน้าพร้อม (Tailwind จาก CDN โหลดแล้ว) => ซ่อนหน้าโหลด แสดงการ์ด
  const ready = () => { $('boot').style.display = 'none'; $('app').style.visibility = 'visible'; };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();
  const checking = (on, text) => { $('v-checking').classList.toggle('hidden', !on); if (text) $('checking-text').textContent = text; };
  const show = id => { checking(false); $(id).classList.remove('hidden'); };
  // กดไปหน้าเว็บ / แอป: หน้าถัดไปอาจโหลดช้าบนมือถือ => บอกว่ากำลังเปิด
  $('go-web').addEventListener('click', function () { this.textContent = 'กำลังเปิด...'; this.classList.add('opacity-60', 'pointer-events-none'); });
  const standalone = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  const isIOS = /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const inApp = /Line\/|FBAN|FBAV|Instagram|MicroMessenger|KAKAOTALK/i.test(ua);
  const iosOther = isIOS && /CriOS|FxiOS|EdgiOS|OPiOS/.test(ua);
  const isAndroid = /Android/i.test(ua);
  const isMobile = isIOS || isAndroid;

  // เปิดอยู่ในแอปที่ติดตั้งแล้ว (เช่น Chrome บนคอมเปิดหน้าต่างแอปที่หน้านี้ทันทีหลังติดตั้ง) => ไปหน้าเริ่มต้นของแอป
  //  app.php: ยังไม่ล็อกอิน => login.php · ล็อกอินอยู่ => หน้าหลักตามสิทธิ์ (เหมือน start_url ใน manifest.php)
  if (standalone) {
    checking(true, 'กำลังเปิดแอป...');
    location.replace(<?php echo json_encode('app.php?source=pwa' . (($isQr && !empty($_SESSION['sess_user_id_es'])) ? '&qr=' . rawurlencode((string)$_SESSION['sess_user_id_es']) : '')); ?>);
    return;
  }
  // ไม่ใช่ https (เช่น เปิดด้วย IP ในวง LAN) => ติดตั้งเป็นแอปไม่ได้ แจ้งก่อน
  if (!window.isSecureContext) {
    show('v-insecure');
    document.getElementById('insecure-https').href = 'https://' + location.hostname + location.pathname + location.search;
    if (isMobile) return;
  }
  if (inApp || iosOther) {
    document.getElementById('open-title').textContent = isIOS ? 'กรุณาเปิดหน้านี้ด้วย Safari' : 'กรุณาเปิดหน้านี้ด้วย Chrome';
    document.getElementById('open-text').textContent = inApp
      ? 'หน้านี้เปิดอยู่ในแอปอื่น (เช่น LINE) ซึ่งติดตั้งแอปไม่ได้ — กดเมนู แล้วเลือก "เปิดในเบราว์เซอร์" หรือคัดลอกลิงก์ไปเปิด'
      : 'บน iPhone ติดตั้งแอปได้จาก Safari เท่านั้น — คัดลอกลิงก์แล้วเปิดใน Safari';
    show('v-open');
    document.getElementById('btn-copy').addEventListener('click', function () {
      const url = location.href.split('#')[0];
      const done = () => { this.textContent = 'คัดลอกแล้ว ✓'; };
      if (navigator.clipboard) navigator.clipboard.writeText(url).then(done, () => prompt('คัดลอกลิงก์นี้', url)); else prompt('คัดลอกลิงก์นี้', url);
    });
    return;
  }
  if (isIOS) { show('v-ios'); return; }

  // Chrome / Edge / Android: รอปุ่มติดตั้งจากเบราว์เซอร์ (ไม่มาภายใน 2.5 วินาที => แสดงวิธีผ่านเมนู)
  let deferred = null, shown = false;
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault(); deferred = e;
    if (!shown) { shown = true; show('v-prompt'); }
  });
  document.getElementById('btn-install').addEventListener('click', async function () {
    if (!deferred) return;
    this.disabled = true; this.textContent = 'กำลังเปิดหน้าติดตั้ง...';
    deferred.prompt();
    const r = await deferred.userChoice.catch(() => null);
    deferred = null;
    this.disabled = false; this.textContent = 'ติดตั้งแอป';
    if (r && r.outcome === 'accepted') { document.getElementById('v-prompt').classList.add('hidden'); show('v-installed'); }
  });
  window.addEventListener('appinstalled', function () { document.getElementById('v-prompt').classList.add('hidden'); show('v-installed'); });
  setTimeout(function () {
    if (shown) return;
    if (isAndroid) show('v-android');
    if (!isMobile) show('v-desktop');
  }, 2500);
  if (!isMobile) show('v-desktop');
})();
</script>
</body>
</html>
