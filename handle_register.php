<?php require_once __DIR__ . '/config_ctrl/view_as_guard.php'; /* Super Admin ดูในมุมมองผู้ใช้ = อ่านอย่างเดียว */
// handle_register.php — สมัครสมาชิกผ่านลิงก์เชิญของหน่วยงาน (register.php · config_ctrl/user_invite.php)
//  ไม่ต้องล็อกอิน · POST {t, fname, lname, tel, email, username, password, password2[, code]} — email บังคับ (ลืมรหัสผ่าน => OTP ทางอีเมล)
//  2 ขั้น: ไม่มี code => ตรวจข้อมูลแล้วส่ง OTP ไปที่อีเมล {otp_sent} · มี code => ตรวจ OTP แล้วจึงสร้างบัญชี (อีเมลใช้ได้จริง)
//  => ผู้ใช้งานทั่วไป (employer) ของหน่วยงานในลิงก์ ใช้ได้ทันที · รหัสผ่าน password_hash (config_ctrl/password.php)
//  กัน username ซ้ำ · จำกัดสมัครต่อ IP (INV_SIGNUP_PER_IP_HOUR ต่อชั่วโมง)
@session_start();
date_default_timezone_set('Asia/Bangkok');
error_reporting(E_ALL ^ E_NOTICE ^ E_WARNING);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

include 'config_ctrl/connect.php';
require_once __DIR__ . '/config_ctrl/user_roles.php';
require_once __DIR__ . '/config_ctrl/password.php';
require_once __DIR__ . '/config_ctrl/user_invite.php';
require_once __DIR__ . '/config_ctrl/pw_reset.php';   // OTP ยืนยันอีเมล (ตาราง user_otp · purpose signup)
require_once __DIR__ . '/config_ctrl/web_push.php';   // wp_defer: ส่งอีเมลหลังตอบกลับ

function rg_out($a, $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
function rg_fail($msg, $field = '') { rg_out(['success' => false, 'error' => $msg, 'field' => $field]); }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') rg_out(['success' => false, 'error' => 'method not allowed'], 405);
if (empty($connect)) rg_out(['success' => false, 'error' => 'เชื่อมต่อฐานข้อมูลไม่สำเร็จ ลองใหม่อีกครั้ง'], 500);
mysqli_set_charset($connect, 'utf8mb4');
session_write_close();

// ย้ายข้อมูลระดับผู้ใช้ก่อน (ครั้งแรกของ server จะเปลี่ยน employer เดิมเป็นช่าง — ต้องไม่โดนบัญชีที่เพิ่งสมัคร)
ur_migrate($connect);

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) $in = [];

$chk = inv_check($connect, (string)($in['t'] ?? ''));
if (!$chk['ok']) rg_fail($chk['error']);
$invite = $chk['invite'];
$agId = (int)$invite['ag_id'];

$ip = inv_client_ip();
if (inv_recent_signups($connect, $ip) >= INV_SIGNUP_PER_IP_HOUR) rg_fail('สมัครจากเครื่องนี้หลายครั้งเกินไป กรุณาลองใหม่ในอีก 1 ชั่วโมง');

// ---------- ตรวจข้อมูล ----------
$fname    = trim(preg_replace('/\s+/u', ' ', (string)($in['fname'] ?? '')));   // ชื่อ => tb_user.user_name
$lname    = trim(preg_replace('/\s+/u', ' ', (string)($in['lname'] ?? '')));   // นามสกุล => tb_user.user_fname
$tel      = preg_replace('/[\s\-]/', '', (string)($in['tel'] ?? ''));
$email    = strtolower(trim((string)($in['email'] ?? '')));   // ใช้รับ OTP เมื่อลืมรหัสผ่าน (config_ctrl/pw_reset.php)
$username = trim((string)($in['username'] ?? ''));
$password = trim((string)($in['password'] ?? ''));     // ตัดช่องว่างหัวท้าย เหมือนหน้าเข้าสู่ระบบ (checkmember.php)
$password2 = trim((string)($in['password2'] ?? ''));

if ($fname === '') rg_fail('กรุณากรอกชื่อ', 'fname');
if (mb_strlen($fname) > 100) rg_fail('ชื่อยาวเกินไป (ไม่เกิน 100 ตัวอักษร)', 'fname');
if ($lname === '') rg_fail('กรุณากรอกนามสกุล', 'lname');
if (mb_strlen($lname) > 100) rg_fail('นามสกุลยาวเกินไป (ไม่เกิน 100 ตัวอักษร)', 'lname');
if (!preg_match('/^0\d{8,9}$/', $tel)) rg_fail('เบอร์โทรไม่ถูกต้อง (ตัวเลข 9–10 หลัก ขึ้นต้นด้วย 0)', 'tel');
if ($email === '' || strlen($email) > 50 || !filter_var($email, FILTER_VALIDATE_EMAIL)) rg_fail('กรุณากรอกอีเมลให้ถูกต้อง (ใช้รับรหัสเมื่อลืมรหัสผ่าน · ไม่เกิน 50 ตัวอักษร)', 'email');
if (!preg_match('/^[A-Za-z0-9._-]{4,20}$/', $username)) rg_fail('ชื่อผู้ใช้ใช้ได้เฉพาะภาษาอังกฤษ ตัวเลข และ . - _ ยาว 4–20 ตัว ไม่เว้นวรรค', 'username');
if (strlen($password) < 4) rg_fail('รหัสผ่านต้องมีอย่างน้อย 4 ตัวอักษร', 'password');
if (strlen($password) > 72) rg_fail('รหัสผ่านยาวเกินไป (ไม่เกิน 72 ตัวอักษร)', 'password');
if ($password !== $password2) rg_fail('ยืนยันรหัสผ่านไม่ตรงกัน', 'password2');

// username ซ้ำ (ทั้งระบบ — user_id เป็น UNIQUE)
$st = mysqli_prepare($connect, "SELECT 1 FROM tb_user WHERE user_id = ? LIMIT 1");
mysqli_stmt_bind_param($st, 's', $username);
mysqli_stmt_execute($st);
mysqli_stmt_store_result($st);
$dup = mysqli_stmt_num_rows($st) > 0;
mysqli_stmt_close($st);
if ($dup) rg_fail('ชื่อผู้ใช้นี้มีคนใช้แล้ว กรุณาเลือกชื่ออื่น', 'username');

// ---------- ยืนยันอีเมลด้วย OTP (ต้องผ่านก่อนสร้างบัญชี — รู้ว่าอีเมลใช้ได้จริง ไว้รับรหัสเมื่อลืมรหัสผ่าน) ----------
pr_ensure($connect);
$code = preg_replace('/\D/', '', (string)($in['code'] ?? ''));
if ($code === '') {
    // ขั้นแรก: ข้อมูลครบแล้ว => ส่งรหัสไปที่อีเมล
    $cfg = pr_mail_cfg($connect);
    if (!$cfg) rg_fail('ระบบยังส่งอีเมลยืนยันไม่ได้ — กรุณาติดต่อผู้ดูแลระบบของหน่วยงาน');
    $iss = pr_otp_issue($connect, 'signup', $email, $ip);
    if (!$iss['ok']) rg_out(['success' => false, 'error' => $iss['error'], 'field' => '', 'wait' => $iss['wait'] ?? 0, 'ref' => $iss['ref'] ?? '']);
    $otp = $iss['code']; $ref = $iss['ref']; $exp = $iss['expires'];
    $agName = (string)$chk['agency']['name'];
    wp_defer($connect, function ($db) use ($cfg, $email, $otp, $ref, $exp, $agName, $agId) {
        pr_send($db, $cfg, $email, '[EasyPro] รหัส OTP สำหรับยืนยันอีเมลสมัครสมาชิก (Ref: ' . $ref . ')', pr_mail_signup($otp, $ref, $exp, $agName), $agId, 'signup_otp');
    });
    rg_out(['success' => true, 'otp_sent' => true, 'email' => $email, 'cooldown' => PR_COOLDOWN_SEC, 'expires_min' => PR_OTP_MIN, 'ref' => $ref]);
}
if (strlen($code) !== 6) rg_fail('กรุณากรอกรหัส OTP 6 หลัก', 'code');
$v = pr_otp_check($connect, 'signup', $email, $code);
if (!$v['ok']) rg_out(['success' => false, 'error' => $v['error'], 'field' => 'code', 'expired' => !empty($v['expired'])]);
$otpId = (int)$v['id'];

// ---------- บันทึก ----------
$hash = pw_hash($password);
$agStr = (string)$agId;
$level = 'employer';     // ผู้ใช้งานทั่วไป => main2.php
$inviteId = (int)$invite['id'];

mysqli_begin_transaction($connect);
$st = mysqli_prepare($connect, "INSERT INTO tb_user
    (user_id, user_password, user_name, user_fname, user_department, user_level, user_position, user_agency, user_tel, user_email, user_status_login, user_open)
    VALUES (?, ?, ?, ?, '', ?, '', ?, ?, ?, 1, 0)");
mysqli_stmt_bind_param($st, 'ssssssss', $username, $hash, $fname, $lname, $level, $agStr, $tel, $email);
$ok = mysqli_stmt_execute($st);
$errno = mysqli_stmt_errno($st);
mysqli_stmt_close($st);
if (!$ok) {
    mysqli_rollback($connect);
    if ($errno === 1062) rg_fail('ชื่อผู้ใช้นี้มีคนใช้แล้ว กรุณาเลือกชื่ออื่น', 'username');
    rg_out(['success' => false, 'error' => 'สมัครสมาชิกไม่สำเร็จ กรุณาลองใหม่อีกครั้ง'], 500);
}
$st = mysqli_prepare($connect, "INSERT INTO agency_invite_signups (invite_id, user_id, ip, created_at, created_by) VALUES (?, ?, ?, NOW(), ?)");
mysqli_stmt_bind_param($st, 'isss', $inviteId, $username, $ip, $username);
$ok = mysqli_stmt_execute($st);
mysqli_stmt_close($st);
$ok = $ok && mysqli_query($connect, "UPDATE agency_invites SET use_count = use_count + 1 WHERE id = " . $inviteId);
if (!$ok) {
    mysqli_rollback($connect);
    rg_out(['success' => false, 'error' => 'สมัครสมาชิกไม่สำเร็จ กรุณาลองใหม่อีกครั้ง'], 500);
}
pr_exec($connect, "UPDATE user_otp SET verified_at = NOW(), used_at = NOW(), used_user = ?, updated_at = NOW(), updated_by = ? WHERE id = ?", 'ssi', [$username, $username, $otpId]);
mysqli_commit($connect);

rg_out(['success' => true, 'username' => $username, 'agency' => $chk['agency']['name']]);
