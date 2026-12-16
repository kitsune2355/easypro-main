<?php
// config_ctrl/repair_remind.php — ผู้แจ้ง "เตือนช่าง" เมื่องานถูกพักไว้ (repair_holds ที่ ended_at IS NULL)
//  - กดได้ 1 ครั้งต่อ RR_COOLDOWN_HOURS ชั่วโมง ต่อใบงาน (กันกดรัว)
//  - ส่ง: แจ้งเตือนกระดิ่ง (notifications type 'repair_remind') + Web Push ถึงช่างที่รับผิดชอบ (handle_repair_remind.php)
//  - ใช้ร่วม: tk_detail (สถานะปุ่มฝั่งผู้แจ้ง) / handle_repair_hold.php (ฝั่งช่าง: เตือนแล้วกี่ครั้ง)
//  PHP 7.1+

if (!function_exists('rr_ensure')) {

    define('RR_COOLDOWN_HOURS', 24);

    function rr_ensure($connect) {
        static $done = false;
        if ($done) return;
        $done = true;
        mysqli_query($connect, "CREATE TABLE IF NOT EXISTS repair_reminders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            rp_id INT NOT NULL,
            hold_id INT NOT NULL,
            ag_id VARCHAR(15) NOT NULL,
            created_by VARCHAR(50) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            KEY idx_rr_rp (rp_id, created_at),
            KEY idx_rr_hold (hold_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    // สถานะการเตือนของรอบพักงาน $holdId: ['count', 'last' (Y-m-d H:i:s|null), 'next' (เวลาที่เตือนได้อีก|null), 'can']
    function rr_state($connect, $rpId, $holdId) {
        rr_ensure($connect);
        $st = mysqli_prepare($connect, "SELECT COUNT(*), MAX(created_at) FROM repair_reminders WHERE hold_id = ?");
        $holdId = (int)$holdId;
        mysqli_stmt_bind_param($st, 'i', $holdId);
        mysqli_stmt_execute($st);
        mysqli_stmt_bind_result($st, $cnt, $last);
        mysqli_stmt_fetch($st);
        mysqli_stmt_close($st);
        // ระยะห่างนับจากการเตือนล่าสุดของใบงาน (ทุกรอบพัก)
        $st = mysqli_prepare($connect, "SELECT MAX(created_at) FROM repair_reminders WHERE rp_id = ?");
        $rpId = (int)$rpId;
        mysqli_stmt_bind_param($st, 'i', $rpId);
        mysqli_stmt_execute($st);
        mysqli_stmt_bind_result($st, $lastAny);
        mysqli_stmt_fetch($st);
        mysqli_stmt_close($st);
        $next = null;
        if ($lastAny) {
            $t = strtotime($lastAny) + RR_COOLDOWN_HOURS * 3600;
            if ($t > time()) $next = date('Y-m-d H:i:s', $t);
        }
        return ['count' => (int)$cnt, 'last' => $last ?: null, 'next' => $next, 'can' => $next === null];
    }
}
