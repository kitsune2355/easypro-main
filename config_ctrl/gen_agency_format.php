<?php
// config_ctrl/gen_agency_format.php — เลขที่เอกสารแจ้งซ่อม <ag_format>-<ปี พ.ศ. 2 หลัก><เดือน>-<ลำดับ 4 หลัก> เช่น DM-6912-0001
//  คัดลอกมาจาก API_es/gen_agency_format.php (โปรเจกต์ Expo) — ระบบเว็บไม่ต้องพึ่งไฟล์นอกโปรเจกต์
if (!function_exists('generate_rp_format')) {
    function generate_rp_format($connect, $ag_id) {
        $year = substr((string)(date('Y') + 543), -2);
        $month = date('m');
        $prefix = '';

        // ag_format จาก tb_agency
        if ($stmt = $connect->prepare("SELECT ag_format FROM tb_agency WHERE ag_id = ?")) {
            $stmt->bind_param('s', $ag_id);
            $stmt->execute();
            $stmt->bind_result($ag_format);
            if ($stmt->fetch()) $prefix = trim((string)$ag_format);
            $stmt->close();
        }
        if ($prefix === '') return null;

        // เลขลำดับล่าสุดของหน่วยงานนี้ในเดือนนี้
        $like_pattern = $prefix . '-' . $year . $month . '-%';
        if ($stmt = $connect->prepare("SELECT rp_format FROM repair_requests WHERE ag_id = ? AND rp_format LIKE ? ORDER BY rp_format DESC LIMIT 1")) {
            $stmt->bind_param('ss', $ag_id, $like_pattern);
            $stmt->execute();
            $stmt->bind_result($latest_rp_format);
            $stmt->fetch();
            $stmt->close();

            $next_number = 1;
            if (!empty($latest_rp_format)) {
                $parts = explode('-', $latest_rp_format);
                if (count($parts) === 3 && is_numeric($parts[2])) $next_number = intval($parts[2]) + 1;
            }
            return $prefix . '-' . $year . $month . '-' . str_pad($next_number, 4, '0', STR_PAD_LEFT);
        }
        return null;
    }
}
