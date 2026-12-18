<?php require_once __DIR__ . '/config_ctrl/view_as_guard.php'; /* Super Admin ดูในมุมมองผู้ใช้ = อ่านอย่างเดียว */
// handle_repair_remind.php — ผู้แจ้งกด "เตือนช่าง" ตอนงานถูกพักไว้ (my_repairs.php / track.php)
//  POST {id | t}   id = ใบงานที่บัญชีนี้แจ้ง (created_by) · t = โทเคนติดตามงาน (track.php ไม่ต้องล็อกอิน)
//  เงื่อนไข: งานยังพักอยู่ + เตือนครั้งก่อนเกิน RR_COOLDOWN_HOURS ชม. (config_ctrl/repair_remind.php)
//  ผล: บันทึก repair_reminders + แจ้งเตือนกระดิ่ง (notifications type 'repair_remind') + Web Push ถึงช่างที่รับผิดชอบ
//  PHP 7.1+
@session_start();
error_reporting(E_ALL ^ E_NOTICE ^ E_WARNING);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
date_default_timezone_set('Asia/Bangkok');

function rr_out($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
function rr_fail($msg, $code = 400) { http_response_code($code); rr_out(['success' => false, 'error' => $msg]); }

$me = (string)($_SESSION['sess_user_id_es'] ?? '');
$myAg = (string)($_SESSION['sess_user_agency'] ?? '');
session_write_close();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') rr_fail('method');

include_once __DIR__ . '/config_ctrl/connect.php';
require_once __DIR__ . '/config_ctrl/repair_track.php';   // tk_rows / rt_rp_id / repair_hold.php / repair_remind.php
if (empty($connect)) rr_fail('เชื่อมต่อฐานข้อมูลไม่ได้', 500);
mysqli_set_charset($connect, 'utf8mb4');

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) $in = $_POST;
$token = (string)($in['t'] ?? '');
$rpId = $token !== '' ? (int)rt_rp_id($connect, $token) : (int)($in['id'] ?? 0);
if ($rpId <= 0) rr_fail('ไม่พบใบงาน', 404);

$rows = tk_rows($connect, "SELECT id, ag_id, rp_format, name, created_by, status, problem_detail FROM repair_requests WHERE id = ?", 'i', [$rpId]);
$rp = $rows ? $rows[0] : null;
if (!$rp) rr_fail('ไม่พบใบงาน', 404);
if ($token === '') {
    if ($me === '') rr_fail('กรุณาเข้าสู่ระบบใหม่', 401);
    if ((string)$rp['ag_id'] !== $myAg || (string)$rp['created_by'] !== $me) rr_fail('ไม่พบใบงาน', 404);
}

// ต้องกำลังพักงานอยู่ (งานปิด/ยกเลิกแล้ว รอบพักถูกปิดไปด้วย — rh_end_active)
rh_ensure($connect);
$st0 = strtolower((string)$rp['status']);
$hold = tk_rows($connect, "SELECT id, reason FROM repair_holds WHERE rp_id = ? AND ended_at IS NULL ORDER BY id DESC LIMIT 1", 'i', [$rpId]);
if (!$hold || in_array($st0, ['completed', 'feedback', 'cancel', 'canceled'], true)) rr_fail('งานนี้ไม่ได้พักอยู่แล้ว — ช่างกลับมาดำเนินการแล้ว', 409);
$hold = $hold[0];

// ล็อกต่อใบงาน กันกดพร้อมกันหลายเครื่องจนผ่านช่วงรอ
$lockName = 'rr_' . $rpId;
$lk = tk_rows($connect, "SELECT GET_LOCK(?, 5) AS g", 's', [$lockName]);
$state = rr_state($connect, $rpId, $hold['id']);
if (!$state['can']) {
    tk_rows($connect, "SELECT RELEASE_LOCK(?) AS r", 's', [$lockName]);
    rr_fail('เตือนช่างไปแล้ว — เตือนได้อีกครั้ง ' . tk_thdate($state['next']), 429);
}
$ag = (string)$rp['ag_id'];
$st = mysqli_prepare($connect, "INSERT INTO repair_reminders (rp_id, hold_id, ag_id, created_by, created_at) VALUES (?, ?, ?, ?, NOW())");
$holdId = (int)$hold['id'];
$by = $token !== '' ? 'track' : $me;
mysqli_stmt_bind_param($st, 'iiss', $rpId, $holdId, $ag, $by);
$ok = mysqli_stmt_execute($st);
mysqli_stmt_close($st);
tk_rows($connect, "SELECT RELEASE_LOCK(?) AS r", 's', [$lockName]);
if (!$ok) rr_fail('ส่งการเตือนไม่สำเร็จ', 500);

$n = $state['count'] + 1;
$reasons = rh_reasons();
$reason = isset($reasons[$hold['reason']]) ? $reasons[$hold['reason']] : (string)$hold['reason'];
$text = $rp['rp_format'] . ': ผู้แจ้งขอให้ติดตามงานที่พักไว้ (' . $reason . ')' . ($n > 1 ? ' · เตือนครั้งที่ ' . $n : '');

// กระดิ่งของเจ้าหน้าที่ (notification_api.php แสดง type repair_remind)
$st = mysqli_prepare($connect, "INSERT INTO notifications (type, related_id, rp_format, created_at) VALUES ('repair_remind', ?, ?, NOW())");
if ($st) { mysqli_stmt_bind_param($st, 'is', $rpId, $text); mysqli_stmt_execute($st); mysqli_stmt_close($st); }

$after = rr_state($connect, $rpId, $holdId);
echo json_encode(['success' => true, 'remind' => [
    'can' => $after['can'], 'count' => $after['count'], 'last' => $after['last'] ? tk_thdate($after['last']) : '',
    'next' => $after['next'] ? tk_thdate($after['next']) : '', 'hours' => RR_COOLDOWN_HOURS,
]], JSON_UNESCAPED_UNICODE);

// ===== Web Push ถึงช่างที่รับผิดชอบ (ยังไม่มอบหมาย => เจ้าหน้าที่ทุกคนของหน่วยงาน) — หลังตอบผู้แจ้งแล้ว =====
try {
    require_once __DIR__ . '/config_ctrl/web_push.php';
    wp_finish_response();
    $techs = array_map(function ($r) { return $r['user_id']; },
        tk_rows($connect, "SELECT DISTINCT user_id FROM repair_request_responsible WHERE repair_request_id = ?", 'i', [$rpId]));
    $prob = trim((string)$rp['problem_detail']);
    $msg = ['title' => '🔔 ผู้แจ้งเตือนงานที่พักไว้ · ' . $rp['rp_format'],
        'body' => 'พักงาน: ' . $reason . ($n > 1 ? ' · เตือนครั้งที่ ' . $n : '') . ($prob !== '' ? "\n" . (mb_strlen($prob) > 100 ? mb_substr($prob, 0, 100) . '…' : $prob) : ''),
        'url' => 'main.php#maintenance_info.php?id=' . $rpId, 'tag' => 'remind-' . $rpId];
    if ($techs) wp_notify_users($connect, $techs, $msg, $me);
    else wp_notify_agency_staff($connect, $ag, $msg, $me);
} catch (Throwable $e) { /* แจ้งเตือนไม่สำเร็จไม่กระทบการบันทึก */ }
exit;
