<?php require_once __DIR__ . '/config_ctrl/view_as_guard.php'; /* Super Admin ดูในมุมมองผู้ใช้ = อ่านอย่างเดียว */
// handle_my_repairs.php — ข้อมูลหน้า "ติดตามงานแจ้งซ่อม" (my_repairs.php)
//  ขอบเขต = ใบงานที่แจ้งด้วยบัญชีที่ล็อกอินอยู่ (repair_requests.created_by + หน่วยงานเดียวกัน)
//  บัญชีกลางที่ใช้ผ่าน QR Code มีผู้แจ้งหลายคน => ค้นหาด้วยชื่อผู้แจ้ง (repair_requests.name) / เลขที่ / ปัญหาที่พบ
//  GET ?action=list&status=all|open|completed|cancel&q=&offset=   รายการ ล่าสุดก่อน (ทีละ 10 — หน้าเว็บโหลดเพิ่มเมื่อเลื่อนลง) + จำนวนตามสถานะ
//  GET ?action=detail&id=                                                รายละเอียด (tk_detail) + ลิงก์ติดตามสำหรับแชร์
//  ไม่ส่งเบอร์โทร · PHP 7.1+
@session_start();
error_reporting(E_ALL ^ E_NOTICE ^ E_WARNING);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
date_default_timezone_set('Asia/Bangkok');

function mr_out($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }

$me = (string)($_SESSION['sess_user_id_es'] ?? '');
$ag = (string)($_SESSION['sess_user_agency'] ?? '');
if ($me === '' || $ag === '') { http_response_code(401); mr_out(['success' => false, 'error' => 'กรุณาเข้าสู่ระบบใหม่']); }
session_write_close();

include_once __DIR__ . '/config_ctrl/connect.php';
require_once __DIR__ . '/config_ctrl/repair_track.php';
if (empty($connect)) mr_out(['success' => false, 'error' => 'เชื่อมต่อฐานข้อมูลไม่ได้']);
rh_ensure($connect);

$action = (string)($_GET['action'] ?? 'list');

if ($action === 'list') {
    $name = trim((string)($_GET['name'] ?? ''));
    $status = (string)($_GET['status'] ?? 'all');
    $q = trim((string)($_GET['q'] ?? ''));
    $offset = max(0, (int)($_GET['offset'] ?? 0));
    $LIMIT = 10;   // ทีละ 10 ใบ (บัญชีกลางมีงานหลายร้อยใบ)

    $where = "r.ag_id = ? AND r.created_by = ?";
    $types = 'ss'; $params = [$ag, $me];
    if ($name !== '') { $where .= " AND TRIM(r.name) = ?"; $types .= 's'; $params[] = $name; }
    // ค้นหา: ชื่อผู้แจ้ง / เลขที่ / ปัญหาที่พบ
    if ($q !== '') { $where .= " AND (r.name LIKE ? OR r.rp_format LIKE ? OR r.problem_detail LIKE ?)"; $types .= 'sss'; array_push($params, "%$q%", "%$q%", "%$q%"); }

    // จำนวนตามสถานะ (ตามผู้แจ้ง/คำค้นที่เลือก — ไม่ขึ้นกับแท็บสถานะ)
    $c = tk_rows($connect, "SELECT COUNT(*) AS total,
            SUM(r.status IN ('completed','feedback')) AS completed, SUM(r.status IN ('cancel','canceled')) AS cancel
        FROM repair_requests r WHERE $where", $types, $params);
    $c = $c ? $c[0] : ['total' => 0, 'completed' => 0, 'cancel' => 0];
    $counts = ['all' => (int)$c['total'], 'completed' => (int)$c['completed'], 'cancel' => (int)$c['cancel']];
    $counts['open'] = $counts['all'] - $counts['completed'] - $counts['cancel'];

    if ($status === 'completed') $where .= " AND r.status IN ('completed','feedback')";
    elseif ($status === 'cancel') $where .= " AND r.status IN ('cancel','canceled')";
    elseif ($status === 'open') $where .= " AND r.status NOT IN ('completed','feedback','cancel','canceled')";

    $rows = tk_rows($connect, "SELECT r.id, r.rp_format, r.status, r.received_date, r.report_date, r.report_time, TRIM(r.name) AS name,
            LEFT(r.problem_detail, 120) AS detail,
            EXISTS(SELECT 1 FROM repair_holds h WHERE h.rp_id = r.id AND h.ended_at IS NULL) AS on_hold,
            ta.area_name AS building_name, tac.ac_name AS floor_name, tar.ar_name AS room_name,
            (SELECT GROUP_CONCAT(DISTINCT TRIM(rr.user_name) ORDER BY rr.id SEPARATOR ', ') FROM repair_request_responsible rr
              WHERE rr.repair_request_id = r.id AND TRIM(rr.user_name) <> '') AS techs
        FROM repair_requests r
            LEFT JOIN tb_area ta ON r.building = ta.area_id
            LEFT JOIN tb_area_class tac ON r.floor = tac.ac_id
            LEFT JOIN tb_area_room tar ON r.room = tar.ar_id
        WHERE $where
        ORDER BY r.report_date DESC, r.report_time DESC, r.id DESC LIMIT " . ($LIMIT + 1) . " OFFSET $offset", $types, $params);
    $more = count($rows) > $LIMIT;
    $items = [];
    foreach (array_slice($rows, 0, $LIMIT) as $r) {
        $s = rt_status($r, (int)$r['on_hold'] === 1);
        $items[] = ['id' => (int)$r['id'], 'rp' => $r['rp_format'], 'status' => $s['key'], 'label' => $s['label'],
                    'detail' => $r['detail'], 'name' => $r['name'], 'date' => tk_thdate($r['report_date'], $r['report_time']),
                    // สถานที่ อาคาร / ชั้น / ห้อง · ช่าง (ชื่อตามที่มอบหมาย — เหมือนหน้ารายละเอียด)
                    'loc' => implode(' · ', array_filter([trim((string)$r['building_name']), trim((string)$r['floor_name']), trim((string)$r['room_name'])], 'strlen')),
                    'techs' => (string)$r['techs']];
    }
    mr_out(['success' => true, 'items' => $items, 'more' => $more, 'counts' => $counts]);
}

if ($action === 'detail') {
    $id = (int)($_GET['id'] ?? 0);
    $own = tk_rows($connect, "SELECT TRIM(name) AS name FROM repair_requests WHERE id = ? AND ag_id = ? AND created_by = ? LIMIT 1", 'iss', [$id, $ag, $me]);
    if (!$own) mr_out(['success' => false, 'error' => 'ไม่พบใบงาน']);
    $d = tk_detail($connect, $id);
    if (!$d) mr_out(['success' => false, 'error' => 'ไม่พบใบงาน']);
    $d['name'] = $own[0]['name'];
    $tok = rt_token_for($connect, $id);   // ลิงก์สำหรับแชร์ (สร้างเมื่อเปิดดูครั้งแรก สำหรับใบงานเก่าที่ยังไม่มี)
    $d['link'] = $tok !== '' ? rt_url($tok) : '';
    mr_out(['success' => true, 'data' => $d]);
}

mr_out(['success' => false, 'error' => 'unknown action']);
