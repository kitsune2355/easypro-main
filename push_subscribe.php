<?php require_once __DIR__ . '/config_ctrl/view_as_guard.php'; /* Super Admin ดูในมุมมองผู้ใช้ = อ่านอย่างเดียว */
// push_subscribe.php — เปิด/ปิดการแจ้งเตือน (Web Push) ของเครื่องนี้ · ต้องล็อกอิน · ใช้กับ js/push.js
//  GET  ?action=key                                   กุญแจสาธารณะ VAPID (applicationServerKey)
//  POST {action:'subscribe', subscription:{endpoint,…}}  บันทึก/อัปเดตเครื่องนี้ (ผูกผู้ใช้ + หน่วยงานปัจจุบัน)
//  POST {action:'unsubscribe', endpoint}              ยกเลิกเครื่องนี้
//  POST {action:'watch', endpoint, rp_id}             เครื่องนี้ติดตามงาน (รับแจ้งเตือนแชท) — เฉพาะงานที่บัญชีนี้แจ้ง
//  POST {action:'test', endpoint}                     ส่งแจ้งเตือนทดสอบมาที่เครื่องนี้ (เมนู "ทดสอบแจ้งเตือน")
@session_start();
error_reporting(E_ALL ^ E_NOTICE ^ E_WARNING);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function ps_out($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }

$me = (string)($_SESSION['sess_user_id_es'] ?? '');
$ag = (string)($_SESSION['sess_user_agency'] ?? '');
$isQr = !empty($_SESSION['is_qr_user']) ? 1 : 0;
if ($me === '') { http_response_code(401); ps_out(['success' => false, 'error' => 'กรุณาเข้าสู่ระบบ']); }
session_write_close();

include_once __DIR__ . '/config_ctrl/connect.php';
require_once __DIR__ . '/config_ctrl/web_push.php';
if (empty($connect)) ps_out(['success' => false, 'error' => 'เชื่อมต่อฐานข้อมูลไม่ได้']);
wp_ensure($connect);

$in = json_decode(file_get_contents('php://input'), true) ?: [];
$action = (string)($in['action'] ?? ($_GET['action'] ?? ''));

if ($action === 'key') {
    $k = wp_vapid($connect);
    ps_out($k ? ['success' => true, 'key' => $k['pub']] : ['success' => false, 'error' => 'สร้างกุญแจแจ้งเตือนไม่ได้ (ต้องมี PHP extension openssl)']);
}

if ($action === 'subscribe') {
    $ep = (string)($in['subscription']['endpoint'] ?? '');
    if (!preg_match('#^https://#', $ep) || strlen($ep) > 2000) ps_out(['success' => false, 'error' => 'ข้อมูลการสมัครไม่ถูกต้อง']);
    $hash = hash('sha256', $ep);
    // เครื่องเปลี่ยนบัญชี => เลิกติดตามงานของบัญชีเดิม
    $old = wp_sub_id($connect, $ep);
    if ($old) {
        $r = mysqli_query($connect, "SELECT user_id FROM push_subscriptions WHERE id = $old");
        $row = $r ? mysqli_fetch_assoc($r) : null;
        if ($row && $row['user_id'] !== $me) mysqli_query($connect, "DELETE FROM push_watch WHERE sub_id = $old");
    }
    $ua = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    $st = mysqli_prepare($connect, "INSERT INTO push_subscriptions (ep_hash, endpoint, user_id, ag_id, is_qr, user_agent, created_at, last_seen)
        VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())
        ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), ag_id = VALUES(ag_id), is_qr = VALUES(is_qr), user_agent = VALUES(user_agent), last_seen = NOW(), fail_count = 0");
    mysqli_stmt_bind_param($st, 'ssssis', $hash, $ep, $me, $ag, $isQr, $ua);
    $ok = mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
    ps_out(['success' => (bool)$ok]);
}

if ($action === 'unsubscribe') {
    $hash = hash('sha256', (string)($in['endpoint'] ?? ''));
    $st = mysqli_prepare($connect, "SELECT id FROM push_subscriptions WHERE ep_hash = ? AND user_id = ?");
    mysqli_stmt_bind_param($st, 'ss', $hash, $me);
    mysqli_stmt_execute($st);
    mysqli_stmt_bind_result($st, $sid);
    $found = mysqli_stmt_fetch($st) ? (int)$sid : 0;
    mysqli_stmt_close($st);
    if ($found) {
        mysqli_query($connect, "DELETE FROM push_queue WHERE sub_id = $found");
        mysqli_query($connect, "DELETE FROM push_watch WHERE sub_id = $found");
        mysqli_query($connect, "DELETE FROM push_subscriptions WHERE id = $found");
    }
    ps_out(['success' => true]);
}

if ($action === 'watch') {
    $sid = wp_sub_id($connect, (string)($in['endpoint'] ?? ''));
    $rp = (int)($in['rp_id'] ?? 0);
    if (!$sid || $rp <= 0) ps_out(['success' => false]);
    $st = mysqli_prepare($connect, "SELECT id FROM repair_requests WHERE id = ? AND created_by = ? AND ag_id = ?");
    mysqli_stmt_bind_param($st, 'iss', $rp, $me, $ag);
    mysqli_stmt_execute($st);
    mysqli_stmt_store_result($st);
    $own = mysqli_stmt_num_rows($st) > 0;
    mysqli_stmt_close($st);
    if (!$own) ps_out(['success' => false]);
    wp_watch($connect, $sid, $rp);
    ps_out(['success' => true]);
}

if ($action === 'test') {
    $sid = wp_sub_id($connect, (string)($in['endpoint'] ?? ''));
    if (!$sid) ps_out(['success' => false, 'error' => 'เครื่องนี้ยังไม่ได้ลงทะเบียนรับแจ้งเตือน ลองปิดแล้วเปิดการแจ้งเตือนใหม่']);
    $r = mysqli_query($connect, "SELECT id, endpoint FROM push_subscriptions WHERE id = $sid");
    $sub = $r ? mysqli_fetch_assoc($r) : null;
    $sent = $sub ? wp_notify_subs($connect, [$sub], [
        'title' => '🔔 ทดสอบแจ้งเตือน EasyPro',
        'body'  => 'เครื่องนี้รับแจ้งเตือนได้แล้ว ✅' . "\n" . 'บัญชี ' . $me . ($isQr ? ' (QR)' : ''),
        'url'   => 'app.php', 'tag' => 'easypro-test',
    ]) : 0;
    ps_out($sent ? ['success' => true] : ['success' => false, 'error' => 'ส่งแจ้งเตือนไม่สำเร็จ (บริการแจ้งเตือนของเบราว์เซอร์ไม่ตอบรับ) — ลองปิดแล้วเปิดการแจ้งเตือนใหม่']);
}

ps_out(['success' => false, 'error' => 'unknown action']);
