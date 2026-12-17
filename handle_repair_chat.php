<?php
// handle_repair_chat.php — แชทรายใบงาน ระหว่างผู้แจ้ง กับ ช่าง/เจ้าหน้าที่ (ข้อความอย่างเดียว · ใช้กับ js/repair_chat.js)
//  เปิดคุยได้ตลอดจนปิดงาน และต่อได้อีก 3 วันหลังปิดงาน (ซ่อมเสร็จ / ยกเลิก)
//  สิทธิ์:
//   as=staff     ล็อกอินปกติ (ไม่ใช่ QR) + หน่วยงานเดียวกับใบงาน                  — chat.php (เมนูแชท) / maintenance_info.php
//   as=reporter  ล็อกอินด้วยบัญชีที่แจ้ง (created_by) หรือ t=โทเคนติดตามงาน (track.php) — my_repairs.php / track.php
//  GET  ?action=list&id=|t=&as=&after=   ข้อความใหม่กว่า after (ครั้งแรก 100 ข้อความล่าสุด) + สถานะเปิด/ปิดแชท · อ่านแล้ว
//  POST {action:'send', id|t, as, body}  ส่งข้อความ (≤ 1000 ตัวอักษร) + Web Push ถึงอีกฝ่าย
//  GET  ?action=unread&id=&as=            จำนวนข้อความที่ยังไม่อ่าน 1 ใบงาน · ?action=unread_many&as=staff&ids=1,2  หลายใบงาน
//  PHP 7.1+
@session_start();
error_reporting(E_ALL ^ E_NOTICE ^ E_WARNING);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
date_default_timezone_set('Asia/Bangkok');

function rc_out($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
function rc_fail($msg, $code = 400) { http_response_code($code); rc_out(['success' => false, 'error' => $msg]); }

const RC_MAX_LEN = 1000;

$me = (string)($_SESSION['sess_user_id_es'] ?? '');
$myAg = (string)($_SESSION['sess_user_agency'] ?? '');
$myLevel = (string)($_SESSION['sess_user_level_es'] ?? '');
$isQr = !empty($_SESSION['is_qr_user']) || (string)($_SESSION['sess_user_level_es'] ?? '') === 'employer';   // QR / ผู้ใช้งานทั่วไป = ฝั่งผู้แจ้งเท่านั้น
session_write_close();

include_once __DIR__ . '/config_ctrl/connect.php';
require_once __DIR__ . '/config_ctrl/repair_track.php';
require_once __DIR__ . '/config_ctrl/user_roles.php';    // ur_chat_on (เปิด/ปิดแชทต่อหน่วยงาน ต่อระดับ — agency.php)
require_once __DIR__ . '/config_ctrl/repair_chat.php';   // ตาราง + rc_window / rc_thtime (ใช้ร่วมกับ handle_chat_inbox.php)
if (empty($connect)) rc_fail('เชื่อมต่อฐานข้อมูลไม่ได้', 500);
mysqli_set_charset($connect, 'utf8mb4');

rc_ensure($connect);

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) $in = [];
$P = array_merge($_GET, $in);
$action = (string)($P['action'] ?? '');
$as = ((string)($P['as'] ?? '')) === 'staff' ? 'staff' : 'reporter';
$token = (string)($P['t'] ?? '');

// ===== unread_many: ข้อความจากผู้แจ้งที่ยังไม่อ่าน หลายใบงานในคำขอเดียว (แท็บในกล่องแชท maintenance_info.php) =====
//  GET ?action=unread_many&as=staff&ids=1,2,3  (≤ 100 ใบ) => {success, unread:{id:n}} · ไม่ทำเครื่องหมายอ่าน · เฉพาะใบงานในหน่วยงานตัวเอง
if ($action === 'unread_many') {
    if ($me === '') rc_fail('กรุณาเข้าสู่ระบบใหม่', 401);
    if ($as !== 'staff' || $isQr) rc_fail('ไม่มีสิทธิ์', 403);
    if (!ur_chat_on($connect, $myAg, $myLevel)) rc_fail('หน่วยงานนี้ปิดการใช้งานแชท', 403);
    $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($P['ids'] ?? ''))), function ($v) { return $v > 0; })));
    $ids = array_slice($ids, 0, 100);
    $out = [];
    foreach ($ids as $id) $out[(string)$id] = 0;
    if ($ids) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $rows = tk_rows($connect, "SELECT m.rp_id, COUNT(*) c FROM repair_chat_messages m
            JOIN repair_requests r ON r.id = m.rp_id AND r.ag_id = ?
            LEFT JOIN repair_chat_reads rd ON rd.rp_id = m.rp_id AND rd.side = 'staff'
            WHERE m.rp_id IN ($ph) AND m.sender_type = 'reporter' AND m.id > COALESCE(rd.last_id, 0)
            GROUP BY m.rp_id", 's' . str_repeat('i', count($ids)), array_merge([$myAg], $ids));
        foreach ($rows as $r) $out[(string)$r['rp_id']] = (int)$r['c'];
    }
    rc_out(['success' => true, 'unread' => (object)$out]);
}

// ===== ใบงาน + สิทธิ์ =====
$rpId = 0;
if ($token !== '') $rpId = (int)rt_rp_id($connect, $token);
else $rpId = (int)($P['id'] ?? 0);
if ($rpId <= 0) rc_fail('ไม่พบใบงาน', 404);

$rows = tk_rows($connect, "SELECT id, ag_id, rp_format, name, created_by, status, completed_date, completed_time, updated_at, created_at
    FROM repair_requests WHERE id = ?", 'i', [$rpId]);
$rp = $rows ? $rows[0] : null;
if (!$rp) rc_fail('ไม่พบใบงาน', 404);

if ($token !== '') {
    if ($as !== 'reporter') rc_fail('ไม่มีสิทธิ์', 403);
    $senderId = '';
} else {
    if ($me === '') rc_fail('กรุณาเข้าสู่ระบบใหม่', 401);
    if ((string)$rp['ag_id'] !== $myAg) rc_fail('ไม่พบใบงาน', 404);
    if ($as === 'staff' && $isQr) rc_fail('ไม่มีสิทธิ์', 403);
    if ($as === 'reporter' && (string)$rp['created_by'] !== $me) rc_fail('ไม่พบใบงาน', 404);
    $senderId = $me;
}
// หน่วยงานเปิดแชทให้ฝั่งนี้หรือไม่ — ผู้แจ้ง: สิทธิ์ของระดับ employer · เจ้าหน้าที่: สิทธิ์ของระดับตัวเอง
if (!ur_chat_on($connect, $rp['ag_id'], $as === 'reporter' ? 'employer' : $myLevel)) rc_fail('หน่วยงานนี้ปิดการใช้งานแชท', 403);

// ===== เปิด/ปิดแชท: ยังไม่ปิดงาน หรือปิดงานไม่เกิน 3 วัน (config_ctrl/repair_chat.php) =====
$win = rc_window($rp);

function rc_mark_read($connect, $rpId, $side, $lastId) {
    if ($lastId <= 0) return;
    $st = mysqli_prepare($connect, "INSERT INTO repair_chat_reads (rp_id, side, last_id, updated_at) VALUES (?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE last_id = GREATEST(last_id, VALUES(last_id)), updated_at = NOW()");
    mysqli_stmt_bind_param($st, 'isi', $rpId, $side, $lastId);
    mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
}

// ===== list =====
if ($action === 'list') {
    $after = (int)($P['after'] ?? 0);
    if ($after > 0) {
        $msgs = tk_rows($connect, "SELECT id, sender_type, sender_id, sender_name, body, created_at FROM repair_chat_messages
            WHERE rp_id = ? AND id > ? ORDER BY id ASC LIMIT 200", 'ii', [$rpId, $after]);
    } else {
        $msgs = array_reverse(tk_rows($connect, "SELECT id, sender_type, sender_id, sender_name, body, created_at FROM repair_chat_messages
            WHERE rp_id = ? ORDER BY id DESC LIMIT 100", 'i', [$rpId]));
    }
    $out = [];
    $last = 0;
    foreach ($msgs as $m) {
        $last = max($last, (int)$m['id']);
        $out[] = [
            'id' => (int)$m['id'],
            // ฝั่งขวา = ฝั่งเดียวกับคนที่เปิดดู (เจ้าหน้าที่/ช่างทุกคนอยู่ฝั่งเดียวกัน · ผู้แจ้งอีกฝั่ง) — มีชื่อผู้ส่งกำกับทุกข้อความ
            'mine' => $m['sender_type'] === $as,
            'side' => $m['sender_type'],
            'name' => $m['sender_name'],
            'body' => $m['body'],
            'at' => $m['created_at'],
            'time' => rc_thtime($m['created_at']),
        ];
    }
    rc_mark_read($connect, $rpId, $as, $last);
    rc_out([
        'success' => true,
        'messages' => $out,
        'open' => $win['open'],
        'until' => $win['until'] ? rc_thtime($win['until']) : null,
        'closed' => $win['closed_at'] !== null,
        'rp_format' => $rp['rp_format'],
        'reporter' => $rp['name'],
    ]);
}

// ===== unread: ข้อความจากอีกฝ่ายที่ฝั่งนี้ยังไม่อ่าน (ไม่ทำเครื่องหมายอ่าน) =====
if ($action === 'unread') {
    $other = $as === 'staff' ? 'reporter' : 'staff';
    $r = tk_rows($connect, "SELECT COUNT(*) c, MAX(m.id) mx FROM repair_chat_messages m
        LEFT JOIN repair_chat_reads rd ON rd.rp_id = m.rp_id AND rd.side = ?
        WHERE m.rp_id = ? AND m.sender_type = ? AND m.id > COALESCE(rd.last_id, 0)", 'sis', [$as, $rpId, $other]);
    $all = tk_rows($connect, "SELECT COUNT(*) c FROM repair_chat_messages WHERE rp_id = ?", 'i', [$rpId]);
    rc_out(['success' => true, 'unread' => $r ? (int)$r[0]['c'] : 0, 'total' => $all ? (int)$all[0]['c'] : 0, 'open' => $win['open']]);
}

// ===== send =====
if ($action === 'send') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') rc_fail('method');
    if (!$win['open']) rc_fail('แชทของงานนี้ปิดแล้ว (คุยต่อได้ ' . RC_OPEN_DAYS . ' วันหลังปิดงาน)', 403);
    $body = trim(preg_replace("/\r\n?/", "\n", (string)($P['body'] ?? '')));
    $body = preg_replace("/\n{3,}/", "\n\n", $body);
    if ($body === '') rc_fail('พิมพ์ข้อความก่อนส่ง');
    if (mb_strlen($body) > RC_MAX_LEN) rc_fail('ข้อความยาวเกิน ' . RC_MAX_LEN . ' ตัวอักษร');

    // กันส่งรัว: ไม่เกิน 15 ข้อความ/นาที ต่อฝั่งต่อใบงาน
    $cnt = tk_rows($connect, "SELECT COUNT(*) c FROM repair_chat_messages WHERE rp_id = ? AND sender_type = ? AND created_at > NOW() - INTERVAL 1 MINUTE", 'is', [$rpId, $as]);
    if ($cnt && (int)$cnt[0]['c'] >= 15) rc_fail('ส่งข้อความถี่เกินไป กรุณารอสักครู่', 429);

    if ($as === 'staff') {
        $u = tk_rows($connect, "SELECT user_name, user_fname FROM tb_user WHERE user_id = ? LIMIT 1", 's', [$me]);
        $name = $u ? trim($u[0]['user_name'] . ' ' . $u[0]['user_fname']) : $me;
        if ($name === '') $name = $me;
    } else {
        $name = trim((string)$rp['name']) !== '' ? trim((string)$rp['name']) : 'ผู้แจ้ง';
    }
    $name = mb_substr($name, 0, 100);
    $ag = (string)$rp['ag_id'];

    $st = mysqli_prepare($connect, "INSERT INTO repair_chat_messages (rp_id, ag_id, sender_type, sender_id, sender_name, body, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
    mysqli_stmt_bind_param($st, 'isssss', $rpId, $ag, $as, $senderId, $name, $body);
    if (!mysqli_stmt_execute($st)) rc_fail('ส่งข้อความไม่สำเร็จ', 500);
    $newId = (int)mysqli_insert_id($connect);
    mysqli_stmt_close($st);
    rc_mark_read($connect, $rpId, $as, $newId);

    $now = date('Y-m-d H:i:s');
    echo json_encode(['success' => true, 'message' => [
        'id' => $newId, 'mine' => true, 'side' => $as, 'name' => $name, 'body' => $body, 'at' => $now, 'time' => rc_thtime($now),
    ]], JSON_UNESCAPED_UNICODE);

    // ===== กระดิ่งของเจ้าหน้าที่ (notification_api.php type 'repair_chat') — เฉพาะข้อความจากผู้แจ้ง =====
    //  ส่งติดกันภายใน 5 นาที => อัปเดตรายการเดิมเป็นข้อความล่าสุด และให้กลับเป็น "ยังไม่อ่าน" (ไม่ให้กระดิ่งเต็ม)
    if ($as === 'reporter') {
        try {
            $bellShort = mb_strlen($body) > 120 ? mb_substr($body, 0, 120) . '…' : $body;
            $bellText = $rp['rp_format'] . ' ' . $name . ': ' . preg_replace('/\s+/u', ' ', $bellShort);
            $prev = tk_rows($connect, "SELECT id FROM notifications WHERE type = 'repair_chat' AND related_id = ? AND created_at > NOW() - INTERVAL 5 MINUTE ORDER BY id DESC LIMIT 1", 'i', [$rpId]);
            if ($prev) {
                $nid = (int)$prev[0]['id'];
                $st = mysqli_prepare($connect, "UPDATE notifications SET rp_format = ?, created_at = NOW() WHERE id = ?");
                mysqli_stmt_bind_param($st, 'si', $bellText, $nid); mysqli_stmt_execute($st); mysqli_stmt_close($st);
                mysqli_query($connect, "DELETE FROM notification_reads WHERE notification_id = " . $nid);
            } else {
                $st = mysqli_prepare($connect, "INSERT INTO notifications (type, related_id, rp_format, created_at) VALUES ('repair_chat', ?, ?, NOW())");
                mysqli_stmt_bind_param($st, 'is', $rpId, $bellText); mysqli_stmt_execute($st); mysqli_stmt_close($st);
            }
        } catch (Throwable $e) { /* กระดิ่งไม่สำเร็จไม่กระทบการส่งข้อความ */ }
    }

    // ===== Web Push ถึงอีกฝ่าย (หลังตอบกลับแล้ว ผู้ส่งไม่ต้องรอ) =====
    try {
        require_once __DIR__ . '/config_ctrl/web_push.php';
        wp_finish_response();
        $short = mb_strlen($body) > 140 ? mb_substr($body, 0, 140) . '…' : $body;
        if ($as === 'reporter') {
            // ช่างที่รับผิดชอบ — ยังไม่มอบหมาย => เจ้าหน้าที่ทุกคนของหน่วยงานที่เปิดแจ้งเตือน
            $techs = array_map(function ($r) { return $r['user_id']; },
                tk_rows($connect, "SELECT DISTINCT user_id FROM repair_request_responsible WHERE repair_request_id = ?", 'i', [$rpId]));
            $msg = ['title' => '💬 ข้อความจากผู้แจ้ง · ' . $rp['rp_format'], 'body' => $name . ': ' . $short,
                'url' => 'main.php#chat.php?id=' . $rpId, 'tag' => 'chat-' . $rpId];
            if ($techs) wp_notify_users($connect, $techs, $msg, $me);
            else wp_notify_agency_staff($connect, $ag, $msg, $me);
        } else {
            $tk = rt_token_for($connect, $rpId);
            wp_notify_reporter($connect, $rpId, (string)$rp['created_by'], [
                'title' => '💬 ข้อความจากช่าง · ' . $rp['rp_format'], 'body' => $name . ': ' . $short,
                'url' => 'track.php?t=' . $tk . '#chat', 'tag' => 'chat-' . $rpId,
            ]);
        }
    } catch (Throwable $e) { /* แจ้งเตือนไม่สำเร็จไม่กระทบการส่งข้อความ */ }
    exit;
}

rc_fail('unknown action');
