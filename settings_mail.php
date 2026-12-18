<?php
@session_start();
// ตั้งค่าอีเมล (SMTP) กลางของระบบ — ใช้ส่งแบบประเมินและแจ้งซ่อมทางอีเมล · ทดสอบการเชื่อมต่อ / ส่งอีเมลทดสอบ
//  แก้ไขได้เฉพาะ Super Admin (ค่าใช้ร่วมกันทุกหน่วยงาน) — handle_mail_settings.php · config_ctrl/mail_settings.php
include "config_ctrl/checksession.php";
$isSuper = (($_SESSION['sess_user_level_es'] ?? '') === 'super_admin') && empty($_SESSION['is_qr_user']);
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ตั้งค่าอีเมล</title>
    <script src="https://cdn.tailwindcss.com/3.4.17"></script>
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        body { font-family: 'Prompt', sans-serif; }
        .inp { width: 100%; height: 42px; border: 1px solid #e2e8f0; border-radius: 10px; padding: 0 12px; font-size: 14px; background: #fff; }
        .inp:focus { outline: none; border-color: #006B9F; box-shadow: 0 0 0 3px rgba(0,107,159,.12); }
        .inp:disabled { background: #f8fafc; color: #64748b; }
        .lbl { display: block; font-size: 12px; font-weight: 600; color: #475569; margin-bottom: 6px; }
    </style>
</head>
<body class="bg-slate-50 min-h-screen p-3 md:p-6">
<div class="w-full space-y-4">

    <div class="flex items-center gap-3">
        <div class="w-11 h-11 rounded-xl bg-sky-50 text-[#006B9F] flex items-center justify-center text-lg"><i class="fa-solid fa-envelope-open-text"></i></div>
        <div class="min-w-0">
            <h1 class="text-lg font-bold text-slate-800">ตั้งค่าอีเมล (SMTP)</h1>
            <p class="text-xs text-slate-500">ใช้ส่งแบบประเมินความพึงพอใจ และแจ้งซ่อมทางอีเมล — ใช้ร่วมกันทุกหน่วยงาน</p>
        </div>
    </div>

<?php if (!$isSuper): ?>
    <div class="rounded-2xl bg-amber-50 border border-amber-200 p-4 text-sm text-amber-900">
        <b>ตั้งค่าอีเมลได้เฉพาะ Super Admin</b>
        <p class="mt-1 text-amber-800">ค่านี้ใช้ร่วมกันทุกหน่วยงาน หากส่งอีเมลไม่สำเร็จ กรุณาแจ้งผู้ดูแลระบบส่วนกลาง</p>
    </div>
<?php else: ?>
    <!-- สถานะ -->
    <div id="status" class="hidden rounded-2xl border p-4 text-sm"></div>

    <!-- จอกว้าง: ฟอร์มตั้งค่า (ซ้าย) · ส่งทดสอบ + ผลทดสอบ (ขวา) · มือถือเรียงเป็นคอลัมน์เดียว -->
    <div class="grid grid-cols-1 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] gap-4 items-start">
    <!-- ฟอร์ม -->
    <form id="f" class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 md:p-5 space-y-4" autocomplete="off">
        <div class="grid grid-cols-1 md:grid-cols-[1fr_110px_140px] gap-3">
            <div><label class="lbl" for="host">เซิร์ฟเวอร์ SMTP</label><input id="host" class="inp" placeholder="smtp.zoho.com" required></div>
            <div><label class="lbl" for="port">พอร์ต</label><input id="port" class="inp" type="number" min="1" max="65535" placeholder="587"></div>
            <div><label class="lbl" for="secure">การเข้ารหัส</label>
                <select id="secure" class="inp"><option value="tls">TLS (587)</option><option value="ssl">SSL (465)</option><option value="none">ไม่เข้ารหัส (25)</option></select></div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div><label class="lbl" for="username">ชื่อผู้ใช้ (อีเมลบัญชี)</label><input id="username" class="inp" autocomplete="off" placeholder="no-reply@example.com"></div>
            <div><label class="lbl" for="password">รหัสผ่าน / App Password</label>
                <div class="relative"><input id="password" class="inp pr-16" type="password" autocomplete="new-password">
                    <button type="button" id="pw-toggle" class="absolute inset-y-0 right-0 px-3 text-xs text-slate-500">แสดง</button></div>
                <p id="pw-hint" class="mt-1 text-[11px] text-slate-400"></p></div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div><label class="lbl" for="from_email">อีเมลผู้ส่ง</label><input id="from_email" class="inp" placeholder="ว่าง = ใช้ชื่อผู้ใช้"></div>
            <div><label class="lbl" for="from_name">ชื่อผู้ส่ง</label><input id="from_name" class="inp" placeholder="EasyPro"></div>
        </div>
        <div class="rounded-xl bg-slate-50 border border-slate-100 p-3 text-[12px] text-slate-500 leading-relaxed">
            <i class="fa-solid fa-circle-info text-sky-600 mr-1"></i>
            Zoho: smtp.zoho.com พอร์ต 587 TLS (หรือ 465 SSL) · Gmail: smtp.gmail.com พอร์ต 587 TLS —
            ถ้าบัญชีเปิดยืนยันตัวตน 2 ขั้น ต้องใช้ <b>App Password</b> ที่สร้างในหน้าความปลอดภัยของบัญชี ไม่ใช่รหัสผ่านปกติ
        </div>
        <div class="flex flex-wrap gap-2 justify-end pt-1">
            <button type="button" id="btn-conn" class="h-10 px-4 rounded-lg border border-slate-200 bg-white text-sm font-semibold text-slate-700 hover:bg-slate-50"><i class="fa-solid fa-plug mr-1.5"></i>ทดสอบการเชื่อมต่อ</button>
            <button type="submit" id="btn-save" class="h-10 px-5 rounded-lg bg-[#006B9F] hover:bg-[#004a6f] text-white text-sm font-semibold"><i class="fa-solid fa-floppy-disk mr-1.5"></i>บันทึก</button>
        </div>
    </form>

    <div class="space-y-4 min-w-0">

    <!-- ส่งอีเมลทดสอบ -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 md:p-5">
        <div class="text-sm font-bold text-slate-800">ส่งอีเมลทดสอบ</div>
        <p class="text-xs text-slate-500 mt-0.5">ส่งด้วยค่าในฟอร์มด้านบน (ยังไม่ต้องบันทึก) — ตรวจกล่องจดหมายและโฟลเดอร์สแปม</p>
        <div class="mt-3 flex flex-col sm:flex-row gap-2">
            <input id="to" class="inp" type="email" placeholder="อีเมลผู้รับทดสอบ">
            <button type="button" id="btn-send" class="h-[42px] px-5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold whitespace-nowrap"><i class="fa-solid fa-paper-plane mr-1.5"></i>ส่งทดสอบ</button>
        </div>
    </div>

    <!-- ผลทดสอบ -->
    <div id="result" class="hidden bg-white rounded-2xl border shadow-sm p-4 md:p-5"></div>
    </div>
    </div>
<?php endif; ?>
</div>

<?php if ($isSuper): ?>
<script>
(function () {
    const $ = id => document.getElementById(id);
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const API = 'handle_mail_settings.php';
    const FIELDS = ['host', 'port', 'secure', 'username', 'password', 'from_email', 'from_name'];
    const PORT_BY = { tls: 587, ssl: 465, none: 25 };
    const form = () => FIELDS.reduce((o, k) => (o[k] = $(k).value.trim(), o), {});
    const post = (action, body) => fetch(API + '?action=' + action, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }).then(r => r.json());
    const thDT = s => s ? new Date(s.replace(' ', 'T')).toLocaleString('th-TH', { dateStyle: 'medium', timeStyle: 'short' }) : '';

    function status(d) {
        const el = $('status');
        el.classList.remove('hidden');
        if (!d.configured) {
            el.className = 'rounded-2xl border p-4 text-sm bg-amber-50 border-amber-200 text-amber-900';
            el.innerHTML = '<b><i class="fa-solid fa-triangle-exclamation mr-1"></i>ยังไม่ได้บันทึกค่าในหน้านี้</b><div class="mt-1 text-amber-800">ตอนนี้ระบบส่งอีเมลด้วยค่าเดิมที่เขียนไว้ในโค้ด — กรอกรหัสผ่าน ทดสอบ แล้วกด "บันทึก" เพื่อใช้ค่าจากหน้านี้</div>';
            return;
        }
        const ok = d.last_test_ok === null || d.last_test_ok === undefined ? null : +d.last_test_ok === 1;
        el.className = 'rounded-2xl border p-4 text-sm ' + (ok === false ? 'bg-rose-50 border-rose-200 text-rose-900' : ok ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-sky-50 border-sky-200 text-sky-900');
        el.innerHTML = '<b><i class="fa-solid ' + (ok === false ? 'fa-circle-xmark' : ok ? 'fa-circle-check' : 'fa-circle-info') + ' mr-1"></i>ใช้ค่าจากหน้านี้ส่งอีเมล</b>'
            + '<div class="mt-1 opacity-90">' + (d.last_test_at ? 'ทดสอบล่าสุด ' + esc(thDT(d.last_test_at)) + ' — ' + esc(d.last_test_msg || '') : 'ยังไม่เคยทดสอบด้วยค่าที่บันทึกไว้') + '</div>';
    }

    // full = เติมค่าลงฟอร์มด้วย · หลังทดสอบอัปเดตแค่สถานะ (ไม่ทับค่าที่กำลังพิมพ์)
    async function load(full = true) {
        const j = await fetch(API + '?action=get', { cache: 'no-store' }).then(r => r.json()).catch(() => ({ success: false, error: 'เชื่อมต่อไม่สำเร็จ' }));
        if (!j.success) { Swal.fire({ icon: 'error', title: j.error || 'โหลดไม่สำเร็จ' }); return; }
        const d = j.data;
        if (!full) { status(d); return; }
        ['host', 'port', 'secure', 'username', 'from_email', 'from_name'].forEach(k => { $(k).value = d[k] == null ? '' : d[k]; });
        $('password').value = '';
        $('password').placeholder = d.has_password ? '•••••••• (เว้นว่าง = ใช้รหัสเดิม)' : 'กรอกรหัสผ่าน';
        $('pw-hint').textContent = d.has_password ? 'บันทึกรหัสผ่านไว้แล้ว — ระบบไม่แสดงรหัสเดิม กรอกใหม่เฉพาะเมื่อต้องการเปลี่ยน' : '';
        status(d);
    }

    function showResult(r, title) {
        const el = $('result');
        el.classList.remove('hidden');
        el.className = 'bg-white rounded-2xl border shadow-sm p-4 md:p-5 ' + (r.ok ? 'border-emerald-200' : 'border-rose-200');
        el.innerHTML = '<div class="flex items-start gap-3"><div class="text-2xl ' + (r.ok ? 'text-emerald-500' : 'text-rose-500') + '"><i class="fa-solid ' + (r.ok ? 'fa-circle-check' : 'fa-circle-xmark') + '"></i></div>'
            + '<div class="min-w-0 flex-1"><div class="font-bold text-slate-800">' + esc(title) + ' — ' + (r.ok ? 'สำเร็จ' : 'ไม่สำเร็จ') + '</div>'
            + '<div class="text-sm text-slate-600 mt-0.5 break-words">' + esc(r.message) + '</div>'
            + (r.hint ? '<div class="mt-2 rounded-lg bg-amber-50 border border-amber-200 px-3 py-2 text-[13px] text-amber-900"><i class="fa-solid fa-lightbulb mr-1"></i>' + esc(r.hint) + '</div>' : '')
            + (r.log && r.log.length ? '<details class="mt-3"><summary class="text-xs text-slate-500 cursor-pointer">ข้อความตอบกลับจากเซิร์ฟเวอร์ (' + r.log.length + ' บรรทัด)</summary><pre class="mt-2 text-[11px] leading-relaxed bg-slate-900 text-slate-100 rounded-lg p-3 overflow-x-auto whitespace-pre-wrap break-all">' + esc(r.log.join('\n')) + '</pre></details>' : '')
            + '</div></div>';
        el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    async function run(btn, label, fn) {
        const old = btn.innerHTML; btn.disabled = true; btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin mr-1.5"></i>' + label;
        try { await fn(); } finally { btn.disabled = false; btn.innerHTML = old; }
    }

    $('secure').addEventListener('change', function () { const cur = +$('port').value; if (!cur || [25, 465, 587].includes(cur)) $('port').value = PORT_BY[this.value]; });
    $('pw-toggle').addEventListener('click', function () { const p = $('password'); p.type = p.type === 'password' ? 'text' : 'password'; this.textContent = p.type === 'password' ? 'แสดง' : 'ซ่อน'; });

    $('btn-conn').addEventListener('click', function () {
        run(this, 'กำลังทดสอบ...', async () => {
            const j = await post('test', form()).catch(() => ({ success: false, error: 'เชื่อมต่อไม่สำเร็จ' }));
            if (!j.success) { Swal.fire({ icon: 'warning', title: j.error || 'ทดสอบไม่สำเร็จ' }); return; }
            showResult(j.result, 'ทดสอบการเชื่อมต่อ'); load(false);
        });
    });
    $('btn-send').addEventListener('click', function () {
        const to = $('to').value.trim();
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(to)) { Swal.fire({ icon: 'warning', title: 'กรุณากรอกอีเมลผู้รับทดสอบ' }); return; }
        run(this, 'กำลังส่ง...', async () => {
            const j = await post('test', Object.assign(form(), { to })).catch(() => ({ success: false, error: 'เชื่อมต่อไม่สำเร็จ' }));
            if (!j.success) { Swal.fire({ icon: 'warning', title: j.error || 'ส่งไม่สำเร็จ' }); return; }
            showResult(j.result, 'ส่งอีเมลทดสอบ'); load(false);
        });
    });
    $('f').addEventListener('submit', function (e) {
        e.preventDefault();
        run($('btn-save'), 'กำลังบันทึก...', async () => {
            const j = await post('save', form()).catch(() => ({ success: false, error: 'เชื่อมต่อไม่สำเร็จ' }));
            if (!j.success) { Swal.fire({ icon: 'error', title: j.error || 'บันทึกไม่สำเร็จ' }); return; }
            Swal.fire({ icon: 'success', title: 'บันทึกแล้ว', text: 'ระบบจะส่งอีเมลด้วยค่านี้ — แนะนำให้กด "ทดสอบการเชื่อมต่อ" อีกครั้ง', confirmButtonColor: '#006B9F' });
            load();
        });
    });
    load();
})();
</script>
<?php endif; ?>
</body>
</html>
