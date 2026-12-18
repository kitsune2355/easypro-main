<?php
// สุขภาพระบบ — Super Admin เท่านั้น (แท็บ สุขภาพระบบ ใน agency.php) · อ่านอย่างเดียว
//  GET ?action=summary   งานเบื้องหลัง (cron / SLA / PM) · อีเมล · แจ้งเตือนมือถือ · พื้นที่ดิสก์
//  GET ?action=storage   พื้นที่ไฟล์แนบแยกหน่วยงาน (นับจากไฟล์จริง — ใช้เวลาตามจำนวนไฟล์ จึงแยกเป็นปุ่มคำนวณ)
//  PHP 7.1+ (production)
@session_start();
date_default_timezone_set('Asia/Bangkok');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
include 'config_ctrl/connect.php';
mysqli_set_charset($connect, 'utf8mb4');

function sh_out($a, $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
if (empty($_SESSION['sess_user_id_es'])) sh_out(['success' => false, 'error' => 'กรุณาเข้าสู่ระบบใหม่'], 401);
if (($_SESSION['sess_user_level_es'] ?? '') !== 'super_admin') sh_out(['success' => false, 'error' => 'เฉพาะ Super Admin'], 403);

function sh_rows($connect, $sql) { $o = []; $r = @mysqli_query($connect, $sql); if ($r) while ($x = mysqli_fetch_assoc($r)) $o[] = $x; return $o; }
function sh_one($connect, $sql) { $r = sh_rows($connect, $sql); return $r ? $r[0] : null; }
function sh_has_table($connect, $t) { $r = @mysqli_query($connect, "SHOW TABLES LIKE '" . mysqli_real_escape_string($connect, $t) . "'"); return $r && mysqli_num_rows($r) > 0; }
$ROOT = __DIR__;
$action = $_GET['action'] ?? 'summary';

if ($action === 'summary') {
    $now = time();
    $ago = function ($dt) use ($now) { return $dt ? max(0, $now - strtotime($dt)) : null; };

    // ---------- งานเบื้องหลัง ----------
    $runs = [];
    if (sh_has_table($connect, 'app_job_runs')) foreach (sh_rows($connect, "SELECT name, last_run FROM app_job_runs") as $r) $runs[$r['name']] = $r['last_run'];
    $cronLast = $runs['cron'] ?? null;
    $slaLast = $runs['sla_alert'] ?? null;
    $db = (string)(sh_one($connect, "SELECT DATABASE() AS d")['d'] ?? '');
    $pmState = @json_decode((string)@file_get_contents($ROOT . '/last_pm_alert_run.txt'), true);
    $pmLast = (is_array($pmState) && isset($pmState[$db])) ? $pmState[$db] : null;
    $cronAge = $ago($cronLast);
    $jobs = [
        // cron ของ server ตั้งไว้ทุก 5 นาที => เกิน 15 นาที = ไม่ทำงาน
        'cron' => ['last' => $cronLast, 'age' => $cronAge, 'status' => $cronLast === null ? 'never' : ($cronAge <= 900 ? 'ok' : ($cronAge <= 3600 ? 'warn' : 'bad'))],
        'sla' => ['last' => $slaLast, 'age' => $ago($slaLast), 'status' => $slaLast === null ? 'never' : ($ago($slaLast) <= 1800 ? 'ok' : ($ago($slaLast) <= 86400 ? 'warn' : 'bad'))],
        // แจ้งเตือน PM วันละครั้งหลัง 07:00 => วันนี้ (หรือก่อน 7 โมงยังเป็นเมื่อวาน) = ปกติ
        'pm' => ['last' => $pmLast, 'status' => $pmLast === null ? 'never'
            : ($pmLast >= date('Y-m-d') || ((int)date('G') < 8 && $pmLast >= date('Y-m-d', strtotime('-1 day'))) ? 'ok' : ($pmLast >= date('Y-m-d', strtotime('-2 day')) ? 'warn' : 'bad'))],
    ];

    // ---------- อีเมล ----------
    $ms = sh_has_table($connect, 'app_mail_settings') ? sh_one($connect, "SELECT smtp_host, smtp_user, from_email, last_test_at, last_test_ok, last_test_msg FROM app_mail_settings WHERE id = 1") : null;
    $mail = [
        'configured' => $ms && trim((string)$ms['smtp_host']) !== '',
        'host' => $ms ? (string)$ms['smtp_host'] : '', 'from' => $ms ? (string)($ms['from_email'] ?: $ms['smtp_user']) : '',
        'test_at' => $ms['last_test_at'] ?? null, 'test_ok' => isset($ms['last_test_ok']) ? (int)$ms['last_test_ok'] : null, 'test_msg' => $ms['last_test_msg'] ?? '',
        'kinds' => [], 'fails' => [],
    ];
    $since = date('Y-m-d H:i:s', strtotime('-30 days'));
    $agName = [];
    foreach (sh_rows($connect, "SELECT ag_id, ag_contract FROM tb_agency") as $r) $agName[(string)$r['ag_id']] = $r['ag_contract'];
    // แจ้งซ่อมใหม่ (app_mail_log — เริ่มบันทึกตั้งแต่อัปเดตนี้)
    if (sh_has_table($connect, 'app_mail_log')) {
        $r = sh_one($connect, "SELECT SUM(ok = 1) AS ok, SUM(ok = 0) AS fail, MAX(created_at) AS last FROM app_mail_log WHERE kind = 'repair' AND created_at >= '$since'");
        $mail['kinds'][] = ['k' => 'repair', 'label' => 'แจ้งซ่อมใหม่', 'ok' => (int)($r['ok'] ?? 0), 'fail' => (int)($r['fail'] ?? 0), 'last' => $r['last'] ?? null, 'logged' => true];
        foreach (sh_rows($connect, "SELECT ag_id, recipient, error_message, created_at FROM app_mail_log WHERE ok = 0 AND created_at >= '$since' ORDER BY id DESC LIMIT 10") as $x)
            $mail['fails'][] = ['kind' => 'แจ้งซ่อมใหม่', 'ag' => $agName[(string)$x['ag_id']] ?? '', 'to' => $x['recipient'], 'error' => (string)$x['error_message'], 'at' => $x['created_at']];
    } else {
        $mail['kinds'][] = ['k' => 'repair', 'label' => 'แจ้งซ่อมใหม่', 'ok' => 0, 'fail' => 0, 'last' => null, 'logged' => false];
    }
    // ส่งแบบประเมิน (tb_email_notify_eval_log)
    if (sh_has_table($connect, 'tb_email_notify_eval_log')) {
        $r = sh_one($connect, "SELECT SUM(send_status = 'sent') AS ok, SUM(send_status = 'failed') AS fail, MAX(created_at) AS last FROM tb_email_notify_eval_log WHERE created_at >= '$since'");
        $mail['kinds'][] = ['k' => 'eval', 'label' => 'แบบประเมินงานซ่อม', 'ok' => (int)($r['ok'] ?? 0), 'fail' => (int)($r['fail'] ?? 0), 'last' => $r['last'] ?? null, 'logged' => true];
        foreach (sh_rows($connect, "SELECT ag_id, recipient_email, error_message, created_at FROM tb_email_notify_eval_log WHERE send_status = 'failed' AND created_at >= '$since' ORDER BY id DESC LIMIT 10") as $x)
            $mail['fails'][] = ['kind' => 'แบบประเมิน', 'ag' => $agName[(string)$x['ag_id']] ?? '', 'to' => $x['recipient_email'], 'error' => (string)$x['error_message'], 'at' => $x['created_at']];
    }
    usort($mail['fails'], function ($a, $b) { return strcmp($b['at'], $a['at']); });
    $mail['fails'] = array_slice($mail['fails'], 0, 10);

    // ---------- แจ้งเตือนมือถือ (Web Push) ----------
    $push = null;
    if (sh_has_table($connect, 'push_subscriptions')) {
        $r = sh_one($connect, "SELECT COUNT(*) AS n, SUM(fail_count > 0) AS failing, SUM(last_seen >= '$since') AS active FROM push_subscriptions");
        $q = sh_has_table($connect, 'push_queue') ? sh_one($connect, "SELECT SUM(pulled_at IS NULL AND created_at < NOW() - INTERVAL 1 DAY) AS stuck FROM push_queue") : null;
        $push = ['devices' => (int)($r['n'] ?? 0), 'active' => (int)($r['active'] ?? 0), 'failing' => (int)($r['failing'] ?? 0), 'stuck' => (int)($q['stuck'] ?? 0)];
    }

    // ---------- ดิสก์ ----------
    $free = @disk_free_space($ROOT); $tot = @disk_total_space($ROOT);
    $disk = ($free !== false && $tot) ? ['free' => (float)$free, 'total' => (float)$tot] : null;

    sh_out(['success' => true, 'now' => date('Y-m-d H:i:s'), 'php' => PHP_VERSION, 'jobs' => $jobs, 'mail' => $mail, 'push' => $push, 'disk' => $disk]);
}

if ($action === 'storage') {
    @set_time_limit(120);
    $agName = [];
    foreach (sh_rows($connect, "SELECT ag_id, ag_contract, ag_job FROM tb_agency") as $r) $agName[(string)$r['ag_id']] = ['name' => $r['ag_contract'], 'code' => $r['ag_job']];
    $per = [];      // ag => [cat => bytes]
    $files = [];    // ag => จำนวนไฟล์
    $seen = [];     // ไฟล์ที่นับแล้ว (realpath) — กันนับซ้ำ / ใช้หาไฟล์ที่ไม่ระบุหน่วยงาน
    $add = function ($ag, $cat, $path) use (&$per, &$files, &$seen) {
        if ($path === '' || !is_file($path)) return;
        $rp = realpath($path); if ($rp === false || isset($seen[$rp])) return;
        $seen[$rp] = 1;
        $ag = (string)(int)$ag;
        if (!isset($per[$ag])) $per[$ag] = [];
        $per[$ag][$cat] = ($per[$ag][$cat] ?? 0) + (int)@filesize($rp);
        $files[$ag] = ($files[$ag] ?? 0) + 1;
    };
    $walk = function ($dir, $fn) {
        if (!is_dir($dir)) return;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) if ($f->isFile()) $fn($f->getPathname());
    };
    // รูปแจ้งซ่อม / รูปปิดงาน — เก็บที่ ../API_es/uploads/ (ใช้ร่วมกับแอปมือถือ)
    $api = dirname($ROOT) . '/API_es/uploads/';
    foreach (['repair_images', 'repair_completed_images'] as $t) {
        if (!sh_has_table($connect, $t)) continue;
        foreach (sh_rows($connect, "SELECT r.ag_id, i.path, i.file_name FROM $t i JOIN repair_requests r ON r.id = i.repair_request_id") as $x) {
            $p = trim((string)$x['path'], '/'); $fn = basename((string)$x['file_name']);
            $add($x['ag_id'], 'repair', $api . ($p !== '' ? $p . '/' : '') . $fn);
        }
    }
    // PM: รูปผลตรวจ + ลายเซ็นผู้ตรวจ / ผู้อนุมัติ / ผู้ประเมิน + ไฟล์แนบเช็คชีต
    $pmSql = [
        "SELECT w.ag_id, i.result_photo_path AS p FROM pm_work_record_items i JOIN pm_work_records w ON w.id = i.work_record_id WHERE i.result_photo_path <> ''",
        "SELECT ag_id, inspector_signature_path AS p FROM pm_work_records WHERE inspector_signature_path <> ''",
        "SELECT ag_id, signature_path AS p FROM pm_work_approvals WHERE signature_path <> ''",
        "SELECT w.ag_id, e.evaluator_signature_path AS p FROM pm_work_evaluations e JOIN pm_work_records w ON w.id = e.work_record_id WHERE e.evaluator_signature_path <> ''",
        "SELECT c.ag_id, f.file_path AS p FROM pm_checksheet_files f JOIN pm_checksheets c ON c.id = f.checksheet_id WHERE f.file_path <> ''",
    ];
    foreach ($pmSql as $sql) foreach (sh_rows($connect, $sql) as $x) $add($x['ag_id'], 'pm', $ROOT . '/' . ltrim((string)$x['p'], '/'));
    // โฟลเดอร์แยกหน่วยงานอยู่แล้ว: รูปจดมิเตอร์ upload/<ag>/ · เอกสารเครื่องจักร uploads/machine_docs/<ag>/
    foreach ([['upload', 'meter'], ['uploads/machine_docs', 'machine']] as $d) {
        if (!is_dir($ROOT . '/' . $d[0])) continue;
        foreach (scandir($ROOT . '/' . $d[0]) as $sub) {
            if (!ctype_digit($sub)) continue;
            $walk($ROOT . '/' . $d[0] . '/' . $sub, function ($p) use ($add, $sub, $d) { $add($sub, $d[1], $p); });
        }
    }
    // ไฟล์ที่เหลือในโฟลเดอร์อัปโหลด (ไม่รู้หน่วยงาน) — รวมเป็นแถวเดียว
    $other = 0; $otherN = 0;
    foreach ([$ROOT . '/uploads', $ROOT . '/upload', $ROOT . '/AttFile', $api] as $d) {
        $walk($d, function ($p) use (&$seen, &$other, &$otherN) {
            $rp = realpath($p); if ($rp === false || isset($seen[$rp])) return;
            $seen[$rp] = 1; $other += (int)@filesize($rp); $otherN++;
        });
    }
    $out = [];
    foreach ($per as $ag => $cats) {
        $out[] = ['ag_id' => (int)$ag, 'name' => $agName[$ag]['name'] ?? ('หน่วยงาน #' . $ag), 'code' => $agName[$ag]['code'] ?? '',
            'files' => $files[$ag] ?? 0, 'total' => array_sum($cats), 'cats' => $cats, 'missing' => !isset($agName[$ag])];
    }
    usort($out, function ($a, $b) { return $b['total'] <=> $a['total']; });
    sh_out(['success' => true, 'agencies' => $out, 'other' => ['bytes' => $other, 'files' => $otherN]]);
}

sh_out(['success' => false, 'error' => 'unknown action'], 400);
