<?php
// config_ctrl/pm_alert.php — สร้างแจ้งเตือน PM (กระดิ่ง + Web Push) วันละครั้ง
//  - pm_advance_alert: ล่วงหน้า alert_value วันก่อนวันกำหนดทำ (1 รายการต่อ event)
//  - pm_today_alert  : งาน PM ที่ต้องทำวันนี้ รวม 1 รายการต่อหน่วยงาน
//  - Web Push => เจ้าหน้าที่ของหน่วยงานที่มีสิทธิ์ "แผน PM" (pm_plan) · แจ้งได้แม้แอปพับอยู่ (ถ้าตั้ง cron)
//  - ทำหลัง PM_ALERT_START_HOUR โมงเท่านั้น (ไม่ส่งตอนเที่ยงคืน) · ทำแล้วจำไว้ใน last_pm_alert_run.txt ต่อฐานข้อมูล
//  เรียกจาก: cron.php (cron ของ server) และ notification_api.php (สำรอง เมื่อมีคนเปิดกระดิ่ง)
//  PHP 7.1+ (production)

require_once __DIR__ . '/web_push.php';

if (!function_exists('pm_alert_run')) {

    define('PM_ALERT_START_HOUR', 7);

    function pm_alert_date_th($d) {
        $m = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
        $t = strtotime($d);
        return $t ? date('j', $t) . ' ' . $m[(int)date('n', $t)] . ' ' . (date('Y', $t) + 543) : (string)$d;
    }

    // คืนจำนวนแจ้งเตือนใหม่ที่สร้างรอบนี้ (-1 = ยังไม่ถึงเวลา / วันนี้ทำแล้ว)
    function pm_alert_run($connect) {
        $now = new DateTime('now', new DateTimeZone('Asia/Bangkok'));   // ไม่ขึ้นกับ timezone ของ php.ini
        if (!$connect || (int)$now->format('G') < PM_ALERT_START_HOUR) return -1;

        $r = @mysqli_query($connect, "SELECT DATABASE() AS d");
        $db = ($r && ($row = mysqli_fetch_assoc($r))) ? (string)$row['d'] : '';
        $today = $now->format('Y-m-d');
        $file = dirname(__DIR__) . '/last_pm_alert_run.txt';
        $state = @json_decode((string)@file_get_contents($file), true);
        if (!is_array($state)) $state = [];               // รูปแบบเดิม (มีแต่วันที่) => ถือว่ายังไม่ได้ทำ
        if (isset($state[$db]) && $state[$db] === $today) return -1;
        $state[$db] = $today;
        @file_put_contents($file, json_encode($state), LOCK_EX);   // จองก่อน กันหลาย request ทำซ้อน

        $created = 0;
        $ins = mysqli_prepare($connect, "INSERT INTO notifications (type, related_id, rp_format, created_at) VALUES (?, ?, ?, CURRENT_TIMESTAMP())");
        $dup = mysqli_prepare($connect, "SELECT id FROM notifications WHERE type = ? AND related_id = ? LIMIT 1");
        if (!$ins || !$dup) return 0;
        $add = function ($type, $relId, $text) use ($ins, $dup) {
            $relId = (int)$relId;
            mysqli_stmt_bind_param($dup, 'si', $type, $relId);
            mysqli_stmt_execute($dup);
            mysqli_stmt_store_result($dup);
            $exists = mysqli_stmt_num_rows($dup) > 0;
            mysqli_stmt_free_result($dup);
            if ($exists) return false;
            mysqli_stmt_bind_param($ins, 'sis', $type, $relId, $text);
            return mysqli_stmt_execute($ins);
        };

        // 1) แจ้งล่วงหน้า (alert_value > 0 — ไม่ซ้ำกับของวันนี้)
        $res = mysqli_query($connect, "
            SELECT e.id AS event_id, DATE(e.event_date) AS event_date, p.ag_id, p.alert_value, m.asset_name AS machine_name
            FROM pm_plan_events e
            JOIN pm_plans p ON e.plan_id = p.id
            LEFT JOIN tb_ass_list m ON p.machine_id = m.ass_id
            WHERE e.status = 0 AND p.alert_value > 0
              AND DATE_SUB(DATE(e.event_date), INTERVAL p.alert_value DAY) = CURDATE()");
        $pushAdv = [];   // ag_id => [event_date => [machine...]]
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $name = (string)($row['machine_name'] ?: '');
            $text = "แจ้งเตือน PM ล่วงหน้า {$row['alert_value']} วัน $name (กำหนดทำ " . pm_alert_date_th($row['event_date']) . ")";
            if ($add('pm_advance_alert', $row['event_id'], $text)) {
                $created++;
                $pushAdv[(string)$row['ag_id']][$row['event_date']][] = $name !== '' ? $name : 'ไม่ระบุชื่อเครื่อง';
            }
        }

        // 2) ต้องทำวันนี้ — รวม 1 รายการต่อหน่วยงาน
        $res = mysqli_query($connect, "
            SELECT p.ag_id, MIN(e.id) AS related_event_id, COUNT(e.id) AS total_tasks,
                   GROUP_CONCAT(m.asset_name SEPARATOR ', ') AS machine_names
            FROM pm_plan_events e
            JOIN pm_plans p ON e.plan_id = p.id
            LEFT JOIN tb_ass_list m ON p.machine_id = m.ass_id
            WHERE e.status = 0 AND DATE(e.event_date) = CURDATE()
            GROUP BY p.ag_id");
        $pushToday = [];
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $names = $row['machine_names'] ?: 'ไม่ระบุชื่อเครื่อง';
            $text = "ต้องทำ PM วันนี้ {$row['total_tasks']} รายการ:\n- " . str_replace(', ', "\n- ", $names);
            if ($add('pm_today_alert', $row['related_event_id'], $text)) {
                $created++;
                $pushToday[(string)$row['ag_id']] = ['n' => (int)$row['total_tasks'], 'names' => $names];
            }
        }
        mysqli_stmt_close($ins);
        mysqli_stmt_close($dup);

        // 3) Web Push (หลังบันทึกกระดิ่งครบแล้ว)
        foreach ($pushAdv as $ag => $byDate) {
            foreach ($byDate as $d => $names) {
                wp_notify_agency_perm($connect, $ag, 'pm_plan', [
                    'title' => '📅 PM ล่วงหน้า · กำหนดทำ ' . pm_alert_date_th($d),
                    'body'  => count($names) . ' รายการ: ' . mb_strimwidth(implode(', ', $names), 0, 120, '…', 'UTF-8'),
                    'url'   => 'main.php#pm.php?pm_date=' . $d,
                    'tag'   => 'pm_adv-' . $ag . '-' . $d,
                ]);
            }
        }
        foreach ($pushToday as $ag => $t) {
            wp_notify_agency_perm($connect, $ag, 'pm_plan', [
                'title' => '🛠 PM ที่ต้องทำวันนี้ · ' . $t['n'] . ' รายการ',
                'body'  => mb_strimwidth($t['names'], 0, 120, '…', 'UTF-8'),
                'url'   => 'main.php#pm.php?pm_date=' . $today,
                'tag'   => 'pm_today-' . $ag . '-' . $today,
            ]);
        }
        return $created;
    }
}
