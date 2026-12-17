<?php
// app_version.php — เลขเวอร์ชันปัจจุบันของแอปบน server (js/app_update.js ใช้เช็คว่ามีการอัปเดต) · ไม่ต้องล็อกอิน
//  { v: build (เวลาแก้ไขไฟล์หน้าเว็บล่าสุด), ver: เลขเวอร์ชันจาก config_ctrl/changelog.php }
//  ?notes=1&since=<build ของหน้าที่เปิดอยู่> => เพิ่ม notes: รายการปรับปรุงตั้งแต่วันที่ของ build นั้น (สูงสุด 3 รอบ · ไม่มี => รอบล่าสุด)
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
require __DIR__ . '/config_ctrl/app_version.php';
$log = @include __DIR__ . '/config_ctrl/changelog.php';
if (!is_array($log)) $log = [];
$out = ['v' => app_version(), 'ver' => isset($log[0]['v']) ? (string)$log[0]['v'] : ''];
if (!empty($_GET['notes']) && $log) {
    $since = isset($_GET['since']) ? (int)$_GET['since'] : 0;
    $sinceDate = '';
    if ($since > 0) { $d = new DateTime('@' . $since); $d->setTimezone(new DateTimeZone('Asia/Bangkok')); $sinceDate = $d->format('Y-m-d'); }
    $notes = [];
    foreach ($log as $rel) {
        if ($sinceDate !== '' && (string)$rel['date'] < $sinceDate) break;
        $notes[] = ['ver' => (string)(isset($rel['v']) ? $rel['v'] : ''), 'date' => (string)$rel['date'], 'items' => $rel['items']];
        if (count($notes) >= 3) break;
    }
    if (!$notes) $notes[] = ['ver' => (string)(isset($log[0]['v']) ? $log[0]['v'] : ''), 'date' => (string)$log[0]['date'], 'items' => $log[0]['items']];
    $out['notes'] = $notes;
}
echo json_encode($out, JSON_UNESCAPED_UNICODE);
