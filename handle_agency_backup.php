<?php require_once __DIR__ . '/config_ctrl/view_as_guard.php'; /* Super Admin ดูในมุมมองผู้ใช้ = อ่านอย่างเดียว */
// สำรอง / ลบ / กู้คืน ข้อมูลหน่วยงาน — Super Admin เท่านั้น (agency.php → ลบหน่วยงาน)
//  GET  ?action=summary&ag=     จำนวนข้อมูลแต่ละตาราง + ไฟล์แนบ + ประวัติสำรอง
//  GET  ?action=export&ag=      สร้างไฟล์ ZIP (ข้อมูลทุกตาราง + ไฟล์แนบ) แล้วส่งให้ดาวน์โหลด · บันทึกใน app_agency_backups
//  POST action=delete           ลบหน่วยงาน + ข้อมูลทั้งหมด — ต้องมีไฟล์สำรองที่ข้อมูลยังตรงกับปัจจุบัน + พิมพ์รหัสหน่วยงานยืนยัน
//  POST action=restore_chunk    อัปโหลดไฟล์สำรองทีละส่วน (เลี่ยงขีดจำกัดขนาดอัปโหลดของ server)
//  POST action=restore_run      กู้คืนจากไฟล์ที่อัปโหลด (ต้องเป็นไฟล์ที่ระบบนี้สร้าง — ตรวจ SHA-256 กับประวัติสำรอง)
//  GET  ?action=history         หน่วยงานที่ถูกลบ / กู้คืน
//  PHP 7.1+ (production)
@session_start();
date_default_timezone_set('Asia/Bangkok');
ini_set('display_errors', 0);
include 'config_ctrl/connect.php';
mysqli_set_charset($connect, 'utf8mb4');
mysqli_report(MYSQLI_REPORT_OFF);

function ab_out($a, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($a, JSON_UNESCAPED_UNICODE);
    exit;
}
if (empty($_SESSION['sess_user_id_es'])) ab_out(['success' => false, 'error' => 'กรุณาเข้าสู่ระบบใหม่'], 401);
if (($_SESSION['sess_user_level_es'] ?? '') !== 'super_admin') ab_out(['success' => false, 'error' => 'เฉพาะ Super Admin'], 403);
$ME = (string)$_SESSION['sess_user_id_es'];
$ROOT = __DIR__;
$API = dirname($ROOT) . '/API_es/uploads';   // รูปแจ้งซ่อม (ใช้ร่วมกับแอปมือถือ)
$action = $_REQUEST['action'] ?? '';

function ab_rows($c, $sql) { $o = []; $r = @mysqli_query($c, $sql); if ($r) while ($x = mysqli_fetch_assoc($r)) $o[] = $x; return $o; }
function ab_one($c, $sql) { $r = ab_rows($c, $sql); return $r ? $r[0] : null; }
function ab_q($c, $v) { return "'" . mysqli_real_escape_string($c, (string)$v) . "'"; }

function ab_ensure($c) {
    @mysqli_query($c, "CREATE TABLE IF NOT EXISTS app_agency_backups (
        id INT AUTO_INCREMENT PRIMARY KEY,
        kind VARCHAR(10) NOT NULL DEFAULT 'backup',
        ag_id INT NOT NULL,
        ag_code VARCHAR(100) NULL,
        ag_name VARCHAR(255) NULL,
        file_name VARCHAR(255) NULL,
        bytes BIGINT NOT NULL DEFAULT 0,
        sha256 CHAR(64) NULL,
        counts_json MEDIUMTEXT NULL,
        rows_total INT NOT NULL DEFAULT 0,
        files_total INT NOT NULL DEFAULT 0,
        files_missing INT NOT NULL DEFAULT 0,
        note TEXT NULL,
        deleted_at DATETIME NULL,
        deleted_by VARCHAR(50) NULL,
        created_at DATETIME NOT NULL,
        created_by VARCHAR(50) NULL,
        updated_at DATETIME NULL,
        updated_by VARCHAR(50) NULL,
        KEY ix_ag (ag_id), KEY ix_sha (sha256)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
ab_ensure($connect);

/* ---------- ตารางที่เก็บข้อมูลของหน่วยงาน ----------
 * root : ตารางที่มีคอลัมน์หน่วยงานโดยตรง
 * child: ตารางลูกที่อ้างผ่าน id ของตารางแม่ (ลูกของลูกก็ได้)
 * ลำดับ = ลำดับกู้คืน (แม่ก่อนลูก) · ลบย้อนลำดับ (ลูกก่อนแม่ · tb_agency ท้ายสุด)
 */
function ab_spec() {
    $roots = [
        'tb_agency' => 'ag_id', 'tb_agency_contract' => 'ag_id', 'tb_agency_employer' => 'age_ag_id', 'tb_agency_logo' => 'ag_id',
        'tb_agency_role_permission' => 'ag_id', 'tb_user' => 'user_agency',
        'tb_area' => 'ag_id', 'tb_asset_group' => 'ag_id', 'tb_ass_list' => 'ass_ag_id', 'tb_ass_document' => 'ag_id',
        'tb_repair_group' => 'rpg_ag_id', 'tb_repair_system' => 'rps_ag_id', 'tb_repair_setting' => 'ag_id', 'tb_repair_product' => 'ag_id',
        'tb_job_urgency_setting' => 'ag_id', 'job_sla_settings' => 'ag_id', 'tb_security_name' => 'sn_agency',
        'tb_email_notify' => 'ag_id', 'tb_email_notify_eval' => 'ag_id', 'tb_email_notify_eval_log' => 'ag_id',
        'tb_wh_stock' => 'ag_id', 'product_stock_transactions' => 'ag_id', 'tb_stock_pr' => 'ag_id', 'tb_stock_pr_approver' => 'ag_id',
        'repair_requests' => 'ag_id', 'repair_chat_messages' => 'ag_id', 'repair_holds' => 'ag_id', 'repair_reminders' => 'ag_id',
        'repair_sla_alerts' => 'ag_id', 'tb_repair_evaluation' => 'ag_id',
        'pm_checksheets' => 'ag_id', 'pm_plans' => 'ag_id', 'pm_plan_events' => 'ag_id', 'pm_work_records' => 'ag_id',
        'pm_work_approvals' => 'ag_id', 'pm_work_record_cancel_log' => 'ag_id', 'pm_approvers' => 'ag_id', 'pm_evaluators' => 'ag_id',
        'pm_feedback' => 'ag_id', 'pm_holidays' => 'ag_id', 'pm_import_settings' => 'ag_id', 'tb_pm_record_setting' => 'ag_id',
        'tb_checkpoint' => 'cp_ag_id', 'tb_list_check_head' => 'ch_agency', 'tb_list_check_detail' => 'cd_ag_id', 'tb_list_point' => 'lp_agency',
        'tb_meter' => 'mr_ag_id', 'tb_meter_round' => 'round_ag_id', 'tb_tou_detail' => 'toudt_ag_id', 'tb_toum_detail' => 'toumdt_et_ag_id',
        'tb_toum_detail_et' => 'toumdt_et_ag_id', 'tb_toum_detail_gt' => 'toumdt_gt_ag_id', 'tb_toum_detail_wt' => 'toumdt_wt_ag_id',
        'tb_receive_req' => 'rec_ag_id', 'tb_receive_req_detail' => 'asp_ag_id',
        'agency_invites' => 'ag_id', 'push_subscriptions' => 'ag_id', 'tb_user_activity' => 'ag_id', 'tb_user_token' => 'ag_id',
    ];
    // [ตาราง, คอลัมน์อ้างอิง, ตารางแม่, คอลัมน์ของแม่, เงื่อนไขเพิ่ม]
    $children = [
        ['repair_images', 'repair_request_id', 'repair_requests', 'id', ''],
        ['repair_completed_images', 'repair_request_id', 'repair_requests', 'id', ''],
        ['repair_request_responsible', 'repair_request_id', 'repair_requests', 'id', ''],
        ['repair_feedback', 'repair_id', 'repair_requests', 'id', ''],
        ['repair_track', 'rp_id', 'repair_requests', 'id', ''],
        ['repair_chat_reads', 'rp_id', 'repair_requests', 'id', ''],
        ['repair_chat_user_reads', 'rp_id', 'repair_requests', 'id', ''],
        ['repair_hold_parts', 'rp_id', 'repair_requests', 'id', ''],
        ['tb_repair_detail', 'rpd_rp_id', 'repair_requests', 'id', ''],
        ['push_watch', 'rp_id', 'repair_requests', 'id', ''],
        ['notifications', 'related_id', 'repair_requests', 'id', "`type` LIKE 'repair%'"],
        ['notification_reads', 'notification_id', 'notifications', 'id', ''],
        ['pm_checksheet_items', 'checksheet_id', 'pm_checksheets', 'id', ''],
        ['pm_checksheet_spares', 'checksheet_id', 'pm_checksheets', 'id', ''],
        ['pm_checksheet_files', 'checksheet_id', 'pm_checksheets', 'id', ''],
        ['pm_plan_postpone_history', 'plan_id', 'pm_plans', 'id', ''],
        ['pm_work_record_items', 'work_record_id', 'pm_work_records', 'id', ''],
        ['pm_work_record_inspectors', 'work_record_id', 'pm_work_records', 'id', ''],
        ['pm_work_record_actual_spares', 'work_record_id', 'pm_work_records', 'id', ''],
        ['pm_work_record_spares_snapshot', 'work_record_id', 'pm_work_records', 'id', ''],
        ['pm_work_record_files_snapshot', 'work_record_id', 'pm_work_records', 'id', ''],
        ['pm_work_evaluations', 'work_record_id', 'pm_work_records', 'id', ''],
        ['product_stocks', 'wh_id', 'tb_wh_stock', 'id', ''],
        ['tb_area_class', 'ac_area_id', 'tb_area', 'area_id', ''],
        ['tb_area_room', 'ar_area_id', 'tb_area', 'area_id', ''],
        ['tb_stock_pr_item', 'pr_id', 'tb_stock_pr', 'pr_id', ''],
        ['agency_invite_signups', 'invite_id', 'agency_invites', 'id', ''],
        ['push_queue', 'sub_id', 'push_subscriptions', 'id', ''],
    ];
    $out = [];
    foreach ($roots as $t => $col) $out[$t] = ['t' => $t, 'col' => $col];
    foreach ($children as $c) $out[$c[0]] = ['t' => $c[0], 'col' => $c[1], 'parent' => $c[2], 'pcol' => $c[3], 'extra' => $c[4]];
    return $out;
}

/** ตารางที่มีอยู่จริงใน DB นี้ + WHERE ของแต่ละตาราง (ข้ามตาราง/คอลัมน์ที่ไม่มี และลูกของตารางที่ข้าม) */
function ab_plan($c, $ag) {
    $have = [];
    foreach (ab_rows($c, "SELECT TABLE_NAME AS t, COLUMN_NAME AS col FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()") as $r) $have[$r['t']][$r['col']] = 1;
    $agQ = "'" . (int)$ag . "'";
    $plan = [];
    foreach (ab_spec() as $t => $s) {
        if (!isset($have[$t][$s['col']])) continue;
        if (isset($s['parent'])) {
            if (!isset($plan[$s['parent']]) || !isset($have[$s['parent']][$s['pcol']])) continue;
            $w = "`{$s['col']}` IN (SELECT `{$s['pcol']}` FROM `{$s['parent']}` WHERE {$plan[$s['parent']]['where']})";
            if ($s['extra'] !== '') $w .= " AND " . $s['extra'];
        } else {
            $w = "`{$s['col']}` = $agQ";
        }
        $plan[$t] = ['t' => $t, 'where' => $w, 'cols' => array_keys($have[$t])];
    }
    return $plan;
}

function ab_counts($c, $plan) {
    $o = [];
    foreach ($plan as $t => $p) { $r = ab_one($c, "SELECT COUNT(*) AS n FROM `$t` WHERE {$p['where']}"); $o[$t] = (int)($r['n'] ?? 0); }
    return $o;
}

/* ---------- ไฟล์แนบ ----------
 * key = "es/<path ใต้โฟลเดอร์ระบบ>" หรือ "api/<path ใต้ API_es/uploads>"
 * $ag = null → ทุกหน่วยงาน (ใช้ตอนลบ เพื่อไม่ลบไฟล์ที่หน่วยงานอื่นอ้างอยู่ด้วย)
 */
function ab_safe_rel($p) {
    $p = str_replace('\\', '/', trim((string)$p));
    $p = ltrim($p, '/');
    if ($p === '' || strpos($p, '..') !== false || strpos($p, ':') !== false || strpos($p, "\0") !== false) return '';
    return $p;
}
function ab_key_path($key) {
    global $ROOT, $API;
    if (strpos($key, 'es/') === 0) return $ROOT . '/' . substr($key, 3);
    if (strpos($key, 'api/') === 0) return $API . '/' . substr($key, 4);
    return '';
}
function ab_file_refs($c, $ag = null) {
    global $ROOT;
    $f = $ag === null ? '' : (int)$ag;
    $w = function ($col) use ($f) { return $f === '' ? '1' : "$col = '$f'"; };
    $refs = [];   // [ag, key]
    $sqls = [
        ['api', "SELECT r.ag_id, i.path, i.file_name FROM repair_images i JOIN repair_requests r ON r.id = i.repair_request_id WHERE " . $w('r.ag_id')],
        ['api', "SELECT r.ag_id, i.path, i.file_name FROM repair_completed_images i JOIN repair_requests r ON r.id = i.repair_request_id WHERE " . $w('r.ag_id')],
        ['es', "SELECT w.ag_id, i.result_photo_path AS p FROM pm_work_record_items i JOIN pm_work_records w ON w.id = i.work_record_id WHERE i.result_photo_path <> '' AND " . $w('w.ag_id')],
        ['es', "SELECT w.ag_id, i.illustration_path AS p FROM pm_work_record_items i JOIN pm_work_records w ON w.id = i.work_record_id WHERE i.illustration_path <> '' AND " . $w('w.ag_id')],
        ['es', "SELECT w.ag_id, s.file_path AS p FROM pm_work_record_files_snapshot s JOIN pm_work_records w ON w.id = s.work_record_id WHERE s.file_path <> '' AND " . $w('w.ag_id')],
        ['es', "SELECT ag_id, inspector_signature_path AS p FROM pm_work_records WHERE inspector_signature_path <> '' AND " . $w('ag_id')],
        ['es', "SELECT ag_id, signature_path AS p FROM pm_work_approvals WHERE signature_path <> '' AND " . $w('ag_id')],
        ['es', "SELECT w.ag_id, e.evaluator_signature_path AS p FROM pm_work_evaluations e JOIN pm_work_records w ON w.id = e.work_record_id WHERE e.evaluator_signature_path <> '' AND " . $w('w.ag_id')],
        ['es', "SELECT k.ag_id, f.file_path AS p FROM pm_checksheet_files f JOIN pm_checksheets k ON k.id = f.checksheet_id WHERE f.file_path <> '' AND " . $w('k.ag_id')],
        ['es', "SELECT k.ag_id, i.illustration_path AS p FROM pm_checksheet_items i JOIN pm_checksheets k ON k.id = i.checksheet_id WHERE i.illustration_path <> '' AND " . $w('k.ag_id')],
        ['es', "SELECT ag_id, file_path AS p FROM tb_agency_logo WHERE file_path <> '' AND " . $w('ag_id')],
        ['es', "SELECT ag_id, file_path AS p FROM tb_ass_document WHERE file_path <> '' AND " . $w('ag_id')],
    ];
    foreach ($sqls as $s) {
        foreach (ab_rows($c, $s[1]) as $x) {
            if ($s[0] === 'api') {
                $p = trim((string)$x['path'], '/'); $fn = basename((string)$x['file_name']);
                $rel = ab_safe_rel(($p !== '' ? $p . '/' : '') . $fn);
            } else {
                $rel = ab_safe_rel($x['p']);
            }
            if ($rel !== '') $refs[] = [(string)(int)$x['ag_id'], $s[0] . '/' . $rel];
        }
    }
    // โฟลเดอร์แยกหน่วยงาน: รูปจดมิเตอร์ upload/<ag>/ · เอกสารเครื่องจักร uploads/machine_docs/<ag>/
    foreach (['upload', 'uploads/machine_docs'] as $d) {
        if (!is_dir("$ROOT/$d")) continue;
        foreach (scandir("$ROOT/$d") as $sub) {
            if (!ctype_digit($sub) || ($f !== '' && $sub !== (string)$f)) continue;
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$ROOT/$d/$sub", FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) if ($file->isFile()) {
                $rel = ab_safe_rel(substr(str_replace('\\', '/', $file->getPathname()), strlen(str_replace('\\', '/', $ROOT)) + 1));
                if ($rel !== '') $refs[] = [$sub, 'es/' . $rel];
            }
        }
    }
    return $refs;
}
/** ไฟล์ของหน่วยงาน: [key => path จริง] ที่มีอยู่จริง + จำนวนที่ระบุในข้อมูลแต่ไม่พบไฟล์ */
function ab_agency_files($c, $ag) {
    $files = []; $missing = 0;
    foreach (ab_file_refs($c, $ag) as $r) {
        if (isset($files[$r[1]])) continue;
        $p = ab_key_path($r[1]);
        if ($p !== '' && is_file($p)) $files[$r[1]] = $p; else $missing++;
    }
    return [$files, $missing];
}

function ab_agency($c, $ag) {
    return ab_one($c, "SELECT ag_id, ag_job, ag_contract FROM tb_agency WHERE ag_id = " . (int)$ag);
}
function ab_tmp_dir() {
    $d = rtrim(sys_get_temp_dir(), '/\\');
    if ($d !== '' && @is_writable($d)) return $d;
    $d = __DIR__ . '/uploads/.agency_backup_tmp';
    if (!is_dir($d)) @mkdir($d, 0775, true);
    return $d;
}

/* =========================================================
 * summary — สิ่งที่จะถูกสำรอง/ลบ
 * ========================================================= */
if ($action === 'summary') {
    $ag = (int)($_GET['ag'] ?? 0);
    $a = ab_agency($connect, $ag);
    if (!$a) ab_out(['success' => false, 'error' => 'ไม่พบหน่วยงาน'], 404);
    $plan = ab_plan($connect, $ag);
    $counts = ab_counts($connect, $plan);
    list($files, $missing) = ab_agency_files($connect, $ag);
    $bytes = 0; foreach ($files as $p) $bytes += (int)@filesize($p);
    $backups = [];
    foreach (ab_rows($connect, "SELECT id, file_name, bytes, sha256, counts_json, rows_total, files_total, files_missing, created_at, created_by FROM app_agency_backups WHERE kind = 'backup' AND ag_id = $ag AND deleted_at IS NULL ORDER BY id DESC LIMIT 5") as $b) {
        $bc = json_decode((string)$b['counts_json'], true) ?: [];
        $same = true;
        foreach ($counts as $t => $n) if ((int)($bc[$t] ?? 0) !== $n) { $same = false; break; }
        $backups[] = ['id' => (int)$b['id'], 'file' => $b['file_name'], 'bytes' => (float)$b['bytes'], 'rows' => (int)$b['rows_total'],
            'files' => (int)$b['files_total'], 'at' => $b['created_at'], 'by' => $b['created_by'], 'current' => $same,
            'fresh' => strtotime($b['created_at']) >= time() - 86400];
    }
    $users = ab_one($connect, "SELECT COUNT(*) AS n, SUM(user_level = 'super_admin') AS sa,
        SUM(user_level <> 'super_admin' AND user_id IN (SELECT age_user_id FROM tb_agency_employer WHERE age_ag_id <> $ag)) AS shared
        FROM tb_user WHERE user_agency = '$ag'");
    ab_out(['success' => true, 'agency' => ['id' => (int)$a['ag_id'], 'code' => $a['ag_job'], 'name' => $a['ag_contract']],
        'counts' => $counts, 'rows' => array_sum($counts), 'files' => count($files), 'files_bytes' => $bytes, 'files_missing' => $missing,
        'users' => ['total' => (int)($users['n'] ?? 0), 'super' => (int)($users['sa'] ?? 0), 'shared' => (int)($users['shared'] ?? 0)],
        'zip' => class_exists('ZipArchive'), 'backups' => $backups]);
}

/* =========================================================
 * export — ZIP: manifest.json · data/<ตาราง>.jsonl (1 แถว/บรรทัด) · files/es/... · files/api/...
 * ========================================================= */
if ($action === 'export') {
    $ag = (int)($_GET['ag'] ?? 0);
    $a = ab_agency($connect, $ag);
    if (!$a) ab_out(['success' => false, 'error' => 'ไม่พบหน่วยงาน'], 404);
    if (!class_exists('ZipArchive')) ab_out(['success' => false, 'error' => 'server ไม่รองรับ ZIP (เปิด PHP extension zip ก่อน)'], 500);
    @set_time_limit(0); @ignore_user_abort(false);
    $tmp = ab_tmp_dir();
    $zipPath = $tmp . '/agbk_' . bin2hex(random_bytes(8)) . '.zip';
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) ab_out(['success' => false, 'error' => 'สร้างไฟล์ ZIP ไม่ได้'], 500);

    $plan = ab_plan($connect, $ag);
    $counts = []; $parts = [];
    $jflag = JSON_UNESCAPED_UNICODE | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0);   // 7.2+
    foreach ($plan as $t => $p) {
        $part = $tmp . '/agbk_' . bin2hex(random_bytes(6)) . '.jsonl';
        $fh = fopen($part, 'wb'); $n = 0;
        $res = mysqli_query($connect, "SELECT * FROM `$t` WHERE {$p['where']}", MYSQLI_USE_RESULT);
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) { fwrite($fh, json_encode($row, $jflag) . "\n"); $n++; }
            mysqli_free_result($res);
        }
        fclose($fh);
        $counts[$t] = $n;
        $zip->addFile($part, "data/$t.jsonl");
        $parts[] = $part;
    }
    list($files, $missing) = ab_agency_files($connect, $ag);
    $fbytes = 0;
    foreach ($files as $key => $path) {
        $zip->addFile($path, 'files/' . $key);
        if (method_exists($zip, 'setCompressionName') && preg_match('/\.(jpe?g|png|gif|webp|pdf|zip|mp4|heic)$/i', $key)) $zip->setCompressionName('files/' . $key, ZipArchive::CM_STORE);
        $fbytes += (int)@filesize($path);
    }
    $now = date('Y-m-d H:i:s');
    $manifest = [
        'format' => 'easypro-agency-backup', 'version' => 1,
        'agency' => ['id' => (int)$a['ag_id'], 'code' => $a['ag_job'], 'name' => $a['ag_contract']],
        'created_at' => $now, 'created_by' => $ME, 'php' => PHP_VERSION,
        'tables' => array_keys($counts), 'counts' => $counts, 'rows' => array_sum($counts),
        'files' => count($files), 'files_bytes' => $fbytes, 'files_missing' => $missing,
        'note' => 'ไฟล์สำรองข้อมูลหน่วยงานจาก EasyPro — กู้คืนได้ที่ จัดการหน่วยงาน → กู้คืนหน่วยงาน (ใช้กับระบบที่สร้างไฟล์นี้)',
    ];
    $zip->addFromString('manifest.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    $ok = $zip->close();
    foreach ($parts as $p) @unlink($p);
    if (!$ok || !is_file($zipPath)) ab_out(['success' => false, 'error' => 'สร้างไฟล์ ZIP ไม่สำเร็จ (พื้นที่ดิสก์ไม่พอ?)'], 500);

    $size = filesize($zipPath);
    $sha = hash_file('sha256', $zipPath);
    $code = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)$a['ag_job']) ?: ('ag' . $ag);
    $fname = 'easypro-backup-' . $code . '-' . date('Ymd-His') . '.zip';
    $st = mysqli_prepare($connect, "INSERT INTO app_agency_backups (kind, ag_id, ag_code, ag_name, file_name, bytes, sha256, counts_json, rows_total, files_total, files_missing, created_at, created_by)
        VALUES ('backup', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $cj = json_encode($counts); $rows = array_sum($counts); $fc = count($files);
    mysqli_stmt_bind_param($st, 'isssissiiiss', $ag, $a['ag_job'], $a['ag_contract'], $fname, $size, $sha, $cj, $rows, $fc, $missing, $now, $ME);
    mysqli_stmt_execute($st);
    $bid = mysqli_insert_id($connect);

    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/zip');
    header('Content-Length: ' . $size);
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    header('X-Backup-Id: ' . $bid);
    header('X-Backup-Name: ' . $fname);
    header('Cache-Control: no-store');
    readfile($zipPath);
    @unlink($zipPath);
    exit;
}

/* =========================================================
 * delete — ต้องมีไฟล์สำรองที่ข้อมูลตรงกับปัจจุบัน
 * ========================================================= */
if ($action === 'delete') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') ab_out(['success' => false, 'error' => 'POST only'], 405);
    $ag = (int)($_POST['ag'] ?? 0);
    $bid = (int)($_POST['backup_id'] ?? 0);
    $a = ab_agency($connect, $ag);
    if (!$a) ab_out(['success' => false, 'error' => 'ไม่พบหน่วยงาน'], 404);
    if (trim((string)($_POST['confirm_code'] ?? '')) !== trim((string)$a['ag_job'])) ab_out(['success' => false, 'error' => 'รหัสหน่วยงานที่พิมพ์ยืนยันไม่ตรง']);
    if (($_POST['kept'] ?? '') !== '1') ab_out(['success' => false, 'error' => 'กรุณายืนยันว่าเก็บไฟล์สำรองไว้ที่อื่นแล้ว']);
    if ((string)($_SESSION['sess_user_agency'] ?? '') === (string)$ag) ab_out(['success' => false, 'error' => 'ลบหน่วยงานที่กำลังใช้งานอยู่ไม่ได้ — สลับไปหน่วยงานอื่นก่อน']);
    $b = ab_one($connect, "SELECT * FROM app_agency_backups WHERE id = $bid AND ag_id = $ag AND kind = 'backup' AND deleted_at IS NULL");
    if (!$b) ab_out(['success' => false, 'error' => 'ยังไม่มีไฟล์สำรองของหน่วยงานนี้ — ดาวน์โหลดไฟล์สำรองก่อน']);
    if (strtotime($b['created_at']) < time() - 86400) ab_out(['success' => false, 'error' => 'ไฟล์สำรองเก่าเกิน 24 ชั่วโมง — ดาวน์โหลดใหม่ก่อนลบ']);
    $plan = ab_plan($connect, $ag);
    $counts = ab_counts($connect, $plan);
    $bc = json_decode((string)$b['counts_json'], true) ?: [];
    foreach ($counts as $t => $n) if ((int)($bc[$t] ?? 0) !== $n)
        ab_out(['success' => false, 'stale' => true, 'error' => "ข้อมูลเปลี่ยนไปหลังสำรอง ($t) — ดาวน์โหลดไฟล์สำรองใหม่ก่อนลบ"]);

    @set_time_limit(0);
    // ไฟล์ที่จะลบ: ของหน่วยงานนี้ ยกเว้นที่หน่วยงานอื่นอ้างถึงด้วย
    list($files) = ab_agency_files($connect, $ag);
    $otherRef = [];
    foreach (ab_file_refs($connect, null) as $r) if ($r[0] !== (string)$ag) $otherRef[$r[1]] = 1;

    $agQ = "'$ag'";
    mysqli_begin_transaction($connect);
    $err = '';
    // ผู้ใช้ที่ยังเป็นผู้ดูแลหน่วยงานอื่น: ไม่ลบ ย้ายหน่วยงานหลักไปหน่วยงานแรกที่ดูแล · Super Admin ไม่ลบ
    $moved = 0;
    foreach (ab_rows($connect, "SELECT u.id, MIN(e.age_ag_id) AS other FROM tb_user u JOIN tb_agency_employer e ON e.age_user_id = u.user_id AND e.age_ag_id <> $ag
            WHERE u.user_agency = $agQ AND u.user_level <> 'super_admin' GROUP BY u.id") as $u) {
        if (mysqli_query($connect, "UPDATE tb_user SET user_agency = '" . (int)$u['other'] . "' WHERE id = " . (int)$u['id'])) $moved++;
    }
    $deleted = [];
    foreach (array_reverse($plan, true) as $t => $p) {
        $w = $p['where'];
        if ($t === 'tb_user') $w .= " AND user_level <> 'super_admin'";
        if (!mysqli_query($connect, "DELETE FROM `$t` WHERE $w")) { $err = "$t: " . mysqli_error($connect); break; }
        $deleted[$t] = mysqli_affected_rows($connect);
    }
    if ($err !== '') { mysqli_rollback($connect); ab_out(['success' => false, 'error' => 'ลบไม่สำเร็จ — ' . $err]); }
    mysqli_commit($connect);

    $fdel = 0; $fkeep = 0;
    foreach ($files as $key => $path) {
        if (isset($otherRef[$key])) { $fkeep++; continue; }
        if (@unlink($path)) $fdel++;
    }
    foreach (['upload', 'uploads/machine_docs'] as $d) {   // ลบโฟลเดอร์ว่างของหน่วยงาน
        $dir = "$ROOT/$d/$ag";
        if (!is_dir($dir)) continue;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) if ($f->isDir()) @rmdir($f->getPathname());
        @rmdir($dir);
    }
    $now = date('Y-m-d H:i:s');
    mysqli_query($connect, "UPDATE app_agency_backups SET deleted_at = '$now', deleted_by = " . ab_q($connect, $ME) . ",
        note = " . ab_q($connect, json_encode(['rows' => array_sum($deleted), 'files' => $fdel, 'files_kept' => $fkeep, 'users_moved' => $moved], JSON_UNESCAPED_UNICODE)) . ",
        updated_at = '$now', updated_by = " . ab_q($connect, $ME) . " WHERE id = $bid");
    ab_out(['success' => true, 'rows' => array_sum($deleted), 'files' => $fdel, 'files_kept' => $fkeep, 'users_moved' => $moved]);
}

/* =========================================================
 * restore — อัปโหลดทีละส่วน แล้วกู้คืน
 * ========================================================= */
function ab_upload_path($token) {
    if (!preg_match('/^[a-f0-9]{32}$/', (string)$token)) return '';
    return ab_tmp_dir() . '/agrs_' . $token . '.zip';
}
if ($action === 'restore_chunk') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') ab_out(['success' => false, 'error' => 'POST only'], 405);
    $token = (string)($_GET['token'] ?? '');
    $first = $token === '';
    if ($first) $token = bin2hex(random_bytes(16));
    $path = ab_upload_path($token);
    if ($path === '' || (!$first && !is_file($path))) ab_out(['success' => false, 'error' => 'การอัปโหลดหมดอายุ — เลือกไฟล์ใหม่']);
    $data = file_get_contents('php://input');
    if ($data === false || $data === '') ab_out(['success' => false, 'error' => 'ไม่ได้รับข้อมูล (ไฟล์ใหญ่เกินขีดจำกัดของ server ต่อครั้ง?)']);
    if (file_put_contents($path, $data, $first ? 0 : FILE_APPEND) === false) ab_out(['success' => false, 'error' => 'เขียนไฟล์ชั่วคราวไม่ได้']);
    ab_out(['success' => true, 'token' => $token, 'size' => filesize($path)]);
}

if ($action === 'restore_run' || $action === 'restore_check') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') ab_out(['success' => false, 'error' => 'POST only'], 405);
    $path = ab_upload_path($_POST['token'] ?? '');
    if ($path === '' || !is_file($path)) ab_out(['success' => false, 'error' => 'ไม่พบไฟล์ที่อัปโหลด — เลือกไฟล์ใหม่']);
    $fail = function ($msg) use ($path) { @unlink($path); ab_out(['success' => false, 'error' => $msg]); };
    if (!class_exists('ZipArchive')) $fail('server ไม่รองรับ ZIP');
    $sha = hash_file('sha256', $path);
    $rec = ab_one($connect, "SELECT * FROM app_agency_backups WHERE kind = 'backup' AND sha256 = " . ab_q($connect, $sha) . " ORDER BY id DESC LIMIT 1");
    if (!$rec) $fail('ไฟล์นี้ไม่ตรงกับไฟล์สำรองที่ระบบนี้สร้าง (ไฟล์ถูกแก้ไข เสียหาย หรือมาจากระบบอื่น)');
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) $fail('เปิดไฟล์ ZIP ไม่ได้');
    $m = json_decode((string)$zip->getFromName('manifest.json'), true);
    if (!is_array($m) || ($m['format'] ?? '') !== 'easypro-agency-backup') { $zip->close(); $fail('ไม่ใช่ไฟล์สำรองหน่วยงานของ EasyPro'); }
    $ag = (int)($m['agency']['id'] ?? 0);
    if ($ag <= 0 || $ag !== (int)$rec['ag_id']) { $zip->close(); $fail('ข้อมูลในไฟล์ไม่ตรงกับประวัติสำรอง'); }
    $exists = ab_agency($connect, $ag);
    $info = ['agency' => $m['agency'], 'created_at' => $m['created_at'], 'created_by' => $m['created_by'], 'rows' => (int)$m['rows'], 'files' => (int)$m['files'], 'exists' => (bool)$exists];
    if ($action === 'restore_check') { $zip->close(); ab_out(['success' => true] + $info); }
    if ($exists) { $zip->close(); $fail('หน่วยงานรหัส #' . $ag . ' ยังอยู่ในระบบ — กู้คืนทับไม่ได้'); }

    @set_time_limit(0);
    $spec = ab_spec();
    $have = [];
    foreach (ab_rows($connect, "SELECT TABLE_NAME AS t, COLUMN_NAME AS col FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()") as $r) $have[$r['t']][$r['col']] = 1;
    $result = []; $errors = [];
    // กู้คืนตามลำดับ spec (แม่ก่อนลูก) · ใส่ id เดิม · แถวที่ id ซ้ำกับข้อมูลปัจจุบันจะถูกข้าม (INSERT IGNORE)
    foreach ($spec as $t => $s) {
        if (!in_array($t, (array)$m['tables'], true)) continue;
        if (!isset($have[$t])) { $errors[] = "$t: ไม่มีตารางนี้ในระบบปัจจุบัน"; continue; }
        $st = $zip->getStream("data/$t.jsonl");
        if (!$st) continue;
        $total = 0; $ins = 0; $batch = []; $cols = null;
        $flush = function () use ($connect, $t, &$batch, &$cols, &$ins, &$errors) {
            if (!$batch) return;
            $sql = "INSERT IGNORE INTO `$t` (`" . implode('`,`', $cols) . "`) VALUES " . implode(',', $batch);
            if (mysqli_query($connect, $sql)) $ins += mysqli_affected_rows($connect);
            else $errors[] = "$t: " . mysqli_error($connect);
            $batch = [];
        };
        while (($line = fgets($st)) !== false) {
            $line = trim($line); if ($line === '') continue;
            $row = json_decode($line, true); if (!is_array($row)) continue;
            $total++;
            $rc = array_values(array_filter(array_keys($row), function ($k) use ($have, $t) { return isset($have[$t][$k]); }));
            if ($cols !== null && $rc !== $cols) $flush();
            $cols = $rc;
            $vals = [];
            foreach ($cols as $k) $vals[] = $row[$k] === null ? 'NULL' : ab_q($connect, $row[$k]);
            $batch[] = '(' . implode(',', $vals) . ')';
            if (count($batch) >= 200) $flush();
        }
        $flush();
        fclose($st);
        $result[$t] = ['total' => $total, 'inserted' => $ins];
    }
    // ไฟล์แนบ: เขียนกลับที่เดิม · ไม่ทับไฟล์ที่มีอยู่
    $fok = 0; $fskip = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        if (strpos($name, 'files/') !== 0 || substr($name, -1) === '/') continue;
        $key = substr($name, 6);
        $rel = ab_safe_rel(substr($key, strpos($key, '/') + 1));
        $dest = $rel === '' ? '' : ab_key_path($key);
        if ($dest === '' || is_file($dest)) { $fskip++; continue; }
        if (!is_dir(dirname($dest))) @mkdir(dirname($dest), 0775, true);
        $in = $zip->getStream($name); $out = @fopen($dest, 'wb');
        if ($in && $out) { stream_copy_to_stream($in, $out); $fok++; } else $fskip++;
        if ($in) fclose($in); if ($out) fclose($out);
    }
    $zip->close();
    @unlink($path);
    $ins = 0; $tot = 0; foreach ($result as $r) { $ins += $r['inserted']; $tot += $r['total']; }
    $now = date('Y-m-d H:i:s');
    $st = mysqli_prepare($connect, "INSERT INTO app_agency_backups (kind, ag_id, ag_code, ag_name, file_name, bytes, sha256, counts_json, rows_total, files_total, note, created_at, created_by)
        VALUES ('restore', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $cj = json_encode($result); $note = json_encode(['errors' => array_slice($errors, 0, 20)], JSON_UNESCAPED_UNICODE);
    $code = (string)($m['agency']['code'] ?? ''); $nm = (string)($m['agency']['name'] ?? ''); $fn = (string)$rec['file_name']; $by = (int)$rec['bytes'];
    mysqli_stmt_bind_param($st, 'isssissiisss', $ag, $code, $nm, $fn, $by, $sha, $cj, $ins, $fok, $note, $now, $ME);
    mysqli_stmt_execute($st);
    ab_out(['success' => true, 'agency' => $m['agency'], 'rows' => $tot, 'inserted' => $ins, 'skipped' => $tot - $ins,
        'files' => $fok, 'files_skipped' => $fskip, 'errors' => array_slice($errors, 0, 20)]);
}

/* =========================================================
 * history — หน่วยงานที่ลบไปแล้ว / กู้คืนแล้ว
 * ========================================================= */
if ($action === 'history') {
    $o = [];
    foreach (ab_rows($connect, "SELECT id, kind, ag_id, ag_code, ag_name, file_name, bytes, rows_total, files_total, note, deleted_at, deleted_by, created_at, created_by
            FROM app_agency_backups WHERE deleted_at IS NOT NULL OR kind = 'restore' ORDER BY COALESCE(deleted_at, created_at) DESC LIMIT 50") as $r) {
        $o[] = ['kind' => $r['kind'] === 'restore' ? 'restore' : 'delete', 'ag' => (int)$r['ag_id'], 'code' => $r['ag_code'], 'name' => $r['ag_name'],
            'file' => $r['file_name'], 'bytes' => (float)$r['bytes'], 'rows' => (int)$r['rows_total'], 'files' => (int)$r['files_total'],
            'at' => $r['deleted_at'] ?: $r['created_at'], 'by' => $r['deleted_at'] ? $r['deleted_by'] : $r['created_by'],
            'exists' => (bool)ab_agency($connect, $r['ag_id'])];
    }
    ab_out(['success' => true, 'items' => $o]);
}

ab_out(['success' => false, 'error' => 'unknown action'], 400);
