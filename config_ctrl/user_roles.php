<?php
// config_ctrl/user_roles.php — ระดับผู้ใช้ (tb_user.user_level) และหน้าแรกตามระดับ · PHP 7.1+
//  employer         ผู้ใช้งานทั่วไป   => main2.php (แจ้งซ่อม / ติดตามงาน / แชทกับช่าง) — เหมือนบัญชีที่เข้าผ่าน QR Code
//  technician       ช่าง             => main.php
//  technician_lead  หัวหน้าช่าง       => main.php
//  admin            ผู้ดูแลระบบ       => main.php
//  super_admin      Super Admin (Dev) => main.php (ทุกหน่วยงาน · ทุกเมนู)
//  เมนูของ main.php ตั้งแยกตามระดับ ต่อหน่วยงาน (tb_agency_role_permission.role) — หน้าหน่วยงาน (agency.php)
//
//  ย้ายข้อมูลครั้งเดียว (ur_migrate): เดิม "employer" = เจ้าหน้าที่/ช่างที่ใช้ main.php เต็มระบบ
//   => เปลี่ยนเป็น technician ทั้งหมด และคัดลอกสิทธิ์เมนูเดิมของหน่วยงานให้ technician / technician_lead / admin
//   (ใช้งานเหมือนเดิมทุกคน) แล้วผู้ดูแลค่อยเปลี่ยนผู้ใช้งานทั่วไปเป็น employer ทีละคน

if (!function_exists('ur_roles')) {

    function ur_roles() {
        return [
            'employer'        => 'ผู้ใช้งานทั่วไป',
            'technician'      => 'ช่าง',
            'technician_lead' => 'หัวหน้าช่าง',
            'admin'           => 'ผู้ดูแลระบบ (Admin)',
            'super_admin'     => 'Super Admin (Dev)',
        ];
    }

    // ระดับที่ผู้ดูแลหน่วยงาน (admin) ตั้งให้ผู้ใช้ในหน่วยงานได้ — ไม่รวม super_admin
    function ur_agency_roles() {
        return ['employer', 'technician', 'technician_lead', 'admin'];
    }

    // ระดับที่ตั้งเมนู main.php ได้ (หน้าหน่วยงาน) — employer ใช้ main2.php (ตั้งได้เฉพาะ "แจ้งซ่อม" / "แชทงานซ่อม": ur_employer_perm_keys)
    function ur_employer_perm_keys() { return ['repair_request', 'repair_chat']; }

    function ur_perm_roles() {
        return ['technician', 'technician_lead', 'admin', 'employer'];
    }

    function ur_label($role) {
        $r = ur_roles();
        return isset($r[$role]) ? $r[$role] : (string)$role;
    }

    // ค่าระดับจากฟอร์ม/ตาราง/ไฟล์นำเข้า (รหัส หรือชื่อไทย) => รหัสระดับที่ผู้ดูแลหน่วยงานตั้งได้ · ไม่รู้จัก/super_admin => ''
    function ur_level_from_input($v) {
        $v = trim((string)$v);
        if ($v === '') return '';
        $alias = [
            'employer' => ['employer', 'ผู้ใช้งานทั่วไป', 'ผู้ใช้งาน', 'ผู้แจ้ง', 'user', 'general'],
            'technician' => ['technician', 'ช่าง', 'tech'],
            'technician_lead' => ['technician_lead', 'หัวหน้าช่าง', 'technician lead', 'lead'],
            'admin' => ['admin', 'ผู้ดูแลระบบ (admin)', 'ผู้ดูแลระบบ', 'ผู้ดูแล', 'แอดมิน'],
        ];
        $lv = mb_strtolower($v);
        foreach ($alias as $k => $names) foreach ($names as $n) if ($lv === mb_strtolower($n)) return $k;
        return '';
    }

    // ผู้ใช้หน้าแจ้งซ่อม (main2.php): ผู้ใช้งานทั่วไป หรือเข้าผ่าน QR Code
    function ur_is_reporter() {
        if (!empty($_SESSION['is_qr_user'])) return true;
        return (string)($_SESSION['sess_user_level_es'] ?? '') === 'employer';
    }

    // หน้าแรกหลังล็อกอิน (path จากรากโปรเจกต์)
    function ur_home() {
        return ur_is_reporter() ? 'main2.php#maintenance_request.php' : 'main.php';
    }

    // เมนูที่เปิดให้ (perm_key) ของระดับผู้ใช้ในหน่วยงาน — super_admin: ทุกเมนูที่หน่วยงานมี (รวมทุกระดับ)
    function ur_perms($connect, $agId, $role) {
        $agId = (int)$agId;
        $out = [];
        if ($role === 'super_admin') {
            $st = mysqli_prepare($connect, "SELECT DISTINCT perm_key FROM tb_agency_role_permission WHERE ag_id = ? AND can_view = 1");
            mysqli_stmt_bind_param($st, 'i', $agId);
        } else {
            $st = mysqli_prepare($connect, "SELECT perm_key FROM tb_agency_role_permission WHERE ag_id = ? AND role = ? AND can_view = 1");
            mysqli_stmt_bind_param($st, 'is', $agId, $role);
        }
        if (!$st) return $out;
        mysqli_stmt_execute($st);
        mysqli_stmt_bind_result($st, $k);
        while (mysqli_stmt_fetch($st)) $out[] = (string)$k;
        mysqli_stmt_close($st);
        // Super Admin: แชทงานซ่อมนับเฉพาะเมื่อ "ระดับเจ้าหน้าที่" เปิดไว้ — ผู้แจ้ง (employer) เปิด "แชทกับช่าง" อย่างเดียวไม่ทำให้เห็นเมนูแชท
        //  (เดิมรวมทุกระดับ: ปิดแชทของเจ้าหน้าที่ครบแล้ว Super Admin ยังเห็นแชทเพราะผู้แจ้งยังเปิดอยู่)
        if ($role === 'super_admin' && in_array('repair_chat', $out, true)) {
            $st = mysqli_prepare($connect, "SELECT 1 FROM tb_agency_role_permission WHERE ag_id = ? AND perm_key = 'repair_chat' AND can_view = 1 AND role <> 'employer' LIMIT 1");
            if ($st) {
                mysqli_stmt_bind_param($st, 'i', $agId);
                mysqli_stmt_execute($st);
                mysqli_stmt_store_result($st);
                $staffChat = mysqli_stmt_num_rows($st) > 0;
                mysqli_stmt_close($st);
                if (!$staffChat) $out = array_values(array_diff($out, ['repair_chat']));
            }
        }
        return array_values(array_unique($out));
    }

    // ระดับผู้ใช้ใน session = ค่าล่าสุดในฐานข้อมูล (ผู้ดูแลเปลี่ยนระดับแล้วมีผลทันที · session/การจดจำการเข้าสู่ระบบที่ออกก่อนย้ายข้อมูล)
    function ur_sync_level($connect) {
        $uid = (string)($_SESSION['sess_user_id_es'] ?? '');
        if ($uid === '' || empty($connect)) return;
        $st = mysqli_prepare($connect, "SELECT user_level FROM tb_user WHERE user_id = ? LIMIT 1");
        if (!$st) return;
        mysqli_stmt_bind_param($st, 's', $uid);
        mysqli_stmt_execute($st);
        mysqli_stmt_bind_result($st, $lv);
        if (mysqli_stmt_fetch($st) && (string)$lv !== '' && (string)$lv !== (string)($_SESSION['sess_user_level_es'] ?? '')) {
            $_SESSION['sess_user_level_es'] = (string)$lv;
        }
        mysqli_stmt_close($st);
    }

    // ย้ายข้อมูลระดับผู้ใช้แบบใหม่ — ทำครั้งเดียว (บันทึกใน app_migrations) · เรียกจาก checksession.php / checkmember.php
    function ur_migrate($connect) {
        static $checked = false;
        if ($checked || empty($connect)) return;
        $checked = true;
        $name = 'user_roles_v1';
        mysqli_query($connect, "CREATE TABLE IF NOT EXISTS app_migrations (
            name VARCHAR(60) NOT NULL PRIMARY KEY,
            done_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $st = mysqli_prepare($connect, "SELECT 1 FROM app_migrations WHERE name = ?");
        mysqli_stmt_bind_param($st, 's', $name);
        mysqli_stmt_execute($st);
        mysqli_stmt_store_result($st);
        $done = mysqli_stmt_num_rows($st) > 0;
        mysqli_stmt_close($st);
        if ($done) { ur_migrate_chat($connect); return; }

        // กันหลายคำขอทำพร้อมกัน
        $r = mysqli_query($connect, "SELECT GET_LOCK('ur_migrate', 10) AS g");
        $g = $r ? mysqli_fetch_assoc($r) : null;
        if (!$g || (int)$g['g'] !== 1) return;
        $st = mysqli_prepare($connect, "SELECT 1 FROM app_migrations WHERE name = ?");
        mysqli_stmt_bind_param($st, 's', $name);
        mysqli_stmt_execute($st);
        mysqli_stmt_store_result($st);
        $done = mysqli_stmt_num_rows($st) > 0;
        mysqli_stmt_close($st);
        if (!$done) {
            mysqli_begin_transaction($connect);
            $ok = true;
            // 1) สิทธิ์เมนูเดิมของหน่วยงาน (role = employer) => ช่าง / หัวหน้าช่าง / admin ได้เท่าเดิม
            foreach (['technician', 'technician_lead', 'admin'] as $role) {
                $ok = $ok && mysqli_query($connect, "INSERT IGNORE INTO tb_agency_role_permission (ag_id, role, perm_key, can_view)
                    SELECT ag_id, '" . $role . "', perm_key, can_view FROM tb_agency_role_permission WHERE role = 'employer'");
            }
            // 2) ผู้ใช้ employer เดิม (ใช้ main.php) => technician
            $ok = $ok && mysqli_query($connect, "UPDATE tb_user SET user_level = 'technician' WHERE user_level = 'employer'");
            // 3) employer (ผู้ใช้งานทั่วไป) ใช้ main2.php — เหลือเฉพาะเมนู "แจ้งซ่อม"
            $ok = $ok && mysqli_query($connect, "DELETE FROM tb_agency_role_permission WHERE role = 'employer' AND perm_key <> 'repair_request'");
            $ok = $ok && mysqli_query($connect, "INSERT INTO app_migrations (name, done_at) VALUES ('" . $name . "', NOW())");
            if ($ok) mysqli_commit($connect); else mysqli_rollback($connect);
        }
        mysqli_query($connect, "SELECT RELEASE_LOCK('ur_migrate')");
        ur_migrate_chat($connect);
    }

    // ===== แชทงานซ่อม (perm_key 'repair_chat') — เปิด/ปิดต่อหน่วยงาน ต่อระดับ ที่หน้าหน่วยงาน (agency.php) =====
    //  ฝั่งผู้แจ้ง (main2 / my_repairs / track.php / QR) ใช้สิทธิ์ของระดับ employer · ฝั่งเจ้าหน้าที่ใช้สิทธิ์ของระดับตัวเอง
    function ur_chat_on($connect, $agId, $role) {
        return in_array('repair_chat', ur_perms($connect, $agId, (string)$role), true);
    }

    // ย้ายข้อมูลครั้งเดียว (repair_chat_v1): แชทเดิมเปิดให้ทุกหน่วยงาน => เปิด repair_chat ให้ระดับที่ใช้แชทอยู่แล้ว
    //  เจ้าหน้าที่: ระดับที่มี "ข้อมูลแจ้งซ่อม" (เมนูแชทเดิมผูกกับ repair_data) · ผู้แจ้ง (employer): ระดับที่มี "แจ้งซ่อม"
    //  ทำหลัง user_roles_v1 เสมอ (ขั้นนั้นลบสิทธิ์ employer อื่นนอกจาก repair_request)
    function ur_migrate_chat($connect) {
        $name = 'repair_chat_v1';
        $r = mysqli_query($connect, "SELECT 1 FROM app_migrations WHERE name = '" . $name . "'");
        if (!$r || mysqli_num_rows($r) > 0) return;
        $r = mysqli_query($connect, "SELECT GET_LOCK('ur_migrate_chat', 10) AS g");
        $g = $r ? mysqli_fetch_assoc($r) : null;
        if (!$g || (int)$g['g'] !== 1) return;
        $r = mysqli_query($connect, "SELECT 1 FROM app_migrations WHERE name = '" . $name . "'");
        if ($r && mysqli_num_rows($r) === 0) {
            mysqli_begin_transaction($connect);
            $ok = mysqli_query($connect, "INSERT IGNORE INTO tb_agency_role_permission (ag_id, role, perm_key, can_view)
                SELECT ag_id, role, 'repair_chat', 1 FROM tb_agency_role_permission
                WHERE can_view = 1 AND ((role <> 'employer' AND perm_key = 'repair_data') OR (role = 'employer' AND perm_key = 'repair_request'))");
            $ok = $ok && mysqli_query($connect, "INSERT INTO app_migrations (name, done_at) VALUES ('" . $name . "', NOW())");
            if ($ok) mysqli_commit($connect); else mysqli_rollback($connect);
        }
        mysqli_query($connect, "SELECT RELEASE_LOCK('ur_migrate_chat')");
    }
}
