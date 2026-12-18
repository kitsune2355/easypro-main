<?php
//display_settings.php — ตั้งค่าการแสดงผล (ขนาดตัวอักษรทั้งโปรแกรม) เมนูสำหรับผู้ใช้ทุกคน ถูกเปิดใน iframe ของ main.php
// ค่าถูกบันทึกในเบราว์เซอร์ของเครื่องนั้น (localStorage: easypro_font_scale) และ main.php เป็นผู้ขยายหน้าทั้งหมด
@session_start();
include_once "config_ctrl/checksession.php";
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ตั้งค่าการแสดงผล</title>
    <script src="https://cdn.tailwindcss.com/3.4.17"></script>
    <script>tailwind.config = { theme: { extend: { maxWidth: { '8xl': '88rem' } } } };</script>
    <script src="https://unpkg.com/lucide@1.94.0/dist/umd/lucide.min.js"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        html, body { height: 100%; }
        body { margin: 0; font-family: "Prompt", "Noto Sans Thai", sans-serif; color: #1c2b36; background: #f0f4f8; -webkit-font-smoothing: antialiased; }
        /* แถบเลื่อนขนาดตัวอักษร */
        #fsRange { -webkit-appearance: none; appearance: none; width: 100%; height: 8px; border-radius: 999px; outline: none; cursor: pointer;
                   background: linear-gradient(to right, #0284c7 var(--p, 0%), #e2e8f0 var(--p, 0%)); }
        #fsRange::-webkit-slider-thumb { -webkit-appearance: none; width: 24px; height: 24px; border-radius: 999px; background: #fff; border: 3px solid #0284c7; box-shadow: 0 2px 6px rgba(15,23,42,.25); }
        #fsRange::-moz-range-thumb { width: 18px; height: 18px; border-radius: 999px; background: #fff; border: 3px solid #0284c7; box-shadow: 0 2px 6px rgba(15,23,42,.25); }
        #fsRange:focus-visible::-webkit-slider-thumb { box-shadow: 0 0 0 4px rgba(14,165,233,.3); }
        .fs-chip.is-active { background: #0284c7; color: #fff; border-color: #0284c7; }
    </style>
</head>
<body class="overflow-y-auto flex flex-col">
    <!-- Header (รูปแบบเดียวกับหน้าอื่น เช่น ข้อมูลแจ้งซ่อม) -->
    <nav class="flex-none px-3 py-4 flex items-center justify-between border-b border-slate-200 bg-white">
        <div class="flex items-center gap-3">
            <div class="p-2.5 bg-[#006b9f] rounded-xl shadow-lg text-white">
                <i data-lucide="type" class="w-6 h-6"></i>
            </div>
            <div>
                <h1 class="text-xl font-bold text-slate-900 leading-none">ตั้งค่าการแสดงผล</h1>
                <p class="text-sm text-slate-500 mt-1">ปรับขนาดตัวอักษรให้อ่านง่าย — ใช้กับทุกหน้าในโปรแกรม</p>
            </div>
        </div>
    </nav>

    <!-- สูงพอดีจอ: กล่องตัวอย่างยืดเต็มที่ว่าง ข้อความตัวอย่างอยู่กลาง (จอเตี้ย => เลื่อนหน้าแทน) -->
    <main class="p-4 flex-1 flex flex-col">
        <section class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 sm:p-5 flex-1 flex flex-col">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="font-semibold text-slate-800 flex items-center gap-2"><i data-lucide="a-large-small" class="w-5 h-5 text-sky-700"></i>ขนาดตัวอักษร</h2>
                    <p class="mt-1 text-[13px] text-slate-500">เลื่อนเพื่อปรับ — ปล่อยแล้วมีผลทันทีกับทุกเมนู รวมถึงเมนูด้านซ้ายและใบงาน PM</p>
                </div>
                <button type="button" id="fsReset" class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-50">
                    <i data-lucide="rotate-ccw" class="w-4 h-4"></i> กลับเป็นค่าเริ่มต้น
                </button>
            </div>

            <!-- จอแคบ: 2 แถว [ก-] [ค่า] [ก+] / แถบเลื่อนเต็มความกว้าง · จอกว้าง: แถวเดียว [ก-] [แถบเลื่อน] [ก+] [ค่า] -->
            <div class="mt-6 flex flex-wrap sm:flex-nowrap items-center gap-3 sm:gap-4">
                <button type="button" id="fsMinus" title="เล็กลง" class="order-1 w-10 h-10 flex-none rounded-full border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 flex items-center justify-center"><span class="text-[13px] font-semibold">ก-</span></button>
                <div class="order-4 w-full px-1 sm:px-0 sm:order-2 sm:w-auto sm:flex-1 min-w-0">
                    <input id="fsRange" type="range" min="80" max="150" step="5" value="100" aria-label="ขนาดตัวอักษร (เปอร์เซ็นต์)">
                    <div id="fsTicks" class="relative mt-1.5 h-4 text-[11px] text-slate-400"></div>
                </div>
                <button type="button" id="fsPlus" title="ใหญ่ขึ้น" class="order-3 w-10 h-10 flex-none rounded-full border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 flex items-center justify-center"><span class="text-[17px] font-semibold">ก+</span></button>
                <div class="order-2 flex-1 sm:order-4 sm:flex-none sm:w-20 text-center rounded-xl bg-sky-50 border border-sky-200 py-1.5">
                    <div id="fsValue" class="text-lg font-bold text-sky-700 leading-tight">100%</div>
                    <div id="fsName" class="text-[11px] text-sky-700/80">ปกติ</div>
                </div>
            </div>
            <div id="fsPresets" class="mt-4 flex flex-wrap items-center gap-2">
                <span class="text-[12px] text-slate-400 mr-1">ขนาดที่ใช้บ่อย:</span>
            </div>

            <div class="mt-6 rounded-xl bg-slate-50 border border-slate-200 p-2.5 sm:p-4 sm:flex-1 flex flex-col sm:min-h-[8rem]">
                <div class="text-[12px] font-semibold uppercase tracking-wide text-slate-400 mb-2">ตัวอย่าง</div>
                <!-- หน้าจอจำลองแบบหน้า งาน PM ที่ต้องทำ — ทั้งกล่องขยายตามขนาดที่เลือก (zoom) -->
                <!-- จอกว้าง: ชั้น absolute — หน้าจอจำลองไม่ดันความสูงหน้า => หน้าพอดีจอ ส่วนที่เกินกล่องถูกตัด
                     จอแคบ (มือถือ): สูงตามเนื้อหา แล้วเลื่อนหน้าแทน (เดิมเหลือที่ว่างน้อย ตัวอย่างโดนตัดจนอ่านไม่ได้) -->
                <div class="relative sm:flex-1 sm:min-h-0"><div class="sm:absolute sm:inset-0 overflow-hidden flex justify-center items-start pt-1">
                <div id="fsPreview" class="w-full max-w-3xl rounded-xl border border-slate-200 bg-[#f0f4f8] shadow-sm overflow-hidden pointer-events-none select-none" aria-hidden="true">
                    <div class="flex items-center gap-3 bg-white px-4 py-3 border-b border-slate-200">
                        <div class="p-2 bg-[#006b9f] rounded-lg text-white"><i data-lucide="notebook-pen" class="w-5 h-5"></i></div>
                        <div class="min-w-0">
                            <div class="text-[15px] font-bold text-slate-900 leading-tight">Preventive Maintenance</div>
                            <div class="text-[12px] text-slate-500">งาน PM ที่ต้องทำ และบันทึกผลการปฏิบัติงาน</div>
                        </div>
                    </div>
                    <div class="p-3 space-y-3">
                        <div class="bg-white rounded-xl border border-slate-200 p-3 space-y-2.5">
                            <div class="flex flex-wrap items-center gap-2 text-[13px] font-semibold">
                                <span class="px-3 py-1 rounded-full border-2 border-amber-600 text-amber-700">ต้องทำ 12</span>
                                <span class="px-3 py-1 rounded-full bg-red-50 text-red-600">เลยกำหนด 3</span>
                                <span class="px-3 py-1 rounded-full bg-emerald-50 text-emerald-700">ทำแล้ว 5</span>
                                <span class="ml-auto text-[12px] font-normal text-slate-500">วันพุธที่ 9 ตุลาคม 2569</span>
                            </div>
                            <div class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-[13px] text-slate-400"><i data-lucide="search" class="w-4 h-4"></i>ค้นหาเครื่อง / รหัส / สถานที่ / เช็คชีต</div>
                        </div>
                        <div class="bg-white rounded-xl border border-slate-200 divide-y divide-slate-100">
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-2 px-3 sm:px-4 py-2.5">
                                <div class="min-w-[11rem] flex-1">
                                    <div class="flex flex-wrap items-center gap-2"><b class="text-[14px] text-slate-800">เครื่องปรับอากาศ ห้องประชุม</b><span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-red-50 text-red-600 text-[11px] font-semibold"><i data-lucide="triangle-alert" class="w-3 h-3"></i>เลยกำหนด · อ. 8 ต.ค.</span></div>
                                    <div class="text-[12px] text-slate-500 flex flex-wrap items-center gap-x-1.5"><span>AC-301</span>·<span>เครื่องปรับอากาศ</span>·<i data-lucide="map-pin" class="w-3 h-3"></i><span>อาคาร A / ชั้น 3</span></div>
                                </div>
                                <span class="flex-none inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-sky-200 text-[#006b9f] text-[13px] font-semibold"><i data-lucide="external-link" class="w-4 h-4"></i>เปิดใบงาน</span>
                            </div>
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-2 px-3 sm:px-4 py-2.5">
                                <div class="min-w-[11rem] flex-1">
                                    <div class="flex flex-wrap items-center gap-2"><b class="text-[14px] text-slate-800">ปั๊มน้ำดี No.1</b><span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-semibold">ทำแล้ว 10:30 น.</span></div>
                                    <div class="text-[12px] text-slate-500 flex flex-wrap items-center gap-x-1.5"><span>PU-B101</span>·<span>ปั๊มน้ำ</span>·<i data-lucide="map-pin" class="w-3 h-3"></i><span>อาคาร B / ห้องปั๊ม</span></div>
                                </div>
                                <span class="flex-none inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#006b9f] text-white text-[13px] font-semibold"><i data-lucide="file-check" class="w-4 h-4"></i>ดูผล</span>
                            </div>
                        </div>
                    </div>
                </div>
                </div></div>
            </div>
        </section>

        <section class="mt-4 rounded-2xl border border-sky-100 bg-sky-50/60 p-4 text-[13px] text-slate-600 flex gap-3">
            <i data-lucide="info" class="w-5 h-5 text-sky-700 flex-none mt-0.5"></i>
            <div class="space-y-1">
                <p>การตั้งค่านี้บันทึกไว้ใน<b>เบราว์เซอร์ของเครื่องนี้</b> — ใช้เครื่องอื่นต้องตั้งค่าใหม่</p>
                <p>ขนาดใหญ่จะเห็นข้อมูลต่อหน้าจอน้อยลง ตารางบางหน้าอาจต้องเลื่อนมากขึ้น</p>
                <p>ถ้าต้องการขยายเฉพาะครั้งคราว ใช้ <b>Ctrl</b> + <b>+</b> / <b>Ctrl</b> + <b>−</b> ของเบราว์เซอร์ได้เช่นกัน</p>
            </div>
        </section>
    </main>

<script>
const KEY = 'easypro_font_scale';
const PRESETS = [{ z: 0.9, label: 'เล็ก' }, { z: 1, label: 'ปกติ' }, { z: 1.15, label: 'ใหญ่' }, { z: 1.3, label: 'ใหญ่มาก' }];
const MIN = 0.8, STEP = 0.05;
const $ = id => document.getElementById(id);
const host = (window.parent && window.parent !== window && typeof window.parent.applyFontScale === 'function') ? window.parent : null;
// เพดานตามความกว้างจอของเครื่องนี้ (main.php / main2.php: fontScaleCap) — จอแคบซูมมากจะล้นจอ
const MAX = host && typeof host.fontScaleCap === 'function' ? host.fontScaleCap() : 1.5;
const round = z => Math.round(Math.min(MAX, Math.max(MIN, z)) * 100) / 100;

function current() {
    let z = 1;
    try { z = parseFloat(localStorage.getItem(KEY)) || 1; } catch (e) {}
    return round(z);
}
const nameOf = z => z < 0.95 ? 'เล็ก' : z < 1.05 ? 'ปกติ' : z < 1.2 ? 'ใหญ่' : z < 1.35 ? 'ใหญ่มาก' : 'ใหญ่พิเศษ';

// แสดงผลบนหน้านี้ (ระหว่างเลื่อน: ตัวอย่างขยายตามทันที ทั้งโปรแกรมรอจนปล่อย — ไม่งั้นหน้ากระตุกใต้นิ้ว)
function show(z, applied) {
    const pct = Math.round(z * 100);
    const range = $('fsRange');
    range.value = pct;
    range.style.setProperty('--p', ((pct - MIN * 100) / ((MAX - MIN) * 100) * 100) + '%');
    $('fsValue').textContent = pct + '%';
    $('fsName').textContent = nameOf(z);
    // ตัวอย่าง: ขนาดเทียบกับขนาดที่ใช้อยู่ (หน้านี้ถูกขยายด้วยค่าที่ใช้อยู่แล้ว)
    const rel = z / (applied || current());
    $('fsPreview').style.zoom = rel;
    document.querySelectorAll('.fs-chip').forEach(c => c.classList.toggle('is-active', Math.abs(parseFloat(c.dataset.z) - z) < 0.001));
}
function apply(z) {
    z = round(z);
    // ใน main.php: ให้หน้าหลักขยายทุกหน้า / เปิดหน้านี้ตรง ๆ: บันทึกค่าไว้อย่างเดียว
    if (host) host.applyFontScale(z);
    else try { localStorage.setItem(KEY, String(z)); } catch (e) {}
    show(z, z);
}

$('fsRange').max = Math.round(MAX * 100);
// ป้ายตัวเลขใต้แถบเลื่อน ตามช่วงของเครื่องนี้ (80% → เพดาน)
(function () {
    const hi = Math.round(MAX * 100), vals = [80, 100].concat(hi >= 140 ? [125] : []).concat(hi > 105 ? [hi] : []);
    $('fsTicks').innerHTML = vals.map((v, i) => i === 0 ? '<span class="absolute left-0">80%</span>'
        : v === hi ? '<span class="absolute right-0">' + hi + '%</span>'
        : '<span class="absolute -translate-x-1/2" style="left:' + ((v - 80) / (hi - 80) * 100) + '%">' + v + '%</span>').join('');
})();
$('fsPresets').insertAdjacentHTML('beforeend', PRESETS.map(p => p.z > MAX + 0.001
    ? `<button type="button" disabled title="จอของเครื่องนี้แคบเกินไปสำหรับขนาดนี้" class="rounded-full border border-slate-100 bg-slate-50 px-3 py-1 text-[13px] text-slate-300 cursor-not-allowed">${p.label} ${Math.round(p.z * 100)}%</button>`
    : `<button type="button" data-z="${p.z}" class="fs-chip rounded-full border border-slate-200 bg-white hover:border-sky-300 px-3 py-1 text-[13px] text-slate-600">${p.label} ${Math.round(p.z * 100)}%</button>`).join(''));
if (MAX < 1.5) {
    $('fsPresets').insertAdjacentHTML('afterend', `<p class="mt-2 text-[12px] text-amber-700 flex items-start gap-1.5"><i data-lucide="smartphone" class="w-3.5 h-3.5 mt-0.5 flex-none"></i><span>จอของเครื่องนี้ปรับได้สูงสุด <b>${Math.round(MAX * 100)}%</b> — ใหญ่กว่านี้หน้าจะล้นจอ (แท็บเล็ต/คอมพิวเตอร์ปรับได้ถึง 150%)</span></p>`);
}
$('fsPresets').addEventListener('click', e => { const b = e.target.closest('[data-z]'); if (b) apply(parseFloat(b.dataset.z)); });
$('fsRange').addEventListener('input', e => show(e.target.value / 100));
$('fsRange').addEventListener('change', e => apply(e.target.value / 100));
$('fsMinus').addEventListener('click', () => apply(current() - STEP));
$('fsPlus').addEventListener('click', () => apply(current() + STEP));
$('fsReset').addEventListener('click', () => apply(1));
show(current());
lucide.createIcons();
</script>
</body>
</html>
