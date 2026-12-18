<?php
// config_ctrl/sla_alert.php — งานเกิน SLA 1 (ระยะเวลาตอบรับ: แจ้งเรื่อง → รับงาน) แต่ยังไม่มีใครกดรับงาน => แจ้งเตือนช่าง
//  - SLA: job_sla_settings (ตั้งค่าข้อมูล → SLA · settings_job_sla.php) ตามหน่วยงาน + ประเภทงาน (repair_requests.job_type = rps_id)
//         ไม่มีของประเภทงานนั้น => ใช้แถวที่ไม่ระบุประเภท (rps_id NULL) · ไม่ได้ตั้ง / 0 ชม. => ไม่แจ้ง
//  - เตือนครั้งแรกเมื่อเลยกำหนด แล้วเตือนซ้ำทุก "ระยะเวลา SLA ของงานนั้น" (เช่น SLA 30 นาที => ทุก 30 นาที · SLA 4 ชม. => ทุก 4 ชม.)
//    ไม่ถี่กว่า SLA_ALERT_MIN_REPEAT_MIN นาที · เลิกเตือนเมื่อเตือนมาแล้ว SLA_ALERT_STOP_HOURS ชม. · หยุดเองเมื่อมีผู้รับงาน
//  - ไม่ให้รก: กระดิ่ง 1 รายการต่อหน่วยงาน (type 'sla_overdue_summary' — อัปเดตที่เดิม ขึ้นบนสุด/ยังไม่อ่าน)
//              Web Push รอบเดียวกันหลายงาน => 1 ข้อความสรุปต่อเครื่อง · งานเดียว => ข้อความของงานนั้น
//  - ผู้รับ: ช่างที่รับผิดชอบงาน (repair_request_responsible) — ยังไม่มอบหมาย => เจ้าหน้าที่ทุกคนของหน่วยงาน
//  - ยังไม่รับงาน = status 'pending' และยังไม่มี received_date · เริ่มแจ้งเฉพาะงานที่เพิ่งเกิน SLA ภายใน SLA_ALERT_LOOKBACK_HOURS
//  เรียกจาก: notification_api.php (ทุกครั้งที่กระดิ่งโหลด — ไม่เกินนาทีละครั้ง) และ cron_sla_alert.php (cron ของ server)
//  PHP 7.1+ (production)

require_once __DIR__ . '/web_push.php';

if (!function_exists('sla_alert_run')) {

    define('SLA_ALERT_LOOKBACK_HOURS', 24);   // เริ่มแจ้งเฉพาะงานที่เกิน SLA มาไม่เกินกี่ชั่วโมง (งานค้างเก่าไม่แจ้งย้อนหลัง)
    define('SLA_ALERT_MIN_INTERVAL', 60);     // ตรวจได้บ่อยสุดทุกกี่วินาที
    define('SLA_ALERT_MIN_REPEAT_MIN', 15);   // เตือนซ้ำถี่สุดทุกกี่นาที (SLA สั้นกว่านี้ใช้ค่านี้)
    define('SLA_ALERT_STOP_HOURS', 24);       // เตือนซ้ำได้นานสุดกี่ชั่วโมงนับจากเตือนครั้งแรก
    define('SLA_ALERT_SUMMARY_LIST', 5);      // สรุปแสดงเลขที่ใบงานกี่งาน (ที่เหลือ "และอีก N งาน")

    function sla_alert_ensure($connect) {
        mysqli_query($connect, "CREATE TABLE IF NOT EXISTS repair_sla_alerts (
            rp_id INT NOT NULL PRIMARY KEY,
            ag_id VARCHAR(15) NOT NULL DEFAULT '',
            sla_hours DECIMAL(8,2) NOT NULL DEFAULT 0,
            due_at DATETIME NOT NULL,
            sent_count INT NOT NULL DEFAULT 0,
            last_sent_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            created_by VARCHAR(20) NOT NULL DEFAULT 'system',
            updated_at DATETIME NULL,
            updated_by VARCHAR(20) NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $c = mysqli_query($connect, "SHOW COLUMNS FROM repair_sla_alerts LIKE 'last_sent_at'");
        if ($c && mysqli_num_rows($c) === 0) {
            mysqli_query($connect, "ALTER TABLE repair_sla_alerts ADD COLUMN last_sent_at DATETIME NULL AFTER sent_count");
            mysqli_query($connect, "UPDATE repair_sla_alerts SET last_sent_at = created_at WHERE last_sent_at IS NULL");
        }
        mysqli_query($connect, "CREATE TABLE IF NOT EXISTS app_job_runs (
            name VARCHAR(60) NOT NULL PRIMARY KEY,
            last_run DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    // "30 นาที" / "2 ชม. 15 นาที" / "2 วัน"
    function sla_alert_dur($hours) {
        $m = (int)round((float)$hours * 60);
        if ($m < 60) return $m . ' นาที';
        $d = intdiv($m, 1440); $h = intdiv($m % 1440, 60); $mm = $m % 60;
        return trim(($d ? $d . ' วัน ' : '') . ($h ? $h . ' ชม. ' : '') . ($mm ? $mm . ' นาที' : ''));
    }

    // รอบเตือนซ้ำ (นาที) ของงาน = ระยะเวลา SLA (ไม่ถี่กว่าขั้นต่ำ)
    function sla_alert_repeat_min($slaHours) {
        return max((int)SLA_ALERT_MIN_REPEAT_MIN, (int)round((float)$slaHours * 60));
    }

    // "RP-1 · RP-2 · RP-3 และอีก 2 งาน"
    function sla_alert_list(array $rps) {
        $n = (int)SLA_ALERT_SUMMARY_LIST;
        $txt = implode(' · ', array_slice($rps, 0, $n));
        return count($rps) > $n ? $txt . ' และอีก ' . (count($rps) - $n) . ' งาน' : $txt;
    }

    // เครื่องที่จะได้รับแจ้งเตือนของงาน (เหมือน wp_notify_users / wp_notify_agency_staff)
    function sla_alert_subs($connect, $rpId, $agId) {
        $techs = [];
        $rr = mysqli_query($connect, "SELECT DISTINCT user_id FROM repair_request_responsible WHERE repair_request_id = " . (int)$rpId);
        while ($rr && ($t = mysqli_fetch_assoc($rr))) if ((string)$t['user_id'] !== '') $techs[] = (string)$t['user_id'];
        if ($techs) return wp_subs_where($connect, "is_qr = 0 AND " . WP_NOT_REPORTER . " AND user_id IN (" . implode(',', array_fill(0, count($techs), '?')) . ")", str_repeat('s', count($techs)), $techs);
        return wp_subs_where($connect, "is_qr = 0 AND " . WP_NOT_REPORTER . " AND ag_id = ?", 's', [(string)$agId]);
    }

    // กระดิ่งของหน่วยงาน: 1 รายการสรุปงานที่ยังค้างรับเกิน SLA (อัปเดตรายการเดิมภายใน 24 ชม. — ขึ้นบนสุด/ยังไม่อ่าน)
    //  rp_format บรรทัดแรก = หัวข้อ · บรรทัดถัดไป = รายละเอียด (notification_api.php type sla_overdue_summary)
    //  related_id = งานล่าสุดของหน่วยงาน (ใช้กรองหน่วยงานในกระดิ่ง · งานเดียว => กดแล้วเปิดงานนั้น)
    function sla_alert_bell($connect, $agId, array $jobsNow) {
        $stop = (int)SLA_ALERT_STOP_HOURS;
        $res = mysqli_query($connect, "SELECT rep.id, rep.rp_format, al.sla_hours, al.due_at, rep.problem_detail
            FROM repair_sla_alerts al JOIN repair_requests rep ON rep.id = al.rp_id
            WHERE al.ag_id = '" . mysqli_real_escape_string($connect, (string)$agId) . "' AND rep.status = 'pending' AND rep.received_date IS NULL
              AND al.created_at >= NOW() - INTERVAL $stop HOUR
            ORDER BY al.due_at ASC");
        $all = [];
        while ($res && ($r = mysqli_fetch_assoc($res))) $all[] = $r;
        if (!$all) return;
        if (count($all) === 1) {
            $j = $all[0];
            $late = sla_alert_dur(max(1 / 60, (time() - strtotime($j['due_at'])) / 3600));
            $problem = trim(preg_replace('/\s+/u', ' ', (string)$j['problem_detail']));
            $text = 'ค้างรับงานเกิน SLA · ' . $j['rp_format'] . "\n" . 'SLA ' . sla_alert_dur($j['sla_hours']) . ' · เลยมาแล้ว ' . $late . ($problem !== '' ? ' · ' . mb_substr($problem, 0, 80) : '');
            $relId = (int)$j['id'];
        } else {
            $text = 'ค้างรับงานเกิน SLA ' . count($all) . ' งาน' . "\n" . sla_alert_list(array_column($all, 'rp_format'));
            $relId = (int)end($all)['id'];
        }
        $agEsc = mysqli_real_escape_string($connect, (string)$agId);
        // รายการแบบเดิม (รายการละงาน · type repair_sla_overdue) ของหน่วยงานนี้ => แทนด้วยรายการสรุป
        $old = mysqli_query($connect, "SELECT n.id FROM notifications n JOIN repair_requests r ON r.id = n.related_id WHERE n.type = 'repair_sla_overdue' AND r.ag_id = '$agEsc'");
        $oldIds = [];
        while ($old && ($o = mysqli_fetch_assoc($old))) $oldIds[] = (int)$o['id'];
        if ($oldIds) {
            mysqli_query($connect, "DELETE FROM notification_reads WHERE notification_id IN (" . implode(',', $oldIds) . ")");
            mysqli_query($connect, "DELETE FROM notifications WHERE id IN (" . implode(',', $oldIds) . ")");
        }
        $prev = mysqli_query($connect, "SELECT n.id FROM notifications n JOIN repair_requests r ON r.id = n.related_id
            WHERE n.type = 'sla_overdue_summary' AND r.ag_id = '$agEsc' AND n.created_at >= NOW() - INTERVAL $stop HOUR ORDER BY n.id DESC LIMIT 1");
        $p = $prev ? mysqli_fetch_assoc($prev) : null;
        if ($p) {
            $nid = (int)$p['id'];
            $st = mysqli_prepare($connect, "UPDATE notifications SET rp_format = ?, related_id = ?, created_at = NOW() WHERE id = ?");
            if ($st) { mysqli_stmt_bind_param($st, 'sii', $text, $relId, $nid); mysqli_stmt_execute($st); mysqli_stmt_close($st); }
            mysqli_query($connect, "DELETE FROM notification_reads WHERE notification_id = $nid");
        } else {
            $st = mysqli_prepare($connect, "INSERT INTO notifications (type, related_id, rp_format, created_at) VALUES ('sla_overdue_summary', ?, ?, NOW())");
            if ($st) { mysqli_stmt_bind_param($st, 'is', $relId, $text); mysqli_stmt_execute($st); mysqli_stmt_close($st); }
        }
    }

    // คืนจำนวนงานที่แจ้งเตือนรอบนี้ · $force = ไม่สนช่วงเวลาขั้นต่ำ (cron)
    function sla_alert_run($connect, $force = false) {
        if (empty($connect)) return 0;
        $prevCs = (string)mysqli_character_set_name($connect);
        if (strtolower($prevCs) !== 'utf8mb4') mysqli_set_charset($connect, 'utf8mb4');
        sla_alert_ensure($connect);

        // ไม่เกินนาทีละครั้ง + กันหลายคำขอทำพร้อมกัน
        $r = mysqli_query($connect, "SELECT GET_LOCK('sla_alert_run', 0) AS g");
        $g = $r ? mysqli_fetch_assoc($r) : null;
        if (!$g || (int)$g['g'] !== 1) {
            if (strtolower($prevCs) !== 'utf8mb4' && $prevCs !== '') mysqli_set_charset($connect, $prevCs);
            return 0;
        }
        $claimedJobs = [];
        try {
            if (!$force) {
                $r = mysqli_query($connect, "SELECT TIMESTAMPDIFF(SECOND, last_run, NOW()) AS s FROM app_job_runs WHERE name = 'sla_alert'");
                $row = $r ? mysqli_fetch_assoc($r) : null;
                if ($row && (int)$row['s'] < SLA_ALERT_MIN_INTERVAL) return 0;
            }
            mysqli_query($connect, "INSERT INTO app_job_runs (name, last_run) VALUES ('sla_alert', NOW()) ON DUPLICATE KEY UPDATE last_run = NOW()");

            // งานที่ยังไม่รับ + SLA 1 ของประเภทงาน (ไม่มี => แถวไม่ระบุประเภทของหน่วยงาน)
            //  ครั้งแรก: ยังไม่เคยแจ้ง + เพิ่งเกินกำหนด · ซ้ำ: แจ้งล่าสุดครบรอบ (= SLA ของงาน) และยังไม่เกินช่วงเตือนซ้ำ
            $lb = (int)SLA_ALERT_LOOKBACK_HOURS;
            $minRep = (int)SLA_ALERT_MIN_REPEAT_MIN;
            $stop = (int)SLA_ALERT_STOP_HOURS;
            $sql = "SELECT x.* FROM (
                    SELECT rep.id, rep.rp_format, rep.ag_id, rep.urgency, rep.problem_detail, rep.created_at,
                           ta.area_name, tac.ac_name, tar.ar_name, al.rp_id AS al_id, al.sent_count, al.last_sent_at, al.created_at AS al_created,
                           COALESCE(
                             (SELECT s.sla_step1_hours FROM job_sla_settings s WHERE s.ag_id = rep.ag_id AND s.rps_id = rep.job_type AND s.sla_step1_hours > 0 LIMIT 1),
                             (SELECT s.sla_step1_hours FROM job_sla_settings s WHERE s.ag_id = rep.ag_id AND s.rps_id IS NULL AND s.sla_step1_hours > 0 LIMIT 1)
                           ) AS sla_h
                    FROM repair_requests rep
                    JOIN tb_agency a ON a.ag_id = rep.ag_id AND a.ag_status = 1
                    LEFT JOIN repair_sla_alerts al ON al.rp_id = rep.id
                    LEFT JOIN tb_area ta ON rep.building = ta.area_id
                    LEFT JOIN tb_area_class tac ON rep.floor = tac.ac_id
                    LEFT JOIN tb_area_room tar ON rep.room = tar.ar_id
                    WHERE rep.status = 'pending' AND rep.received_date IS NULL
                      AND rep.created_at >= NOW() - INTERVAL 60 DAY
                ) x
                WHERE x.sla_h IS NOT NULL
                  AND x.created_at + INTERVAL ROUND(x.sla_h * 60) MINUTE <= NOW()
                  AND (
                    (x.al_id IS NULL AND x.created_at + INTERVAL ROUND(x.sla_h * 60) MINUTE >= NOW() - INTERVAL $lb HOUR)
                    OR (x.al_id IS NOT NULL AND x.al_created >= NOW() - INTERVAL $stop HOUR
                        AND x.last_sent_at <= NOW() - INTERVAL GREATEST($minRep, ROUND(x.sla_h * 60)) MINUTE)
                  )
                ORDER BY x.created_at ASC LIMIT 100";
            $res = mysqli_query($connect, $sql);
            if (!$res) { error_log('sla_alert: ' . mysqli_error($connect)); return 0; }
            $jobs = [];
            while ($row = mysqli_fetch_assoc($res)) $jobs[] = $row;

            foreach ($jobs as $j) {
                $rpId = (int)$j['id'];
                $slaH = (float)$j['sla_h'];
                $rep = sla_alert_repeat_min($slaH);
                $due = date('Y-m-d H:i:s', strtotime($j['created_at']) + (int)round($slaH * 60) * 60);
                // จองการแจ้งรอบนี้ก่อน (กันหลายคำขอส่งซ้ำ · ส่งไม่สำเร็จก็นับเป็นรอบที่แจ้งแล้ว)
                if ($j['al_id'] === null) {
                    $st = mysqli_prepare($connect, "INSERT IGNORE INTO repair_sla_alerts (rp_id, ag_id, sla_hours, due_at, sent_count, last_sent_at, created_at) VALUES (?, ?, ?, ?, 1, NOW(), NOW())");
                    mysqli_stmt_bind_param($st, 'isds', $rpId, $j['ag_id'], $slaH, $due);
                    $nth = 1;
                } else {
                    $st = mysqli_prepare($connect, "UPDATE repair_sla_alerts SET sent_count = sent_count + 1, last_sent_at = NOW(), sla_hours = ?, updated_at = NOW(), updated_by = 'system'
                        WHERE rp_id = ? AND last_sent_at <= NOW() - INTERVAL ? MINUTE");
                    mysqli_stmt_bind_param($st, 'dii', $slaH, $rpId, $rep);
                    $nth = (int)$j['sent_count'] + 1;
                }
                mysqli_stmt_execute($st);
                $claimed = mysqli_stmt_affected_rows($st) === 1;
                mysqli_stmt_close($st);
                if (!$claimed) continue;
                $j['nth'] = $nth; $j['due'] = $due; $j['sla_h'] = $slaH;
                $claimedJobs[] = $j;
            }

            // ----- กระดิ่ง: 1 รายการต่อหน่วยงาน -----
            $byAg = [];
            foreach ($claimedJobs as $j) $byAg[(string)$j['ag_id']][] = $j;
            foreach ($byAg as $ag => $list) sla_alert_bell($connect, $ag, $list);

            // ----- Web Push: รวมงานของรอบนี้ต่อเครื่อง => งานเดียว = ข้อความของงาน · หลายงาน = ข้อความสรุป -----
            $urg = ['critical' => ' 🔴 เร่งด่วนมาก', 'high' => ' 🟠 สูง', 'medium' => ' 🟡 ปานกลาง', 'low' => ' 🟢 ต่ำ'];
            $perSub = [];   // sub_id => ['sub' => row, 'jobs' => [...]]
            foreach ($claimedJobs as $j) {
                foreach (sla_alert_subs($connect, $j['id'], $j['ag_id']) as $s) {
                    $sid = (int)$s['id'];
                    if (!isset($perSub[$sid])) $perSub[$sid] = ['sub' => $s, 'jobs' => []];
                    $perSub[$sid]['jobs'][(int)$j['id']] = $j;
                }
            }
            $groups = [];   // งานชุดเดียวกัน => ส่งข้อความเดียวกัน
            foreach ($perSub as $ps) {
                $key = implode(',', array_keys($ps['jobs']));
                if (!isset($groups[$key])) $groups[$key] = ['subs' => [], 'jobs' => array_values($ps['jobs'])];
                $groups[$key]['subs'][] = $ps['sub'];
            }
            foreach ($groups as $gr) {
                $js = $gr['jobs'];
                if (count($js) === 1) {
                    $j = $js[0];
                    $late = sla_alert_dur(max(1 / 60, (time() - strtotime($j['due'])) / 3600));
                    $loc = trim($j['area_name'] . ' ' . $j['ac_name'] . ' ' . $j['ar_name']);
                    $problem = trim(preg_replace('/\s+/u', ' ', (string)$j['problem_detail']));
                    if (mb_strlen($problem) > 100) $problem = mb_substr($problem, 0, 100) . '…';
                    $msg = [
                        'title' => '⏰ ค้างรับงานเกิน SLA · ' . $j['rp_format'] . (isset($urg[strtolower((string)$j['urgency'])]) ? $urg[strtolower((string)$j['urgency'])] : ''),
                        'body'  => 'SLA ' . sla_alert_dur($j['sla_h']) . ' · เลยมาแล้ว ' . $late . ($j['nth'] > 1 ? ' · เตือนครั้งที่ ' . $j['nth'] : '')
                                 . ($problem !== '' ? "\n" . $problem : '') . ($loc !== '' ? "\n📍 " . $loc : ''),
                        'url'   => 'main.php#maintenance_info.php?id=' . (int)$j['id'],
                        'tag'   => 'rp-' . (int)$j['id'],
                    ];
                } else {
                    $msg = [
                        'title' => '⏰ ค้างรับงานเกิน SLA ' . count($js) . ' งาน',
                        'body'  => sla_alert_list(array_column($js, 'rp_format')) . "\nยังไม่มีผู้กดรับงาน — แตะเพื่อดูรายการ",
                        'url'   => 'main.php?status=sla_overdue#maintenance_info.php',   // หลายงาน => กรองเฉพาะงานที่ค้างรับเกิน SLA
                        'tag'   => 'sla-overdue',
                    ];
                }
                try { wp_notify_subs($connect, $gr['subs'], $msg); }
                catch (Throwable $e) { error_log('sla_alert push: ' . $e->getMessage()); }
            }
        } finally {
            mysqli_query($connect, "SELECT RELEASE_LOCK('sla_alert_run')");
            if (strtolower($prevCs) !== 'utf8mb4' && $prevCs !== '') mysqli_set_charset($connect, $prevCs);
        }
        return count($claimedJobs);
    }
}
