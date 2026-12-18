<?php require_once __DIR__ . '/config_ctrl/view_as_guard.php'; /* Super Admin ดูในมุมมองผู้ใช้ = อ่านอย่างเดียว */
// handle_repair_chat.php — แชทรายใบงาน ระหว่างผู้แจ้ง กับ ช่าง/เจ้าหน้าที่ (ข้อความอย่างเดียว · ใช้กับ js/repair_chat.js)
//  เปิดคุยได้ตลอดจนปิดงาน และต่อได้อีก 3 วันหลังปิดงาน (ซ่อมเสร็จ / ยกเลิก)
//  สิทธิ์:
//   as=staff     ล็อกอินปกติ (ไม่ใช่ QR) + หน่วยงานเดียวกับใบงาน                  — chat.php (เมนูแชท) / maintenance_info.php
//   as=reporter  ล็อกอินด้วยบัญชีที่แจ้ง (created_by) หรือ t=โทเคนติดตามงาน (track.php) — my_repairs.php / track.php
//  GET  ?action=list&id=|t=&as=&after=   ข้อความใหม่กว่า after (ครั้งแรก 100 ข้อความล่าสุด) + สถานะเปิด/ปิดแชท · อ่านแล้ว
//  POST {action:'send', id|t, as, body}  ส่งข้อความ (≤ 1000 ตัวอักษร) + Web Push ถึงอีกฝ่าย
//  GET  ?action=unread&id=&as=            จำนวนข้อความที่ยังไม่อ่าน 1 ใบงาน · ?action=unread_many&as=staff&ids=1,2  หลายใบงาน
//  ยังไม่อ่านฝั่งเจ้าหน้าที่ = รายคน (rc_staff_unread_parts): ช่างผู้รับผิดชอบนับข้อความผู้แจ้ง + ช่างคนอื่น · คนอื่นนับเฉพาะข้อความผู้แจ้ง (กล่องรวมของทีม)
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
require_once __DIR__ . '/config_ctrl/repair_eval_request.php';   // ช่างขอให้ผู้แจ้งประเมิน (ปุ่มในกล่องแชท / ข้อความทวงที่มีปุ่มประเมิน)
if (empty($connect)) rc_fail('เชื่อมต่อฐานข้อมูลไม่ได้', 500);
mysqli_set_charset($connect, 'utf8mb4');

rc_ensure($connect);

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) $in = [];
$P = array_merge($_GET, $in);
$action = (string)($P['action'] ?? '');
$as = ((string)($P['as'] ?? '')) === 'staff' ? 'staff' : 'reporter';
$token = (string)($P['t'] ?? '');

// ===== unread_many: ข้อความที่ยังไม่อ่าน (ของผู้ใช้นี้) หลายใบงานในคำขอเดียว (แท็บในกล่องแชท maintenance_info.php) =====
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
        $U = rc_staff_unread_parts($connect, $me);
        $rows = tk_rows($connect, "SELECT m.rp_id, COUNT(*) c FROM repair_chat_messages m
            JOIN repair_requests r ON r.id = m.rp_id AND r.ag_id = ?
            {$U['join']}
            WHERE m.rp_id IN ($ph) AND {$U['cond']}
            GROUP BY m.rp_id", 's' . $U['join_t'] . str_repeat('i', count($ids)) . $U['cond_t'], array_merge([$myAg], $U['join_p'], $ids, $U['cond_p']));
        foreach ($rows as $r) $out[(string)$r['rp_id']] = (int)$r['c'];
    }
    rc_out(['success' => true, 'unread' => (object)$out]);
}

// ===== ใบงาน + สิทธิ์ =====
$rpId = 0;
if ($token !== '') $rpId = (int)rt_rp_id($connect, $token);
else $rpId = (int)($P['id'] ?? 0);
if ($rpId <= 0) rc_fail('ไม่พบใบงาน', 404);

$rows = tk_rows($connect, "SELECT id, ag_id, rp_format, name, phone, created_by, status, has_feedback, completed_date, completed_time, updated_at, created_at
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

// ===== list =====
if ($action === 'list') {
    $after = (int)($P['after'] ?? 0);
    if ($after > 0) {
        $msgs = tk_rows($connect, "SELECT id, sender_type, sender_id, sender_name, body, created_at, client_key FROM repair_chat_messages
            WHERE rp_id = ? AND id > ? ORDER BY id ASC LIMIT 200", 'ii', [$rpId, $after]);
    } else {
        $msgs = array_reverse(tk_rows($connect, "SELECT id, sender_type, sender_id, sender_name, body, created_at, client_key FROM repair_chat_messages
            WHERE rp_id = ? ORDER BY id DESC LIMIT 100", 'i', [$rpId]));
    }
    $out = [];
    $last = 0;
    $evWait = er_waiting($connect, $rp);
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
            // รหัสจากเครื่องที่ส่ง (เฉพาะฝั่งเดียวกัน) — ให้เครื่องที่ค้าง "ส่งไม่สำเร็จ" รู้ว่าจริงๆ ส่งถึงแล้ว
            'ck' => ($m['sender_type'] === $as && $m['client_key'] !== null) ? $m['client_key'] : null,
            // ข้อความทวงประเมินจากช่าง (handle_repair_eval_request.php) => ฝั่งผู้แจ้งมีปุ่ม "ประเมินงานนี้"
            'kind' => ($m['sender_type'] === 'staff' && strpos((string)$m['client_key'], ER_CK_PREFIX) === 0) ? 'eval' : null,
        ];
    }
    // Super Admin เปิดดู (ตรวจระบบ) => นับว่าอ่านเฉพาะตัวเอง (ตัวเลขของตัวเองหาย) — ไม่นับเป็นอ่านของทีม/ไม่ขึ้นใน อ่านแล้ว N
    // Super Admin ดูในมุมมองผู้ใช้ (config_ctrl/view_as_guard.php) => ไม่นับว่าอ่าน (ตัวเลขของผู้ใช้ / อ่านแล้ว N ไม่เปลี่ยน)
    if (!function_exists('va_active') || !va_active()) rc_mark_read($connect, $rpId, $as, $last, $as === 'staff' ? $me : '', $myLevel === 'super_admin');
    rc_out([
        'success' => true,
        'messages' => $out,
        'open' => $win['open'],
        'wait' => !empty($win['wait']),   // ยังไม่มีช่างรับงาน
        'until' => $win['until'] ? rc_thtime($win['until']) : null,
        'closed' => $win['closed_at'] !== null,
        'rp_format' => $rp['rp_format'],
        'reporter' => $rp['name'],
        'reporter_phone' => $as === 'staff' ? trim((string)$rp['phone']) : null,   // ปุ่มโทรหาผู้แจ้ง (เฉพาะฝั่งเจ้าหน้าที่)
        // สถานะส่งแล้ว/อ่านแล้ว ของข้อความฝั่งเดียวกับคนที่เปิดดู (อัปเดตทุกครั้งที่ดึง)
        'receipts' => (object)rc_receipts($connect, $rpId, $as, (string)$rp['name']),
        // รอผู้แจ้งประเมิน (ซ่อมเสร็จ ยังไม่ประเมิน) — ผู้แจ้ง: ปุ่มประเมินใต้ข้อความทวง · เจ้าหน้าที่: ปุ่ม "ขอให้ประเมิน" + ทวงแล้วกี่ครั้ง
        'eval_wait' => $evWait,
        'evalreq' => ($as === 'staff' && $evWait) ? er_state_out(er_state($connect, $rpId)) : null,
    ]);
}

// ===== unread: ข้อความจากอีกฝ่ายที่ฝั่งนี้ยังไม่อ่าน (ไม่ทำเครื่องหมายอ่าน) =====
if ($action === 'unread') {
    if ($as === 'staff') {
        $U = rc_staff_unread_parts($connect, $me);
        $r = tk_rows($connect, "SELECT COUNT(*) c FROM repair_chat_messages m {$U['join']}
            WHERE m.rp_id = ? AND {$U['cond']}", $U['join_t'] . 'i' . $U['cond_t'], array_merge($U['join_p'], [$rpId], $U['cond_p']));
    } else {
        $r = tk_rows($connect, "SELECT COUNT(*) c FROM repair_chat_messages m
            LEFT JOIN repair_chat_reads rd ON rd.rp_id = m.rp_id AND rd.side = 'reporter'
            WHERE m.rp_id = ? AND m.sender_type = 'staff' AND m.id > COALESCE(rd.last_id, 0)", 'i', [$rpId]);
    }
    $all = tk_rows($connect, "SELECT COUNT(*) c FROM repair_chat_messages WHERE rp_id = ?", 'i', [$rpId]);
    rc_out(['success' => true, 'unread' => $r ? (int)$r[0]['c'] : 0, 'total' => $all ? (int)$all[0]['c'] : 0, 'open' => $win['open']]);
}

// ===== ช่างตอบข้อความของผู้แจ้งแล้ว (คนแรกที่ตอบหลังผู้แจ้งส่งมา) => ช่างคนอื่นรู้ ไม่ตอบซ้ำ — ไม่เด้งเพิ่ม =====
//  กระดิ่ง: รายการข้อความจากผู้แจ้งของงานนี้ ต่อท้าย "✓ ตอบแล้วโดย ชื่อ"
//  Web Push แบบเงียบ (tag ขึ้นต้น ! — sw.js แทนที่แจ้งเตือนเดิมของงานนี้ ไม่มีเสียง/สั่น):
//    มีผู้รับผิดชอบ => เฉพาะผู้รับผิดชอบคนอื่นที่ยังไม่ได้อ่านข้อความนั้น (แจ้งเตือนเดิมยังค้างอยู่ในเครื่อง)
//    ยังไม่มอบหมาย => เจ้าหน้าที่ของหน่วยงาน (ได้แจ้งเตือนข้อความผู้แจ้งทุกคน)
function rc_answered($connect, $rpId, $rp, $newId, $me, $name, $short) {
    $r = tk_rows($connect, "SELECT
            (SELECT MAX(id) FROM repair_chat_messages WHERE rp_id = ? AND id < ? AND sender_type = 'reporter') rep,
            (SELECT MAX(id) FROM repair_chat_messages WHERE rp_id = ? AND id < ? AND sender_type = 'staff') stf", 'iiii', [$rpId, $newId, $rpId, $newId]);
    $lastRep = $r ? (int)$r[0]['rep'] : 0;
    if ($lastRep <= 0 || ($r && (int)$r[0]['stf'] > $lastRep)) return;   // ไม่มีข้อความผู้แจ้งค้างตอบ / มีคนตอบไปแล้ว
    // กระดิ่ง
    $n = tk_rows($connect, "SELECT id, rp_format FROM notifications WHERE type = 'repair_chat' AND related_id = ? ORDER BY id DESC LIMIT 1", 'i', [$rpId]);
    if ($n) {
        $txt = preg_replace('/ · ✓ ตอบแล้วโดย .*$/su', '', (string)$n[0]['rp_format']) . ' · ✓ ตอบแล้วโดย ' . $name;
        $nid = (int)$n[0]['id'];
        $st = mysqli_prepare($connect, "UPDATE notifications SET rp_format = ? WHERE id = ?");
        if ($st) { mysqli_stmt_bind_param($st, 'si', $txt, $nid); mysqli_stmt_execute($st); mysqli_stmt_close($st); }
    }
    // Web Push แบบเงียบ
    $msg = ['title' => '💬 ' . $name . ' ตอบแล้ว · ' . $rp['rp_format'], 'body' => $name . ': ' . $short,
        'url' => 'main.php#chat.php?id=' . $rpId, 'tag' => '!chat-' . $rpId];
    $resp = tk_rows($connect, "SELECT DISTINCT user_id FROM repair_request_responsible WHERE repair_request_id = ?", 'i', [$rpId]);
    if (!$resp) { wp_notify_agency_staff($connect, (string)$rp['ag_id'], $msg, $me); return; }
    $cut = rc_cut($connect);
    $reads = [];
    foreach (tk_rows($connect, "SELECT user_id, last_id FROM repair_chat_user_reads WHERE rp_id = ?", 'i', [$rpId]) as $x) $reads[(string)$x['user_id']] = (int)$x['last_id'];
    $targets = [];
    foreach ($resp as $x) {
        $u = (string)$x['user_id'];
        if ($u === (string)$me) continue;
        $base = isset($reads[$u]) ? $reads[$u] : $cut;   // ยังไม่เคยเปิดงานนี้ = นับจากตอนเริ่มนับรายคน
        if ($base < $lastRep) $targets[] = $u;
    }
    if ($targets) wp_notify_users($connect, $targets, $msg, $me);
}

// ===== send =====
if ($action === 'send') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') rc_fail('method');
    if (!empty($win['wait'])) rc_fail('ยังแชทไม่ได้ — รอช่างกดรับงานก่อน', 403);
    if (!$win['open']) rc_fail('แชทของงานนี้ปิดแล้ว (คุยต่อได้ ' . RC_OPEN_DAYS . ' วันหลังปิดงาน)', 403);
    $body = trim(preg_replace("/\r\n?/", "\n", (string)($P['body'] ?? '')));
    $body = preg_replace("/\n{3,}/", "\n\n", $body);
    if ($body === '') rc_fail('พิมพ์ข้อความก่อนส่ง');
    if (mb_strlen($body) > RC_MAX_LEN) rc_fail('ข้อความยาวเกิน ' . RC_MAX_LEN . ' ตัวอักษร');

    // ส่งซ้ำด้วยรหัสเดิม (คำตอบครั้งก่อนไม่ถึงเครื่อง) => ตอบข้อความที่บันทึกไว้แล้ว ไม่บันทึก/แจ้งเตือนซ้ำ
    $ck = substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string)($P['ck'] ?? '')), 0, 40);
    $dupOf = function () use ($connect, $rpId, $ck, $as) {
        if ($ck === '') return null;
        $d = tk_rows($connect, "SELECT id, sender_type, sender_name, body, created_at FROM repair_chat_messages WHERE rp_id = ? AND client_key = ? LIMIT 1", 'is', [$rpId, $ck]);
        return $d && $d[0]['sender_type'] === $as ? $d[0] : null;
    };
    $dup = $dupOf();
    if ($dup) rc_out(['success' => true, 'dup' => true, 'message' => ['id' => (int)$dup['id'], 'mine' => true, 'side' => $as, 'name' => $dup['sender_name'],
        'body' => $dup['body'], 'at' => $dup['created_at'], 'time' => rc_thtime($dup['created_at'])]]);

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

    $ckv = $ck !== '' ? $ck : null;
    $st = mysqli_prepare($connect, "INSERT INTO repair_chat_messages (rp_id, ag_id, sender_type, sender_id, sender_name, body, created_at, client_key) VALUES (?, ?, ?, ?, ?, ?, NOW(), ?)");
    mysqli_stmt_bind_param($st, 'issssss', $rpId, $ag, $as, $senderId, $name, $body, $ckv);
    if (!mysqli_stmt_execute($st)) {
        $dup = $dupOf();   // ส่งซ้ำพร้อมกัน 2 คำขอ — อีกคำขอบันทึกไปแล้ว
        if ($dup) rc_out(['success' => true, 'dup' => true, 'message' => ['id' => (int)$dup['id'], 'mine' => true, 'side' => $as, 'name' => $dup['sender_name'],
            'body' => $dup['body'], 'at' => $dup['created_at'], 'time' => rc_thtime($dup['created_at'])]]);
        rc_fail('ส่งข้อความไม่สำเร็จ', 500);
    }
    $newId = (int)mysqli_insert_id($connect);
    mysqli_stmt_close($st);
    rc_mark_read($connect, $rpId, $as, $newId, $as === 'staff' ? $me : '', $myLevel === 'super_admin');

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
            rc_answered($connect, $rpId, $rp, $newId, $me, $name, $short);
        }
    } catch (Throwable $e) { /* แจ้งเตือนไม่สำเร็จไม่กระทบการส่งข้อความ */ }
    exit;
}

rc_fail('unknown action');
