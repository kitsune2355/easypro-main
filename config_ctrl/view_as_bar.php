<?php
// แถบบอกโหมด "ดูในมุมมองผู้ใช้" (อ่านอย่างเดียว) + ปุ่มกลับเป็น Super Admin — include ใน main.php / main2.php ต่อจาก <body>
//  ไม่ได้อยู่ในโหมดนี้ => ไม่แสดงอะไร (handle_view_as.php · config_ctrl/view_as_guard.php)
if (!empty($_SESSION['sess_viewas']) && is_array($_SESSION['sess_viewas'])) {
    $vaB = $_SESSION['sess_viewas'];
    $vaH = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
?>
<div id="va-bar" role="status" style="position:fixed;z-index:10050;bottom:14px;left:50%;transform:translateX(-50%);max-width:calc(100vw - 16px);display:flex;align-items:center;gap:10px;padding:6px 6px 6px 14px;border-radius:9999px;background:#fffbeb;border:1px solid #fcd34d;box-shadow:0 8px 24px rgba(146,64,14,.18);font:600 12.5px/1.3 Prompt,sans-serif;color:#92400e">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="flex:none"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
    <span style="min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="ดูในมุมมองของ <?= $vaH($vaB['name']) ?> (<?= $vaH($vaB['label']) ?>) · <?= $vaH($vaB['ag_name']) ?> — อ่านอย่างเดียว ไม่บันทึกการเปลี่ยนแปลง">
        <span class="va-who">มุมมองของ <b><?= $vaH($vaB['name']) ?></b></span><span class="va-more"> · <?= $vaH($vaB['label']) ?> · <?= $vaH($vaB['ag_name']) ?> · อ่านอย่างเดียว</span>
    </span>
    <span class="va-m" style="display:none">ดูอย่างเดียว</span><button type="button" id="va-exit" style="flex:none;border:0;border-radius:9999px;padding:6px 12px;background:#b45309;color:#fff;font:inherit;cursor:pointer">กลับเป็น Super Admin</button>
</div>
<style>@media (max-width: 640px) { /* มือถือ: ปุ่มเล็กชิดขวา เหนือแถบเมนูล่าง ไม่บังปุ่มกลาง */ #va-bar { left: auto !important; right: 8px; transform: none !important; bottom: 84px !important; padding: 4px 4px 4px 10px !important; gap: 6px !important; } #va-bar .va-more, #va-bar .va-who { display: none; } #va-bar .va-m { display: inline !important; } #va-exit { padding: 5px 10px !important; } }</style>
<script>
document.getElementById('va-exit').addEventListener('click', function () {
    var b = this; b.disabled = true; b.textContent = 'กำลังออก...';
    var fd = new FormData(); fd.append('action', 'exit');
    fetch('handle_view_as.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (r) { location.href = (r && r.home) || 'main.php'; })
        .catch(function () { b.disabled = false; b.textContent = 'กลับเป็น Super Admin'; });
});
</script>
<?php } ?>
