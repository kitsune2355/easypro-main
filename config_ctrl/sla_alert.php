<?php
// config_ctrl/sla_alert.php — งานเกิน SLA 1 (ระยะเวลาตอบรับ: แจ้งเรื่อง → รับงาน) แต่ยังไม่มีใครกดรับงาน
//  => แจ้งเตือนช่างซ้ำอีกครั้ง (กระดิ่ง type 'repair_sla_overdue' + Web Push) — 1 ครั้งต่องาน
//  SLA: job_sla_settings (ตั้งค่าข้อมูล → SLA) ตามหน่วยงาน + ประเภทงาน (repair_requests.job_type = rps_id)
//       ไม่มีของประเภทงานนั้น => ใช้แถวที่ไม่ระบุประเภท (rps_id NULL) · ไม่ได้ตั้ง / 0 ชม. => ไม่แจ้ง
//  ผู้รับ: ช่างที่รับผิดชอบงาน (repair_request_responsible) — ยังไม่มอบหมาย => เจ้าหน้าที่ทุกคนของหน่วยงาน
//  ยังไม่รับงาน = status 'pending' และยังไม่มี received_date
//  เฉพาะงานที่เพิ่งเกิน SLA ภายใน SLA_ALERT_LOOKBACK_HOURS (งานค้างเก่า ๆ ไม่แจ้งย้อนหลัง)
//  เรียกจาก: notification_api.php (ทุกครั้งที่กระดิ่งโหลด — ไม่เกินนาทีละครั้ง) และ cron_sla_alert.php (cron ของ server)
//  PHP 7.1+ (production)

require_once __DIR__ . '/web_push.php';

if (!function_exists('sla_alert_run')) {

    define('SLA_ALERT_LOOKBACK_HOURS', 24);   // แจ้งเฉพาะงานที่เกิน SLA มาไม่เกินกี่ชั่วโมง
    define('SLA_ALERT_MIN_INTERVAL', 60);     // ตรวจได้บ่อยสุดทุกกี่วินาที

    function sla_alert_ensure($connect) {
        mysqli_query($connect, "CREATE TABLE IF NOT EXISTS repair_sla_alerts (
            rp_id INT NOT NULL PRIMARY KEY,
            ag_id VARCHAR(15) NOT NULL DEFAULT '',
            sla_hours DECIMAL(8,2) NOT NULL DEFAULT 0,
            due_at DATETIME NOT NULL,
            sent_count INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            created_by VARCHAR(20) NOT NULL DEFAULT 'system',
            updated_at DATETIME NULL,
            updated_by VARCHAR(20) NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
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

    // คืนจำนวนงานที่แจ้งเตือน · $force = ไม่สนช่วงเวลาขั้นต่ำ (cron)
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
        $sent = 0;
        try {
            if (!$force) {
                $r = mysqli_query($connect, "SELECT TIMESTAMPDIFF(SECOND, last_run, NOW()) AS s FROM app_job_runs WHERE name = 'sla_alert'");
                $row = $r ? mysqli_fetch_assoc($r) : null;
                if ($row && (int)$row['s'] < SLA_ALERT_MIN_INTERVAL) return 0;
            }
            mysqli_query($connect, "INSERT INTO app_job_runs (name, last_run) VALUES ('sla_alert', NOW()) ON DUPLICATE KEY UPDATE last_run = NOW()");

            // งานที่ยังไม่รับ + SLA 1 ของประเภทงาน (ไม่มี => แถวไม่ระบุประเภทของหน่วยงาน) + เพิ่งเกินกำหนด
            $lb = (int)SLA_ALERT_LOOKBACK_HOURS;
            $sql = "SELECT x.* FROM (
                    SELECT rep.id, rep.rp_format, rep.ag_id, rep.urgency, rep.problem_detail, rep.name, rep.created_at,
                           ta.area_name, tac.ac_name, tar.ar_name,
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
                    WHERE rep.status = 'pending' AND rep.received_date IS NULL AND al.rp_id IS NULL
                      AND rep.created_at >= NOW() - INTERVAL 60 DAY
                ) x
                WHERE x.sla_h IS NOT NULL
                  AND x.created_at + INTERVAL ROUND(x.sla_h * 60) MINUTE <= NOW()
                  AND x.created_at + INTERVAL ROUND(x.sla_h * 60) MINUTE >= NOW() - INTERVAL $lb HOUR
                ORDER BY x.created_at ASC LIMIT 50";
            $res = mysqli_query($connect, $sql);
            if (!$res) { error_log('sla_alert: ' . mysqli_error($connect)); return 0; }
            $jobs = [];
            while ($row = mysqli_fetch_assoc($res)) $jobs[] = $row;

            $urg = ['critical' => ' 🔴 เร่งด่วนมาก', 'high' => ' 🟠 สูง', 'medium' => ' 🟡 ปานกลาง', 'low' => ' 🟢 ต่ำ'];
            foreach ($jobs as $j) {
                $rpId = (int)$j['id'];
                $due = date('Y-m-d H:i:s', strtotime($j['created_at']) + (int)round($j['sla_h'] * 60) * 60);
                // จองงานนี้ก่อน (กันส่งซ้ำ ถ้าส่งไม่สำเร็จก็ไม่ส่งซ้ำ)
                $st = mysqli_prepare($connect, "INSERT IGNORE INTO repair_sla_alerts (rp_id, ag_id, sla_hours, due_at, sent_count, created_at) VALUES (?, ?, ?, ?, 1, NOW())");
                $slaH = (float)$j['sla_h'];
                mysqli_stmt_bind_param($st, 'isds', $rpId, $j['ag_id'], $slaH, $due);
                mysqli_stmt_execute($st);
                $claimed = mysqli_stmt_affected_rows($st) === 1;
                mysqli_stmt_close($st);
                if (!$claimed) continue;

                $late = sla_alert_dur(max(1, (time() - strtotime($due)) / 3600));
                $loc = trim($j['area_name'] . ' ' . $j['ac_name'] . ' ' . $j['ar_name']);
                $problem = trim(preg_replace('/\s+/u', ' ', (string)$j['problem_detail']));
                if (mb_strlen($problem) > 100) $problem = mb_substr($problem, 0, 100) . '…';

                // กระดิ่ง (notification_api.php type repair_sla_overdue)
                $bell = $j['rp_format'] . ' ยังไม่มีผู้รับงาน เกิน SLA ' . sla_alert_dur($slaH) . ' (เลยกำหนด ' . $late . ')';
                $st = mysqli_prepare($connect, "INSERT INTO notifications (type, related_id, rp_format, created_at) VALUES ('repair_sla_overdue', ?, ?, NOW())");
                if ($st) { mysqli_stmt_bind_param($st, 'is', $rpId, $bell); mysqli_stmt_execute($st); mysqli_stmt_close($st); }

                // Web Push ถึงช่างที่รับผิดชอบ / เจ้าหน้าที่ของหน่วยงาน
                $msg = [
                    'title' => '⏰ เกิน SLA ยังไม่รับงาน · ' . $j['rp_format'] . (isset($urg[strtolower((string)$j['urgency'])]) ? $urg[strtolower((string)$j['urgency'])] : ''),
                    'body'  => 'แจ้งไว้เกิน ' . sla_alert_dur($slaH) . ' แล้ว (เลยกำหนด ' . $late . ')' . ($problem !== '' ? "\n" . $problem : '') . ($loc !== '' ? "\n📍 " . $loc : ''),
                    'url'   => 'main.php#maintenance_info.php?id=' . $rpId,
                    'tag'   => 'rp-' . $rpId,
                ];
                $techs = [];
                $rr = mysqli_query($connect, "SELECT DISTINCT user_id FROM repair_request_responsible WHERE repair_request_id = " . $rpId);
                while ($rr && ($t = mysqli_fetch_assoc($rr))) $techs[] = $t['user_id'];
                try {
                    if ($techs) wp_notify_users($connect, $techs, $msg);
                    else wp_notify_agency_staff($connect, $j['ag_id'], $msg);
                } catch (Throwable $e) { error_log('sla_alert push rp=' . $rpId . ': ' . $e->getMessage()); }
                $sent++;
            }
        } finally {
            mysqli_query($connect, "SELECT RELEASE_LOCK('sla_alert_run')");
            if (strtolower($prevCs) !== 'utf8mb4' && $prevCs !== '') mysqli_set_charset($connect, $prevCs);
        }
        return $sent;
    }
}
