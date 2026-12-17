<?php
// ต่ออายุการใช้งานขณะเปิดหน้าค้างไว้ (main.php / main2.php เรียกทุก 5 นาที และตอนกลับมาที่แท็บ)
//  session หาย (เซิร์ฟเวอร์ลบ / หมดเวลา) แต่ยังมี token จดจำการเข้าสู่ระบบ => สร้าง session คืน — ไม่ต้องล็อกอินใหม่
//  => {success, logged_in}
@session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
include 'config_ctrl/connect.php';
require_once __DIR__ . '/config_ctrl/remember_login.php';

if (empty($_SESSION['sess_user_id_es']) && !empty($_COOKIE[RM_COOKIE])) rm_restore($connect);
$in = !empty($_SESSION['sess_user_id_es']);
// กฎเดียวกับ checksession.php: ไม่ได้ใช้งานเกิน 1 ชั่วโมง และไม่มี token จดจำการเข้าสู่ระบบของผู้ใช้คนนี้ => หมดอายุ
//  (เดิมเรียกแล้วต่ออายุให้เสมอ — กลับมาเปิดแอปหลังพักไว้นานจึงต่อ session ที่ควรหมดไปแล้ว)
if ($in && !empty($_SESSION['session_time']) && time() - (int)$_SESSION['session_time'] > 3600 && !rm_valid_for_session($connect)) {
    session_unset();
    session_destroy();
    $in = false;
}
if ($in) {
    $_SESSION['session_time'] = time();   // เปิดหน้าอยู่ = ยังใช้งาน (checksession นับเวลาจากค่านี้)
    rm_sync($connect);
}
echo json_encode(['success' => true, 'logged_in' => $in]);
