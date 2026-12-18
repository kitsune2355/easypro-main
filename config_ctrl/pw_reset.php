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
    define('PR_LOGO_CID', 'easypro-logo');   // โลโก้แนบในอีเมล (logo-easypro-256.png)

    function pr_ensure($connect) {
        static $done = false;
        if ($done) return;
        $done = true;
        @mysqli_query($connect, "CREATE TABLE IF NOT EXISTS user_otp (
            id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            purpose VARCHAR(20) NOT NULL DEFAULT 'reset',
            email VARCHAR(100) NOT NULL,
            code_hash VARCHAR(100) NOT NULL,
            ref CHAR(4) NOT NULL DEFAULT '',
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
        // ตารางที่สร้างก่อนมีรหัสอ้างอิง
        $r = @mysqli_query($connect, "SHOW COLUMNS FROM user_otp LIKE 'ref'");
        if ($r && !mysqli_num_rows($r)) @mysqli_query($connect, "ALTER TABLE user_otp ADD COLUMN ref CHAR(4) NOT NULL DEFAULT '' AFTER code_hash");
    }

    // รหัสอ้างอิง (Ref) 4 ตัว ไม่มีตัวที่สับสนง่าย (0/O 1/I/L) — ขอรหัสหลายรอบ ผู้ใช้จับคู่อีเมลกับหน้าจอได้
    function pr_new_ref() {
        $a = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $s = '';
        for ($i = 0; $i < 4; $i++) $s .= $a[random_int(0, strlen($a) - 1)];
        return $s;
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
        // โลโก้แนบในอีเมล (cid:) — แสดงได้แม้โปรแกรมอีเมลบล็อกรูปจากเว็บ
        $logo = dirname(__DIR__) . '/logo-easypro-256.png';
        if (strpos($html, 'cid:' . PR_LOGO_CID) !== false && is_file($logo)) $mail->AddEmbeddedImage($logo, PR_LOGO_CID, 'easypro.png', 'base64', 'image/png');
        $ok = false; $err = '';
        try { $ok = (bool)$mail->Send(); if (!$ok) $err = (string)$mail->ErrorInfo; }
        catch (Exception $e) { $err = $e->getMessage(); }
        ms_log($connect, $agId, $kind, $to, $subject, $ok, $err);
        return $ok;
    }

    // ออกรหัส OTP ใหม่ (ตรวจจำนวนครั้งต่อ IP / ต่ออีเมล) — purpose: reset = ลืมรหัสผ่าน · signup = ยืนยันอีเมลตอนสมัคร
    //  => ['ok' => true, 'code' => '123456', 'ref' => 'K7QM', 'expires' => timestamp] หรือ ['ok' => false, 'error' => '...', 'wait' => วินาที]
    function pr_otp_issue($connect, $purpose, $email, $ip) {
        $n = pr_rows($connect, "SELECT COUNT(*) c FROM user_otp WHERE ip = ? AND created_at > NOW() - INTERVAL 1 HOUR", 's', [$ip]);
        if ((int)$n[0]['c'] >= PR_PER_IP_HOUR) return ['ok' => false, 'error' => 'ขอรหัสจากเครื่องนี้หลายครั้งเกินไป กรุณาลองใหม่ในอีก 1 ชั่วโมง'];
        $r = pr_rows($connect, "SELECT COUNT(*) c, MAX(created_at) last, TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) ago
            FROM user_otp WHERE email = ? AND purpose = ? AND created_at > NOW() - INTERVAL 1 HOUR", 'ss', [$email, $purpose]);
        if ($r && $r[0]['last'] !== null && (int)$r[0]['ago'] < PR_COOLDOWN_SEC) {
            $wait = PR_COOLDOWN_SEC - (int)$r[0]['ago'];
            $cur = pr_rows($connect, "SELECT ref FROM user_otp WHERE email = ? AND purpose = ? AND used_at IS NULL ORDER BY id DESC LIMIT 1", 'ss', [$email, $purpose]);
            return ['ok' => false, 'error' => 'เพิ่งส่งรหัสไปแล้ว ขอรหัสใหม่ได้ในอีก ' . $wait . ' วินาที', 'wait' => $wait, 'ref' => $cur ? (string)$cur[0]['ref'] : ''];
        }
        if ($r && (int)$r[0]['c'] >= PR_PER_EMAIL_HOUR) return ['ok' => false, 'error' => 'ขอรหัสสำหรับอีเมลนี้หลายครั้งเกินไป กรุณาลองใหม่ในอีก 1 ชั่วโมง'];

        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $ref = pr_new_ref();
        pr_exec($connect, "UPDATE user_otp SET used_at = NOW(), updated_at = NOW(), updated_by = 'replaced'
            WHERE email = ? AND purpose = ? AND used_at IS NULL", 'ss', [$email, $purpose]);   // รหัสก่อนหน้าใช้ไม่ได้แล้ว
        pr_exec($connect, "INSERT INTO user_otp (purpose, email, code_hash, ref, expires_at, ip, created_at, created_by)
            VALUES (?, ?, ?, ?, NOW() + INTERVAL " . PR_OTP_MIN . " MINUTE, ?, NOW(), ?)", 'ssssss',
            [$purpose, $email, password_hash($code, PASSWORD_DEFAULT), $ref, $ip, $purpose]);
        return ['ok' => true, 'code' => $code, 'ref' => $ref, 'expires' => time() + PR_OTP_MIN * 60];
    }

    // ตรวจรหัส OTP ล่าสุดของอีเมลนี้ — ถูก => ['ok' => true, 'id' => แถว] (ยังไม่ปิดรหัส ผู้เรียกปิดเองเมื่อทำงานสำเร็จ)
    //  ผิด => นับครั้ง · ['ok' => false, 'error' => '...', 'expired' => ต้องขอรหัสใหม่]
    function pr_otp_check($connect, $purpose, $email, $code) {
        $r = pr_rows($connect, "SELECT id, code_hash, ref, attempts, expires_at > NOW() AS alive FROM user_otp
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
            return ['ok' => false, 'error' => 'รหัส OTP ไม่ถูกต้อง — ใช้รหัสจากอีเมลที่มีรหัสอ้างอิง (Ref) ' . $row['ref'] . ' (ใส่ได้อีก ' . $left . ' ครั้ง)'];
        }
        return ['ok' => true, 'id' => $id];
    }

    // ===== อีเมล (แบบทางการ · โลโก้แนบในอีเมล · รหัสอ้างอิง) =====
    function pr_e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

    // วันเวลาไทย เช่น 18 ธ.ค. 2569 เวลา 16:24 น.
    function pr_thtime($ts) {
        static $M = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
        return (int)date('j', $ts) . ' ' . $M[(int)date('n', $ts)] . ' ' . ((int)date('Y', $ts) + 543) . ' เวลา ' . date('H:i', $ts) . ' น.';
    }

    // กล่องรหัส OTP + รหัสอ้างอิง + เวลาหมดอายุ
    function pr_mail_code($code, $ref, $expires) {
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:20px 0;border:1px solid #bae6fd;border-radius:12px;background:#f0f9ff">'
            . '<tr><td style="padding:18px 16px 6px;text-align:center;font-size:13px;color:#0369a1">รหัส OTP ของท่าน</td></tr>'
            . '<tr><td style="padding:0 16px;text-align:center;font-size:36px;font-weight:bold;letter-spacing:10px;color:#006B9F;font-family:Tahoma,Arial,sans-serif">' . pr_e($code) . '</td></tr>'
            . '<tr><td style="padding:8px 16px 16px;text-align:center;font-size:14px;color:#334155">รหัสอ้างอิง (Ref): <b style="font-size:16px;letter-spacing:2px;color:#0f172a">' . pr_e($ref) . '</b></td></tr>'
            . '</table>'
            . '<p style="margin:0 0 6px;font-size:13px;color:#475569">• รหัสนี้ใช้ได้ ' . PR_OTP_MIN . ' นาที (ถึง ' . pr_e(pr_thtime($expires)) . ') และใช้ได้เพียงครั้งเดียว</p>'
            . '<p style="margin:0 0 6px;font-size:13px;color:#475569">• กรุณาตรวจสอบว่า<b>รหัสอ้างอิงตรงกับที่แสดงบนหน้าจอ</b> — หากขอรหัสหลายครั้ง ให้ใช้รหัสจากอีเมลฉบับที่รหัสอ้างอิงตรงกับหน้าจอล่าสุดเท่านั้น</p>'
            . '<p style="margin:0;font-size:13px;color:#475569">• เพื่อความปลอดภัย กรุณาอย่าเปิดเผยรหัสนี้แก่ผู้อื่น รวมถึงเจ้าหน้าที่</p>';
    }

    function pr_mail_wrap($title, $inner) {
        return '<div style="font-family:Tahoma,Arial,sans-serif;background:#f1f5f9;padding:24px 12px">'
            . '<div style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:16px;overflow:hidden;color:#0f172a;border:1px solid #e2e8f0">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#006B9F"><tr>'
            . '<td width="68" style="padding:16px 0 16px 20px"><div style="width:48px;height:48px;background:#ffffff;border-radius:12px;text-align:center"><img src="cid:' . PR_LOGO_CID . '" width="40" height="40" alt="EasyPro" style="display:inline-block;margin-top:4px;border:0"></div></td>'
            . '<td style="padding:16px 20px 16px 12px;color:#ffffff"><div style="font-size:18px;font-weight:bold;color:#ffffff">EasyPro</div><div style="font-size:12px;color:#d0e8f5">ระบบบริหารงานซ่อมบำรุงอาคาร</div></td>'
            . '</tr></table>'
            . '<div style="padding:26px 24px 8px">'
            . '<div style="font-size:19px;font-weight:bold;margin:0 0 16px;color:#0f172a">' . pr_e($title) . '</div>'
            . $inner
            . '</div>'
            . '<div style="margin:18px 24px 0;padding:14px 0 20px;border-top:1px solid #e2e8f0;font-size:12px;color:#94a3b8;line-height:1.6">'
            . 'อีเมลฉบับนี้ส่งโดยอัตโนมัติจากระบบ กรุณาอย่าตอบกลับ · ส่งเมื่อ ' . pr_e(pr_thtime(time())) . '</div>'
            . '</div></div>';
    }

    // ยืนยันอีเมลตอนสมัครสมาชิก
    function pr_mail_signup($code, $ref, $expires, $agName) {
        return pr_mail_wrap('ยืนยันที่อยู่อีเมลสำหรับการสมัครสมาชิก',
            '<p style="margin:0 0 10px;font-size:14px;color:#334155">เรียน ผู้สมัครใช้งาน</p>'
            . '<p style="margin:0;font-size:14px;color:#334155;line-height:1.7">ระบบได้รับคำขอสมัครสมาชิก EasyPro' . ($agName !== '' ? ' ของหน่วยงาน <b>' . pr_e($agName) . '</b>' : '')
            . ' โดยใช้อีเมลนี้ กรุณานำรหัส OTP ด้านล่างไปกรอกในหน้าสมัครสมาชิก เพื่อยืนยันที่อยู่อีเมลของท่าน</p>'
            . pr_mail_code($code, $ref, $expires)
            . '<p style="margin:16px 0 0;font-size:13px;color:#64748b;line-height:1.7">อีเมลนี้จะใช้รับรหัสเมื่อท่านลืมรหัสผ่านในภายหลัง · หากท่านไม่ได้เป็นผู้สมัครสมาชิก กรุณาเพิกเฉยต่ออีเมลฉบับนี้</p>');
    }

    // ลืมรหัสผ่าน — แสดงชื่อผู้ใช้ทุกบัญชีที่ใช้อีเมลนี้
    function pr_mail_otp($code, $ref, $expires, array $accounts) {
        $names = [];
        foreach ($accounts as $a) $names[] = '<b>' . pr_e($a['user_id']) . '</b>';
        return pr_mail_wrap('คำขอตั้งรหัสผ่านใหม่',
            '<p style="margin:0 0 10px;font-size:14px;color:#334155">เรียน ผู้ใช้งาน</p>'
            . '<p style="margin:0;font-size:14px;color:#334155;line-height:1.7">ระบบได้รับคำขอตั้งรหัสผ่านใหม่สำหรับบัญชี ' . implode(', ', $names)
            . ' กรุณานำรหัส OTP ด้านล่างไปกรอกในหน้าลืมรหัสผ่าน เพื่อดำเนินการตั้งรหัสผ่านใหม่</p>'
            . pr_mail_code($code, $ref, $expires)
            . '<p style="margin:16px 0 0;font-size:13px;color:#64748b;line-height:1.7">หากท่านไม่ได้เป็นผู้ขอตั้งรหัสผ่านใหม่ กรุณาเพิกเฉยต่ออีเมลฉบับนี้ — รหัสผ่านเดิมของท่านยังใช้งานได้ตามปกติ</p>');
    }

    function pr_mail_changed($userId, $when) {
        return pr_mail_wrap('แจ้งการเปลี่ยนรหัสผ่าน',
            '<p style="margin:0 0 10px;font-size:14px;color:#334155">เรียน ผู้ใช้งาน</p>'
            . '<p style="margin:0 0 14px;font-size:14px;color:#334155;line-height:1.7">รหัสผ่านของบัญชี <b>' . pr_e($userId) . '</b> ได้ถูกตั้งใหม่ผ่านหน้าลืมรหัสผ่าน เมื่อ ' . pr_e($when) . ' เรียบร้อยแล้ว</p>'
            . '<p style="margin:0 0 6px;font-size:13px;color:#475569">• อุปกรณ์ที่เคยเข้าสู่ระบบค้างไว้ จะต้องเข้าสู่ระบบใหม่ด้วยรหัสผ่านใหม่</p>'
            . '<p style="margin:0;font-size:13px;color:#b91c1c">• หากท่านไม่ได้เป็นผู้ดำเนินการ กรุณาติดต่อผู้ดูแลระบบของหน่วยงานโดยทันที</p>');
    }

    function pr_thnow() {
        static $M = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
        return (int)date('j') . ' ' . $M[(int)date('n')] . ' ' . ((int)date('Y') + 543) . ' ' . date('H:i') . ' น.';
    }
}
