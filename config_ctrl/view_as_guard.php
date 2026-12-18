<?php
// config_ctrl/view_as_guard.php — โหมด "ดูในมุมมองผู้ใช้" ของ Super Admin (agency.php → Monitor → ดูในมุมมองผู้ใช้) = อ่านอย่างเดียว
//  ใส่ไว้ต้นไฟล์ handler / API ทุกไฟล์ และใน checksession.php — ผู้ใช้ปกติ (ไม่ได้อยู่ในโหมดนี้) ไม่มีผลใด ๆ
//  ในโหมดนี้ session เป็นของผู้ใช้ที่เลือก (เมนู / สิทธิ์ / งานของตัวเอง ตรงกับที่ผู้ใช้เห็น) แต่ห้ามบันทึก:
//   - action ขึ้นต้นด้วยคำที่เป็นการเปลี่ยนข้อมูล (save / delete / update / mark ...) => ปฏิเสธทุก method
//   - ส่งแบบ POST / PUT / DELETE ที่ action ไม่ใช่การอ่าน (get / list / load ...) => ปฏิเสธ
//  ข้อมูลเดิมของ Super Admin เก็บใน $_SESSION['sess_viewas']['orig'] — ออกจากโหมดที่ handle_view_as.php?action=exit
//  PHP 7.1+ (production)

if (!function_exists('va_active')) {
    function va_active() { return !empty($_SESSION['sess_viewas']) && is_array($_SESSION['sess_viewas']); }

    function va_block($msg) {
        http_response_code(403);
        $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $script = strtolower(basename((string)($_SERVER['SCRIPT_NAME'] ?? '')));
        $json = $method !== 'GET' || strpos($accept, 'json') !== false || !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
            || !preg_match('/\.php$/', $script) || preg_match('/^(handle_|api_|save_|get_|process_|push_|notification_|repair_evaluation_api|fn_save)/', $script);
        if ($json) {
            if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'ok' => false, 'status' => 'error', 'view_only' => true, 'error' => $msg, 'message' => $msg, 'msg' => $msg], JSON_UNESCAPED_UNICODE);
        } else {
            if (!headers_sent()) header('Content-Type: text/html; charset=utf-8');
            echo '<!DOCTYPE html><meta charset="utf-8"><div style="font-family:sans-serif;padding:24px;color:#92400e">' . htmlspecialchars($msg) . '</div>';
        }
        exit;
    }

    function va_guard() {
        if (!va_active()) return;
        $script = strtolower(basename((string)($_SERVER['SCRIPT_NAME'] ?? '')));
        if (in_array($script, ['handle_view_as.php', 'handle_keepalive.php', 'logout.php'], true)) return;
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $act = '';
        foreach (['action', 'act', 'op', 'mode', 'type_action'] as $k) {
            if (isset($_REQUEST[$k]) && is_string($_REQUEST[$k]) && $_REQUEST[$k] !== '') { $act = strtolower(trim($_REQUEST[$k])); break; }
        }
        $write = '/^(save|delete|del|remove|update|upd|create|add|insert|edit|approve|reject|cancel|close|accept|assign|unassign|upload|import|send|resend|reset|mark|read$|toggle|move|submit|confirm|restore|clear|set|post|publish|complete|finish|start|hold|resume|unhold|remind|evaluate|rate|subscribe|unsubscribe|bulk|copy|duplicate|generate|sort|reorder|change|rename|receive|issue|adjust|transfer|request|reply|claim|test|enable|disable|archive|lock|unlock|sign|replace|merge|apply|push|ack|dismiss|seen|join|leave|invite|register|logout_all)/';
        $read = '/^(get|list|load|fetch|search|find|detail|summary|count|view|stats|report|history|export|events|badge|lookup|option|filter|preview|calc|check|show|inbox|feed|tree|status|dashboard|calendar|print|download|chart|overview|recent|unread|poll|info|data|query|items|users|thread|messages)/';
        $msg = 'โหมดดูในมุมมองผู้ใช้ (อ่านอย่างเดียว) — ไม่บันทึกการเปลี่ยนแปลง · ออกจากโหมดนี้ที่แถบด้านบนก่อน';
        if ($act !== '' && preg_match($write, $act)) va_block($msg);
        if (!in_array($method, ['GET', 'HEAD', 'OPTIONS'], true) && ($act === '' || !preg_match($read, $act))) va_block($msg);
    }
}

// ไม่มี cookie ของ session = ไม่ได้อยู่ในโหมดนี้แน่นอน (หน้าสาธารณะไม่ต้องเปิด session)
if (session_status() === PHP_SESSION_NONE && !empty($_COOKIE[session_name()])) @session_start();
if (session_status() === PHP_SESSION_ACTIVE) va_guard();
