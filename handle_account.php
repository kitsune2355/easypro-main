<?php require_once __DIR__ . '/config_ctrl/view_as_guard.php'; /* Super Admin ดูในมุมมองผู้ใช้ = อ่านอย่างเดียว */
// รหัสผ่านผู้ใช้ (ตรวจ session ทุกครั้ง)
//  POST ?action=change_my_password  {current, password}  เปลี่ยนรหัสผ่านของตัวเอง (ต้องกรอกรหัสผ่านเดิม)
//  POST ?action=get_me                                    ชื่อผู้ใช้ + อีเมลของตัวเอง
//  POST ?action=set_my_email        {email, current}      ตั้ง/แก้อีเมลของตัวเอง (ใช้รับ OTP ลืมรหัสผ่าน) — ต้องกรอกรหัสผ่านปัจจุบัน · บัญชี QR แก้ไม่ได้
//  POST ?action=reset_password      {id}                คืนค่ารหัสผ่านเป็นค่าตั้งต้น 4123 — admin / super_admin
//       admin คืนค่าได้เฉพาะผู้ใช้ในหน่วยงานเดียวกันและไม่ใช่ super_admin
//  รหัสผ่าน: config_ctrl/password.php (password_hash · ตรวจแบบเดิม md5 x3 ได้)
@session_start();
date_default_timezone_set('Asia/Bangkok');
header('Content-Type: application/json; charset=utf-8');
include 'config_ctrl/connect.php';
mysqli_set_charset($connect, 'utf8mb4');

define('ACC_DEFAULT_PASSWORD', '4123');

function acc_out($a, $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
require_once __DIR__ . '/config_ctrl/password.php';
function acc_hash($p) { return pw_hash($p); }

$me    = (string)($_SESSION['sess_user_id_es'] ?? '');
$level = (string)($_SESSION['sess_user_level_es'] ?? '');
$myAg  = (string)($_SESSION['sess_user_agency'] ?? '');
if ($me === '') acc_out(['success' => false, 'error' => 'กรุณาเข้าสู่ระบบใหม่'], 401);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') acc_out(['success' => false, 'error' => 'method not allowed'], 405);

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) $input = [];
$action = $_GET['action'] ?? '';

// ---------- อีเมลของตัวเอง (ใช้รับ OTP เมื่อลืมรหัสผ่าน — forgot_password.php) ----------
if ($action === 'get_me') {
    $st = $connect->prepare("SELECT user_id, user_email FROM tb_user WHERE user_id = ? LIMIT 1");
    $st->bind_param('s', $me);
    $st->execute();
    $u = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$u) acc_out(['success' => false, 'error' => 'ไม่พบผู้ใช้งาน'], 404);
    acc_out(['success' => true, 'user_id' => $u['user_id'], 'email' => trim((string)$u['user_email']), 'qr' => !empty($_SESSION['is_qr_user'])]);
}
if ($action === 'set_my_email') {
    if (!empty($_SESSION['is_qr_user'])) acc_out(['success' => false, 'error' => 'บัญชีที่เข้าด้วย QR Code แก้ไขอีเมลไม่ได้'], 403);
    $email   = strtolower(trim((string)($input['email'] ?? '')));
    $current = (string)($input['current'] ?? '');
    if ($email !== '' && (strlen($email) > 50 || !filter_var($email, FILTER_VALIDATE_EMAIL))) acc_out(['success' => false, 'error' => 'รูปแบบอีเมลไม่ถูกต้อง (ไม่เกิน 50 ตัวอักษร)', 'field' => 'email']);
    if ($current === '') acc_out(['success' => false, 'error' => 'กรุณากรอกรหัสผ่านปัจจุบันเพื่อยืนยัน', 'field' => 'current']);

    $st = $connect->prepare("SELECT id, user_password FROM tb_user WHERE user_id = ? LIMIT 1");
    $st->bind_param('s', $me);
    $st->execute();
    $u = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$u) acc_out(['success' => false, 'error' => 'ไม่พบผู้ใช้งาน'], 404);
    if (!pw_verify($current, $u['user_password'])) acc_out(['success' => false, 'error' => 'รหัสผ่านปัจจุบันไม่ถูกต้อง', 'field' => 'current']);
    $id = (int)$u['id'];
    $st = $connect->prepare("UPDATE tb_user SET user_email = ? WHERE id = ?");
    $st->bind_param('si', $email, $id);
    $ok = $st->execute();
    $st->close();
    if (!$ok) acc_out(['success' => false, 'error' => 'บันทึกไม่สำเร็จ'], 500);
    acc_out(['success' => true, 'email' => $email]);
}

if ($action === 'change_my_password') {
    $current = (string)($input['current'] ?? '');
    $new     = trim((string)($input['password'] ?? ''));
    if ($current === '' || $new === '') acc_out(['success' => false, 'error' => 'กรุณากรอกข้อมูลให้ครบ']);
    if (mb_strlen($new) < 4) acc_out(['success' => false, 'error' => 'รหัสผ่านใหม่ต้องมีอย่างน้อย 4 ตัวอักษร']);
    if ($new === $current) acc_out(['success' => false, 'error' => 'รหัสผ่านใหม่ต้องไม่ซ้ำกับรหัสผ่านเดิม']);

    $st = $connect->prepare("SELECT id, user_password FROM tb_user WHERE user_id = ? LIMIT 1");
    $st->bind_param('s', $me);
    $st->execute();
    $u = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$u) acc_out(['success' => false, 'error' => 'ไม่พบผู้ใช้งาน'], 404);
    if (!pw_verify($current, $u['user_password'])) acc_out(['success' => false, 'error' => 'รหัสผ่านเดิมไม่ถูกต้อง']);

    $hash = acc_hash($new);
    $id = (int)$u['id'];
    $st = $connect->prepare("UPDATE tb_user SET user_password = ? WHERE id = ?");
    $st->bind_param('si', $hash, $id);
    $ok = $st->execute();
    $st->close();
    if (!$ok) acc_out(['success' => false, 'error' => 'บันทึกไม่สำเร็จ'], 500);
    $_SESSION['sess_user_password_es'] = $hash;
    acc_out(['success' => true, 'message' => 'เปลี่ยนรหัสผ่านเรียบร้อยแล้ว']);
}

if ($action === 'reset_password') {
    if (!in_array($level, ['admin', 'super_admin'], true)) acc_out(['success' => false, 'error' => 'เฉพาะผู้ดูแลระบบ'], 403);
    $id = (int)($input['id'] ?? 0);
    if ($id <= 0) acc_out(['success' => false, 'error' => 'ไม่ระบุผู้ใช้']);

    $st = $connect->prepare("SELECT id, user_id, user_level, user_agency FROM tb_user WHERE id = ? LIMIT 1");
    $st->bind_param('i', $id);
    $st->execute();
    $u = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$u) acc_out(['success' => false, 'error' => 'ไม่พบผู้ใช้งาน'], 404);
    if ($level !== 'super_admin') {
        if ((string)$u['user_agency'] !== $myAg) acc_out(['success' => false, 'error' => 'คืนค่าได้เฉพาะผู้ใช้ในหน่วยงานของคุณ'], 403);
        if ($u['user_level'] === 'super_admin') acc_out(['success' => false, 'error' => 'ไม่มีสิทธิ์คืนค่ารหัสผ่านของ Super Admin'], 403);
    }

    $hash = acc_hash(ACC_DEFAULT_PASSWORD);
    $st = $connect->prepare("UPDATE tb_user SET user_password = ? WHERE id = ?");
    $st->bind_param('si', $hash, $id);
    $ok = $st->execute();
    $st->close();
    if (!$ok) acc_out(['success' => false, 'error' => 'บันทึกไม่สำเร็จ'], 500);
    acc_out(['success' => true, 'message' => 'คืนค่ารหัสผ่านของ ' . $u['user_id'] . ' เป็น ' . ACC_DEFAULT_PASSWORD . ' แล้ว']);
}

acc_out(['success' => false, 'error' => 'unknown action'], 400);
