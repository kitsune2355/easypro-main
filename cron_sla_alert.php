<?php
// cron_sla_alert.php — ตรวจงานที่เกิน SLA รับงานแล้วยังไม่มีผู้รับ => แจ้งเตือนช่างอีกครั้ง (config_ctrl/sla_alert.php)
//  ตั้ง cron ของ server ทุก 5 นาที (ไม่ต้องล็อกอิน · ส่งแจ้งเตือนงานละครั้งเดียว เรียกซ้ำได้ไม่เป็นไร):
//    */5 * * * * php /home/<user>/public_html/es/cron_sla_alert.php
//    หรือ  */5 * * * * wget -q -O /dev/null https://<โดเมน>/es/cron_sla_alert.php
//  ไม่ได้ตั้ง cron ก็ยังทำงาน: ตรวจทุกครั้งที่หน้าเว็บโหลดกระดิ่งแจ้งเตือน (notification_api.php — ไม่เกินนาทีละครั้ง)
error_reporting(E_ALL ^ E_NOTICE ^ E_WARNING);
ini_set('display_errors', '0');
date_default_timezone_set('Asia/Bangkok');
if (PHP_SAPI !== 'cli') { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); }
include __DIR__ . '/config_ctrl/connect.php';
require_once __DIR__ . '/config_ctrl/sla_alert.php';
$n = !empty($connect) ? sla_alert_run($connect, true) : 0;
echo json_encode(['success' => !empty($connect), 'alerted' => $n, 'at' => date('Y-m-d H:i:s')]), PHP_SAPI === 'cli' ? "\n" : '';
