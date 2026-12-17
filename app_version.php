<?php
// app_version.php — เลขเวอร์ชันปัจจุบันของแอปบน server (js/app_update.js ใช้เช็คว่ามีการอัปเดต) · ไม่ต้องล็อกอิน
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
require __DIR__ . '/config_ctrl/app_version.php';
echo json_encode(['v' => app_version()]);
