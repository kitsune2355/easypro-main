<?php require_once __DIR__ . '/config_ctrl/view_as_guard.php'; /* Super Admin ดูในมุมมองผู้ใช้ = อ่านอย่างเดียว */
// แสดงข้อผิดพลาด PHP เพื่อการตรวจสอบ
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include 'config_ctrl/connect.php';
// พักงานซ่อม (รออะไหล่): ของเข้าคลังแล้วจองให้งานที่รอ + แจ้งเตือน — สร้างตารางก่อนเริ่ม transaction
require_once 'config_ctrl/repair_hold.php';
rh_ensure($connect);

if (mysqli_connect_errno()) {
    http_response_code(500); 
    echo json_encode(['error' => 'Database connection failed: ' . mysqli_connect_error()], JSON_UNESCAPED_UNICODE);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS"); 
header("Access-Control-Allow-Headers: Content-Type"); 

date_default_timezone_set('Asia/Bangkok'); 

$action = isset($_GET['action']) ? $_GET['action'] : null; 
$response = ['success' => false, 'message' => ''];

// รับเข้า / ปรับยอด: ต้องล็อกอิน และตำแหน่งไม่ใช่ "ช่าง" (config_ctrl/stock_perm.php)
if ($action === 'stock_receive' || $action === 'stock_adjust') {
    require_once __DIR__ . '/config_ctrl/stock_perm.php';
    if (!stock_can_manage($connect)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'ไม่มีสิทธิ์: ตำแหน่งช่างดูข้อมูลสต็อกได้อย่างเดียว'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// รับข้อมูลจาก JSON Body (สำหรับ POST/PUT)
$rawInput = file_get_contents('php://input');
$input = json_decode($rawInput, true);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'JSON ไม่ถูกต้อง: ' . json_last_error_msg(),
        'raw' => $rawInput
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!is_array($input)) {
    $input = [];
}
// ผู้บันทึก = ผู้ใช้ที่ล็อกอิน (ไม่ใช้ค่าที่หน้าเว็บส่งมา / 'system')
@session_start();
if (!empty($_SESSION['sess_user_id_es'])) $input['user_id'] = $input['pd_user_upd'] = (string)$_SESSION['sess_user_id_es'];

// ===== ความปลอดภัย: ใช้หน่วยงานที่ล็อกอินอยู่เท่านั้น =====
//  - ต้องล็อกอิน · ag_id ที่หน้าเว็บส่งมา (GET / POST / JSON) ถูกแทนด้วยหน่วยงานใน session
//  - id ที่ส่งมา (สินค้า / แถวสต็อก / คลัง) ต้องเป็นของหน่วยงานนี้ — กันการแก้/ดูข้อมูลของหน่วยงานอื่นด้วยการเปลี่ยน id
$SESS_AG = (int)($_SESSION['sess_user_agency'] ?? 0);
if (empty($_SESSION['sess_user_id_es']) || $SESS_AG <= 0) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบใหม่'], JSON_UNESCAPED_UNICODE);
    exit;
}
$_GET['ag_id'] = $_REQUEST['ag_id'] = (string)$SESS_AG;
if (isset($_POST['ag_id'])) $_POST['ag_id'] = (string)$SESS_AG;
if (array_key_exists('ag_id', $input)) $input['ag_id'] = (string)$SESS_AG;

// id ทั้งหมดเป็นของหน่วยงานนี้หรือไม่ — $table: product = tb_repair_product.pd_id, stock = product_stocks.id, wh = tb_wh_stock.id
function stock_ids_owned($connect, $ag, $table, $ids) {
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)$ids))));
    if (!$ids) return true;
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $sqls = [
        'product' => "SELECT COUNT(*) FROM tb_repair_product WHERE ag_id = ? AND pd_id IN ($ph)",
        'stock'   => "SELECT COUNT(*) FROM product_stocks ps INNER JOIN tb_repair_product p ON p.pd_id = ps.pd_id WHERE p.ag_id = ? AND ps.id IN ($ph)",
        'wh'      => "SELECT COUNT(*) FROM tb_wh_stock WHERE ag_id = ? AND id IN ($ph)",
    ];
    $st = mysqli_prepare($connect, $sqls[$table]);
    if (!$st) return false;
    $bind = array_merge([$ag], $ids);
    mysqli_stmt_bind_param($st, 'i' . str_repeat('i', count($ids)), ...$bind);
    mysqli_stmt_execute($st);
    mysqli_stmt_bind_result($st, $n);
    mysqli_stmt_fetch($st);
    mysqli_stmt_close($st);
    return (int)$n === count($ids);
}
$ownErr = '';
if ($action === 'get_product_detail' && !stock_ids_owned($connect, $SESS_AG, 'product', [$_GET['pd_id'] ?? 0])) $ownErr = 'สินค้า';
if (in_array($action, ['save_product', 'update'], true)) {
    if (!empty($input['pd_id']) && !stock_ids_owned($connect, $SESS_AG, 'product', [$input['pd_id']])) $ownErr = 'สินค้า';
    $whs = array_merge((array)($input['wh_ids'] ?? []), isset($input['wh_id']) && $input['wh_id'] !== '' ? [$input['wh_id']] : []);
    if (!stock_ids_owned($connect, $SESS_AG, 'wh', $whs)) $ownErr = 'คลังสินค้า';
}
if ($action === 'update_status' && !stock_ids_owned($connect, $SESS_AG, 'stock', [$input['ps_id'] ?? 0])) $ownErr = 'รายการสต็อก';
if (in_array($action, ['stock_receive', 'stock_adjust'], true)) {
    $psIds = array_map(function ($it) { return is_array($it) ? ($it['ps_id'] ?? 0) : 0; }, (array)($input['items'] ?? []));
    if (!stock_ids_owned($connect, $SESS_AG, 'stock', $psIds)) $ownErr = 'รายการสต็อก';
}
if ($ownErr !== '') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => "ไม่พบ{$ownErr}ในหน่วยงานที่เลือกอยู่ กรุณาโหลดหน้าใหม่"], JSON_UNESCAPED_UNICODE);
    exit;
}


if (!$action) {
    http_response_code(400);
    echo json_encode(['error' => 'ไม่ระบุการดำเนินการ (action)'], JSON_UNESCAPED_UNICODE);
    exit;
}

function checkAndNotifyLowStock($connect, $pd_id, $wh_id, $qty, $qty_min) {
    // 1. แปลงค่าให้ชัวร์ว่าเป็นตัวเลข
    $qty = (float)$qty;
    $qty_min = (float)$qty_min;
    
    // 2. เช็คเงื่อนไขทันที โดยไม่ต้องไป SELECT qty ใหม่
    if ($qty <= $qty_min && $qty_min > 0) {
        
        // 3. ไปดึงชื่อสินค้า พร้อมกับชื่อคลังสินค้า (จาก tb_wh_stock)
        $sql = "SELECT 
                    (SELECT wh_name FROM tb_wh_stock WHERE id = ?) AS wh_name,
                    pd_gen_code, 
                    pd_details_head, 
                    ag_id 
                FROM tb_repair_product 
                WHERE pd_id = ?";
        
        $stmt = $connect->prepare($sql);
        $stmt->bind_param("ii", $wh_id, $pd_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            $pd_name = $row['pd_details_head'];
            $wh_name = !empty($row['wh_name']) ? $row['wh_name'] : 'ไม่ระบุคลัง';
            $type = 'low_stock';
            
            // 4. ป้องกันแจ้งเตือนซ้ำของวันนี้
            // หมายเหตุ: หากต้องการให้แยกแจ้งเตือนรายคลัง (สินค้า A หมดที่คลัง 1 และคลัง 2 ให้แจ้ง 2 รอบ) 
            // อาจจะต้องเอา wh_id ไปต่อท้าย type เช่น $type = 'low_stock_' . $wh_id;
            $check_sql = "SELECT id FROM notifications WHERE related_id = ? AND type = ? AND DATE(created_at) = CURDATE()";
            $chk_stmt = $connect->prepare($check_sql);
            $chk_stmt->bind_param("is", $pd_id, $type);
            $chk_stmt->execute();
            
            if ($chk_stmt->get_result()->num_rows === 0) {
                // 5. บันทึกลงตาราง notifications (เพิ่มชื่อคลังเข้าไปในข้อความ)
                $rp_format = "{$pd_name} (รหัส {$row['pd_gen_code']} | คลัง: {$wh_name}) คงเหลือ $qty";
                $insert_sql = "INSERT INTO notifications (type, related_id, rp_format, created_at) VALUES (?, ?, ?, NOW())";
                $ins_stmt = $connect->prepare($insert_sql);
                $ins_stmt->bind_param("sis", $type, $pd_id, $rp_format);
                
                if($ins_stmt->execute()) {
                    // Web Push (ส่งตอนจบคำขอ) ถึงเจ้าหน้าที่ที่มีเมนูจัดการสต็อก — เด้งแม้พับแอป
                    require_once __DIR__ . '/config_ctrl/web_push.php';
                    $lsAg = (string)$row['ag_id'];
                    $lsMe = (string)($_SESSION['sess_user_id_es'] ?? '');
                    wp_defer($connect, function ($db) use ($lsAg, $pd_id, $rp_format, $lsMe) {
                        wp_notify_agency_perm($db, $lsAg, 'stock_manage', [
                            'title' => '⚠️ สต็อกสินค้าเหลือน้อย', 'body' => $rp_format,
                            'url' => 'main.php#stock.php?pd_id=' . (int)$pd_id, 'tag' => 'low_stock-' . (int)$pd_id,
                        ], $lsMe);
                    });
                }
            }
        }
    }
}

// ตัวกรองหัวคอลัมน์ของรายงานรับเข้า (PO) / ปรับยอด (AD) — 1 เงื่อนไข => SQL (เฉพาะคอลัมน์ที่อนุญาต) เติมพารามิเตอร์ใน $types / $params
function stock_report_filter_sql($col, $c, &$types, &$params) {
    $textCols = ['doc_no' => 't.doc_no', 'details' => 't.details', 'user_id' => 't.user_id'];
    $ft = (string)($c['filterType'] ?? '');
    $type = (string)($c['type'] ?? '');
    if ($ft === 'text' && (isset($textCols[$col]) || $col === 'items')) {
        if ($type === 'blank' || $type === 'notBlank') {
            if ($col === 'items') return '';
            return $type === 'blank' ? "COALESCE({$textCols[$col]}, '') = ''" : "COALESCE({$textCols[$col]}, '') <> ''";
        }
        $v = trim((string)($c['filter'] ?? ''));
        if ($v === '') return '';
        $map = ['contains' => ['LIKE', "%$v%"], 'notContains' => ['NOT LIKE', "%$v%"], 'equals' => ['=', $v], 'notEqual' => ['<>', $v], 'startsWith' => ['LIKE', "$v%"], 'endsWith' => ['LIKE', "%$v"]];
        if (!isset($map[$type])) $type = 'contains';
        list($op, $val) = $map[$type];
        if ($col === 'items') {
            // เอกสารเดียวกัน (เลขที่เดียวกัน หรือแถวเดียวกันถ้าไม่มีเลขที่) มีสินค้า/คลังที่ตรงเงื่อนไข
            $neg = ($type === 'notContains' || $type === 'notEqual');
            $op2 = $neg ? ($type === 'notEqual' ? '=' : 'LIKE') : $op;
            array_push($params, $val, $val, $val);
            $types .= 'sss';
            return ($neg ? 'NOT ' : '') . "EXISTS (SELECT 1 FROM product_stock_transactions t2
                    LEFT JOIN tb_repair_product p2 ON p2.pd_id = t2.pd_id
                    LEFT JOIN tb_wh_stock w2 ON w2.id = t2.wh_id
                    WHERE t2.trans_type = t.trans_type AND ((COALESCE(t.doc_no, '') <> '' AND t2.doc_no = t.doc_no) OR t2.id = t.id)
                      AND (COALESCE(t2.snap_pd_code, p2.pd_gen_code) $op2 ? OR COALESCE(t2.snap_pd_name, p2.pd_details_head) $op2 ? OR COALESCE(t2.snap_wh_name, w2.wh_name) $op2 ?))";
        }
        $params[] = $val;
        $types .= 's';
        return "{$textCols[$col]} $op ?";
    }
    if ($ft === 'date' && $col === 'trans_date') {
        if ($type === 'blank') return 't.trans_date IS NULL';
        if ($type === 'notBlank') return 't.trans_date IS NOT NULL';
        $d1 = substr((string)($c['dateFrom'] ?? ''), 0, 10);
        $d2 = substr((string)($c['dateTo'] ?? ''), 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d1)) return '';
        if ($type === 'inRange' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d2)) { array_push($params, $d1, $d2); $types .= 'ss'; return 't.trans_date BETWEEN ? AND ?'; }
        $ops = ['equals' => '=', 'notEqual' => '<>', 'lessThan' => '<', 'greaterThan' => '>'];
        $params[] = $d1;
        $types .= 's';
        return 't.trans_date ' . ($ops[$type] ?? '=') . ' ?';
    }
    return '';
}

function generatePONumber($connect, $type, $ag_id) {
    // 1. กำหนด Prefix ตามประเภท: IN -> PO, ADJUST -> AD
    $prefix_code = ($type === 'IN') ? "RC" : "AJ";
    $prefix = $prefix_code . "-" . date('ym') . "-";

    // 2. ค้นหาเลขที่เอกสารล่าสุดที่ขึ้นต้นด้วย Prefix นี้ "และเป็นของหน่วยงานนี้"
    // ต้อง JOIN กับ tb_repair_product เพื่อเช็ค ag_id
    $sql = "SELECT MAX(CAST(SUBSTRING_INDEX(t.doc_no, '-', -1) AS UNSIGNED)) as max_num 
            FROM product_stock_transactions t
            INNER JOIN tb_repair_product p ON t.pd_id = p.pd_id
            WHERE t.doc_no LIKE ? AND p.ag_id = ?";
    
    $search_prefix = $prefix . "%";
    $stmt = $connect->prepare($sql);
    $stmt->bind_param("ss", $search_prefix, $ag_id); // Bind ag_id เพิ่ม
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    
    // 3. กำหนดลำดับถัดไป
    $next_num = ($row['max_num'] ?? 0) + 1;

    // 4. คืนค่าในรูปแบบ PO-YYMM-XXXX หรือ AD-YYMM-XXXX (เลข 4 หลัก)
    return $prefix . str_pad($next_num, 4, '0', STR_PAD_LEFT);
}


function generateProductCode($connect, $rps_id, $ag_id) { // เพิ่ม $ag_id
    // 1. ดึง rps_code มาเป็น prefix (เช่น AIR, ELE)
    $sql_prefix = "SELECT rps_code FROM tb_repair_system WHERE rps_id = ?";
    $stmt_p = $connect->prepare($sql_prefix);
    $stmt_p->bind_param("i", $rps_id);
    $stmt_p->execute();
    $res_p = $stmt_p->get_result();
    $row_p = $res_p->fetch_assoc();
    $prefix = (!empty($row_p['rps_code'])) ? $row_p['rps_code'] : 'PD';

    // 2. หาตัวเลขที่สูงที่สุดของสินค้าที่มี Prefix นี้ "และต้องเป็นของหน่วยงาน (ag_id) นี้เท่านั้น"
    $sql = "SELECT MAX(CAST(SUBSTRING_INDEX(pd_gen_code, '-', -1) AS UNSIGNED)) as max_num 
            FROM tb_repair_product 
            WHERE pd_gen_code LIKE ? AND ag_id = ?"; // เพิ่มเงื่อนไข ag_id
    
    $search_prefix = $prefix . "-%";
    $stmt = $connect->prepare($sql);
    $stmt->bind_param("ss", $search_prefix, $ag_id); // bind ag_id เพิ่มเข้าไป
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    
    $next_num = ($row['max_num'] ?? 0) + 1;

    // 3. กำหนดจำนวนหลัก (Padding)
    if ($next_num <= 999) {
        $pad_length = 4; 
    } else {
        $pad_length = strlen((string)$next_num);
    }

    return $prefix . "-" . str_pad($next_num, $pad_length, '0', STR_PAD_LEFT);
}

// --- การดำเนินการ CRUD ---

if ($action === 'check_info') {
    $pd_name = $_GET['name'] ?? '';
    $rps_id = $_GET['rps_id'] ?? null; // ID หมวดหมู่
    $ag_id_req = $_GET['ag_id'] ?? '';

    // 1. ค้นหาตามชื่อก่อน
    $stmt = $connect->prepare("SELECT pd_id, pd_gen_code FROM tb_repair_product WHERE pd_details_head = ? AND ag_id = ? LIMIT 1");
    $stmt->bind_param("ss", $pd_name, $ag_id_req);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($row = $res->fetch_assoc()) {
        // กรณีเจอสินค้าเดิม
        echo json_encode([
            'exists' => true,
            'pd_id' => $row['pd_id'],
            'code' => $row['pd_gen_code'],
            'message' => 'พบสินค้าเดิมในระบบ'
        ], JSON_UNESCAPED_UNICODE);
    } else {
        // กรณีไม่เจอ ให้ Generate รหัสใหม่ (เรียกใช้ Function เดิมที่มีอยู่)
        if ($rps_id) {
            $new_code = generateProductCode($connect, $rps_id, $ag_id_req); // ใช้ function ในไฟล์ handle_stock.php
            echo json_encode([
                'exists' => false,
                'code' => $new_code,
                'message' => 'ไม่พบชื่อนี้ ระบบจะสร้างรหัสสินค้าใหม่'
            ], JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode(['success' => false, 'message' => 'กรุณาระบุหมวดหมู่เพื่อสร้างรหัส']);
        }
    }
    exit;
}

if ($action === 'save_product') {
    mysqli_begin_transaction($connect);
    try {
        $pd_id = $input['pd_id'] ?? null;
        $pd_rps_id = $input['pd_rps_id'] ?? null;
        $wh_ids = $input['wh_ids'] ?? []; // รับ array ของ id คลัง [1, 2, ...]
        $ag_id = $input['ag_id'] ?? null;
        
        // ข้อมูลสต็อกพื้นฐาน
        $qty     = $input['qty'] ?? 0;
        $qty_all = $input['qty_all'] ?? $qty;
        $qty_min = $input['qty_min'] ?? 0;
        $ps_status = $input['ps_status'] ?? '0';

        // --- 1. ส่วนของการสร้างสินค้าใหม่ (กรณีไม่มี pd_id) ---
        if (!$pd_id) {
            if (!$pd_rps_id) {
                throw new Exception('ไม่พบข้อมูลประเภทสินค้า');
            }

            $pd_gen_code = generateProductCode($connect, $pd_rps_id, $ag_id);
            
            $sql_pd = "INSERT INTO tb_repair_product (
                pd_rps_id, pd_gen_code, pd_details_head, pd_details, 
                pd_brand, pd_model, pd_price, pd_unit, 
                pd_status, pd_user_ins, pd_user_upd, ag_id, pd_ins, pd_upd
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())";

            $stmt_pd = $connect->prepare($sql_pd);
            
            $pd_details_head = $input['pd_details_head'] ?? null;
            $pd_details      = $input['pd_details'] ?? null;
            $pd_brand        = $input['pd_brand'] ?? null;
            $pd_model        = $input['pd_model'] ?? null;
            $pd_price        = $input['pd_price'] ?? 0;
            $pd_unit         = $input['pd_unit'] ?? null;
            $pd_status       = '0';
            $pd_user_ins     = $input['user_id'] ?? 'system';
            $pd_user_upd     = $input['user_id'] ?? 'system';
            $ag_id           = $input['ag_id'] ?? null;

            $stmt_pd->bind_param("sssssdssssss", 
                $pd_rps_id, $pd_gen_code, $pd_details_head, $pd_details,
                $pd_brand, $pd_model, $pd_price, $pd_unit, 
                $pd_status, $pd_user_ins, $pd_user_upd, $ag_id
            );

            if (!$stmt_pd->execute()) {
                throw new Exception('ไม่สามารถบันทึกข้อมูลสินค้า: ' . $stmt_pd->error);
            }
            
            $pd_id = $connect->insert_id; // นำ ID ที่สร้างใหม่ไปใช้ต่อในการบันทึกสต็อก
        }

        // --- 2. ส่วนของการจัดการสต็อก (รองรับหลายคลัง) ---
        if (!empty($wh_ids) && is_array($wh_ids)) {
            $sql_stock = "INSERT INTO product_stocks (pd_id, wh_id, qty, qty_all, qty_min, ps_status) 
                          VALUES (?, ?, ?, ?, ?, ?) 
                          ON DUPLICATE KEY UPDATE 
                            qty = VALUES(qty), 
                            qty_all = VALUES(qty_all), 
                            qty_min = VALUES(qty_min),
                            ps_status = VALUES(ps_status)";
            
            $stmt_st = $connect->prepare($sql_stock);
            
            foreach ($wh_ids as $wh_id) {
                $stmt_st->bind_param("iiddds", $pd_id, $wh_id, $qty, $qty_all, $qty_min, $ps_status);
                if (!$stmt_st->execute()) {
                    throw new Exception('ไม่สามารถบันทึกสต็อกสำหรับคลัง ID ' . $wh_id . ': ' . $stmt_st->error);
                }
                checkAndNotifyLowStock($connect, $pd_id, $wh_id, $qty, $qty_min);
            }
        } elseif ($input['wh_id'] ?? null) { 
            $wh_id = $input['wh_id'];
            $sql_stock = "INSERT INTO product_stocks (pd_id, wh_id, qty, qty_all, qty_min, ps_status) 
                        VALUES (?, ?, ?, ?, ?, '0') 
                        ON DUPLICATE KEY UPDATE qty = qty + VALUES(qty), qty_all = VALUES(qty_all), qty_min = VALUES(qty_min)";
            $stmt_st = $connect->prepare($sql_stock);
            $stmt_st->bind_param("iiddd", $pd_id, $wh_id, $qty, $qty_all, $qty_min);
            $stmt_st->execute();
            checkAndNotifyLowStock($connect, $pd_id, $wh_id, $qty, $qty_min);
        }

        mysqli_commit($connect);
        echo json_encode([
            'success' => true, 
            'message' => 'บันทึกข้อมูลสินค้าและคลังสินค้าเรียบร้อยแล้ว',
            'pd_id' => $pd_id,
            'affected_warehouses' => count($wh_ids)
        ], JSON_UNESCAPED_UNICODE);

    } catch (Exception $e) {
        mysqli_rollback($connect);
        echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
    
} elseif ($action === 'get_all') {
    $ag_id = $_GET['ag_id'] ?? '';
    $wh_id = $_GET['wh_id'] ?? null;
    $search = $_GET['search'] ?? null;

    // --- ส่วนที่เพิ่มสำหรับ ag-Grid SSRM ---
    $startRow = isset($_GET['startRow']) ? (int)$_GET['startRow'] : 0;
    $endRow = isset($_GET['endRow']) ? (int)$_GET['endRow'] : 100;
    $limit = $endRow - $startRow; // คำนวณ Limit
    
    // รับ JSON String และแปลงเป็น Array
    $sortModel = isset($_GET['sortModel']) ? json_decode($_GET['sortModel'], true) : [];
    $filterModel = isset($_GET['filterModel']) ? json_decode($_GET['filterModel'], true) : [];

    // --- ส่วนที่แก้ไขที่ 1: สร้าง Mapping สำหรับ Column เพื่อป้องกัน SQL พังจาก Alias ---
    $columnMapping = [
        'wh_name' => 'w.wh_name',
        'rps_name' => 's.rps_name',
        'pd_qty' => 'ps.qty',
        'pd_qty_all' => 'ps.qty_all',
        'pd_qty_min' => 'ps.qty_min'
    ];

    try {
        // 1. สร้างเงื่อนไข WHERE พื้นฐาน
        $whereSql = " WHERE p.ag_id = ? ";
        $params = [$ag_id];
        $types = "s";

        // เงื่อนไขจาก Warehouse
        if (!empty($wh_id) && $wh_id !== 'all') {
            $whereSql .= " AND ps.wh_id = ? ";
            $params[] = $wh_id;
            $types .= "s";
        }

        // เงื่อนไขจาก Search Box
        if (!empty($search)) {
            $whereSql .= " AND (p.pd_gen_code LIKE ? OR p.pd_details_head LIKE ?)";
            $searchTerm = "%$search%";
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $types .= "ss";
        }

        // เงื่อนไขจาก Filter ของ ag-Grid (Column Filters)
        if (!empty($filterModel)) {
            foreach ($filterModel as $colId => $filter) {
                // แปลง colId เป็นชื่อ Column ใน DB ที่แท้จริง
                $dbColumn = $columnMapping[$colId] ?? $colId;
                
                // จัดการกรณี Set Filter
                if ($filter['filterType'] === 'set') {
                    $setValues = $filter['values']; 
                    if (!empty($setValues)) {
                        $placeholders = implode(',', array_fill(0, count($setValues), '?'));
                        $whereSql .= " AND $dbColumn IN ($placeholders) ";
                        
                        foreach ($setValues as $val) {
                            $params[] = $val;
                            $types .= "s";
                        }
                    }
                }
                // จัดการกรณี Text Filter
                elseif ($filter['filterType'] === 'text') {
                    $whereSql .= " AND $dbColumn LIKE ? ";
                    $params[] = "%" . $filter['filter'] . "%";
                    $types .= "s";
                }
            }
        }

        // --- ส่วนที่แก้ไขที่ 2: เพิ่ม JOIN ตาราง s ให้ครบถ้วนเหมือน Query หลัก ---
        // 2. Query เพื่อนับจำนวนรายการทั้งหมด (Total Count)
        $sqlCount = "SELECT COUNT(*) as total_count 
                     FROM tb_repair_product p
                     INNER JOIN product_stocks ps ON p.pd_id = ps.pd_id
                     INNER JOIN tb_wh_stock w ON ps.wh_id = w.id
                     INNER JOIN tb_repair_system s ON p.pd_rps_id = s.rps_id
                     $whereSql";
        
        $stmtCount = $connect->prepare($sqlCount);
        
        // --- ส่วนที่แก้ไขที่ 3: ดักจับ Error หาก Prepare SQL ไม่ผ่าน ---
        if (!$stmtCount) {
            throw new Exception("SQL Count Error: " . $connect->error);
        }
        
        $stmtCount->bind_param($types, ...$params);
        $stmtCount->execute();
        $totalRows = $stmtCount->get_result()->fetch_assoc()['total_count'];

        // 3. จัดการเรื่อง Sorting
        $orderSql = " ORDER BY p.pd_id DESC"; // Default Sort
        if (!empty($sortModel)) {
            $sort = $sortModel[0]; 
            $col = $sort['colId'];
            $dir = ($sort['sort'] === 'asc') ? 'ASC' : 'DESC';
            
            // ใช้ Mapping เพื่อหาชื่อ Column จริง
            $sortDbColumn = $columnMapping[$col] ?? $col; 
            $orderSql = " ORDER BY $sortDbColumn $dir";
        }

        // 4. Query เพื่อดึงข้อมูลจริง พร้อม LIMIT และ OFFSET
        $sql = "SELECT 
                    p.*, 
                    ps.qty as pd_qty, 
                    ps.qty_all as pd_qty_all, 
                    ps.qty_min as pd_qty_min, 
                    ps.wh_id, ps.id as ps_id, 
                    p.pd_rps_id,
                    ps.ps_status, 
                    s.rps_name,
                    w.wh_name 
                FROM tb_repair_product p
                INNER JOIN product_stocks ps ON p.pd_id = ps.pd_id
                INNER JOIN tb_wh_stock w ON ps.wh_id = w.id
                INNER JOIN tb_repair_system s ON p.pd_rps_id = s.rps_id
                $whereSql $orderSql LIMIT ? OFFSET ?";
        
        // เพิ่ม Parameter สำหรับ LIMIT และ OFFSET
        $params[] = $limit;
        $params[] = $startRow;
        $types .= "ii";

        $stmt = $connect->prepare($sql);
        
        // --- ดักจับ Error หาก Prepare SQL หลักไม่ผ่าน ---
        if (!$stmt) {
            throw new Exception("SQL Data Error: " . $connect->error);
        }

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $data = [];
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }

        // 5. ส่ง JSON กลับไป
        echo json_encode([
            'success' => true, 
            'data' => $data, 
            'total' => (int)$totalRows 
        ], JSON_UNESCAPED_UNICODE);

    } catch (Exception $e) {
        // ส่ง Error กลับไปที่ Client เพื่อให้ Debug ง่ายขึ้น
        echo json_encode([
            'success' => false, 
            'message' => $e->getMessage()
        ], JSON_UNESCAPED_UNICODE);
    }
    exit;

} elseif ($action === 'get_product_detail') {
    $pd_id = $_GET['pd_id'];
    $wh_id = $_GET['wh_id'] ?? null;
    
    $sql = "SELECT p.*, 
                   ps.qty as pd_qty, 
                   ps.qty_all as pd_qty_all, 
                   ps.qty_min as pd_qty_min,
                   (SELECT GROUP_CONCAT(wh_id) FROM product_stocks WHERE pd_id = p.pd_id) as wh_list 
            FROM tb_repair_product p 
            LEFT JOIN product_stocks ps ON p.pd_id = ps.pd_id AND ps.wh_id = ? 
            WHERE p.pd_id = ? 
            LIMIT 1";
            
    $stmt = $connect->prepare($sql);
    
    if ($stmt) {
        $stmt->bind_param("ii", $wh_id, $pd_id);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        
        if ($res) {
            $res['wh_ids'] = $res['wh_list'] ? explode(',', $res['wh_list']) : [];
            $res['pd_qty'] = $res['pd_qty'] ?? 0;
            $res['pd_qty_all'] = $res['pd_qty_all'] ?? 0;
            $res['pd_qty_min'] = $res['pd_qty_min'] ?? 0;

            echo json_encode(['success' => true, 'data' => $res], JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode(['success' => false, 'message' => 'ไม่พบข้อมูลสินค้า']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'SQL Error: ' . $connect->error]);
    }
    exit;

} elseif ($action === 'update') {
    mysqli_begin_transaction($connect);
    try {
        $pd_id = $input['pd_id'] ?? null;
        $target_wh_id = $input['wh_id'] ?? null; // ID คลังที่เลือกเปิดขึ้นมาแก้ไข (ส่วนที่ 2)

        if (!$pd_id) {
            throw new Exception('ไม่พบรหัสสินค้า (pd_id) ที่ต้องการแก้ไข');
        }

        // --- ส่วนที่ 1: อัปเดตข้อมูลพื้นฐาน (มีผลกับทุกข้อมูลสินค้า) ---
        $pd_rps_id       = $input['pd_rps_id'] ?? null;
        $pd_details_head = $input['pd_details_head'] ?? null;
        $pd_details      = $input['pd_details'] ?? null;
        $pd_model        = $input['pd_model'] ?? null;
        $pd_price        = $input['pd_price'] ?? 0;
        $pd_unit         = $input['pd_unit'] ?? null;
        $pd_user_upd     = $input['pd_user_upd'] ?? 'system';
        $pd_upd_now      = date('Y-m-d H:i:s');

        // หมายเหตุ: เอา pd_brand และ pd_status ออกตามที่ UI แสดงล่าสุด
        $sql_pd = "UPDATE tb_repair_product SET 
                    pd_rps_id = ?, pd_details_head = ?, pd_details = ?, 
                    pd_model = ?, pd_price = ?, pd_unit = ?, 
                    pd_user_upd = ?, pd_upd = ?
                WHERE pd_id = ?";

        $stmt_pd = $connect->prepare($sql_pd);
        $stmt_pd->bind_param("ssssdsssi", 
            $pd_rps_id, $pd_details_head, $pd_details, 
            $pd_model, $pd_price, $pd_unit, 
            $pd_user_upd, $pd_upd_now, $pd_id
        );

        if (!$stmt_pd->execute()) {
            throw new Exception('ไม่สามารถแก้ไขข้อมูลสินค้าพื้นฐาน: ' . $stmt_pd->error);
        }

        // --- ส่วนที่ 2: การจัดการคลังสินค้าและจำนวนสต็อก ---
        $wh_ids_new = $input['wh_ids'] ?? []; // รายการคลังทั้งหมดที่เลือกเก็บไว้
        $qty        = $input['qty'] ?? 0;
        $qty_all    = $input['qty_all'] ?? 0;
        $qty_min    = $input['qty_min'] ?? 0;
        $ps_status    = $input['ps_status'];

        // 2.1 ดึงรายการคลังสินค้าเดิมที่มีอยู่ในฐานข้อมูล
        $sql_old_wh = "SELECT wh_id FROM product_stocks WHERE pd_id = ?";
        $stmt_old = $connect->prepare($sql_old_wh);
        $stmt_old->bind_param("i", $pd_id);
        $stmt_old->execute();
        $res_old = $stmt_old->get_result();
        $wh_ids_old = [];
        while ($row = $res_old->fetch_assoc()) {
            $wh_ids_old[] = (int)$row['wh_id'];
        }

        // 2.2 คลังที่ต้อง "ลบออก"
        $wh_to_delete = array_diff($wh_ids_old, $wh_ids_new);
        if (!empty($wh_to_delete)) {
            $placeholders = implode(',', array_fill(0, count($wh_to_delete), '?'));
            $sql_del = "DELETE FROM product_stocks WHERE pd_id = ? AND wh_id IN ($placeholders)";
            $stmt_del = $connect->prepare($sql_del);
            $types = 'i' . str_repeat('i', count($wh_to_delete));
            $stmt_del->bind_param($types, $pd_id, ...$wh_to_delete);
            $stmt_del->execute();
        }

        // 2.3 คลังที่ต้อง "เพิ่มใหม่" 
        // (ถ้าเพิ่มใหม่ จะใช้ค่า qty, qty_all, qty_min ที่กรอกมาเป็นค่าเริ่มต้น)
        $wh_to_add = array_diff($wh_ids_new, $wh_ids_old);
        if (!empty($wh_to_add)) {
            $sql_ins = "INSERT INTO product_stocks (pd_id, wh_id, qty, qty_all, qty_min, ps_status) VALUES (?, ?, ?, ?, ?, ?)";
            $stmt_ins = $connect->prepare($sql_ins);
            foreach ($wh_to_add as $wh_id) {
                $stmt_ins->bind_param("iiiiis", $pd_id, $wh_id, $qty, $qty_all, $qty_min, $ps_status);
                $stmt_ins->execute();
                // แจ้งเตือนของคลังที่เพิ่งเพิ่ม ไม่ใช่คลังที่กำลังแก้ไขอยู่
                checkAndNotifyLowStock($connect, $pd_id, $wh_id, $qty, $qty_min);
            }
        }

        // 2.4 อัปเดตข้อมูลสต็อก (เจาะจงคลังที่กำลังแก้ไข)
        // ตรวจสอบว่า target_wh_id ยังอยู่ในลิสต์ที่เลือก และมีค่าส่งมา
        if ($target_wh_id && in_array($target_wh_id, $wh_ids_new)) {
            $sql_upd_st = "UPDATE product_stocks 
                           SET qty = ?, qty_all = ?, qty_min = ? 
                           WHERE pd_id = ? AND wh_id = ?";
            $stmt_upd_st = $connect->prepare($sql_upd_st);
            // d=double/decimal, i=integer
            $stmt_upd_st->bind_param("iiiii", $qty, $qty_all, $qty_min, $pd_id, $target_wh_id);
            $stmt_upd_st->execute();
            checkAndNotifyLowStock($connect, $pd_id, $target_wh_id, $qty, $qty_min);
        }

        mysqli_commit($connect);
        $response['success'] = true;
        $response['message'] = 'บันทึกการแก้ไขเรียบร้อยแล้ว';

    } catch (Exception $e) {
        mysqli_rollback($connect);
        $response['success'] = false;
        $response['message'] = $e->getMessage();
    }

} elseif ($action === 'update_status') {
    // รับข้อมูล ps_id (ID ของแถวใน product_stocks) และสถานะใหม่
    $ps_id      = $input['ps_id'] ?? null; 
    $new_status = $input['ps_status'] ?? '0'; 

    if (!$ps_id) {
        $response['message'] = 'ไม่พบรหัสสต็อก (ps_id) ที่ต้องการอัปเดต';
    } else {
        // อัปเดตเฉพาะ ps_status ในตาราง product_stocks
        $sql = "UPDATE product_stocks SET ps_status = ? WHERE id = ?";
        $stmt = $connect->prepare($sql);

        if ($stmt) {
            $stmt->bind_param("si", $new_status, $ps_id);

            if ($stmt->execute()) {
                $response['success'] = true;
                $response['message'] = 'อัปเดตสถานะคลังสินค้าเรียบร้อยแล้ว';
                $response['ps_id']   = $ps_id;
                $response['new_status'] = $new_status;
            } else {
                $response['message'] = 'เกิดข้อผิดพลาดในการอัปเดต: ' . $stmt->error;
            }
            $stmt->close();
        } else {
            $response['message'] = 'Prepare statement failed: ' . $connect->error;
        }
    }

} elseif ($action === 'stock_receive') {
    mysqli_begin_transaction($connect);
    try {
        $items = $input['items'] ?? [];
        $doc_no = trim($input['doc_no'] ?? '');
        $ag_id = $input['ag_id'] ?? null;

        if (empty($doc_no)) {
            $doc_no = generatePONumber($connect, 'IN', $ag_id);
        }

        $trans_date = $input['date'] ?? date('Y-m-d');
        $remark = $input['remark'] ?? '';
        $user_id = $input['user_id'] ?? 'system';

        if (!is_array($items) || count($items) === 0) {
            throw new Exception('ไม่พบรายการสินค้าที่ต้องการรับเข้า');
        }

        $filteredItems = [];
        foreach ($items as $i => $item) {
            $ps_id = isset($item['ps_id']) ? (int)$item['ps_id'] : 0;
            $qty_in = isset($item['qty']) ? (int)$item['qty'] : 0;

            if ($ps_id > 0 && $qty_in > 0) {
                $filteredItems[] = [
                    'ps_id' => $ps_id,
                    'qty' => $qty_in
                ];
            }
        }

        if (count($filteredItems) === 0) {
            throw new Exception('ไม่พบรายการสินค้าที่ต้องการรับเข้าที่มี ps_id และ qty ถูกต้อง');
        }

        $sql_get_info = "
            SELECT ps.pd_id, ps.wh_id, ps.qty, ps.qty_min,
                   p.pd_details_head, p.pd_gen_code, p.pd_price, p.pd_unit,
                   p.pd_rps_id, p.pd_model, w.wh_name
            FROM product_stocks ps
            LEFT JOIN tb_repair_product p ON ps.pd_id = p.pd_id
            LEFT JOIN tb_wh_stock w ON ps.wh_id = w.id
            WHERE ps.id = ?
        ";
        $sql_update = "UPDATE product_stocks SET qty = qty + ? WHERE id = ?";
        $sql_log = "INSERT INTO product_stock_transactions
            (pd_id, ag_id, wh_id, trans_type, qty_change, qty_balance, doc_no, trans_date, details, user_id,
             snap_pd_name, snap_pd_code, snap_job_type, snap_model_type, snap_price, snap_unit, snap_wh_name, created_at)
            VALUES (?, ?, ?, 'IN', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";

        $stmt_get = $connect->prepare($sql_get_info);
        $stmt_upd = $connect->prepare($sql_update);
        $stmt_log = $connect->prepare($sql_log);

        if (!$stmt_get || !$stmt_upd || !$stmt_log) {
            throw new Exception('เตรียมคำสั่ง SQL ไม่สำเร็จ');
        }

        foreach ($filteredItems as $item) {
            $ps_id = $item['ps_id'];
            $qty_in = $item['qty'];

            $stmt_get->bind_param("i", $ps_id);
            $stmt_get->execute();
            $res = $stmt_get->get_result();

            if (!($row = $res->fetch_assoc())) {
                throw new Exception("ไม่พบข้อมูล product_stocks id = {$ps_id}");
            }

            $pd_id = $row['pd_id'];
            $wh_id = $row['wh_id'];
            $current_qty = (int)$row['qty'];
            $stock_qty_min = (int)$row['qty_min'];

            $snap_pd_name    = $row['pd_details_head'];
            $snap_pd_code    = $row['pd_gen_code'];
            $snap_job_type   = $row['pd_rps_id'];
            $snap_model_type = $row['pd_model'];
            $snap_price      = $row['pd_price'] ?? 0;
            $snap_unit       = $row['pd_unit'];
            $snap_wh_name    = $row['wh_name'];

            $stmt_upd->bind_param("ii", $qty_in, $ps_id);
            if (!$stmt_upd->execute()) {
                throw new Exception("Error Update Stock ID: {$ps_id}");
            }

            $new_balance = $current_qty + $qty_in;

            $stmt_log->bind_param(
				"isiiissssssssdss",
				$pd_id, $ag_id, $wh_id, $qty_in, $new_balance, $doc_no, $trans_date, $remark, $user_id,
				$snap_pd_name, $snap_pd_code, $snap_job_type, $snap_model_type, $snap_price, $snap_unit, $snap_wh_name
			);

            if (!$stmt_log->execute()) {
                throw new Exception("Error Insert Log Stock ID: {$ps_id} -> " . $stmt_log->error);
            }
            // ใช้ยอดคงเหลือหลังรับเข้า + จุดสั่งซื้อขั้นต่ำของคลังนั้นจริง ๆ
            checkAndNotifyLowStock($connect, $pd_id, $wh_id, $new_balance, $stock_qty_min);
            rh_check_arrivals($connect, $pd_id, $wh_id);   // งานซ่อมที่พักรออะไหล่นี้
        }

        mysqli_commit($connect);
        echo json_encode([
            'success' => true,
            'message' => 'บันทึกรับเข้าสินค้าเรียบร้อยแล้ว',
            'doc_no' => $doc_no
        ], JSON_UNESCAPED_UNICODE);

    } catch (Exception $e) {
        mysqli_rollback($connect);
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage(),
            'debug_items' => $input['items'] ?? null
        ], JSON_UNESCAPED_UNICODE);
    }
    exit;

} elseif ($action === 'stock_adjust') {
    mysqli_begin_transaction($connect);
    try {
        $items = $input['items'] ?? []; 
        $doc_no = $input['doc_no'] ?? '';
        $ag_id = $input['ag_id'] ?? null;
        if (empty($doc_no)) {
            $doc_no = generatePONumber($connect, 'ADJUST', $ag_id);
        }
        $trans_date = $input['date'] ?? date('Y-m-d');
        $remark = $input['remark'] ?? '';
        $user_id = $input['user_id'] ?? 'system';

        if (empty($items)) {
            throw new Exception('ไม่พบรายการสินค้าที่ต้องการปรับยอด');
        }

        // ดึงข้อมูลหลัก (Master Data) ของสินค้า เพื่อใช้ทำ Snapshot
        $sql_get_info = "
            SELECT ps.pd_id, ps.wh_id, ps.qty, ps.qty_min,
                   p.pd_details_head, p.pd_gen_code, p.pd_price, p.pd_unit,
                   p.pd_rps_id, p.pd_model, w.wh_name
            FROM product_stocks ps
            LEFT JOIN tb_repair_product p ON ps.pd_id = p.pd_id
            LEFT JOIN tb_wh_stock w ON ps.wh_id = w.id
            WHERE ps.id = ?
        ";
        $sql_update = "UPDATE product_stocks SET qty = ? WHERE id = ?";
        
        // เพิ่มฟิลด์ ag_id, snap_job_type, snap_model_type ใน INSERT
        $sql_log = "INSERT INTO product_stock_transactions
					(pd_id, ag_id, wh_id, trans_type, qty_change, qty_balance, doc_no, trans_date, details, user_id,
					 snap_pd_name, snap_pd_code, snap_job_type, snap_model_type, snap_price, snap_unit, snap_wh_name, created_at)
					VALUES (?, ?, ?, 'ADJUST', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";

        $stmt_get = $connect->prepare($sql_get_info);
        $stmt_upd = $connect->prepare($sql_update);
        $stmt_log = $connect->prepare($sql_log);

        foreach ($items as $item) {
            $ps_id = $item['ps_id'];
            $new_qty = (int)$item['qty']; 

            $stmt_get->bind_param("i", $ps_id);
            $stmt_get->execute();
            $res = $stmt_get->get_result();
            if ($row = $res->fetch_assoc()) {
                $pd_id = $row['pd_id'];
                $wh_id = $row['wh_id'];
                $old_qty = (int)$row['qty'];
                $stock_qty_min = (int)$row['qty_min'];

                // --- ค่า Snapshot ที่ดึงมา ณ เวลาที่มีการทำรายการ ---
                $snap_pd_name    = $row['pd_details_head'];
                $snap_pd_code    = $row['pd_gen_code'];
                $snap_job_type   = $row['pd_rps_id']; // ประเภทงาน (หมวดหมู่)
                $snap_model_type = $row['pd_model'];  // รุ่น/ชนิด
                $snap_price      = $row['pd_price'] ?? 0;
                $snap_unit       = $row['pd_unit'];
                $snap_wh_name    = $row['wh_name'];

                $diff = $new_qty - $old_qty; 

                // 2. อัปเดตยอดใหม่
                $stmt_upd->bind_param("ii", $new_qty, $ps_id);
                if (!$stmt_upd->execute()) {
                    throw new Exception("Error Update Stock ID: $ps_id");
                }

                // 3. บันทึกประวัติ (Log) พร้อม Snapshot และ ag_id
                // Types (16 ตัว): isiiisssssssssds
                $stmt_log->bind_param("isiiissssssssdss", 
                    $pd_id, $ag_id, $wh_id, $diff, $new_qty, $doc_no, $trans_date, $remark, $user_id,
                    $snap_pd_name, $snap_pd_code, $snap_job_type, $snap_model_type, $snap_price, $snap_unit, $snap_wh_name
                );
                
                if (!$stmt_log->execute()) {
                    throw new Exception("Error Insert Log Stock ID: $ps_id -> " . $stmt_log->error);
                }
                // ใช้ยอดหลังปรับ + จุดสั่งซื้อขั้นต่ำของคลังนั้นจริง ๆ
                checkAndNotifyLowStock($connect, $pd_id, $wh_id, $new_qty, $stock_qty_min);
                if ($diff > 0) rh_check_arrivals($connect, $pd_id, $wh_id);   // งานซ่อมที่พักรออะไหล่นี้
            }
        }

        mysqli_commit($connect);
        echo json_encode(['success' => true, 'message' => 'ปรับปรุงยอดสต็อกเรียบร้อยแล้ว'], JSON_UNESCAPED_UNICODE);

    } catch (Exception $e) {
        mysqli_rollback($connect);
        echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;

// --- ดึงรายงาน (Report) ---
} elseif ($action === 'get_report') {
    $type       = $_GET['type'] ?? 'IN'; 
    $ag_id      = $_GET['ag_id'] ?? '';
    $search     = $_GET['search'] ?? '';      // สำหรับค้นหา เลขที่เอกสาร, รหัสสินค้า, ชื่อสินค้า
    $start_date = $_GET['start_date'] ?? '';  // วันที่เริ่มต้น (YYYY-MM-DD)
    $end_date   = $_GET['end_date'] ?? '';    // วันที่สิ้นสุด (YYYY-MM-DD)
    
    // 1. สร้าง Base SQL
    // ใช้ฟังก์ชัน COALESCE เพื่อดึงข้อมูล Snapshot ก่อน ถ้าข้อมูลเก่ายังไม่มี Snapshot ให้ดึงจากข้อมูลปัจจุบันแทน
    $sql = "SELECT t.*, 
                   COALESCE(t.snap_pd_code, p.pd_gen_code) AS pd_gen_code, 
                   COALESCE(t.snap_pd_name, p.pd_details_head) AS pd_details_head, 
                   COALESCE(t.snap_unit, p.pd_unit) AS pd_unit, 
                   COALESCE(t.snap_wh_name, w.wh_name) AS wh_name 
            FROM product_stock_transactions t
            LEFT JOIN tb_repair_product p ON t.pd_id = p.pd_id
            LEFT JOIN tb_wh_stock w ON t.wh_id = w.id
            WHERE t.trans_type = ? AND p.ag_id = ?";

    // รายการพารามิเตอร์สำหรับ bind_param
    $params = [$type, $ag_id];
    $types = "ss";

    // 2. เพิ่มเงื่อนไขการค้นหาด้วย Keyword
    // รองรับการค้นหาจากทั้งข้อมูล Snapshot และ Master Data
    if (!empty($search)) {
        $sql .= " AND (t.doc_no LIKE ? 
                  OR COALESCE(t.snap_pd_code, p.pd_gen_code) LIKE ? 
                  OR COALESCE(t.snap_pd_name, p.pd_details_head) LIKE ? 
                  OR t.details LIKE ?)";
        $searchParam = "%$search%";
        array_push($params, $searchParam, $searchParam, $searchParam, $searchParam);
        $types .= "ssss";
    }

    // 3. เพิ่มเงื่อนไขช่วงวันที่
    if (!empty($start_date) && !empty($end_date)) {
        $sql .= " AND t.trans_date BETWEEN ? AND ?";
        array_push($params, $start_date, $end_date);
        $types .= "ss";
    } elseif (!empty($start_date)) {
        $sql .= " AND t.trans_date >= ?";
        array_push($params, $start_date);
        $types .= "s";
    } elseif (!empty($end_date)) {
        $sql .= " AND t.trans_date <= ?";
        array_push($params, $end_date);
        $types .= "s";
    }

    // 4. ตัวกรองที่หัวคอลัมน์ (ag-Grid filterModel) — รายการสินค้า: แสดงทั้งเอกสารที่มีสินค้าตรงเงื่อนไข
    $fm = json_decode((string)($_GET['filter'] ?? ''), true);
    if (is_array($fm)) {
        foreach ($fm as $col => $f) {
            if (!is_array($f)) continue;
            $conds = isset($f['conditions']) && is_array($f['conditions']) ? $f['conditions'] : [$f];
            $join = (isset($f['operator']) && strtoupper($f['operator']) === 'OR') ? ' OR ' : ' AND ';
            $parts = [];
            foreach ($conds as $c) {
                $part = stock_report_filter_sql((string)$col, $c, $types, $params);
                if ($part !== '') $parts[] = $part;
            }
            if ($parts) $sql .= ' AND (' . implode($join, $parts) . ')';
        }
    }

    // 5. เรียงตามหัวคอลัมน์ (ค่าเริ่มต้น: วันที่ล่าสุดก่อน) — เรียงแถวก่อนจัดกลุ่มตามเลขที่เอกสาร ลำดับกลุ่มจึงตามที่เลือก
    $sortCols = ['doc_no' => 't.doc_no', 'trans_date' => 't.trans_date', 'details' => 't.details', 'user_id' => 't.user_id'];
    $order = [];
    foreach ((array)json_decode((string)($_GET['sort'] ?? ''), true) as $so) {
        $cid = is_array($so) ? (string)($so['colId'] ?? '') : '';
        if (isset($sortCols[$cid])) $order[] = $sortCols[$cid] . (strtolower((string)($so['sort'] ?? '')) === 'desc' ? ' DESC' : ' ASC');
    }
    $sql .= ' ORDER BY ' . ($order ? implode(', ', $order) . ', t.id DESC' : 't.trans_date DESC, t.id DESC');

    $stmt = $connect->prepare($sql);
    
    // ทำ Dynamic Binding
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    $groupedData = [];

    while($row = $result->fetch_assoc()) {
        $groupKey = (!empty($row['doc_no'])) 
                    ? $row['doc_no'] 
                    : $row['trans_date'] . "_" . md5($row['details']);

        if (!isset($groupedData[$groupKey])) {
            $groupedData[$groupKey] = [
                "trans_type" => $row['trans_type'],
                "doc_no"     => $row['doc_no'],
                "trans_date" => $row['trans_date'],
                "details"    => $row['details'],
                "user_id"    => $row['user_id'],
                "items"      => []
            ];
        }

        $groupedData[$groupKey]['items'][] = [
            "id"              => $row['id'],
            "pd_id"           => $row['pd_id'],
            "wh_id"           => $row['wh_id'],
            "qty_change"      => $row['qty_change'],
            "qty_balance"     => $row['qty_balance'],
            "details"         => $row['details'],
            "user_id"         => $row['user_id'],
            "created_at"      => $row['created_at'],
            // คืนค่าที่มาจาก COALESCE ทำให้ได้ Snapshot (ถ้ามี)
            "pd_gen_code"     => $row['pd_gen_code'],
            "pd_details_head" => $row['pd_details_head'],
            "pd_unit"         => $row['pd_unit'],
            "wh_name"         => $row['wh_name']
        ];
    }
    
    $finalData = array_values($groupedData);

    echo json_encode([
        'success' => true, 
        'data'    => $finalData, 
        'total'   => count($finalData) 
    ], JSON_UNESCAPED_UNICODE);
    exit;

} elseif ($action === 'get_next_po') {
    try {
        $ag_id = $_GET['ag_id'] ?? '';
        $type = $_GET['type'] ?? 'IN';
        if (empty($ag_id)) {
             throw new Exception('กรุณาระบุหน่วยงาน (ag_id)');
        }
        $next_po = generatePONumber($connect, $type, $ag_id);
        echo json_encode(['success' => true, 'next_po' => $next_po]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

if (isset($connect)) mysqli_close($connect);
echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);