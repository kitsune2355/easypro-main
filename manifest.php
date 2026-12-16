<?php
// manifest.php — Web App Manifest (PWA: ติดตั้งระบบลงมือถือเป็นแอป) · ใช้ร่วมกับ sw.js / config_ctrl/pwa_head.php / install.php
//  start_url = app.php — เลือกหน้าตามผู้ใช้ที่ล็อกอินอยู่ตอนเปิดแอป (ผู้ใช้งานทั่วไป/QR => main2.php · ระดับอื่น => main.php)
//   ติดตั้งจากบัญชี QR => แนบ &qr= ไว้ใช้ล็อกอินเฉพาะตอนยังไม่มี session (iPhone: แอปไม่ใช้ cookie ร่วมกับ Safari)
//   ล็อกอินบัญชีอื่นภายหลัง => ใช้บัญชีที่ล็อกอิน ไม่ย้อนกลับไปบัญชี QR
@session_start();
header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: no-cache');

$start = 'app.php?source=pwa';
if (!empty($_SESSION['is_qr_user']) && !empty($_SESSION['sess_user_id_es'])) {
    $start .= '&qr=' . rawurlencode((string)$_SESSION['sess_user_id_es']);
}
$v = @filemtime(__DIR__ . '/img/pwa/icon-512.png');

echo json_encode([
    'id' => './',
    'name' => 'EasyPro — ระบบแจ้งซ่อมและบำรุงรักษา',
    'short_name' => 'EasyPro',
    'description' => 'แจ้งซ่อม ติดตามงาน PM มิเตอร์ และสต็อก',
    'lang' => 'th',
    'start_url' => $start,
    'scope' => './',
    'display' => 'standalone',
    'orientation' => 'any',
    'background_color' => '#ffffff',
    'theme_color' => '#006B9F',
    'icons' => [
        ['src' => 'img/pwa/icon-192.png?v=' . $v, 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => 'img/pwa/icon-512.png?v=' . $v, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => 'img/pwa/maskable-512.png?v=' . $v, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
