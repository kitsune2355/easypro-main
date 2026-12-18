<?php
// track.php — ติดตามงานแจ้งซ่อม สำหรับผู้แจ้ง (เปิดได้โดยไม่ต้องล็อกอิน · อ่านอย่างเดียว)
//  track.php?t=<token>   หน้าสถานะงาน สำหรับลิงก์ / QR ที่ได้ตอนแจ้งซ่อม (token จาก config_ctrl/repair_track.php)
//  ข้อมูลจาก tk_detail() — ชุดเดียวกับหน้า "ติดตามงานแจ้งซ่อม" (my_repairs.php ผ่าน handle_my_repairs.php)
//  ไม่แสดงเบอร์โทร / ชื่อผู้แจ้ง / นามสกุลช่าง — ข้อมูลที่ผู้แจ้งรู้อยู่แล้วหรือจำเป็นต่อการติดตามเท่านั้น
error_reporting(E_ALL ^ E_NOTICE ^ E_WARNING);
ini_set('display_errors', '0');
date_default_timezone_set('Asia/Bangkok');

include_once __DIR__ . "/config_ctrl/connect.php";
require_once __DIR__ . "/config_ctrl/repair_track.php";
require_once __DIR__ . "/config_ctrl/repair_hold.php";
// tk_* (ใบงาน / วันที่ / รูป / tk_detail) อยู่ใน config_ctrl/repair_track.php — ใช้ร่วมกับ handle_my_repairs.php

// ---------- หน้าเว็บ (ลิงก์ที่แชร์ / สแกน QR) ----------
header('Cache-Control: no-store');
$d = !empty($connect) ? tk_detail($connect, rt_rp_id($connect, (string)($_GET['t'] ?? ''))) : null;
$e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
$BADGE = ['pending' => 'bg-amber-100 text-amber-800', 'received' => 'bg-sky-100 text-sky-800', 'inprogress' => 'bg-blue-100 text-blue-800',
          'hold' => 'bg-violet-100 text-violet-800', 'completed' => 'bg-emerald-100 text-emerald-800', 'cancel' => 'bg-rose-100 text-rose-800'];
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?php echo $d ? 'ติดตามงาน ' . $e($d['rp']) : 'ติดตามงานแจ้งซ่อม'; ?> - EasyPro</title>
    <link rel="icon" type="image/png" href="logo-easypro-256.png?v=<?php echo (int)@filemtime(__DIR__ . '/logo-easypro-256.png'); ?>">
    <script src="https://cdn.tailwindcss.com/3.4.17"></script>
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="js/repair_chat.js?v=<?php echo (int)@filemtime(__DIR__ . '/js/repair_chat.js'); ?>"></script>
    <script>tailwind.config = { theme: { extend: { fontFamily: { prompt: ['Prompt', 'sans-serif'] }, colors: { 'easy-primary': '#006b9f' } } } };</script>
    <style>
        body { background: linear-gradient(rgba(0,50,75,.88), rgba(0,25,40,.96)), url('bg_easypro1.jpg') center/cover fixed; }
        .tl-dot { width: 14px; height: 14px; border-radius: 9999px; flex-shrink: 0; margin-top: 4px; }
        .tl-done { background: #10b981; } .tl-current { background: #0ea5e9; box-shadow: 0 0 0 4px rgba(14,165,233,.2); }
        .tl-todo { background: #e2e8f0; } .tl-cancel { background: #f43f5e; }
    </style>
</head>
<body class="font-prompt min-h-screen flex items-start sm:items-center justify-center p-4">
<div class="w-full max-w-[460px]">
    <div class="bg-white rounded-3xl shadow-[0_20px_50px_rgba(0,0,0,.4)] overflow-hidden">
    <?php if (!$d): ?>
        <div class="p-8 text-center">
            <div class="text-4xl mb-3">🔍</div>
            <h1 class="text-lg font-bold text-slate-800">ไม่พบงานแจ้งซ่อม</h1>
            <p class="text-sm text-slate-500 mt-1">ลิงก์ติดตามงานไม่ถูกต้อง หรือใบงานถูกลบแล้ว</p>
        </div>
    <?php else: $key = $d['status']; ?>
        <div class="px-6 pt-6 pb-4 border-b border-slate-100">
            <div class="flex items-center gap-3 mb-3">
                <?php if ($d['logo'] !== ''): ?><img src="<?php echo $e($d['logo']); ?>" alt="" class="h-10 max-w-[110px] object-contain" onerror="this.remove()"><?php endif; ?>
                <div class="min-w-0">
                    <div class="text-xs text-slate-400">ติดตามงานแจ้งซ่อม</div>
                    <div class="text-sm font-semibold text-slate-700 truncate"><?php echo $e($d['agency']); ?></div>
                </div>
            </div>
            <div class="flex items-center justify-between gap-3">
                <div class="text-xl font-bold text-slate-900"><?php echo $e($d['rp']); ?></div>
                <span class="px-3 py-1 rounded-full text-sm font-semibold whitespace-nowrap <?php echo $BADGE[$key]; ?>"><?php echo $e($d['label']); ?></span>
            </div>
            <p class="mt-2 text-sm text-slate-700 whitespace-pre-line break-words"><?php echo $e($d['problem']); ?></p>
            <div class="mt-2 text-xs text-slate-500 space-y-0.5">
                <?php if ($d['location'] !== ''): ?><div>📍 <?php echo $e($d['location']); ?></div><?php endif; ?>
                <?php if ($d['asset'] !== ''): ?><div>🛠 <?php echo $e($d['asset']); ?></div><?php endif; ?>
                <?php if ($d['urgency'] !== ''): ?><div>⚡ ความเร่งด่วน: <?php echo $e($d['urgency']); ?></div><?php endif; ?>
            </div>
            <?php if ($d['before']): ?>
            <div class="mt-3 flex gap-2 overflow-x-auto">
                <?php foreach ($d['before'] as $u): ?>
                <a href="<?php echo $e($u); ?>" target="_blank" rel="noopener"><img src="<?php echo $e($u); ?>" alt="" class="w-16 h-16 rounded-lg object-cover border border-slate-200" loading="lazy" onerror="this.parentElement.remove()"></a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

        <div class="px-6 py-5">
            <h2 class="text-sm font-bold text-slate-700 mb-3">สถานะงาน</h2>
            <ol>
                <?php foreach ($d['steps'] as $i => $s): $last = $i === count($d['steps']) - 1; ?>
                <li class="flex gap-3">
                    <div class="flex flex-col items-center">
                        <span class="tl-dot tl-<?php echo $s['state']; ?>"></span>
                        <?php if (!$last): ?><span class="w-0.5 flex-1 min-h-[22px] <?php echo $s['state'] === 'done' ? 'bg-emerald-200' : 'bg-slate-200'; ?>"></span><?php endif; ?>
                    </div>
                    <div class="pb-4 min-w-0">
                        <div class="text-sm font-semibold <?php echo $s['state'] === 'todo' ? 'text-slate-400' : ($s['state'] === 'cancel' ? 'text-rose-600' : 'text-slate-800'); ?>"><?php echo $e($s['title']); ?></div>
                        <?php if ($s['time'] !== ''): ?><div class="text-xs text-slate-500"><?php echo $e($s['time']); ?></div><?php endif; ?>
                        <?php if ($s['detail'] !== ''): ?><div class="text-xs text-slate-600 mt-0.5"><?php echo $e($s['detail']); ?></div><?php endif; ?>
                    </div>
                </li>
                <?php endforeach; ?>
            </ol>

            <?php if ($key === 'hold' && !empty($d['remind'])): $rm = $d['remind']; ?>
            <!-- งานพัก: ปุ่ม "เตือนช่าง" (handle_repair_remind.php · กดได้ทุก <?php echo (int)$rm['hours']; ?> ชม.) -->
            <div class="mt-1 rounded-2xl bg-violet-50 border border-violet-100 p-4">
                <div class="text-sm font-bold text-violet-900">⏸ งานพักไว้ชั่วคราว<?php echo !empty($d['hold']) ? ' — ' . $e($d['hold']['reason']) : ''; ?></div>
                <?php if (!empty($d['hold'])): $hd = $d['hold']; ?>
                <div class="text-xs text-violet-800 mt-1 space-y-0.5">
                    <?php if ($hd['why'] !== ''): ?><div>รายละเอียด: <?php echo $e($hd['why']); ?></div><?php endif; ?>
                    <div>พักตั้งแต่: <?php echo $e($hd['since']); ?></div>
                    <div>คาดว่ากลับมาทำ: <?php echo $hd['eta'] !== '' ? '<b>' . $e($hd['eta']) . '</b>' : 'ช่างยังไม่ได้ระบุ'; ?></div>
                </div>
                <?php endif; ?>
                <div class="text-xs text-violet-800 mt-0.5">ต้องการให้ช่างกลับมาติดตามงานนี้? กดเตือนช่างได้วันละ 1 ครั้ง</div>
                <div class="mt-3 flex items-center gap-3">
                    <?php if ($rm['can']): ?>
                    <button type="button" id="tk-remind" class="shrink-0 h-10 px-4 rounded-xl bg-violet-600 hover:bg-violet-700 active:scale-[.97] text-white text-sm font-semibold shadow-sm">🔔 เตือนช่าง</button>
                    <span id="tk-remind-msg" class="text-xs text-violet-700"><?php echo $rm['count'] ? 'เตือนแล้ว ' . (int)$rm['count'] . ' ครั้ง' : ''; ?></span>
                    <?php else: ?>
                    <span class="shrink-0 h-10 px-4 rounded-xl bg-white border border-violet-200 text-violet-400 text-sm font-semibold inline-flex items-center">🔔 เตือนแล้ว</span>
                    <span class="text-xs text-violet-700">เตือนช่างแล้ว <?php echo (int)$rm['count']; ?> ครั้ง · ล่าสุด <?php echo $e($rm['last']); ?><br>เตือนได้อีกครั้ง <?php echo $e($rm['next']); ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($key === 'completed'): ?>
            <div class="mt-1 rounded-2xl bg-emerald-50 border border-emerald-100 p-4">
                <div class="text-sm font-bold text-emerald-800">ผลการซ่อม</div>
                <p class="text-sm text-emerald-900 mt-1 whitespace-pre-line break-words"><?php echo $e($d['solution']); ?></p>
                <?php if ($d['after']): ?>
                <div class="mt-3 grid grid-cols-3 gap-2">
                    <?php foreach ($d['after'] as $u): ?>
                    <a href="<?php echo $e($u); ?>" target="_blank" rel="noopener"><img src="<?php echo $e($u); ?>" alt="รูปหลังซ่อม" class="w-full aspect-square rounded-lg object-cover border border-emerald-100" loading="lazy" onerror="this.parentElement.remove()"></a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if ($key === 'completed' && is_array($d['eval'])): $ev = $d['eval']; ?>
            <!-- ประเมินความพึงพอใจ (handle_repair_eval.php · ใบงานละ 1 ครั้ง) — ลิงก์ในแจ้งเตือน "ซ่อมเสร็จแล้ว" พามาที่ #eval -->
            <div id="eval" class="mt-3 rounded-2xl border border-amber-100 bg-amber-50/60 p-4 scroll-mt-4">
                <?php if ($ev['done']): ?>
                <div class="text-sm font-bold text-slate-800">ผลการประเมินของคุณ</div>
                <div class="mt-1 flex items-center gap-2">
                    <span class="text-2xl leading-none text-amber-400 tracking-wide"><?php echo str_repeat('★', $ev['score']); ?><span class="text-slate-300"><?php echo str_repeat('★', 5 - $ev['score']); ?></span></span>
                    <span class="text-sm font-semibold text-amber-700"><?php echo $e($ev['label']); ?></span>
                </div>
                <?php if ($ev['comment'] !== ''): ?><p class="mt-2 text-sm text-slate-700 whitespace-pre-line break-words">“<?php echo $e($ev['comment']); ?>”</p><?php endif; ?>
                <div class="mt-1 text-xs text-slate-500">ประเมินเมื่อ <?php echo $e($ev['at']); ?> · ขอบคุณสำหรับการประเมิน</div>
                <?php else: ?>
                <div class="text-sm font-bold text-slate-800">⭐ ประเมินความพึงพอใจ</div>
                <div class="text-xs text-slate-600 mt-0.5">งานซ่อมนี้เป็นอย่างไรบ้าง? ความเห็นของคุณช่วยให้เราบริการได้ดีขึ้น</div>
                <div id="ev-stars" class="mt-3 flex justify-center gap-1" role="radiogroup" aria-label="คะแนน">
                    <?php for ($i = 1; $i <= 5; $i++): ?><button type="button" data-s="<?php echo $i; ?>" class="ev-star text-4xl leading-none text-slate-300 px-1 active:scale-90 transition" aria-label="<?php echo $i; ?> ดาว">★</button><?php endfor; ?>
                </div>
                <div id="ev-label" class="text-center text-sm font-semibold text-amber-700 h-5 mt-1"></div>
                <textarea id="ev-comment" rows="3" maxlength="1000" placeholder="ความคิดเห็นเพิ่มเติม (ไม่บังคับ)" class="mt-2 w-full rounded-xl border border-slate-200 bg-white p-3 text-sm focus:outline-none focus:border-amber-400"></textarea>
                <button type="button" id="ev-send" disabled class="mt-2 w-full h-11 rounded-xl bg-amber-500 hover:bg-amber-600 disabled:opacity-40 text-white text-sm font-semibold">ส่งการประเมิน</button>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>

        <?php if (!empty($d['chat'])): ?>
        <div id="chat" class="px-6 pb-5 scroll-mt-4">
            <h2 class="text-sm font-bold text-slate-700 mb-2">💬 แชทกับช่าง</h2>
            <div id="tk-chat" class="flex flex-col h-[380px] rounded-2xl bg-slate-50 border border-slate-100 p-2"></div>
        </div>
        <?php endif; ?>

        <div class="px-6 pb-6 flex gap-2">
            <button type="button" id="tk-copy" class="flex-1 h-11 rounded-xl border border-slate-200 text-sm font-medium text-slate-700 hover:bg-slate-50">คัดลอกลิงก์</button>
            <button type="button" id="tk-share" class="flex-1 h-11 rounded-xl bg-easy-primary text-white text-sm font-semibold hover:opacity-90 hidden">แชร์ลิงก์</button>
            <button type="button" onclick="location.reload()" class="h-11 px-4 rounded-xl border border-slate-200 text-sm text-slate-600 hover:bg-slate-50" title="อัปเดตสถานะ">↻</button>
        </div>
        <div class="px-6 pb-5 -mt-3 text-[11px] text-slate-400 text-center">อัปเดตล่าสุด <?php echo $e($d['updated']); ?><?php echo in_array($key, ['completed', 'cancel'], true) ? '' : ' · หน้านี้อัปเดตเองทุก 1 นาที'; ?></div>
    <?php endif; ?>
    </div>
    <p class="text-center text-xs text-white/40 mt-5">EasyPro · PROACTIVE MANAGEMENT CO.,LTD.</p>
</div>
<?php if ($d): ?>
<script>
    (function () {
        const url = location.href;
        const copy = document.getElementById('tk-copy'), share = document.getElementById('tk-share');
        copy.addEventListener('click', function () {
            const done = function () { copy.textContent = 'คัดลอกแล้ว ✓'; setTimeout(function () { copy.textContent = 'คัดลอกลิงก์'; }, 1800); };
            if (navigator.clipboard) navigator.clipboard.writeText(url).then(done, function () { prompt('คัดลอกลิงก์นี้', url); });
            else prompt('คัดลอกลิงก์นี้', url);
        });
        // แชท (ข้อความอย่างเดียว · คุยต่อได้ 3 วันหลังปิดงาน) — ยืนยันตัวด้วยโทเคนในลิงก์
        if (window.RepairChat && document.getElementById('tk-chat')) RepairChat.mount(document.getElementById('tk-chat'), { t: <?php echo json_encode((string)($_GET['t'] ?? '')); ?>, as: 'reporter' });
        // เตือนช่าง (งานพัก)
        const rb = document.getElementById('tk-remind');
        if (rb) rb.addEventListener('click', function () {
            if (!confirm('ส่งแจ้งเตือนให้ช่างกลับมาติดตามงานที่พักไว้?')) return;
            rb.disabled = true; rb.textContent = 'กำลังส่ง...';
            fetch('handle_repair_remind.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ t: <?php echo json_encode((string)($_GET['t'] ?? '')); ?> }) })
                .then(function (r) { return r.json(); })
                .then(function (j) { if (!j.success) alert(j.error || 'เตือนไม่สำเร็จ'); else alert('ส่งการเตือนถึงช่างแล้ว'); location.reload(); })
                .catch(function () { alert('เชื่อมต่อไม่สำเร็จ'); rb.disabled = false; rb.textContent = '🔔 เตือนช่าง'; });
        });
        // ประเมินความพึงพอใจ (งานเสร็จแล้ว)
        const evBox = document.getElementById('ev-stars');
        if (evBox) {
            const LBL = ['', 'ควรปรับปรุง', 'พอใช้', 'ปานกลาง', 'ดี', 'ดีมาก'];
            const send = document.getElementById('ev-send');
            let score = 0;
            evBox.addEventListener('click', function (ev) {
                const b = ev.target.closest('[data-s]'); if (!b) return;
                score = +b.dataset.s;
                evBox.querySelectorAll('[data-s]').forEach(function (x) { x.classList.toggle('text-amber-400', +x.dataset.s <= score); x.classList.toggle('text-slate-300', +x.dataset.s > score); });
                document.getElementById('ev-label').textContent = LBL[score];
                send.disabled = false;
            });
            send.addEventListener('click', function () {
                if (!score) return;
                send.disabled = true; send.textContent = 'กำลังส่ง...';
                fetch('handle_repair_eval.php', { method: 'POST', headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ t: <?php echo json_encode((string)($_GET['t'] ?? '')); ?>, score: score, comment: document.getElementById('ev-comment').value }) })
                    .then(function (r) { return r.json(); })
                    .then(function (j) { if (!j.success) alert(j.error || 'ส่งการประเมินไม่สำเร็จ'); location.hash = 'eval'; location.reload(); })
                    .catch(function () { alert('เชื่อมต่อไม่สำเร็จ'); send.disabled = false; send.textContent = 'ส่งการประเมิน'; });
            });
        }
        if (navigator.share) {
            share.classList.remove('hidden');
            share.addEventListener('click', function () { navigator.share({ title: document.title, url: url }).catch(function () {}); });
        }
        <?php if (!in_array($d['status'], ['completed', 'cancel'], true)): ?>
        // อัปเดตสถานะทุก 1 นาที — ยกเว้นกำลังพิมพ์แชทค้างไว้
        setInterval(function () {
            const ta = document.querySelector('#tk-chat textarea');
            if (!document.hidden && !(ta && (ta.value.trim() || document.activeElement === ta))) location.reload();
        }, 60000);
        <?php endif; ?>
    })();
</script>
<?php endif; ?>
</body>
</html>
