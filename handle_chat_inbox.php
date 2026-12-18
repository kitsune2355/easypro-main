<?php require_once __DIR__ . '/config_ctrl/view_as_guard.php'; /* Super Admin ดูในมุมมองผู้ใช้ = อ่านอย่างเดียว */
// handle_chat_inbox.php — หน้า "แชท" รวมทุกใบงานที่มีการแชท (ล่าสุดก่อน) · ข้อความในแต่ละงานใช้ handle_repair_chat.php
//  as=staff (ค่าเริ่มต้น)  chat.php ใน main.php — ทุกใบงานของหน่วยงาน · ล็อกอินปกติเท่านั้น (บัญชี QR ไม่ได้)
//  as=reporter            my_chats.php ใน main2.php — เฉพาะใบงานที่แจ้งด้วยบัญชีนี้ (created_by) · บัญชี QR ใช้ได้
//  GET ?action=threads&q=&filter=all|unread|open&offset=   รายการแชท ทีละ 20 + จำนวนตามตัวกรอง
//        q ค้นหา: เลขที่ใบงาน / ชื่อผู้แจ้ง / ปัญหาที่พบ / ข้อความในแชท (ผลค้นข้อความแสดงข้อความที่ตรงล่าสุด)
//  GET ?action=unread_total   จำนวนข้อความที่ยังไม่อ่าน (ตัวเลขที่เมนูแชท)
//  ยังไม่อ่าน — ผู้แจ้ง: ข้อความจากช่างที่ใหม่กว่าที่อ่านล่าสุด (repair_chat_reads)
//             เจ้าหน้าที่: รายคน (rc_staff_unread_parts — ช่างผู้รับผิดชอบนับข้อความผู้แจ้ง + ช่างคนอื่น · คนอื่นนับเฉพาะข้อความผู้แจ้งแบบกล่องรวมของทีม) · PHP 7.1+
@session_start();
error_reporting(E_ALL ^ E_NOTICE ^ E_WARNING);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
date_default_timezone_set('Asia/Bangkok');

function ci_out($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }

$me = (string)($_SESSION['sess_user_id_es'] ?? '');
$ag = (string)($_SESSION['sess_user_agency'] ?? '');
$myLevel = (string)($_SESSION['sess_user_level_es'] ?? '');
$isQr = !empty($_SESSION['is_qr_user']) || (string)($_SESSION['sess_user_level_es'] ?? '') === 'employer';   // QR / ผู้ใช้งานทั่วไป = ฝั่งผู้แจ้งเท่านั้น
session_write_close();
if ($me === '' || $ag === '') { http_response_code(401); ci_out(['success' => false, 'error' => 'กรุณาเข้าสู่ระบบใหม่']); }
$as = ((string)($_GET['as'] ?? '')) === 'reporter' ? 'reporter' : 'staff';
$other = $as === 'staff' ? 'reporter' : 'staff';
if ($isQr && $as === 'staff') { http_response_code(403); ci_out(['success' => false, 'error' => 'ไม่มีสิทธิ์']); }

include_once __DIR__ . '/config_ctrl/connect.php';
require_once __DIR__ . '/config_ctrl/repair_track.php';   // tk_rows
require_once __DIR__ . '/config_ctrl/repair_chat.php';
require_once __DIR__ . '/config_ctrl/user_roles.php';   // ur_chat_on
if (empty($connect)) ci_out(['success' => false, 'error' => 'เชื่อมต่อฐานข้อมูลไม่ได้']);
mysqli_set_charset($connect, 'utf8mb4');
rc_ensure($connect);
// หน่วยงานปิดแชทของฝั่งนี้ (agency.php) => ไม่มีรายการ / ตัวเลข
if (!ur_chat_on($connect, $ag, $as === 'reporter' ? 'employer' : $myLevel)) { http_response_code(403); ci_out(['success' => false, 'error' => 'หน่วยงานนี้ปิดการใช้งานแชท', 'unread' => 0]); }

$action = (string)($_GET['action'] ?? '');

// สรุปต่อใบงาน: ข้อความล่าสุด / จำนวน / ยังไม่อ่าน (ข้อความของอีกฝ่ายที่ใหม่กว่าที่ฝั่งนี้อ่านล่าสุด)
//  ผู้แจ้ง: เฉพาะใบงานที่ created_by = บัญชีนี้
if ($as === 'reporter') {
    $THREADS = "SELECT m.rp_id, MAX(m.id) AS last_id, COUNT(*) AS cnt,
            SUM(CASE WHEN m.sender_type = 'staff' AND m.id > COALESCE(rd.last_id, 0) THEN 1 ELSE 0 END) AS unread
        FROM repair_chat_messages m
        LEFT JOIN repair_chat_reads rd ON rd.rp_id = m.rp_id AND rd.side = 'reporter'
        JOIN repair_requests ro ON ro.id = m.rp_id AND ro.created_by = ?
        WHERE m.ag_id = ?
        GROUP BY m.rp_id";
    $TP = [$me, $ag];   // พารามิเตอร์ของ $THREADS (ตามลำดับใน SQL)
} else {
    $U = rc_staff_unread_parts($connect, $me);
    $THREADS = "SELECT m.rp_id, MAX(m.id) AS last_id, COUNT(*) AS cnt,
            SUM(CASE WHEN {$U['cond']} THEN 1 ELSE 0 END) AS unread
        FROM repair_chat_messages m {$U['join']}
        WHERE m.ag_id = ?
        GROUP BY m.rp_id";
    $TP = array_merge($U['cond_p'], $U['join_p'], [$ag]);
}
$TT = str_repeat('s', count($TP));

if ($action === 'unread_total') {
    $r = tk_rows($connect, "SELECT COALESCE(SUM(t.unread), 0) AS n, SUM(t.unread > 0) AS threads FROM ($THREADS) t", $TT, $TP);
    ci_out(['success' => true, 'unread' => $r ? (int)$r[0]['n'] : 0, 'threads' => $r ? (int)$r[0]['threads'] : 0]);
}

if ($action === 'threads') {
    $LIMIT = 20;
    $offset = max(0, (int)($_GET['offset'] ?? 0));
    $limit = min(100, max($LIMIT, (int)($_GET['limit'] ?? $LIMIT)));   // รีเฟรชอัตโนมัติขอจำนวนที่โหลดไว้แล้วได้
    $filter = (string)($_GET['filter'] ?? 'all');
    $q = trim((string)($_GET['q'] ?? ''));
    $open = rc_open_sql('r');

    $where = '1';
    $types = $TT . 's';
    $params = array_merge($TP, [$ag]);
    $hitSel = "'' AS hit";
    if ($q !== '') {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $where .= " AND (r.rp_format LIKE ? OR r.name LIKE ? OR r.problem_detail LIKE ?
                    OR EXISTS (SELECT 1 FROM repair_chat_messages s WHERE s.rp_id = t.rp_id AND s.body LIKE ?))";
        $types .= 'ssss';
        array_push($params, $like, $like, $like, $like);
        $hitSel = "(SELECT h.body FROM repair_chat_messages h WHERE h.rp_id = t.rp_id AND h.body LIKE ? ORDER BY h.id DESC LIMIT 1) AS hit";
    }
    $base = "FROM ($THREADS) t
        JOIN repair_requests r ON r.id = t.rp_id AND r.ag_id = ?
        JOIN repair_chat_messages lm ON lm.id = t.last_id
        WHERE $where";

    // จำนวนตามตัวกรอง (ตามคำค้นปัจจุบัน)
    $c = tk_rows($connect, "SELECT COUNT(*) AS a, SUM(t.unread > 0) AS u, SUM($open) AS o $base", $types, $params);
    $counts = ['all' => $c ? (int)$c[0]['a'] : 0, 'unread' => $c ? (int)$c[0]['u'] : 0, 'open' => $c ? (int)$c[0]['o'] : 0];

    $fw = $filter === 'unread' ? ' AND t.unread > 0' : ($filter === 'open' ? " AND $open" : '');
    $selTypes = ($q !== '' ? 's' : '') . $types . 'ii';
    $selParams = array_merge($q !== '' ? [$like] : [], $params, [$offset, $limit + 1]);
    $rows = tk_rows($connect, "SELECT t.rp_id, t.cnt, t.unread, $hitSel,
            r.rp_format, r.name, r.problem_detail, r.status, r.received_date, r.completed_date, r.completed_time, r.updated_at, r.created_at,
            lm.body AS last_body, lm.sender_type AS last_side, lm.sender_name AS last_name, lm.sender_id AS last_sender, lm.created_at AS last_at
        $base $fw
        ORDER BY t.last_id DESC
        LIMIT ?, ?", $selTypes, $selParams);

    $more = count($rows) > $limit;
    if ($more) array_pop($rows);
    $items = [];
    foreach ($rows as $r) {
        $win = rc_window($r);
        $st = rt_status($r, false);
        $items[] = [
            'id' => (int)$r['rp_id'],
            'rp' => $r['rp_format'],
            'name' => $r['name'],
            'problem' => mb_substr((string)$r['problem_detail'], 0, 140),
            'status' => $st['key'],
            'label' => $st['label'],
            'open' => $win['open'],
            'wait' => !empty($win['wait']),
            'cnt' => (int)$r['cnt'],
            'unread' => (int)$r['unread'],
            'last' => mb_substr((string)$r['last_body'], 0, 160),
            'last_side' => $r['last_side'],
            'last_name' => $r['last_name'],
            // ฝั่งช่าง: ข้อความของบัญชีนี้ · ฝั่งผู้แจ้ง: ข้อความฝั่งผู้แจ้ง (บัญชีเดียวกัน)
            'last_mine' => $r['last_side'] === $as && ($as === 'reporter' || (string)$r['last_sender'] === $me),
            'last_time' => rc_shorttime($r['last_at']),
            'hit' => $r['hit'] !== '' && $r['hit'] !== null ? mb_substr((string)$r['hit'], 0, 160) : '',
        ];
    }
    ci_out(['success' => true, 'items' => $items, 'more' => $more, 'counts' => $counts]);
}

ci_out(['success' => false, 'error' => 'unknown action']);
