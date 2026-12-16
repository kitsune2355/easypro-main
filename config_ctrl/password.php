<?php
// config_ctrl/password.php — เข้ารหัส / ตรวจรหัสผ่านผู้ใช้ (tb_user.user_password varchar(100))
//  แบบใหม่: password_hash() (bcrypt "$2y$...", 60 ตัว) — ใช้ทุกจุดที่ตั้งรหัสผ่าน
//  แบบเดิม: md5(md5(md5(pass))) 32 ตัว — ยังล็อกอินได้ ตรวจถูกแล้วแปลงเป็นแบบใหม่ทันที (pw_upgrade ใน checkmember.php)
//  หมายเหตุ: แอปมือถือเดิม (API_es/login.php) เทียบค่า md5 ตรง ๆ => บัญชีที่แปลงแล้วล็อกอินแอปนั้นไม่ได้
//  PHP 7.1+ (production)

if (!function_exists('pw_hash')) {

    function pw_hash($plain) {
        return password_hash((string)$plain, PASSWORD_DEFAULT);
    }

    // เก็บแบบเดิม (md5 x3) หรือไม่
    function pw_is_legacy($stored) {
        return (bool)preg_match('/^[a-f0-9]{32}$/i', (string)$stored);
    }

    function pw_verify($plain, $stored) {
        $stored = (string)$stored;
        if ($stored === '') return false;
        if (pw_is_legacy($stored)) return hash_equals(strtolower($stored), md5(md5(md5((string)$plain))));
        return password_verify((string)$plain, $stored);
    }

    // ต้องเข้ารหัสใหม่ไหม (แบบเดิม หรือค่าตั้งของ password_hash เปลี่ยน)
    function pw_needs_upgrade($stored) {
        return pw_is_legacy($stored) || password_needs_rehash((string)$stored, PASSWORD_DEFAULT);
    }

    // ล็อกอินถูกแล้ว => บันทึกเป็นแบบใหม่ · คืนค่าที่เก็บอยู่ตอนนี้ (ใช้ต่อใน session)
    function pw_upgrade($connect, $userId, $plain, $stored) {
        if (!pw_needs_upgrade($stored)) return $stored;
        $new = pw_hash($plain);
        $st = mysqli_prepare($connect, "UPDATE tb_user SET user_password = ? WHERE user_id = ? AND user_password = ?");
        if (!$st) return $stored;
        mysqli_stmt_bind_param($st, 'sss', $new, $userId, $stored);
        $ok = mysqli_stmt_execute($st) && mysqli_stmt_affected_rows($st) === 1;
        mysqli_stmt_close($st);
        return $ok ? $new : $stored;
    }
}
