<?php
// handle_pw_reset.php — ลืมรหัสผ่าน (forgot_password.php) · ไม่ต้องล็อกอิน · config_ctrl/pw_reset.php
//  POST ?action=request {email}                          ส่ง OTP ทางอีเมล (ตอบเหมือนกันไม่ว่าอีเมลจะมีบัญชีหรือไม่)
//  POST ?action=verify  {email, code}                    ตรวจ OTP => {token, accounts:[{u, name, ag}]}
//  POST ?action=reset   {token, user_id, password, password2}  ตั้งรหัสผ่านใหม่ (token ใช้ได้ครั้งเดียว)
@session_start();
date_default_timezone_set('Asia/Bangkok');
error_reporting(E_ALL ^ E_NOTICE ^ E_WARNING ^ E_DEPRECATED);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

include 'config_ctrl/connect.php';
require_once __DIR__ . '/config_ctrl/password.php';
require_once __DIR__ . '/config_ctrl/pw_reset.php';
require_once __DIR__ . '/config_ctrl/web_push.php';   // wp_defer: ส่งอีเมลหลังตอบกลับแล้ว

function pr_out($a, $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
function pr_fail($msg, $field = '', $extra = []) { pr_out(array_merge(['success' => false, 'error' => $msg, 'field' => $field], $extra)); }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') pr_out(['success' => false, 'error' => 'method not allowed'], 405);
if (empty($connect)) pr_out(['success' => false, 'error' => 'เชื่อมต่อฐานข้อมูลไม่สำเร็จ ลองใหม่อีกครั้ง'], 500);
mysqli_set_charset($connect, 'utf8mb4');
session_write_close();
pr_ensure($connect);

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) $in = [];
$action = (string)($_GET['action'] ?? '');
$ip = pr_ip();

// ---------- 1) ขอรหัส OTP ----------
if ($action === 'request') {
    $email = pr_norm_email($in['email'] ?? '');
    if ($email === '') pr_fail('รูปแบบอีเมลไม่ถูกต้อง', 'email');
    $cfg = pr_mail_cfg($connect);
    if (!$cfg) pr_fail('ระบบยังไม่ได้ตั้งค่าการส่งอีเมล — กรุณาติดต่อผู้ดูแลระบบของหน่วยงานเพื่อรีเซ็ตรหัสผ่าน');

    // บันทึกคำขอทุกครั้ง (มีบัญชีหรือไม่ก็ตาม — นับจำกัดจำนวนได้เท่ากัน)
    $iss = pr_otp_issue($connect, 'reset', $email, $ip);
    if (!$iss['ok']) pr_fail($iss['error'], '', isset($iss['wait']) ? ['wait' => $iss['wait'], 'ref' => $iss['ref']] : []);
    $code = $iss['code']; $ref = $iss['ref']; $exp = $iss['expires'];

    wp_defer($connect, function ($db) use ($email, $code, $ref, $exp, $cfg) {
        $acc = pr_accounts($db, $email);
        if (!$acc) return;   // ไม่มีบัญชี => ไม่ส่ง (ผู้ขอเห็นข้อความเดียวกัน)
        pr_send($db, $cfg, $email, '[EasyPro] รหัส OTP สำหรับตั้งรหัสผ่านใหม่ (Ref: ' . $ref . ')', pr_mail_otp($code, $ref, $exp, $acc), (int)$acc[0]['user_agency'], 'pw_otp');
    });
    pr_out(['success' => true, 'expires_min' => PR_OTP_MIN, 'cooldown' => PR_COOLDOWN_SEC, 'ref' => $ref]);
}

// ---------- 2) ยืนยัน OTP ----------
if ($action === 'verify') {
    $email = pr_norm_email($in['email'] ?? '');
    $code = preg_replace('/\D/', '', (string)($in['code'] ?? ''));
    if ($email === '') pr_fail('รูปแบบอีเมลไม่ถูกต้อง', 'email');
    if (strlen($code) !== 6) pr_fail('กรุณากรอกรหัส OTP 6 หลัก', 'code');

    $chk = pr_otp_check($connect, 'reset', $email, $code);
    if (!$chk['ok']) pr_fail($chk['error'], 'code', !empty($chk['expired']) ? ['expired' => true] : []);
    $id = (int)$chk['id'];
    $acc = pr_accounts($connect, $email);
    if (!$acc) pr_fail('รหัส OTP หมดอายุแล้ว กรุณากด ส่งรหัสอีกครั้ง', 'code', ['expired' => true]);

    $token = bin2hex(random_bytes(32));
    pr_exec($connect, "UPDATE user_otp SET verified_at = NOW(), reset_hash = ?, reset_expires = NOW() + INTERVAL " . PR_TOKEN_MIN . " MINUTE,
        updated_at = NOW(), updated_by = 'verify' WHERE id = ?", 'si', [hash('sha256', $token), $id]);
    $list = [];
    foreach ($acc as $a) {
        $list[] = ['u' => $a['user_id'], 'name' => trim($a['user_name'] . ' ' . $a['user_fname']), 'ag' => (string)$a['ag_name']];
    }
    pr_out(['success' => true, 'token' => $token, 'accounts' => $list, 'minutes' => PR_TOKEN_MIN]);
}

// ---------- 3) ตั้งรหัสผ่านใหม่ ----------
if ($action === 'reset') {
    $token = (string)($in['token'] ?? '');
    $uid = trim((string)($in['user_id'] ?? ''));
    $pw = trim((string)($in['password'] ?? ''));       // ตัดช่องว่างหัวท้าย เหมือนหน้าเข้าสู่ระบบ
    $pw2 = trim((string)($in['password2'] ?? ''));
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) pr_fail('ลิงก์ตั้งรหัสผ่านหมดอายุ กรุณาเริ่มใหม่', '', ['restart' => true]);

    $r = pr_rows($connect, "SELECT id, email FROM user_otp WHERE reset_hash = ? AND used_at IS NULL AND reset_expires > NOW() LIMIT 1",
        's', [hash('sha256', $token)]);
    if (!$r) pr_fail('หมดเวลาตั้งรหัสผ่าน (' . PR_TOKEN_MIN . ' นาที) กรุณาเริ่มใหม่', '', ['restart' => true]);
    $otpId = (int)$r[0]['id'];
    $email = (string)$r[0]['email'];

    $acc = null;
    foreach (pr_accounts($connect, $email) as $a) if ($a['user_id'] === $uid) $acc = $a;
    if (!$acc) pr_fail('กรุณาเลือกบัญชี', 'user_id');
    if (strlen($pw) < PR_PW_MIN) pr_fail('รหัสผ่านต้องมีอย่างน้อย ' . PR_PW_MIN . ' ตัวอักษร', 'password');
    if (strlen($pw) > 72) pr_fail('รหัสผ่านยาวเกินไป (ไม่เกิน 72 ตัวอักษร)', 'password');
    if ($pw !== $pw2) pr_fail('ยืนยันรหัสผ่านไม่ตรงกัน', 'password2');

    // ใช้ token ก่อน (กันกดซ้ำพร้อมกัน) แล้วจึงบันทึกรหัสผ่าน
    $st = mysqli_prepare($connect, "UPDATE user_otp SET used_at = NOW(), used_user = ?, updated_at = NOW(), updated_by = ? WHERE id = ? AND used_at IS NULL");
    mysqli_stmt_bind_param($st, 'ssi', $uid, $uid, $otpId);
    mysqli_stmt_execute($st);
    $claimed = mysqli_stmt_affected_rows($st) === 1;
    mysqli_stmt_close($st);
    if (!$claimed) pr_fail('ตั้งรหัสผ่านไปแล้ว กรุณาเข้าสู่ระบบด้วยรหัสใหม่', '', ['restart' => true]);

    $hash = pw_hash($pw);
    $id = (int)$acc['id'];
    if (!pr_exec($connect, "UPDATE tb_user SET user_password = ? WHERE id = ?", 'si', [$hash, $id])) {
        pr_out(['success' => false, 'error' => 'บันทึกไม่สำเร็จ กรุณาลองใหม่อีกครั้ง', 'restart' => true], 500);
    }
    // อุปกรณ์ที่จำการเข้าสู่ระบบไว้ ใช้ต่อไม่ได้เอง (remember_login.php เทียบรหัสผ่านใน token) — ลบทิ้งด้วยเลย
    try { pr_exec($connect, "DELETE FROM tb_login_token WHERE user_id = ?", 's', [$uid]); } catch (Exception $e) { /* ยังไม่มีตาราง */ }

    $cfg = pr_mail_cfg($connect);
    if ($cfg) {
        $when = pr_thnow();
        $agId = (int)$acc['user_agency'];
        wp_defer($connect, function ($db) use ($cfg, $email, $uid, $when, $agId) {
            pr_send($db, $cfg, $email, '[EasyPro] แจ้งการเปลี่ยนรหัสผ่าน', pr_mail_changed($uid, $when), $agId, 'pw_changed');
        });
    }
    pr_out(['success' => true, 'user_id' => $uid]);
}

pr_out(['success' => false, 'error' => 'unknown action'], 400);
