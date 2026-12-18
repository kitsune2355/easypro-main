<?php require_once __DIR__ . '/config_ctrl/view_as_guard.php'; /* Super Admin ดูในมุมมองผู้ใช้ = อ่านอย่างเดียว */
set_time_limit(120); // อนุญาตให้ Script รันได้สูงสุด 120 วินาที (2 นาที)

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include 'config_ctrl/connect.php';

// หน่วยงานจาก session (ใช้กับ action ใหม่ list / filters) แล้วปลดล็อก session ทันทีไม่ให้คำขออื่นรอ
@session_start();
$SESS_AG = (string)($_SESSION['sess_user_agency'] ?? '');
session_write_close();

if (mysqli_connect_errno()) {
    http_response_code(500); 
    echo json_encode(['success' => false, 'error' => 'Database connection failed'], JSON_UNESCAPED_UNICODE);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS"); 
header("Access-Control-Allow-Headers: Content-Type"); 

date_default_timezone_set('Asia/Bangkok'); 

require_once 'pm_plan_functions.php';

$action = isset($_GET['action']) ? $_GET['action'] : (isset($_POST['action']) ? $_POST['action'] : null); 
$response = ['success' => false, 'data' => []];

if (!$action) {
    echo json_encode(['success' => false, 'error' => 'ไม่ระบุการดำเนินการ (action)'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'save') {
    $input = json_decode(file_get_contents('php://input'), true);
    
    $contract_start = $input['contract_start'] ?? null;
    $contract_end = $input['contract_end'] ?? null;
    $ag_id = $input['ag_id'] ?? null;
    $mac_type = $input['mac_type'] ?? null;
    $user_id = $input['user_id'] ?? null;

    if (!$contract_start || !$contract_end || empty($input['machines'])) {
        echo json_encode(['success' => false, 'error' => 'ข้อมูลสัญญาหรือเครื่องจักรไม่ครบถ้วน'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $holidays = getHolidays($connect, $ag_id);

    mysqli_begin_transaction($connect);
    try {
        // เตรียม Statement ล่วงหน้าเพื่อประสิทธิภาพ
        $sql_plan = "INSERT INTO pm_plans (ag_id, mac_type_id, machine_id, checksheet_id, frequency, alert_value, days_config, status, start_date, next_date, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, NOW())";
        $stmt_plan = mysqli_prepare($connect, $sql_plan);

        $sql_ev = "INSERT INTO pm_plan_events (ag_id, plan_id, machine_id, mac_type_id, checksheet_id, event_date, status) VALUES (?, ?, ?, ?, ?, ?, 0)";
        $stmt_ev = mysqli_prepare($connect, $sql_ev);

        foreach ($input['machines'] as $machine) {
            $machine_id = $machine['id']; 

            foreach ($input['checksheets'] as $index => $cs) {
                $chk_id = $cs['id'];
                $freq = $cs['freqValue'] ?? '';
                $daysArray = $cs['days'] ?? [];
                $days_config_json = json_encode($daysArray, JSON_UNESCAPED_UNICODE);
                $alertValue = $cs['alertValue'] ?? '';
                
                $date_key = "startDate_" . $index;
                $start_date = !empty($machine[$date_key]) ? $machine[$date_key] : null;

                if (!$start_date) continue;

                // 1. บันทึกแผนหลักลง pm_plans
                $next_date = calculateNextPMDate($start_date, $freq, $daysArray, $holidays);
                mysqli_stmt_bind_param($stmt_plan, "ssssssssss", $ag_id, $mac_type, $machine_id, $chk_id, $freq, $alertValue, $days_config_json, $start_date, $next_date, $user_id);
                
                if (!mysqli_stmt_execute($stmt_plan)) {
                    throw new Exception("ไม่สามารถบันทึกแผนได้: " . mysqli_error($connect));
                }
                $plan_id = mysqli_insert_id($connect);

                // 2. สร้างรายการ Event ลงใน pm_plan_events ตลอดอายุสัญญา
                $current_event_date = $start_date;
                while ($current_event_date && $current_event_date <= $contract_end) {
                    // บันทึกเฉพาะวันที่อยู่ภายในช่วงสัญญา
                    if ($current_event_date >= $contract_start) {
                        mysqli_stmt_bind_param($stmt_ev, "sissss", $ag_id, $plan_id, $machine_id, $mac_type, $chk_id, $current_event_date);
                        if (!mysqli_stmt_execute($stmt_ev)) {
                            throw new Exception("ไม่สามารถบันทึก Event ได้: " . mysqli_error($connect));
                        }
                    }

                    // คำนวณวันถัดไป
                    $next_ev = calculateNextPMDate($current_event_date, $freq, $daysArray, $holidays);
                    
                    // ป้องกัน Loop ไม่สิ้นสุด
                    if (!$next_ev || $next_ev <= $current_event_date) break; 
                    
                    $current_event_date = $next_ev;
                }
            }
        }
        
        mysqli_stmt_close($stmt_plan);
        mysqli_stmt_close($stmt_ev);
        mysqli_commit($connect);
        
        echo json_encode(['success' => true]);
        
    } catch (Exception $e) {
        mysqli_rollback($connect);
        echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

elseif ($action === 'update') {
    $input = json_decode(file_get_contents('php://input'), true);
    
    $plan_id = $input['id'] ?? null;
    $ag_id = $input['ag_id'] ?? null;
    $next_date_ui = $input['nextDate'] ?? null; 
    $contract_end = $input['contract_end'] ?? null;
    $freq = $input['freq'] ?? null;
    $daysArray = $input['days'] ?? [];
    $alert_value = $input['alert'] ?? '';

    if (!$plan_id || !$next_date_ui || !$contract_end) {
        echo json_encode(['success' => false, 'error' => 'ข้อมูลสำหรับการอัปเดตไม่ครบถ้วน'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $holidays = getHolidays($connect, $ag_id);

    mysqli_begin_transaction($connect);
    try {
        // 1. ดึงข้อมูล Metadata จากแผนหลักมาเตรียมไว้
        $machine_id = '';
        $mac_type_id = '';
        $checksheet_id = '';
        
        $sql_get_plan = "SELECT machine_id, mac_type_id, checksheet_id FROM pm_plans WHERE id = ?";
        $stmt_get_plan = mysqli_prepare($connect, $sql_get_plan);
        mysqli_stmt_bind_param($stmt_get_plan, "i", $plan_id);
        mysqli_stmt_execute($stmt_get_plan);
        mysqli_stmt_bind_result($stmt_get_plan, $machine_id, $mac_type_id, $checksheet_id);
        
        if (!mysqli_stmt_fetch($stmt_get_plan)) {
            throw new Exception("ไม่พบแผนที่ต้องการอัปเดต");
        }
        mysqli_stmt_close($stmt_get_plan);

        // 2. อัปเดตข้อมูลใน pm_plans
        $next_next_date = calculateNextPMDate($next_date_ui, $freq, $daysArray, $holidays);
        $days_json = json_encode($daysArray, JSON_UNESCAPED_UNICODE);
        
        $sql_update = "UPDATE pm_plans SET next_date = ?, frequency = ?, alert_value = ?, days_config = ? WHERE id = ?";
        $stmt_update = mysqli_prepare($connect, $sql_update);
        mysqli_stmt_bind_param($stmt_update, "ssssi", $next_date_ui, $freq, $alert_value, $days_json, $plan_id);
        if (!mysqli_stmt_execute($stmt_update)) {
            throw new Exception("ไม่สามารถอัปเดตแผนได้: " . mysqli_error($connect));
        }
        mysqli_stmt_close($stmt_update);

        // 3. ล้าง Event เดิมที่ยัง "รอดำเนินการ" (Status 0)
        $sql_del = "DELETE FROM pm_plan_events WHERE plan_id = ? AND status = 0";
        $stmt_del = mysqli_prepare($connect, $sql_del);
        mysqli_stmt_bind_param($stmt_del, "i", $plan_id);
        mysqli_stmt_execute($stmt_del);
        mysqli_stmt_close($stmt_del);

        // 4. สร้าง Event ใหม่เริ่มจาก next_date_ui จนถึงสิ้นสุดสัญญา
        $sql_ev = "INSERT INTO pm_plan_events (ag_id, plan_id, machine_id, mac_type_id, checksheet_id, event_date, status) VALUES (?, ?, ?, ?, ?, ?, 0)";
        $stmt_ev = mysqli_prepare($connect, $sql_ev);
        
        $current_ev = $next_date_ui;
        while ($current_ev && $current_ev <= $contract_end) {
            mysqli_stmt_bind_param($stmt_ev, "sissss", $ag_id, $plan_id, $machine_id, $mac_type_id, $checksheet_id, $current_ev);
            if (!mysqli_stmt_execute($stmt_ev)) {
                 throw new Exception("ไม่สามารถสร้าง Event ใหม่ได้: " . mysqli_error($connect));
            }
            
            $next_ev = calculateNextPMDate($current_ev, $freq, $daysArray, $holidays);
            // ป้องกัน Loop ไม่สิ้นสุด
            if (!$next_ev || $next_ev <= $current_ev) break;
            
            $current_ev = $next_ev;
        }
        mysqli_stmt_close($stmt_ev);

        // --- 🌟 ส่วนที่ต้องเพิ่ม: อัปเดต next_date ให้เป็นปัจจุบันที่สุด 🌟 ---
        $today = date('Y-m-d');
        $sql_next = "SELECT MIN(event_date) as real_next FROM pm_plan_events 
                     WHERE plan_id = ? AND event_date >= ? AND status = 0";
        $stmt_next = mysqli_prepare($connect, $sql_next);
        mysqli_stmt_bind_param($stmt_next, "is", $plan_id, $today);
        mysqli_stmt_execute($stmt_next);
        $res_next = mysqli_stmt_get_result($stmt_next);
        $row_next = mysqli_fetch_assoc($res_next);
        
        if ($row_next['real_next']) {
            $update_plan_final = "UPDATE pm_plans SET next_date = ? WHERE id = ?";
            $stmt_up_final = mysqli_prepare($connect, $update_plan_final);
            mysqli_stmt_bind_param($stmt_up_final, "si", $row_next['real_next'], $plan_id);
            mysqli_stmt_execute($stmt_up_final);
        }

        mysqli_commit($connect);
        echo json_encode(['success' => true]);
        
    } catch (Exception $e) {
        mysqli_rollback($connect);
        echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

elseif ($action === 'get_all') {
    $ag_id = $_GET['ag_id'] ?? $_POST['ag_id'] ?? '';
    
    // เปลี่ยนจาก ass_type เป็น tb_asset_group
    // และเปลี่ยน m.ass_type_name เป็น m.TGroupName
    $sql = "SELECT p.*, 
                   c.name as checksheetName, 
                   m.TGroupName as macTypeName, 
                   a.asset_name as equipmentName,
                   a.asset_sn,
                   f.description as freqDesc,
                   al.description as alertDesc
            FROM pm_plans p
            LEFT JOIN pm_checksheets c ON p.checksheet_id = c.id
            LEFT JOIN tb_asset_group m ON p.mac_type_id = m.GroupId
            LEFT JOIN tb_ass_list a ON p.machine_id = a.ass_id
            LEFT JOIN pm_freq_options f ON p.frequency = f.freq_value
            LEFT JOIN pm_alert_options al ON p.alert_value = al.alert_value
            WHERE p.ag_id = ?
            ORDER BY p.created_at DESC";
            
    $stmt = mysqli_prepare($connect, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "s", $ag_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $data = [];
        while ($row = mysqli_fetch_assoc($result)) {
            // แปลง JSON string ของวันในสัปดาห์กลับเป็น Array เพื่อให้หน้าบ้านใช้ได้ง่าย
            $row['days_config'] = json_decode($row['days_config'], true);
            $data[] = $row;
        }
        
        echo json_encode(['success' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
        mysqli_stmt_close($stmt);
    } else {
        echo json_encode(['success' => false, 'error' => 'Query failed: ' . mysqli_error($connect)], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

/**
 * action=list — รายการแผนแบบแบ่งหน้า (แท็บจัดการแผน PM)
 *  q (ค้นหา: เครื่องจักร/รหัส/S/N/เช็คชีต/ประเภท), status (active|off|overdue), type (mac_type_id), chk (checksheet_id),
 *  sort (created|machine|checksheet|next|overdue|status), dir (asc|desc), offset, limit (สูงสุด 200)
 *  => { rows, total, counts: {all, active, off, overdue} }  (counts นับตามตัวกรองอื่น ไม่รวม status)
 */
elseif ($action === 'list') {
    if ($SESS_AG === '') {
        echo json_encode(['success' => false, 'error' => 'หมดเวลาการเข้าสู่ระบบ กรุณาเข้าสู่ระบบใหม่'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $today  = date('Y-m-d');
    $q      = trim((string)($_GET['q'] ?? ''));
    $status = (string)($_GET['status'] ?? '');
    $offset = max(0, (int)($_GET['offset'] ?? 0));
    $limit  = min(200, max(1, (int)($_GET['limit'] ?? 50)));
    $overdueSql = "EXISTS (SELECT 1 FROM pm_plan_events e WHERE e.plan_id = p.id AND e.status = 0 AND e.event_date < '$today')";

    // เงื่อนไขร่วม (ยกเว้นสถานะ) ใช้ทั้งนับและดึงแถว
    $where = ['p.ag_id = ?'];
    $types = 's';
    $params = [$SESS_AG];
    if ($q !== '') {
        $like = '%' . $q . '%';
        $where[] = '(a.asset_name LIKE ? OR a.ass_code LIKE ? OR a.asset_sn LIKE ? OR c.name LIKE ? OR m.TGroupName LIKE ?)';
        $types .= 'sssss';
        array_push($params, $like, $like, $like, $like, $like);
    }
    if (($_GET['type'] ?? '') !== '') { $where[] = 'p.mac_type_id = ?'; $types .= 's'; $params[] = (string)$_GET['type']; }
    if (($_GET['chk'] ?? '') !== '')  { $where[] = 'p.checksheet_id = ?'; $types .= 's'; $params[] = (string)$_GET['chk']; }

    $from = "FROM pm_plans p
             LEFT JOIN tb_ass_list a ON p.machine_id = a.ass_id
             LEFT JOIN pm_checksheets c ON p.checksheet_id = c.id
             LEFT JOIN tb_asset_group m ON p.mac_type_id = m.GroupId";

    $run = function ($sql, $types, $params) use ($connect) {
        $stmt = mysqli_prepare($connect, $sql);
        if (!$stmt) throw new Exception('Query failed: ' . mysqli_error($connect));
        mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $out = mysqli_fetch_all($res, MYSQLI_ASSOC);
        mysqli_stmt_close($stmt);
        return $out;
    };

    try {
        // 1) จำนวนแต่ละสถานะ
        $c = $run("SELECT COUNT(*) AS n, SUM(p.status = 1) AS active, SUM(p.status <> 1) AS off,
                          SUM(p.status = 1 AND $overdueSql) AS overdue
                   $from WHERE " . implode(' AND ', $where), $types, $params)[0];
        $counts = ['all' => (int)$c['n'], 'active' => (int)$c['active'], 'off' => (int)$c['off'], 'overdue' => (int)$c['overdue']];

        $statusSql = ['active' => 'p.status = 1', 'off' => 'p.status <> 1', 'overdue' => "p.status = 1 AND $overdueSql"];
        if (isset($statusSql[$status])) $where[] = $statusSql[$status];
        $total = isset($statusSql[$status]) ? $counts[$status] : $counts['all'];

        // 2) แถวของหน้านี้
        $desc = strtolower($_GET['dir'] ?? '') === 'desc';
        $d = $desc ? 'DESC' : 'ASC';
        $sorts = [
            'machine'    => "a.asset_name $d",
            'checksheet' => "c.name $d",
            'next'       => $desc ? 'next_ev DESC' : 'next_ev IS NULL, next_ev ASC',
            'overdue'    => "overdue_n $d",
            'status'     => "p.status $d",
        ];
        $order = $sorts[$_GET['sort'] ?? ''] ?? 'p.created_at DESC';

        $rows = $run("SELECT p.id, p.machine_id, p.mac_type_id, p.checksheet_id, p.frequency, p.alert_value, p.days_config,
                             p.status, p.start_date, p.next_date, p.created_by, p.created_at,
                             a.asset_name AS equipmentName, a.ass_code, a.asset_sn,
                             m.TGroupName AS macTypeName, c.name AS checksheetName,
                             (SELECT f.description FROM pm_freq_options f WHERE f.freq_value = p.frequency LIMIT 1) AS freqDesc,
                             (SELECT al.description FROM pm_alert_options al WHERE al.alert_value = p.alert_value LIMIT 1) AS alertDesc,
                             (SELECT MIN(e.event_date) FROM pm_plan_events e WHERE e.plan_id = p.id AND e.status = 0 AND e.event_date >= '$today') AS next_ev,
                             (SELECT COUNT(*) FROM pm_plan_events e WHERE e.plan_id = p.id AND e.status = 0 AND e.event_date < '$today') AS overdue_n
                      $from WHERE " . implode(' AND ', $where) . "
                      ORDER BY $order, p.id DESC LIMIT ?, ?", $types . 'ii', array_merge($params, [$offset, $limit]));

        foreach ($rows as &$r) {
            $r['days_config'] = json_decode($r['days_config'] ?? '[]', true) ?: [];
            $r['overdue_n'] = (int)$r['overdue_n'];
        }
        unset($r);
        echo json_encode(['success' => true, 'rows' => $rows, 'total' => $total, 'counts' => $counts], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// action=filters — ตัวเลือกตัวกรอง (ประเภทเครื่องจักร / เช็คชีต ที่มีในแผนของหน่วยงาน พร้อมจำนวนแผน)
elseif ($action === 'filters') {
    $out = ['types' => [], 'checksheets' => []];
    $sqls = [
        'types'       => "SELECT p.mac_type_id AS id, COALESCE(m.TGroupName, p.mac_type_id) AS name, COUNT(*) AS n
                          FROM pm_plans p LEFT JOIN tb_asset_group m ON p.mac_type_id = m.GroupId
                          WHERE p.ag_id = ? GROUP BY p.mac_type_id, m.TGroupName ORDER BY name",
        'checksheets' => "SELECT p.checksheet_id AS id, COALESCE(c.name, p.checksheet_id) AS name, COUNT(*) AS n
                          FROM pm_plans p LEFT JOIN pm_checksheets c ON p.checksheet_id = c.id
                          WHERE p.ag_id = ? GROUP BY p.checksheet_id, c.name ORDER BY name",
    ];
    foreach ($sqls as $k => $sql) {
        $stmt = mysqli_prepare($connect, $sql);
        mysqli_stmt_bind_param($stmt, 's', $SESS_AG);
        mysqli_stmt_execute($stmt);
        $out[$k] = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
        mysqli_stmt_close($stmt);
    }
    echo json_encode(['success' => true, 'data' => $out], JSON_UNESCAPED_UNICODE);
    exit;
}

elseif ($action === 'get_by_id') {
    $plan_id = $_GET['id'] ?? $_POST['id'] ?? null;
    
    if (!$plan_id) {
        echo json_encode(['success' => false, 'error' => 'ไม่พบรหัสแผน PM'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $sql = "SELECT * FROM pm_plans WHERE id = ?";
    $stmt = mysqli_prepare($connect, $sql);
    
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $plan_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        if ($row = mysqli_fetch_assoc($result)) {
            $row['days_config'] = json_decode($row['days_config'], true);
            echo json_encode(['success' => true, 'data' => $row], JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode(['success' => false, 'error' => 'ไม่พบข้อมูลแผน'], JSON_UNESCAPED_UNICODE);
        }
        mysqli_stmt_close($stmt);
    } else {
        echo json_encode(['success' => false, 'error' => 'Query failed: ' . mysqli_error($connect)], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

elseif ($action === 'delete') {
    $plan_id = $_GET['id'] ?? $_POST['id'] ?? null;
    if (!$plan_id) {
        echo json_encode(['success' => false, 'error' => 'ไม่พบรหัสแผน PM'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ลบได้เฉพาะแผนของหน่วยงานตัวเอง (ถ้ามี session)
    $sql = "DELETE FROM pm_plans WHERE id = ? AND (? = '' OR ag_id = ?)";
    $stmt = mysqli_prepare($connect, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "iss", $plan_id, $SESS_AG, $SESS_AG);
        if (mysqli_stmt_execute($stmt)) {
            echo json_encode(['success' => true, 'message' => 'ลบแผน PM สำเร็จ'], JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode(['success' => false, 'error' => 'Delete failed: ' . mysqli_error($connect)], JSON_UNESCAPED_UNICODE);
        }
        mysqli_stmt_close($stmt);
    }
    exit;
}

elseif ($action === 'get_options') {
    $response_data = [
        'alerts' => [],
        'freqs' => []
    ];

    // 1. ดึงข้อมูลตัวเลือกการแจ้งเตือน (Alert Options)
    $sql_alert = "SELECT alert_value AS value, description AS `desc` FROM pm_alert_options ORDER BY id ASC";
    $query_alert = mysqli_query($connect, $sql_alert); 
    
    if ($query_alert) {
        while ($row = mysqli_fetch_assoc($query_alert)) {
            // บังคับให้ value เป็น string ตามโครงสร้างเดิมที่หน้าบ้านต้องการ
            $row['value'] = (string)$row['value'];
            $response_data['alerts'][] = $row;
        }
    } else {
        echo json_encode(['success' => false, 'error' => 'Query alerts failed: ' . mysqli_error($connect)], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 2. ดึงข้อมูลตัวเลือกความถี่ (Frequency Options)
    $sql_freq = "SELECT freq_value AS value, dropdown_multi_select AS dropdownmultiselect, alert_before_for_repeat_config AS alertbeforeforrepeatconfig, description AS `desc` FROM pm_freq_options ORDER BY id ASC";
    $query_freq = mysqli_query($connect, $sql_freq); 
    
    if ($query_freq) {
        while ($row = mysqli_fetch_assoc($query_freq)) {
            // บังคับชนิดข้อมูลเป็น string ให้เหมือน Hardcode เดิม
            $row['value'] = (string)$row['value'];
            $row['dropdownmultiselect'] = (string)$row['dropdownmultiselect'];
            $row['alertbeforeforrepeatconfig'] = (string)$row['alertbeforeforrepeatconfig'];
            $response_data['freqs'][] = $row;
        }
    } else {
        echo json_encode(['success' => false, 'error' => 'Query freqs failed: ' . mysqli_error($connect)], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ส่งข้อมูลกลับเป็น JSON
    echo json_encode(['success' => true, 'data' => $response_data], JSON_UNESCAPED_UNICODE);
    exit;
}
elseif ($action === 'get_machines_by_group') {
    $mac_type = isset($_GET['macType']) ? $_GET['macType'] : (isset($_POST['macType']) ? $_POST['macType'] : '');
    $ag_id = isset($_GET['AG_ID']) ? $_GET['AG_ID'] : (isset($_POST['AG_ID']) ? $_POST['AG_ID'] : '');

    if (empty($ag_id)) {
        echo json_encode(['success' => false, 'error' => 'ไม่พบ (AG_ID)'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // สร้างคำสั่ง SQL โดยใช้ LEFT JOIN ดึงข้อมูลสถานที่
    $sql = "SELECT 
            a.ass_id,
            a.ass_code,
            a.asset_name, 
            ar.area_name, 
            ac.ac_name, 
            rm.ar_name,
            ag.TGroupName  
        FROM tb_ass_list a
        LEFT JOIN tb_area ar ON a.asset_rp_area_id = ar.area_id
        LEFT JOIN tb_area_class ac ON a.asset_rp_ac_id = ac.ac_id
        LEFT JOIN tb_area_room rm ON a.asset_rp_ar_id = rm.ar_id
        LEFT JOIN tb_asset_group ag ON a.asset_type = ag.GroupId
        WHERE a.asset_type = ? AND a.ass_ag_id = ?";

    $stmt = mysqli_prepare($connect, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "ss", $mac_type, $ag_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        $machines = [];
        while ($row = mysqli_fetch_assoc($result)) {
            // นำสถานที่มาต่อกัน (ถ้ามีข้อมูล)
            $locationParts = [];
            if (!empty($row['area_name'])) $locationParts[] = $row['area_name'];
            if (!empty($row['ac_name'])) $locationParts[] = $row['ac_name'];
            if (!empty($row['ar_name'])) $locationParts[] = $row['ar_name'];
            $location = implode(' / ', $locationParts);

            $machines[] = [
                'id' => $row['ass_id'], 
                'qrCode' => $row['ass_code'],
                'groupName' => $row['TGroupName'],
                'name' => $row['asset_name'],
                'location' => empty($location) ? 'ไม่ระบุสถานที่' : $location
            ];
        }

        echo json_encode(['success' => true, 'data' => $machines], JSON_UNESCAPED_UNICODE);
        mysqli_stmt_close($stmt);
    } else {
        echo json_encode(['success' => false, 'error' => 'Query Failed: ' . mysqli_error($connect)], JSON_UNESCAPED_UNICODE);
    }
    exit;
}
elseif ($action === 'update_status') {
    $input = json_decode(file_get_contents('php://input'), true);
    $plan_id = $input['id'] ?? null;
    $status = isset($input['status']) ? $input['status'] : null;

    if ($plan_id === null || $status === null) {
        echo json_encode(['success' => false, 'error' => 'ข้อมูลไม่ครบถ้วน'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $sql = "UPDATE pm_plans SET status = ? WHERE id = ? AND (? = '' OR ag_id = ?)";
    $stmt = mysqli_prepare($connect, $sql);

    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "iiss", $status, $plan_id, $SESS_AG, $SESS_AG);
        if (mysqli_stmt_execute($stmt)) {
            echo json_encode(['success' => true, 'message' => 'อัปเดตสถานะสำเร็จ'], JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode(['success' => false, 'error' => 'ไม่สามารถอัปเดตสถานะได้: ' . mysqli_error($connect)], JSON_UNESCAPED_UNICODE);
        }
        mysqli_stmt_close($stmt);
    } else {
        echo json_encode(['success' => false, 'error' => 'Query preparation failed'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}
elseif ($action === 'regenerate_calendar') {
    $input = json_decode(file_get_contents('php://input'), true);
    $ag_id = $input['ag_id'] ?? null;
    $contract_end = $input['contract_end'] ?? null;

    if (!$ag_id || !$contract_end) {
        echo json_encode(['success' => false, 'error' => 'ข้อมูลไม่ครบถ้วน (ต้องการ ag_id และ contract_end)'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $holidays = getHolidays($connect, $ag_id);

    mysqli_begin_transaction($connect);
    try {
        // 1. ดึงแผน PM ทั้งหมดของเอเจนซี่นั้นที่ยังทำงานอยู่ (status = 1)
        $sql = "SELECT * FROM pm_plans WHERE ag_id = ? AND status = 1";
        $stmt = mysqli_prepare($connect, $sql);
        mysqli_stmt_bind_param($stmt, "s", $ag_id);
        mysqli_stmt_execute($stmt);
        $plans = mysqli_stmt_get_result($stmt);

        // เตรียม statement สำหรับ Insert event ใหม่
        $sql_ev = "INSERT INTO pm_plan_events (ag_id, plan_id, machine_id, mac_type_id, checksheet_id, event_date, status) VALUES (?, ?, ?, ?, ?, ?, 0)";
        $stmt_ev = mysqli_prepare($connect, $sql_ev);

        while ($plan = mysqli_fetch_assoc($plans)) {
            $plan_id = $plan['id'];
            $freq = $plan['frequency'];
            $days_config = !empty($plan['days_config']) ? json_decode($plan['days_config'], true) : [];
            
            // 2. หาวันที่สร้าง Event ล่าสุดของแผนนี้ (ถ้าไม่มีให้เริ่มจาก start_date)
            $sql_last_event = "SELECT MAX(event_date) as last_date FROM pm_plan_events WHERE plan_id = ?";
            $stmt_last = mysqli_prepare($connect, $sql_last_event);
            mysqli_stmt_bind_param($stmt_last, "i", $plan_id);
            mysqli_stmt_execute($stmt_last);
            $res_last = mysqli_stmt_get_result($stmt_last);
            $row_last = mysqli_fetch_assoc($res_last);
            
            // ตั้งต้นวันที่สำหรับการคำนวณลูป
            $current_date = $row_last['last_date'] ? $row_last['last_date'] : $plan['start_date'];

            // 3. คำนวณวันถัดไป
            $next_date = calculateNextPMDate($current_date, $freq, $days_config, $holidays, 'none');
            
            // 4. ลูปสร้าง event ใหม่ไปเรื่อยๆ จนกว่าจะเกินวันที่สิ้นสุดสัญญา (contract_end)
            while (strtotime($next_date) <= strtotime($contract_end)) {
                // ตรวจสอบก่อนว่าเคยสร้างของวันนี้ไปหรือยัง (กันข้อมูลซ้ำ)
                $check_sql = "SELECT id FROM pm_plan_events WHERE plan_id = ? AND event_date = ?";
                $check_stmt = mysqli_prepare($connect, $check_sql);
                mysqli_stmt_bind_param($check_stmt, "is", $plan_id, $next_date);
                mysqli_stmt_execute($check_stmt);
                $check_res = mysqli_stmt_get_result($check_stmt);
                
                if (mysqli_num_rows($check_res) == 0) {
                     mysqli_stmt_bind_param($stmt_ev, "siiiis", $ag_id, $plan_id, $plan['machine_id'], $plan['mac_type_id'], $plan['checksheet_id'], $next_date);
                     mysqli_stmt_execute($stmt_ev);
                }
                
                $current_date = $next_date;
                $next_date = calculateNextPMDate($current_date, $freq, $days_config, $holidays, 'none');

                // 🌟 ป้องกัน Infinite Loop: ถ้าวันที่ถัดไปไม่อัปเดตไปข้างหน้า หรือคำนวณไม่ได้ ให้หยุดทันที
                if (!$next_date || strtotime($next_date) <= strtotime($current_date)) {
                    break; 
                }
            }
            
            // 5. อัปเดต next_date ในตาราง pm_plans หลัก ให้ชี้ไปยัง Event ถัดไปจากวันปัจจุบัน
            $today = date('Y-m-d');
            $sql_next = "SELECT MIN(event_date) as real_next FROM pm_plan_events WHERE plan_id = ? AND event_date >= ? AND status = 0";
            $stmt_next = mysqli_prepare($connect, $sql_next);
            mysqli_stmt_bind_param($stmt_next, "is", $plan_id, $today);
            mysqli_stmt_execute($stmt_next);
            $res_next = mysqli_stmt_get_result($stmt_next);
            $row_next = mysqli_fetch_assoc($res_next);
            
            if ($row_next['real_next']) {
                $update_plan = "UPDATE pm_plans SET next_date = ? WHERE id = ?";
                $stmt_up = mysqli_prepare($connect, $update_plan);
                mysqli_stmt_bind_param($stmt_up, "si", $row_next['real_next'], $plan_id);
                mysqli_stmt_execute($stmt_up);
            }
        }
        
        mysqli_commit($connect);
        echo json_encode(['success' => true, 'message' => 'สร้างกำหนดการ PM ล่วงหน้าเรียบร้อยแล้ว'], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        mysqli_rollback($connect);
        echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ด้านล่างปล่อยไว้เหมือนเดิม
if (isset($connect)) mysqli_close($connect);
echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
?>