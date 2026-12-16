<?php
// app.php — หน้าเริ่มต้นของแอปที่ติดตั้ง (PWA start_url ใน manifest.php)
//  เลือกปลายทางตอนเปิดแอป (ไม่ผูกกับผู้ใช้ตอนกดติดตั้ง):
//   ล็อกอินอยู่ / จดจำการเข้าสู่ระบบ  => ผู้ใช้งานทั่วไป + QR: main2.php · ระดับอื่น: main.php (config_ctrl/user_roles.php)
//   ยังไม่ล็อกอิน + ติดตั้งจากบัญชี QR (?qr=) => ล็อกอินด้วย QR ของบัญชีนั้น (iPhone: แอปไม่ใช้ cookie ร่วมกับ Safari)
//   ยังไม่ล็อกอิน => login.php
@session_start();
error_reporting(E_ALL ^ E_NOTICE ^ E_WARNING);
ini_set('display_errors', '0');
header('Cache-Control: no-store');

include_once __DIR__ . '/config_ctrl/connect.php';
require_once __DIR__ . '/config_ctrl/remember_login.php';
require_once __DIR__ . '/config_ctrl/user_roles.php';

if ((empty($_SESSION['sess_user_id_es']) || empty($_SESSION['sess_user_level_es'])) && !empty($_COOKIE[RM_COOKIE])) {
    rm_restore(isset($connect) ? $connect : null);
}

if (!empty($_SESSION['sess_user_id_es']) && !empty($_SESSION['sess_user_level_es'])) {
    if (!empty($connect)) { ur_migrate($connect); ur_sync_level($connect); }
    header('Location: ' . ur_home());
    exit();
}

$qr = trim((string)($_GET['qr'] ?? ''));
if ($qr !== '') {
    header('Location: config_ctrl/qr_autologin.php?u=' . rawurlencode($qr) . '&source=pwa');
    exit();
}
header('Location: login.php');
exit();
