<?php require_once __DIR__ . '/config_ctrl/view_as_guard.php'; /* Super Admin ดูในมุมมองผู้ใช้ = อ่านอย่างเดียว */
// handle_repair_eval.php — ผู้แจ้งประเมินความพึงพอใจงานซ่อมที่เสร็จแล้ว (my_repairs.php / track.php)
//  POST {id | t, score 1-5, comment}   id = ใบงานที่บัญชีนี้แจ้ง (created_by) · t = โทเคนติดตามงาน (track.php ไม่ต้องล็อกอิน)
//  บันทึกลง tb_repair_evaluation (ตารางเดียวกับแบบประเมินทางอีเมล repair_evaluation.php) — ใบงานละ 1 ครั้ง
//    มีรอบที่ส่งอีเมลรอประเมินอยู่ => บันทึกในรอบนั้น (ลิงก์ในอีเมลจะขึ้นว่าประเมินแล้ว) · ไม่มี => สร้างรอบใหม่
//  ผล: repair_requests.has_feedback = 1 + Web Push ถึงช่างที่รับผิดชอบ
//  PHP 7.1+
@session_start();
error_reporting(E_ALL ^ E_NOTICE ^ E_WARNING);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
date_default_timezone_set('Asia/Bangkok');

function re_out($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
function re_fail($msg, $code = 400) { http_response_code($code); re_out(['success' => false, 'error' => $msg]); }

$me = (string)($_SESSION['sess_user_id_es'] ?? '');
$myAg = (string)($_SESSION['sess_user_agency'] ?? '');
session_write_close();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') re_fail('method');

include_once __DIR__ . '/config_ctrl/connect.php';
require_once __DIR__ . '/config_ctrl/repair_track.php';   // tk_rows / rt_rp_id / tk_eval
if (empty($connect)) re_fail('เชื่อมต่อฐานข้อมูลไม่ได้', 500);
mysqli_set_charset($connect, 'utf8mb4');

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) $in = $_POST;
$token = (string)($in['t'] ?? '');
$rpId = $token !== '' ? (int)rt_rp_id($connect, $token) : (int)($in['id'] ?? 0);
if ($rpId <= 0) re_fail('ไม่พบใบงาน', 404);

$score = (int)($in['score'] ?? 0);
if ($score < 1 || $score > 5) re_fail('กรุณาเลือกคะแนน 1-5');
$comment = trim(str_replace("\r", '', (string)($in['comment'] ?? '')));
if (mb_strlen($comment) > 1000) $comment = mb_substr($comment, 0, 1000);

$rows = tk_rows($connect, "SELECT id, ag_id, rp_format, created_by, status FROM repair_requests WHERE id = ?", 'i', [$rpId]);
$rp = $rows ? $rows[0] : null;
if (!$rp) re_fail('ไม่พบใบงาน', 404);
if ($token === '') {
    if ($me === '') re_fail('กรุณาเข้าสู่ระบบใหม่', 401);
    if ((string)$rp['ag_id'] !== $myAg || (string)$rp['created_by'] !== $me) re_fail('ไม่พบใบงาน', 404);
}
if (!in_array(strtolower((string)$rp['status']), ['completed', 'feedback'], true)) re_fail('ประเมินได้เมื่อช่างปิดงานแล้ว', 409);

$ag = (string)$rp['ag_id'];
$by = $token !== '' ? 'track' : $me;
$who = 'ผู้แจ้ง' . ($token !== '' ? ' (ลิงก์ติดตามงาน)' : ' (' . $me . ')');   // submitted_by_email: แหล่งที่ประเมิน (ทางอีเมลเก็บอีเมลผู้ประเมิน)

// ล็อกต่อใบงาน กันกดพร้อมกันหลายเครื่อง
$lockName = 're_' . $rpId;
tk_rows($connect, "SELECT GET_LOCK(?, 5) AS g", 's', [$lockName]);
$release = function () use ($connect, $lockName) { tk_rows($connect, "SELECT RELEASE_LOCK(?) AS r", 's', [$lockName]); };

$cur = tk_eval($connect, $rpId, $ag);
if ($cur === null) { $release(); re_fail('ระบบประเมินยังไม่พร้อมใช้งาน', 500); }
if ($cur['done']) { $release(); re_fail('งานนี้ประเมินแล้ว — ขอบคุณสำหรับการประเมิน', 409); }

$result = 'completed';
$last = tk_rows($connect, "SELECT id, status FROM tb_repair_evaluation WHERE rp_id = ? AND ag_id = ? ORDER BY id DESC LIMIT 1", 'is', [$rpId, $ag]);
if ($last && $last[0]['status'] !== 'completed') {
    // รอบที่รอประเมินอยู่ (ส่งอีเมลแล้ว)
    $evId = (int)$last[0]['id'];
    $st = mysqli_prepare($connect, "UPDATE tb_repair_evaluation SET status = 'completed', score = ?, result = ?, comment = ?, submitted_by_email = ?, submitted_at = NOW(), updated_by = ?
                                    WHERE id = ? AND status <> 'completed' LIMIT 1");
    mysqli_stmt_bind_param($st, 'issssi', $score, $result, $comment, $who, $by, $evId);
} else {
    $st = mysqli_prepare($connect, "INSERT INTO tb_repair_evaluation (rp_id, ag_id, round_no, status, score, result, comment, submitted_by_email, submitted_at, created_by, updated_by)
                                    SELECT ?, ?, COALESCE(MAX(round_no), 0) + 1, 'completed', ?, ?, ?, ?, NOW(), ?, ? FROM tb_repair_evaluation WHERE rp_id = ? AND ag_id = ?");
    mysqli_stmt_bind_param($st, 'isisssssis', $rpId, $ag, $score, $result, $comment, $who, $by, $by, $rpId, $ag);
}
$ok = $st && mysqli_stmt_execute($st) && mysqli_stmt_affected_rows($st) === 1;
if ($st) mysqli_stmt_close($st);
if ($ok) tk_rows($connect, "UPDATE repair_requests SET has_feedback = 1 WHERE id = ? LIMIT 1", 'i', [$rpId]);
$release();
if (!$ok) re_fail('บันทึกการประเมินไม่สำเร็จ', 500);

$ev = tk_eval($connect, $rpId, $ag);
echo json_encode(['success' => true, 'eval' => $ev], JSON_UNESCAPED_UNICODE);

// ===== Web Push ถึงช่างที่รับผิดชอบ (หลังตอบผู้แจ้งแล้ว) =====
try {
    require_once __DIR__ . '/config_ctrl/web_push.php';
    wp_finish_response();
    $techs = array_map(function ($r) { return $r['user_id']; },
        tk_rows($connect, "SELECT DISTINCT user_id FROM repair_request_responsible WHERE repair_request_id = ?", 'i', [$rpId]));
    if ($techs) {
        $short = mb_strlen($comment) > 120 ? mb_substr($comment, 0, 120) . '…' : $comment;
        wp_notify_users($connect, $techs, [
            'title' => '⭐ ผลประเมินจากผู้แจ้ง · ' . $rp['rp_format'],
            'body' => str_repeat('★', $score) . str_repeat('☆', 5 - $score) . ' ' . $ev['label'] . ($short !== '' ? "\n" . $short : ''),
            'url' => 'main.php#maintenance_info.php?id=' . $rpId, 'tag' => 'eval-' . $rpId,
        ], $me);
    }
} catch (Throwable $e) { /* แจ้งเตือนไม่สำเร็จไม่กระทบการบันทึก */ }
exit;
