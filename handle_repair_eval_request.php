<?php require_once __DIR__ . '/config_ctrl/view_as_guard.php'; /* Super Admin ดูในมุมมองผู้ใช้ = อ่านอย่างเดียว */
// handle_repair_eval_request.php — ช่างกด "ขอให้ผู้แจ้งประเมิน" งานที่ซ่อมเสร็จแล้วแต่ยังไม่ได้ประเมิน (maintenance_info.php เมนู ⋯ / กล่องแชท)
//  GET  ?id=        สถานะ: {waiting, allowed, state:{count, max, can, last, next, full, log:[{at, by}]}}
//  GET  ?action=bulk   สรุปงานรอประเมินทั้งหมด (ส่งได้กี่งาน / ข้ามเพราะอะไร) · POST {action:'bulk'} ทวงทั้งหมด (แจ้งเตือนรวมต่อเครื่องผู้แจ้ง)
//  POST {id}        ทวง 1 ครั้ง: บันทึก repair_eval_requests + ข้อความในแชทของงาน (มีปุ่มประเมินฝั่งผู้แจ้ง) + Web Push ถึงผู้แจ้ง (ลิงก์ track.php#eval)
//  สิทธิ์: เจ้าหน้าที่ของหน่วยงานเดียวกัน — ช่างผู้รับผิดชอบ/ผู้รับงาน · หัวหน้าช่าง · ผู้ดูแลระบบ
//  เงื่อนไข: งานซ่อมเสร็จ + ผู้แจ้งยังไม่ประเมิน · วันละ 1 ครั้ง · สูงสุด ER_MAX ครั้งต่อใบงาน (config_ctrl/repair_eval_request.php)
//  PHP 7.1+
@session_start();
error_reporting(E_ALL ^ E_NOTICE ^ E_WARNING);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
date_default_timezone_set('Asia/Bangkok');

function er_out($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
function er_fail($msg, $code = 400) { http_response_code($code); er_out(['success' => false, 'error' => $msg]); }

$me = (string)($_SESSION['sess_user_id_es'] ?? '');
$myAg = (string)($_SESSION['sess_user_agency'] ?? '');
$myLevel = (string)($_SESSION['sess_user_level_es'] ?? '');
$isQr = !empty($_SESSION['is_qr_user']) || $myLevel === 'employer';
session_write_close();

if ($me === '') er_fail('กรุณาเข้าสู่ระบบใหม่', 401);
if ($isQr) er_fail('ไม่มีสิทธิ์', 403);

include_once __DIR__ . '/config_ctrl/connect.php';
require_once __DIR__ . '/config_ctrl/repair_track.php';        // tk_rows / tk_eval / tk_thdate / rt_token_for
require_once __DIR__ . '/config_ctrl/repair_chat.php';         // rc_ensure / rc_mark_read
require_once __DIR__ . '/config_ctrl/repair_eval_request.php'; // er_state / er_waiting
if (empty($connect)) er_fail('เชื่อมต่อฐานข้อมูลไม่ได้', 500);
mysqli_set_charset($connect, 'utf8mb4');

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) $in = $_POST;
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$action = (string)($isPost ? ($in['action'] ?? '') : ($_GET['action'] ?? ''));

// ชื่อคนทวง (แสดงในแชท / แจ้งเตือน)
function er_my_name($connect, $me) {
    $u = tk_rows($connect, "SELECT user_name, user_fname FROM tb_user WHERE user_id = ? LIMIT 1", 's', [$me]);
    $name = $u ? trim($u[0]['user_name'] . ' ' . $u[0]['user_fname']) : '';
    return mb_substr($name !== '' ? $name : $me, 0, 100);
}

// ===== ทวงทั้งหมด (ตัวกรอง รอประเมิน) — GET ?action=bulk = สรุปก่อนส่ง · POST {action:'bulk'} = ส่ง =====
//  ส่งทีละงานตามเงื่อนไขเดิม (วันละ 1 ครั้ง · สูงสุด ER_MAX · ช่างเฉพาะงานตัวเอง) · แจ้งเตือนรวมเป็นอันเดียวต่อเครื่องผู้แจ้ง
if ($action === 'bulk') {
    $plan = er_bulk_plan($connect, $myAg, $me, $myLevel);
    $sum = ['total' => $plan['total'], 'can' => count($plan['send']), 'skip' => $plan['skip'], 'reporters' => $plan['reporters'],
        'limit' => ER_BULK_LIMIT, 'max' => ER_MAX];
    if (!$isPost) er_out(['success' => true] + $sum);
    if (!$plan['send']) er_fail('ไม่มีงานที่ทวงได้ตอนนี้', 409);
    $name = er_my_name($connect, $me);
    $sent = []; $fail = 0;
    foreach ($plan['send'] as $rp) {
        $r = er_send($connect, $rp, $me, $name, $myLevel);
        if ($r['ok']) $sent[] = ['rp' => $rp]; else $fail++;
    }
    echo json_encode(['success' => true, 'sent' => count($sent), 'failed' => $fail] + $sum, JSON_UNESCAPED_UNICODE);
    try {
        require_once __DIR__ . '/config_ctrl/web_push.php';
        wp_finish_response();
        foreach ($sent as $k => $s) $sent[$k]['tk'] = rt_token_for($connect, (int)$s['rp']['id']);
        er_bulk_push($connect, $sent, $name);
    } catch (Throwable $e) { /* แจ้งเตือนไม่สำเร็จไม่กระทบการบันทึก */ }
    exit;
}

$rpId = (int)($isPost ? ($in['id'] ?? 0) : ($_GET['id'] ?? 0));
if ($rpId <= 0) er_fail('ไม่พบใบงาน', 404);

$rows = tk_rows($connect, "SELECT id, ag_id, rp_format, name, created_by, status, has_feedback, received_by, problem_detail FROM repair_requests WHERE id = ?", 'i', [$rpId]);
$rp = $rows ? $rows[0] : null;
if (!$rp || (string)$rp['ag_id'] !== $myAg) er_fail('ไม่พบใบงานนี้ในหน่วยงานของคุณ', 404);

// หัวหน้าช่าง/ผู้ดูแล ทวงได้ทุกงาน · ช่าง ทวงได้เฉพาะงานที่ตัวเองรับผิดชอบ/รับงาน
$allowed = er_allowed($connect, $rp, $me, $myLevel);
$waiting = er_waiting($connect, $rp);

if (!$isPost) {
    er_out(['success' => true, 'waiting' => $waiting, 'allowed' => $allowed, 'state' => er_state_out(er_state($connect, $rpId))]);
}

if (!$allowed) er_fail('ทวงได้เฉพาะช่างผู้รับผิดชอบงานนี้ หัวหน้าช่าง หรือผู้ดูแลระบบ', 403);
if (!$waiting) er_fail('งานนี้ไม่ได้รอประเมินแล้ว (ประเมินแล้ว หรือยังซ่อมไม่เสร็จ)', 409);

$name = er_my_name($connect, $me);
$r = er_send($connect, $rp, $me, $name, $myLevel);   // ล็อกต่อใบงาน + ตรวจโควตา + บันทึก + ข้อความในแชท
if (!$r['ok']) er_fail($r['error'], $r['code']);

echo json_encode(['success' => true, 'waiting' => true, 'allowed' => true, 'state' => er_state_out($r['state'])], JSON_UNESCAPED_UNICODE);

// ===== Web Push ถึงผู้แจ้ง (บัญชีที่แจ้ง + เครื่องที่ติดตามงานนี้) — หลังตอบช่างแล้ว =====
try {
    require_once __DIR__ . '/config_ctrl/web_push.php';
    wp_finish_response();
    $tk = rt_token_for($connect, $rpId);
    wp_notify_reporter($connect, $rpId, (string)$rp['created_by'], [
        'title' => '⭐ ช่วยประเมินงานซ่อม · ' . $rp['rp_format'],
        'body' => 'ช่าง ' . $name . ' ขอให้ช่วยประเมินงานซ่อมนี้ — แตะเพื่อให้คะแนน (ไม่ถึง 1 นาที)',
        'url' => 'track.php?t=' . $tk . '#eval', 'tag' => 'evalreq-' . $rpId,
    ]);
} catch (Throwable $e) { /* แจ้งเตือนไม่สำเร็จไม่กระทบการบันทึก */ }
exit;
