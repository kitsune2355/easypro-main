<?php
// config_ctrl/repair_track.php — ลิงก์ติดตามงานแจ้งซ่อม (สำหรับผู้แจ้ง เช่น เข้าผ่าน QR Code ด้วยบัญชีกลางของหน่วยงาน)
//  - ใบงานละ 1 รหัส (token สุ่ม 32 ตัว เดาไม่ได้) เก็บใน repair_track — สร้างตอนแจ้งซ่อม (save_repair_api2.php)
//  - track.php?t=<token> เปิดดูสถานะได้โดยไม่ต้องล็อกอิน (อ่านอย่างเดียว ไม่แสดงเบอร์โทร / ข้อมูลส่วนตัว)
//  - PHP 7.1+ (production)

require_once __DIR__ . '/repair_hold.php';   // rh_ensure / rh_reasons (ช่วงพักงาน)
require_once __DIR__ . '/repair_remind.php'; // rr_state (ปุ่ม "เตือนช่าง" ตอนงานพัก)
require_once __DIR__ . '/user_roles.php';    // ur_chat_on (หน่วยงานเปิดแชทให้ผู้แจ้งหรือไม่)

if (!function_exists('rt_ensure')) {

    function rt_ensure($connect) {
        static $done = false;
        if ($done) return;
        $done = true;
        mysqli_query($connect, "CREATE TABLE IF NOT EXISTS repair_track (
            rp_id INT NOT NULL PRIMARY KEY,
            token CHAR(32) NOT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uq_repair_track_token (token)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    // รหัสติดตามของใบงาน (มีแล้วใช้ของเดิม / ยังไม่มีสร้างใหม่) — คืน '' ถ้าสร้างไม่ได้
    function rt_token_for($connect, $rp_id) {
        $rp_id = (int)$rp_id;
        if ($rp_id <= 0) return '';
        rt_ensure($connect);
        $st = mysqli_prepare($connect, "SELECT token FROM repair_track WHERE rp_id = ? LIMIT 1");
        if ($st) {
            mysqli_stmt_bind_param($st, 'i', $rp_id);
            mysqli_stmt_execute($st);
            mysqli_stmt_bind_result($st, $tok);
            $found = mysqli_stmt_fetch($st) ? (string)$tok : '';
            mysqli_stmt_close($st);
            if ($found !== '') return $found;
        }
        for ($i = 0; $i < 3; $i++) {
            $tok = bin2hex(random_bytes(16));
            $st = mysqli_prepare($connect, "INSERT IGNORE INTO repair_track (rp_id, token, created_at) VALUES (?, ?, NOW())");
            if (!$st) return '';
            mysqli_stmt_bind_param($st, 'is', $rp_id, $tok);
            mysqli_stmt_execute($st);
            $ok = mysqli_stmt_affected_rows($st) > 0;
            mysqli_stmt_close($st);
            if ($ok) return $tok;
        }
        return '';
    }

    // token => rp_id (0 = ไม่พบ / รูปแบบผิด)
    function rt_rp_id($connect, $token) {
        $token = strtolower(trim((string)$token));
        if (!preg_match('/^[0-9a-f]{32}$/', $token)) return 0;
        rt_ensure($connect);
        $st = mysqli_prepare($connect, "SELECT rp_id FROM repair_track WHERE token = ? LIMIT 1");
        if (!$st) return 0;
        mysqli_stmt_bind_param($st, 's', $token);
        mysqli_stmt_execute($st);
        mysqli_stmt_bind_result($st, $id);
        $rp = mysqli_stmt_fetch($st) ? (int)$id : 0;
        mysqli_stmt_close($st);
        return $rp;
    }

    // URL ของหน้าติดตาม (โฟลเดอร์เดียวกับหน้าที่เรียก)
    function rt_url($token) {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        return ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '') . $dir . '/track.php?t=' . $token;
    }

    // สถานะของใบงานสำหรับผู้แจ้ง: ['key' => pending|received|inprogress|hold|completed|cancel, 'label' => ...]
    function rt_status($row, $activeHold) {
        $s = strtolower((string)$row['status']);
        if ($s === 'cancel' || $s === 'canceled') return ['key' => 'cancel', 'label' => 'ยกเลิก'];
        if ($s === 'completed' || $s === 'feedback') return ['key' => 'completed', 'label' => 'ซ่อมเสร็จแล้ว'];
        if ($activeHold) return ['key' => 'hold', 'label' => 'พักงาน'];
        if ($s === 'inprogress' || $s === 'in_progress') return ['key' => 'inprogress', 'label' => 'กำลังดำเนินการ'];
        if (!empty($row['received_date'])) return ['key' => 'received', 'label' => 'รับเรื่องแล้ว'];
        return ['key' => 'pending', 'label' => 'รอดำเนินการ'];
    }

    // ===== ข้อมูลใบงานสำหรับผู้แจ้ง (track.php / handle_my_repairs.php) =====
    function tk_rows($connect, $sql, $types = '', $params = []) {
        $st = mysqli_prepare($connect, $sql);
        if (!$st) return [];
        if ($types !== '') {
            $refs = [];
            foreach ($params as $k => $v) $refs[$k] = &$params[$k];
            array_unshift($refs, $types);
            call_user_func_array([$st, 'bind_param'], $refs);
        }
        mysqli_stmt_execute($st);
        $res = mysqli_stmt_get_result($st);
        $out = [];
        if ($res) while ($r = mysqli_fetch_assoc($res)) $out[] = $r;
        mysqli_stmt_close($st);
        return $out;
    }

    // ใบงาน + ชื่อสถานที่ + เครื่องจักร
    function tk_job($connect, $rp_id) {
        $rows = tk_rows($connect, "SELECT r.id, r.rp_format, r.report_date, r.report_time, r.problem_detail, r.urgency, r.status,
                r.received_date, r.process_date, r.process_time, r.completed_date, r.completed_time, r.completed_solution, r.ag_id, r.updated_at, r.video_url,
                ta.area_name AS building_name, tac.ac_name AS floor_name, tar.ar_name AS room_name, a.asset_name, a.ass_code,
                rs.rps_name AS job_type_name, rg.rpg_name AS service_type_name
            FROM repair_requests r
            LEFT JOIN tb_area ta ON r.building = ta.area_id
            LEFT JOIN tb_area_class tac ON r.floor = tac.ac_id
            LEFT JOIN tb_area_room tar ON r.room = tar.ar_id
            LEFT JOIN tb_ass_list a ON a.ass_id = r.machine_id
            LEFT JOIN tb_repair_system rs ON rs.rps_id = r.job_type
            LEFT JOIN tb_repair_group rg ON rg.rpg_id = r.service_type
            WHERE r.id = ? LIMIT 1", 'i', [$rp_id]);
        return $rows ? $rows[0] : null;
    }

    function tk_holds($connect, $rp_id) {
        rh_ensure($connect);
        return tk_rows($connect, "SELECT id, reason, eta, detail_json, started_at, ended_at FROM repair_holds WHERE rp_id = ? ORDER BY started_at ASC, id ASC", 'i', [$rp_id]);
    }

    // รายละเอียดการพักงานที่แสดงต่อผู้แจ้งได้: อื่นๆ = เหตุผลที่ช่างพิมพ์ · รอเข้าพื้นที่ = วันนัด
    function tk_hold_why($h) {
        $d = json_decode((string)(isset($h['detail_json']) ? $h['detail_json'] : ''), true);
        if (!is_array($d)) return '';
        if ($h['reason'] === 'other' && !empty($d['why'])) return trim((string)$d['why']);
        if ($h['reason'] === 'access' && !empty($d['appt'])) return 'นัดเข้าพื้นที่ ' . tk_thdate($d['appt']);
        return '';
    }

    // วันที่ไทย เช่น "16 ธ.ค. 2569 09:04 น." (ไม่มีเวลา / 00:00 => เฉพาะวันที่)
    function tk_thdate($d, $t = '') {
        static $M = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
        $d = trim((string)$d);
        if ($d === '' || strpos($d, '0000') === 0) return '';
        $ts = strtotime($d . ($t ? ' ' . $t : ''));
        if (!$ts) return '';
        $s = (int)date('j', $ts) . ' ' . $M[(int)date('n', $ts)] . ' ' . ((int)date('Y', $ts) + 543);
        if ($t !== '' || strlen($d) > 10) { $hm = date('H:i', $ts); if ($hm !== '00:00') $s .= ' ' . $hm . ' น.'; }
        return $s;
    }

    // รูป/วิดีโอใน /API_es/uploads/<path>/<file> — โฟลเดอร์ API_es อยู่ที่รากเว็บ (ข้างโฟลเดอร์ระบบ /es/) เหมือน handle_work_history.php
    function tk_img($path, $file) {
        $rel = trim(str_replace('\\', '/', (string)$path), '/');
        $rel = ($rel !== '' && $rel !== '.' ? $rel . '/' : '') . trim((string)$file);
        if (preg_match('#^https?://#i', $rel)) return $rel;
        return '/API_es/uploads/' . implode('/', array_map('rawurlencode', explode('/', $rel)));
    }

    // ===== ประเมินความพึงพอใจโดยผู้แจ้ง (handle_repair_eval.php) — ตารางเดียวกับแบบประเมินทางอีเมล (tb_repair_evaluation) =====
    function tk_eval_labels() { return [5 => 'ดีมาก', 4 => 'ดี', 3 => 'ปานกลาง', 2 => 'พอใช้', 1 => 'ควรปรับปรุง']; }

    // ผลประเมินรอบล่าสุดของใบงาน: null = ระบบประเมินไม่พร้อม (ไม่มีตาราง) · done=false => ยังประเมินได้
    function tk_eval($connect, $rp_id, $ag_id) {
        $st = mysqli_prepare($connect, "SELECT status, score, comment, submitted_at FROM tb_repair_evaluation WHERE rp_id = ? AND ag_id = ? ORDER BY id DESC LIMIT 1");
        if (!$st) return null;
        $rp_id = (int)$rp_id; $ag_id = (string)$ag_id;
        mysqli_stmt_bind_param($st, 'is', $rp_id, $ag_id);
        mysqli_stmt_execute($st);
        $res = mysqli_stmt_get_result($st);
        $r = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($st);
        if (!$r || $r['status'] !== 'completed') return ['done' => false];
        $L = tk_eval_labels();
        $sc = (int)$r['score'];
        return ['done' => true, 'score' => $sc, 'label' => isset($L[$sc]) ? $L[$sc] : '', 'comment' => (string)$r['comment'], 'at' => tk_thdate($r['submitted_at'])];
    }

    // รายละเอียดสำหรับผู้แจ้ง (หน้าเว็บ + api=detail) — null = ไม่พบ
    //  steps: [{title, time, detail, state: done|current|todo|cancel}]
    function tk_detail($connect, $rp_id) {
        $job = $rp_id ? tk_job($connect, $rp_id) : null;
        if (!$job) return null;
        $holds = tk_holds($connect, $rp_id);
        $activeHold = false;
        foreach ($holds as $h) if (empty($h['ended_at'])) $activeHold = $h;
        $status = rt_status($job, $activeHold);
        $key = $status['key'];
        $reasons = rh_reasons();
        // ช่าง: ชื่อ (ไม่แสดงนามสกุล / เบอร์)
        $techs = array_values(array_unique(array_filter(array_map(function ($r) { return trim((string)$r['user_name']); },
            tk_rows($connect, "SELECT user_name FROM repair_request_responsible WHERE repair_request_id = ? ORDER BY id ASC", 'i', [$rp_id])))));
        $imgs = function ($rows) { return array_map(function ($r) { return tk_img($r['path'], $r['file_name']); }, $rows); };
        $before = $imgs(tk_rows($connect, "SELECT path, file_name FROM repair_images WHERE repair_request_id = ? ORDER BY created_at ASC, id ASC LIMIT 5", 'i', [$rp_id]));
        $after = $key === 'completed' ? $imgs(tk_rows($connect, "SELECT path, file_name FROM repair_completed_images WHERE repair_request_id = ? ORDER BY uploaded_at ASC, id ASC LIMIT 6", 'i', [$rp_id])) : [];
        $ag = tk_rows($connect, "SELECT ag_contract FROM tb_agency WHERE ag_id = ? LIMIT 1", 's', [(string)$job['ag_id']]);
        $agLogo = '';
        if (is_file(__DIR__ . '/agency_logo.php')) {
            require_once __DIR__ . '/agency_logo.php';
            $p = agl_path($connect, (int)$job['ag_id']);
            if ($p !== '') $agLogo = $p . '?v=' . @filemtime(dirname(__DIR__) . '/' . $p);
        }
        $urgMap = ['low' => 'ต่ำ', 'medium' => 'ปานกลาง', 'high' => 'สูง', 'critical' => 'เร่งด่วนมาก'];
        $urg = strtolower((string)$job['urgency']);

        $step = function ($title, $time, $detail, $state) { return ['title' => $title, 'time' => $time, 'detail' => $detail, 'state' => $state]; };
        $steps = [$step('แจ้งซ่อม', tk_thdate($job['report_date'], $job['report_time']), 'เลขที่ ' . $job['rp_format'], 'done')];
        if ($key === 'cancel') {
            $steps[] = $step('ยกเลิกงาน', tk_thdate($job['updated_at']), 'งานนี้ถูกยกเลิก หากยังมีปัญหา กรุณาแจ้งซ่อมใหม่', 'cancel');
        } else {
            $recv = tk_thdate($job['received_date']);
            $started = in_array($key, ['inprogress', 'hold', 'completed'], true);
            $steps[] = $step('รับเรื่อง', $recv ?: ($started ? tk_thdate($job['process_date'], $job['process_time']) : ''), ($started || $recv) ? '' : 'รอเจ้าหน้าที่รับเรื่อง', ($recv || $started) ? 'done' : 'current');
            $steps[] = $step('ช่างกำลังดำเนินการ', $started ? tk_thdate($job['process_date'], $job['process_time']) : '',
                             $techs ? 'ช่าง: ' . implode(', ', $techs) : '', $started ? ($key === 'inprogress' ? 'current' : 'done') : 'todo');
            foreach ($holds as $h) {
                $why = tk_hold_why($h);
                $det = ($why !== '' ? $why . ' · ' : '') . (empty($h['ended_at']) ? ('ยังพักอยู่' . (!empty($h['eta']) ? ' · คาดว่ากลับมาทำ ' . tk_thdate($h['eta']) : '')) : 'กลับมาดำเนินการ ' . tk_thdate($h['ended_at']));
                $steps[] = $step('พักงาน — ' . (isset($reasons[$h['reason']]) ? $reasons[$h['reason']] : $h['reason']), tk_thdate($h['started_at']), $det, empty($h['ended_at']) ? 'current' : 'done');
            }
            $steps[] = $step('ซ่อมเสร็จแล้ว', $key === 'completed' ? tk_thdate($job['completed_date'], $job['completed_time']) : '', '', $key === 'completed' ? 'done' : 'todo');
        }
        // ระยะเวลาซ่อม (เริ่มทำ → เสร็จ หักช่วงพักงาน)
        $duration = '';
        if ($key === 'completed' && !empty($job['process_date']) && !empty($job['completed_date'])) {
            $t0 = strtotime($job['process_date'] . ' ' . ($job['process_time'] ?: '00:00:00'));
            $t1 = strtotime($job['completed_date'] . ' ' . ($job['completed_time'] ?: '00:00:00'));
            if ($t0 && $t1 && $t1 >= $t0) {
                $sec = $t1 - $t0;
                foreach ($holds as $h) {
                    $a = max($t0, strtotime($h['started_at'])); $b = min($t1, $h['ended_at'] ? strtotime($h['ended_at']) : $t1);
                    if ($b > $a) $sec -= ($b - $a);
                }
                $sec = max(0, $sec);
                $dd = intdiv($sec, 86400); $hh = intdiv($sec % 86400, 3600); $mm = intdiv($sec % 3600, 60);
                $duration = $sec < 60 ? 'น้อยกว่า 1 นาที' : trim(($dd ? $dd . ' วัน ' : '') . ($hh ? $hh . ' ชม. ' : '') . ($mm ? $mm . ' นาที' : ''));
            }
        }
        // ปุ่ม "เตือนช่าง" (เฉพาะตอนพักงาน)
        $remind = null;
        if ($key === 'hold' && $activeHold) {
            $rs = rr_state($connect, $rp_id, $activeHold['id']);
            $remind = ['can' => $rs['can'], 'count' => $rs['count'], 'last' => $rs['last'] ? tk_thdate($rs['last']) : '',
                       'next' => $rs['next'] ? tk_thdate($rs['next']) : '', 'hours' => RR_COOLDOWN_HOURS];
        }
        $video = trim((string)$job['video_url']);
        return [
            'rp' => $job['rp_format'], 'status' => $key, 'label' => $status['label'],
            'problem' => (string)$job['problem_detail'],
            'job_type' => (string)$job['job_type_name'], 'service_type' => (string)$job['service_type_name'],
            'received' => tk_thdate($job['received_date']),
            'started' => in_array($key, ['inprogress', 'hold', 'completed'], true) ? tk_thdate($job['process_date'], $job['process_time']) : '',
            'completed' => $key === 'completed' ? tk_thdate($job['completed_date'], $job['completed_time']) : '',
            'duration' => $duration,
            'video' => $video !== '' ? tk_img(dirname($video), basename($video)) : '',
            'location' => implode(' / ', array_filter([$job['building_name'], $job['floor_name'], $job['room_name']])),
            'asset' => trim($job['ass_code'] . ' ' . $job['asset_name']),
            'urgency' => isset($urgMap[$urg]) ? $urgMap[$urg] : '',
            'report' => tk_thdate($job['report_date'], $job['report_time']), 'report_date' => $job['report_date'],
            'agency' => $ag ? $ag[0]['ag_contract'] : '', 'logo' => $agLogo,
            'techs' => $techs, 'before' => $before, 'after' => $after,
            // งานที่พักอยู่: เหตุผล + รายละเอียดที่ผู้แจ้งควรรู้ + วันที่คาดว่ากลับมาทำ (ไม่ส่ง ผู้รับเหมา/ค่าใช้จ่าย/PO/หมายเหตุภายใน)
            'hold' => $activeHold ? ['reason' => isset($reasons[$activeHold['reason']]) ? $reasons[$activeHold['reason']] : $activeHold['reason'],
                                     'why' => tk_hold_why($activeHold), 'since' => tk_thdate($activeHold['started_at']),
                                     'eta' => !empty($activeHold['eta']) ? tk_thdate($activeHold['eta']) : ''] : null,
            'solution' => $key === 'completed' ? ((string)$job['completed_solution'] ?: 'ซ่อมเสร็จเรียบร้อย') : '',
            'steps' => $steps,
            'remind' => $remind,
            'chat' => ur_chat_on($connect, $job['ag_id'], 'employer'),   // แชทกับช่าง (ตั้งที่ agency.php · ระดับผู้ใช้งานทั่วไป)
            'eval' => $key === 'completed' ? tk_eval($connect, $rp_id, $job['ag_id']) : null,   // ประเมินความพึงพอใจ (งานเสร็จแล้ว)
            'updated' => tk_thdate(date('Y-m-d H:i:s')),
        ];
    }
}
