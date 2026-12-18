<?php require_once __DIR__ . '/config_ctrl/view_as_guard.php'; /* Super Admin ดูในมุมมองผู้ใช้ = อ่านอย่างเดียว */
// handle_mail_settings.php — ตั้งค่าอีเมล (SMTP) กลางของระบบ (settings_mail.php · config_ctrl/mail_settings.php)
//  สิทธิ์: Super Admin เท่านั้น (ค่านี้ใช้ร่วมกันทุกหน่วยงาน)
//  GET  ?action=get                         ค่าปัจจุบัน (ไม่ส่งรหัสผ่านกลับ — บอกแค่ว่ามีรหัสผ่านแล้วหรือยัง)
//  POST ?action=save  {host, port, secure, username, password, from_email, from_name}   password ว่าง = ใช้รหัสเดิม
//  POST ?action=test  {…ค่าในฟอร์ม, to}     to ว่าง = เชื่อมต่อ + login อย่างเดียว · มี to = ส่งอีเมลทดสอบ (ใช้ค่าในฟอร์ม ยังไม่ต้องบันทึก)
@session_start();
date_default_timezone_set('Asia/Bangkok');
error_reporting(E_ALL ^ E_NOTICE ^ E_WARNING ^ E_DEPRECATED);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

include 'config_ctrl/connect.php';
require_once __DIR__ . '/config_ctrl/remember_login.php';
require_once __DIR__ . '/config_ctrl/user_roles.php';
require_once __DIR__ . '/config_ctrl/mail_settings.php';

function mx_out($a, $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }

if (empty($connect)) mx_out(['success' => false, 'error' => 'เชื่อมต่อฐานข้อมูลไม่สำเร็จ'], 500);
mysqli_set_charset($connect, 'utf8mb4');
if ((empty($_SESSION['sess_user_id_es']) || empty($_SESSION['sess_user_level_es'])) && !empty($_COOKIE[RM_COOKIE])) rm_restore($connect);
if (empty($_SESSION['sess_user_id_es'])) mx_out(['success' => false, 'error' => 'กรุณาเข้าสู่ระบบใหม่'], 401);
ur_sync_level($connect);
if (!empty($_SESSION['is_qr_user']) || ($_SESSION['sess_user_level_es'] ?? '') !== 'super_admin') {
    mx_out(['success' => false, 'error' => 'ตั้งค่าอีเมลได้เฉพาะ Super Admin (ค่านี้ใช้ร่วมกันทุกหน่วยงาน)'], 403);
}
$ME = (string)$_SESSION['sess_user_id_es'];
session_write_close();
ms_ensure($connect);

$action = (string)($_GET['action'] ?? '');
$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) $in = [];

// ค่าเดิมในโค้ด (ก่อนมีหน้าตั้งค่า) — แสดงเป็นค่าเริ่มต้นของฟอร์ม
$LEGACY = ['host' => 'smtp.zoho.com', 'port' => 587, 'secure' => 'tls', 'username' => 'no-reply@proactivemanagement.co.th',
           'password' => '', 'from_email' => 'no-reply@proactivemanagement.co.th', 'from_name' => 'ระบบแจ้งซ่อมและประเมินผลการให้บริการ'];

function mx_form(array $in) {
    $secure = (string)($in['secure'] ?? 'tls');
    return [
        'host' => trim((string)($in['host'] ?? '')),
        'port' => (int)($in['port'] ?? 0),
        'secure' => in_array($secure, ['tls', 'ssl', 'none'], true) ? $secure : 'tls',
        'username' => trim((string)($in['username'] ?? '')),
        'password' => (string)($in['password'] ?? ''),
        'from_email' => trim((string)($in['from_email'] ?? '')),
        'from_name' => trim((string)($in['from_name'] ?? '')),
    ];
}
function mx_validate(array $f) {
    if ($f['host'] === '' || !preg_match('/^[A-Za-z0-9.\-]+$/', $f['host'])) return 'เซิร์ฟเวอร์ SMTP ไม่ถูกต้อง';
    if ($f['port'] < 1 || $f['port'] > 65535) return 'พอร์ตไม่ถูกต้อง';
    if ($f['from_email'] !== '' && !filter_var($f['from_email'], FILTER_VALIDATE_EMAIL)) return 'อีเมลผู้ส่งไม่ถูกต้อง';
    return '';
}

if ($action === 'get') {
    $cfg = ms_get($connect, $LEGACY);
    $hasPass = $cfg['configured'] ? ((string)$cfg['password'] !== '') : false;
    unset($cfg['password']);
    $cfg['has_password'] = $hasPass;
    mx_out(['success' => true, 'data' => $cfg]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') mx_out(['success' => false, 'error' => 'method not allowed'], 405);

if ($action === 'save') {
    $f = mx_form($in);
    if (($e = mx_validate($f)) !== '') mx_out(['success' => false, 'error' => $e]);
    $cur = ms_get($connect);
    if ($f['password'] === '' && $cur['configured']) $f['password'] = $cur['password'];   // ว่าง = ใช้รหัสเดิม
    if ($f['username'] !== '' && $f['password'] === '') mx_out(['success' => false, 'error' => 'กรุณากรอกรหัสผ่าน SMTP']);
    $st = mysqli_prepare($connect, "INSERT INTO app_mail_settings (id, smtp_host, smtp_port, smtp_secure, smtp_user, smtp_pass, from_email, from_name, created_at, created_by)
        VALUES (1, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)
        ON DUPLICATE KEY UPDATE smtp_host = VALUES(smtp_host), smtp_port = VALUES(smtp_port), smtp_secure = VALUES(smtp_secure), smtp_user = VALUES(smtp_user),
            smtp_pass = VALUES(smtp_pass), from_email = VALUES(from_email), from_name = VALUES(from_name), updated_at = NOW(), updated_by = VALUES(created_by)");
    mysqli_stmt_bind_param($st, 'sissssss', $f['host'], $f['port'], $f['secure'], $f['username'], $f['password'], $f['from_email'], $f['from_name'], $ME);
    $ok = mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
    mx_out($ok ? ['success' => true] : ['success' => false, 'error' => 'บันทึกไม่สำเร็จ'], $ok ? 200 : 500);
}

if ($action === 'test') {
    $f = mx_form($in);
    if (($e = mx_validate($f)) !== '') mx_out(['success' => false, 'error' => $e]);
    if ($f['password'] === '') { $cur = ms_get($connect); if ($cur['configured']) $f['password'] = $cur['password']; }
    if ($f['from_email'] === '') $f['from_email'] = $f['username'];
    if ($f['from_name'] === '') $f['from_name'] = 'EasyPro';
    $to = trim((string)($in['to'] ?? ''));
    if ($to !== '' && !filter_var($to, FILTER_VALIDATE_EMAIL)) mx_out(['success' => false, 'error' => 'อีเมลผู้รับทดสอบไม่ถูกต้อง']);
    $r = ms_test($f, $to);
    // ผลทดสอบล่าสุด (เฉพาะเมื่อทดสอบด้วยค่าที่บันทึกไว้ — ค่าในฟอร์มตรงกับที่บันทึก)
    $cur = ms_get($connect);
    if ($cur['configured'] && $cur['host'] === $f['host'] && (int)$cur['port'] === $f['port'] && $cur['username'] === $f['username'] && $cur['password'] === $f['password']) {
        ms_save_test_result($connect, $r['ok'], ($to !== '' ? 'ส่งทดสอบ: ' : 'เชื่อมต่อ: ') . $r['message']);
    }
    mx_out(['success' => true, 'result' => $r]);
}

mx_out(['success' => false, 'error' => 'unknown action'], 400);
