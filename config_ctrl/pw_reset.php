<?php
// config_ctrl/pw_reset.php — ลืมรหัสผ่าน: ส่งรหัส OTP ทางอีเมล แล้วให้ผู้ใช้ตั้งรหัสผ่านใหม่เอง (forgot_password.php · handle_pw_reset.php)
//  ตาราง user_otp (สร้างเอง) — 1 แถว = คำขอ 1 ครั้ง · เก็บ OTP แบบ password_hash (ไม่เก็บตัวเลขจริง)
//  ขั้นตอน: request (อีเมล) => ส่ง OTP 6 หลัก อายุ PR_OTP_MIN นาที · ใส่ผิดได้ PR_MAX_TRY ครั้ง
//           verify (อีเมล + OTP) => ได้ token ตั้งรหัสผ่าน อายุ PR_TOKEN_MIN นาที (ใช้ได้ครั้งเดียว)
//           reset (token + บัญชี + รหัสใหม่) => บันทึก + อีเมลแจ้งว่ารหัสผ่านถูกเปลี่ยน
//  ไม่บอกว่าอีเมลนี้มีบัญชีหรือไม่ (ตอบเหมือนกันทุกกรณี · ส่งอีเมลหลังตอบกลับแล้ว เวลาตอบจึงไม่ต่างกัน)
//  อีเมลเดียวกันหลายบัญชีได้ (เช่น คนเดียวกันหลายหน่วยงาน) => หลังยืนยัน OTP เลือกบัญชีที่จะตั้งรหัสใหม่
//  ส่งอีเมลด้วย SMTP กลางของระบบ (config_ctrl/mail_settings.php) · PHP 7.1+ (production)

if (!function_exists('pr_ensure')) {

    require_once __DIR__ . '/mail_settings.php';

    define('PR_OTP_MIN', 10);          // OTP ใช้ได้กี่นาที
    define('PR_TOKEN_MIN', 15);        // หลังยืนยัน OTP มีเวลาตั้งรหัสใหม่กี่นาที
    define('PR_MAX_TRY', 5);           // ใส่ OTP ผิดได้กี่ครั้งต่อรหัส
    define('PR_COOLDOWN_SEC', 60);     // ขอรหัสใหม่ได้ทุกกี่วินาที (ต่ออีเมล)
    define('PR_PER_EMAIL_HOUR', 5);    // ขอได้กี่ครั้งต่อชั่วโมง (ต่ออีเมล)
    define('PR_PER_IP_HOUR', 15);      // ขอได้กี่ครั้งต่อชั่วโมง (ต่อเครื่อง/IP)
    define('PR_PW_MIN', 4);            // รหัสผ่านใหม่อย่างน้อยกี่ตัว — เท่ากันทุกหน้า (สมัครสมาชิก · เปลี่ยนรหัสเอง · รหัสตั้งต้น 4123 ที่ผู้ดูแลรีเซ็ตให้)
    define('PR_EMAIL_MAX', 50);        // tb_user.user_email varchar(50)

    function pr_ensure($connect) {
        static $done = false;
        if ($done) return;
        $done = true;
        @mysqli_query($connect, "CREATE TABLE IF NOT EXISTS user_otp (
            id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            purpose VARCHAR(20) NOT NULL DEFAULT 'reset',
            email VARCHAR(100) NOT NULL,
            code_hash VARCHAR(100) NOT NULL,
            attempts TINYINT NOT NULL DEFAULT 0,
            expires_at DATETIME NOT NULL,
            verified_at DATETIME NULL,
            reset_hash CHAR(64) NULL,
            reset_expires DATETIME NULL,
            used_at DATETIME NULL,
            used_user VARCHAR(50) NULL,
            ip VARCHAR(45) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            created_by VARCHAR(50) NULL,
            updated_at DATETIME NULL,
            updated_by VARCHAR(50) NULL,
            KEY idx_email (email, created_at),
            KEY idx_ip (ip, created_at),
            KEY idx_reset (reset_hash)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    function pr_ip() {
        return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    }

    // อีเมลรูปแบบมาตรฐาน (ตัวเล็ก ตัดช่องว่าง) — ไม่ถูกต้อง => ''
    function pr_norm_email($s) {
        $s = strtolower(trim((string)$s));
        if ($s === '' || strlen($s) > PR_EMAIL_MAX || !filter_var($s, FILTER_VALIDATE_EMAIL)) return '';
        return $s;
    }

    function pr_rows($connect, $sql, $types = '', array $args = []) {
        $st = mysqli_prepare($connect, $sql);
        if (!$st) return [];
        if ($types !== '') mysqli_stmt_bind_param($st, $types, ...$args);
        mysqli_stmt_execute($st);
        $rs = mysqli_stmt_get_result($st);
        $out = [];
        while ($rs && ($r = mysqli_fetch_assoc($rs))) $out[] = $r;
        mysqli_stmt_close($st);
        return $out;
    }

    function pr_exec($connect, $sql, $types = '', array $args = []) {
        $st = mysqli_prepare($connect, $sql);
        if (!$st) return false;
        if ($types !== '') mysqli_stmt_bind_param($st, $types, ...$args);
        $ok = mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
        return $ok;
    }

    // บัญชีที่ใช้อีเมลนี้ (เฉพาะบัญชีที่เปิดใช้งาน)
    function pr_accounts($connect, $email) {
        return pr_rows($connect, "SELECT u.id, u.user_id, u.user_name, u.user_fname, u.user_agency, a.ag_contract AS ag_name
            FROM tb_user u LEFT JOIN tb_agency a ON a.ag_id = u.user_agency
            WHERE LOWER(TRIM(u.user_email)) = ? AND u.user_status_login = '1'
            ORDER BY u.user_id", 's', [$email]);
    }

    // ค่า SMTP ที่ใช้ส่ง — ยังไม่ได้ตั้ง => null
    function pr_mail_cfg($connect) {
        $fb = [];
        if (defined('SMTP_USERNAME') && defined('SMTP_PASSWORD')) {
            $fb = ['username' => SMTP_USERNAME, 'password' => SMTP_PASSWORD, 'from_email' => SMTP_USERNAME];
        }
        $cfg = ms_get($connect, $fb);
        $from = (string)$cfg['from_email'] !== '' ? (string)$cfg['from_email'] : (string)$cfg['username'];
        if (trim((string)$cfg['host']) === '' || $from === '') return null;
        if ((string)$cfg['username'] !== '' && (string)$cfg['password'] === '') return null;
        if ((string)$cfg['from_name'] === '' || $cfg['from_name'] === 'EasyPro') $cfg['from_name'] = 'EasyPro';
        return $cfg;
    }

    function pr_send($connect, array $cfg, $to, $subject, $html, $agId, $kind) {
        $mail = ms_mailer($cfg);
        if (!$mail) { ms_log($connect, $agId, $kind, $to, $subject, false, 'PHPMailer not found'); return false; }
        $mail->IsHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $html;
        $mail->AltBody = trim(html_entity_decode(strip_tags(str_replace(['<br>', '</p>', '</div>'], "\n", $html)), ENT_QUOTES, 'UTF-8'));
        $mail->AddAddress($to);
        $ok = false; $err = '';
        try { $ok = (bool)$mail->Send(); if (!$ok) $err = (string)$mail->ErrorInfo; }
        catch (Exception $e) { $err = $e->getMessage(); }
        ms_log($connect, $agId, $kind, $to, $subject, $ok, $err);
        return $ok;
    }

    // ออกรหัส OTP ใหม่ (ตรวจจำนวนครั้งต่อ IP / ต่ออีเมล) — purpose: reset = ลืมรหัสผ่าน · signup = ยืนยันอีเมลตอนสมัคร
    //  => ['ok' => true, 'code' => '123456'] หรือ ['ok' => false, 'error' => '...', 'wait' => วินาที]
    function pr_otp_issue($connect, $purpose, $email, $ip) {
        $n = pr_rows($connect, "SELECT COUNT(*) c FROM user_otp WHERE ip = ? AND created_at > NOW() - INTERVAL 1 HOUR", 's', [$ip]);
        if ((int)$n[0]['c'] >= PR_PER_IP_HOUR) return ['ok' => false, 'error' => 'ขอรหัสจากเครื่องนี้หลายครั้งเกินไป กรุณาลองใหม่ในอีก 1 ชั่วโมง'];
        $r = pr_rows($connect, "SELECT COUNT(*) c, MAX(created_at) last, TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) ago
            FROM user_otp WHERE email = ? AND purpose = ? AND created_at > NOW() - INTERVAL 1 HOUR", 'ss', [$email, $purpose]);
        if ($r && $r[0]['last'] !== null && (int)$r[0]['ago'] < PR_COOLDOWN_SEC) {
            $wait = PR_COOLDOWN_SEC - (int)$r[0]['ago'];
            return ['ok' => false, 'error' => 'เพิ่งส่งรหัสไปแล้ว ขอรหัสใหม่ได้ในอีก ' . $wait . ' วินาที', 'wait' => $wait];
        }
        if ($r && (int)$r[0]['c'] >= PR_PER_EMAIL_HOUR) return ['ok' => false, 'error' => 'ขอรหัสสำหรับอีเมลนี้หลายครั้งเกินไป กรุณาลองใหม่ในอีก 1 ชั่วโมง'];

        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        pr_exec($connect, "UPDATE user_otp SET used_at = NOW(), updated_at = NOW(), updated_by = 'replaced'
            WHERE email = ? AND purpose = ? AND used_at IS NULL", 'ss', [$email, $purpose]);   // รหัสก่อนหน้าใช้ไม่ได้แล้ว
        pr_exec($connect, "INSERT INTO user_otp (purpose, email, code_hash, expires_at, ip, created_at, created_by)
            VALUES (?, ?, ?, NOW() + INTERVAL " . PR_OTP_MIN . " MINUTE, ?, NOW(), ?)", 'sssss',
            [$purpose, $email, password_hash($code, PASSWORD_DEFAULT), $ip, $purpose]);
        return ['ok' => true, 'code' => $code];
    }

    // ตรวจรหัส OTP ล่าสุดของอีเมลนี้ — ถูก => ['ok' => true, 'id' => แถว] (ยังไม่ปิดรหัส ผู้เรียกปิดเองเมื่อทำงานสำเร็จ)
    //  ผิด => นับครั้ง · ['ok' => false, 'error' => '...', 'expired' => ต้องขอรหัสใหม่]
    function pr_otp_check($connect, $purpose, $email, $code) {
        $r = pr_rows($connect, "SELECT id, code_hash, attempts, expires_at > NOW() AS alive FROM user_otp
            WHERE email = ? AND purpose = ? AND used_at IS NULL AND verified_at IS NULL ORDER BY id DESC LIMIT 1", 'ss', [$email, $purpose]);
        $gone = ['ok' => false, 'error' => 'รหัส OTP หมดอายุแล้ว กรุณากด ส่งรหัสอีกครั้ง', 'expired' => true];
        if (!$r || !(int)$r[0]['alive']) return $gone;
        $row = $r[0];
        $id = (int)$row['id'];
        $locked = ['ok' => false, 'error' => 'ใส่รหัสผิดเกินกำหนด กรุณากด ส่งรหัสอีกครั้ง', 'expired' => true];
        if ((int)$row['attempts'] >= PR_MAX_TRY) return $locked;
        if (!password_verify((string)$code, $row['code_hash'])) {
            pr_exec($connect, "UPDATE user_otp SET attempts = attempts + 1, updated_at = NOW() WHERE id = ?", 'i', [$id]);
            $left = PR_MAX_TRY - (int)$row['attempts'] - 1;
            if ($left <= 0) return $locked;
            return ['ok' => false, 'error' => 'รหัส OTP ไม่ถูกต้อง (ใส่ได้อีก ' . $left . ' ครั้ง)'];
        }
        return ['ok' => true, 'id' => $id];
    }

    function pr_mail_signup($code, $agName) {
        $e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
        return pr_mail_wrap('ยืนยันอีเมลสมัครสมาชิก',
            '<p style="margin:0 0 12px;font-size:14px;color:#334155">ใส่รหัสนี้ในหน้าสมัครสมาชิก' . ($agName !== '' ? ' <b>' . $e($agName) . '</b>' : '') . ' เพื่อยืนยันว่าอีเมลนี้เป็นของคุณ</p>'
            . '<div style="font-size:34px;font-weight:bold;letter-spacing:10px;text-align:center;background:#f0f9ff;border:1px solid #bae6fd;border-radius:12px;padding:14px 0;color:#006B9F">' . $e($code) . '</div>'
            . '<p style="margin:12px 0 0;font-size:13px;color:#64748b">รหัสใช้ได้ ' . PR_OTP_MIN . ' นาที · อีเมลนี้ใช้รับรหัสเมื่อลืมรหัสผ่านภายหลัง</p>'
            . '<p style="margin:8px 0 0;font-size:13px;color:#64748b">ถ้าคุณไม่ได้สมัคร ไม่ต้องทำอะไร</p>');
    }

    function pr_mail_wrap($title, $inner) {
        $e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
        return '<div style="font-family:Tahoma,Arial,sans-serif;background:#f1f5f9;padding:24px 12px">'
            . '<div style="max-width:460px;margin:0 auto;background:#fff;border-radius:16px;padding:28px 24px;color:#0f172a">'
            . '<div style="font-size:13px;color:#006B9F;font-weight:bold;letter-spacing:.5px">EasyPro</div>'
            . '<div style="font-size:20px;font-weight:bold;margin:6px 0 16px">' . $e($title) . '</div>'
            . $inner
            . '<div style="margin-top:24px;padding-top:14px;border-top:1px solid #e2e8f0;font-size:12px;color:#94a3b8">อีเมลนี้ส่งอัตโนมัติจากระบบ EasyPro กรุณาอย่าตอบกลับ</div>'
            . '</div></div>';
    }

    function pr_mail_otp($code, array $accounts) {
        $e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
        $names = [];
        foreach ($accounts as $a) $names[] = $e($a['user_id']);
        return pr_mail_wrap('รหัส OTP ตั้งรหัสผ่านใหม่',
            '<p style="margin:0 0 12px;font-size:14px;color:#334155">มีคำขอตั้งรหัสผ่านใหม่ของบัญชี <b>' . implode(', ', $names) . '</b> — ใส่รหัสนี้ในหน้าลืมรหัสผ่าน</p>'
            . '<div style="font-size:34px;font-weight:bold;letter-spacing:10px;text-align:center;background:#f0f9ff;border:1px solid #bae6fd;border-radius:12px;padding:14px 0;color:#006B9F">' . $e($code) . '</div>'
            . '<p style="margin:12px 0 0;font-size:13px;color:#64748b">รหัสใช้ได้ ' . PR_OTP_MIN . ' นาที · อย่าบอกรหัสนี้กับผู้อื่น รวมถึงเจ้าหน้าที่</p>'
            . '<p style="margin:8px 0 0;font-size:13px;color:#64748b">ถ้าคุณไม่ได้ขอ ไม่ต้องทำอะไร — รหัสผ่านเดิมยังใช้ได้ตามปกติ</p>');
    }

    function pr_mail_changed($userId, $when) {
        $e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
        return pr_mail_wrap('รหัสผ่านถูกเปลี่ยนแล้ว',
            '<p style="margin:0 0 12px;font-size:14px;color:#334155">รหัสผ่านของบัญชี <b>' . $e($userId) . '</b> ถูกตั้งใหม่ผ่านหน้าลืมรหัสผ่าน เมื่อ ' . $e($when) . '</p>'
            . '<p style="margin:0;font-size:13px;color:#64748b">อุปกรณ์ที่เคยเข้าระบบค้างไว้จะต้องเข้าสู่ระบบใหม่ · ถ้าไม่ใช่คุณ กรุณาติดต่อผู้ดูแลระบบของหน่วยงานทันที</p>');
    }

    function pr_thnow() {
        static $M = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
        return (int)date('j') . ' ' . $M[(int)date('n')] . ' ' . ((int)date('Y') + 543) . ' ' . date('H:i') . ' น.';
    }
}
