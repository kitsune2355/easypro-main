<?php
// config_ctrl/repair_chat.php — ส่วนกลางของแชทรายใบงาน (handle_repair_chat.php · handle_chat_inbox.php)
//  ตาราง: repair_chat_messages (ข้อความ) · repair_chat_reads (อ่านล่าสุดของฝั่ง staff / reporter)
//        repair_chat_user_reads (อ่านล่าสุดของเจ้าหน้าที่แต่ละคน) · repair_chat_meta (user_reads_cut = ข้อความล่าสุดตอนเริ่มนับรายคน)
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
        // อ่านล่าสุดของเจ้าหน้าที่รายคน (ช่างผู้รับผิดชอบแต่ละคนมีตัวเลขข้อความใหม่ของตัวเอง — ดู rc_staff_unread_parts)
        mysqli_query($connect, "CREATE TABLE IF NOT EXISTS repair_chat_user_reads (
            rp_id INT NOT NULL,
            user_id VARCHAR(50) NOT NULL,
            last_id BIGINT NOT NULL DEFAULT 0,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (rp_id, user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        mysqli_query($connect, "CREATE TABLE IF NOT EXISTS repair_chat_meta (
            k VARCHAR(40) NOT NULL PRIMARY KEY,
            v VARCHAR(100) NOT NULL DEFAULT ''
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // client_key: รหัสข้อความจากเครื่องที่ส่ง — ส่งซ้ำ (เน็ตหลุดตอนรอคำตอบ แล้วกดส่งอีกครั้ง) ไม่เกิดข้อความซ้ำ
        $r = mysqli_query($connect, "SHOW COLUMNS FROM repair_chat_messages LIKE 'client_key'");
        if ($r && mysqli_num_rows($r) === 0) mysqli_query($connect, "ALTER TABLE repair_chat_messages ADD COLUMN client_key VARCHAR(40) NULL DEFAULT NULL, ADD UNIQUE KEY uq_rcm_ck (rp_id, client_key)");
        // ตารางที่สร้างไว้ก่อนมี index หน่วยงาน (หน้าแชทรวม) — เพิ่มให้ ถ้ายังไม่มี
        $r = mysqli_query($connect, "SHOW INDEX FROM repair_chat_messages WHERE Key_name = 'idx_rcm_ag'");
        if ($r && mysqli_num_rows($r) === 0) mysqli_query($connect, "ALTER TABLE repair_chat_messages ADD KEY idx_rcm_ag (ag_id, id)");
    }

    // ข้อความล่าสุดตอนเริ่มนับ "ยังไม่อ่าน" รายคน (บันทึกครั้งแรกครั้งเดียว) — ข้อความก่อนหน้านี้ใช้สถานะอ่านของฝั่งเจ้าหน้าที่แบบเดิม
    //  => ตอนเริ่มใช้ ไม่มีข้อความเก่าเด้งเป็นข้อความใหม่ของทุกคน
    function rc_cut($connect) {
        static $cut = null;
        if ($cut !== null) return $cut;
        rc_ensure($connect);
        $r = mysqli_query($connect, "SELECT v FROM repair_chat_meta WHERE k = 'user_reads_cut'");
        $row = $r ? mysqli_fetch_row($r) : null;
        if (!$row) {
            mysqli_query($connect, "INSERT IGNORE INTO repair_chat_meta (k, v) SELECT 'user_reads_cut', COALESCE(MAX(id), 0) FROM repair_chat_messages");
            $r = mysqli_query($connect, "SELECT v FROM repair_chat_meta WHERE k = 'user_reads_cut'");
            $row = $r ? mysqli_fetch_row($r) : null;
        }
        $cut = $row ? (int)$row[0] : 0;
        return $cut;
    }

    // "ยังไม่อ่าน" ฝั่งเจ้าหน้าที่ ของผู้ใช้ $userId — ส่วนของ SQL ใช้กับ FROM repair_chat_messages m
    //  ช่างผู้รับผิดชอบงาน (repair_request_responsible): ข้อความจากผู้แจ้ง + ช่าง/เจ้าหน้าที่คนอื่น ที่ใหม่กว่าที่ "ตัวเอง" อ่านล่าสุด
    //     ยังไม่เคยเปิดงานนี้ (เช่น เพิ่งถูกเพิ่มเป็นผู้รับผิดชอบ) => ข้อความหลังเริ่มนับรายคนนับเป็นข้อความใหม่ทั้งหมด (ให้อ่านย้อนหลัง)
    //  คนอื่นในหน่วยงาน: ข้อความจากผู้แจ้งที่ใหม่กว่าที่ "ฝั่งเจ้าหน้าที่" อ่านล่าสุด (ใครเปิดอ่านก็นับว่าอ่าน — กล่องรวมของทีมแบบเดิม)
    //  คืน join (ต่อจาก FROM … m) + cond (เงื่อนไขของข้อความ 1 แถว) และพารามิเตอร์ของแต่ละส่วน (ใส่ตามลำดับที่ปรากฏใน SQL)
    //  เทียบคอลัมน์กับพารามิเตอร์เท่านั้น (ตารางคนละ collation: repair_request_responsible = utf8mb3)
    // ไม่ใช่ผู้รับผิดชอบ: นับข้อความผู้แจ้งหลังจุดที่อ่านล่าสุด = ของทีม หรือของตัวเอง แล้วแต่อันไหนมากกว่า (Super Admin มีแต่ของตัวเอง)
    function rc_staff_unread_parts($connect, $userId) {
        $cut = rc_cut($connect);
        $userId = (string)$userId;
        return [
            'join' => " LEFT JOIN repair_chat_reads rd ON rd.rp_id = m.rp_id AND rd.side = 'staff'
                LEFT JOIN repair_chat_user_reads ur ON ur.rp_id = m.rp_id AND ur.user_id = ?
                LEFT JOIN repair_request_responsible rr ON rr.repair_request_id = m.rp_id AND rr.user_id = ? ",
            'join_t' => 'ss',
            'join_p' => [$userId, $userId],
            'cond' => "(CASE WHEN rr.id IS NULL
                    THEN m.sender_type = 'reporter' AND m.id > GREATEST(COALESCE(rd.last_id, 0), COALESCE(ur.last_id, 0))
                    ELSE (m.sender_type = 'reporter' OR (m.sender_type = 'staff' AND m.sender_id <> ?))
                        AND m.id > COALESCE(ur.last_id, LEAST(COALESCE(rd.last_id, 0), " . (int)$cut . "))
                END)",
            'cond_t' => 's',
            'cond_p' => [$userId],
        ];
    }

    // สถานะ "อ่านแล้ว" ของข้อความฝั่ง $as (ฝั่งเดียวกับคนที่เปิดดู · 100 ข้อความล่าสุด) => [id => ['n' => จำนวนคนอ่าน, 'by' => [ชื่อ]]]
    //  คนอ่าน = ทุกคนในแชทยกเว้นคนส่ง: ผู้แจ้ง (repair_chat_reads ฝั่ง reporter) + เจ้าหน้าที่รายคน (repair_chat_user_reads)
    //  ข้อความก่อนเริ่มนับรายคน: ผู้แจ้งเห็น "เจ้าหน้าที่" ถ้าฝั่งเจ้าหน้าที่เคยเปิดอ่านแล้ว
    function rc_receipts($connect, $rpId, $as, $reporterName) {
        $mine = tk_rows($connect, "SELECT id, sender_id FROM repair_chat_messages WHERE rp_id = ? AND sender_type = ? ORDER BY id DESC LIMIT 100", 'is', [$rpId, $as]);
        if (!$mine) return [];
        $repLast = 0; $staffShared = 0;
        foreach (tk_rows($connect, "SELECT side, last_id FROM repair_chat_reads WHERE rp_id = ?", 'i', [$rpId]) as $x) {
            if ($x['side'] === 'reporter') $repLast = (int)$x['last_id']; else $staffShared = (int)$x['last_id'];
        }
        $parts = [['k' => 'reporter', 'name' => 'ผู้แจ้ง' . ($reporterName !== '' ? ' ' . $reporterName : ''), 'last' => $repLast]];
        $ur = tk_rows($connect, "SELECT user_id, last_id FROM repair_chat_user_reads WHERE rp_id = ? ORDER BY updated_at ASC", 'i', [$rpId]);
        if ($ur) {
            $uids = array_map(function ($x) { return (string)$x['user_id']; }, $ur);
            $names = [];
            $skip = [];   // Super Admin (ตรวจระบบ) ไม่นับเป็นผู้อ่าน
            foreach (tk_rows($connect, "SELECT user_id, user_name, user_fname, user_level FROM tb_user WHERE user_id IN (" . implode(',', array_fill(0, count($uids), '?')) . ")", str_repeat('s', count($uids)), $uids) as $u)
                if ($u['user_level'] === 'super_admin') $skip[(string)$u['user_id']] = 1;
                else $names[(string)$u['user_id']] = trim($u['user_name'] . ' ' . $u['user_fname']);
            foreach ($ur as $x) {
                $u = (string)$x['user_id'];
                if (isset($skip[$u])) continue;
                $parts[] = ['k' => 'staff:' . $u, 'name' => isset($names[$u]) && $names[$u] !== '' ? $names[$u] : $u, 'last' => (int)$x['last_id']];
            }
        }
        $out = [];
        foreach ($mine as $m) {
            $id = (int)$m['id']; $by = []; $staffN = 0;
            foreach ($parts as $p) {
                if ($p['last'] < $id) continue;
                if ($as === 'reporter' && $p['k'] === 'reporter') continue;                          // คนส่ง (ผู้แจ้ง)
                if ($as === 'staff' && $p['k'] === 'staff:' . (string)$m['sender_id']) continue;     // คนส่ง (ช่างคนนั้น)
                $by[] = $p['name'];
                if ($p['k'] !== 'reporter') $staffN++;
            }
            if ($as === 'reporter' && $staffN === 0 && $staffShared >= $id) $by[] = 'เจ้าหน้าที่';
            $out[$id] = ['n' => count($by), 'by' => $by];
        }
        return $out;
    }

    // ทำเครื่องหมายอ่านถึงข้อความ $lastId — ฝั่ง (staff/reporter) + เจ้าหน้าที่รายคน ($userId)
    //  $personalOnly (Super Admin ตรวจระบบ) => บันทึกเฉพาะของตัวเอง ไม่นับเป็นอ่านของทีม/ผู้อ่านในสถานะ อ่านแล้ว N
    function rc_mark_read($connect, $rpId, $side, $lastId, $userId = '', $personalOnly = false) {
        if ($lastId <= 0) return;
        if (!$personalOnly) {
        $st = mysqli_prepare($connect, "INSERT INTO repair_chat_reads (rp_id, side, last_id, updated_at) VALUES (?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE last_id = GREATEST(last_id, VALUES(last_id)), updated_at = NOW()");
        mysqli_stmt_bind_param($st, 'isi', $rpId, $side, $lastId);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
        }
        if ($side !== 'staff' || (string)$userId === '') return;
        $st = mysqli_prepare($connect, "INSERT INTO repair_chat_user_reads (rp_id, user_id, last_id, updated_at) VALUES (?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE last_id = GREATEST(last_id, VALUES(last_id)), updated_at = NOW()");
        $uid = (string)$userId;
        mysqli_stmt_bind_param($st, 'isi', $rpId, $uid, $lastId);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
    }

    // เวลาปิดงาน (สำหรับนับ 3 วัน) — ซ่อมเสร็จใช้วันเวลาปิดงาน · ยกเลิก/ไม่มีวันปิดใช้ updated_at · สุดท้าย created_at
    function rc_window($rp) {
        $s = strtolower((string)$rp['status']);
        // ยังไม่มีช่างกดรับงาน => ยังแชทไม่ได้ (ทั้งสองฝั่ง) · ข้อความเก่า (ถ้ามี) ยังเปิดอ่านได้
        if ($s === 'pending') return ['open' => false, 'closed_at' => null, 'until' => null, 'wait' => true];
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
        return "(LOWER($a.status) <> 'pending' AND (LOWER($a.status) NOT IN ('completed','feedback','cancel','canceled') OR ($closedAt) > NOW() - INTERVAL " . (int)RC_OPEN_DAYS . " DAY))";   // pending = ยังไม่มีช่างรับงาน => ยังคุยไม่ได้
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
