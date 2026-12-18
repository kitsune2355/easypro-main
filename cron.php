<?php
// cron.php — งานเบื้องหลังที่ต้องทำแม้ไม่มีใครเปิดแอป (แจ้งเตือนถึงมือถือทาง Web Push แม้แอปพับอยู่)
//  - งานเกิน SLA รับงานแล้วยังไม่มีผู้รับ => แจ้งช่างซ้ำ (config_ctrl/sla_alert.php)
//  - แจ้งเตือน PM ล่วงหน้า / ที่ต้องทำวันนี้ วันละครั้งหลัง 07:00 (config_ctrl/pm_alert.php)
//  ตั้ง cron ของ server ทุก 5 นาที (ไม่ต้องล็อกอิน · เรียกซ้ำได้ ไม่ส่งซ้ำ):
//    */5 * * * * php /home/<user>/public_html/es/cron.php
//    หรือ  */5 * * * * wget -q -O /dev/null https://<โดเมน>/es/cron.php
//  ไม่ได้ตั้ง cron ก็ยังทำงาน แต่เฉพาะตอนมีคนเปิดแอปอยู่ (notification_api.php)
//  cron_sla_alert.php (ชื่อเดิม) เรียกไฟล์นี้ — ตั้งไว้แล้วไม่ต้องแก้
error_reporting(E_ALL ^ E_NOTICE ^ E_WARNING);
ini_set('display_errors', '0');
date_default_timezone_set('Asia/Bangkok');
if (PHP_SAPI !== 'cli') { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); }
include __DIR__ . '/config_ctrl/connect.php';
require_once __DIR__ . '/config_ctrl/sla_alert.php';
require_once __DIR__ . '/config_ctrl/pm_alert.php';
$out = ['success' => !empty($connect), 'sla_alerted' => 0, 'pm_created' => -1];
if (!empty($connect)) {
    try { $out['sla_alerted'] = sla_alert_run($connect, true); } catch (Throwable $e) { error_log('cron sla: ' . $e->getMessage()); }
    try { $out['pm_created'] = pm_alert_run($connect); } catch (Throwable $e) { error_log('cron pm: ' . $e->getMessage()); }
}
// เวลาที่ cron ของ server เรียกล่าสุด (แท็บ สุขภาพระบบ ใน agency.php — แยกจาก sla_alert ที่ผู้ใช้เปิดแอปก็ทำได้)
if (!empty($connect)) {
    @mysqli_query($connect, "CREATE TABLE IF NOT EXISTS app_job_runs (name VARCHAR(60) NOT NULL PRIMARY KEY, last_run DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    @mysqli_query($connect, "INSERT INTO app_job_runs (name, last_run) VALUES ('cron', NOW()) ON DUPLICATE KEY UPDATE last_run = NOW()");
}
$out['at'] = date('Y-m-d H:i:s');
echo json_encode($out), PHP_SAPI === 'cli' ? "\n" : '';
