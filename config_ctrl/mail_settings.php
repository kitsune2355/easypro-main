<?php
// config_ctrl/mail_settings.php — ตั้งค่าอีเมล (SMTP) กลางของระบบ — ตั้งที่ ตั้งค่าข้อมูล → ระบบ → ตั้งค่าอีเมล (settings_mail.php)
//  เก็บในตาราง app_mail_settings (แถวเดียว id = 1) — ไม่เขียนรหัสผ่านไว้ในโค้ด · หน้าเว็บไม่ส่งรหัสผ่านกลับไปแสดง
//  ใช้โดย: repair_evaluation_api.php (ส่งแบบประเมิน) · send_repair_email.php (แจ้งซ่อมทางอีเมล)
//  ยังไม่ได้บันทึกที่หน้าตั้งค่า => ใช้ค่าที่ผู้เรียกส่งมา (ค่าเดิมในโค้ด) — ระบบไม่สะดุดระหว่างย้าย
//  ms_test(): เชื่อมต่อ + login SMTP (ไม่ส่ง) หรือส่งอีเมลทดสอบ พร้อมสาเหตุภาษาไทย + ข้อความตอบกลับจากเซิร์ฟเวอร์
//  PHPMailer รุ่นเดิมของระบบ (PHPMailer_v5.0.2) · PHP 7.1+

if (!function_exists('ms_get')) {

    function ms_ensure($connect) {
        static $done = false;
        if ($done) return;
        $done = true;
        mysqli_query($connect, "CREATE TABLE IF NOT EXISTS app_mail_settings (
            id TINYINT NOT NULL PRIMARY KEY,
            smtp_host VARCHAR(150) NOT NULL DEFAULT '',
            smtp_port INT NOT NULL DEFAULT 587,
            smtp_secure VARCHAR(10) NOT NULL DEFAULT 'tls',
            smtp_user VARCHAR(150) NOT NULL DEFAULT '',
            smtp_pass VARCHAR(255) NOT NULL DEFAULT '',
            from_email VARCHAR(150) NOT NULL DEFAULT '',
            from_name VARCHAR(150) NOT NULL DEFAULT '',
            last_test_at DATETIME NULL,
            last_test_ok TINYINT NULL,
            last_test_msg VARCHAR(500) NULL,
            created_at DATETIME NOT NULL,
            created_by VARCHAR(20) NOT NULL DEFAULT '',
            updated_at DATETIME NULL,
            updated_by VARCHAR(20) NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    // ค่าที่ใช้ส่งจริง — $fallback = ค่าเดิมของผู้เรียก (ใช้เมื่อยังไม่ได้บันทึกที่หน้าตั้งค่า)
    function ms_get($connect, array $fallback = []) {
        $cfg = array_merge([
            'host' => 'smtp.zoho.com', 'port' => 587, 'secure' => 'tls',
            'username' => '', 'password' => '', 'from_email' => '', 'from_name' => 'EasyPro',
        ], $fallback);
        $cfg['configured'] = false;
        if (!empty($connect)) {
            ms_ensure($connect);
            $r = mysqli_query($connect, "SELECT * FROM app_mail_settings WHERE id = 1");
            $row = $r ? mysqli_fetch_assoc($r) : null;
            if ($row && trim((string)$row['smtp_host']) !== '') {
                $cfg = [
                    'host' => (string)$row['smtp_host'], 'port' => (int)$row['smtp_port'], 'secure' => (string)$row['smtp_secure'],
                    'username' => (string)$row['smtp_user'], 'password' => (string)$row['smtp_pass'],
                    'from_email' => (string)$row['from_email'] !== '' ? (string)$row['from_email'] : (string)$row['smtp_user'],
                    'from_name' => (string)$row['from_name'] !== '' ? (string)$row['from_name'] : 'EasyPro',
                    'configured' => true,
                    'last_test_at' => $row['last_test_at'], 'last_test_ok' => $row['last_test_ok'], 'last_test_msg' => $row['last_test_msg'],
                ];
            }
        }
        return $cfg;
    }

    function ms_load_phpmailer() {
        if (class_exists('PHPMailer', false)) return true;
        $dir = dirname(__DIR__) . '/PHPMailer_v5.0.2';
        if (!is_file($dir . '/class.phpmailer.php')) return false;
        require_once $dir . '/class.smtp.php';
        require_once $dir . '/class.phpmailer.php';
        return class_exists('PHPMailer', false);
    }

    // PHPMailer (รุ่นเดิม) ที่ตั้งค่า SMTP ตาม $cfg แล้ว
    function ms_mailer(array $cfg) {
        if (!ms_load_phpmailer()) return null;
        $mail = new PHPMailer();
        $mail->IsSMTP();
        $mail->CharSet = 'utf-8';
        $mail->SMTPAuth = (string)$cfg['username'] !== '';
        $mail->SMTPSecure = in_array($cfg['secure'], ['tls', 'ssl'], true) ? $cfg['secure'] : '';
        $mail->Host = (string)$cfg['host'];
        $mail->Port = (int)$cfg['port'];
        $mail->Username = (string)$cfg['username'];
        $mail->Password = (string)$cfg['password'];
        $mail->Timeout = 20;
        $mail->From = (string)$cfg['from_email'] !== '' ? (string)$cfg['from_email'] : (string)$cfg['username'];
        $mail->FromName = (string)$cfg['from_name'];
        return $mail;
    }

    // สาเหตุที่น่าจะเป็น (ภาษาไทย) จากข้อความ error / ตอบกลับของเซิร์ฟเวอร์
    function ms_hint($err, array $log, array $cfg) {
        $all = strtolower($err . ' ' . implode(' ', $log));
        if (strpos($all, 'could not authenticate') !== false || preg_match('/\b(535|534|530)\b/', $all)) {
            return 'ชื่อผู้ใช้หรือรหัสผ่าน SMTP ไม่ถูกต้อง — ถ้าบัญชีเปิดยืนยันตัวตน 2 ขั้น (Zoho / Gmail) ต้องใช้ "App Password" ที่สร้างในหน้าตั้งค่าบัญชีอีเมล ไม่ใช่รหัสผ่านปกติ และตรวจว่าเปิดสิทธิ์ใช้ SMTP แล้ว';
        }
        if (strpos($all, 'could not connect') !== false || strpos($all, 'failed to connect') !== false || strpos($all, 'timed out') !== false) {
            return 'เชื่อมต่อเซิร์ฟเวอร์ ' . $cfg['host'] . ':' . $cfg['port'] . ' ไม่ได้ — ตรวจชื่อเซิร์ฟเวอร์ / พอร์ต / การเข้ารหัส (587 = TLS, 465 = SSL) หรือ hosting อาจปิดการเชื่อมต่อออกพอร์ตนี้';
        }
        if (strpos($all, 'starttls') !== false || strpos($all, 'ssl') !== false && strpos($all, 'error') !== false) {
            return 'เปิดการเข้ารหัสไม่สำเร็จ — ลองสลับ TLS (พอร์ต 587) / SSL (พอร์ต 465)';
        }
        if (strpos($all, 'from address') !== false || preg_match('/\b(553|554|550)\b/', $all)) {
            return 'เซิร์ฟเวอร์ไม่ยอมรับอีเมลผู้ส่ง/ผู้รับ — อีเมลผู้ส่งต้องเป็นบัญชีเดียวกับชื่อผู้ใช้ SMTP (หรือที่บัญชีนั้นมีสิทธิ์ส่งแทน)';
        }
        return '';
    }

    // ทดสอบ: $to ว่าง = เชื่อมต่อ + login อย่างเดียว · มี $to = ส่งอีเมลทดสอบ
    //  => ['ok', 'message', 'hint', 'log' => [ข้อความจากเซิร์ฟเวอร์]]
    function ms_test(array $cfg, $to = '') {
        $mail = ms_mailer($cfg);
        if (!$mail) return ['ok' => false, 'message' => 'ไม่พบ PHPMailer (PHPMailer_v5.0.2)', 'hint' => '', 'log' => []];
        if (trim((string)$cfg['host']) === '') return ['ok' => false, 'message' => 'กรุณากรอกเซิร์ฟเวอร์ SMTP', 'hint' => '', 'log' => []];
        $mail->SMTPDebug = 2;   // PHPMailer รุ่นนี้แสดงเฉพาะข้อความจากเซิร์ฟเวอร์ (ไม่แสดงรหัสผ่าน)
        ob_start();
        $err = '';
        try {
            if ($to === '') {
                $ok = $mail->SmtpConnect();
                if ($ok) $mail->SmtpClose();
            } else {
                $mail->AddAddress($to);
                $mail->IsHTML(true);
                $mail->Subject = 'ทดสอบการส่งอีเมล EasyPro';
                $mail->Body = '<div style="font-family:sans-serif;font-size:15px">✅ ส่งอีเมลทดสอบสำเร็จ<br><br>'
                    . 'ระบบ EasyPro ส่งอีเมลผ่าน ' . htmlspecialchars($cfg['host'] . ':' . $cfg['port'], ENT_QUOTES, 'UTF-8')
                    . ' ได้ตามปกติ<br><span style="color:#64748b;font-size:13px">' . date('d/m/Y H:i:s') . '</span></div>';
                $mail->AltBody = 'ส่งอีเมลทดสอบสำเร็จ — EasyPro ' . date('d/m/Y H:i:s');
                $ok = $mail->Send();
            }
            if (!$ok) $err = (string)$mail->ErrorInfo;
        } catch (Throwable $e) {
            $ok = false; $err = $e->getMessage();
        }
        $raw = ob_get_clean();
        // บรรทัดจากเซิร์ฟเวอร์ (ตัดแท็ก/ข้อความยาว · ไม่มีข้อมูลรับรอง)
        $log = [];
        foreach (preg_split('/<br\s*\/?>|\r?\n/', (string)$raw) as $l) {
            $l = trim(strip_tags($l));
            if ($l === '') continue;
            $l = preg_replace('/^SMTP -> /', '', $l);
            $log[] = mb_substr($l, 0, 300);
            if (count($log) >= 40) break;
        }
        if ($ok) {
            return ['ok' => true, 'message' => $to === '' ? 'เชื่อมต่อและเข้าสู่ระบบ SMTP สำเร็จ' : 'ส่งอีเมลทดสอบไปที่ ' . $to . ' แล้ว — ตรวจกล่องจดหมาย (และโฟลเดอร์สแปม)', 'hint' => '', 'log' => $log];
        }
        if ($err === '') $err = 'ไม่สำเร็จ (ไม่ทราบสาเหตุ)';
        return ['ok' => false, 'message' => $err, 'hint' => ms_hint($err, $log, $cfg), 'log' => $log];
    }

    function ms_save_test_result($connect, $ok, $msg) {
        ms_ensure($connect);
        $st = mysqli_prepare($connect, "UPDATE app_mail_settings SET last_test_at = NOW(), last_test_ok = ?, last_test_msg = ? WHERE id = 1");
        if (!$st) return;
        $okI = $ok ? 1 : 0; $m = mb_substr((string)$msg, 0, 500);
        mysqli_stmt_bind_param($st, 'is', $okI, $m);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
    }

    // บันทึกผลส่งอีเมลแต่ละฉบับ (แท็บ สุขภาพระบบ ใน agency.php) — kind: repair = แจ้งซ่อมใหม่ · บันทึกไม่ได้ก็ไม่กระทบการส่ง
    function ms_log($connect, $agId, $kind, $to, $subject, $ok, $err = '', $by = '') {
        if (empty($connect)) return;
        static $made = false;
        if (!$made) {
            $made = true;
            @mysqli_query($connect, "CREATE TABLE IF NOT EXISTS app_mail_log (
                id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                ag_id INT NOT NULL DEFAULT 0,
                kind VARCHAR(30) NOT NULL DEFAULT '',
                recipient VARCHAR(255) NOT NULL DEFAULT '',
                subject VARCHAR(255) NOT NULL DEFAULT '',
                ok TINYINT NOT NULL DEFAULT 0,
                error_message VARCHAR(500) NULL,
                created_at DATETIME NOT NULL,
                created_by VARCHAR(50) NULL,
                updated_at DATETIME NULL,
                updated_by VARCHAR(50) NULL,
                KEY idx_aml_time (created_at),
                KEY idx_aml_ag (ag_id, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }
        $st = @mysqli_prepare($connect, "INSERT INTO app_mail_log (ag_id, kind, recipient, subject, ok, error_message, created_at, created_by) VALUES (?, ?, ?, ?, ?, ?, NOW(), ?)");
        if (!$st) return;
        $ag = (int)$agId; $k = mb_substr((string)$kind, 0, 30); $r = mb_substr((string)$to, 0, 255); $s = mb_substr((string)$subject, 0, 255);
        $o = $ok ? 1 : 0; $e = $ok ? null : mb_substr((string)$err, 0, 500); $b = mb_substr((string)$by, 0, 50);
        mysqli_stmt_bind_param($st, 'isssiss', $ag, $k, $r, $s, $o, $e, $b);
        @mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
    }
}
