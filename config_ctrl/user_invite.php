<?php
// config_ctrl/user_invite.php — ลิงก์เชิญสมัครสมาชิกของหน่วยงาน (register.php · handle_register.php · handle_invite.php)
//  - Admin สร้างลิงก์/QR ต่อหน่วยงาน: โทเคนสุ่ม · ตั้งวันหมดอายุได้ (ไม่ตั้ง = ไม่หมดอายุ) · ยกเลิกได้
//  - สมัครผ่านลิงก์ => ผู้ใช้งานทั่วไป (employer) ของหน่วยงานนั้น ใช้ได้ทันที
//  - หน่วยงานปิดใช้งาน / หมดสัญญา / ยังไม่เปิดเมนู "แจ้งซ่อม" ให้ผู้ใช้งานทั่วไป => สมัครไม่ได้
//  PHP 7.1+ (production)

require_once __DIR__ . '/agency_contract.php';   // agc_is_expired

if (!function_exists('inv_ensure')) {

    define('INV_SIGNUP_PER_IP_HOUR', 5);   // สมัครได้กี่บัญชีต่อ IP ต่อชั่วโมง

    function inv_ensure($connect) {
        static $done = false;
        if ($done) return;
        $done = true;
        mysqli_query($connect, "CREATE TABLE IF NOT EXISTS agency_invites (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            ag_id INT NOT NULL,
            token CHAR(32) NOT NULL,
            note VARCHAR(100) NOT NULL DEFAULT '',
            expires_at DATETIME NULL,
            revoked_at DATETIME NULL,
            use_count INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            created_by VARCHAR(20) NOT NULL DEFAULT '',
            updated_at DATETIME NULL,
            updated_by VARCHAR(20) NULL,
            UNIQUE KEY uq_token (token),
            KEY idx_ag (ag_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        mysqli_query($connect, "CREATE TABLE IF NOT EXISTS agency_invite_signups (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            invite_id INT NOT NULL,
            user_id VARCHAR(20) NOT NULL,
            ip VARCHAR(45) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            created_by VARCHAR(20) NOT NULL DEFAULT '',
            updated_at DATETIME NULL,
            updated_by VARCHAR(20) NULL,
            KEY idx_invite (invite_id),
            KEY idx_ip_time (ip, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    function inv_new_token() {
        return bin2hex(random_bytes(16));
    }

    function inv_client_ip() {
        return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    }

    // ตรวจลิงก์เชิญ => ['ok' => true, 'invite' => [...], 'agency' => [...]] หรือ ['ok' => false, 'error' => '...']
    function inv_check($connect, $token) {
        inv_ensure($connect);
        $token = (string)$token;
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) return ['ok' => false, 'error' => 'ลิงก์สมัครสมาชิกไม่ถูกต้อง'];
        $st = mysqli_prepare($connect, "SELECT i.*, a.ag_contract, a.ag_status, a.ag_end_date
            FROM agency_invites i JOIN tb_agency a ON a.ag_id = i.ag_id WHERE i.token = ? LIMIT 1");
        mysqli_stmt_bind_param($st, 's', $token);
        mysqli_stmt_execute($st);
        $res = mysqli_stmt_get_result($st);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($st);
        if (!$row) return ['ok' => false, 'error' => 'ไม่พบลิงก์สมัครสมาชิกนี้ กรุณาขอลิงก์ใหม่จากผู้ดูแลระบบ'];
        if (!empty($row['revoked_at'])) return ['ok' => false, 'error' => 'ลิงก์สมัครสมาชิกนี้ถูกยกเลิกแล้ว กรุณาขอลิงก์ใหม่จากผู้ดูแลระบบ'];
        if (!empty($row['expires_at']) && strtotime($row['expires_at']) < time()) return ['ok' => false, 'error' => 'ลิงก์สมัครสมาชิกนี้หมดอายุแล้ว กรุณาขอลิงก์ใหม่จากผู้ดูแลระบบ'];
        if ((int)$row['ag_status'] !== 1) return ['ok' => false, 'error' => 'หน่วยงานนี้ปิดใช้งานอยู่ สมัครสมาชิกไม่ได้'];
        if (agc_is_expired($row['ag_end_date'])) return ['ok' => false, 'error' => 'หน่วยงานนี้หมดสัญญาแล้ว สมัครสมาชิกไม่ได้'];
        if (!inv_agency_ready($connect, (int)$row['ag_id'])) return ['ok' => false, 'error' => 'หน่วยงานนี้ยังไม่เปิดเมนู "แจ้งซ่อม" ให้ผู้ใช้งานทั่วไป กรุณาติดต่อผู้ดูแลระบบ'];
        return ['ok' => true, 'invite' => $row, 'agency' => ['ag_id' => (int)$row['ag_id'], 'name' => (string)$row['ag_contract']]];
    }

    // หน่วยงานเปิดเมนู "แจ้งซ่อม" ให้ผู้ใช้งานทั่วไป (employer) หรือยัง — ไม่เปิด = สมัครแล้วเข้าไปไม่มีเมนูใช้
    function inv_agency_ready($connect, $agId) {
        $st = mysqli_prepare($connect, "SELECT 1 FROM tb_agency_role_permission WHERE ag_id = ? AND role = 'employer' AND perm_key = 'repair_request' AND can_view = 1 LIMIT 1");
        if (!$st) return false;
        mysqli_stmt_bind_param($st, 'i', $agId);
        mysqli_stmt_execute($st);
        mysqli_stmt_store_result($st);
        $ok = mysqli_stmt_num_rows($st) > 0;
        mysqli_stmt_close($st);
        return $ok;
    }

    // สมัครจาก IP นี้ในชั่วโมงที่ผ่านมากี่ครั้ง
    function inv_recent_signups($connect, $ip) {
        inv_ensure($connect);
        $st = mysqli_prepare($connect, "SELECT COUNT(*) FROM agency_invite_signups WHERE ip = ? AND created_at >= NOW() - INTERVAL 1 HOUR");
        mysqli_stmt_bind_param($st, 's', $ip);
        mysqli_stmt_execute($st);
        mysqli_stmt_bind_result($st, $n);
        mysqli_stmt_fetch($st);
        mysqli_stmt_close($st);
        return (int)$n;
    }

    // URL ของ register.php ในโฟลเดอร์ของระบบที่เปิดอยู่ (/es/, /es1/ ...)
    function inv_register_url($token, $scriptDir = null) {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
              || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
              || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
        if ($scriptDir === null) $scriptDir = dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'));
        $base = rtrim(str_replace('\\', '/', $scriptDir), '/');
        return ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '') . $base . '/register.php?t=' . $token;
    }
}
