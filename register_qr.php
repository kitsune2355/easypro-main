<?php
// register_qr.php — ป้าย QR สมัครสมาชิกของหน่วยงาน (เปิดจาก ตั้งค่าข้อมูล → ข้อมูลผู้ใช้งาน → ลิงก์สมัครสมาชิก → QR)
//  register_qr.php?t=โทเคน · พิมพ์ติดประกาศ / บันทึกรูป QR / คัดลอกลิงก์ · ไม่ต้องล็อกอิน (ข้อมูลเดียวกับลิงก์สมัคร)
//  แบบเดียวกับ login_qr.php: โลโก้หน่วยงาน + QR มีโลโก้ EasyPro ตรงกลาง
error_reporting(E_ALL ^ E_NOTICE ^ E_WARNING);
@session_start();
include 'config_ctrl/connect.php';
require_once __DIR__ . '/config_ctrl/user_invite.php';
require_once __DIR__ . '/config_ctrl/agency_logo.php';

$token = (string)($_GET['t'] ?? '');
$chk = !empty($connect) ? inv_check($connect, $token) : ['ok' => false, 'error' => 'เชื่อมต่อฐานข้อมูลไม่สำเร็จ'];
$e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };

$agName = $chk['ok'] ? $chk['agency']['name'] : '';
$agLogo = '';
$regUrl = '';
$expTxt = '';
if ($chk['ok']) {
    $p = agl_path($connect, $chk['agency']['ag_id']);
    if ($p !== '') $agLogo = $p . '?v=' . @filemtime(__DIR__ . '/' . $p);
    $regUrl = inv_register_url($token);
    if (!empty($chk['invite']['expires_at'])) {
        $m = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
        $ts = strtotime($chk['invite']['expires_at']);
        $expTxt = 'ใช้สมัครได้ถึง ' . date('j', $ts) . ' ' . $m[(int)date('n', $ts)] . ' ' . (date('Y', $ts) + 543);
    }
}
$qrImg = function ($size) use ($regUrl) {
    return 'https://api.qrserver.com/v1/create-qr-code/?size=' . $size . 'x' . $size . '&ecc=H&margin=0&format=png&data=' . urlencode($regUrl);
};
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>QR สมัครสมาชิก<?php echo $agName !== '' ? ' — ' . $e($agName) : ''; ?></title>
  <link rel="icon" type="image/png" href="img/pwa/icon-192.png">
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <script src="https://cdn.tailwindcss.com/3.4.17"></script>
  <style>
    body { font-family: 'Prompt', sans-serif; }
    .bg-page { background: linear-gradient(rgba(0,50,75,.86), rgba(0,25,40,.96)), url('../es/bg_easypro1.jpg') center/cover fixed; }
    .dots { background-image: radial-gradient(#fff 1px, transparent 1px); background-size: 32px 32px; opacity: .08; }
    .qr-frame { background: conic-gradient(from 210deg, #0ea5e9, #006b9f, #7c3aed, #0ea5e9); }
    /* พิมพ์: พื้นขาว ป้ายเต็มหน้า A4 ไม่มีปุ่ม */
    @media print {
      @page { size: A4 portrait; margin: 12mm; }
      .bg-page, .dots, .no-print { background: none !important; display: none !important; }
      body { background: #fff !important; }
      .sheet { box-shadow: none !important; border: 2px solid #e2e8f0 !important; max-width: 160mm !important; margin: 0 auto !important; }
      .wrap { padding: 0 !important; min-height: 0 !important; }
      * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
  </style>
</head>
<body class="min-h-screen">
  <div class="bg-page fixed inset-0 -z-10"><div class="dots absolute inset-0"></div></div>

  <div class="wrap min-h-screen flex flex-col items-center justify-center p-4 sm:p-8">
    <div class="sheet w-full max-w-[460px] bg-white rounded-[28px] shadow-[0_24px_60px_rgba(0,0,0,.45)] overflow-hidden">

      <!-- หัวป้าย -->
      <div class="relative px-7 pt-7 pb-6 text-center bg-gradient-to-br from-[#006b9f] to-[#004a6f] text-white">
        <div class="absolute -top-10 -right-10 w-36 h-36 rounded-full bg-white/10"></div>
        <div class="absolute -bottom-12 -left-8 w-32 h-32 rounded-full bg-white/5"></div>
        <div class="relative flex items-center justify-center gap-3">
          <?php if ($agLogo !== ''): ?>
          <div class="h-14 px-3 rounded-2xl bg-white flex items-center shadow"><img src="<?php echo $e($agLogo); ?>" alt="<?php echo $e($agName); ?>" class="h-10 max-w-[140px] object-contain" onerror="this.parentElement.style.display='none'"></div>
          <?php endif; ?>
          <div class="w-14 h-14 rounded-2xl bg-white flex items-center justify-center shadow"><img src="img/pwa/icon-192.png" alt="EasyPro" class="w-11 h-11"></div>
        </div>
        <h1 class="relative mt-4 text-[26px] font-bold leading-tight">สมัครสมาชิก</h1>
        <p class="relative text-sm text-white/85">ระบบแจ้งซ่อมออนไลน์ EasyPro</p>
        <?php if ($agName !== ''): ?>
        <div class="relative mt-3 inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full bg-white/15 border border-white/20 text-sm font-medium">
          <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 9h1M9 13h1M14 9h1M14 13h1M10 21v-4h4v4"/></svg>
          <?php echo $e($agName); ?>
        </div>
        <?php endif; ?>
      </div>

<?php if (!$chk['ok']): ?>
      <div class="p-7 text-center">
        <div class="mx-auto w-14 h-14 rounded-full bg-rose-50 text-rose-500 flex items-center justify-center text-2xl">!</div>
        <p class="mt-3 font-semibold text-slate-800">ใช้ QR นี้ไม่ได้</p>
        <p class="mt-1 text-sm text-slate-500"><?php echo $e($chk['error']); ?></p>
      </div>
<?php else: ?>
      <div class="px-7 pt-7 pb-6 text-center">
        <!-- QR + โลโก้ตรงกลาง -->
        <div class="qr-frame mx-auto w-fit p-[3px] rounded-[26px]">
          <div class="bg-white rounded-[23px] p-4">
            <div class="relative w-[230px] h-[230px]">
              <img src="<?php echo $e($qrImg(460)); ?>" alt="QR สมัครสมาชิก" class="w-full h-full" width="230" height="230">
              <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-14 h-14 rounded-2xl bg-white p-1.5 shadow-md">
                <img src="img/pwa/icon-192.png" alt="" class="w-full h-full rounded-xl">
              </div>
            </div>
          </div>
        </div>
        <p class="mt-4 text-base font-semibold text-slate-800">สแกนด้วยกล้องมือถือเพื่อสมัคร</p>
        <?php if ($expTxt !== ''): ?><p class="text-xs text-slate-400 mt-0.5"><?php echo $e($expTxt); ?></p><?php endif; ?>

        <!-- ขั้นตอน -->
        <div class="mt-6 grid grid-cols-3 gap-2 text-left">
          <?php foreach ([
            ['สแกน QR', 'เปิดกล้องมือถือ ส่องที่ QR', 'M3 7V5a2 2 0 0 1 2-2h2M17 3h2a2 2 0 0 1 2 2v2M21 17v2a2 2 0 0 1-2 2h-2M7 21H5a2 2 0 0 1-2-2v-2M7 12h10'],
            ['กรอกข้อมูล', 'ชื่อ เบอร์โทร ชื่อผู้ใช้ รหัสผ่าน', 'M16 3h5v5M21 3l-7 7M11 5H6a2 2 0 0 0-2 2v11a2 2 0 0 0 2 2h11a2 2 0 0 0 2-2v-5'],
            ['แจ้งซ่อมได้ทันที', 'ติดตามงาน คุยกับช่าง', 'M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z'],
          ] as $i => $s): ?>
          <div class="rounded-2xl bg-slate-50 border border-slate-100 p-3">
            <div class="flex items-center gap-1.5">
              <span class="w-6 h-6 rounded-full bg-[#006b9f] text-white text-xs font-bold flex items-center justify-center"><?php echo $i + 1; ?></span>
              <svg class="w-4 h-4 text-[#006b9f]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="<?php echo $s[2]; ?>"/></svg>
            </div>
            <div class="mt-2 text-[13px] font-semibold text-slate-800 leading-tight"><?php echo $s[0]; ?></div>
            <div class="mt-0.5 text-[11px] text-slate-500 leading-snug"><?php echo $s[1]; ?></div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="px-7 pb-6 text-center">
        <p class="text-[11px] text-slate-400">สแกนไม่ได้? เปิดลิงก์</p>
        <p class="text-[11px] text-slate-500 break-all font-mono"><?php echo $e($regUrl); ?></p>
      </div>
<?php endif; ?>

      <div class="px-7 py-3 bg-slate-50 border-t border-slate-100 flex items-center justify-center gap-2 text-[11px] text-slate-400">
        <img src="../es/pro.png" alt="" class="h-4 object-contain" onerror="this.style.display='none'">
        EasyPro · PROACTIVE MANAGEMENT CO.,LTD.
      </div>
    </div>

<?php if ($chk['ok']): ?>
    <!-- ปุ่ม (ไม่พิมพ์) -->
    <div class="no-print mt-5 w-full max-w-[460px] grid grid-cols-3 gap-2">
      <button type="button" onclick="window.print()" class="h-11 rounded-xl bg-white text-[#006b9f] text-sm font-semibold shadow inline-flex items-center justify-center gap-1.5">
        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v8H6z"/></svg>พิมพ์ป้าย</button>
      <a href="<?php echo $e($qrImg(1000)); ?>" download="easypro-register-qr.png" target="_blank" rel="noopener" class="h-11 rounded-xl bg-white/15 border border-white/25 text-white text-sm font-semibold inline-flex items-center justify-center gap-1.5">
        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/></svg>รูป QR</a>
      <button type="button" id="copy" class="h-11 rounded-xl bg-white/15 border border-white/25 text-white text-sm font-semibold inline-flex items-center justify-center gap-1.5">
        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg><span>คัดลอกลิงก์</span></button>
    </div>
    <script>
      document.getElementById('copy').addEventListener('click', function () {
        const url = <?php echo json_encode($regUrl); ?>, label = this.querySelector('span');
        const done = () => { label.textContent = 'คัดลอกแล้ว ✓'; setTimeout(() => { label.textContent = 'คัดลอกลิงก์'; }, 1800); };
        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(url).then(done, () => prompt('คัดลอกลิงก์นี้', url)); else prompt('คัดลอกลิงก์นี้', url);
      });
    </script>
<?php endif; ?>
  </div>
</body>
</html>
