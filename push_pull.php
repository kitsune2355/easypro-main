<?php require_once __DIR__ . '/config_ctrl/view_as_guard.php'; /* Super Admin ดูในมุมมองผู้ใช้ = อ่านอย่างเดียว */
// push_pull.php — sw.js ได้ push แล้วมาดึงข้อความที่รอแสดงของเครื่องนี้ (คิว push_queue) · ระบุเครื่องด้วย endpoint ของการสมัคร
//  POST {endpoint} => {items:[{title, body, url, tag}]} — ทีละ 1 ข้อความ (เก่าสุดก่อน · ไม่เกิน 24 ชั่วโมง · ดึงแล้วไม่ส่งซ้ำ)
//  ส่ง push 1 ครั้งต่อ 1 ข้อความ (wp_notify_subs) => push ที่มาติดกันได้ข้อความของตัวเอง ไม่มีครั้งไหนว่าง
//  ไม่ต้องใช้ session: endpoint ของ push เป็นค่าที่รู้เฉพาะเครื่องนั้น
error_reporting(E_ALL ^ E_NOTICE ^ E_WARNING);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

include_once __DIR__ . '/config_ctrl/connect.php';
require_once __DIR__ . '/config_ctrl/web_push.php';
$items = [];
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$ep = (string)($in['endpoint'] ?? '');
if (!empty($connect) && $ep !== '') {
    mysqli_set_charset($connect, 'utf8mb4');   // อ่านอีโมจิในข้อความได้ถูกต้อง
    wp_ensure($connect);
    $hash = hash('sha256', $ep);
    $st = mysqli_prepare($connect, "SELECT id FROM push_subscriptions WHERE ep_hash = ?");
    mysqli_stmt_bind_param($st, 's', $hash);
    mysqli_stmt_execute($st);
    mysqli_stmt_bind_result($st, $sid);
    $sid = mysqli_stmt_fetch($st) ? (int)$sid : 0;
    mysqli_stmt_close($st);
    if ($sid) {
        $res = mysqli_query($connect, "SELECT id, title, body, url, tag FROM push_queue
            WHERE sub_id = $sid AND pulled_at IS NULL AND created_at >= NOW() - INTERVAL 1 DAY ORDER BY id ASC LIMIT 1");   // 1 push = 1 ข้อความ
        $ids = [];
        while ($res && ($r = mysqli_fetch_assoc($res))) { $ids[] = (int)$r['id']; unset($r['id']); $items[] = $r; }
        if ($ids) mysqli_query($connect, "UPDATE push_queue SET pulled_at = NOW() WHERE id IN (" . implode(',', $ids) . ")");
        mysqli_query($connect, "UPDATE push_subscriptions SET last_seen = NOW() WHERE id = $sid");
        // เก็บคิวไม่เกิน 7 วัน
        if (mt_rand(1, 50) === 1) mysqli_query($connect, "DELETE FROM push_queue WHERE created_at < NOW() - INTERVAL 7 DAY");
    }
}
echo json_encode(['success' => true, 'items' => $items], JSON_UNESCAPED_UNICODE);
