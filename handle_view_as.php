<?php
// ดูในมุมมองผู้ใช้ (อ่านอย่างเดียว) — Super Admin เปิดหน้าจอแบบที่ผู้ใช้คนหนึ่งของหน่วยงานเห็น เพื่อช่วยแก้ปัญหา โดยไม่ต้องขอรหัสผ่าน
//  GET  ?action=users&ag=ID        รายชื่อผู้ใช้ของหน่วยงาน (ผู้ใช้หลัก + ช่างที่ได้รับมอบหมาย)
//  POST action=start ag=ID user=ID  เริ่ม: เก็บ session ของ Super Admin ไว้ แล้วใช้ session ของผู้ใช้ที่เลือก
//  POST action=exit                 กลับเป็น Super Admin (session เดิมทุกค่า)
//  ระหว่างอยู่ในโหมดนี้ config_ctrl/view_as_guard.php ปฏิเสธทุกคำขอที่บันทึกข้อมูล · main.php / main2.php แสดงแถบบอกโหมดพร้อมปุ่มออก
//  PHP 7.1+ (production)
@session_start();
date_default_timezone_set('Asia/Bangkok');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
include 'config_ctrl/connect.php';
mysqli_set_charset($connect, 'utf8mb4');
require_once __DIR__ . '/config_ctrl/user_roles.php';

function va_out($a, $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
if (empty($_SESSION['sess_user_id_es'])) va_out(['success' => false, 'error' => 'กรุณาเข้าสู่ระบบใหม่'], 401);

$action = $_REQUEST['action'] ?? '';
$viewing = !empty($_SESSION['sess_viewas']) && is_array($_SESSION['sess_viewas']);

if ($action === 'exit') {
    if (!$viewing) va_out(['success' => true, 'home' => 'main.php']);
    $orig = $_SESSION['sess_viewas']['orig'] ?? null;
    if (!is_array($orig) || ($orig['sess_user_level_es'] ?? '') !== 'super_admin') { session_unset(); va_out(['success' => true, 'home' => 'login.php']); }
    $_SESSION = $orig;
    $_SESSION['session_time'] = time();
    va_out(['success' => true, 'home' => 'agency.php']);
}

// เริ่ม / ดูรายชื่อ: เฉพาะ Super Admin ตัวจริง (ไม่ได้อยู่ในโหมดนี้)
if ($viewing) va_out(['success' => false, 'error' => 'กำลังอยู่ในโหมดดูในมุมมองผู้ใช้ — ออกจากโหมดก่อน'], 409);
if (($_SESSION['sess_user_level_es'] ?? '') !== 'super_admin') va_out(['success' => false, 'error' => 'เฉพาะ Super Admin'], 403);

$ag = (int)($_REQUEST['ag'] ?? 0);
$agency = null;
if ($ag > 0) {
    $st = mysqli_prepare($connect, "SELECT ag_id, ag_job, ag_contract, ag_start_date, ag_end_date, ag_status FROM tb_agency WHERE ag_id = ? LIMIT 1");
    mysqli_stmt_bind_param($st, 'i', $ag);
    mysqli_stmt_execute($st);
    $agency = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
    mysqli_stmt_close($st);
}
if (!$agency) va_out(['success' => false, 'error' => 'ไม่พบหน่วยงาน'], 404);

// ผู้ใช้ของหน่วยงาน: หน่วยงานหลัก + ที่ได้รับมอบหมาย (tb_agency_employer) · ไม่รวม super_admin
function va_users($connect, $ag, $uid = '') {
    $sql = "SELECT u.user_id, u.user_name, u.user_fname, u.user_level, u.user_status_login, u.user_email, NULL AS user_dep_id, u.user_position, u.user_position_level,
                   (u.user_agency = ?) AS home
            FROM tb_user u
            WHERE (u.user_agency = ? OR u.user_id IN (SELECT age_user_id FROM tb_agency_employer WHERE age_ag_id = ?))
              AND u.user_level <> 'super_admin'" . ($uid !== '' ? " AND u.user_id = ?" : '') . "
            ORDER BY FIELD(u.user_level, 'admin', 'technician_lead', 'technician', 'employer'), u.user_name";
    $st = mysqli_prepare($connect, $sql);
    if ($uid !== '') mysqli_stmt_bind_param($st, 'iiis', $ag, $ag, $ag, $uid); else mysqli_stmt_bind_param($st, 'iii', $ag, $ag, $ag);
    mysqli_stmt_execute($st);
    $res = mysqli_stmt_get_result($st);
    $o = [];
    while ($r = mysqli_fetch_assoc($res)) $o[] = $r;
    mysqli_stmt_close($st);
    return $o;
}

if ($action === 'users') {
    $out = [];
    foreach (va_users($connect, $ag) as $u) {
        $out[] = ['id' => $u['user_id'], 'name' => trim($u['user_name'] . ' ' . $u['user_fname']), 'level' => $u['user_level'], 'label' => ur_label($u['user_level']),
            'active' => (string)$u['user_status_login'] === '1', 'assigned' => !(int)$u['home']];
    }
    va_out(['success' => true, 'agency' => $agency['ag_contract'], 'users' => $out]);
}

if ($action === 'start') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') va_out(['success' => false, 'error' => 'method_not_allowed'], 405);
    $uid = trim((string)($_POST['user'] ?? ''));
    $u = $uid !== '' ? (va_users($connect, $ag, $uid)[0] ?? null) : null;
    if (!$u) va_out(['success' => false, 'error' => 'ไม่พบผู้ใช้นี้ในหน่วยงาน'], 404);

    $orig = $_SESSION;
    unset($orig['sess_viewas']);
    $by = (string)$_SESSION['sess_user_id_es'];
    // session ของผู้ใช้ที่เลือก (ค่าเดียวกับตอนผู้ใช้เข้าสู่ระบบ — config_ctrl/checkmember.php) · ไม่มีรหัสผ่าน
    $keep = ['sess_SYSTEM_CTRL', 'sess_server_id', 'sess_SERVER_HOST', 'sess_tmp_usr_id'];
    $new = [];
    foreach ($keep as $k) if (isset($orig[$k])) $new[$k] = $orig[$k];
    $new += [
        'sess_id_es' => session_id(),
        'sess_user_id_es' => $u['user_id'], 'sess_user_name_es' => $u['user_name'], 'sess_user_fname_es' => $u['user_fname'],
        'sess_user_level_es' => $u['user_level'], 'sess_user_email_es' => $u['user_email'], 'sess_user_dep_id_es' => $u['user_dep_id'],
        'sess_status_login_es' => $u['user_status_login'], 'sess_user_position_es' => $u['user_position'], 'sess_position_level_es' => $u['user_position_level'],
        'sess_user_agency' => (int)$agency['ag_id'], 'sess_agency_code' => $agency['ag_job'], 'sess_agency_name' => $agency['ag_contract'],
        'sess_ag_start_date' => $agency['ag_start_date'], 'sess_ag_end_date' => $agency['ag_end_date'],
        'sess_user_agencies' => [['ag_id' => (int)$agency['ag_id'], 'ag_job' => $agency['ag_job'], 'ag_contract' => $agency['ag_contract'],
            'ag_start_date' => $agency['ag_start_date'], 'ag_end_date' => $agency['ag_end_date']]],
        'needAgencyPopupES' => 0, 'session_time' => time(),
        'sess_viewas' => ['by' => $by, 'by_name' => trim((string)($orig['sess_user_name_es'] ?? '') . ' ' . (string)($orig['sess_user_fname_es'] ?? '')),
            'user' => $u['user_id'], 'name' => trim($u['user_name'] . ' ' . $u['user_fname']), 'label' => ur_label($u['user_level']),
            'ag' => (int)$agency['ag_id'], 'ag_name' => $agency['ag_contract'], 'at' => date('Y-m-d H:i:s'), 'orig' => $orig],
    ];
    $_SESSION = $new;
    error_log('view_as: ' . $by . ' => ' . $u['user_id'] . ' @ag ' . $agency['ag_id']);
    va_out(['success' => true, 'home' => ($u['user_level'] === 'employer') ? 'main2.php' : 'main.php']);
}

va_out(['success' => false, 'error' => 'unknown action'], 400);
