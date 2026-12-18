<?php require_once __DIR__ . '/config_ctrl/view_as_guard.php'; /* Super Admin ดูในมุมมองผู้ใช้ = อ่านอย่างเดียว */
// handle_invite.php — ลิงก์เชิญสมัครสมาชิกของหน่วยงาน (settings_user.php · config_ctrl/user_invite.php)
//  สิทธิ์: Admin / Super Admin · เฉพาะหน่วยงานที่เลือกอยู่ใน session
//  GET  ?action=list                       ลิงก์ทั้งหมดของหน่วยงาน (ใช้ได้ / หมดอายุ / ยกเลิก) + จำนวนคนที่สมัคร
//  POST ?action=create  {days, note}       days = 0 (ไม่หมดอายุ) / 7 / 30 / 90 ...
//  POST ?action=revoke  {id}
@session_start();
date_default_timezone_set('Asia/Bangkok');
error_reporting(E_ALL ^ E_NOTICE ^ E_WARNING);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

include 'config_ctrl/connect.php';
require_once __DIR__ . '/config_ctrl/remember_login.php';
require_once __DIR__ . '/config_ctrl/user_roles.php';
require_once __DIR__ . '/config_ctrl/user_invite.php';

function iv_out($a, $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }

if (empty($connect)) iv_out(['success' => false, 'error' => 'เชื่อมต่อฐานข้อมูลไม่สำเร็จ'], 500);
mysqli_set_charset($connect, 'utf8mb4');
if ((empty($_SESSION['sess_user_id_es']) || empty($_SESSION['sess_user_level_es'])) && !empty($_COOKIE[RM_COOKIE])) rm_restore($connect);
if (empty($_SESSION['sess_user_id_es'])) iv_out(['success' => false, 'error' => 'กรุณาเข้าสู่ระบบใหม่'], 401);
ur_sync_level($connect);
if (!empty($_SESSION['is_qr_user']) || !in_array((string)($_SESSION['sess_user_level_es'] ?? ''), ['admin', 'super_admin'], true)) {
    iv_out(['success' => false, 'error' => 'เฉพาะผู้ดูแลระบบ (Admin / Super Admin)'], 403);
}
$ME = (string)$_SESSION['sess_user_id_es'];
$AG = (int)($_SESSION['sess_user_agency'] ?? 0);
session_write_close();
if ($AG <= 0) iv_out(['success' => false, 'error' => 'กรุณาเลือกหน่วยงานก่อน'], 400);

inv_ensure($connect);
$action = (string)($_GET['action'] ?? '');
$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) $in = [];

if ($action === 'list') {
    $st = mysqli_prepare($connect, "SELECT i.id, i.token, i.note, i.expires_at, i.revoked_at, i.use_count, i.created_at, i.created_by,
            u.user_name AS created_name
        FROM agency_invites i LEFT JOIN tb_user u ON u.user_id = i.created_by
        WHERE i.ag_id = ? ORDER BY i.id DESC LIMIT 50");
    mysqli_stmt_bind_param($st, 'i', $AG);
    mysqli_stmt_execute($st);
    $res = mysqli_stmt_get_result($st);
    $rows = [];
    while ($res && ($r = mysqli_fetch_assoc($res))) {
        $state = !empty($r['revoked_at']) ? 'revoked' : ((!empty($r['expires_at']) && strtotime($r['expires_at']) < time()) ? 'expired' : 'active');
        $rows[] = [
            'id' => (int)$r['id'], 'note' => $r['note'], 'state' => $state, 'uses' => (int)$r['use_count'],
            'expires_at' => $r['expires_at'], 'created_at' => $r['created_at'], 'created_by' => $r['created_name'] ?: $r['created_by'],
            'url' => $state === 'active' ? inv_register_url($r['token']) : '',
        ];
    }
    mysqli_stmt_close($st);
    iv_out(['success' => true, 'data' => $rows, 'ready' => inv_agency_ready($connect, $AG)]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') iv_out(['success' => false, 'error' => 'method not allowed'], 405);

if ($action === 'create') {
    $days = (int)($in['days'] ?? 0);
    if ($days < 0 || $days > 365) iv_out(['success' => false, 'error' => 'จำนวนวันไม่ถูกต้อง']);
    $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 100);
    $token = inv_new_token();
    $exp = $days > 0 ? date('Y-m-d 23:59:59', strtotime('+' . $days . ' days')) : null;
    $st = mysqli_prepare($connect, "INSERT INTO agency_invites (ag_id, token, note, expires_at, created_at, created_by) VALUES (?, ?, ?, ?, NOW(), ?)");
    mysqli_stmt_bind_param($st, 'issss', $AG, $token, $note, $exp, $ME);
    $ok = mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
    if (!$ok) iv_out(['success' => false, 'error' => 'สร้างลิงก์ไม่สำเร็จ'], 500);
    iv_out(['success' => true, 'url' => inv_register_url($token), 'ready' => inv_agency_ready($connect, $AG)]);
}

if ($action === 'revoke') {
    $id = (int)($in['id'] ?? 0);
    $st = mysqli_prepare($connect, "UPDATE agency_invites SET revoked_at = NOW(), updated_at = NOW(), updated_by = ? WHERE id = ? AND ag_id = ? AND revoked_at IS NULL");
    mysqli_stmt_bind_param($st, 'sii', $ME, $id, $AG);
    mysqli_stmt_execute($st);
    $n = mysqli_stmt_affected_rows($st);
    mysqli_stmt_close($st);
    iv_out($n > 0 ? ['success' => true] : ['success' => false, 'error' => 'ไม่พบลิงก์ หรือยกเลิกไปแล้ว']);
}

iv_out(['success' => false, 'error' => 'unknown action'], 400);
