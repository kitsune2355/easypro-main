<?php
// config_ctrl/repair_chat.php — ส่วนกลางของแชทรายใบงาน (handle_repair_chat.php · handle_chat_inbox.php)
//  ตาราง: repair_chat_messages (ข้อความ) · repair_chat_reads (อ่านล่าสุดของฝั่ง staff / reporter)
//  เปิดคุยได้ตลอดจนปิดงาน และต่อได้อีก RC_OPEN_DAYS วันหลังปิดงาน (ซ่อมเสร็จ / ยกเลิก) · PHP 7.1+

if (!function_exists('rc_ensure')) {

    if (!defined('RC_OPEN_DAYS')) define('RC_OPEN_DAYS', 3);

    function rc_ensure($connect) {
        static $done = false;
        if ($done) return;
        $done = true;
        mysqli_query($connect, "CREATE TABLE IF NOT EXISTS repair_chat_messages (
            id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            rp_id INT NOT NULL,
            ag_id VARCHAR(15) NOT NULL DEFAULT '',
            sender_type VARCHAR(10) NOT NULL,
            sender_id VARCHAR(50) NOT NULL DEFAULT '',
            sender_name VARCHAR(100) NOT NULL DEFAULT '',
            body VARCHAR(1000) NOT NULL,
            created_at DATETIME NOT NULL,
            KEY idx_rcm_rp (rp_id, id),
            KEY idx_rcm_ag (ag_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        mysqli_query($connect, "CREATE TABLE IF NOT EXISTS repair_chat_reads (
            rp_id INT NOT NULL,
            side VARCHAR(10) NOT NULL,
            last_id BIGINT NOT NULL DEFAULT 0,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (rp_id, side)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // ตารางที่สร้างไว้ก่อนมี index หน่วยงาน (หน้าแชทรวม) — เพิ่มให้ ถ้ายังไม่มี
        $r = mysqli_query($connect, "SHOW INDEX FROM repair_chat_messages WHERE Key_name = 'idx_rcm_ag'");
        if ($r && mysqli_num_rows($r) === 0) mysqli_query($connect, "ALTER TABLE repair_chat_messages ADD KEY idx_rcm_ag (ag_id, id)");
    }

    // เวลาปิดงาน (สำหรับนับ 3 วัน) — ซ่อมเสร็จใช้วันเวลาปิดงาน · ยกเลิก/ไม่มีวันปิดใช้ updated_at · สุดท้าย created_at
    function rc_window($rp) {
        $s = strtolower((string)$rp['status']);
        $closed = in_array($s, ['completed', 'feedback', 'cancel', 'canceled'], true);
        if (!$closed) return ['open' => true, 'closed_at' => null, 'until' => null];
        $at = '';
        if ($s !== 'cancel' && $s !== 'canceled' && !empty($rp['completed_date'])) $at = $rp['completed_date'] . ' ' . ($rp['completed_time'] ?: '00:00:00');
        if ($at === '' && !empty($rp['updated_at'])) $at = $rp['updated_at'];
        if ($at === '' && !empty($rp['completed_date'])) $at = $rp['completed_date'] . ' 00:00:00';
        if ($at === '') $at = $rp['created_at'];
        $until = strtotime($at) + RC_OPEN_DAYS * 86400;
        return ['open' => time() < $until, 'closed_at' => date('Y-m-d H:i:s', strtotime($at)), 'until' => date('Y-m-d H:i:s', $until)];
    }

    // เงื่อนไข SQL เดียวกับ rc_window (alias ของ repair_requests = $a) — ใช้กรอง "ยังคุยได้" ในหน้าแชทรวม
    function rc_open_sql($a = 'r') {
        $closedAt = "CASE WHEN LOWER($a.status) IN ('completed','feedback') AND $a.completed_date IS NOT NULL
                          THEN TIMESTAMP($a.completed_date, COALESCE($a.completed_time, '00:00:00'))
                          ELSE COALESCE($a.updated_at, TIMESTAMP($a.completed_date), $a.created_at) END";
        return "(LOWER($a.status) NOT IN ('completed','feedback','cancel','canceled') OR ($closedAt) > NOW() - INTERVAL " . (int)RC_OPEN_DAYS . " DAY)";
    }

    function rc_thtime($dt) {
        $ts = strtotime($dt);
        $m = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
        return (int)date('j', $ts) . ' ' . $m[(int)date('n', $ts)] . ' ' . ((int)date('Y', $ts) + 543 - 2500) . ' ' . date('H:i', $ts) . ' น.';
    }

    // เวลาแบบสั้นสำหรับรายการแชท: วันนี้ => 10:27 · เมื่อวาน · ปีนี้ => 16 ธ.ค. · อื่น ๆ => 16/12/68
    function rc_shorttime($dt) {
        $ts = strtotime($dt);
        if (date('Y-m-d', $ts) === date('Y-m-d')) return date('H:i', $ts);
        if (date('Y-m-d', $ts) === date('Y-m-d', strtotime('-1 day'))) return 'เมื่อวาน';
        $m = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
        if (date('Y', $ts) === date('Y')) return (int)date('j', $ts) . ' ' . $m[(int)date('n', $ts)];
        return date('j/n/', $ts) . substr((string)((int)date('Y', $ts) + 543), 2);
    }
}
