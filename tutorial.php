<?php
//tutorial.php — คู่มือการใช้งานเบื้องต้น (เมนู "คู่มือการใช้งาน" ใน main.php)
// บทเรียนตามเมนูจริง + ภาพหน้าจอจริงพร้อมหมุดตัวเลข (manual/img + ตำแหน่งหมุดใน manual/shots.json)
// แสดงเฉพาะบทของเมนูที่ผู้ใช้มีสิทธิ์ (เงื่อนไขเดียวกับเมนูใน main.php)
// เมื่อหน้าจอของระบบเปลี่ยน ให้จับภาพใหม่ทับไฟล์เดิมใน manual/img และปรับตำแหน่งหมุด (x, y, w, h เป็น % ของภาพ) ใน shots.json
@session_start();
include_once "config_ctrl/checksession.php";
include_once "config_ctrl/connect.php";

require_once __DIR__ . '/config_ctrl/user_roles.php';

// บทที่เห็น = เมนูที่ระดับของผู้ใช้มีสิทธิ์ (เหมือน main.php / main2.php) · ผู้แจ้งซ่อม (employer / เข้าด้วย QR) เห็นเฉพาะบทของผู้แจ้ง
$manualReporter = ur_is_reporter();
$manualLevel = $manualReporter ? 'employer' : (isset($_SESSION['sess_user_level_es']) ? (string)$_SESSION['sess_user_level_es'] : '');
$manualPerms = ur_perms($connect, (int)$sess_user_agency, $manualLevel);
if ($manualReporter) $manualPerms = array_values(array_intersect($manualPerms, ur_employer_perm_keys()));
$manualShots = @file_get_contents(__DIR__ . '/manual/shots.json');
$manualVer = @filemtime(__DIR__ . '/manual/shots.json');
if (!$manualVer) $manualVer = time();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>คู่มือการใช้งาน</title>
    <script src="https://cdn.tailwindcss.com/3.4.17"></script>
    <script src="https://unpkg.com/lucide@1.94.0/dist/umd/lucide.min.js"></script>
    <!-- ส่งออก PDF: วาดเนื้อหาเป็นภาพ (html2canvas) แล้วรวมเป็นไฟล์ (jsPDF) -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { --ep: #006b9f; --ep-dark: #04506f; --ep-soft: #e8f4fa; --ink: #1c2b36; --muted: #64748b; --line: #e2e8f0; }
        html, body { height: 100%; }
        body { margin: 0; font-family: "Prompt", "Noto Sans Thai", sans-serif; color: var(--ink); background: #f0f4f8; -webkit-font-smoothing: antialiased; }
        [data-lucide], .lucide { width: 1em; height: 1em; flex: none; }

        /* สารบัญ */
        .toc-item { display: flex; align-items: center; gap: .6rem; width: 100%; text-align: left; padding: .5rem .65rem; border-radius: .6rem; font-size: 13.5px; color: #334155; }
        .toc-item:hover { background: #f1f5f9; }
        .toc-item.active { background: var(--ep-soft); color: var(--ep-dark); font-weight: 600; }
        .toc-dot { width: 1.25rem; height: 1.25rem; border-radius: 999px; border: 2px solid #cbd5e1; display: flex; align-items: center; justify-content: center; flex: none; font-size: 11px; color: #fff; }
        .toc-item.done .toc-dot { background: #10b981; border-color: #10b981; }
        .toc-item.active:not(.done) .toc-dot { border-color: var(--ep); }

        /* ภาพหน้าจอ + หมุด */
        .shot { position: relative; border-radius: .9rem; overflow: hidden; border: 1px solid var(--line); background: #fff; box-shadow: 0 10px 30px -12px rgba(15, 23, 42, .25); cursor: zoom-in; }
        .shot img { display: block; width: 100%; height: auto; }
        .shot.mobile { max-width: 340px; margin: 0 auto; border-radius: 1.5rem; border-width: 6px; border-color: #1e293b; }
        .pin { position: absolute; transform: translate(-35%, -35%); width: 26px; height: 26px; border-radius: 999px; background: #f43f5e; color: #fff; font-size: 13px; font-weight: 700;
               display: flex; align-items: center; justify-content: center; box-shadow: 0 0 0 3px #fff, 0 4px 10px rgba(0,0,0,.3); cursor: pointer; transition: transform .15s; z-index: 2; }
        .pin:hover, .pin.active { transform: translate(-35%, -35%) scale(1.25); background: #e11d48; }
        .pin-box { position: absolute; border: 3px solid #f43f5e; border-radius: .5rem; background: rgba(244, 63, 94, .08); box-shadow: 0 0 0 9999px rgba(15, 23, 42, .28); pointer-events: none; opacity: 0; transition: opacity .15s; z-index: 1; }
        .pin-box.show { opacity: 1; }
        @media (max-width: 640px) { .pin { width: 20px; height: 20px; font-size: 11px; box-shadow: 0 0 0 2px #fff, 0 2px 6px rgba(0,0,0,.3); } }
        /* คอม: ซูมภาพเข้าไปที่จุดของขั้นตอนที่กด (หมุดคงขนาดเดิม) */
        .shot-in { position: relative; transform-origin: 0 0; transition: transform .4s ease; --k: 1; }
        .shot-in .pin { transform: translate(-35%, -35%) scale(calc(1 / var(--k))); }
        .shot-in .pin:hover, .shot-in .pin.active { transform: translate(-35%, -35%) scale(calc(1.25 / var(--k))); }
        .shot-in .pin-box { border-width: calc(3px / var(--k)); }
        .shot-reset { display: none; position: absolute; left: .6rem; top: .6rem; z-index: 3; align-items: center; gap: .35rem; padding: .3rem .65rem; border-radius: 999px; background: rgba(15, 23, 42, .78); color: #fff; font-size: 12px; font-weight: 500; }
        .shot.zoomed .shot-reset { display: inline-flex; }
        .shot.zoomed .shot-in .pin-box { box-shadow: 0 0 0 9999px rgba(15, 23, 42, .18); }

        /* มือถือ: การ์ดทีละขั้นตอน */
        /* มือถือ: รายการขั้นตอน + ปุ่มดูวิธีทำ */
        .mt-start { width: 100%; display: flex; align-items: center; gap: .8rem; padding: .6rem .7rem .6rem .6rem; border-radius: 1rem; background: linear-gradient(135deg, #006b9f, #0284c7); color: #fff; box-shadow: 0 10px 22px -14px rgba(2, 132, 199, .9); }
        .mt-start:active { transform: scale(.99); }
        .mt-thumb { width: 52px; height: 64px; flex: none; border-radius: .6rem; overflow: hidden; background: #e2e8f0; border: 2px solid rgba(255,255,255,.7); }
        .mt-thumb img { width: 100%; height: 100%; object-fit: cover; object-position: top; display: block; }
        .mt-play { width: 42px; height: 42px; flex: none; border-radius: 999px; background: #fff; color: #006b9f; display: flex; align-items: center; justify-content: center; }
        .mt-step { width: 100%; display: flex; align-items: flex-start; gap: .7rem; padding: .7rem .25rem; border-bottom: 1px solid #eef2f7; }
        li:last-child > .mt-step { border-bottom: 0; }
        .mt-step:active { background: #f1f5f9; }
        /* โหมดดูทีละขั้นแบบเต็มจอ */
        html.tour-on, html.tour-on body { overflow: hidden !important; }
        .tour { position: fixed; inset: 0; z-index: 2147483600; display: none; flex-direction: column; background: #0b1220; color: #fff; padding: env(safe-area-inset-top) env(safe-area-inset-right) env(safe-area-inset-bottom) env(safe-area-inset-left); user-select: none; -webkit-user-select: none; }
        .tour.open { display: flex; }
        .tour-top { flex: none; }
        .tour-bar { height: 4px; background: rgba(255,255,255,.15); }
        .tour-bar span { display: block; height: 100%; background: #38bdf8; transition: width .35s ease; }
        .tour-title { font-size: 15px; font-weight: 600; }
        .tour-count { font-size: 12px; color: #94a3b8; }
        .tour-x { width: 44px; height: 44px; flex: none; border-radius: 999px; display: flex; align-items: center; justify-content: center; background: rgba(255,255,255,.1); }
        .tour-stage { position: relative; flex: 1; min-height: 0; overflow: hidden; touch-action: none; }
        .tour-img { position: absolute; left: 0; top: 0; transform-origin: 0 0; transition: transform .45s cubic-bezier(.2,.7,.2,1); }
        .tour-img img { display: block; width: 100%; height: 100%; pointer-events: none; }
        .tour-spot { position: absolute; border-radius: 10px; border: 3px solid #fb7185; box-shadow: 0 0 0 200vmax rgba(2, 6, 23, .62); transition: left .45s cubic-bezier(.2,.7,.2,1), top .45s cubic-bezier(.2,.7,.2,1), width .45s, height .45s, opacity .2s; pointer-events: none; }
        .tour-spot::after { content: ''; position: absolute; inset: -3px; border-radius: 10px; border: 3px solid #fb7185; animation: tourPulse 1.6s ease-out infinite; }
        .tour-spot::before { content: attr(data-n); position: absolute; left: -14px; top: -14px; width: 28px; height: 28px; border-radius: 999px; background: #f43f5e; color: #fff; font-size: 14px; font-weight: 700; display: flex; align-items: center; justify-content: center; box-shadow: 0 0 0 2.5px #fff; }
        @keyframes tourPulse { 0% { opacity: .9; transform: scale(1); } 100% { opacity: 0; transform: scale(1.18); } }
        .tour-dim { position: absolute; inset: 0; background: rgba(2, 6, 23, .35); opacity: 0; transition: opacity .2s; pointer-events: none; }
        .tour.nospot .tour-spot { opacity: 0; }
        .tour.nospot .tour-dim { opacity: 1; }
        .tour.instant .tour-img, .tour.instant .tour-spot { transition: none; }
        .tour-cap { position: absolute; left: 12px; right: auto; border-radius: 16px; background: #fff; color: #334155; font-size: 16px; line-height: 1.65; box-shadow: 0 18px 40px -12px rgba(0,0,0,.6); }
        .tour-cap-in { padding: 14px 16px; }
        .tour-cap b { color: #0f172a; }
        .tour-cap a { color: #0369a1; font-weight: 600; text-decoration: underline; }
        .tour-cap .step-no { width: 28px; height: 28px; font-size: 14px; margin-top: 1px; }
        .tour-arrow { position: absolute; width: 14px; height: 14px; background: #fff; transform: rotate(45deg); }
        .tour-cap-in { position: relative; overflow-y: auto; border-radius: 16px; background: #fff; -webkit-overflow-scrolling: touch; }
        .tour-cap.below .tour-arrow { top: -6px; }
        .tour-cap.above .tour-arrow { bottom: -6px; }
        .tour-cap.right .tour-arrow { left: -6px; }
        .tour-cap.left .tour-arrow { right: -6px; }
        .tour-stage { cursor: pointer; }
        .tour-nav { justify-content: center; }
        .tour-nav .tour-next { max-width: 420px; }
        @media (min-width: 768px) { .tour-title { font-size: 17px; } .tour-cap { font-size: 16.5px; } }
        .d-tour { display: inline-flex; align-items: center; gap: .45rem; border-radius: .65rem; padding: .45rem .8rem; font-size: 13.5px; font-weight: 600; color: #fff; background: linear-gradient(135deg, #006b9f, #0284c7); box-shadow: 0 8px 18px -12px rgba(2, 132, 199, .9); }
        .d-tour:hover { filter: brightness(1.08); }
        .tour-hint { position: absolute; left: 50%; top: 14px; transform: translateX(-50%); white-space: nowrap; font-size: 12.5px; padding: 6px 12px; border-radius: 999px; background: rgba(15, 23, 42, .85); color: #e2e8f0; opacity: 0; transition: opacity .3s; pointer-events: none; }
        .tour-hint.show { opacity: 1; }
        .tour-end { position: absolute; inset: 0; display: none; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 24px; background: #0b1220; }
        .tour.ended .tour-end { display: flex; }
        .tour.ended .tour-cap, .tour.ended .tour-spot { display: none; }
        .tour-nav { flex: none; display: flex; gap: 10px; padding: 10px 12px 12px; }
        .tour-nav button { height: 52px; border-radius: 14px; display: flex; align-items: center; justify-content: center; gap: 6px; font-size: 16px; font-weight: 600; }
        .tour-nav [data-tour-go="-1"] { width: 60px; flex: none; background: rgba(255,255,255,.1); color: #fff; }
        .tour-nav [data-tour-go="-1"]:disabled { opacity: .3; }
        .tour-nav .tour-next { flex: 1; background: #0ea5e9; color: #fff; }
        .tour.ended .tour-nav .tour-next { display: none; }

        /* สารบัญบนมือถือ/แท็บเล็ต: แผ่นเลื่อนขึ้นจากด้านล่าง */
        @media (max-width: 1023px) {
            #toc { top: auto !important; bottom: 0; left: 0; right: 0; width: 100% !important; max-width: none !important; height: 82vh; height: 82dvh; border-right: 0; border-radius: 1.25rem 1.25rem 0 0; transform: translateY(105%); transition: transform .25s ease; box-shadow: 0 -12px 32px -8px rgba(15, 23, 42, .3); }
            #toc.open { transform: none; }
        }
        @media (min-width: 1024px) { #toc { transform: none; } #tocHandle { display: none; } }

        /* ขั้นตอน */
        .step { display: flex; gap: .75rem; padding: .75rem .85rem; border-radius: .8rem; border: 1px solid transparent; transition: background .15s, border-color .15s; }
        .step:hover, .step.active { background: #fff1f2; border-color: #fecdd3; }
        .step-no { width: 26px; height: 26px; border-radius: 999px; background: #f43f5e; color: #fff; font-size: 13px; font-weight: 700; display: flex; align-items: center; justify-content: center; flex: none; margin-top: 1px; }
        .step-no.plain { background: #e2e8f0; color: #475569; }
        .step b { font-weight: 600; color: #0f172a; }
        .lesson-body p { line-height: 1.75; }
        .kbd { display: inline-flex; align-items: center; gap: .25rem; padding: 0 .4rem; border-radius: .35rem; border: 1px solid #cbd5e1; background: #fff; font-size: 12.5px; font-weight: 600; color: #0f172a; white-space: nowrap; }

        /* ภาพขยาย */
        /* ภาพขยาย: ภาพด้านบน + กล่องคำอธิบายของหมุดที่เลือกด้านล่าง */
        #zoom { position: fixed; inset: 0; z-index: 50; background: rgba(15, 23, 42, .88); display: none; flex-direction: column; align-items: center; justify-content: center; gap: .75rem; padding: 1rem; }
        #zoom.open { display: flex; }
        #zoom .shot { cursor: default; width: auto; flex: none; }
        #zoom .shot img { max-height: calc(100vh - 12rem); width: auto; max-width: calc(100vw - 2rem); }
        #zoom .shot.mobile { max-width: none; }   /* กรอบมือถือกว้างตามรูป (รูปกำหนดขนาดจากความสูงจอ) — ไม่งั้นรูปที่กว้างเกิน 340px ถูกตัดขอบขวา */
        #zoom .shot.mobile img { max-height: calc(100vh - 13rem); }
        /* กล่องคำอธิบาย: สูงคงที่ (ข้อความยาวเลื่อนในกล่อง) => ภาพไม่ขยับเวลาเปลี่ยนจุด */
        #zoomCap { width: 100%; max-width: 48rem; flex: none; height: 5.75rem; }
        #zoomCapBody { height: 100%; }
        #zoomCapBody .cap-text { height: 100%; overflow-y: auto; display: flex; flex-direction: column; }
        #zoomCapBody .cap-text > div { margin: auto 0; }   /* สั้น = อยู่กลางแนวตั้ง, ยาว = เริ่มบนสุดและเลื่อนได้ */
        @media (max-width: 640px) {
            #zoomCap { height: 7.5rem; }
            #zoom .shot img, #zoom .shot.mobile img { max-height: calc(100vh - 14rem); }
        }
        #zoomCap .cap-text b { color: #0f172a; font-weight: 600; }

        /* พื้นที่เนื้อหากว้าง: ภาพซ้าย (ค้างไว้ขณะเลื่อนอ่านขั้นตอน) ขั้นตอนขวา => เห็นหมุดบนภาพตลอด */
        .wide .part-grid { display: grid; grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); gap: 1.5rem; align-items: start; }
        .wide .part-grid > .shot { position: sticky; top: 1rem; }
        .wide .part-grid > ol { margin-top: 0; }
        .fade-in { animation: fade .25s ease; }
        @keyframes fade { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }

        /* ===== ส่งออก PDF: เนื้อหาถูกวาดใน #printArea (นอกจอ กว้างคงที่ = ความกว้างหน้า A4) แล้วแปลงเป็นภาพ ===== */
        #printArea { position: absolute; left: -12000px; top: 0; width: 760px; padding-bottom: 28px; background: #fff; color: #1c2b36; font-size: 15px; }
        /* html2canvas จัดกึ่งกลางแนวตั้งด้วย flex ได้ไม่ตรง => ตัวเลขในวงกลมใช้ line-height แทน */
        #printArea .pin, #printArea .step-no { display: block !important; text-align: center; padding: 0; }
        #printArea .pin, #printArea .step-no { font-family: Arial, Helvetica, sans-serif; }   /* ตัวเลขล้วน: ฟอนต์ Prompt ทำให้ html2canvas วางตัวเลขต่ำกว่ากึ่งกลาง */
        #printArea .pin { line-height: 22px; }
        #printArea .step-no { line-height: 22px; flex: none; }
        #printArea:empty { display: none; }
        #printArea .pp-part { margin-top: 22px; }
        #printArea .pp-fig { margin: 10px 0; }
        #printArea .pp-fig .shot { box-shadow: none; cursor: default; }
        #printArea .pp-fig.pp-mobile .shot { max-width: 240px; }
        #printArea .pp-fig .pin { width: 22px; height: 22px; font-size: 12px; box-shadow: 0 0 0 2px #fff; transform: translate(-35%, -35%); }
        #printArea .pp-fig .pin-box { display: none; }
        #printArea .pp-steps .step-no { width: 22px; height: 22px; font-size: 12px; }
        #printArea details > summary { list-style: none; }
        #printArea details > summary svg { display: none; }
        #printArea .pp-ref { color: #0369a1; font-size: 13px; font-weight: 500; }
        #pdfModal { position: fixed; inset: 0; z-index: 60; background: rgba(15, 23, 42, .55); display: none; align-items: center; justify-content: center; padding: 1rem; }
        #pdfModal.open { display: flex; }        .scroll-thin::-webkit-scrollbar { width: 6px; } .scroll-thin::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 9px; }
    </style>
</head>
<body class="flex flex-col overflow-hidden">

<!-- หัวหน้า -->
<header class="flex-none bg-white border-b border-slate-200 px-4 sm:px-6 py-3 flex items-center gap-3">
    <button id="tocBtn" type="button" class="lg:hidden p-2 -ml-1 rounded-lg text-slate-600 hover:bg-slate-100" title="สารบัญ"><i data-lucide="list" class="w-5 h-5"></i></button>
    <div class="w-10 h-10 rounded-xl bg-[#006b9f] text-white flex items-center justify-center shadow flex-none"><i data-lucide="book-open-check" class="w-5 h-5"></i></div>
    <div class="min-w-0 flex-1">
        <h1 class="text-base sm:text-lg font-bold leading-tight truncate">คู่มือการใช้งาน</h1>
        <p class="text-[11px] sm:text-xs text-slate-500 truncate">เรียนรู้ทีละบท พร้อมภาพหน้าจอจริงของระบบ</p>
    </div>
    <!-- ลิงก์ติดตั้งแอป EasyPro (install.php) — คัดลอกส่งต่อให้ผู้ใช้ / ดู QR -->
    <div class="relative flex-none">
        <button type="button" id="appLinkBtn" title="คัดลอกลิงก์ติดตั้งแอปบนมือถือ" aria-expanded="false" class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-2 text-sm font-medium text-slate-700 hover:bg-violet-50 hover:border-violet-300">
            <i data-lucide="smartphone" class="w-4 h-4 text-violet-700"></i><span class="hidden md:inline">ลิงก์ติดตั้งแอป</span>
        </button>
        <div id="appLinkPop" class="hidden fixed left-3 right-3 top-[68px] sm:absolute sm:left-auto sm:right-0 sm:top-full mt-0 sm:mt-2 z-50 sm:w-[300px] rounded-2xl border border-slate-200 bg-white p-4 shadow-xl">
            <div class="flex items-center gap-2 text-sm font-bold text-slate-800"><i data-lucide="smartphone" class="w-4 h-4 text-violet-700"></i>ติดตั้งแอป EasyPro บนมือถือ</div>
            <p class="mt-1 text-xs text-slate-500">ส่งลิงก์นี้ให้ผู้ใช้เปิดบนมือถือ หน้าจะบอกวิธีติดตั้งตามรุ่นเครื่อง (Android / iPhone)</p>
            <div class="mt-3 flex gap-1.5">
                <input id="appLinkUrl" type="text" readonly class="min-w-0 flex-1 h-9 rounded-lg border border-slate-200 bg-slate-50 px-2 text-xs text-slate-700" onclick="this.select()">
                <button type="button" id="appLinkCopy" class="flex-none h-9 px-3 rounded-lg bg-[#006b9f] text-white text-xs font-semibold inline-flex items-center gap-1"><i data-lucide="copy" class="w-3.5 h-3.5"></i><span>คัดลอก</span></button>
            </div>
            <img id="appLinkQr" alt="QR ติดตั้งแอป" width="150" height="150" class="mx-auto mt-3 rounded-xl border border-slate-200 p-1.5">
            <div class="mt-2 flex justify-center gap-3 text-xs">
                <a id="appLinkQrBig" href="#" target="_blank" rel="noopener" class="text-[#006b9f] font-medium">เปิดรูป QR ขนาดใหญ่</a>
                <a id="appLinkOpen" href="install.php" target="_blank" rel="noopener" class="text-slate-500">เปิดหน้าติดตั้ง ›</a>
            </div>
        </div>
    </div>
    <button type="button" id="pdfBtn" title="ดาวน์โหลดคู่มือทั้งหมดเป็น PDF" class="flex-none inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-2 text-sm font-medium text-slate-700 hover:bg-emerald-50 hover:border-emerald-300">
        <i data-lucide="file-down" class="w-4 h-4 text-emerald-700"></i><span class="hidden md:inline">ดาวน์โหลด PDF</span>
    </button>
    <a href="#faq" id="faqBtn" title="คำถามที่พบบ่อย" class="flex-none inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-2 text-sm font-medium text-slate-700 hover:bg-sky-50 hover:border-sky-300">
        <i data-lucide="circle-help" class="w-4 h-4 text-sky-700"></i><span class="hidden md:inline">คำถามที่พบบ่อย</span>
    </a>
    <div class="hidden sm:flex items-center gap-3 flex-none">
        <div class="text-right">
            <div class="text-[11px] text-slate-500">อ่านแล้ว</div>
            <div class="text-sm font-semibold"><span id="progText">0/0</span> บท</div>
        </div>
        <div class="w-32 h-2 rounded-full bg-slate-100 overflow-hidden"><div id="progBar" class="h-full bg-emerald-500 transition-all" style="width:0"></div></div>
    </div>
</header>

<div class="flex-1 min-h-0 flex relative">
    <!-- สารบัญ -->
    <div id="tocBackdrop" class="lg:hidden fixed inset-0 z-30 bg-slate-900/40 hidden"></div>
    <aside id="toc" class="fixed lg:static inset-y-0 left-0 z-40 w-[290px] max-w-[85vw] bg-white border-r border-slate-200 flex flex-col" aria-label="สารบัญ">
        <div id="tocHandle" class="flex items-center gap-2 px-4 pt-2.5 pb-1">
            <div class="absolute left-1/2 -translate-x-1/2 top-2 w-10 h-1.5 rounded-full bg-slate-200"></div>
            <span class="mt-2 font-semibold text-slate-800 flex-1">สารบัญ</span>
            <button type="button" id="tocClose" class="mt-1 w-9 h-9 rounded-full text-slate-500 hover:bg-slate-100 flex items-center justify-center" aria-label="ปิด"><i data-lucide="x" class="w-5 h-5"></i></button>
        </div>
        <div class="p-3 border-b border-slate-100">
            <div class="relative">
                <i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
                <input id="search" type="search" placeholder="ค้นหาในคู่มือ เช่น ปิดงาน, QR, มิเตอร์" class="w-full rounded-lg border border-slate-200 bg-slate-50 pl-9 pr-3 py-2 text-sm outline-none focus:ring-2 focus:ring-sky-500 focus:bg-white">
            </div>
            <div class="sm:hidden mt-2.5 flex items-center gap-2 text-xs text-slate-500">
                อ่านแล้ว <b id="progTextM" class="text-slate-700">0/0</b>
                <div class="flex-1 h-1.5 rounded-full bg-slate-100 overflow-hidden"><div id="progBarM" class="h-full bg-emerald-500" style="width:0"></div></div>
            </div>
        </div>
        <nav id="tocList" class="flex-1 overflow-y-auto scroll-thin p-2"></nav>
    </aside>

    <!-- เนื้อหา -->
    <main id="content" class="flex-1 min-w-0 overflow-y-auto scroll-thin"></main>
</div>

<div id="zoom" role="dialog" aria-label="ภาพขยาย"></div>

<!-- ส่งออก PDF: กล่องแนะนำ + พื้นที่สำหรับพิมพ์ (แสดงเฉพาะตอนพิมพ์) -->
<div id="pdfModal" role="dialog" aria-label="ดาวน์โหลด PDF">
    <div class="w-full max-w-md rounded-2xl bg-white shadow-2xl p-5">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center flex-none"><i data-lucide="file-down" class="w-5 h-5"></i></div>
            <div class="min-w-0">
                <h2 class="font-bold text-slate-800">ดาวน์โหลดคู่มือเป็น PDF</h2>
                <p id="pdfInfo" class="text-[13px] text-slate-500">รวมทุกบทในไฟล์เดียว</p>
            </div>
        </div>
        <p class="mt-4 text-[14px] text-slate-600">ระบบจะสร้างไฟล์ PDF แล้วดาวน์โหลดลงเครื่องให้อัตโนมัติ (ใช้เวลาประมาณครึ่งนาที)</p>
        <div id="pdfProgress" class="hidden mt-4">
            <div class="flex items-center justify-between text-[13px] text-slate-600 mb-1.5"><span id="pdfStep">กำลังเตรียม...</span><span id="pdfPct">0%</span></div>
            <div class="h-2 rounded-full bg-slate-100 overflow-hidden"><div id="pdfBar" class="h-full bg-emerald-500 transition-all" style="width:0"></div></div>
        </div>
        <div class="mt-5 flex justify-end gap-2">
            <button type="button" id="pdfCancel" class="rounded-lg px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100">ยกเลิก</button>
            <button type="button" id="pdfGo" class="inline-flex items-center gap-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2 text-sm font-semibold disabled:opacity-60">
                <i data-lucide="download" class="w-4 h-4"></i><span>ดาวน์โหลด PDF</span>
            </button>
        </div>
    </div>
</div>
<div id="printArea"></div>

<script>
const PERMS = <?php echo json_encode($manualPerms); ?>;
const LEVEL = <?php echo json_encode($manualLevel); ?>;
const REPORTER = <?php echo $manualReporter ? 'true' : 'false'; ?>;   // ผู้แจ้งซ่อม (main2.php)
const SHOTS = <?php echo $manualShots ? $manualShots : '{}'; ?>;
const VER = '<?php echo $manualVer; ?>';
const DEFAULT_PW = <?php echo json_encode($manualLevel === 'super_admin' ? '4123' : '****'); ?>;   // รหัสผ่านตั้งต้น — เฉพาะ super admin
const ADMIN = ['admin', 'super_admin'];
const ROLE_LABEL = { employer: 'ผู้แจ้งซ่อม', technician: 'ช่าง', technician_lead: 'หัวหน้าช่าง', admin: 'ผู้ดูแลระบบ', super_admin: 'Super Admin' };
const SUPER = ['super_admin'];   // หมวดผู้ดูแลระบบ (ตั้งค่าข้อมูล) เห็นเฉพาะ super admin

// ============================================================
// เนื้อหาคู่มือ: module > lesson > parts (ภาพ + ขั้นตอน) + blocks เพิ่มเติม
// step.m = เลขหมุดบนภาพ (ลำดับใน manual/shots.json) ไม่มี m = ขั้นตอนที่ไม่มีหมุด
// ============================================================
const MODULES = [
{
    id: 'start', title: 'เริ่มต้นใช้งาน', icon: 'rocket',
    lessons: [
    {
        id: 'main', title: 'รู้จักหน้าจอหลัก', perm: null,
        intro: 'หน้าจอของระบบแบ่งเป็น 2 ส่วน คือ <b>เมนูด้านซ้าย</b> สำหรับเลือกงาน และ <b>พื้นที่ทำงานด้านขวา</b> ที่จะเปลี่ยนไปตามเมนูที่เลือก',
        parts: [{ shot: 'main', steps: [
            { m: 1, t: '<b>เมนูหลัก</b> — กดเพื่อเปิดหน้าการทำงาน เมนูที่เห็นจะขึ้นกับสิทธิ์ของแต่ละคน ถ้าไม่เห็นเมนูที่ต้องใช้ ให้ติดต่อผู้ดูแลระบบ (ทุกคนมีเมนู <b>การแสดงผล</b> และ <b>คู่มือการใช้งาน</b>)' },
            { m: 2, t: '<b>ย่อ / ขยายเมนู</b> — ย่อเมนูให้เหลือแต่ไอคอน เพื่อให้พื้นที่ทำงานกว้างขึ้น (บนมือถือ / แท็บเล็ตใช้แถบเมนูด้านล่างแทน ดูหัวข้อถัดไป)' },
            { m: 3, t: '<b>หน่วยงาน</b> — ชื่อหน่วยงาน/โครงการที่กำลังใช้งาน ข้อมูลทุกหน้าจะเป็นของหน่วยงานนี้' },
            { m: 4, t: '<b>ชื่อผู้ใช้</b> — ชื่อบัญชีที่เข้าสู่ระบบอยู่' },
            { m: 5, t: '<b>การแจ้งเตือน</b> — ตัวเลขสีแดงคือรายการที่ยังไม่อ่าน (เช่น งานแจ้งซ่อมใหม่ งานค้างรับเกิน SLA ข้อความจากผู้แจ้ง งาน PM ที่ถึงกำหนด) กดเพื่อดูรายการล่าสุด' },
            { m: 6, t: '<b>ออกจากระบบ</b> — กดทุกครั้งเมื่อใช้เครื่องร่วมกับผู้อื่น' },
            { m: 7, t: '<b>แชท</b> — คุยกับผู้แจ้งซ่อมของแต่ละงาน ตัวเลขข้างเมนูคือจำนวนข้อความที่ยังไม่อ่าน (ดูบท <a href="#repair_chat" class="text-sky-700 font-semibold underline">แชทกับผู้แจ้งซ่อม</a>)' }
        ] },
        { title: 'บนมือถือ / แท็บเล็ต: แถบเมนูด้านล่าง', shot: 'main_m', steps: [
            { m: 1, t: '<b>หน้าหลัก</b> — กลับหน้า Dashboard (ปุ่มของหน้าที่เปิดอยู่จะเป็นสีฟ้า)' },
            { m: 2, t: '<b>งานซ่อม</b> — เปิดหน้า <b>ข้อมูลแจ้งซ่อม</b> ดูและติดตามรายการแจ้งซ่อม' },
            { m: 3, t: '<b>แจ้งซ่อม</b> (ปุ่มกลมตรงกลาง) — ปุ่มลัดแจ้งซ่อมใหม่ กดได้ทันทีจากทุกหน้า' },
            { m: 4, t: '<b>แชท</b> — คุยกับผู้แจ้งซ่อม มีตัวเลขสีแดงเมื่อมีข้อความที่ยังไม่อ่าน' },
            { m: 5, t: '<b>เมนู</b> — เปิดแผ่นเมนูด้านล่าง (ดูหัวข้อถัดไป)' },
            { m: 6, t: '<b>หน่วยงาน</b> — ย่อเหลือไอคอน กดเพื่อดูหรือเปลี่ยนหน่วยงาน ถัดไปคือชื่อผู้ใช้' },
            { m: 7, t: '<b>การแจ้งเตือน</b> — เหมือนบนคอมพิวเตอร์' }
        ] },
        { title: 'บนมือถือ: แผ่นเมนู', shot: 'main_m_more', steps: [
            { m: 1, t: '<b>สแกน QR</b> — เปิดกล้องสแกน QR ที่ตัวเครื่องจักร เพื่อดูประวัติเครื่องหรือแจ้งซ่อม' },
            { m: 2, t: '<b>เมนูอื่นทั้งหมด</b> — ประวัติงานช่าง มิเตอร์ เครื่องจักร สต็อก วางแผน PM การแสดงผล คู่มือ ฯลฯ (ตามสิทธิ์)' },
            { m: 3, t: '<span class="kbd">ทดสอบแจ้งเตือน</span> — ส่งแจ้งเตือนทดสอบมาที่เครื่องนี้ เพื่อตรวจว่าเครื่องรับแจ้งเตือนได้ (ดูบท <a href="#app" class="text-sky-700 font-semibold underline">ติดตั้งแอปและการแจ้งเตือน</a>)' },
            { m: 4, t: '<b>เปลี่ยนรหัสผ่าน</b>' },
            { m: 6, t: '<b>อีเมลกู้รหัส</b> — อีเมลสำหรับรับรหัส OTP เมื่อลืมรหัสผ่าน (ดูบท ลืมรหัสผ่าน)' },
            { m: 5, t: '<b>ออกจากระบบ</b> — แตะพื้นที่ด้านบนหรือกด ✕ เพื่อปิดแผ่นเมนู' }
        ] }],
        tips: ['ระบบใช้งานได้ทั้งคอมพิวเตอร์ แท็บเล็ต และมือถือ หน้าจอจะปรับตามขนาดให้อัตโนมัติ', 'ติดตั้งเป็นแอปบนหน้าจอโฮมของมือถือได้ และรับแจ้งเตือนแม้ปิดแอปอยู่ — ดูบท <b>ติดตั้งแอปบนมือถือ และการแจ้งเตือน</b>', 'ปุ่มบนแถบด้านล่างขึ้นกับสิทธิ์ของแต่ละคน — ถ้าไม่มีสิทธิ์เมนูไหน ระบบจะแสดงเมนูถัดไปแทน', 'แถบด้านล่างจะซ่อนเองระหว่างพิมพ์ (คีย์บอร์ดเปิด) และกลับมาเมื่อพิมพ์เสร็จ']
    },
    {
        id: 'qr_login', title: 'เข้าสู่ระบบด้วย QR Code (สแกนด้วยมือถือ)', perm: null,
        intro: 'แจ้งซ่อมได้ทันทีโดยไม่ต้องจำชื่อผู้ใช้และรหัสผ่าน — สแกน QR Code ที่ติดไว้ตามจุดต่างๆ ด้วยกล้องมือถือ ระบบจะเข้าสู่ระบบและเปิดหน้าแจ้งซ่อมให้เลย',
        parts: [
        { title: '1. สแกน QR Code', shot: 'qr_login_card', steps: [
            { t: 'มองหาป้าย <b>ระบบแจ้งซ่อมออนไลน์</b> ที่มี QR Code ติดไว้ (ภาพตัวอย่างถูกเบลอไว้)' },
            { m: 1, t: 'เปิด <b>กล้องมือถือ</b> (หรือเครื่องสแกน QR ในแอป LINE) เล็งที่ QR Code แล้ว <b>แตะลิงก์</b> ที่ขึ้นมาบนจอ' },
            { m: 2, t: 'ระบบเข้าสู่ระบบให้ทันที <b>ไม่ต้องกรอกรหัสผ่าน</b>' }
        ] },
        { title: '2. แจ้งซ่อมได้เลย', shot: 'qr_login_phone', dev: 'both', steps: [
            { m: 2, t: 'เปิดหน้า <b>แจ้งซ่อม</b> ให้อัตโนมัติ — ใส่ชื่อของคุณเอง กรอกตามบทแจ้งซ่อม แล้วกด <span class="kbd">ยืนยันแจ้งซ่อม</span>' },
            { m: 1, t: '<b>แถบเมนูด้านล่าง</b> — การเข้าด้วย QR ใช้หน้าจอของผู้แจ้งซ่อม: <b>ติดตามงาน</b> · <b>แชท</b> กับช่าง · <b>แจ้งซ่อม</b> · <b>สแกน</b> ป้าย QR เครื่องจักร · <b>เมนู</b> (คู่มือ / การแสดงผล) (ไม่เห็นเมนูของช่าง)' }
        ] },
        { title: 'สร้าง QR Code สำหรับติดประกาศ (ผู้ดูแลระบบ)', roles: SUPER, shot: 'qr_login_admin', steps: [
            { t: 'ไปที่เมนู <b>ตั้งค่าข้อมูล → ตั้งค่าผู้ใช้งาน</b>' },
            { m: 1, t: 'คอลัมน์ <b>QR Login</b> — แต่ละบัญชีมี QR ของตัวเอง' },
            { m: 2, t: 'กดไอคอน QR ของบัญชีที่ใช้สำหรับแจ้งซ่อม จะเปิดหน้า QR ในแท็บใหม่ — สั่งพิมพ์ (Ctrl+P) แล้วติดไว้ตามจุดที่ต้องการ' }
        ] }],
        tips: ['QR หนึ่งอันผูกกับบัญชีเดียว ใครสแกนก็เข้าระบบในชื่อบัญชีนั้น — สร้าง QR จากบัญชีที่ตั้งไว้สำหรับแจ้งซ่อมเท่านั้น ห้ามใช้บัญชีผู้ดูแลระบบหรือบัญชีช่าง', 'ใส่ชื่อและเบอร์โทรของคุณในฟอร์มทุกครั้ง เพื่อให้ช่างติดต่อกลับได้ เพราะชื่อบัญชีเป็นชื่อกลาง']
    },
    {
        id: 'display_settings', title: 'ปรับขนาดตัวอักษร', perm: null, href: 'display_settings.php',
        intro: 'ตัวอักษรเล็กหรือใหญ่เกินไป ปรับได้ที่เมนู <b>การแสดงผล</b> — มีผลทันทีกับทุกหน้าในโปรแกรม ทั้งเมนูด้านซ้าย แถบด้านบน และใบงาน PM',
        parts: [{ shot: 'display_settings', steps: [
            { m: 1, t: 'เปิดเมนู <b>การแสดงผล</b> ที่แถบด้านซ้าย (ทุกคนใช้ได้ · ผู้แจ้งซ่อมบนมือถือ: ปุ่ม <b>เมนู</b> ที่แถบด้านล่าง → <b>การแสดงผล</b>)' },
            { m: 2, t: '<b>แถบเลื่อน</b> — ปรับได้ตั้งแต่ 80% ถึง 150% (ทีละ 5%) ระหว่างเลื่อนดูผลได้ที่กล่องตัวอย่าง <b>ปล่อยแล้วทั้งโปรแกรมขยายตามทันที</b> ไม่ต้องบันทึก — ปุ่ม <span class="kbd">ก-</span> <span class="kbd">ก+</span> ปรับทีละ 5% · <b>มือถือจอแคบ</b>ปรับได้สูงสุดตามความกว้างจอ (ประมาณ 110%–130%) มีข้อความสีส้มบอกค่าสูงสุดของเครื่องนั้น เพื่อไม่ให้หน้าล้นจอ' },
            { m: 3, t: '<b>ขนาดที่ใช้บ่อย</b> — กดเลือกเร็ว: เล็ก 90% / ปกติ 100% / ใหญ่ 115% / ใหญ่มาก 130% (ขนาดที่ใหญ่เกินจอของเครื่องนั้นจะเป็นสีจางกดไม่ได้)' },
            { m: 5, t: '<b>ตัวอย่าง</b> — หน้าตัวอย่าง (งาน PM) ย่อ/ขยายตามขนาดที่เลือก ดูความอ่านง่ายก่อนใช้งานจริง' },
            { m: 4, t: '<span class="kbd">กลับเป็นค่าเริ่มต้น</span> — กลับไปขนาดปกติ 100%' }
        ] }],
        tips: ['ค่าที่เลือกจำไว้ใน<b>เบราว์เซอร์ของเครื่องนั้น</b> — เปิดครั้งหน้ายังเป็นขนาดเดิม แต่ถ้าใช้เครื่องอื่นต้องเลือกใหม่', 'ขนาดใหญ่จะเห็นข้อมูลต่อหน้าจอน้อยลง ตารางบางหน้าอาจต้องเลื่อนมากขึ้น']
    },
    {
        id: 'change_password', title: 'เปลี่ยนรหัสผ่าน และอีเมลสำหรับลืมรหัสผ่าน', perm: null,
        intro: 'เปลี่ยนรหัสผ่านของตัวเอง และตั้ง<b>อีเมลสำหรับลืมรหัสผ่าน</b> ได้จาก<b>เมนูชื่อผู้ใช้</b>ที่มุมขวาบน — ควรเปลี่ยนรหัสผ่านทันทีเมื่อได้รับรหัสผ่านตั้งต้นจากผู้ดูแลระบบ และตั้งอีเมลไว้ เผื่อวันที่ลืมรหัสผ่านจะตั้งรหัสใหม่ได้เอง',
        parts: [
        { title: '1. เปิดเมนูผู้ใช้', shot: 'change_password_menu', steps: [
            { m: 1, t: 'กด<b>ชื่อผู้ใช้</b>ที่มุมขวาบน — เมนูแสดงชื่อและ Username ที่ใช้เข้าสู่ระบบ' },
            { m: 2, t: 'เลือก <b>เปลี่ยนรหัสผ่าน</b>' },
            { m: 3, t: '<b>อีเมลสำหรับลืมรหัสผ่าน</b> — ตั้ง/แก้อีเมลที่ใช้รับรหัส OTP (หัวข้อ 3)' },
            { m: 4, t: '<b>ติดตั้งแอปบนมือถือ</b> — เปิดหน้าติดตั้งแอป (มี QR ให้สแกนด้วยมือถือ)' },
            { m: 5, t: '<b>ทดสอบแจ้งเตือน</b> — ส่งแจ้งเตือนทดสอบมาที่เครื่องนี้' },
            { m: 6, t: '<b>ออกจากระบบ</b> อยู่ในเมนูนี้ด้วย (เหมือนปุ่มด้านล่างของแถบเมนูซ้าย)' }
        ] },
        { title: '2. กรอกรหัสผ่าน', shot: 'change_password_dialog', steps: [
            { m: 1, t: '<b>รหัสผ่านเดิม</b> — รหัสผ่านที่ใช้อยู่ตอนนี้ (ระบบตรวจก่อนเปลี่ยน)' },
            { m: 2, t: '<b>รหัสผ่านใหม่</b> — อย่างน้อย 4 ตัวอักษร และต้องไม่ซ้ำกับรหัสผ่านเดิม' },
            { m: 3, t: '<b>ยืนยันรหัสผ่านใหม่</b> — กรอกให้ตรงกับช่องก่อนหน้า' },
            { m: 4, t: 'กดรูป<b>ตา</b> เพื่อดูสิ่งที่พิมพ์ (กดอีกครั้งเพื่อซ่อน)' },
            { m: 6, t: 'จำรหัสเดิมไม่ได้ — ออกจากระบบ แล้วกด <b>ลืมรหัสผ่าน?</b> ที่หน้าเข้าสู่ระบบ (ดูบท ลืมรหัสผ่าน)' },
            { m: 5, t: 'กด <span class="kbd">บันทึกรหัสผ่าน</span> — ถ้ากรอกไม่ถูกต้อง ระบบจะบอกสาเหตุใต้ช่อง (เช่น รหัสผ่านเดิมไม่ถูกต้อง / รหัสผ่านใหม่ไม่ตรงกัน) · สำเร็จแล้วครั้งหน้าใช้รหัสผ่านใหม่เข้าสู่ระบบ' }
        ] },
        { title: '3. อีเมลสำหรับลืมรหัสผ่าน', shot: 'account_email', steps: [
            { m: 1, t: 'บอกว่าตั้งอีเมลไว้แล้วหรือยัง — <b>ยังไม่ได้ตั้ง</b> (กรอบสีเหลือง) ถ้าลืมรหัสผ่านจะตั้งรหัสใหม่เองไม่ได้ ต้องให้ผู้ดูแลระบบรีเซ็ตให้' },
            { m: 2, t: '<b>อีเมล</b> — อีเมลที่เปิดอ่านได้จริง ระบบส่งรหัส OTP ไปที่นี่เมื่อกด ลืมรหัสผ่าน? (ไม่เกิน 50 ตัวอักษร)' },
            { m: 3, t: '<b>รหัสผ่านปัจจุบัน</b> — ยืนยันว่าเป็นเจ้าของบัญชี (กันคนอื่นแอบเปลี่ยนอีเมลตอนลืมออกจากระบบ)' },
            { m: 4, t: 'กด <span class="kbd">บันทึกอีเมล</span> · ลบอีเมลทิ้งได้โดยเว้นช่องว่างแล้วบันทึก' }
        ] },
        { title: 'บนมือถือ', shot: 'change_password_m', steps: [
            { m: 1, t: 'แตะ<b>ชื่อผู้ใช้</b>ที่แถบด้านบน (หรือปุ่ม <b>เมนู</b> ที่แถบด้านล่าง)' },
            { m: 2, t: 'เลือก <b>เปลี่ยนรหัสผ่าน</b> แล้วกรอกรหัสผ่านเดิม รหัสผ่านใหม่ และยืนยันรหัสผ่านใหม่ จากนั้นกด <span class="kbd">บันทึกรหัสผ่าน</span>' },
            { m: 3, t: '<b>อีเมลสำหรับลืมรหัสผ่าน</b> — ตั้ง/แก้อีเมลที่ใช้รับรหัส OTP' }
        ] }],
        tips: ['<b>ลืมรหัสผ่าน</b> — กด <b>ลืมรหัสผ่าน?</b> ที่หน้าเข้าสู่ระบบ แล้วตั้งรหัสใหม่เองด้วยรหัส OTP ทางอีเมล (ดูบท ลืมรหัสผ่าน) · ถ้ายังไม่ได้ตั้งอีเมล ให้ผู้ดูแลระบบกด <b>คืนค่ารหัสผ่านตั้งต้น</b> ให้ แล้วเปลี่ยนรหัสผ่านใหม่ทันที', 'การเปลี่ยนรหัสผ่านจากเมนูนี้ไม่ทำให้ออกจากระบบ — เครื่องอื่นที่เข้าสู่ระบบค้างไว้ยังใช้งานต่อได้จนกว่าจะออกจากระบบ', 'บัญชีที่ใช้แจ้งซ่อมด้วย QR Code ไม่ต้องใช้รหัสผ่าน และตั้งอีเมลไม่ได้ (ดูบท เข้าสู่ระบบด้วย QR Code)']
    },
    {
        id: 'forgot_password', title: 'ลืมรหัสผ่าน (ตั้งรหัสใหม่เองด้วยรหัส OTP ทางอีเมล)', perm: null, reporter: true,
        intro: 'ลืมรหัสผ่านไม่ต้องรอผู้ดูแลระบบ — กด <b>ลืมรหัสผ่าน?</b> ที่หน้าเข้าสู่ระบบ กรอกอีเมลของบัญชี รับ<b>รหัส OTP 6 หลัก</b>ทางอีเมล แล้วตั้งรหัสผ่านใหม่ได้เอง · ใช้ได้กับบัญชีที่ตั้งอีเมลไว้แล้ว (สมัครสมาชิกเอง / ตั้งที่เมนูบัญชี / ผู้ดูแลระบบกรอกให้)',
        parts: [
        { title: '1. หน้าเข้าสู่ระบบ', shot: 'fp_login_m', dev: 'both', steps: [
            { m: 1, t: 'กด <b>ลืมรหัสผ่าน?</b> ใต้ช่องรหัสผ่าน' }
        ] },
        { title: '2. กรอกอีเมล', shot: 'fp_email_m', dev: 'both', steps: [
            { m: 1, t: '<b>อีเมล</b> ที่ใช้สมัครหรือตั้งไว้ในบัญชี' },
            { m: 2, t: 'กด <span class="kbd">ส่งรหัส OTP</span>' }
        ] },
        { title: '3. กรอกรหัส OTP จากอีเมล', shot: 'fp_otp_m', dev: 'both', steps: [
            { m: 1, t: 'เปิดอีเมล หัวข้อ <b>[EasyPro] รหัส OTP สำหรับตั้งรหัสผ่านใหม่ (Ref: …)</b> — ได้รับภายใน 1–2 นาที รหัสใช้ได้ 10 นาที (ไม่เห็น ให้ดูในจดหมายขยะ)' },
            { m: 2, t: '<b>รหัสอ้างอิง (Ref)</b> — ตรงกับ Ref ในอีเมล (หัวข้ออีเมลก็มี) · ขอรหัสหลายครั้ง ให้ใช้อีเมลที่ Ref ตรงกับหน้าจอ เพราะรหัสในอีเมลฉบับก่อนใช้ไม่ได้แล้ว' },
            { m: 3, t: '<b>รหัส OTP 6 หลัก</b> — กรอกครบ 6 หลักแล้วตรวจให้ทันที · ใส่ผิดได้ 5 ครั้ง' },
            { m: 4, t: '<span class="kbd">ส่งรหัสอีกครั้ง</span> — กดได้หลังนับถอยหลังครบ 60 วินาที (ได้ Ref ใหม่ รหัสเก่าใช้ไม่ได้แล้ว) · <b>‹ เปลี่ยนอีเมล</b> ถ้าพิมพ์อีเมลผิด' }
        ] },
        { title: '4. ตั้งรหัสผ่านใหม่', shot: 'fp_reset_m', dev: 'both', steps: [
            { m: 1, t: '<b>บัญชีของคุณ</b> — ชื่อผู้ใช้ ชื่อ และหน่วยงาน · อีเมลเดียวใช้กับหลายบัญชี (เช่น หลายหน่วยงาน) จะให้เลือกบัญชีที่จะตั้งรหัสใหม่' },
            { m: 2, t: '<b>รหัสผ่านใหม่</b> อย่างน้อย 4 ตัวอักษร' },
            { m: 3, t: '<b>ยืนยันรหัสผ่านใหม่</b>' },
            { m: 4, t: 'กด <span class="kbd">บันทึกรหัสผ่านใหม่</span> — ระบบเข้าสู่ระบบให้ทันที และส่งอีเมลแจ้งว่ารหัสผ่านถูกเปลี่ยน' }
        ] },
        { title: 'ตั้งอีเมลไว้ก่อน (ผู้แจ้งซ่อม)', shot: 'account_email_m', dev: 'both', steps: [
            { t: 'แตะ<b>ชื่อผู้ใช้</b>ที่แถบด้านบน → <b>อีเมลกู้รหัส</b> (บนคอม: เมนูด้านซ้าย <b>อีเมลสำหรับลืมรหัสผ่าน</b>)' },
            { m: 1, t: '<b>อีเมล</b> — สมัครสมาชิกเองจะมีอีเมลที่ยืนยันแล้วอยู่ในช่องนี้' },
            { m: 2, t: '<b>รหัสผ่านปัจจุบัน</b> — ยืนยันว่าเป็นเจ้าของบัญชี' },
            { m: 3, t: 'กด <span class="kbd">บันทึกอีเมล</span>' }
        ] }],
        tips: ['หลังตั้งรหัสใหม่ <b>ทุกเครื่องที่เข้าสู่ระบบค้างไว้ต้องเข้าสู่ระบบใหม่</b> — กันคนที่เคยใช้เครื่องอื่นเข้าบัญชีอยู่', 'ระบบไม่บอกว่าอีเมลที่กรอกมีบัญชีหรือไม่ (กันคนอื่นสุ่มหาอีเมล) — ถ้าไม่ได้รับอีเมลภายในไม่กี่นาที อีเมลนั้นอาจไม่ได้ตั้งไว้ในบัญชี ให้ติดต่อผู้ดูแลระบบ', 'ขอรหัสได้ทุก 60 วินาที ไม่เกิน 5 ครั้งต่อชั่วโมงต่ออีเมล · อย่าบอกรหัส OTP กับผู้อื่น รวมถึงเจ้าหน้าที่', 'บัญชีที่ปิดใช้งาน (เอาติ๊ก Active ออก) ตั้งรหัสใหม่ไม่ได้']
    },
    {
        id: 'dashboard', title: 'หน้าหลัก (Dashboard)', perm: null, href: 'dashboard.php',
        intro: 'สรุปภาพรวมงานแจ้งซ่อมตามช่วงเวลาและสถานที่ที่เลือก เหมาะสำหรับดูสถานการณ์อย่างรวดเร็ว',
        parts: [{ shot: 'dashboard', steps: [
            { m: 1, t: '<b>ช่วงเวลา</b> — เลือกดูเป็นรายวัน รายเดือน หรือรายปี' },
            { m: 2, t: '<b>ช่วงวันที่</b> — กำหนดวันเริ่มต้นและวันสิ้นสุดของข้อมูล · งานแจ้งซ่อมนับตาม<b>วันที่แจ้งซ่อม</b> (ไม่ใช่วันที่บันทึกเข้าระบบ) งานที่บันทึกย้อนหลังจึงไปอยู่ในวันที่แจ้งจริง' },
            { m: 3, t: '<b>สถานที่</b> — เลือกอาคาร/สาขา หรือดูทั้งหมด' },
            { m: 4, t: 'กด <span class="kbd">ค้นหา</span> เพื่อแสดงข้อมูลตามตัวเลือก' },
            { m: 5, t: '<b>แถบเตือนงานค้าง</b> (สีส้ม) — ขึ้นเมื่อมีงานที่แจ้ง<b>ก่อนช่วงวันที่ที่เลือก</b>แต่ยังไม่ปิด เช่น แจ้ง 31 ม.ค. แต่วันนี้ดูเดือน ก.พ. บอกจำนวนและวันที่ของงานที่ค้างนานที่สุด กด <span class="kbd">ดูรายการ</span> เพื่อเปิดงานค้างทั้งหมด' },
            { m: 6, t: '<b>การ์ดสรุป</b> — งานทั้งหมด สำเร็จแล้ว และยกเลิก นับตามช่วงวันที่ที่เลือก ส่วน <b>รอดำเนินการ / กำลังดำเนินการ</b> นับงานที่ยังไม่ปิด<b>ทั้งหมด</b> ไม่ว่าจะแจ้งเมื่อไหร่ — กดการ์ดเพื่อเปิดรายการ' },
            { m: 7, t: '<b>กราฟ</b> — แนวโน้มงานและงานแยกตามอาคาร กด <span class="kbd">เต็มจอ</span> เพื่อดูกราฟขนาดใหญ่' }
        ] },
        { title: 'บนมือถือ', shot: 'dashboard_m', steps: [
            { m: 1, t: '<b>ตัวกรอง</b> (ช่วงเวลา ช่วงวันที่ สถานที่) ถูกพับไว้ — กดไอคอนนี้เพื่อเปิด แล้วกด <span class="kbd">ค้นหา</span>' },
            { m: 2, t: '<b>แถบเตือนงานค้าง</b> — กด <span class="kbd">ดูรายการ</span> เพื่อเปิดงานค้างทั้งหมด' },
            { m: 3, t: '<b>การ์ดสรุป</b> เรียงลงมาทีละใบ เลื่อนลงเพื่อดูการ์ดอื่นและกราฟ' },
            { m: 4, t: '<b>ดูรายการ ›</b> — แตะการ์ดเพื่อเปิดหน้าข้อมูลแจ้งซ่อม กรองเฉพาะงานตามการ์ดนั้นให้เลย' }
        ] },
        { title: 'Energy Monitoring (กราฟมิเตอร์)', shot: 'dashboard_energy', steps: [
            { m: 1, t: '<b>มิเตอร์น้ำ / มิเตอร์ไฟ / มิเตอร์ TOU</b> — เลือกประเภทมิเตอร์ (ตามช่วงวันที่และสถานที่ที่เลือกด้านบน)' },
            { m: 2, t: '<b>กราฟปริมาณการใช้รายวัน</b> — 1 เส้นต่อ 1 มิเตอร์ คำนวณ<b>แบบเดียวกับหน้าบันทึกค่ามิเตอร์</b> (ช่อง "รวม"): เลขที่อ่านได้ลบเลขครั้งก่อนหน้า (วันที่ไม่ได้จดใช้เลขครั้งก่อนหน้า) และรวมทุกรอบที่จดในวันนั้น · รอบที่เลือก <b>หน้าปัดวนรอบ</b> หรือ <b>เปลี่ยนมิเตอร์</b> คำนวณตามที่เลือกไว้ตอนบันทึก' },
            { t: '<b>ชี้ที่กราฟ</b> — แสดงเฉพาะมิเตอร์ที่<b>มีการใช้</b>ในวันนั้น เรียงจากมากไปน้อย สูงสุด 12 รายการ (ที่เหลือสรุปเป็น "และอีก N มิเตอร์") พร้อมรวมทั้งหมด และจำนวนมิเตอร์ที่ไม่มีการใช้' },
            { t: '<b>รายชื่อมิเตอร์</b> (ขวา) — กดชื่อเพื่อซ่อน/แสดงเส้น · <span class="kbd">ทั้งหมด</span> / <span class="kbd">สลับ</span> — มิเตอร์ที่ชื่อซ้ำกันจะมีรหัสมิเตอร์ต่อท้าย เช่น (#70)' }
        ] }],
        tips: ['กดการ์ดเพื่อไปดูรายการ แล้วกด <b>ย้อนกลับ</b> — ตัวกรองช่วงเวลาและสถานที่ยังเป็นค่าเดิม ข้อมูลตรงกับตัวกรอง · กดเมนู <b>หน้าหลัก</b> เพื่อกลับไปเดือนปัจจุบัน', 'ตัวเลขทุกส่วนของงานแจ้งซ่อม (การ์ด กราฟ แยกประเภท/อาคาร และแถบเตือนงานค้าง) ใช้<b>วันที่แจ้งซ่อม</b> — ตรงกับตัวกรองวันที่แจ้งในหน้า <b>ข้อมูลแจ้งซ่อม</b> กดการ์ดแล้วจำนวนในรายการจะตรงกัน', 'ขึ้นเดือนใหม่แล้วงานเดือนก่อนที่ยังไม่ปิดจะ<b>ไม่หายไป</b> — ยังนับอยู่ในการ์ดรอดำเนินการ / กำลังดำเนินการ และแสดงในแถบเตือนสีส้มจนกว่าจะปิดงาน', 'ตัวเลขในกราฟ Energy Monitoring ตรงกับช่อง <b>รวม</b> ในหน้าบันทึกค่ามิเตอร์ ถ้าวันไหนสูงผิดปกติ ให้ตรวจว่าเลือก <b>เริ่มนับใหม่</b> ไว้โดยไม่ได้ตั้งใจหรือไม่']
    },
    {
        id: 'notifications', title: 'การแจ้งเตือน', perm: null, href: 'notifications.php',
        intro: 'ระบบแจ้งเตือนเมื่อมีเรื่องที่ต้องดำเนินการ เช่น มีการแจ้งซ่อมใหม่ งานค้างรับเกิน SLA ข้อความจากผู้แจ้ง ผู้แจ้งเตือนงานที่พักไว้ อะไหล่เข้าคลัง ปิดงานซ่อม มิเตอร์ใช้เกินเกณฑ์ อะไหล่ใกล้หมด และงาน PM ที่ถึงกำหนด — ดูได้จาก <b>ไอคอนกระดิ่ง</b> มุมขวาบนของทุกหน้า และถ้า<b>เปิดการแจ้งเตือนบนมือถือ</b>ไว้ จะเด้งขึ้นที่เครื่องแม้ปิดแอปอยู่ (ดูบท ติดตั้งแอปบนมือถือ และการแจ้งเตือน)',
        parts: [
        { title: '1. ดูการแจ้งเตือนล่าสุดจากกระดิ่ง', shot: 'notif_bell', steps: [
            { m: 1, t: '<b>ไอคอนกระดิ่ง</b> มุมขวาบน — ตัวเลขสีแดงคือจำนวนที่ยังไม่อ่าน (99+ = มากกว่า 99 รายการ) กดเพื่อเปิดรายการล่าสุด' },
            { m: 2, t: '<b>รายการแจ้งเตือน</b> — หัวข้อบอกประเภทและเลขที่ใบงาน เช่น <b>แจ้งซ่อมใหม่ · DM-6912-0012</b> · จุดสีฟ้า = ยังไม่อ่าน <b>กดที่รายการ</b> เพื่อไปหน้าที่เกี่ยวข้องทันที และระบบจะถือว่าอ่านแล้ว' },
            { m: 3, t: 'กด <b>ดูการแจ้งเตือนทั้งหมด</b> (ล่างสุดของรายการ) เพื่อเปิดหน้ารวมการแจ้งเตือน' }
        ] },
        { title: '2. หน้าการแจ้งเตือนทั้งหมด', shot: 'notifications', steps: [
            { t: 'รายการเรียงตามวัน (วันนี้ / วันที่ก่อนหน้า) เลื่อนลงเพื่อโหลดรายการเก่าเพิ่ม' },
            { t: 'กด <span class="kbd">อ่านทั้งหมด</span> เพื่อทำเครื่องหมายว่าอ่านแล้วทุกรายการ ตัวเลขบนกระดิ่งจะหายไป' }
        ] }],
        table: { title: 'กดการแจ้งเตือนแล้วไปที่ไหน', rows: [
            ['แจ้งซ่อมใหม่ / ปิดงานซ่อม', 'เมนู <b>ข้อมูลแจ้งซ่อม</b>'],
            ['⏰ ค้างรับงานเกิน SLA N งาน', 'เมนู <b>ข้อมูลแจ้งซ่อม</b> — เตือนครั้งแรกเมื่อเกินเวลาตอบรับ แล้วเตือนซ้ำทุกรอบเวลา SLA (อย่างน้อย 15 นาที) จนกว่าจะมีคนรับงาน หรือครบ 24 ชั่วโมง · ส่งถึงช่างที่ได้รับมอบหมาย (ถ้ายังไม่มี ส่งถึงทุกคนในหน่วยงาน)'],
            ['💬 ข้อความจากผู้แจ้ง', 'หน้า <b>แชท</b> ของงานนั้น'],
            ['🔔 ผู้แจ้งเตือนงานที่พักไว้', 'เมนู <b>ข้อมูลแจ้งซ่อม</b> — ผู้แจ้งกด "เตือนช่าง" (วันละ 1 ครั้งต่องาน)'],
            ['⏸ พักงาน / 📦 อะไหล่เข้าคลังแล้ว', 'เมนู <b>ข้อมูลแจ้งซ่อม</b> — ดูบท พักงาน / ติดตามงาน'],
            ['แจ้งเตือน PM (วันนี้ / ล่วงหน้า)', 'เมนู <b>วางแผน PM</b> — สร้างวันละครั้งหลัง 7 โมงเช้า: งานที่ต้องทำวันนี้ (รวม 1 รายการต่อหน่วยงาน) และงานที่จะถึงกำหนดล่วงหน้า · เด้งที่มือถือของผู้ที่มีสิทธิ์แผน PM'],
            ['มิเตอร์ใช้เกินเกณฑ์', 'เมนู <b>ข้อมูลมิเตอร์</b>'],
            ['อะไหล่ใกล้หมด', 'เมนู <b>จัดการสต็อก</b>']
        ] }
    },
    {
        id: 'app', title: 'ติดตั้งแอปบนมือถือ และการแจ้งเตือน', perm: null, reporter: true, href: 'install.php',
        intro: 'ติดตั้ง EasyPro เป็น<b>แอปบนหน้าจอโฮม</b>ของมือถือได้ฟรี ไม่ต้องผ่าน App Store / Play Store — เปิดเต็มจอเหมือนแอป อัปเดตเองอัตโนมัติ และ<b>รับแจ้งเตือน</b>งานใหม่และข้อความแชท แม้ปิดหรือปัดแอปทิ้งไปแล้ว',
        parts: [
        { title: 'เปิดหน้าติดตั้งจากคอมพิวเตอร์', shot: 'install_d', steps: [
            { t: 'เปิดจากเมนูชื่อผู้ใช้ มุมขวาบน → <b>ติดตั้งแอปบนมือถือ</b>' },
            { m: 1, t: '<b>สแกน QR</b> ด้วยกล้องมือถือ เพื่อเปิดหน้าติดตั้งบนมือถือ' },
            { m: 2, t: '<span class="kbd">คัดลอกลิงก์ติดตั้ง</span> — ส่งต่อทาง LINE / อีเมล ให้ผู้ใช้คนอื่น' },
            { m: 3, t: '<span class="kbd">บันทึกรูป QR</span> — เก็บรูป QR ไว้พิมพ์หรือส่งต่อ' },
            { m: 4, t: '<b>ใช้งานผ่านเว็บต่อ</b> — กลับเข้าระบบโดยไม่ติดตั้ง' }
        ] },
        { title: 'ติดตั้งบนมือถือ (iPhone / iPad)', shot: 'install_m', dev: 'both', steps: [
            { t: 'เปิดหน้าติดตั้งบนมือถือ (สแกน QR หรือเปิดลิงก์) — <b>iPhone ต้องเปิดด้วย Safari</b>' },
            { m: 1, t: 'กดปุ่ม <b>แชร์</b> ที่แถบด้านล่างของ Safari (iPad: มุมขวาบน)' },
            { m: 2, t: 'เลื่อนลงแล้วเลือก <b>เพิ่มไปยังหน้าจอโฮม</b>' },
            { m: 3, t: 'กด <b>เพิ่ม</b> แล้วเปิดแอปจากไอคอน EasyPro บนหน้าจอโฮม' },
            { m: 4, t: 'การแจ้งเตือนบน iPhone ต้องใช้ <b>iOS 16.4 ขึ้นไป</b> และต้องเปิดจากไอคอนบนหน้าจอโฮม (เปิดใน Safari ตรง ๆ จะไม่ได้รับแจ้งเตือน)' },
            { m: 5, t: '<b>ใช้งานผ่านเว็บต่อ</b> — ข้ามการติดตั้ง' },
            { t: '<b>Android</b> — หน้าเดียวกันจะมีปุ่ม <span class="kbd">ติดตั้งแอป</span> ให้กดได้ทันที (หรือเมนู ⋮ ของ Chrome → ติดตั้งแอป / เพิ่มลงในหน้าจอหลัก)' }
        ] },
        { title: 'เปิดการแจ้งเตือน', shot: 'push_m', dev: 'both', steps: [
            { m: 1, t: 'เข้าระบบบนมือถือแล้วจะมีแถบ <b>เปิดการแจ้งเตือน</b> ขึ้นด้านล่าง (ในแอปที่ติดตั้งแล้วจะถามเป็นหน้าต่างกลางจอ)' },
            { m: 3, t: 'กด <span class="kbd">เปิด</span> แล้วเลือก <b>อนุญาต</b> ในหน้าต่างของเครื่อง' },
            { m: 2, t: '<b>ไว้ทีหลัง</b> — ซ่อนแถบไว้ก่อน แล้วระบบจะถามใหม่ภายหลัง' },
            { t: 'ตรวจว่าเครื่องรับได้ — กด <span class="kbd">ทดสอบแจ้งเตือน</span> ในเมนูชื่อผู้ใช้ (คอม) หรือปุ่ม <b>เมนู</b> / แตะชื่อผู้ใช้ (มือถือ) ควรมีแจ้งเตือนเด้งขึ้นภายในไม่กี่วินาที' }
        ] },
        { title: 'แอปอัปเดตตัวเอง', shot: 'app_update_m', dev: 'both', steps: [
            { m: 1, t: 'เมื่อระบบมีเวอร์ชันใหม่ จะขึ้นแถบ <b>มีเวอร์ชันใหม่ของแอป</b> — ไม่ต้องลบหรือติดตั้งแอปใหม่' },
            { m: 3, t: '<span class="kbd">อัปเดต</span> — โหลดหน้าใหม่เป็นเวอร์ชันล่าสุดทันที (บันทึกงานที่ทำค้างไว้ก่อนกด)' },
            { m: 2, t: '<b>ไว้ทีหลัง</b> — ทำงานต่อได้ก่อน แล้วแถบจะขึ้นอีกครั้งภายหลัง' },
            { t: 'พับแอปไว้นานแล้วกลับเข้ามา (มือถือ / แอปที่ติดตั้ง) — แถบจะ<b>นับถอยหลัง 5 วินาทีแล้วอัปเดตให้เอง</b> · ถ้ากำลังพิมพ์ค้างอยู่ หรือกด <b>ไว้ทีหลัง</b> ระหว่างนับ ระบบจะหยุดไม่อัปเดตเอง' },
            { t: 'อัปเดตเสร็จจะขึ้นข้อความ <b>✅ อัปเดตเป็นเวอร์ชันล่าสุดแล้ว</b> สั้น ๆ — ระบบตรวจเวอร์ชันใหม่เองเป็นระยะ และทุกครั้งที่สลับกลับมาที่แอป' }
        ] }],
        tips: ['แจ้งเตือนจะเด้งขึ้นที่เครื่องแม้<b>ปิดหรือปัดแอปทิ้ง</b>ไปแล้ว — แตะแจ้งเตือนเพื่อเปิดหน้าที่เกี่ยวข้องทันที', 'ใช้หลายเครื่องได้ — เปิดการแจ้งเตือนในแต่ละเครื่องที่ต้องการรับ', 'เคยกด <b>ไม่อนุญาต</b> ไว้ ต้องเปิดเองที่ การตั้งค่าเครื่อง / เบราว์เซอร์ → การแจ้งเตือน → EasyPro', 'โหมดประหยัดแบตเตอรี่หรือโหมดโฟกัส/ห้ามรบกวน อาจทำให้แจ้งเตือนมาช้าหรือไม่เด้ง', 'คัดลอกลิงก์ติดตั้งแอปเพื่อส่งต่อให้ผู้ใช้คนอื่นได้จากปุ่ม <b>ลิงก์ติดตั้งแอป</b> ที่ด้านบนของหน้าคู่มือนี้']
    },
    ]
},
{
    id: 'repair', title: 'งานแจ้งซ่อม', icon: 'wrench',
    lessons: [
    {
        id: 'repair', title: 'แจ้งซ่อม', perm: 'repair_request', href: 'maintenance_request.php',
        intro: 'กรอกแบบฟอร์มแจ้งซ่อมเมื่อพบปัญหา ยิ่งระบุตำแหน่งและแนบรูปชัดเจน ช่างก็แก้ไขได้เร็วขึ้น ช่องที่มีเครื่องหมาย <b class="text-rose-500">*</b> ต้องกรอก',
        parts: [{ shot: 'repair', steps: [
            { m: 1, t: '<b>วัน/เวลาที่แจ้ง</b> — ระบบใส่วันเวลาปัจจุบันให้อัตโนมัติ' },
            { m: 2, t: '<b>ชื่อผู้แจ้ง</b> — ชื่อ ฝ่าย หรือสำนักงาน เพื่อให้ช่างติดต่อกลับได้' },
            { m: 3, t: '<b>เบอร์โทรศัพท์</b> — ถ้าไม่มีเบอร์ ให้ติ๊ก <b>ไม่มีเบอร์โทร</b>' },
            { m: 4, t: '<b>ตำแหน่งที่แจ้งซ่อม</b> — กดแล้วเลือก อาคาร/สาขา → ชั้น → ห้อง' },
            { m: 5, t: '<b>ค้นหาเครื่อง/ทรัพย์สิน</b> — ถ้าเป็นปัญหาของเครื่องจักร พิมพ์รหัส ชื่อ ห้อง หรืออาคาร หรือกด <span class="kbd">Browse</span> เพื่อเลือกจากรายการ (กด <span class="kbd">Filter</span> เพื่อกรองก่อนค้นหา)' },
            { m: 6, t: '<b>ความเร่งด่วน</b> — ต่ำ / ปานกลาง / สูง / เร่งด่วนมาก' },
            { m: 7, t: '<b>ปัญหาที่พบ</b> — อธิบายสิ่งที่เห็น เช่น "แอร์เปิดไม่ติด มีน้ำหยด"' },
            { m: 8, t: '<b>รูปภาพ</b> — แนบได้สูงสุด 5 รูป (JPG / PNG / WEBP) กด ADD PHOTO หรือลากรูปมาวาง' },
            { m: 9, t: '<b>วิดีโอ</b> — แนบได้ 1 คลิป ไม่เกิน 30 วินาที ถ้าคลิปยาวกว่านั้น ระบบจะเปิดหน้า<b>ตัดวิดีโอ</b>แบบเต็มจอ ลากที่จับสองข้างเพื่อเลือกช่วง แล้วกด <span class="kbd">ตัดและใช้วิดีโอนี้</span>' },
            { m: 10, t: 'ตรวจข้อมูลแล้วกด <span class="kbd">ยืนยันแจ้งซ่อม</span>' }
        ] }],
        tips: ['ถ่ายรูปให้เห็นทั้งจุดที่เสียและป้าย/รหัสเครื่อง จะช่วยให้ช่างเตรียมอุปกรณ์ได้ถูก', 'กด <b>ล้างข้อมูล</b> หากต้องการเริ่มกรอกใหม่']
    },
    {
        id: 'qr', title: 'แจ้งซ่อมด้วย QR Code ที่ตัวเครื่อง', perm: 'repair_request',
        intro: 'เครื่องจักรที่ติด QR Code ของระบบ สามารถสแกนด้วยกล้องมือถือเพื่อดูข้อมูลเครื่องและแจ้งซ่อมได้ทันที โดยไม่ต้องค้นหาเครื่องเอง',
        parts: [{ shot: 'qr', steps: [
            { t: 'เปิดกล้องมือถือ แล้วสแกน QR Code ที่ติดอยู่บนเครื่อง จะเปิดหน้า <b>ประวัติเครื่องจักร</b> (รหัส ชื่อ ยี่ห้อ/รุ่น ซีเรียลนัมเบอร์ สถานที่ติดตั้ง วันรับประกันถึง ผู้จำหน่าย)' },
            { m: 2, t: '<b>ประวัติการแจ้งซ่อม</b> — ดูก่อนว่ามีคนแจ้งปัญหานี้ไปแล้วหรือยัง' },
            { m: 1, t: 'กด <span class="kbd">แจ้งซ่อมเครื่องจักรนี้</span> ระบบจะเปิดฟอร์มแจ้งซ่อมพร้อมเลือกเครื่องและสถานที่ให้อัตโนมัติ' }
        ] }]
    },
    {
        id: 'repair_list', title: 'ติดตามรายการแจ้งซ่อม', perm: 'repair_data', href: 'maintenance_info.php',
        intro: 'ดูรายการแจ้งซ่อมทั้งหมด สถานะของแต่ละงาน และจัดการใบงาน',
        parts: [{ shot: 'repair_list', steps: [
            { m: 1, t: '<b>ค้นหา</b> — พิมพ์ชื่อผู้แจ้ง อาการ อาคาร สถานะ หรือรหัสครุภัณฑ์' },
            { m: 2, t: '<b>รูป/วิดีโอ</b> — กดเพื่อดูไฟล์ที่แนบมาแบบเต็มจอ ตัวเลขที่มุมคือจำนวนไฟล์ ไอคอน ▶ คือมีวิดีโอ (วิธีดูรูปอยู่ในเคล็ดลับด้านล่าง)' },
            { m: 3, t: '<b>สถานะ</b> — แถบสีบอกความคืบหน้าของงาน (ดูความหมายด้านล่าง)' },
            { m: 4, t: '<b>แก้ไขใบงาน</b> — เปิดรายละเอียดด้านขวา สำหรับรับงาน/ปิดงาน (ดูบทถัดไป)' },
            { m: 5, t: '<b>แชท</b> — เปิดกล่องแชทกับผู้แจ้งของงานนั้นที่มุมขวาล่าง (ไม่เปิดใบงานซ้อน) · <b>ตัวเลขสีแดงบนปุ่ม</b> = ข้อความใหม่จากผู้แจ้งที่ยังไม่อ่านของงานนั้น · ต้องการดูรายละเอียดงานกดปุ่ม <b>เปิดใบงาน</b> ที่หัวกล่อง (ดูบท แชทกับผู้แจ้งซ่อม)' },
            { m: 6, t: '<b>เมนู ⋯</b> — พิมพ์ใบงาน / ตรวจสอบ·ส่งแบบประเมิน / ยกเลิกใบงาน (ดูหัวข้อถัดไป) · จุดสีเขียวที่ปุ่ม = ประเมินแล้ว' },
            { m: 7, t: '<b>เปลี่ยนหน้า</b> และเลือกจำนวนแถวต่อหน้า' },
            { m: 8, t: '<span class="kbd">พิมพ์รายงาน</span> — เปิดรายงานสรุปผลและรายละเอียดงาน (ดูหัวข้อถัดไป)' },
            { m: 9, t: '<span class="kbd">ส่งออก Excel</span> — ดาวน์โหลดรายการเป็นไฟล์ Excel พร้อมรูปแจ้งซ่อมและรูปปิดงาน' },
            { t: '<b>ช่างผู้ดำเนินงาน</b> — แสดงชื่อและนามสกุล ถ้ามีช่างหลายคนจะแสดงครบทุกคน' }
        ] },
        { title: 'เมนู ⋯ ของแต่ละงาน', shot: 'repair_list_more', steps: [
            { m: 1, t: 'กดปุ่ม <b>⋯</b> ท้ายแถวของงาน' },
            { m: 2, t: '<b>พิมพ์ใบงาน</b> — ใบงานซ่อม (Service Report)' },
            { m: 3, t: '<b>ตรวจสอบ / ส่งแบบประเมิน</b> — ส่งแบบประเมินความพึงพอใจทางอีเมล หรือดูผล (ดูบท ส่งแบบประเมินความพึงพอใจ)' },
            { m: 4, t: '<b>ยกเลิกใบงาน</b> — มีเฉพาะงานที่ยังไม่ปิด ระบบจะถามยืนยันก่อน' }
        ] },
        { title: 'บนมือถือ', shot: 'repair_list_m', steps: [
            { m: 1, t: '<b>ค้นหา</b> ชื่อผู้แจ้ง <b>ชื่อช่าง</b> (ผู้รับผิดชอบ / ผู้รับงาน / ผู้ปิดงาน) อาการ อาคาร สถานะ หรือครุภัณฑ์' },
            { m: 2, t: '<b>ชิปกรองสถานะ</b> — ทั้งหมด / งานค้าง / รอดำเนินการ / กำลังดำเนินการ ...' },
            { m: 3, t: 'รายการแสดงเป็น<b>การ์ด</b> — แตะการ์ดเพื่อเปิดใบงาน การ์ดบอกสถานะ ความเร่งด่วน สถานที่ ผู้แจ้ง (กดเบอร์โทรเพื่อโทรออก) และเครื่อง' },
            { m: 4, t: '<span class="kbd">เปิดใบงาน</span> — รับงาน/ปิดงาน (บทถัดไป)' },
            { m: 5, t: '<b>แชท</b> — เปิดแชทกับผู้แจ้งของงานนั้นแบบเต็มจอ (ตัวเลขสีแดง = ข้อความใหม่ที่ยังไม่อ่าน) · ปุ่ม <b>เปิดใบงาน</b> ที่หัวแชทเพื่อดูรายละเอียดงาน' },
            { m: 8, t: '<b>⋯</b> — พิมพ์ใบงาน / ตรวจสอบ·ส่งแบบประเมิน / ยกเลิกใบงาน' },
            { m: 6, t: 'ไอคอนเครื่องพิมพ์ด้านบน — <b>พิมพ์รายงาน</b>' },
            { m: 7, t: 'ไอคอนสีเขียวด้านบน — <b>ส่งออก Excel</b>' }
        ] },
        { title: 'พิมพ์รายงาน: หน้าสรุปผล', shot: 'repair_report', steps: [
            { t: 'ก่อนกดปุ่มพิมพ์รายงาน ให้<b>กรองข้อมูลในตาราง</b>ก่อน เช่น ช่วงวันที่ อาคาร หรือสถานะ รายงานจะใช้ตัวกรอง คำค้น และการเรียงเดียวกับตาราง ถ้าไม่กรองจะได้ทุกงาน' },
            { m: 1, t: '<b>รูปแบบ</b> — <b>ตาราง</b> (ค่าเริ่มต้น) งานละ 1 แถว ไล่ดูหลายงานได้เร็ว หรือ <b>กล่อง</b> งานละ 1 กล่อง เหมาะกับการดูรูปขนาดใหญ่' },
            { m: 2, t: '<b>แนวกระดาษ</b> — แนวนอน (ค่าเริ่มต้น) หรือแนวตั้ง รูปแบบตารางแนะนำให้ใช้แนวนอน' },
            { m: 3, t: '<b>รูปประกอบ</b> — เล็ก / กลาง / ใหญ่ / ไม่แสดงรูป ยิ่งรูปใหญ่ จำนวนหน้ายิ่งมาก' },
            { m: 4, t: '<span class="kbd">พิมพ์รายงาน</span> — กดได้เมื่อรูปโหลดครบ แล้วเลือกเครื่องพิมพ์ หรือบันทึกเป็น PDF ในหน้าต่างพิมพ์' },
            { m: 5, t: '<b>หัวรายงาน</b> — หน่วยงาน ช่วงวันที่แจ้ง และวันเวลาที่ออกรายงาน' },
            { m: 6, t: '<b>ตัวเลขหลัก</b> — งานทั้งหมด เสร็จสิ้น ยังไม่เสร็จ ยกเลิก เวลาเฉลี่ยตั้งแต่แจ้งถึงซ่อมเสร็จ (รวมช่วงพักงาน) และค่าอะไหล่รวม' },
            { m: 7, t: '<b>ตารางสรุป</b> — แยกตามสถานะ ความเร่งด่วน ชนิดบริการ ประเภทงาน อาคาร และช่าง กลุ่มที่เกิน 8 รายการจะรวมเป็น "อื่น ๆ" งานที่มีช่างหลายคนนับให้ทุกคน' }
        ] },
        { title: 'พิมพ์รายงาน: ตารางรายละเอียด', shot: 'repair_report_table', steps: [
            { t: 'รายละเอียดเริ่มจากหน้า 2 หัวตารางขึ้นซ้ำทุกหน้า' },
            { m: 1, t: '<b>เลขที่ / เวลา</b> — เลขที่งาน สถานะ ความเร่งด่วน และวันเวลาแจ้ง เริ่มซ่อม ซ่อมเสร็จ' },
            { m: 2, t: '<b>สถานที่ / ผู้แจ้ง</b> — สถานที่ ประเภทงาน ผู้แจ้งและเบอร์โทร อุปกรณ์' },
            { m: 3, t: '<b>ปัญหา / การแก้ไข</b> — รวมถึงอะไหล่ที่ใช้ และเหตุผลที่พักงาน (ถ้ามี)' },
            { m: 4, t: '<b>ผู้ดำเนินงาน</b> — ช่าง เวลาตั้งแต่แจ้งถึงซ่อมเสร็จ และค่าอะไหล่' },
            { m: 5, t: '<b>รูปก่อนซ่อม / รูปหลังซ่อม</b> — อยู่ข้างกันเพื่อเทียบได้ง่าย รูปคงสัดส่วนเดิม ถ้ารูปโหลดไม่ได้จะขึ้นข้อความแทน' }
        ] }],
        table: { title: 'ความหมายของสถานะ', rows: [
            ['<span class="inline-block w-2.5 h-2.5 rounded-full bg-amber-500 mr-1.5"></span>รอดำเนินการ', 'แจ้งเข้ามาแล้ว ยังไม่มีช่างรับงาน'],
            ['<span class="inline-block w-2.5 h-2.5 rounded-full bg-sky-500 mr-1.5"></span>กำลังดำเนินการ', 'ช่างรับงานแล้ว กำลังแก้ไข'],
            ['<span class="inline-block w-2.5 h-2.5 rounded-full bg-emerald-500 mr-1.5"></span>เสร็จสิ้น', 'ช่างปิดงานแล้ว'],
            ['<span class="inline-block w-2.5 h-2.5 rounded-full bg-emerald-500 mr-1.5"></span>ประเมินแล้ว', 'ผู้แจ้งประเมินความพึงพอใจแล้ว'],
            ['<span class="inline-block w-2.5 h-2.5 rounded-full bg-rose-500 mr-1.5"></span>ยกเลิก', 'ใบงานถูกยกเลิก']
        ] },
        tips: ['กดปุ่มกรอง ▾ บนหัวคอลัมน์ เพื่อกรองเฉพาะอาคาร ชั้น หรือสถานะที่ต้องการ', 'บนมือถือ เลือกชิป <b>งานค้าง</b> ด้านบนรายการ เพื่อดูเฉพาะงานที่รอดำเนินการและกำลังดำเนินการ', '<b>ดูรูปแบบเต็มจอ</b> — เลื่อนรูป: ปัดซ้าย/ขวา ลากด้วยเมาส์ ปุ่ม ‹ › หรือปุ่มลูกศรบนคีย์บอร์ด | ซูม: ถ่างสองนิ้ว แตะสองครั้ง ดับเบิลคลิก หรือหมุนล้อเมาส์ | ปิด: ปุ่ม ✕ หรือ Esc', '<span class="kbd">ส่งออก Excel</span> ใช้ตัวกรองเดียวกับตาราง รูปในไฟล์กว้างเต็มคอลัมน์ คงสัดส่วนเดิม งานละไม่เกินฝั่งละ 5 รูป ถ้ารูปสูงกว่าปกติ แถวจะสูงตามอัตโนมัติ']
    },
    {
        id: 'repair_job', title: 'รับงานและปิดงานซ่อม (สำหรับช่าง)', perm: 'repair_data', href: 'maintenance_info.php',
        intro: 'ในหน้า <b>ข้อมูลแจ้งซ่อม</b> กดปุ่ม <b>แก้ไขใบงาน</b> ของงานที่ต้องการ จะเปิดหน้ารายละเอียดด้านขวา ฝั่งซ้ายคือข้อมูลที่แจ้ง ฝั่งขวาคือส่วนที่ช่างบันทึก',
        parts: [{ shot: 'repair_job', steps: [
            { m: 1, t: '<b>เลขที่เอกสาร</b> ของใบงานที่กำลังเปิด' },
            { m: 2, t: '<b>สถานที่และทรัพย์สิน</b> — ตรวจสอบตำแหน่งและเครื่อง ถ้าไม่ถูกต้อง แก้ได้ที่ <b>แก้ไขตำแหน่ง</b> หรือค้นหาเครื่องในช่อง <b>ทรัพย์สิน/เครื่องจักร</b>' },
            { m: 3, t: '<b>ขั้นที่ 1 รับงาน / จ่ายงาน</b> — ใส่วันที่และเวลาเข้าทำ แล้วเลือกช่างผู้รับผิดชอบ' },
            { m: 4, t: '<b>ขั้นที่ 2 พักงาน / ติดตามงาน</b> — ใช้เมื่องานยังทำต่อไม่ได้ เช่น รออะไหล่ ส่งต่อผู้รับเหมา รอเข้าพื้นที่ (ดูบท <b>พักงาน / ติดตามงาน</b>)' },
            { m: 5, t: '<b>ขั้นที่ 3 ปิดงาน / รายงานผล</b> — ใส่วันเวลาที่เสร็จ ชนิดบริการ ประเภทงาน บันทึกผลการดำเนินงาน แนบรูปปิดงาน (สูงสุด 5 รูป) และเพิ่มอะไหล่/วัสดุที่ใช้จากสต็อก' },
            { m: 6, t: 'กด <span class="kbd">บันทึกข้อมูล (Save)</span> ทุกครั้งหลังกรอก' },
            { m: 7, t: '<span class="kbd">แชท</span> — คุยกับผู้แจ้งของงานนี้โดยไม่ต้องปิดใบงาน ตัวเลขสีแดงบนปุ่ม = ข้อความใหม่ที่ยังไม่อ่าน (ดูบท <b>แชทกับผู้แจ้งซ่อม</b>)' }
        ] },
        { title: 'บนมือถือ — รับงาน / ปิดงาน', shot: 'repair_job_m', steps: [
            { t: 'บนมือถือ ใบงานเป็นคอลัมน์เดียว — กด <span class="kbd">เปิดใบงาน</span> บนการ์ดของงานในหน้า <b>ข้อมูลแจ้งซ่อม</b>' },
            { m: 1, t: '<b>รายละเอียด / รับงาน / ปิดงาน</b> — แตะเพื่อกระโดดไปส่วนนั้นทันที ไม่ต้องเลื่อนหา' },
            { m: 2, t: '<b>ขั้นที่ 1 รับงาน / จ่ายงาน</b> — วันที่และเวลาเข้าทำ แล้วเลือกช่างผู้รับผิดชอบ (เลือกได้หลายคน)' },
            { m: 3, t: '<b>ขั้นที่ 2 พักงาน</b> — กดเมื่องานยังทำต่อไม่ได้ · ถัดลงไปคือ <b>ขั้นที่ 3 ปิดงาน / รายงานผล</b> — วันเวลาที่เสร็จ ชนิดของการบริการ และประเภทงาน' },
            { m: 4, t: '<span class="kbd">บันทึกข้อมูล (Save)</span> ติดอยู่ด้านล่างจอตลอด — กดทุกครั้งหลังกรอก' },
            { m: 5, t: 'ปุ่ม <b>แชท</b> (ไอคอนกล่องข้อความ) — เปิดแชทกับผู้แจ้งแบบเต็มจอ ตัวเลขสีแดง = ข้อความใหม่' }
        ] },
        { title: 'บนมือถือ — รายงานผลและอะไหล่', shot: 'repair_job_m2', steps: [
            { m: 1, t: '<b>บันทึกผลการดำเนินงาน</b> — สิ่งที่ทำ เช่น เปลี่ยนอะไหล่ แก้ไขแล้วทดสอบใช้งานได้ปกติ' },
            { m: 2, t: '<b>รูปปิดงาน</b> — แตะ <b>ADD PHOTO</b> เพื่อถ่ายรูปด้วยกล้องมือถือ แนบได้สูงสุด 5 รูป' },
            { m: 3, t: '<span class="kbd">⊕ เพิ่มรายการ</span> — อะไหล่/วัสดุที่ใช้ เลือกจากสต็อกและใส่จำนวน (ตัดสต็อกเมื่อบันทึก)' },
            { m: 4, t: 'กด <span class="kbd">บันทึกข้อมูล (Save)</span> — กรอกครบทั้งขั้นที่ 3 งานจะเปลี่ยนเป็น <b>เสร็จสิ้น</b>' }
        ] }],
        tips: ['รับงานก่อนแล้วกดบันทึกได้เลย จากนั้นกลับมากรอกส่วนปิดงานเมื่อซ่อมเสร็จ', 'ถ่ายรูปหลังซ่อมเสร็จจากมุมเดียวกับรูปที่แจ้ง เพื่อให้เปรียบเทียบผลได้ง่าย', 'งานที่รออะไหล่หรือรอผู้รับเหมา ให้ใช้ <b>พักงาน</b> แทนการพิมพ์ไว้ในบันทึกผล — ทุกคนเห็นเหตุผลในรายการ และได้รับแจ้งเมื่ออะไหล่เข้าคลัง']
    },
    {
        id: 'repair_hold', title: 'พักงาน / ติดตามงาน (รออะไหล่ ส่งต่อผู้รับเหมา)', perm: 'repair_data', href: 'maintenance_info.php',
        intro: 'งานที่รับแล้วแต่ยังทำต่อไม่ได้ เช่น ไม่มีอะไหล่ ต้องส่งต่อผู้รับเหมา หรือเข้าพื้นที่ไม่ได้ ให้กด <b>พักงาน</b> ในขั้นที่ 2 ของรายละเอียดงานซ่อม — ทุกคนเห็นว่างานรออะไรอยู่ ถึงวันไหน และระบบแจ้งเตือนเมื่ออะไหล่เข้าคลัง · <b>พักงาน / กลับมาดำเนินการ บันทึกทันที</b> ไม่ต้องกดบันทึกข้อมูล',
        parts: [
        { title: '1. พักงาน (ตัวอย่าง: รออะไหล่)', shot: 'repair_hold_form', steps: [
            { t: 'เปิดรายละเอียดงานซ่อมที่<b>รับงานแล้ว</b> แล้วกด <span class="kbd">พักงาน</span> ในขั้นที่ 2 (งานที่ยังไม่รับงานต้องบันทึกการรับงานก่อน)' },
            { m: 1, t: '<b>เลือกเหตุผล</b> — รออะไหล่ / ส่งต่อผู้รับเหมา/ซัพ / รอเข้าพื้นที่/รอผู้แจ้ง / อื่นๆ — ช่องที่ต้องกรอกเปลี่ยนตามเหตุผล' },
            { m: 2, t: '<b>ค้นหาอะไหล่</b> ด้วยชื่อ รหัส หรือรุ่น — ค้นจาก<b>ทุกคลัง</b> ไม่ต้องรู้ว่าอยู่คลังไหน (กด Enter = เลือกผลแรก)' },
            { m: 3, t: '<b>ผลค้นหา</b> — แยกตามคลัง บอกจำนวนที่ <span class="text-emerald-600 font-semibold">ใช้ได้</span> / ไม่มีของ / จองแล้ว · คลังที่มีของอยู่บนสุด · กดเพื่อเพิ่ม (เพิ่มได้หลายรายการ)' },
            { m: 4, t: '<b>รายการที่เลือก</b> — ใส่จำนวน กด ✕ เพื่อเอาออก · ถ้าคลังมีของพอจะขึ้น <span class="text-emerald-600 font-semibold">มีของพอ เบิกได้เลย</span> (ระบบจองให้ทันที)' },
            { m: 5, t: '<b>คาดว่าจะกลับมาทำ</b> — บังคับเมื่อรออะไหล่ / ส่งต่อผู้รับเหมา · เลยวันนี้แล้วยังพักอยู่ จะขึ้นป้าย <span class="text-rose-600 font-semibold">เลยกำหนด</span>' },
            { m: 6, t: '<span class="kbd">ยืนยันพักงาน</span> — บันทึกทันที แจ้งเตือนในกระดิ่ง และ<b>แจ้งเตือนผู้แจ้ง</b>ว่างานพักไว้ด้วยเหตุผลอะไร คาดว่ากลับมาทำวันไหน (ถ้าไม่ระบุวัน ผู้แจ้งจะเห็นว่าช่างจะแจ้งอีกครั้งเมื่อกลับมาดำเนินการ)' },
            { t: '<b>ส่งต่อผู้รับเหมา/ซัพ</b>: บริษัท (บังคับ) ผู้ติดต่อ เลขที่ใบเสนอราคา/PO และค่าใช้จ่ายโดยประมาณ · <b>รอเข้าพื้นที่/รอผู้แจ้ง</b>: ผู้ที่ต้องประสาน และวันนัด · <b>อื่นๆ</b>: ต้องระบุเหตุผล' }
        ] },
        { title: '2. งานที่กำลังพัก และกลับมาดำเนินการ', shot: 'repair_hold_active', steps: [
            { m: 1, t: '<b>กำลังพักงาน</b> — เหตุผล พักมานานเท่าไร และ <b>อะไหล่เข้า x/y</b> (ครบแล้วขึ้น <span class="text-emerald-600 font-semibold">✓ อะไหล่ครบแล้ว</span>)' },
            { m: 2, t: '<b>รายละเอียด</b> — อะไหล่แต่ละรายการพร้อมคลังและสถานะ <b>รอของ</b> / <span class="text-emerald-600 font-semibold">✓ เข้าคลังแล้ว</span>, PR/PO, วันที่คาดว่ากลับมาทำ, หมายเหตุ และผู้ที่พักงาน' },
            { t: 'เมื่อ<b>รับสินค้าเข้าคลัง</b> (หรือปรับยอดเพิ่ม) ในหน้าจัดการสต็อก ระบบจองของให้งานที่<b>พักรอนานที่สุดก่อน</b> และแจ้งเตือน "อะไหล่เข้าคลังแล้ว" — ของยังไม่พอสำหรับงานไหน งานนั้นรอต่อ' },
            { m: 3, t: '<span class="kbd">กลับมาดำเนินการ</span> — อะไหล่ที่เข้าแล้วจะถูก<b>เพิ่มลงในส่วนปิดงาน</b>ให้อัตโนมัติ แล้วกด <b>บันทึกข้อมูล</b> เพื่อเบิก/ตัดสต๊อก (ที่ยังไม่เข้าจะแจ้งให้ทราบ) · ผู้แจ้งได้รับแจ้งเตือน <b>กลับมาดำเนินการแล้ว</b>' },
            { t: '<b>ประวัติการพักงาน</b> — ท้ายขั้นที่ 2 แสดงทุกครั้งที่เคยพัก (พักได้หลายรอบ) · ปิดงานจากสถานะพักงานได้เลย เช่น ผู้รับเหมาซ่อมเสร็จแล้ว' }
        ] },
        { title: '3. ดูงานที่พักอยู่ในรายการ', shot: 'repair_hold_list', steps: [
            { m: 1, t: '<b>พักงานไม่ใช่สถานะใหม่</b> — งานที่พักยังมีสถานะ <b>กำลังดำเนินการ</b> (กรองคอลัมน์สถานะด้วย กำลังดำเนินการ ตามปกติ)' },
            { m: 2, t: 'งานที่พักมีแท็กสีส้ม <b>⏸ พักงาน · เหตุผล</b> ใต้สถานะ พร้อมพักมากี่วัน / อะไหล่เข้าแล้ว / วันที่กลับมาทำ (<span class="text-rose-600 font-semibold">แดง = เลยกำหนด</span>)' },
            { t: '<span class="kbd">ส่งออก Excel</span> มีคอลัมน์ <b>พักงาน</b> (เหตุผล และวันที่กลับมาทำ) — ใช้ตัวกรองที่หัวคอลัมน์ใน Excel เพื่อดูเฉพาะงานที่พักอยู่' }
        ] },
        { title: 'บนมือถือ', shot: 'repair_hold_m', steps: [
            { m: 1, t: 'ชิป <b>กำลังดำเนินการ</b> — งานที่พักอยู่รวมอยู่ในนี้' },
            { m: 2, t: 'การ์ดงานที่พักมีแท็ก <b>⏸ พักงาน · เหตุผล</b> ใต้ปัญหาที่พบ — แตะ <span class="kbd">เปิดใบงาน</span> แล้วไปที่ <b>รับงาน / ปิดงาน</b> เพื่อดูรายละเอียดหรือกลับมาดำเนินการ' }
        ] }],
        tips: ['งานที่พักยังนับเป็น <b>กำลังดำเนินการ</b> ในรายงานและหน้าหลัก — พักงานคือป้ายบอกว่างานรออะไรอยู่', 'แจ้งเตือนถึงผู้แจ้งบอกเฉพาะ<b>เหตุผล วันที่พัก และวันที่คาดว่ากลับมาทำ</b> — ข้อมูลภายใน (ผู้รับเหมา ผู้ติดต่อ เลขที่ PO ค่าใช้จ่าย หมายเหตุ) ไม่ส่งถึงผู้แจ้ง · ผู้แจ้งต้องเปิดการแจ้งเตือนไว้ในเครื่อง', 'ยกเลิกใบงาน ปิดงาน หรือล้างข้อมูลรับงาน รอบพักงานที่ค้างอยู่จะจบให้อัตโนมัติ และปล่อยอะไหล่ที่จองไว้', 'อะไหล่ที่จองให้งานที่พักอยู่ จะแสดงเป็น <b>จองแล้ว</b> ตอนค้นหา และไม่นับเป็นจำนวนที่ใช้ได้ของงานอื่น', 'ช่วงพักงานแสดงเป็นแถบฟ้าอ่อนลายทางใน <b>ประวัติงานช่าง</b> (ไทม์ไลน์) และเวลาทำงานของช่างจะหักช่วงพักออกให้อัตโนมัติ']
    },
    {
        id: 'repair_eval', title: 'ส่งแบบประเมินความพึงพอใจ', perm: 'repair_data', href: 'maintenance_info.php',
        intro: 'หลังปิดงาน ส่งแบบประเมินทางอีเมลให้ผู้เกี่ยวข้องประเมินงานซ่อม — ในหน้าข้อมูลแจ้งซ่อม กดปุ่ม <b>⋯</b> ท้ายแถวของงาน แล้วเลือก <b>ตรวจสอบ / ส่งแบบประเมิน</b>',
        parts: [{ shot: 'repair_eval', steps: [
            { m: 1, t: '<b>ข้อมูลใบงาน</b> และสถานะการประเมิน — ส่งได้เมื่อใบงานมีสถานะ <b>เสร็จสิ้น</b> แล้วเท่านั้น' },
            { t: '<b>ตัวเลขสรุป</b> — ผู้รับทั้งหมด / ส่งแล้ว / เปิดลิงก์แล้ว / ส่งไม่สำเร็จ' },
            { m: 2, t: '<b>รายชื่อผู้รับอีเมล</b> — เลือกผู้รับ หรือ <b>เลือกทั้งหมด</b> แต่ละคนแสดงสถานะ ยังไม่ส่ง / ส่งแล้ว / เปิดลิงก์แล้ว' },
            { m: 3, t: '<b>Mail Logs</b> — ประวัติการส่งล่าสุด' },
            { m: 4, t: 'กด <span class="kbd">ส่งให้ผู้ที่เลือก</span> — หรือ <b>เลือกที่ยังไม่ส่ง/ล้มเหลว</b> เพื่อส่งซ้ำ และ <b>ตรวจสอบสถานะ</b> เพื่ออัปเดตผล' }
        ] }],
        tips: ['ปุ่ม ⋯ มี<b>จุดสีเขียว</b>เมื่อได้รับผลประเมินแล้ว — เลือก ตรวจสอบ / ส่งแบบประเมิน เพื่อดูผลหรือส่งรอบใหม่', 'ผู้แจ้งซ่อมที่มีบัญชี ประเมินเองได้ในหน้า <b>ติดตามงาน</b> (ดาว 1–5 พร้อมความคิดเห็น) — ไม่ต้องรออีเมล', '<b>ผู้แจ้งยังไม่ประเมิน?</b> กด ⋯ → <b>ขอให้ผู้แจ้งประเมิน</b> — ผู้แจ้งได้แจ้งเตือนและข้อความในแชทพร้อมปุ่มให้คะแนน (ทวงได้วันละ 1 ครั้ง สูงสุด 3 ครั้งต่องาน)', '<b>ทวงทีเดียวทุกงาน</b> — เลือกตัวกรอง <b>รอประเมิน</b> (คอม: สถานะ → รอผู้แจ้งประเมิน) แล้วกด <span class="kbd">ขอให้ประเมินทั้งหมด</span> ระบบสรุปให้ดูก่อนว่าส่งได้กี่งาน ข้ามกี่งาน (ทวงวันนี้แล้ว / ครบ 3 ครั้ง / ช่างทวงได้เฉพาะงานของตัวเอง) · ผู้แจ้งที่มีหลายงานได้<b>แจ้งเตือนเดียว</b> แตะแล้วเปิดรายการงานที่เสร็จแล้ว']
    },
    {
        id: 'repair_chat', title: 'แชทกับผู้แจ้งซ่อม', perm: 'repair_chat', href: 'chat.php',
        intro: 'คุยกับผู้แจ้งซ่อมของแต่ละงานได้ในระบบ — สอบถามอาการ นัดเวลาเข้าพื้นที่ แจ้งความคืบหน้า โดยไม่ต้องโทร ข้อความใหม่จากผู้แจ้งจะขึ้นในกระดิ่ง (💬 ข้อความจากผู้แจ้ง) และเด้งที่มือถือถ้าเปิดการแจ้งเตือนไว้',
        parts: [
        { title: '1. รายการแชท', shot: 'chat', steps: [
            { m: 1, t: 'เมนู <b>แชท</b> — ตัวเลขข้างเมนูคือจำนวนข้อความที่ยังไม่อ่าน' },
            { m: 2, t: '<b>ค้นหา</b> เลขที่งาน ชื่อผู้แจ้ง ปัญหา หรือข้อความ' },
            { m: 3, t: '<b>ทั้งหมด</b> / <b>ยังไม่อ่าน</b> / <b>ยังคุยได้</b> — ยังคุยได้ = งานที่ยังไม่ปิด หรือปิดไม่เกิน 3 วัน' },
            { m: 4, t: 'แต่ละแชทแสดงเลขที่งาน ผู้แจ้ง ข้อความล่าสุด สถานะงาน และเวลา — กดเพื่อเปิดแชท' }
        ] },
        { title: '2. คุยกับผู้แจ้ง', shot: 'chat_detail', steps: [
            { m: 1, t: '<b>‹</b> กลับไปรายการแชท' },
            { m: 2, t: '<b>เลขที่งาน</b> สถานะ ผู้แจ้ง และปัญหาที่แจ้ง' },
            { m: 3, t: '<span class="kbd">เปิดใบงาน</span> — ไปที่ใบงานนี้ในหน้าข้อมูลแจ้งซ่อม เพื่อรับงาน/ปิดงาน' },
            { m: 4, t: '<b>ข้อความ</b> — ข้อความของฝั่งช่างอยู่ด้านขวา ของผู้แจ้งอยู่ด้านซ้าย มีวันที่คั่นแต่ละวัน' },
            { m: 5, t: '<b>พิมพ์ข้อความ</b> แล้วกดส่ง — ผู้แจ้งได้รับแจ้งเตือนทันที' }
        ] },
        { title: 'แชทจากรายการงาน', shot: 'chat_dock_list', steps: [
            { t: 'หน้า <b>ข้อมูลแจ้งซ่อม</b> — กดปุ่มแชท (ไอคอนกล่องข้อความ) ในคอลัมน์จัดการของงานนั้น' },
            { m: 1, t: '<b>กล่องแชท</b> ลอยที่มุมขวาล่าง (แบบ Messenger) — หัวกล่องบอกเลขที่งานและชื่อผู้แจ้ง · กดแชทของงานอื่นจะเพิ่มเป็นแท็บ (ดูหัวข้อถัดไป)' },
            { m: 2, t: 'ปุ่ม <b>เปิดใบงาน</b> (ไอคอนแผงด้านขวา) — เปิดรายละเอียดงาน โดยกล่องแชทยังอยู่ คุยไปพร้อมกับรับงาน/ปิดงานได้' },
            { m: 3, t: '<b>ข้อความ</b> — ผู้แจ้งอยู่ด้านซ้าย ฝั่งช่างอยู่ด้านขวา มีวันที่คั่นแต่ละวัน' },
            { m: 4, t: '<b>พิมพ์ข้อความถึงผู้แจ้ง</b> แล้วกดส่ง — ผู้แจ้งได้รับแจ้งเตือนทันที' },
            { m: 5, t: '<b>แชททั้งหมด</b> — ไปหน้าเมนูแชท (รายการแชททุกงาน) เหมาะเมื่อต้องไล่ตอบหลายงานติดกัน' }
        ] },
        { title: 'คุยหลายงานพร้อมกัน (แท็บ)', shot: 'chat_dock_tabs', steps: [
            { t: 'กดแชทของงานอื่นขณะกล่องแชทเปิดอยู่ — งานใหม่จะเพิ่มเป็น<b>แท็บ</b> ไม่แทนที่งานเดิม · เปิดได้ไม่จำกัด แท็บเกินความกว้างกล่องจะมีปุ่ม <b>‹ ›</b> ให้เลื่อนดู (หรือหมุนล้อเมาส์บนแถบแท็บ / ปัดนิ้ว)' },
            { m: 1, t: '<b>แท็บของงานอื่น</b> — กดเพื่อสลับไปคุยงานนั้น · ตัวเลขสีแดง = ข้อความใหม่จากผู้แจ้งที่ยังไม่ได้อ่าน (อัปเดตทุก 10 วินาที)' },
            { m: 2, t: '<b>แท็บที่กำลังดูอยู่</b> (สีฟ้า) — หัวกล่องแสดงเลขที่งานและผู้แจ้งของแท็บนี้' },
            { t: 'เปิด<b>รายละเอียดใบงาน</b>ดูอยู่ด้วย — กดสลับแท็บแชทแล้ว<b>ใบงานเปลี่ยนตาม</b>แท็บที่เลือก · ถ้าแก้ข้อมูลในใบงานไว้แต่ยังไม่บันทึก ระบบจะถามก่อน (เลือก <b>อยู่ใบงานเดิม</b> = ข้อมูลที่กรอกไว้ไม่หาย แชทยังสลับไปงานใหม่ กดปุ่มเปิดใบงานในกล่องแชทเมื่อพร้อม)' },
            { m: 3, t: '<b>×</b> บนแท็บ — ปิดแชทของงานนั้น (เหลือแท็บอื่นจะสลับไป · แท็บสุดท้าย = ปิดกล่อง) · ✕ ที่หัวกล่อง = ปิดแชททุกแท็บ' },
            { m: 4, t: '<b>แชททั้งหมด</b> — ไปหน้าเมนูแชท เปิดที่งานที่ดูอยู่' }
        ] },
        { title: 'แชทจากใบงาน: ปุ่มแชท', shot: 'chat_panel_btn', steps: [
            { t: 'เปิดรายละเอียดงานซ่อม (ปุ่ม <b>แก้ไขใบงาน</b> ในหน้าข้อมูลแจ้งซ่อม)' },
            { m: 1, t: 'กดปุ่ม <span class="kbd">แชท</span> มุมขวาบนของใบงานเพื่อเปิด/ปิดกล่องแชท — ตัวเลขสีแดงบนปุ่มคือข้อความจากผู้แจ้งที่ยังไม่อ่าน' }
        ] },
        { title: 'แชทจากใบงาน: กล่องแชท', shot: 'chat_panel', steps: [
            { m: 1, t: '<b>กล่องแชท</b> ลอยเหนือใบงานที่มุมขวาล่าง — ยังเลื่อนดูและกรอกใบงานด้านหลังได้ขณะคุย' },
            { m: 2, t: '<b>ขยาย</b> — กล่องสูงเต็มจอ อ่านข้อความยาวได้ง่ายขึ้น (กดอีกครั้งเพื่อกลับขนาดเดิม)' },
            { m: 3, t: '<b>ย่อ</b> — เหลือแค่แถบหัวกล่อง เมื่อกล่องบังส่วนที่ต้องกรอก' },
            { m: 4, t: '<b>✕</b> ปิดกล่องแชท (ทุกแท็บ) — ใบงานยังเปิดอยู่ · กด Esc ขณะพิมพ์ = ปิดเฉพาะแชทงานที่ดูอยู่' },
            { m: 5, t: '<b>ข้อความ</b> — ผู้แจ้งอยู่ด้านซ้าย ฝั่งช่างอยู่ด้านขวา' },
            { m: 6, t: '<b>พิมพ์ข้อความถึงผู้แจ้ง</b> แล้วกดส่ง' }
        ] },
        { title: 'แชทค้างไว้ระหว่างไปหน้าอื่น', shot: 'chat_dock_min', steps: [
            { t: 'เปิดแชทไว้แล้วไปเมนูอื่น (เช่น <b>จัดการสต็อก</b> เพื่อดูว่ามีอะไหล่ไหม) — กล่องแชท<b>ย่อเหลือแถบเล็กใต้กรอบหน้าจอ</b>ให้เอง ไม่บังตารางหรือปุ่มของหน้านั้น · แท็บที่เปิดไว้ยังอยู่ครบ (กด F5 ก็ยังอยู่)' },
            { m: 1, t: '<b>แถบแชทที่ย่อไว้</b> — มีตัวเลขสีแดงเมื่อผู้แจ้งส่งข้อความใหม่ (รวมทุกแท็บ · ระหว่างย่อ ข้อความยังไม่นับว่าอ่านแล้ว) · กดที่แถบเพื่อเปิดกล่องแชทคุยต่อได้จากทุกหน้า' },
            { m: 2, t: 'กด <b>^</b> เพื่อเปิดกล่องแชทกลับมา (กด <b>–</b> ที่กล่องเพื่อย่ออีกครั้ง)' },
            { m: 3, t: '<b>✕</b> ปิดกล่องแชท (ทุกแท็บ)' },
            { m: 4, t: '<b>เปิดใบงาน</b> — ไปหน้าข้อมูลแจ้งซ่อมแล้วเปิดใบงานของแชทนี้ให้เลย' },
            { t: 'หน้า <b>แชท</b> จะไม่แสดงกล่องแชท (มีช่องคุยของหน้าเองอยู่แล้ว · กลับไปหน้าอื่นแถบจะกลับมา) · หน้าต่างยืนยันเด้งขึ้นมา กล่องแชทจะหลบให้ชั่วคราว · เปิดใบงานอยู่ กล่องแชทอยู่เหนือปุ่ม <b>บันทึก</b> ไม่บังปุ่ม' }
        ] },
        { title: 'บนมือถือ: รายการแชท', shot: 'chat_m', steps: [
            { m: 1, t: 'ปุ่ม <b>แชท</b> ที่แถบด้านล่าง — มีตัวเลขสีแดงเมื่อมีข้อความใหม่' },
            { m: 2, t: '<b>ค้นหา</b> เลขที่งาน ชื่อผู้แจ้ง ปัญหา หรือข้อความ' },
            { m: 3, t: '<b>ทั้งหมด</b> / <b>ยังไม่อ่าน</b> / <b>ยังคุยได้</b>' },
            { m: 4, t: 'แตะแชทเพื่อเปิด' }
        ] },
        { title: 'บนมือถือ: คุยกับผู้แจ้ง', shot: 'chat_m2', steps: [
            { m: 1, t: '<b>‹</b> กลับไปรายการแชท' },
            { m: 2, t: '<b>เลขที่งาน</b> และผู้แจ้ง' },
            { m: 3, t: '<b>เปิดใบงาน</b> — ไปที่ใบงานนี้เพื่อรับงาน/ปิดงาน' },
            { m: 4, t: '<b>ข้อความ</b> — ฝั่งช่างอยู่ขวา ผู้แจ้งอยู่ซ้าย' },
            { m: 5, t: '<b>พิมพ์ข้อความ</b> แล้วกดส่ง' }
        ] },
        { title: 'บนมือถือ: แชทจากรายการงาน / ใบงาน', shot: 'chat_dock_m', steps: [
            { t: 'แตะปุ่มแชทบนการ์ดงานในหน้าข้อมูลแจ้งซ่อม หรือปุ่มแชทที่หัวใบงาน — แชทเปิดเต็มจอ' },
            { m: 1, t: '<b>‹</b> กลับไปหน้าที่เปิดมา (ปัดกลับหรือปุ่มย้อนกลับของมือถือก็ได้) · แชทที่เปิดไว้ยังจำเป็นแท็บ (ไปหน้าอื่นก็ยังจำ) — แตะแชทงานอื่นแล้วจะเห็นแท็บด้านบนให้สลับงาน' },
            { m: 2, t: '<b>เลขที่งาน</b> และผู้แจ้ง' },
            { m: 3, t: 'ปุ่ม <b>เปิดใบงาน</b> (ไอคอนมุมขวาบน) — ปิดแชทแล้วเปิดรายละเอียดงาน (มีเมื่อเปิดแชทจากรายการ)' },
            { m: 4, t: '<b>ข้อความ</b> — ฝั่งช่างอยู่ขวา ผู้แจ้งอยู่ซ้าย' },
            { m: 5, t: '<b>พิมพ์ข้อความ</b> แล้วกดส่ง' }
        ] }],
        tips: ['คุยได้ตลอดจนถึง <b>3 วันหลังปิดงาน</b> (หรือยกเลิก) — หลังจากนั้นยังเปิดอ่านย้อนหลังได้ แต่ส่งข้อความไม่ได้', 'แตะแจ้งเตือน 💬 ข้อความจากผู้แจ้ง เพื่อเปิดแชทของงานนั้นทันที', '<b>ช่างผู้รับผิดชอบงาน</b>: ตัวเลขยังไม่อ่านนับแยกรายคน — รวมข้อความจากผู้แจ้งและจากช่างคนอื่นในงาน ช่างแต่ละคนต้องเปิดอ่านเอง · ผู้ที่ไม่ได้เป็นผู้รับผิดชอบ (เช่น Admin) นับเฉพาะข้อความจากผู้แจ้ง และเมื่อทีมมีคนเปิดอ่านแล้วถือว่าอ่านแล้ว', 'งานที่มีช่างหลายคน: เมื่อช่างคนหนึ่ง<b>ตอบผู้แจ้งแล้ว</b> ช่างคนอื่นได้รับแจ้งเตือนแบบเงียบ (ไม่มีเสียง) แทนแจ้งเตือนเดิม และในกระดิ่งขึ้น <b>✓ ตอบแล้วโดย (ชื่อ)</b> — ไม่ต้องตอบซ้ำ', 'ช่างที่ถูก<b>เพิ่มเข้างานทีหลัง</b> เห็นข้อความเก่าทั้งหมด (ข้อความที่ยังไม่เคยเปิดขึ้นเป็นยังไม่อ่าน)', 'ใต้ข้อความล่าสุดที่ฝั่งเราส่ง: <b>🕓 กำลังส่ง</b> → <b>✓ ส่งแล้ว</b> → <b>✓✓ อ่านแล้ว N</b> (N = จำนวนคนที่เปิดอ่านแล้ว · ชี้หรือแตะเพื่อดูชื่อ)', 'ส่งไม่สำเร็จ (เน็ตหลุด / ระบบไม่รับ) ข้อความจะค้างไว้พร้อม <b>⚠ ส่งไม่สำเร็จ · ส่งอีกครั้ง · ลบ</b> — ถ้าเน็ตหลุด เมื่อกลับมาออนไลน์จะส่งให้เอง และไม่เกิดข้อความซ้ำแม้กดส่งอีกครั้ง', 'เมนูแชทเปิด/ปิดได้ต่อหน่วยงานและต่อระดับผู้ใช้ ที่หน้าตั้งค่าหน่วยงาน (Super Admin)']
    },
    {
        id: 'work_history', title: 'ประวัติงานช่าง', perm: 'work_history', href: 'work_history.php',
        intro: 'ติดตามงานของช่างแต่ละคนในรูปแบบปฏิทิน บอร์ดสถานะ และไทม์ไลน์ พร้อมตัวเลขสรุปประสิทธิภาพ — บนจอคอมทุกแท็บจะ <b>พอดีกับความสูงจอ</b> (เลื่อนดูเฉพาะภายในกล่อง ไม่ต้องเลื่อนทั้งหน้า)',
        parts: [{ shot: 'work_history', steps: [
            { m: 1, t: '<b>แท็บมุมมอง</b> — ปฏิทินงาน / บอร์ดสถานะงาน / ไทม์ไลน์ (รายวัน) / ไทม์ไลน์ (ทีม) ทุกแท็บใช้ตัวกรองชุดเดียวกัน' },
            { m: 2, t: 'ปุ่ม <span class="kbd">‹</span> <span class="kbd">›</span> — เลื่อนไปช่วงก่อนหน้า/ถัดไป (วัน / เดือน / ปี ตามที่เลือก) ชื่อช่วงที่กำลังดูแสดงอยู่ข้างปุ่ม' },
            { m: 3, t: 'กด <span class="kbd">วันนี้</span> เพื่อกลับมาช่วงปัจจุบัน' },
            { m: 4, t: '<b>ช่วงเวลา</b> — รายวัน / รายเดือน / รายปี' },
            { m: 5, t: '<b>ค้นหา</b> — เลขที่งานหรือชื่องาน' },
            { m: 6, t: '<b>ช่าง</b> — เลือกดูเฉพาะช่างคนใดคนหนึ่ง (พิมพ์ค้นหาชื่อได้) หรือ <b>ยังไม่มอบหมายช่าง</b>' },
            { m: 7, t: '<b>วันเริ่มต้น – สิ้นสุด</b> — กำหนดช่วงเองได้ กด <span class="kbd">ล้าง</span> เพื่อรีเซ็ตตัวกรองทั้งหมด' },
            { m: 8, t: '<b>ชิปสถานะ</b> — แสดงจำนวนงานแต่ละสถานะ กดชิปเพื่อกรองเฉพาะสถานะนั้น (กด <b>ทั้งหมด</b> เพื่อดูทุกสถานะ)' },
            { m: 9, t: '<b>ตัวเลขสรุป</b> — งานทั้งหมด / เสร็จสิ้น / ตรงเวลา / ชม.ทำงาน / คะแนนเฉลี่ย · <b>ชม.ทำงาน</b> นับเฉพาะเวลาทำงานจริง <b>หักช่วงพักงาน</b>แล้ว (บรรทัดล่างบอกชั่วโมงที่หักและจำนวนงานที่กำลังพัก)' },
            { m: 10, t: '<b>ปฏิทิน</b> — วันนี้มีกรอบสีฟ้า เสาร์-อาทิตย์ตัวเลขสีแดง แต่ละวันแสดงชื่องาน (จำนวนบรรทัดปรับตามขนาดจอ) ที่เหลือกด <b>+ อีก N งาน</b> หรือกดที่ช่องวันเพื่อดูรายการทั้งหมด' },
            { m: 11, t: '<b>ประสิทธิภาพ</b> (สัดส่วนตามสถานะ — คำอธิบายสีด้านขวาบอกจำนวนและ % ของแต่ละสถานะ) และ <b>จำนวนงานรายช่าง</b> (แท่งแนวนอน เรียงจากมากไปน้อย) — กด <i>ขยาย</i> ที่มุมกราฟเพื่อดูเต็มจอ' }
        ] },
        { title: 'ค้นหาชื่อช่าง', shot: 'wh_tech', steps: [
            { m: 1, t: 'กดช่อง <b>ช่างทั้งหมด</b>' },
            { m: 2, t: 'พิมพ์ชื่อช่างบางส่วน รายการจะกรองทันที' },
            { m: 3, t: 'กดชื่อที่ต้องการ (หรือกด <span class="kbd">Enter</span> เลือกรายการแรก) — ทุกแท็บจะแสดงเฉพาะงานของช่างคนนั้น' }
        ] },
        { title: 'บนมือถือ', shot: 'work_history_m', steps: [
            { m: 1, t: '<b>แท็บมุมมอง</b> — ปัดแถบไปทางซ้ายเพื่อดูไทม์ไลน์' },
            { m: 2, t: 'เลื่อนช่วงด้วย <span class="kbd">‹</span> <span class="kbd">›</span> หรือกด <span class="kbd">วันนี้</span>' },
            { m: 3, t: 'เลือกช่วง รายวัน / รายเดือน / รายปี' },
            { m: 4, t: 'กดปุ่ม <b>ตัวกรอง</b> (ไอคอนแถบเลื่อน) เพื่อเปิด/ปิดตัวกรองเพิ่มเติม (มีจุดสีส้มเมื่อมีตัวกรองค้างอยู่)' },
            { m: 5, t: 'ค้นหา / เลือกช่าง / วันเริ่มต้น-สิ้นสุด / ล้าง' },
            { m: 6, t: '<b>ชิปสถานะ</b> — ปัดซ้าย-ขวา กดเพื่อกรองตามสถานะ' }
        ] },
        { title: 'ปฏิทินบนมือถือ', shot: 'wh_cal_m', steps: [
            { m: 1, t: '<b>แท็บมุมมอง</b> — ปฏิทินงาน / บอร์ดสถานะงาน / ไทม์ไลน์ (ปัดแถบแท็บไปทางซ้ายเพื่อดูแท็บที่เหลือ) · ตัวเลขสรุปอยู่เหนือปฏิทิน ปัดซ้าย-ขวาเพื่อดูการ์ดทั้งหมด' },
            { m: 2, t: 'วันที่มีงานจะมี <b>จุดสี</b> ตามสถานะ (เกิน 4 งานแสดง +N) — แตะที่ช่องวันเพื่อดูรายการงานของวันนั้น' }
        ] },
        { title: 'บอร์ดสถานะงาน', shot: 'wh_kanban', steps: [
            { m: 1, t: 'แท็บ <b>บอร์ดสถานะงาน</b>' },
            { m: 2, t: 'ใบงานแบ่งเป็น 4 คอลัมน์ตามสถานะ: <b>รอ/เตรียมการ</b> → <b>กำลังดำเนินการ</b> → <b>เสร็จสิ้น</b> และ <b>ยกเลิก</b> ตัวเลขบนหัวคอลัมน์คือจำนวนงาน' },
            { m: 3, t: 'แต่ละคอลัมน์สูงเต็มจอ เลื่อนดูการ์ดภายในคอลัมน์ได้ การ์ดแสดงเลขที่งาน สถานที่ เวลาแจ้ง และช่างผู้รับผิดชอบ' }
        ] },
        { title: 'บอร์ดสถานะบนมือถือ', shot: 'wh_kanban_m', steps: [
            { m: 1, t: 'กดเลือกสถานะที่ต้องการดู (ตัวเลขคือจำนวนงาน)' },
            { m: 2, t: 'แสดงการ์ดงานของสถานะที่เลือกทีละคอลัมน์' }
        ] },
        { title: 'ไทม์ไลน์ (รายวัน)', shot: 'wh_daily', steps: [
            { m: 1, t: 'แต่ละแถวคือ 1 วัน (วันนี้มีแถบสีฟ้า เสาร์-อาทิตย์ตัวสีแดง) พร้อมจำนวนงานของวันนั้น' },
            { m: 2, t: 'แนวนอนคือเวลา 24 ชั่วโมง แถบสีคือใบงาน (สีตามสถานะ) กดแถบเพื่อดูรายละเอียด — เส้นสีแดงคือเวลาปัจจุบัน ระบบเลื่อนไปยังช่วงที่มีงานให้อัตโนมัติ' },
            { m: 3, t: 'ซูม − / + / รีเซ็ต (หรือ Ctrl + เลื่อนล้อเมาส์), <span class="kbd">Export Excel</span> และขยายเต็มจอ' },
            { m: 4, t: '<span class="kbd">สลับแกน</span> — เปลี่ยนให้วันที่เป็นหัวตาราง (หัวข้อถัดไป)' }
        ] },
        { title: 'ไทม์ไลน์ (รายวัน) แบบสลับแกน', shot: 'wh_daily_swap', steps: [
            { m: 1, t: '<span class="kbd">สลับแกน</span> เป็นสีฟ้า = ใช้มุมมองสลับแกนอยู่ กดอีกครั้งเพื่อกลับ' },
            { m: 2, t: '<b>หัวตารางคือวันที่</b> พร้อมจำนวนงาน (วันที่มีงานซ้อนกัน คอลัมน์จะกว้างขึ้น)' },
            { m: 3, t: '<b>ด้านซ้ายคือเวลา</b> — เลื่อนขึ้น/ลงเพื่อดูช่วงเวลาอื่น' },
            { m: 4, t: 'แถบสีคือใบงาน กดเพื่อดูรายละเอียด — แถบยาวตามเวลาทำงาน ช่วงพักงานเป็นลายทาง' }
        ] },
        { title: 'ไทม์ไลน์ (ทีม)', shot: 'wh_team', steps: [
            { m: 1, t: 'แนวนอนคือวันที่ — วันหยุดเสาร์-อาทิตย์มีพื้นสีเทา และวันนี้ไฮไลต์สีฟ้า' },
            { m: 2, t: 'แต่ละแถวคือช่าง 1 คน พร้อมจำนวนงาน แถว <b>ยังไม่มอบหมายช่าง</b> คืองานที่ยังไม่มีคนรับ' },
            { m: 3, t: 'แถบสีคือใบงาน — เห็นว่าใครมีงานซ้อน ใครว่าง (งานที่ซ้อนกันจะเรียงเป็นหลายชั้น)' },
            { m: 4, t: 'ซูม, <span class="kbd">Export Excel</span> และขยายเต็มจอ เหมือนไทม์ไลน์รายวัน' },
            { m: 5, t: '<span class="kbd">สลับแกน</span> — เปลี่ยนให้ชื่อช่างเป็นหัวตาราง (หัวข้อถัดไป)' }
        ] },
        { title: 'ไทม์ไลน์ (ทีม) แบบสลับแกน', shot: 'wh_team_swap', steps: [
            { m: 1, t: '<span class="kbd">สลับแกน</span> — กดอีกครั้งเพื่อกลับมุมมองเดิม' },
            { m: 2, t: '<b>หัวตารางคือชื่อช่าง</b> พร้อมจำนวนงาน' },
            { m: 3, t: '<b>ด้านซ้ายคือวันที่</b> — วันหยุดตัวสีแดง วันนี้ไฮไลต์สีฟ้า' },
            { m: 4, t: 'แถบสีคือใบงาน กดเพื่อดูรายละเอียด — งานที่ซ้อนกันเรียงข้างกัน' }
        ] },
        { title: 'ช่วงพักงานบนไทม์ไลน์', shot: 'wh_hold', steps: [
            { t: 'งานซ่อมที่เคย<b>พักงาน</b> (รออะไหล่ / ส่งต่อผู้รับเหมา / รอเข้าพื้นที่ ฯลฯ — ดูบท <b>พักงาน / ติดตามงาน</b>) จะแสดงช่วงที่พักบนแถบงาน' },
            { m: 1, t: '<b>สัญลักษณ์ช่วงพักงาน</b> — แถบ<b>สีฟ้าอ่อนลายทาง</b> (ต่างจากแถบฟ้าทึบของ "กำลังดำเนินการ")' },
            { m: 2, t: 'ช่วงที่พัก พร้อมป้าย <b>⏸ พักงาน · สาเหตุ</b> — พักสั้นเพียงไม่กี่นาทีก็ยังเห็นเป็นช่องเล็ก ๆ (รอบที่ติดกันรวมเป็นช่องเดียว)' },
            { m: 3, t: 'งานที่ <b>กำลังพักอยู่</b> แถบจะยาวถึงเวลาปัจจุบัน และมี ⏸ หน้าชื่องาน · เอาเมาส์ชี้ที่แถบเพื่อดูช่วงพักทั้งหมด' }
        ] },
        { title: 'ช่วงพักงานในไทม์ไลน์ทีม', shot: 'wh_hold_team', steps: [
            { m: 1, t: 'ในแถวของช่าง (แบบสลับแกน: ในคอลัมน์ของช่าง) เห็นว่างานไหนหยุดรอ และหยุดนานเท่าไร' },
            { m: 2, t: 'งานที่ยังไม่ปิด (กำลังดำเนินการ) แสดงยาวถึงวันนี้ — เห็นว่าช่างยังติดงานนี้อยู่' }
        ] },
        { title: 'รายละเอียดงานที่มีการพักงาน', shot: 'wh_hold_detail', steps: [
            { m: 1, t: 'แท็ก <b>พักงาน</b> ข้างสถานะ = งานกำลังพักอยู่ (แสดงบนการ์ดในบอร์ดสถานะงานด้วย)' },
            { m: 2, t: '<b>ใช้เวลาทำงาน (หักพักงาน)</b> — เวลาทำงานจริง ไม่นับช่วงที่พัก · งานที่ยังไม่เสร็จแสดงเวลาที่ทำไปแล้ว และบรรทัดล่างคือเวลาพักงานรวม' },
            { m: 3, t: '<b>ช่วงพักงาน</b> — ทุกรอบที่พัก: สาเหตุ ช่วงวันเวลา หมายเหตุ ระยะเวลา (รอบที่ยังไม่จบมีป้าย <b>กำลังพัก</b>)' }
        ] }],
        tips: ['<span class="kbd">สลับแกน</span> ของรายวันและทีมแยกกัน และจำไว้ในเบราว์เซอร์ของเครื่องนั้น — <span class="kbd">Export Excel</span> ยังเป็นแกนเดิมเสมอ',
               'รอบพักงานที่บันทึกไว้<b>หลังเวลาปิดงาน</b> จะไม่ถูกหักออกจากเวลาทำงาน (ในรายละเอียดงานมีป้ายแดง "หลังเวลาปิดงาน (ไม่นับ)")',
               '<span class="kbd">Export Excel</span> ชีตรายการข้อมูล มีคอลัมน์ <b>เวลาพักงาน</b> และ <b>ช่วงพักงาน</b> และระยะเวลาทำงานเป็นแบบหักพักงานแล้ว']
    }]
},
{
    id: 'pm', title: 'งานบำรุงรักษา (PM)', icon: 'notebook-pen',
    lessons: [
    {
        id: 'pm_modes', title: 'เมนูวางแผน PM: หน้างาน / จัดการแผน', perm: 'pm_plan', href: 'pm.php', tab: 'daily',
        intro: 'เมนู <b>วางแผน PM</b> แบ่งเป็น 2 โหมด เพื่อให้ช่างเห็นเฉพาะสิ่งที่ต้องใช้ และผู้วางแผนจัดการทุกอย่างได้ในที่เดียว เปิดเมนูนี้ (หรือกดการแจ้งเตือน PM) ระบบจะพามาที่ <b>หน้างาน → งานที่ต้องทำ</b>',
        parts: [{ shot: 'pm_modes', steps: [
            { m: 1, t: '<b>หน้างาน</b> (สำหรับช่างและผู้ประเมิน) — <b>งานที่ต้องทำ</b> และ <b>ปฏิทิน</b> ดูงาน เปิดใบงาน บันทึกผล · <b>ประเมิน PM</b> ให้คะแนนงานที่บันทึกผลแล้ว (แท็บนี้เห็นเฉพาะ Super Admin และผู้ประเมิน PM)' },
            { m: 2, t: '<b>จัดการแผน</b> (สำหรับผู้วางแผน) — ตารางแผน PM, จัดการแผน PM, สร้างเช็คชีต, นำเข้าแผนจาก Excel, เลื่อนแผน PM, จัดการวันหยุด, <b>รายงาน PM</b> (ออกรายงานส่งมอบ)' },
            { m: 3, t: '<b>แท็บของโหมดที่เลือก</b> — สลับโหมดแล้วระบบจะกลับไปแท็บล่าสุดที่เปิดในโหมดนั้น' }
        ] }],
        tips: ['แต่ละแท็บโหลดข้อมูลเมื่อเปิดครั้งแรกเท่านั้น หน่วยงานที่มีงานจำนวนมากจึงเปิดหน้าได้เร็ว', 'ผู้ใช้ระดับ Employer ที่<b>ตำแหน่งขึ้นต้นด้วย "ช่าง"</b> (เช่น ช่างไฟฟ้า ช่างประปา) เห็นเฉพาะโหมด <b>หน้างาน</b> — หัวหน้าช่าง ตำแหน่งอื่น และ Admin ใช้ <b>จัดการแผน</b> ได้ · ตำแหน่งแก้ได้ที่ ตั้งค่าข้อมูล → ผู้ใช้งาน']
    },
    {
        id: 'pm_daily', title: 'งานที่ต้องทำ', perm: 'pm_plan', href: 'pm.php', tab: 'daily',
        intro: 'หน้าแรกของช่าง แสดงงาน PM ของวันนี้ (หรือ 7 วัน) รวมงานค้างจากวันก่อน <b>แยกตามเช็คชีต</b> — บนคอมพิวเตอร์ เช็คชีตอยู่ซ้าย เครื่องของเช็คชีตที่เลือกอยู่ขวา บนมือถือแตะเช็คชีตเพื่อเปิดรายการเครื่องเต็มจอ',
        parts: [{ shot: 'pm_daily', steps: [
            { m: 1, t: '<b>รายวัน / 7 วัน</b> — ดูงานของวันเดียว หรือ 7 วันข้างหน้า' },
            { m: 2, t: 'เลือกวันที่ เลื่อนวันด้วย ‹ › หรือกด <span class="kbd">วันนี้</span>' },
            { m: 3, t: '<b>รวมงานค้าง</b> — แสดงงานที่ยังไม่ได้ทำจากวันก่อนหน้าด้วย (เปิดไว้เป็นค่าเริ่มต้น)' },
            { m: 4, t: '<b>สถานะ</b> — กดเพื่อกรอง: <b>ต้องทำ</b> (ยังไม่ทำทั้งหมด) / <span class="text-red-600 font-semibold">เลยกำหนด</span> / <span class="text-emerald-600 font-semibold">ทำแล้ว</span> / ทั้งหมด' },
            { m: 5, t: '<b>ค้นหา</b> ชื่อเครื่อง รหัส สถานที่ หรือเช็คชีต และกรองตามประเภทเครื่อง (ช่องทางซ้าย)' },
            { m: 6, t: '<b>รายการเช็คชีต</b> (ซ้าย) — จำนวนเครื่อง แถบความคืบหน้า (ทำแล้ว/ทั้งหมด) และจำนวนงานเลยกำหนด กดเพื่อดูเครื่องทางขวา เช็คชีตที่เลือกอยู่มีแถบสีฟ้า' },
            { m: 7, t: '<b>หัวเช็คชีตที่เลือก</b> (ขวา) — ชื่อเช็คชีต จำนวนเครื่อง และงานเลยกำหนด ติดอยู่ด้านบนขณะเลื่อนดูเครื่อง' },
            { m: 8, t: '<span class="kbd">บันทึกพร้อมกัน N เครื่อง</span> — อยู่ขวาสุดของหัวเช็คชีต เมื่อมีเครื่องที่ยังไม่ทำในวันเดียวกันตั้งแต่ 2 เครื่อง (ดูบท <b>บันทึกพร้อมกันหลายเครื่อง</b>) ถ้ามีหลายวันจะแยกปุ่มตามวัน' },
            { m: 9, t: '<span class="kbd">เปิดใบงาน</span> — บันทึกผลรายเครื่อง งานที่ทำแล้วจะเป็นปุ่ม <b>ดูประวัติ</b>' }
        ] },
        { title: 'บนมือถือ: รายการเช็คชีต', shot: 'pm_daily_m', steps: [
            { m: 1, t: '<b>ตัวกรองเพิ่มเติม</b> (ไอคอนแถบเลื่อน) — กดเพื่อเปิด/ปิด รายวัน/7 วัน, รวมงานค้าง และประเภทเครื่อง · มี<span class="text-amber-600 font-semibold">จุดสีส้ม</span>เมื่อมีตัวกรองที่ไม่ใช่ค่าเริ่มต้น' },
            { m: 2, t: '<b>สถานะ</b> — อยู่บรรทัดเดียว ปัดซ้าย/ขวาเพื่อดูปุ่มที่เหลือ' },
            { m: 3, t: '<b>ค้นหา</b> ชื่อเครื่อง รหัส สถานที่ หรือเช็คชีต' },
            { m: 4, t: '<b>การ์ดเช็คชีต</b> — แตะเพื่อเปิดรายการเครื่องแบบเต็มจอ (หัวข้อถัดไป)' },
            { m: 5, t: '<span class="kbd">บันทึกพร้อมกัน N เครื่อง</span> บนการ์ด — แตะเพื่อเริ่มบันทึกพร้อมกันได้ทันที ไม่ต้องเปิดเช็คชีตก่อน (หลายวันปัดซ้าย/ขวาเพื่อเลือกวัน)' }
        ] },
        { title: 'บนมือถือ: เครื่องในเช็คชีต (เต็มจอ)', shot: 'pm_daily_m_detail', steps: [
            { m: 1, t: '<b>←</b> กลับไปรายการเช็คชีต (อยู่ตำแหน่งเดิมที่เลื่อนไว้) · ข้างกันคือชื่อเช็คชีต จำนวนเครื่อง เลยกำหนด และทำแล้ว/ทั้งหมด' },
            { m: 2, t: '<b>แถวละเครื่อง</b> — ปุ่ม <span class="kbd">เปิดใบงาน</span> เต็มความกว้างของจอ กดง่ายด้วยนิ้ว' },
            { m: 3, t: '<span class="kbd">บันทึกพร้อมกัน N เครื่อง</span> ติดอยู่ด้านล่างจอ' }
        ] }],
        tips: ['แต่ละเช็คชีตแสดงทีละ 30 เครื่อง กด <b>แสดงเพิ่ม</b> ท้ายรายการเพื่อดูต่อ', 'บันทึกใบงานเสร็จแล้วกลับมาที่หน้านี้ สถานะจะอัปเดตให้อัตโนมัติ และยังอยู่ที่เช็คชีตเดิม', 'ระบบจำการตั้งค่า (รายวัน/7 วัน, รวมงานค้าง) ไว้ในเครื่องที่ใช้']
    },
    {
        id: 'pm_calendar', title: 'ปฏิทินงาน PM', perm: 'pm_plan', href: 'pm.php', tab: 'dashboard',
        intro: 'โหมด <b>หน้างาน</b> แท็บ <b>ปฏิทิน</b> แสดงงานตามแผนเป็นกลุ่ม <b>วัน × เช็คชีต</b> ตัวเลขคือ ทำแล้ว/ทั้งหมด',
        parts: [
        { shot: 'pm_calendar', steps: [
            { m: 1, t: '<b>สรุปช่วงที่แสดง</b> — จำนวนงาน เลยกำหนด รอทำ และทำแล้ว' },
            { m: 2, t: '<span class="kbd">ตัวกรอง</span> — เครื่องจักร เช็คชีต ประเภท สถานที่ (ตัวเลขบนปุ่ม = จำนวนตัวกรองที่ใช้อยู่)' },
            { m: 3, t: '<span class="kbd">Export</span> — ส่งออกงานในช่วงที่แสดงเป็น Excel ตามตัวกรอง' },
            { m: 4, t: '<b>เลื่อนเดือน</b> ‹ › และกลับมา <b>วันนี้</b>' },
            { m: 5, t: '<b>มุมมอง</b> — รายปี / รายเดือน / รายวัน (รายเครื่อง) / กำหนดการ (แบบรายการ)' },
            { m: 6, t: '<b>สีของกลุ่มงาน</b> — <span class="text-red-600 font-semibold">แดง</span> = เลยกำหนด, <span class="text-[#006B9F] font-semibold">ฟ้า</span> = รอทำ' },
            { m: 7, t: '<span class="text-emerald-600 font-semibold">เขียว</span> = ทำครบแล้ว — กดที่กลุ่มเพื่อดูงานของวันนั้น (บท <b>บันทึกพร้อมกันหลายเครื่อง</b>)' },
            { t: '<span class="text-emerald-600 font-semibold">กรอบเส้นประสีเขียว</span> = บันทึกแล้วแต่ยัง<b>รอตรวจรับ</b> (เฉพาะหน่วยงานที่เปิดขั้นตรวจรับ PM — บท <b>ตรวจรับ PM (หัวหน้าช่าง)</b>)' },
            { t: '<span class="text-amber-700 font-semibold">พื้นเหลือง + ป้าย รอส่ง N</span> = ตรวจครบในหน้าบันทึกพร้อมกันแล้วแต่ยังไม่กดส่ง (นับจากร่างที่เก็บใน<b>มือถือ/เบราว์เซอร์เครื่องนี้</b>) — ป๊อปอัปของวันบอกจำนวนรอส่งด้วย' },
            { t: '<span class="text-violet-600 font-semibold">ม่วง</span> = วันหยุด (ตั้งในแท็บ <b>จัดการวันหยุด</b>) — งานที่ตรงวันหยุดเลื่อนไปวันทำงานถัดไปตามที่ตั้งไว้' },
            { t: 'วันที่มีหลายเช็คชีตจะแสดง 3 กลุ่มแรก แล้วตามด้วย <b>+N เพิ่มเติม</b> — กดเพื่อดูทั้งวัน' }
        ] },
        { title: 'ตัวกรอง', shot: 'pm_calendar_filter', steps: [
            { m: 1, t: 'เลือกเครื่องจักร เช็คชีต ประเภทเครื่องจักร หรือสถานที่ แล้วกด <span class="kbd">กรองข้อมูล</span> ตัวกรองที่ใช้อยู่จะแสดงเป็นป้ายใต้หัวปฏิทิน กด × ที่ป้ายเพื่อเอาออก' }
        ] },
        { title: 'บนมือถือ', shot: 'pm_calendar_m', steps: [
            { m: 1, t: '<span class="kbd">ตัวกรอง</span> และ <span class="kbd">Export</span> อยู่ใต้หัวข้อ' },
            { m: 2, t: 'เปิดมาที่มุมมอง <b>กำหนดการ</b> (แบบรายการ) ให้อัตโนมัติ เพราะอ่านง่ายกว่าตารางเดือนบนจอเล็ก — เปลี่ยนเป็นรายปี/รายเดือน/รายวันได้' },
            { m: 3, t: '<b>หัววัน</b> — วันที่และวันในสัปดาห์' },
            { m: 4, t: '<b>กลุ่มงาน</b> — สีและตัวเลขเหมือนบนคอมพิวเตอร์ แตะเพื่อเปิดงานของวันนั้น' }
        ] },
        { title: 'ตัวกรองบนมือถือ', shot: 'pm_calendar_filter_m', steps: [
            { m: 1, t: 'ตัวกรองเปิดเป็น<b>แผงจากด้านล่าง</b> — เลือกแล้วกด <span class="kbd">กรองข้อมูล</span> หรือ <b>ล้างค่า</b> กด ✕ หรือแตะพื้นที่ด้านบนเพื่อปิด' }
        ] }]
    },
    {
        id: 'pm_popup', title: 'เปิดใบงานจากปฏิทิน (รายละเอียดงานอยู่ในใบงาน)', perm: 'pm_plan', href: 'pm.php', tab: 'dashboard',
        intro: 'กดชื่อเครื่องในป๊อปอัปงานของวัน กดงานในมุมมองรายวัน หรือกด <b>เปิดใบงาน</b> ในแท็บงานที่ต้องทำ — ใบงานเปิดบนหน้านี้ทันที พร้อมข้อมูลที่ช่างควรรู้ก่อนเริ่มงาน ไม่ต้องผ่านป๊อปอัปรายละเอียดอีกขั้น',
        parts: [{ shot: 'pm_popup', steps: [
            { m: 1, t: '<b>สถานะ</b> — รอดำเนินการ / เลยกำหนดกี่วัน / ครบกำหนดวันนี้ / เลื่อนแล้วกี่ครั้ง (งานที่ทำแล้ว: ดำเนินการแล้ว พร้อมวันที่ทำ ผู้ตรวจ และผลการประเมิน)' },
            { m: 2, t: '<b>ข้อมูลหลัก</b> — วันที่กำหนด ความถี่ เวลาที่ใช้โดยประมาณ และวันที่ทำครั้งล่าสุด' },
            { m: 3, t: '<b>อะไหล่ที่ต้องเตรียม</b> — ชื่อ ×จำนวน ตามเช็คชีต' },
            { m: 4, t: '<b>ภาพจุดตรวจสอบ / คำแนะนำในการทำงาน</b> — แตะภาพเพื่อขยาย แตะไฟล์เพื่อเปิดอ่าน' },
            { m: 5, t: 'ตรวจแล้วกด <span class="kbd">ลงชื่อ &amp; บันทึก</span> (บท <b>บันทึกใบงาน PM</b>) — บันทึกเสร็จ ใบงานปิดเองและปฏิทินอัปเดตทันที' },
            { m: 6, t: '<b>✕</b> (หรือ Esc / ปุ่มย้อนกลับของมือถือ) — ปิดใบงานกลับไปที่ปฏิทิน' }
        ] },
        { title: 'บนมือถือ', shot: 'pm_popup_m', steps: [
            { t: 'บนมือถือ ใบงานเปิดเต็มจอทับปฏิทิน — เลื่อนลงเพื่อดูอะไหล่ที่ต้องเตรียม ไฟล์แนบ และจุดตรวจสอบ' },
            { m: 1, t: '<b>สถานะ</b> — รอดำเนินการ / เลยกำหนดกี่วัน / ครบกำหนดวันนี้' },
            { m: 2, t: '<b>ข้อมูลหลัก</b> — วันที่กำหนด ความถี่ เวลาโดยประมาณ ทำครั้งล่าสุด' },
            { m: 3, t: '<span class="kbd">ลงชื่อ &amp; บันทึก</span> ติดอยู่ด้านล่างจอ — บันทึกเสร็จใบงานปิดเองและปฏิทินอัปเดตทันที' },
            { m: 4, t: '<b>✕</b> หรือปุ่มย้อนกลับของมือถือ — ปิดใบงานกลับไปที่ปฏิทิน (ถ้ากรอกไว้แล้วยังไม่บันทึก ระบบจะถามก่อน)' }
        ] }]
    },
    {
        id: 'pm_batch', title: 'บันทึกพร้อมกันหลายเครื่อง', perm: 'pm_plan', href: 'pm.php', tab: 'dashboard',
        intro: 'บางวันมีงานเช็คชีตเดียวกันหลายสิบถึงหลายร้อยเครื่อง (เช่น ไฟฉุกเฉิน) บันทึกได้ในครั้งเดียว — ตรวจทีละเครื่องเต็มจอ เครื่องปกติแตะเดียวแล้วไปเครื่องถัดไป <b>แจ้งผิดปกติ</b>เฉพาะข้อที่มีปัญหา ระบบจะสร้างใบงานแยกให้ทุกเครื่อง — เลขเอกสาร ประวัติ และรายงาน เป็นรายเครื่องเหมือนบันทึกทีละใบ',
        parts: [
        { title: '1. ป๊อปอัปงานของวัน (กดกลุ่มในปฏิทิน)', shot: 'pm_daylist', steps: [
            { t: 'กดกลุ่มงานในปฏิทิน (หรือ <b>+N เพิ่มเติม</b>) — แสดงงานทั้งวันแยกตามเช็คชีต โดยกางกลุ่มที่กดไว้ให้' },
            { m: 1, t: '<b>สรุปทั้งวัน</b> — จำนวนงานทั้งหมด ยังไม่ทำ และทำแล้ว' },
            { m: 2, t: '<span class="kbd">บันทึกพร้อมกัน N เครื่อง</span> — มีเมื่อเช็คชีตนั้นยังไม่ทำตั้งแต่ 2 เครื่องขึ้นไป (ในแท็บ <b>งานที่ต้องทำ</b> ก็มีปุ่มนี้ที่หัวกลุ่ม)' },
            { m: 3, t: '<b>รายเครื่อง</b> — กางรายชื่อเครื่อง จุดสีน้ำเงิน = ยังไม่ทำ สีเขียว = ทำแล้ว' },
            { t: 'เช็คชีตที่มีเครื่องเดียวมีปุ่ม <span class="kbd">เปิดใบงาน</span> ให้กดได้ทันที' },
            { m: 4, t: 'กดชื่อเครื่องเพื่อเปิดใบงานของเครื่องนั้นทันที (บทก่อนหน้า)' }
        ] },
        { title: '2. รายการเครื่อง', shot: 'pm_batch_m', steps: [
            { t: 'หน้านี้ออกแบบให้ใช้บนมือถือขณะเดินตรวจหน้างาน — บนคอมพิวเตอร์หน้าตาและการใช้งานเหมือนกัน' },
            { m: 1, t: '<b>ความคืบหน้า</b> — ตรวจแล้วกี่เครื่อง · ทุกอย่างที่กรอก<b>เก็บเป็นร่างในเครื่องนี้อัตโนมัติ</b> ปิดหน้าหรือเน็ตหลุดก็กลับมาทำต่อได้ (เปิดด้วยมือถือ/เบราว์เซอร์เดิม)' },
            { m: 2, t: '<b>กรองสถานะ</b> — ยังไม่ตรวจ / ผิดปกติ / ครบ รอส่ง / ส่งแล้ว / ทั้งหมด' },
            { m: 3, t: '<span class="kbd">สแกน</span> — สแกน QR ที่ติดบนเครื่อง เปิดเครื่องนั้นทันที (หรือพิมพ์รหัสเครื่อง) · ช่องค้นหาใช้หาด้วยรหัส ชื่อ หรือสถานที่' },
            { m: 4, t: '<b>แถวละเครื่อง</b> — สถานะ <span class="text-emerald-600 font-semibold">ครบ รอส่ง</span> · <span class="text-red-600 font-semibold">ผิดปกติ N ข้อ</span> · <span class="text-amber-700 font-semibold">กรอกค้าง</span> · <span class="text-amber-700 font-semibold">ส่งไม่สำเร็จ</span> (พร้อมเหตุผล) — แตะเพื่อเปิดเครื่องนั้น' },
            { m: 5, t: '<span class="kbd">ส่งที่ครบแล้ว (N)</span> — ส่งเฉพาะเครื่องที่ตรวจครบ ส่งเป็นรอบ ๆ ระหว่างวันได้ (หัวข้อ 5)' },
            { m: 6, t: '<span class="kbd">ตรวจต่อ (เหลือ N)</span> — เปิดเครื่องถัดไปที่ยังไม่ตรวจ' },
            { t: 'ถ้าเช็คชีตไม่มีค่าที่วัด/รูปบังคับ จะมีปุ่ม <span class="kbd">ตั้งเป็นปกติทั้งหมด</span> ทำทุกเครื่องที่เหลือได้ในครั้งเดียว' }
        ] },
        { title: '3. ตรวจทีละเครื่อง', shot: 'pm_batch_focus_m', steps: [
            { m: 1, t: '<span class="kbd">← รายการ</span> — กลับไปหน้ารายการเครื่อง (ปุ่มย้อนกลับของมือถือ หรือ Esc บนคอมพิวเตอร์ ก็ได้) ผลที่กรอกไว้ไม่หาย' },
            { t: '<b>เปิดใบงานเต็มของเครื่องนี้</b> (ใต้ชื่อเครื่อง) — เปิดใบงาน PM เป็นหน้าต่าง popup <b>พร้อมผลตรวจ ค่าที่วัด รูป และอะไหล่ที่กรอกไว้แล้ว</b> ไม่ต้องกรอกซ้ำ ถ้าบันทึกในนั้น ปิดแล้วเครื่องนี้ขึ้น <b>ส่งแล้ว</b> ให้อัตโนมัติ' },
            { m: 2, t: '<b>เครื่องที่ N / ทั้งหมด</b> — ‹ › หรือปัดซ้าย/ขวาเพื่อไปเครื่องอื่น · <span class="kbd">สแกน</span> = สแกน QR ไปเครื่องที่อยู่ตรงหน้า' },
            { m: 3, t: '<b>กรอกทุกเครื่อง</b> — ข้อที่มีค่าที่วัด/รูปบังคับ เป็นการ์ดแบบเดียวกับใบงาน PM: <b>ผลการตรวจ</b> (✓ ปกติ / ✕ ผิดปกติ / ⊘ N/A) <b>ค่าที่วัดได้จริง</b> (พร้อมค่ามาตรฐาน) และ<b>รูปภาพหลักฐาน</b> (แตะกรอบเพื่อถ่ายรูป)' },
            { m: 4, t: '<span class="kbd">+ เพิ่มอะไหล่</span> — เครื่องที่ใช้อะไหล่/วัสดุ เลือกคลังหรือค้นหา แตะรายการเพื่อเพิ่ม แล้วปรับจำนวนด้วย − + (แสดงคงเหลือในคลัง) · <b>ตามแผน</b> = อะไหล่ที่เช็คชีตกำหนด แตะเพื่อค้นหาชื่อนั้น · <b>ตัดสต็อกเมื่อส่ง</b> เหมือนบันทึกใบงานทีละใบ' },
            { m: 5, t: '<span class="kbd">✓ ปกติทุกข้อ → ถัดไป</span> — เก็บผลแล้วไปเครื่องถัดไปที่ยังไม่ตรวจทันที (ถ้ายังกรอกไม่ครบ ระบบบอกว่าขาดอะไร ช่องที่ขาดเป็นสีแดง)' },
            { m: 6, t: '<span class="kbd">ข้ออื่นผิดปกติ/N/A</span> — เปิดจุดตรวจที่เหลือของเครื่องนี้เพื่อระบุรายข้อ (หัวข้อถัดไป) · ถ้าเลือกผลในกล่องกรอกทุกเครื่องแล้ว ปุ่มเขียวจะเป็น <b>ข้ออื่นปกติ → ถัดไป</b>' }
        ] },
        { title: '4. แจ้งข้อผิดปกติ', shot: 'pm_batch_items_m', steps: [
            { m: 1, t: 'แตะเฉพาะข้อที่ไม่ปกติ: <b>✕ ผิดปกติ</b> หรือ <b>⊘ N/A</b> (มีเฉพาะข้อที่เช็คชีตอนุญาต) — ข้อที่ไม่ได้แตะนับเป็นปกติ · ข้อที่ผิดปกติเป็นพื้นแดงและบอก<b>ข้อปฏิบัติเมื่อผิดปกติ</b>' },
            { m: 2, t: '<b>รูปของข้อที่ผิดปกติ</b> — "ต้องถ่าย" เมื่อเช็คชีตกำหนดให้ถ่ายรูปเมื่อผิดปกติ นอกนั้นถ่ายหรือไม่ก็ได้' },
            { m: 3, t: '<b>ดูมาตรฐาน / วิธีตรวจ</b> — มาตรฐาน ค่ามาตรฐาน วิธีตรวจ และสิ่งที่ต้องทำเมื่อผิดปกติ (เหมือนใบงาน PM)' },
            { m: 4, t: '<span class="kbd">ข้ออื่นปกติ</span> — ยกเลิกผลผิดปกติ / N/A ของจุดตรวจในรายการนี้' },
            { m: 5, t: '<span class="kbd">บันทึกแล้วไปถัดไป</span> — เก็บผลแล้วไปเครื่องถัดไป' }
        ] },
        { title: '5. ส่งที่ครบแล้ว', shot: 'pm_batch_send_m', steps: [
            { m: 1, t: 'สรุปจำนวนเครื่องที่จะส่ง และรายชื่อเครื่องที่<b>ผิดปกติ</b>' },
            { m: 2, t: '<b>ผู้ตรวจสอบ</b> — เลือกได้หลายคน' },
            { m: 3, t: '<b>หมายเหตุ</b> — ใส่ให้ทุกเครื่องในรอบนี้' },
            { m: 4, t: '<b>ลายมือชื่อ</b> — เซ็นครั้งเดียว รอบถัดไปของวันใช้ลายเซ็นเดิมได้ (กด <b>เซ็นใหม่</b> ถ้าต้องการ)' },
            { m: 5, t: 'กด <span class="kbd">ส่ง N เครื่อง</span> — ระบบสร้างใบงานแยกรายเครื่องแล้วสรุปผล เครื่องที่ส่งไม่สำเร็จขึ้นสถานะ <b>ส่งไม่สำเร็จ</b> พร้อมเหตุผล แก้แล้วส่งใหม่ได้ · เครื่องที่ยังไม่ตรวจยังเป็นร่างต่อ' }
        ] }],
        tips: ['อะไหล่ที่เพิ่มในหน้านี้ตัดสต็อกตอนกดส่ง — ในรายการเครื่องจะมีป้าย <b>อะไหล่ N</b> และหน้ายืนยันการส่งบอกจำนวนเครื่องที่ใช้อะไหล่','บันทึกเสร็จแล้ว กลุ่มในปฏิทินจะเปลี่ยนเป็นสีเขียวเมื่อทำครบ', 'มีหลายร้อยเครื่อง ใช้ <b>สแกน QR</b> หรือช่องค้นหาเพื่อไปเครื่องที่อยู่ตรงหน้า ไม่ต้องเลื่อนหา — รายการแสดงสูงสุด 150 เครื่องต่อกลุ่ม', 'ร่างเก็บในมือถือ/เบราว์เซอร์ที่ใช้กรอก — ถ้าเปลี่ยนเครื่องกลางทาง ให้ส่งที่ครบแล้วก่อน', 'ในมุมมอง <b>รายวัน</b> ของปฏิทิน กดงานรายเครื่องที่มีเครื่องอื่นในเช็คชีตเดียวกันยังไม่ทำ ระบบจะถามก่อนว่าจะบันทึกพร้อมกันหรือรายเครื่อง']
    },
    {
        id: 'pm_worksheet', title: 'บันทึกใบงาน PM', perm: 'pm_plan',
        intro: 'ใบงาน PM รายเครื่องใช้หน้าตาแบบเดียวกับ <b>บันทึกพร้อมกันหลายเครื่อง</b> — เลื่อนหน้าเดียวจากบนลงล่าง: ข้อมูลเครื่อง → จุดตรวจสอบ → อะไหล่ แล้วกด <b>ลงชื่อ &amp; บันทึก</b> ที่แถบด้านล่าง',
        parts: [
        { title: '1. หน้าใบงาน', shot: 'pm_worksheet', steps: [
            { m: 1, t: '<b>หัวหน้า</b> — ชื่อเช็คชีต เครื่อง วันที่ และแถบ <b>ตรวจแล้ว x / N ข้อ</b> · ✕ = ปิดใบงาน' },
            { m: 2, t: '<b>การ์ดเครื่อง</b> — สถานะงาน (รอดำเนินการ / เลยกำหนดกี่วัน / ครบกำหนดวันนี้ / เลื่อนแล้ว) รหัส/ชื่อเครื่อง S/N สถานที่ และเลขที่เอกสาร' },
            { m: 3, t: '<b>ข้อมูลหลัก</b> — วันที่กำหนด ความถี่ เวลาโดยประมาณ และวันที่ทำครั้งล่าสุด' },
            { m: 4, t: '<b>อะไหล่ที่ต้องเตรียม</b> — ตามที่เช็คชีตกำหนด เตรียมไปให้ครบก่อนออกหน้างาน' },
            { m: 5, t: '<b>ภาพจุดตรวจสอบ / คำแนะนำในการทำงาน</b> — แตะภาพเพื่อขยาย แตะไฟล์เพื่อเปิดอ่าน' },
            { m: 6, t: '<span class="kbd">ลงชื่อ &amp; บันทึก</span> — ติดอยู่ด้านล่างจอตลอด พร้อมจำนวนข้อที่ตรวจแล้ว' },
            { m: 7, t: '<b>⊞ รายงาน PM ตามรอบงาน</b> — ผลตรวจของเครื่องนี้ทุกวันที่ต้องทำ PM (หัวข้อ 5)' },
            { m: 8, t: '<b>⊞ รายงาน PM รายเดือน</b> — แบบฟอร์มตรวจเช็คของเดือนนั้น ช่องวันที่ 1–31 (หัวข้อ 5)' }
        ] },
        { title: '2. จุดตรวจสอบ', shot: 'pm_worksheet_check', steps: [
            { m: 1, t: '<b>ตรวจแล้วกี่ข้อ</b> — ค้นหาจุดตรวจ และกรอง ทั้งหมด / ยังไม่ตรวจ / ผิดปกติ (แถบนี้ติดด้านบนขณะเลื่อน)' },
            { m: 2, t: '<b>ผลการตรวจ</b> — <span class="kbd">✓ ปกติ</span> <span class="kbd">✕ ผิดปกติ</span> หรือ <span class="kbd">⊘ N/A</span> (เฉพาะข้อที่เช็คชีตอนุญาต) · ขอบซ้ายของการ์ดเปลี่ยนสีตามผล' },
            { m: 3, t: '<b>📖</b> — ดูมาตรฐาน ค่ามาตรฐาน วิธีตรวจ และสิ่งที่ต้องทำเมื่อผิดปกติ' },
            { m: 4, t: '<b>ป้าย</b> — <span class="text-rose-600 font-semibold">บังคับถ่ายรูป</span> ต้องแนบรูปทุกครั้ง, <span class="text-amber-600 font-semibold">ถ่ายรูปเมื่อผิดปกติ</span> ต้องแนบเมื่อเลือกผิดปกติ, <span class="text-[#006B9F] font-semibold">ชื่อค่าที่วัด · มาตรฐาน</span> ต้องกรอกค่าที่วัดได้' },
            { m: 5, t: '<b>ค่าที่วัดได้จริง</b> — กรอกตัวเลขที่อ่านได้ (หน่วยอยู่ด้านขวา) กด Enter เพื่อไปช่องถัดไป' },
            { m: 6, t: '<b>รูปภาพหลักฐาน</b> — <span class="text-red-500 font-semibold">*</span> = ต้องแนบ · (ถ้ามี) = แนบหรือไม่ก็ได้' }
        ] },
        { title: 'บนมือถือ', shot: 'pm_worksheet_m', steps: [
            { t: 'หน้าตาเหมือนกันทุกอุปกรณ์ — บนมือถือเลื่อนลงทีละส่วน' },
            { m: 1, t: '<b>หัวหน้า</b> พร้อมแถบความคืบหน้า · ไอคอน ⊞ ⊞ ด้านขวา = รายงาน PM ตามรอบงาน / รายเดือน (หัวข้อ 5)' },
            { m: 2, t: '<b>สถานะงาน</b> — รอดำเนินการ / เลยกำหนดกี่วัน' },
            { m: 3, t: '<b>ข้อมูลหลัก</b> — วันที่กำหนด ความถี่ เวลาโดยประมาณ ทำครั้งล่าสุด · เลื่อนลงเพื่อดูอะไหล่ที่ต้องเตรียมและไฟล์แนบ' },
            { m: 4, t: '<span class="kbd">ลงชื่อ &amp; บันทึก</span> ติดอยู่ด้านล่างจอ' }
        ] },
        { title: 'บนมือถือ — จุดตรวจสอบ', shot: 'pm_worksheet_check_m', steps: [
            { m: 1, t: '<b>ตรวจแล้วกี่ข้อ</b> พร้อมแถบความคืบหน้า' },
            { m: 2, t: '<b>ค้นหาจุดตรวจ</b> และกรอง ทั้งหมด / ยังไม่ตรวจ / ผิดปกติ' },
            { m: 3, t: 'แตะ <span class="kbd">✓ ปกติ</span> <span class="kbd">✕ ผิดปกติ</span> หรือ <span class="kbd">⊘ N/A</span>' },
            { m: 4, t: '<b>📖</b> — ดูมาตรฐาน / วิธีตรวจ (เปิดแผ่นรายละเอียดจากด้านล่าง)' },
            { m: 5, t: '<b>เพิ่มรูป</b> — แตะเพื่อถ่ายรูปด้วยกล้องมือถือหรือเลือกจากเครื่อง' }
        ] },
        { title: '3. อะไหล่/วัสดุที่ใช้จริง', shot: 'pm_worksheet_spares', steps: [
            { m: 1, t: '<b>รายการอะไหล่/วัสดุที่ใช้จริง</b> — อยู่ต่อจากจุดตรวจสอบ ถ้าไม่ได้ใช้อะไหล่ข้ามได้เลย' },
            { m: 2, t: '<span class="kbd">⊕ เพิ่มรายการ</span> — เลือกจากสต็อกแล้วใส่จำนวนที่ใช้ เพิ่มได้หลายรายการ ระบบรวมค่าวัสดุให้ (ตัดสต็อกเมื่อบันทึก)' },
            { m: 3, t: 'กด <span class="kbd">ลงชื่อ &amp; บันทึก</span> เมื่อพร้อม' }
        ] },
        { title: '4. ลงชื่อ & บันทึก', shot: 'pm_worksheet_sign', steps: [
            { t: 'แผ่นนี้เลื่อนขึ้นจากด้านล่าง (เหมือน <b>ส่งที่ครบแล้ว</b> ของหน้าบันทึกพร้อมกัน) — กด <b>กลับไปตรวจ</b> หรือ ✕ เพื่อกลับไปแก้ ข้อมูลที่กรอกไม่หาย' },
            { m: 1, t: '<b>สรุปผลการตรวจ</b> — จำนวนข้อที่ตรวจแล้ว ปกติ ผิดปกติ N/A ถ้ายังมีข้อที่ไม่ได้ตรวจ จะแสดงรายการไว้ กดที่ข้อนั้นเพื่อกลับไปตรวจ' },
            { m: 2, t: '<b>ชื่อผู้ปฏิบัติงาน</b> — คลิกแล้วเลือกชื่อจากรายการ (เลือกได้หลายคน)' },
            { m: 3, t: '<b>หมายเหตุ / ข้อเสนอแนะ</b> (ถ้ามี)' },
            { m: 4, t: '<b>ลายมือชื่อผู้ปฏิบัติงาน</b> — เซ็นด้วยนิ้วหรือเมาส์ในกรอบ กด <b>ล้าง</b> เพื่อเซ็นใหม่' },
            { m: 5, t: 'กด <span class="kbd">บันทึกผลการปฏิบัติงาน</span> — ระบบตรวจว่ากรอกครบก่อนบันทึก ถ้าขาดอะไร แตะรายการในหน้าเตือนเพื่อพาไปยังช่องนั้น' }
        ] },
        { title: '5. รายงานของเครื่องนี้ (ปุ่ม ⊞ บนหัวหน้า)', shot: 'pm_report_round', steps: [
            { t: '<b>รายงาน PM ตามรอบงาน</b> — แบบรายงานผลการบำรุงรักษาเชิงป้องกันของเครื่องนี้ ทุกวันที่ต้องทำ PM (เปิดเป็นหน้าต่างใหม่)' },
            { m: 1, t: '<b>วันที่ต้องดำเนินการ PM</b> — คอลัมน์ละ 1 รอบ ตามแผนของเครื่องนี้' },
            { m: 2, t: '<b>รายการตรวจสอบ</b> — ผลของแต่ละข้อในแต่ละรอบ' },
            { m: 3, t: '<b>หมายเหตุ</b> — ค่าที่วัดได้ของแต่ละรอบ และข้อที่ผิดปกติ' },
            { m: 4, t: '<b>สัญลักษณ์</b> — / = ปกติหรือดำเนินการแล้ว · X = ผิดปกติ · - = ไม่เกี่ยวข้อง/ไม่มีข้อมูล · รอ = มีแผนแต่ยังไม่บันทึกผล' },
            { m: 5, t: '<span class="kbd">พิมพ์ / Save PDF</span> — พิมพ์หรือบันทึกเป็น PDF พร้อมช่องลงชื่อผู้ปฏิบัติงาน หัวหน้างาน และผู้จัดการ' }
        ] },
        { title: 'รายงาน PM รายเดือน', shot: 'pm_report_month', steps: [
            { t: '<b>รายงาน PM รายเดือน</b> — แบบฟอร์มตรวจเช็คของเครื่องนี้ ประจำเดือนของงานที่เปิดอยู่' },
            { m: 1, t: '<b>ประจำเดือน</b> — เดือนที่แสดง พร้อมคำอธิบายสัญลักษณ์ / = ปกติ X = ผิดปกติ - = N/A' },
            { m: 2, t: '<b>วันที่ประจำเดือน 1–31</b> — ผลตรวจอยู่ในช่องของวันที่ทำ PM (ค่าที่วัดได้แสดงในช่องด้วย) ช่องสีเทา = วันหยุด' },
            { m: 3, t: '<b>แผนทั้งหมด / ทำแล้ว / รอ</b> — สรุปจำนวนรอบในเดือนนั้น' },
            { m: 4, t: '<span class="kbd">พิมพ์ / Save PDF</span> — พิมพ์หรือบันทึกเป็น PDF' }
        ] }]
    },
    {
        id: 'pm_approve', title: 'ตรวจรับ PM (หัวหน้าช่าง)', perm: 'pm_plan', href: 'pm.php', tab: 'approve',
        intro: 'โหมด <b>หน้างาน</b> แท็บ <b>ตรวจรับ PM</b> — หัวหน้าช่างตรวจงานที่ช่างบันทึกผลแล้ว ใบงานจะนับว่า<b>เสร็จเมื่อตรวจรับ</b> ไม่ผ่านให้ส่งกลับแก้ไข · แท็บนี้เห็นเฉพาะผู้ตรวจรับและ Super Admin ของหน่วยงานที่เปิดขั้นตรวจรับ',
        parts: [
        { title: '1. รายการรอตรวจรับ', shot: 'pm_approve', steps: [
            { m: 1, t: '<b>แท็บตรวจรับ PM</b> — ตัวเลขคือจำนวนใบที่รอตรวจรับทั้งหมดของหน่วยงาน' },
            { m: 2, t: '<b>ผู้ตรวจรับ</b> — ชื่อผู้ที่ล็อกอิน (ระบบบันทึกเป็นผู้ตรวจรับ)' },
            { m: 3, t: '<b>สถานะ</b> — รอตรวจรับ (แสดงทุกวันที่) / ตรวจรับแล้ว / ทั้งหมด (เลือกช่วงวันที่ได้) และกรองตามเช็คชีต' },
            { m: 4, t: '<b>รายการกลุ่ม</b> (ซ้าย) — เช็คชีต × วันที่ จำนวนใบ และจำนวนที่รอ กดเพื่อดูใบงานทางขวา' },
            { m: 5, t: '<span class="kbd">ตรวจรับทั้งกลุ่ม N ใบ</span> — ตรวจรับทุกใบที่รอในกลุ่ม เซ็นครั้งเดียว' },
            { m: 6, t: '<span class="kbd">ดูใบงาน</span> — ดูผลตรวจ รูป และลายเซ็นช่างก่อนตัดสินใจ' },
            { m: 7, t: '<span class="kbd">ส่งกลับ</span> — ให้ช่างแก้ไขใบนี้ (หัวข้อ 3)' },
            { m: 8, t: '<span class="kbd">ตรวจรับ</span> — ตรวจรับเฉพาะใบนี้' }
        ] },
        { title: '2. ลงลายมือชื่อตรวจรับ', shot: 'pm_approve_sign', steps: [
            { m: 1, t: 'ตรวจชื่อกลุ่มและจำนวนใบที่จะตรวจรับ' },
            { m: 2, t: '<b>ลายมือชื่อผู้ตรวจรับ</b> (จำเป็น) — เซ็นด้วยนิ้วหรือเมาส์' },
            { m: 3, t: '<span class="kbd">ล้าง</span> — เซ็นใหม่' },
            { m: 4, t: '<b>หมายเหตุ</b> (ไม่บังคับ)' },
            { m: 5, t: 'กด <span class="kbd">ตรวจรับ</span> — งานนับเป็นทำเสร็จ และไปรอประเมินในแท็บประเมิน PM' }
        ] },
        { title: '3. ส่งกลับแก้ไข', shot: 'pm_approve_return', steps: [
            { m: 1, t: '<b>ผลที่เกิดขึ้น</b> — ผลบันทึกเดิม รูป และลายเซ็นถูกยกเลิก อะไหล่คืนเข้าสต็อก งานกลับเป็น "ยังไม่ทำ"' },
            { m: 2, t: '<b>สิ่งที่ต้องแก้ไข</b> — อย่างน้อย 5 ตัวอักษร ช่างเห็นข้อความนี้ตอนเปิดใบงาน' },
            { m: 3, t: 'กด <span class="kbd">ส่งกลับ</span> — ช่างบันทึกใหม่ด้วยเลขที่เอกสารเดิม (ระบุแก้ไขครั้งที่)' }
        ] },
        { title: '4. ตรวจรับจากในใบงาน', shot: 'pm_approve_ws', steps: [
            { m: 1, t: '<b>การตรวจรับงาน</b> — อยู่ท้ายใบงานที่บันทึกแล้ว แสดงสถานะ หรือชื่อ วันเวลา และลายเซ็นผู้ตรวจรับเมื่อตรวจรับแล้ว' },
            { m: 2, t: '<span class="kbd">ส่งกลับแก้ไข</span> (เฉพาะผู้ตรวจรับ)' },
            { m: 3, t: '<span class="kbd">ตรวจรับ</span> (เฉพาะผู้ตรวจรับ)' }
        ] },
        { title: 'บนมือถือ: รายการกลุ่ม', shot: 'pm_approve_m', steps: [
            { m: 1, t: '<b>สถานะ</b> — รอตรวจรับ / ตรวจรับแล้ว / ทั้งหมด' },
            { m: 2, t: '<b>เช็คชีต</b>' },
            { m: 3, t: '<b>การ์ดกลุ่ม</b> — แตะเพื่อเปิดใบงานในกลุ่มแบบเต็มจอ' }
        ] },
        { title: 'บนมือถือ: ใบงานในกลุ่ม (เต็มจอ)', shot: 'pm_approve_m_detail', steps: [
            { m: 1, t: '<b>←</b> กลับไปรายการกลุ่ม' },
            { m: 2, t: '<span class="kbd">ดูใบงาน</span>' },
            { m: 3, t: '<span class="kbd">ส่งกลับ</span>' },
            { m: 4, t: '<span class="kbd">ตรวจรับ</span> — เฉพาะใบนี้' },
            { m: 5, t: '<span class="kbd">ตรวจรับทั้งกลุ่ม N ใบ</span> ติดอยู่ด้านล่างจอ' }
        ] },
        { title: 'เปิดใช้ขั้นตรวจรับ (Super Admin)', roles: SUPER, shot: 'settings_pm_record', steps: [
            { t: 'เมนู <b>ตั้งค่าข้อมูล → แผน PM → การบันทึกผล PM</b>' },
            { m: 1, t: '<b>บังคับลายมือชื่อผู้ปฏิบัติงาน</b> — เปิด/ปิด' },
            { m: 2, t: '<b>ต้องให้หัวหน้าช่างตรวจรับงาน</b> — เปิดแล้วงานที่บันทึกใหม่จะเป็น <b>รอตรวจรับ</b>' },
            { m: 3, t: 'จำนวนผู้ตรวจรับ และลิงก์ <b>กำหนดผู้ตรวจรับ</b> (ถ้ายังไม่กำหนด ตรวจรับได้เฉพาะ Super Admin)' },
            { m: 4, t: '<b>วันที่ทำ PM</b> — ใช้วันที่ปัจจุบัน หรือให้ผู้บันทึกเลือกเอง (ในช่วงสัญญา/แผน ไม่เกินวันนี้)' },
            { m: 5, t: 'กด <span class="kbd">บันทึกการตั้งค่า</span>' }
        ] }],
        tips: ['ส่งกลับได้เฉพาะใบที่ยัง<b>รอตรวจรับ</b>', 'งานที่บันทึกไว้ก่อนเปิดขั้นตรวจรับไม่ต้องตรวจรับย้อนหลัง', 'ปิดขั้นตรวจรับขณะยังมีใบรออยู่ — ใบที่รอจะนับเป็น<b>ทำแล้ว</b>ทันที']
    },
    {
        id: 'pm_evaluate', title: 'ประเมินผลงาน PM', perm: 'pm_plan', href: 'pm.php', tab: 'evaluate',
        intro: 'โหมด <b>หน้างาน</b> แท็บ <b>ประเมิน PM</b> — ให้คะแนนงาน PM ที่บันทึกผลแล้ว ตามหัวข้อประเมินที่ตั้งไว้ (คะแนน 1–5) ประเมิน<b>รวมทั้งกลุ่ม</b> (เช็คชีตเดียวกัน วันเดียวกัน) ได้ในครั้งเดียว หรือ<b>รายใบ</b> · แท็บนี้<b>เห็นและใช้ได้เฉพาะ Super Admin และผู้ประเมินที่ผู้ดูแลระบบกำหนด</b> (ผู้ใช้อื่นจะไม่เห็นแท็บ ถ้าเปิดลิงก์มาระบบพาไปหน้า งานที่ต้องทำ)',
        parts: [
        { title: '1. รายการรอประเมิน', shot: 'pm_evaluate', steps: [
            { m: 1, t: '<b>ผู้ประเมิน</b> — ชื่อผู้ที่ล็อกอิน (ระบบบันทึกเป็นผู้ประเมิน)' },
            { m: 2, t: '<b>สถานะ</b> — รอประเมิน / ประเมินแล้ว / ทั้งหมด' },
            { m: 3, t: '<b>ช่วงวันที่</b> (ค่าเริ่มต้น: ต้นเดือนก่อน – วันนี้) และกรองตามเช็คชีต · ด้านขวาบอกจำนวนกลุ่มและใบที่รอประเมิน' },
            { m: 4, t: '<b>รายการกลุ่ม</b> (ซ้าย) — เช็คชีต × วันที่ จำนวนใบ และจำนวนที่<span class="text-amber-700 font-semibold">รอประเมิน</span> (<span class="text-emerald-600 font-semibold">ครบ</span> = ประเมินครบแล้ว) กดเพื่อดูใบงานทางขวา' },
            { m: 5, t: '<span class="kbd">ประเมินทั้งกลุ่ม N ใบ</span> — ให้คะแนนชุดเดียวกับทุกใบที่รอในกลุ่มนี้ (หัวข้อ 2)' },
            { m: 6, t: '<span class="kbd">ดูใบงาน</span> — เปิดใบงานที่บันทึกแล้ว (ผลตรวจ รูป ลายเซ็น) ก่อนตัดสินใจให้คะแนน' },
            { m: 7, t: '<span class="kbd">ประเมิน</span> — ประเมินเฉพาะใบนี้ · ใบที่ประเมินแล้วแสดง <span class="text-emerald-600 font-semibold">★ คะแนนเฉลี่ย</span>' }
        ] },
        { title: '2. หน้าประเมิน', shot: 'pm_eval_batch', steps: [
            { m: 1, t: '<b>ใบงานที่จะประเมิน</b> — ติ๊กออกใบที่ยังไม่ต้องการประเมินในรอบนี้ (เช่น ต้องตรวจเพิ่ม)' },
            { m: 2, t: '<span class="kbd">ดูใบงาน</span> — เปิดใบงานซ้อนบนหน้านี้ กด <b>กลับไปหน้าประเมิน</b> / ✕ / Esc เพื่อกลับ — <b>คะแนนและลายเซ็นที่กรอกไว้ไม่หาย</b>' },
            { m: 3, t: '<span class="kbd">เลือกทั้งหมด</span> / <span class="kbd">ไม่เลือก</span>' },
            { m: 4, t: '<b>ให้ทุกข้อ 5 · 4 · 3</b> — ทางลัดกรอกทุกหัวข้อทีเดียว แล้วค่อยแก้เฉพาะข้อที่ต่างออกไป' },
            { m: 5, t: '<b>คะแนนประเมิน</b> — กด 1–5 ทุกหัวข้อ (5 = ดีมาก · 4 = ดี · 3 = ปานกลาง · 2 = พอใช้ · 1 = ควรปรับปรุง) คะแนนชุดนี้ใช้กับทุกใบที่เลือก' },
            { m: 6, t: '<b>คะแนนเฉลี่ย</b> — คำนวณให้อัตโนมัติ' },
            { m: 7, t: '<b>ข้อเสนอแนะ</b> (ไม่บังคับ)' },
            { m: 8, t: '<b>ลายมือชื่อผู้ประเมิน</b> — เซ็นครั้งเดียวใช้กับทุกใบ' },
            { m: 9, t: '<span class="kbd">บันทึกการประเมิน N ใบ</span> — ติดอยู่ด้านล่างจอ — ถ้ายังให้คะแนนไม่ครบหรือยังไม่เซ็น ระบบจะบอกสิ่งที่ขาด (หัวข้อที่ขาดเป็นกรอบสีแดง) · บันทึกสำเร็จแล้วหน้าต่างปิดเองและรายการอัปเดต' }
        ] },
        { title: '3. ประเมินจากในใบงาน', shot: 'pm_eval_ws', steps: [
            { t: 'เปิดใบงานที่บันทึกแล้ว (เช่น กด <b>ดูใบงาน</b> หรือดูประวัติจากแท็บงานที่ต้องทำ/ปฏิทิน) — ท้ายใบงานมีการ์ด <b>ผลการประเมิน</b>' },
            { m: 1, t: '<b>ยังไม่ได้ประเมิน</b> — สถานะของใบนี้' },
            { m: 2, t: '<span class="kbd">ประเมินใบงานนี้</span> (เฉพาะผู้ประเมิน) — เปิดหน้าประเมินของใบนี้ มีปุ่ม <b>‹ กลับไปใบงาน</b> ด้านบน และบันทึกเสร็จแล้ว<b>กลับมาที่ใบงานพร้อมผลการประเมิน</b>' }
        ] },
        { title: '4. ผลการประเมินในใบงาน', shot: 'pm_eval_result', steps: [
            { m: 1, t: 'ใบที่ประเมินแล้วแสดง <b>คะแนนเฉลี่ย</b> คะแนนรายหัวข้อ ข้อเสนอแนะ ชื่อผู้ประเมิน วันที่ประเมิน และลายเซ็น' }
        ] },
        { title: 'บนมือถือ: รายการกลุ่ม', shot: 'pm_evaluate_m', steps: [
            { m: 1, t: '<b>สถานะ</b> — รอประเมิน / ประเมินแล้ว / ทั้งหมด' },
            { m: 2, t: '<b>ช่วงวันที่</b> และเช็คชีต' },
            { m: 3, t: '<b>การ์ดกลุ่ม</b> — แตะเพื่อเปิดใบงานในกลุ่มแบบเต็มจอ' }
        ] },
        { title: 'บนมือถือ: ใบงานในกลุ่ม (เต็มจอ)', shot: 'pm_evaluate_m_detail', steps: [
            { m: 1, t: '<b>←</b> กลับไปรายการกลุ่ม (อยู่ตำแหน่งเดิม)' },
            { m: 2, t: '<span class="kbd">ดูใบงาน</span>' },
            { m: 3, t: '<span class="kbd">ประเมิน</span> — ประเมินเฉพาะใบนี้' },
            { m: 4, t: '<span class="kbd">ประเมินทั้งกลุ่ม N ใบ</span> ติดอยู่ด้านล่างจอ' }
        ] }],
        tips: ['ใบงานหนึ่งใบประเมินได้ครั้งเดียว — ตรวจใบงานให้เรียบร้อยก่อนกดบันทึก', 'ถ้าขึ้นแถบเตือน <b>ยังไม่ได้กำหนดผู้ประเมิน</b> ให้ผู้ดูแลระบบกำหนดที่ <b>ตั้งค่าข้อมูล → การประเมินผล PM → ผู้ประเมิน PM</b> (บท <b>อะไหล่ คลังสินค้า ผู้อนุมัติ PR และผู้ประเมิน/ตรวจรับ PM</b>)', 'หัวข้อที่ใช้ให้คะแนนตั้งได้ที่ <b>ตั้งค่าข้อมูล → การประเมินผล PM → รายการหัวข้อประเมิน</b>', 'ประเมินทีละมาก ๆ ระบบส่งทีละ 50 ใบและแสดงความคืบหน้า ใบที่ไม่สำเร็จจะบอกเหตุผลในรายการ']
    },
    {
        id: 'pm_schedule', title: 'ตารางแผน PM (รายปี / รายเดือน / รายสัปดาห์)', perm: 'pm_plan', href: 'pm.php', tab: 'schedule',
        intro: 'โหมด <b>จัดการแผน</b> แท็บแรก — ดูแผน PM ทุกเครื่องในตารางเดียว (ดูอย่างเดียว) จัดกลุ่มตามเช็คชีต แสดงทีละ 50 แผน',
        parts: [
        { title: 'มุมมองรายปี', shot: 'pm_schedule', steps: [
            { m: 1, t: '<b>เลือกมุมมอง</b> — รายปี / รายเดือน / รายสัปดาห์' },
            { m: 2, t: '<b>เลือกปี</b> ตามช่วงสัญญา' },
            { m: 3, t: '<b>ค้นหา</b> เครื่อง รหัส เช็คชีต หรือที่ตั้ง' },
            { m: 4, t: '<b>เช็คชีต</b> — ดูเฉพาะเช็คชีตที่เลือก (ตัวเลข = จำนวนแผน)' },
            { m: 5, t: '<b>สถานะ</b> — มีงานเลยกำหนด / รอดำเนินการ / ทำครบแล้ว / มีงานในช่วงนี้ (นับเฉพาะช่วงที่ดูอยู่)' },
            { m: 6, t: '<span class="kbd">คอลัมน์</span> — เลือกแสดงความถี่ รอบถัดไป แจ้งเตือนล่วงหน้า ระบุวัน เริ่มแผน ที่ตั้ง' },
            { m: 7, t: '<b>เลยกำหนด N แผน</b> — กดเพื่อกรองเฉพาะแผนที่มีงานค้างทันที' },
            { m: 8, t: '<span class="kbd">Export Excel</span> — ส่งออก<b>ทุกแผน</b>ตามมุมมองและตัวกรองที่เลือก (รายปีเป็นรูปแบบเดียวกับ Template นำเข้า) · ปุ่มขวาสุด = ขยายเต็มจอ' },
            { m: 9, t: '<b>ตาราง</b> — แถวสีเทาคือชื่อเช็คชีต (จำนวนแผน · แผนที่ค้าง) เดือนละ 4 ช่อง: ○ รอดำเนินการ <span class="text-emerald-600">●</span> ทำแล้ว <span class="text-red-600">●</span> เลยกำหนด ตัวเลข = จำนวนครั้งในช่อง ช่องสีชมพูคือสัปดาห์นี้' },
            { m: 10, t: '<b>แบ่งหน้า</b> — 50 / 100 / 200 แผนต่อหน้า' }
        ] },
        { title: 'มุมมองรายเดือน / รายสัปดาห์ (ช่องละ 1 วัน)', shot: 'pm_schedule_month', steps: [
            { m: 1, t: '<b>รายเดือน</b> แสดงวันที่ 1 ถึงสิ้นเดือน / <b>รายสัปดาห์</b> แสดงวันจันทร์ถึงอาทิตย์' },
            { m: 2, t: 'กด <span class="kbd">‹</span> <span class="kbd">›</span> เพื่อเลื่อนเดือน/สัปดาห์' },
            { m: 3, t: 'กด <span class="kbd">วันนี้</span> เพื่อกลับมาช่วงปัจจุบัน' },
            { m: 4, t: 'เริ่มต้นแสดงเฉพาะ <b>แผนที่มีงานในช่วงนี้</b> — เปลี่ยนเป็น "ทุกสถานะ" เพื่อดูทุกแผน' }
        ] }],
        tips: ['ต้องการแก้แผน ให้ไปที่แท็บ <b>จัดการแผน PM</b>', 'ดูรายเดือนเมื่ออยากรู้ว่าวันไหนมีงานบ้าง ดูรายปีเมื่ออยากเห็นภาพรวมทั้งปี']
    },
    {
        id: 'pm_plan', title: 'จัดการแผน PM', perm: 'pm_plan', href: 'pm.php', tab: 'plan',
        intro: 'แผน PM คือการผูก <b>เครื่องจักร + เช็คชีต + ความถี่</b> เข้าด้วยกัน ระบบจะสร้างกำหนดการในปฏิทินให้อัตโนมัติจนถึงวันสิ้นสุดสัญญา',
        parts: [
        { title: 'รายการแผน PM', shot: 'pm_plan', steps: [
            { m: 1, t: '<span class="kbd">คำนวณแผนใหม่</span> — สร้างกำหนดการล่วงหน้าทั้งหมดใหม่จนถึงวันสิ้นสุดสัญญา (ใช้หลังแก้วันหยุดหรือแก้แผนหลายรายการ)' },
            { m: 2, t: '<span class="kbd">เพิ่มแผน PM</span> — สร้างแผนใหม่ (ดูขั้นตอนด้านล่าง)' },
            { m: 3, t: '<b>ค้นหา</b> เครื่องจักร รหัส S/N เช็คชีต หรือประเภท' },
            { m: 4, t: '<b>สถานะ</b> — ทั้งหมด / ใช้งาน / <span class="text-red-600 font-semibold">มีงานค้าง</span> (เรียงแผนที่ค้างมากสุดก่อน) / ปิด' },
            { m: 5, t: '<span class="kbd">ตัวกรอง</span> — ประเภทเครื่องจักร และเช็คชีต' },
            { m: 6, t: '<b>รอบถัดไป</b> — วันที่ต้องทำครั้งถัดไป พร้อมป้าย <span class="text-red-600 font-semibold">ค้าง N รอบ</span> หรือ "อีก N วัน"' },
            { m: 7, t: '<b>สวิตช์สถานะ</b> — เปิด/ปิดใช้งานแผนโดยไม่ต้องลบ' },
            { m: 8, t: '<b>จัดการ</b> — 📄 รายงานรายเดือน/รายวัน ✎ แก้ไข / รายละเอียด (วันเริ่ม ผู้สร้าง ความถี่ การแจ้งเตือน ระบุวัน) 🗑 ลบแผน (ลบกำหนดการของแผนด้วย)' }
        ] },
        { title: 'ตัวกรอง', shot: 'pm_plan_filter', steps: [
            { m: 1, t: '<b>ประเภทเครื่องจักร</b> — ตัวเลขในวงเล็บคือจำนวนแผน' },
            { m: 2, t: '<b>เช็คชีต</b> — กด <b>ล้างตัวกรอง</b> เพื่อดูทั้งหมด' }
        ] },
        { title: 'บนมือถือ', shot: 'pm_plan_m', steps: [
            { m: 1, t: '<b>ค้นหา</b>' },
            { m: 2, t: '<b>สถานะ</b> — ทั้งหมด / ใช้งาน / มีงานค้าง / ปิด (ปัดไปทางซ้ายถ้าเห็นไม่ครบ)' },
            { m: 3, t: '<b>ตัวกรอง</b> — ประเภทเครื่องจักรและเช็คชีต' },
            { m: 4, t: 'แต่ละแผนเป็นการ์ด — เครื่อง เช็คชีต <b>รอบถัดไป</b> (ค้างกี่รอบ) และความถี่' },
            { m: 5, t: '<b>สวิตช์</b> เปิด/ปิดใช้งานแผน' },
            { m: 6, t: 'ปุ่ม 📄 รายงาน ✎ แก้ไข 🗑 ลบ' }
        ] },
        { title: 'สร้างแผน PM ใหม่ — ขั้นที่ 1 เลือกข้อมูลพื้นฐาน', shot: 'pm_plan_add', steps: [
            { m: 1, t: '<b>ขั้นที่ 1 เลือกข้อมูลพื้นฐาน</b> — ขั้นที่กำลังทำอยู่จะเป็นวงกลมสีน้ำเงิน' },
            { m: 2, t: '<b>ขั้นที่ 2 ตั้งค่าเช็คชีต</b> — กำหนดความถี่และการแจ้งเตือนของแต่ละเช็คชีต' },
            { m: 3, t: '<b>ขั้นที่ 3 กำหนดวันเริ่มทำ</b> — เลือกเครื่องและวันเริ่มต้น (กด <span class="kbd">ย้อนกลับ</span> เพื่อแก้ขั้นก่อนหน้าได้)' },
            { m: 4, t: 'เลือก <b>ประเภทเครื่องจักร</b> — ขั้นที่ 3 จะแสดงเครื่องทุกเครื่องของประเภทนี้' },
            { m: 5, t: 'ติ๊ก <b>เช็คชีต</b> ที่ตรงกับประเภทเครื่อง (เลือกได้มากกว่า 1) แล้วกด <span class="kbd">ถัดไป</span>' }
        ] },
        { title: 'ขั้นที่ 2 ตั้งค่าเช็คชีต', shot: 'pm_plan_add2', steps: [
            { m: 1, t: 'แต่ละแถวคือเช็คชีตที่เลือกไว้ในขั้นที่ 1' },
            { m: 2, t: '<b>ความถี่</b> — เช่น ทุกวัน / ทุก 7 วัน / ทุก 30 วัน / ระบุวันในสัปดาห์ / ระบุวันที่ของทุกเดือน' },
            { m: 3, t: '<b>การแจ้งเตือน</b> — เวลาที่ระบบแจ้งเตือนก่อนถึงงาน (ตัวเลือกขึ้นกับความถี่)' },
            { t: '<b>ระบุวัน</b> — ติ๊กวันที่ต้องทำ เฉพาะความถี่ที่ต้องระบุวัน ความถี่อื่นจะขึ้นว่า "ไม่ต้องระบุวัน"' },
            { m: 4, t: 'กด <span class="kbd">ถัดไป</span> (ย้อนกลับไปแก้ขั้นที่ 1 ได้)' }
        ] },
        { title: 'ขั้นที่ 3 กำหนดวันเริ่มทำ', shot: 'pm_plan_add3', steps: [
            { m: 1, t: 'แสดงเครื่องจักรทุกเครื่องของประเภทที่เลือก' },
            { m: 2, t: 'คอลัมน์สีฟ้าทางขวาคือเช็คชีตแต่ละชุด — ใส่ <b>วันเริ่มทำ</b> ของแต่ละเครื่อง (พิมพ์ YYYY-MM-DD หรือดับเบิลคลิกเพื่อเปิดปฏิทิน) เครื่องที่ไม่ใส่วันจะไม่ถูกสร้างแผน' },
            { m: 3, t: '<span class="kbd">ขยายเต็มจอ</span> เมื่อมีเครื่องจำนวนมาก' },
            { m: 4, t: 'กด <span class="kbd">บันทึกแผน PM</span> ระบบจะสร้างกำหนดการในปฏิทินจนถึงวันสิ้นสุดสัญญา' }
        ] }],
        tips: ['ต้องมีเช็คชีตก่อนจึงจะสร้างแผนได้ — สร้างที่แท็บ <b>สร้างเช็คชีต</b>', 'ตั้งวันหยุดในแท็บ <b>จัดการวันหยุด</b> ก่อนสร้างแผน ระบบจะเลื่อนงานที่ตรงวันหยุดให้อัตโนมัติ']
    },
    {
        id: 'pm_checksheet', title: 'สร้างเช็คชีต', perm: 'pm_plan', href: 'pm.php', tab: 'checksheet',
        intro: 'เช็คชีตคือแบบฟอร์มตรวจสอบ กำหนดว่าต้องตรวจจุดไหน มาตรฐานเท่าไร และต้องถ่ายรูปหรือไม่ ใช้ซ้ำได้กับเครื่องประเภทเดียวกันทุกเครื่อง หน้าแรกเป็นรายการเช็คชีต กดสร้าง/แก้ไขเพื่อเปิดหน้าแก้ไข',
        parts: [
        { title: 'รายการเช็คชีต', shot: 'pm_checksheet', steps: [
            { m: 1, t: '<span class="kbd">สร้างเช็คชีต</span> — เปิดหน้าสร้างเช็คชีตใหม่' },
            { m: 2, t: '<b>ค้นหา</b> ชื่อเช็คชีตหรือเลขที่เอกสาร' },
            { m: 3, t: '<b>ประเภทเครื่องจักร</b> — กรองตามประเภท' },
            { m: 4, t: '<b>ไฟล์แนบ</b> — กด <b>รูป N</b> หรือ <b>เอกสาร N</b> เพื่อดูภาพจุดตรวจสอบและคำแนะนำในการทำงาน' },
            { m: 5, t: '👁 <b>ดูรายละเอียด</b> — จุดตรวจ อะไหล่ และไฟล์ทั้งหมด' },
            { m: 6, t: '✎ <b>แก้ไข</b>' },
            { m: 7, t: '⧉ <b>คัดลอก</b> — ทำเช็คชีตใหม่จากของเดิม (รวมไฟล์แนบ)' },
            { m: 8, t: '🗑 <b>ลบ</b> — ระบบเตือนถ้ามีแผน PM ใช้เช็คชีตนี้อยู่ (ดูจำนวนได้ที่คอลัมน์ <b>ใช้ในแผน</b>)' }
        ] },
        { title: 'ดูไฟล์แนบ', shot: 'pm_checksheet_files', steps: [
            { m: 1, t: '<b>ภาพจุดตรวจสอบ</b> — กดที่รูปเพื่อเปิดภาพเต็ม' },
            { m: 2, t: '<b>คำแนะนำในการทำงาน / WI</b> — กดเพื่อเปิดหรือดาวน์โหลดไฟล์' }
        ] },
        { title: 'บนมือถือ', shot: 'pm_checksheet_m', steps: [
            { m: 1, t: '<span class="kbd">สร้างเช็คชีต</span> เต็มความกว้างของจอ' },
            { m: 2, t: '<b>ค้นหา</b> และเลือกประเภทเครื่องจักร' },
            { m: 3, t: 'แต่ละเช็คชีตเป็นการ์ด — แตะชื่อเพื่อดูรายละเอียด' },
            { m: 4, t: '📎 <b>ไฟล์แนบ</b> (ตัวเลข = จำนวนไฟล์) — แตะเพื่อดูรูปและเอกสาร' },
            { m: 5, t: '✎ แก้ไข · ⧉ คัดลอก · 🗑 ลบ' }
        ] },
        { title: 'หน้าสร้าง / แก้ไขเช็คชีต — ข้อมูลทั่วไป', shot: 'pm_checksheet_edit', steps: [
            { m: 1, t: '<b>1. ข้อมูลทั่วไป</b> — ชื่อเช็คชีต ประเภทเครื่องจักร วันที่มีผล (ช่องที่มี <b class="text-rose-500">*</b> ต้องกรอก)' },
            { m: 2, t: '<b>เลขที่เอกสาร</b> และ Revision No.' },
            { m: 3, t: '<b>เวลาที่ใช้</b> (นาที) — แสดงให้ช่างเห็นก่อนออกไปหน้างาน' },
            { m: 4, t: '<b>2. จุดตรวจ</b> — ตัวเลขข้างหัวข้อคือจำนวนจุดตรวจ (ดูต่อด้านล่าง)' },
            { m: 5, t: 'กด <span class="kbd">บันทึก</span> (มีทั้งด้านบนและท้ายหน้า) — ลูกศร ← ด้านซ้ายหรือ <b>ยกเลิก</b> เพื่อกลับไปรายการ ถ้ามีการแก้ไขที่ยังไม่บันทึก ระบบจะถามก่อน' }
        ] },
        { title: 'จุดตรวจ อะไหล่ และไฟล์แนบ', shot: 'pm_checksheet_rows', steps: [
            { m: 1, t: '<b>ตารางจุดตรวจ</b> — แถวละ 1 จุด: <b>หมวด</b> (ไม่บังคับ — จุดตรวจที่หมวดเดียวกันอยู่ติดกัน ใบงาน/ใบพิมพ์ขึ้นหัวข้อหมวดคั่นให้) จุดที่ตรวจสอบ มาตรฐาน วิธีตรวจ/เครื่องมือ ข้อปฏิบัติเมื่อผิดปกติ ประเภท (ผ่าน/ไม่ผ่าน หรือ ผ่าน/ไม่ผ่าน/ไม่เกี่ยวข้อง = N/A) รูปภาพประกอบ บังคับถ่ายรูป และค่าที่ต้องวัด (เลื่อนตารางไปทางขวา) — คลิกขวาเพื่อแทรก/ลบแถว' },
            { m: 2, t: 'ใส่จำนวนแล้วกด <b>+ เพิ่มแถว</b> เพื่อเพิ่มจุดตรวจท้ายตาราง' },
            { m: 3, t: '<b>3. อะไหล่ที่ต้องใช้</b> (ไม่บังคับ) — ชื่ออะไหล่และจำนวน' },
            { m: 4, t: '<b>4. ไฟล์แนบ</b> (ไม่บังคับ) — ภาพจุดตรวจสอบสูงสุด 5 รูป และคำแนะนำในการทำงานสูงสุด 5 ไฟล์ ไม่เกิน 5MB ต่อไฟล์' },
            { m: 5, t: '<span class="kbd">นำเข้าจาก Excel</span> — ดึงจุดตรวจจากไฟล์ใบตรวจเช็คของหน่วยงาน (.xlsx .xls .csv) ไม่ต้องพิมพ์ใหม่ (ดูหัวข้อถัดไป)' }
        ] },
        { title: 'นำเข้าจุดตรวจจาก Excel', shot: 'pm_cs_import', steps: [
            { m: 1, t: 'แถบสีฟ้าข้างหัวข้อบอกว่า<b>กำลังแก้ไข/สร้างเช็คชีตไหน</b> (ชื่อ · เลขที่เอกสาร · จำนวนจุดตรวจที่มีอยู่) — ตรวจให้ตรงก่อนนำเข้า · <b>เลือกไฟล์</b> ใบตรวจเช็คของหน่วยงาน — ระบบหาแถวหัวตารางและจับคู่คอลัมน์ให้เอง · ไฟล์มีหลายชีต ระบบเปิด<b>ชีตที่เปิดอยู่ตอนบันทึกไฟล์ครั้งล่าสุด</b>ให้ (ป้าย <span class="text-amber-700 font-semibold">เปิดล่าสุด</span>) — ชื่อชีตที่กำลังดูอยู่ข้างคำว่า ไฟล์ Excel และคลิก<b>แท็บชีต</b>ใต้ตารางไฟล์เพื่อเปลี่ยนชีต (แบบใน Excel)' },
            { m: 2, t: '<b>มุมมอง</b> — วางไฟล์กับตารางจุดตรวจแบบ <b>บน-ล่าง</b> หรือ <b>ซ้าย-ขวา</b> ปุ่มถัดไปคือย่อ/ขยายหน้าต่างเต็มจอ' },
            { m: 3, t: '<b>ซูม</b> ตารางไฟล์ − / + (กดตัวเลข % = 100%) และ ↔ พอดีความกว้าง · กด Ctrl ค้างแล้วหมุนล้อเมาส์ก็ซูมได้' },
            { m: 4, t: '<b>หัวคอลัมน์ A B C …</b> — คอลัมน์ที่จับคู่แล้วมีแถบสีและชื่อชนิด (จุดตรวจ มาตรฐาน วิธีตรวจ …) <b>คลิกเพื่อเปลี่ยนชนิด</b> (หัวข้อถัดไป)' },
            { m: 5, t: '<b>หัวแถว</b> — ติ๊กออกเพื่อไม่นำเข้าแถวนั้น · แถบสีหน้าเลขแถว: <span class="text-amber-600 font-semibold">เหลือง</span> = หัวตาราง <span class="text-slate-500 font-semibold">เทา</span> = หัวข้อหมวด <span class="text-emerald-600 font-semibold">เขียว</span> = นำเข้า · คลิกเลขแถวเพื่อตั้งเป็นแถวหัวตาราง (เมื่อระบบเลือกผิด)' },
            { m: 6, t: '<b>เส้นแบ่ง</b> — ลากเพื่อปรับขนาดสองฝั่ง ดับเบิลคลิกเพื่อกลับเป็นครึ่งต่อครึ่ง (ระบบจำมุมมอง ขนาด และซูมไว้ในเครื่อง)' },
            { m: 7, t: '<b>ตัวเลือก</b> — แยกค่าตัวเลข + หน่วยจากมาตรฐาน (เช่น 380-415 V, ≤ 80 °C) · ใส่ชื่อหมวดนำหน้าจุดตรวจ · หยุดที่ส่วนลงชื่อท้ายฟอร์ม' },
            { m: 8, t: '<b>ตารางจุดตรวจ</b> หน้าตาเดียวกับในเช็คชีต — เลือก <b>ประเภทจุดตรวจ</b> / <b>บังคับถ่ายรูป</b> ที่หัวคอลัมน์เพื่อใช้กับทุกแถว หรือเลือกในแต่ละแถว' },
            { m: 9, t: '✕ ไม่นำเข้าจุดนี้ · ✂ (ชี้แถวแล้วจะเห็น) ไม่นำเข้าตั้งแต่แถวนี้ลงไป — กด <b>คืนทั้งหมด</b> มุมขวาบนของตารางเพื่อเอากลับ' },
            { m: 10, t: '<span class="kbd">ต่อท้ายจุดตรวจเดิม</span> หรือ <span class="kbd">แทนที่จุดตรวจทั้งหมด</span> — แล้วตรวจสอบในตาราง และกด <b>บันทึก</b> เช็คชีต' }
        ] },
        { title: 'เลือกชนิดของคอลัมน์', shot: 'pm_cs_import_menu', steps: [
            { m: 1, t: '<b>ชี้หรือคลิกหัวคอลัมน์</b> — ทั้งคอลัมน์มีแถบสีฟ้า เห็นชัดว่าคอลัมน์นั้นครอบคลุมช่องไหน' },
            { m: 2, t: 'ช่องที่มีข้อความในคอลัมน์มี<b>กรอบสีฟ้า</b> รวมถึงเซลล์รวมที่คลุมคอลัมน์นี้ (เห็นว่ารวมไปถึงคอลัมน์ไหน)' },
            { m: 3, t: '<b>ข้อความในคอลัมน์</b> — ตัวอย่างข้อความที่อยู่ในคอลัมน์นั้นจริง ถ้าขึ้น <span class="text-amber-600">ไม่มีข้อความในคอลัมน์นี้</span> แปลว่าเลือกผิดคอลัมน์' },
            { m: 4, t: '<b>เลือกชนิด</b> — ชนิดหนึ่งใช้ได้คอลัมน์เดียว ถ้าเคยจับคู่กับคอลัมน์อื่นจะบอก <b>ย้ายจาก …</b>' },
            { m: 5, t: '<b>ไม่ใช้คอลัมน์นี้</b> — เช่น ลำดับ ผลตรวจ หมายเหตุ' }
        ] }],
        tips: [
            'หัวคอลัมน์ที่เป็นเซลล์รวมหลายคอลัมน์ (เช่น "มาตรฐาน" รวม 3 ช่อง) — ระบบดึงค่าจากช่องที่มีข้อความในช่วงนั้นให้เอง',
            'ข้อความจุดตรวจที่ยาวต่อลงไปอีกแถว (ช่องมาตรฐานเป็นเซลล์รวมแนวตั้ง) ระบบรวมเป็นจุดตรวจเดียวให้',
            'ระบบจำการจับคู่คอลัมน์ไว้ในเครื่อง — ไฟล์หัวตารางแบบเดิมครั้งต่อไปจะจับคู่ตามที่แก้ไว้',
            '<b>แบ่งหมวดให้อัตโนมัติ</b> — แถวหัวข้อหมวดในไฟล์ (เช่น MONTHLY / QUARTERLY / YEARLY MAINTENANCE) หรือคอลัมน์ที่เลือกเป็น <b>หมวด / อุปกรณ์</b> จะกลายเป็นหมวดของจุดตรวจ (ติ๊ก <b>ใส่ชื่อหมวดนำหน้าจุดตรวจ</b> ถ้าต้องการให้อยู่ในชื่อด้วย)',
            'ใบตรวจที่<b>แต่ละแถวคือเครื่อง</b> และจุดตรวจอยู่ที่หัวคอลัมน์ (เช่น ถังดับเพลิง: Item | Code | Location | เกจวัดน้ำยา: Recharge, Green Zone …) — ระบบเลือก <b>จุดตรวจเป็น: คอลัมน์</b> ให้เอง (หรือกดเลือกที่แถบตารางไฟล์) · <b>คลิกเลขแถว</b>ด้านซ้ายเพื่อบอกว่าแถวหัวตารางไหนคือ จุดตรวจ / หมวด / มาตรฐาน … (ระบบเลือกให้: แถวล่างสุด = จุดตรวจ, แถวกลุ่มด้านบน = หมวด) · <b>คลิกหัวคอลัมน์</b>เพื่อเลือกว่าคอลัมน์ไหนนำเข้า (Item / Code / Location / Remark ไม่นำเข้า) — แถวรายการเครื่องไม่นำเข้า',
            'ไฟล์ .xlsx แสดงหน้าตาเหมือน Excel (สี เส้น เซลล์รวม รูป) ต้องต่ออินเทอร์เน็ตตอนเปิดไฟล์ครั้งแรก · ไฟล์ .xls / .csv แสดงเป็นตารางธรรมดา',
            'ใบตรวจเช็คที่เป็น PDF หรือภาพสแกน ให้ใช้ไฟล์ Excel ต้นฉบับแทน',
            'ถ้าบันทึกแล้วขึ้น <b>บันทึกแล้ว แต่ไม่มีหมวด</b> แปลว่าฐานข้อมูลของเซิร์ฟเวอร์ยังไม่มีช่องเก็บหมวด (บัญชีฐานข้อมูลไม่มีสิทธิ์เพิ่มให้อัตโนมัติ) — ให้ผู้ดูแลเซิร์ฟเวอร์รันไฟล์ <b>sql/2026-10-29_checksheet_section.sql</b> ใน phpMyAdmin ครั้งเดียว จุดตรวจที่บันทึกไว้ไม่หาย แต่ต้องใส่หมวดใหม่'
        ]
    },
    {
        id: 'pm_import', title: 'นำเข้าแผน PM จาก Excel', perm: 'pm_plan', href: 'pm.php', tab: 'import',
        intro: 'สร้างเช็คชีตและแผน PM ทีละมากๆ จากไฟล์ Excel ตารางแผน PM รายปี (Yearly PM Schedule)',
        parts: [{ title: 'ขั้นที่ 1 อ่านไฟล์ และสร้างเช็คชีต', shot: 'pm_import', steps: [
            { m: 1, t: '<span class="kbd">ตั้งค่าจุดตรวจเริ่มต้น</span> — จุดตรวจที่ใส่ให้เช็คชีตใหม่ทุกชุดของหน่วยงานนี้ (ดูหัวข้อถัดไป)' },
            { m: 2, t: '<span class="kbd">ดาวน์โหลดไฟล์ Template สำหรับ Import</span> — กรอกตามรูปแบบนี้ (Name / CODE / Location + เดือนละ 4 สัปดาห์)' },
            { m: 3, t: 'เลือก <b>ไฟล์ Excel (.xlsx)</b>' },
            { m: 4, t: 'เลือก <b>ชีต</b> ที่มีตาราง' },
            { m: 5, t: '<b>ปีของตาราง</b> (ค.ศ.) — ระบบอ่านจากไฟล์ให้ แก้ได้ถ้าไม่ถูก' },
            { m: 6, t: '<b>สรุปผลการอ่านไฟล์</b> — จำนวนเครื่องในไฟล์ พร้อมนำเข้า ไม่พบในระบบ เช็คชีตใหม่/เดิม' },
            { m: 7, t: '<span class="kbd">แก้ไขจุดตรวจ</span> — เพิ่ม/แก้จุดตรวจเฉพาะเช็คชีตนั้นก่อนสร้าง (ติ๊กใช้กับเช็คชีตใหม่ทั้งหมดได้) และแนบภาพจุดตรวจ/คำแนะนำในการทำงานได้ · ในหน้าต่างมีปุ่ม <span class="kbd">นำเข้าจาก Excel</span> ดึงจุดตรวจจากใบตรวจเช็คของเครื่องนั้นทีละเช็คชีต (วิธีใช้เหมือนบท <b>สร้างเช็คชีต</b> หัวข้อ นำเข้าจุดตรวจจาก Excel)' },
            { m: 8, t: 'กด <span class="kbd">สร้างเช็คชีต และไปกำหนดแผน PM</span>' }
        ] },
        { title: 'ตั้งค่าจุดตรวจเริ่มต้น (แยกตามหน่วยงาน)', shot: 'pm_import_defaults', steps: [
            { m: 1, t: 'บอกว่าตอนนี้ใช้ค่าที่หน่วยงานตั้งไว้ หรือค่าเริ่มต้นของระบบ ("ตรวจสอบอุปกรณ์" 1 จุด)' },
            { m: 2, t: '<b>ตารางจุดตรวจ</b> — จุดตรวจ มาตรฐาน วิธีตรวจ การแก้ไขเมื่อผิดปกติ ผลตรวจ ถ่ายรูป ค่าที่วัด หน่วย ค่ามาตรฐาน — <b>วางข้อมูลจาก Excel ได้ทีละหลายแถว</b>' },
            { m: 3, t: '<span class="kbd">+ เพิ่มจุดตรวจ</span> / กด × ท้ายแถวเพื่อลบ' },
            { m: 4, t: '<span class="kbd">นำเข้าจาก Excel</span> — ดึงจุดตรวจจากไฟล์ใบตรวจเช็ค เลือก <b>ต่อท้าย</b> จุดตรวจที่มีอยู่ หรือ <b>แทนที่</b> ทั้งหมด (ปุ่มเดียวกันนี้มีในหน้าต่าง <b>แก้ไขจุดตรวจ</b> ของแต่ละเช็คชีตด้วย) — กด Esc ปิดเฉพาะหน้าต่างนำเข้า จุดตรวจที่แก้ไว้ไม่หาย' },
            { m: 5, t: 'กด <span class="kbd">บันทึกเป็นค่าเริ่มต้น</span> — ใช้กับการนำเข้าครั้งต่อไปทุกครั้ง (มีปุ่ม <b>คืนค่าเริ่มต้นของระบบ</b> เมื่อเคยตั้งไว้)' }
        ] },
        { title: 'ขั้นที่ 2 กำหนดแผน PM (ภาพข้อมูลตัวอย่าง)', shot: 'pm_import_step2', steps: [
            { m: 1, t: '<b>คำแนะนำ</b> — ความถี่และวันที่เริ่มตั้งค่าเริ่มต้นจาก Excel ให้แล้ว (เช่น ห่าง 4 สัปดาห์ = ทุก 30 วัน) ตรวจสอบและกรอกการแจ้งเตือนเพิ่ม' },
            { m: 2, t: '<b>ตาราง</b> — แถวละ 1 เครื่อง + เช็คชีต ช่อง P คือสัปดาห์ที่มีกำหนดใน Excel เลื่อนไปทางขวาเพื่อกรอก <b>ความถี่ แจ้งเตือน ระบุวัน</b> (เช่น จ., พฤ. หรือ 1, 15) และ <b>วันที่เริ่ม</b> ลากมุมเซลล์เพื่อคัดลอกลงแถวถัดไปได้' },
            { m: 3, t: '<span class="kbd">ขยายเต็มจอ</span> เพื่อดูตารางได้กว้างขึ้น' },
            { m: 4, t: 'ด้านซ้ายบอกจำนวนแถวที่พร้อมบันทึก แล้วกด <span class="kbd">บันทึกแผน PM</span> — บันทึกเฉพาะแถวที่กรอกครบ แถวที่เหลือยังอยู่ในตารางให้แก้ต่อ' }
        ] },
        { title: 'ลบแผน PM ที่นำเข้าผิด (Super Admin)', roles: SUPER, shot: 'pm_import_delete', steps: [
            { t: 'กดปุ่มสีแดง <span class="kbd">ลบแผนที่นำเข้าผิด</span> มุมขวาบนของกล่อง <b>นำเข้าแผน PM จาก Excel</b> — หน้าต่างนี้เปิดทับหน้าจอ ระบบโหลดรายการล่าสุดทุกครั้งที่เปิด' },
            { m: 1, t: '<b>หัวหน้าต่าง</b> — หน่วยงานที่กำลังจัดการ (การนำเข้า 1 ครั้งมักมี 2 แถว: <b class="text-violet-700">สร้างเช็คชีต</b> และ <b class="text-sky-700">บันทึกแผน PM</b>)' },
            { m: 2, t: '✕ ปิดหน้าต่าง (หรือกด Esc / คลิกพื้นหลัง) · ปุ่ม <b>โหลดใหม่</b> อยู่ข้างกัน' },
            { m: 3, t: '<b>เมื่อกดลบ ระบบจะ</b> — อ่านก่อนลบทุกครั้ง: ลบงานตามประเภทและแบบที่เลือก, ลบงานที่ทำแล้วจะลบใบงาน/ผลตรวจ/รูป/ลายเซ็น และคืนสต็อกอะไหล่, <b>ไม่ลบเช็คชีต</b>' },
            { m: 4, t: '<b>ขั้นที่ 1</b> ติ๊กแถว (รอบการนำเข้า) ที่ผิด — ดูวันเวลา ผู้สร้าง ตัวอย่างเช็คชีต และจำนวนแผน/งาน' },
            { m: 5, t: '<b>ขั้นที่ 2</b> เลือกประเภทเครื่องจักรที่จะลบ (ค่าเริ่มต้นทุกประเภท)' },
            { m: 6, t: '<b>ลบงานแบบไหน</b> — เฉพาะงานที่ยังไม่ทำ (แนะนำ) / เฉพาะงานที่ทำแล้ว / ทั้งหมด' },
            { m: 7, t: '<span class="kbd">ตรวจสอบก่อนลบ</span> — แถบล่างนี้อยู่กับที่เสมอ บอกจำนวนที่จะลบ/คงไว้ ระบบสรุปให้ดูก่อน แล้วต้องพิมพ์คำว่า <b>ลบ</b> เพื่อยืนยัน (ลบแล้วกู้คืนไม่ได้)' }
        ] }],
        blocks: [
            { icon: 'file-badge', title: 'ข้อมูลเช็คชีตที่ระบบกำหนดให้', text: 'เช็คชีตใหม่จากการนำเข้าได้เลขที่เอกสาร <b>CS-ปีเดือน-ลำดับ</b> (เช่น CS-202610-001 เรียงต่อกันในหน่วยงาน), Revision <b>00</b>, วันที่มีผล = <b>วันที่นำเข้า</b> และเวลาที่ใช้ <b>60 นาที</b> — แก้ไขได้ที่แท็บสร้างเช็คชีต' },
            { icon: 'circle-alert', title: 'เครื่องที่ "ไม่พบในระบบ"', text: 'รหัสใน Excel ไม่ตรงกับทะเบียนเครื่องจักร — ลงทะเบียนเครื่องหรือแก้รหัสในไฟล์ก่อน แล้วนำเข้าใหม่' }
        ]
    },
    {
        id: 'pm_postpone', title: 'เลื่อนแผน PM', perm: 'pm_plan', href: 'pm.php', tab: 'postpone',
        intro: 'ใช้เมื่อทำงานตามวันที่กำหนดไม่ได้ เช่น เครื่องไม่พร้อม หรือพื้นที่ไม่ว่าง เลื่อนได้หลายรายการแล้วบันทึกครั้งเดียว ระบบเก็บประวัติการเลื่อนทุกครั้ง',
        parts: [{ shot: 'pm_postpone', steps: [
            { m: 1, t: '<b>เดือน / ปี</b> ของวันที่แผนเดิม กด <span class="kbd">เดือนนี้</span> เพื่อกลับมาเดือนปัจจุบัน' },
            { m: 2, t: '<b>ค้นหา</b> เครื่องจักร รหัส หรือเช็คชีต' },
            { m: 3, t: '<span class="kbd">ตัวกรอง</span> — เช็คชีต ประเภท สถานที่ หรือ <b>เฉพาะงานเลยกำหนด</b>' },
            { m: 4, t: '<b>วันที่เดิม</b> — พร้อมบอกว่าเลยกำหนดกี่วัน หรืออีกกี่วัน' },
            { m: 5, t: '<b>วันที่ใหม่</b> — คลิกเพื่อเลือกวัน (เลือกวันที่ผ่านมาแล้ว วันหยุด หรือเกินวันสิ้นสุดสัญญาไม่ได้) แถวที่แก้จะเป็นสีฟ้า แถวที่ผิดเงื่อนไขเป็นสีแดงพร้อมเหตุผล' },
            { m: 6, t: '<b>เหตุผลที่เลื่อน</b> — ต้องระบุทุกรายการที่เลื่อน' },
            { m: 7, t: '<b>ประวัติ</b> — กดเพื่อดูว่าเคยเลื่อนเมื่อไร โดยใคร เพราะอะไร (↶ ยกเลิกการแก้ไขแถวนั้น)' },
            { m: 8, t: 'กด <span class="kbd">บันทึกการเลื่อน (N รายการ)</span> — กดได้เมื่อมีการแก้ไข ถ้าเปลี่ยนหน้าหรือตัวกรองก่อนบันทึก ระบบจะถามก่อน' }
        ] },
        { title: 'บนมือถือ', shot: 'pm_postpone_m', steps: [
            { m: 1, t: '<b>เดือน / ปี</b> และ <span class="kbd">เดือนนี้</span>' },
            { m: 2, t: '<b>ค้นหา</b>' },
            { m: 3, t: '<span class="kbd">ตัวกรอง</span>' },
            { m: 4, t: 'แต่ละงานเป็นการ์ด — แตะช่อง <b>วันที่ใหม่</b> เพื่อเลือกวันจากปฏิทินของมือถือ' },
            { m: 5, t: 'พิมพ์ <b>เหตุผลที่เลื่อน</b> — การ์ดที่แก้แล้วมีปุ่ม <b>ยกเลิกการแก้ไข</b> และตัวเลขนาฬิกามุมขวาบนคือจำนวนครั้งที่เคยเลื่อน (แตะเพื่อดูประวัติ)' },
            { m: 6, t: 'ปุ่ม <span class="kbd">บันทึกการเลื่อน (N รายการ)</span> อยู่ท้ายรายการพร้อมการเปลี่ยนหน้า' }
        ] }],
        tips: ['งานที่เลยกำหนดและมีความถี่น้อยกว่า 30 วัน (เช่น ทุกวัน) เลื่อนไม่ได้ — ทำในรอบถัดไปแทน']
    },
    {
        id: 'pm_holiday', title: 'จัดการวันหยุด', perm: 'pm_plan', href: 'pm.php', tab: 'holiday',
        intro: 'กำหนดวันที่ไม่ทำ PM และเลือกว่าถ้างานตรงวันหยุดจะให้ทำอย่างไร ระบบจะตรวจเงื่อนไขนี้ก่อนลงตาราง PM',
        parts: [{ shot: 'pm_holiday', steps: [
            { m: 1, t: '<b>รูปแบบการหยุด</b> — ครั้งเดียว / ทุกปี / ทุกๆวัน (หยุดประจำสัปดาห์ เช่น ทุกวันอาทิตย์)' },
            { m: 2, t: '<b>ระบุวันที่</b> (หรือเลือกวันในสัปดาห์ ถ้าเป็นแบบทุกๆวัน)' },
            { m: 3, t: '<b>การจัดการเมื่อตรงวันหยุด</b> — เลื่อนไป 1 วันทำการถัดไป / เลื่อนมาทำก่อน 1 วันทำการ / หยุดทำ / ไม่หยุดทำ' },
            { m: 4, t: '<b>ชื่อวันหยุด</b> เช่น วันแรงงาน วันปิดปรับปรุง' },
            { m: 5, t: '<b>เปิดใช้งาน</b> — ปิดไว้ได้โดยไม่ต้องลบ' },
            { m: 6, t: 'กด <span class="kbd">เพิ่มรายการ</span>' },
            { m: 7, t: '<b>รายการวันหยุด</b> — แก้ไข ลบ หรือเปิด/ปิดด้วยสวิตช์ในตาราง (กด « เพื่อซ่อนแผงด้านซ้าย)' }
        ] },
        { title: 'บนมือถือ', shot: 'pm_holiday_m', steps: [
            { m: 1, t: '<span class="kbd">เพิ่ม/จัดการ</span> — เปิดแผงฟอร์มเพิ่มวันหยุด (ช่องเดียวกับบนคอมพิวเตอร์)' },
            { m: 2, t: 'วันหยุดแต่ละรายการเป็นการ์ด — รูปแบบการหยุด ชื่อ และ<b>การจัดการเมื่อตรงวันหยุด</b>' },
            { m: 3, t: '<b>สวิตช์เปิดใช้งาน</b> · ✎ แก้ไข · 🗑 ลบ' }
        ] }],
        tips: ['แก้วันหยุดแล้ว ให้กด <b>คำนวณแผนใหม่</b> ในแท็บจัดการแผน PM เพื่อให้กำหนดการที่สร้างไว้แล้วปรับตาม']
    },
    {
        id: 'pm_report', title: 'รายงาน PM (ส่งมอบให้หน่วยงาน)', perm: 'pm_plan', href: 'pm.php', tab: 'report',
        intro: 'โหมด <b>จัดการแผน</b> แท็บ <b>รายงาน PM</b> — ตัวช่วยออกเอกสารส่งมอบงาน PM ให้หน่วยงาน มี 3 รูปแบบ: <b>PM History</b> (1 แถวต่อใบงาน), <b>รายงานสรุป</b> และ <b>รายงานรายเครื่อง</b> (แนบใบงานเต็มได้) · พิมพ์ / Save PDF หรือดาวน์โหลด Excel · บนจอคอมแท็บนี้พอดีความสูงจอ ตารางเลื่อนดูภายในกล่อง',
        parts: [
        { title: '1. ขั้นตอนในแท็บ', shot: 'pm_report', steps: [
            { m: 1, t: '<b>ตัวกรอง</b> — ปุ่มลัด เดือนนี้ / เดือนก่อน / ไตรมาสนี้ / ปีนี้ หรือกำหนดวันเอง (อิง<b>วันที่ตามแผน PM</b>) · กรองประเภทเครื่อง / เช็คชีต แล้วกด <span class="kbd">แสดงข้อมูล</span>' },
            { m: 2, t: '<b>① เลือกรูปแบบรายงาน</b> — การ์ดบอกจำนวนใบงาน/เครื่อง และจำนวนหน้าโดยประมาณ (ระบบจำรูปแบบที่เลือกล่าสุดไว้)' },
            { m: 3, t: '<b>② ตรวจสอบข้อมูล</b> — ส่วนนี้เปลี่ยนตามรูปแบบที่เลือก (PM History แสดงตัวอย่าง 6 แถวแรก)' },
            { m: 4, t: '<b>สิ่งที่จะได้</b> — สรุปเนื้อหาและจำนวนหน้าโดยประมาณ' },
            { m: 5, t: '<b>พิมพ์ / Save PDF</b> — เปิดหน้าพิมพ์ในหน้าต่างใหม่ (ข้อมูลเยอะให้แบ่งไฟล์ ดูหัวข้อ 3)' },
            { m: 6, t: '<span class="kbd">ดาวน์โหลด Excel</span> — PM History ได้ชีตเดียวคอลัมน์เดียวกับหน้าพิมพ์ · รายงานสรุป/รายเครื่องได้ 8 ชีต (สรุป รายเครื่อง รายการ PM จุดไม่ผ่าน สรุปอะไหล่ อะไหล่รายครั้ง ผลประเมิน เลื่อนแผน) ทุกชีตกรองหัวตารางได้' }
        ] },
        { title: '2. รายงานสรุป', shot: 'pm_report_summary', steps: [
            { m: 1, t: 'เลือกการ์ด <b>รายงานสรุป</b>' },
            { m: 2, t: '<b>หัวข้อในเอกสาร</b> — ติ๊กเลือกหัวข้อที่ต้องการ ตัวเลขในวงเล็บคือจำนวนรายการ (เช่น จุดตรวจที่ไม่ผ่าน)' },
            { m: 3, t: '<b>ความคืบหน้าตามประเภทเครื่อง</b> — ตรวจภาพรวมก่อนพิมพ์' },
            { m: 4, t: '<span class="kbd">เปิดหน้าพิมพ์รายงานสรุป</span>' }
        ] },
        { title: '3. รายงานรายเครื่อง และการแบ่งไฟล์', shot: 'pm_report_machine', steps: [
            { m: 1, t: '<b>แนบใบงาน PM เต็มทุกฉบับ</b> ต่อท้ายเครื่องแต่ละเครื่อง (หน้าตาเหมือนใบงานที่พิมพ์ปกติ) และเลือก <b>แนบรูปผลตรวจ</b> ได้' },
            { m: 2, t: '<b>เลือกเครื่อง</b> — ติ๊กเฉพาะเครื่องที่ต้องการ ค้นหาแล้วกด <span class="kbd">เลือก/ไม่เลือกทั้งหมด</span> ได้' },
            { m: 3, t: '<b>แบ่งไฟล์ละ</b> — ข้อมูลเยอะจะแบ่งเป็นหลายไฟล์ให้เปิดและพิมพ์ได้เร็ว (เช่น 1,600 เครื่อง ไฟล์ละ 30 = 55 ไฟล์) เลือก "ไม่แบ่ง" ถ้าข้อมูลน้อย' },
            { m: 4, t: '<b>ไฟล์ที่ N</b> — ช่วงเครื่องและจำนวนหน้าของไฟล์นี้ กด <span class="kbd">พิมพ์ไฟล์ที่ N</span> (หรือ ‹ › เปลี่ยนไฟล์) · <b>ความคืบหน้า</b> บอกว่าพิมพ์ไปแล้วกี่ไฟล์' },
            { m: 5, t: '<b>เลือกไฟล์</b> — กดตัวเลขเพื่อไปไฟล์นั้น ไฟล์ที่พิมพ์แล้วเป็น<span class="text-emerald-600 font-semibold">สีเขียว</span> · พิมพ์เสร็จระบบเลื่อนไปไฟล์ถัดไปที่ยังไม่พิมพ์ให้เอง' }
        ] },
        { title: '4. หน้าพิมพ์ PM History', shot: 'pm_report_history', steps: [
            { m: 1, t: '<span class="kbd">พิมพ์ / Save PDF</span> — พิมพ์เป็น A4 แนวนอน หัวตารางซ้ำทุกหน้าและมีเลขหน้า (บนจอแสดงเต็มความกว้าง ใช้บนมือถือได้)' },
            { m: 2, t: '<b>ตัวเลขสรุป</b> — ใบงานที่ทำแล้ว / ทำตามแผน / ทำล่าช้า / จุดตรวจไม่ผ่าน / ค่าอะไหล่' },
            { m: 3, t: 'แบ่งกลุ่มตาม<b>เดือนของแผน</b> เมื่อเลือกหลายเดือน' },
            { m: 4, t: '<b>สถานะ</b> — <span class="text-emerald-600 font-semibold">ตามแผน</span> หรือ <span class="text-amber-700 font-semibold">ล่าช้า N วัน</span> (วันที่เข้าทำจริงเทียบกับวันที่ตามแผน)' },
            { m: 5, t: '<b>ผลการตรวจ</b> — ผ่าน / ไม่ผ่าน / N/A พร้อมแถบ % ผ่าน · ท้ายรายงานมีแถวรวมค่าอะไหล่และช่องลงนาม' }
        ] },
        { title: '5. หน้าพิมพ์รายงานสรุป', shot: 'pm_report_summary_print', steps: [
            { m: 1, t: '<b>ภาพรวม</b> — แผนทั้งหมด ทำแล้ว ค้าง ทำตรงตามแผน % จุดตรวจผ่าน คะแนนประเมิน เลื่อนแผน มูลค่าอะไหล่' },
            { m: 2, t: 'แถบสัดส่วน ทำแล้วตามแผน / ทำล่าช้า / ค้าง / ยังไม่ถึงกำหนด' },
            { m: 3, t: 'ตามด้วยสรุปตามประเภทเครื่อง เช็คชีต รายเครื่อง (มี <b>ครั้งก่อนหน้า</b> / <b>ทำล่าสุด</b>) จุดไม่ผ่าน อะไหล่ ผลประเมิน ประวัติเลื่อนแผน และช่องลงนามส่งมอบ' }
        ] },
        { title: '6. หน้าพิมพ์รายงานรายเครื่อง', shot: 'pm_report_machine_print', steps: [
            { m: 1, t: 'เครื่องละ 1 หน้า — รหัสและชื่อเครื่อง (มุมขวาบนบอก "เครื่องที่ X / ทั้งหมด")' },
            { m: 2, t: '<b>ข้อมูลเครื่อง</b> — ประเภท ตำแหน่ง รุ่น/S/N เช็คชีต แผน/ทำแล้ว จุดไม่ผ่าน ครั้งก่อนหน้า และทำล่าสุด' },
            { m: 3, t: '<b>ประวัติการทำ PM ในช่วงนี้</b> — ทุกรอบ: วันที่ตามแผน วันที่ทำจริง สถานะ ผู้ตรวจ ผลตรวจ คะแนนประเมิน (ต่อด้วยจุดไม่ผ่านและอะไหล่ ถ้ามี)' },
            { m: 4, t: '<b>ช่องลงนาม</b> ผู้ดำเนินการ / ผู้ตรวจสอบ / ผู้รับมอบ — ถ้าเลือกแนบใบงาน ใบงานเต็มของเครื่องนี้จะต่อท้ายหน้านี้' }
        ] },
        { title: 'บนมือถือ', shot: 'pm_report_m', steps: [
            { m: 1, t: 'ขั้นตอนเดียวกัน เรียงลงมาเป็นแนวตั้ง — เลือกการ์ดรูปแบบรายงาน แล้วเลื่อนลงไปที่กล่องส่งออก' }
        ] }],
        tips: ['ช่วงข้อมูลอิง<b>วันที่ตามแผน PM</b> — PM History นับเฉพาะใบงานที่บันทึกผลแล้ว', '<b>ทำล่าสุด</b> = วันที่ทำ PM ล่าสุดของเครื่อง (นับถึงวันสุดท้ายของช่วง) · <b>ครั้งก่อนหน้า</b> = ครั้งที่ทำก่อนหน้านั้น ตรงกับ "ทำครั้งล่าสุด" ในใบงานของรอบล่าสุด', 'ผู้ใช้ระดับ Employer ที่ตำแหน่งขึ้นต้นด้วย "ช่าง" ไม่เห็นแท็บนี้ (เหมือนแท็บอื่นในโหมดจัดการแผน)', 'ใน Chrome หน้าพิมพ์เลือก <b>ปลายทาง: บันทึกเป็น PDF</b> และเปิด <b>กราฟิกพื้นหลัง</b> เพื่อให้สีแถบและตารางออกครบ']
    }]
},
{
    id: 'asset', title: 'ข้อมูลอาคารและทรัพย์สิน', icon: 'building-2',
    lessons: [
    {
        id: 'meter', title: 'บันทึกค่ามิเตอร์', perm: 'meter_data', href: 'meter_info.php',
        intro: 'จดค่ามิเตอร์น้ำ ไฟ TOU และแก๊ส ระบบจะคำนวณการใช้ และเตือนเมื่อใช้เกินเกณฑ์',
        parts: [{ shot: 'meter', steps: [
            { m: 1, t: '<b>ประเภทมิเตอร์</b> — มิเตอร์น้ำ / ไฟ / TOU / แก๊ส' },
            { m: 2, t: '<b>ค้นหาและเลือกมิเตอร์</b> จากรายการด้านซ้าย' },
            { m: 3, t: 'เลือกเดือน/ปีที่ต้องการดู กด <span class="kbd">ปัจจุบัน</span> เพื่อกลับมาเดือนนี้' },
            { m: 4, t: 'กด <span class="kbd">เพิ่มบันทึกมิเตอร์</span> เพื่อจดค่าใหม่ (ปุ่มเปลี่ยนชื่อตามประเภทที่เลือก)' },
            { m: 5, t: '<b>สีของแถว</b> — แดง = ใช้เกินเกณฑ์ เขียว = ประหยัดลงจากรอบที่แล้ว กด <b>ดูสูตรคำนวณ</b> เพื่อดูวิธีคิด' }
        ] },
        { title: 'บนมือถือ', shot: 'meter_m', steps: [
            { m: 1, t: '<span class="kbd">เพิ่มบันทึกมิเตอร์</span> อยู่บนสุด — ฟอร์มจะเปิดเต็มจอ' },
            { m: 2, t: '<b>มิเตอร์ที่เลือก</b> — กดชื่อมิเตอร์ (มีลูกศร ▾) เพื่อค้นหาและเปลี่ยนมิเตอร์ แทนรายการด้านซ้ายบนคอมพิวเตอร์' },
            { m: 3, t: 'เลือกเดือน/ปี กด <span class="kbd">ปัจจุบัน</span> เพื่อกลับมาเดือนนี้ ปุ่มสีดำด้านขวาคือพิมพ์รายงาน' },
            { m: 4, t: '<b>คำอธิบายสี</b> อยู่ท้ายรายการ — แดง = เกินเกณฑ์ เขียว = ประหยัดลง' }
        ] },
        { title: 'เพิ่มบันทึกมิเตอร์', shot: 'meter_add', steps: [
            { m: 1, t: 'กดปุ่มเพิ่มบันทึก จะเปิดแผงด้านขวาของมิเตอร์ที่เลือกอยู่' },
            { m: 2, t: 'ใช้ค่าที่อ่านได้จาก <b>หน้าปัดมิเตอร์จริง</b> ทุกครั้ง' },
            { m: 3, t: '<b>วันที่บันทึก</b> แล้วเลือก <b>ช่วงเวลาบันทึก</b> (รอบที่ต้องจด)' },
            { m: 4, t: '<b>เลขมิเตอร์ล่าสุด</b> — ตัวเลขบนหน้าปัด' },
            { m: 6, t: '<b>เริ่มนับใหม่</b> — เลือกให้ตรงกับหน้างาน ในฟอร์มมีตัวอย่างตัวเลขของทุกแบบ' },
            { t: '<b>ปกติ</b> — จดตามปกติ เลขเพิ่มขึ้นจากครั้งก่อน เช่น ครั้งก่อน 1,200 อ่านได้ 1,250 ใช้ไป 50' },
            { t: '<b>หน้าปัดวนรอบ</b> — มิเตอร์ตัวเดิม เลขวิ่งจนสุดหน้าปัดแล้วกลับมาเริ่มใหม่ เช่น ค่าสูงสุดหน้าปัด 1,000,000 ครั้งก่อน 999,900 อ่านได้ 120 ใช้ไป 100 + 120 = 220' },
            { t: '<b>เปลี่ยนมิเตอร์</b> — ถอดตัวเก่าออก ติดตัวใหม่ แล้วกรอก<b>เลขเริ่มต้นของมิเตอร์ใหม่</b> เช่น เริ่มที่ 500 อ่านได้ 520 ใช้ไป 20' },
            { t: 'ระบบไม่ให้บันทึกถ้าเลือก <b>ปกติ</b> แต่เลขน้อยกว่าครั้งก่อน หรือเลือก <b>หน้าปัดวนรอบ</b> แต่เลขไม่ได้ลดลง' },
            { t: '<b>รูปภาพ</b> หน้าปัด (PNG, JPG ไม่เกิน 5MB) และหมายเหตุ' },
            { m: 5, t: 'กด <span class="kbd">บันทึกข้อมูล</span>' }
        ] },
        { title: 'เพิ่มบันทึกมิเตอร์ TOU', shot: 'meter_add_tou', steps: [
            { m: 1, t: '<b>พลังงานไฟฟ้า</b> — Total 010, On Peak 011, Off Peak 012 เป็นเลขสะสม ใส่น้อยกว่าครั้งก่อนไม่ได้ เว้นแต่เลือกเริ่มนับใหม่ · หน่วยที่ใช้ = On Peak + Off Peak' },
            { m: 2, t: '<b>ค่าความต้องการไฟฟ้าสูงสุด</b> (On Peak 031, Off Peak 032) — ใส่น้อยกว่าครั้งก่อนได้ เลือก <b>ปกติ</b> ได้เลย' },
            { m: 3, t: '<b>ค่าความต้องการกำลังฟ้ารีแอ็คทีฟ</b> (On Peak 071, Off Peak 072) — ใส่น้อยกว่าครั้งก่อนได้ เลือก <b>ปกติ</b> ได้เลย' },
            { m: 4, t: '<b>เริ่มนับใหม่</b> — <b>หน้าปัดวนรอบ</b>: ระบบดูแยก On กับ Off เอง ช่องที่เลขลดลงคิดแบบวนรอบ ช่องที่ไม่ลดคิดตามปกติ · <b>เปลี่ยนมิเตอร์</b>: กรอกเลขเริ่มต้นทั้ง On Peak และ Off Peak' },
            { m: 5, t: 'กด <span class="kbd">บันทึกข้อมูล</span>' }
        ] }],
        tips: ['รอบเวลาที่ต้องจดและค่าที่ยอมรับได้ ตั้งโดยผู้ดูแลระบบในเมนู <b>ตั้งค่าข้อมูล → บันทึกมิเตอร์ น้ำ/ไฟ</b>', 'การคิดหน้าปัดวนรอบใช้<b>ค่าสูงสุดหน้าปัด</b> ที่ตั้งไว้ในเมนูเดียวกัน ต้องตั้งให้ตรงกับมิเตอร์จริง']
    },
    {
        id: 'machine', title: 'ข้อมูลอุปกรณ์เครื่องจักร', perm: 'machine_data', href: 'machine_info.php',
        intro: 'ทะเบียนเครื่องจักรและอุปกรณ์ทั้งหมด พร้อม QR Code สำหรับติดที่เครื่อง',
        parts: [{ shot: 'machine', steps: [
            { m: 1, t: '<b>ค้นหา</b> — รหัสครุภัณฑ์ ชื่อ หรือซีเรียล' },
            { m: 2, t: '<span class="kbd">พิมพ์ QR Code</span> — พิมพ์สติกเกอร์ QR ของหลายเครื่องพร้อมกัน' },
            { m: 3, t: '<span class="kbd">ลงทะเบียนเครื่องจักร</span> — เพิ่มเครื่องใหม่' },
            { m: 4, t: '<b>สถานะ</b> — ปกติ / แจ้งซ่อม / ชำรุด / สำรอง' },
            { m: 5, t: '<b>QR Code</b> ของเครื่องนั้น' },
            { m: 6, t: '<b>ประวัติการแจ้งซ่อม</b> ของเครื่อง' },
            { m: 7, t: '<b>แก้ไข</b> ข้อมูลเครื่อง' },
            { m: 8, t: '<b>วันที่ติดตั้ง</b> — กดไอคอนกรองที่หัวคอลัมน์เพื่อเลือกช่วงวันที่ กดชื่อคอลัมน์เพื่อเรียง (เครื่องที่ยังไม่กรอกแสดง "-")' }
        ] },
        { title: 'บนมือถือ', shot: 'machine_m', steps: [
            { t: 'ปุ่มมุมขวาบน: 🖨 <b>พิมพ์ QR Code</b> และ <span class="kbd">+</span> <b>ลงทะเบียนเครื่องจักร</b>' },
            { m: 1, t: '<b>ค้นหา</b> — ปุ่มสีเขียวคือส่งออก Excel' },
            { m: 2, t: '<b>ชิปสถานะ</b> — ทั้งหมด / ปกติ / แจ้งซ่อม / ชำรุด / สำรอง' },
            { m: 3, t: 'แต่ละเครื่องแสดงเป็นการ์ด — <span class="kbd">แก้ไข / ดูข้อมูล</span> (แตะรูปเพื่อดูภาพเครื่อง)' },
            { m: 4, t: '<b>QR Code</b> ของเครื่อง' },
            { m: 5, t: '<b>ประวัติการแจ้งซ่อม</b> ของเครื่อง' }
        ] },
        { title: 'พิมพ์ QR Code ติดเครื่อง', shot: 'machine_print', steps: [
            { t: 'ค้นหา/กรองตารางเครื่องจักรก่อน แล้วกด <span class="kbd">พิมพ์ QR Code</span> — หน้าพิมพ์จะเปิดในแท็บใหม่ เฉพาะเครื่องที่แสดงอยู่ในตาราง' },
            { m: 1, t: '<b>จำนวนเครื่อง และแถบความคืบหน้า</b> — ระหว่างดึงข้อมูลจะเห็นป้ายโครงร่าง (สีเทา) ตามด้วย "กำลังสร้างป้าย 120 / 500" จนขึ้น <b>สร้างป้ายครบ</b>' },
            { m: 2, t: '<b>ขนาดป้าย</b> — กว้าง × สูง (cm) ให้ตรงกับสติกเกอร์ที่ใช้' },
            { m: 3, t: '<b>ขนาด QR Code</b> — เลื่อนเพื่อปรับ (ตัวเลขด้านขวาคือขนาดจริง)' },
            { m: 4, t: '<span class="kbd">สลับเป็นแนวตั้ง</span> / แนวนอน' },
            { m: 5, t: '<span class="kbd">พิมพ์</span> — กดได้เมื่อสร้างป้ายครบแล้ว (ระหว่างสร้างจะขึ้น "กำลังเตรียมป้าย...")' },
            { m: 6, t: '<b>ตัวอย่างป้าย</b> — ชื่อ รหัส S/N หน่วยงาน และสถานที่ ตรวจก่อนพิมพ์' },
            { t: '<b>เครื่องเยอะ (เกิน 200 เครื่อง)</b> — จะมีช่อง <b>แบ่งพิมพ์เป็นชุด</b> เพิ่มขึ้นมา เลือกจำนวนต่อชุด (200 / 500 / 1000 ป้าย) แล้วเลือก <b>ชุดที่ 1 · ป้าย 1–500</b> กด <span class="kbd">พิมพ์ชุดนี้</span> เสร็จแล้วเลือกชุดถัดไปจนครบ' }
        ] },
        { title: 'ลงทะเบียนเครื่องจักร', shot: 'machine_add', steps: [
            { m: 2, t: '<b>รหัสครุภัณฑ์</b> — ระบบสร้าง QR Code จากรหัสนี้ให้ทันที (ดูตัวอย่างด้านซ้าย)' },
            { m: 3, t: '<b>ประเภทเครื่องจักร</b> แล้วกรอกชื่อ ซีเรียล ยี่ห้อ รุ่น บริษัทที่ดูแล' },
            { m: 4, t: '<b>วันที่ติดตั้งเครื่อง</b> และ <b>วันหมดรับประกัน</b> (เว้นว่างได้)' },
            { m: 5, t: '<b>ตำแหน่งติดตั้ง</b> — กดเพื่อเลือก อาคาร → ชั้น → ห้อง' },
            { m: 6, t: '<b>สถานะการใช้งาน</b> — ปกติ / แจ้งซ่อม / ชำรุด / สำรอง' },
            { m: 1, t: '<b>รูปภาพเครื่องจักร</b> สูงสุด 3 รูป' },
            { m: 7, t: '<b>เอกสารแนบเพิ่มเติม</b> — กดเลือกหรือลากไฟล์มาวาง เช่น คู่มือการใช้งาน ใบรับประกัน · ไม่เกิน 10 ไฟล์ต่อเครื่อง ไฟล์ละไม่เกิน 20 MB (PDF, Word, Excel, PowerPoint, JPG/PNG, TXT) · ไฟล์ใหม่ขึ้นแถบเหลือง <b>รอบันทึก</b>' },
            { m: 8, t: 'กด <span class="kbd">บันทึกข้อมูล</span> — ไฟล์ที่แนบหรือลบจะมีผลตอนนี้ ปิดฟอร์มโดยไม่บันทึก = ไม่เปลี่ยน' }
        ] },
        { title: 'ดูวันที่ติดตั้งและเอกสารแนบ', shot: 'machine_docs', steps: [
            { t: 'กดไอคอน <b>ประวัติการแจ้งซ่อม</b> ของเครื่อง' },
            { m: 1, t: '<b>วันที่ติดตั้งเครื่อง</b> — แสดงในหน้าที่เปิดจากการสแกน QR ด้วย' },
            { m: 2, t: '<b>เอกสารแนบ</b> — กดชื่อไฟล์เพื่อเปิด (PDF / รูป เปิดในแท็บใหม่ ไฟล์อื่นดาวน์โหลด) · แก้ไขหรือลบไฟล์ได้ที่ปุ่มแก้ไขเครื่อง' }
        ] }],
        tips: ['ป้าย 500 ใบใช้กระดาษ A4 ประมาณ 24 หน้า (ป้ายขนาดปกติ ~21 ป้ายต่อหน้า) — พิมพ์ทีละชุดช่วยให้เบราว์เซอร์ไม่ค้าง และถ้าเครื่องพิมพ์ติดขัดก็พิมพ์ซ้ำเฉพาะชุดนั้นได้', 'QR Code ในป้ายเป็นภาพเวกเตอร์ ปรับขนาดใหญ่แค่ไหนก็พิมพ์ออกมาคมชัด',
               'เอกสารแนบเปิดได้เฉพาะผู้ที่ล็อกอินในหน่วยงานของเครื่องนั้น — <b>ไม่แสดง</b>ในหน้าที่เปิดจากการสแกน QR · ลบเครื่องจักรแล้ว เอกสารของเครื่องถูกลบด้วย']
    },
    {
        id: 'stock', title: 'จัดการสต็อก', perm: 'stock_manage', href: 'stock.php',
        intro: 'จัดการรายการอะไหล่และวัสดุในแต่ละคลัง อะไหล่ที่ช่างใช้ตอนปิดงานจะเลือกจากสต็อกนี้',
        parts: [{ shot: 'stock', steps: [
            { m: 1, t: '<b>แสดงรายการสินค้าทั้งหมด</b> จากทุกคลัง' },
            { m: 2, t: '<b>คลังสินค้า / ตึก</b> — เลือกคลังเพื่อดูเฉพาะสินค้าในคลังนั้น (ตัวเลข = จำนวนรายการ)' },
            { m: 3, t: '<b>จัดซื้อ</b> — <b>ใบขอซื้อ (PR)</b> รายการใบขออนุมัติจัดซื้อ ดูบท "ใบขอซื้อ (PR)"' },
            { m: 4, t: '<b>รายงาน</b> — รายงานรับเข้า (PO) และรายงานปรับยอด (AD)' },
            { m: 5, t: '<b>ค้นหา</b> รหัสหรือชื่อสินค้า' },
            { m: 6, t: '<span class="kbd">เพิ่มสินค้าใหม่</span>' }
        ] },
        { title: 'บนมือถือ', shot: 'stock_m', steps: [
            { m: 1, t: '<span class="kbd">เพิ่ม</span> — เพิ่มสินค้าใหม่' },
            { m: 2, t: '<b>สินค้าทั้งหมด ▾</b> — กดเพื่อเลือกคลังสินค้า / ตึก, <b>ใบขอซื้อ (PR)</b> หรือรายงานรับเข้า / ปรับยอด' },
            { m: 3, t: '<b>ค้นหา</b> รหัสหรือชื่อสินค้า (ปุ่มสีเขียวคือส่งออก Excel)' },
            { m: 4, t: 'แต่ละสินค้าเป็นการ์ด — <b>คงเหลือ / ทั้งหมด</b> คลัง ราคา และคำเตือนเมื่อต่ำกว่าจุดสั่งซื้อ' },
            { m: 5, t: '<b>ประวัติสินค้า</b> (รับเข้า / เบิกใช้ / ปรับยอด) — สวิตช์ด้านซ้ายใช้เปิด/ปิดการใช้งาน' },
            { m: 6, t: '<b>แก้ไข</b> ข้อมูลสินค้า' }
        ] }],
        tips: ['ปุ่มสวิตช์ในคอลัมน์สถานะใช้เปิด/ปิดการใช้งานสินค้า ไอคอนนาฬิกาคือประวัติการเคลื่อนไหว (รับเข้า / เบิกใช้ / ปรับยอด)', 'ผู้ใช้ที่ <b>ตำแหน่ง</b> เป็น <b>ช่าง</b> (ตั้งที่หน้าตั้งค่าผู้ใช้งาน) <b>ดูข้อมูลสต็อกได้อย่างเดียว</b> — ไม่มีช่องติ๊กเลือกสินค้า จึงใช้ รับเข้า / ปรับยอด / ขอซื้อ ไม่ได้ (ดูและพิมพ์ใบขอซื้อได้)']
    },
    {
        id: 'stock_move', title: 'รับเข้าและปรับยอดสต็อก', perm: 'stock_manage', href: 'stock.php',
        intro: 'เพิ่มหรือแก้จำนวนคงเหลือผ่าน <b>รับเข้า</b> หรือ <b>ปรับยอด</b> เสมอ เพื่อให้มีประวัติตรวจสอบย้อนหลังได้ (การแก้ข้อมูลสินค้าจะไม่เปลี่ยนจำนวนคงเหลือ)',
        parts: [
        { title: 'เลือกสินค้า', shot: 'stock_select', steps: [
            { m: 1, t: 'ติ๊ก <b>วงกลมหน้าสินค้า</b> ที่ต้องการ เลือกได้หลายรายการ' },
            { m: 2, t: '<span class="kbd">รับเข้า</span> — เมื่อมีของเข้าคลัง (จำนวนเพิ่มขึ้น)' },
            { m: 3, t: '<span class="kbd">ปรับยอด</span> — เมื่อนับสต็อกแล้วจำนวนไม่ตรงกับระบบ' },
            { m: 4, t: '<span class="kbd">ขอซื้อ</span> — ออกใบขออนุมัติจัดซื้อจากสินค้าที่เลือก (ดูบท "ใบขอซื้อ (PR)")' }
        ] },
        { title: 'บนมือถือ', shot: 'stock_select_m', steps: [
            { t: 'แตะ<b>วงกลมมุมซ้ายบนของการ์ด</b>เพื่อเลือกสินค้า (การ์ดที่เลือกมีกรอบสีฟ้า)' },
            { m: 1, t: '<b>แถบด้านล่าง</b> บอกจำนวนที่เลือก — กด <b>ยกเลิก</b> เพื่อล้างการเลือก' },
            { m: 2, t: '<span class="kbd">รับเข้า</span>' },
            { m: 3, t: '<span class="kbd">ปรับยอด</span>' },
            { m: 4, t: '<span class="kbd">ขอซื้อ</span>' }
        ] },
        { title: 'ฟอร์มรับสินค้าเข้า', shot: 'stock_receive', steps: [
            { m: 1, t: '<b>เลขที่ใบรับเข้า</b> ระบบออกให้อัตโนมัติ เลือกวันที่รับ แล้วใส่ <b>จำนวน</b> ของแต่ละรายการ' },
            { m: 2, t: '<b>หมายเหตุ</b> (เช่น เลขที่ใบสั่งซื้อ) แล้วกด <span class="kbd">บันทึกข้อมูล</span>' }
        ] },
        { title: 'รายงาน', shot: 'stock_po', steps: [
            { m: 1, t: '<b>รายงานรับเข้า (PO)</b> — ประวัติใบรับเข้าทั้งหมด' },
            { m: 2, t: '<b>รายงานปรับยอด (AD)</b> — ประวัติการปรับยอด' },
            { m: 3, t: 'กดแถบ <b>INVENTORY IN (n)</b> ในคอลัมน์รายการสินค้า เพื่อดูว่าในใบนั้นมีสินค้าอะไร จำนวนเท่าไร' },
            { t: '<b>กรองที่หัวคอลัมน์</b> — กดไอคอนกรอง (≡) ที่หัวคอลัมน์ เลขที่เอกสาร / วันที่ / รายการสินค้า (รหัส ชื่อ หรือคลัง) / หมายเหตุ / ผู้ทำรายการ · กดชื่อคอลัมน์เพื่อเรียงลำดับ' }
        ] }],
        tips: ['ผู้ใช้ที่ <b>ตำแหน่ง</b> เป็น <b>ช่าง</b> (ตั้งที่หน้าตั้งค่าผู้ใช้งาน) <b>ดูข้อมูลสต็อกได้อย่างเดียว</b> — ไม่มีช่องติ๊กเลือกสินค้า จึงใช้ รับเข้า / ปรับยอด / ขอซื้อ ไม่ได้ (ดูและพิมพ์ใบขอซื้อได้)']
    },
    {
        id: 'stock_pr', title: 'ใบขอซื้อ (PR)', perm: 'stock_manage', href: 'stock.php',
        intro: 'ออก <b>ใบขออนุมัติจัดซื้อ</b> จากสินค้าในสต็อก (หรือของที่ยังไม่มีในสต็อก) ระบบออกเลขที่ <b>PR-ปีเดือน-ลำดับ</b> ให้ เช่น PR-6911-0001 (ปี พ.ศ. 69 เดือน 11) ผู้ขอและผู้อนุมัติ<b>ลงนามในระบบ</b>ได้ หรือพิมพ์ไปเซ็นบนกระดาษ',
        parts: [
        { title: '1. เลือกสินค้าที่จะขอซื้อ', shot: 'stock_select', steps: [
            { m: 1, t: 'ที่ <b>แสดงรายการสินค้าทั้งหมด</b> หรือคลังใดก็ได้ ติ๊ก <b>วงกลมหน้าสินค้า</b> ที่ต้องการ — สินค้าเดียวกันที่ติ๊กจากหลายคลังจะรวมเป็นบรรทัดเดียว' },
            { m: 4, t: 'กด <span class="kbd">ขอซื้อ</span> ที่แถบด้านล่าง' },
            { t: 'หรือกด <span class="kbd">สร้างใบขอซื้อ</span> ในเมนูใบขอซื้อ ระบบจะพามาที่รายการสินค้าเพื่อเลือก' }
        ] },
        { title: '2. กรอกใบขอซื้อ', shot: 'stock_pr_form', steps: [
            { m: 1, t: '<b>วันที่เอกสาร</b> และ <b>จัดส่งภายในวันที่</b> (เว้นว่างได้) — เลขที่ (โดยประมาณ) แสดงใต้หัวข้อ เลขจริงออกตอนบันทึก' },
            { m: 2, t: '<b>รายการที่ขอซื้อ</b> — ป้าย <b>ในสต็อก</b> (สีฟ้า) บอกคลัง คงเหลือ และจุดสั่งซื้อ · <b>จำนวน</b> ระบบเติมจำนวนแนะนำ (จุดสั่งซื้อ − คงเหลือ) ให้ แก้ได้ · ใต้แต่ละรายการใส่หมายเหตุรายการได้' },
            { m: 3, t: '<b>🗑</b> — เอารายการนั้นออก' },
            { m: 4, t: 'รายการ <b>นอกสต็อก</b> (การ์ดสีเหลือง) — แก้ชื่อ รหัส หน่วย จำนวนได้ในการ์ด' },
            { m: 5, t: '<b>เพิ่มรายการ</b> — เลือกแท็บ <b>สินค้าในสต็อก</b> (ของที่มีในระบบ) หรือ <b>นอกสต็อก</b> (ของที่ยังไม่มีในระบบ: กรอกชื่อรายการ (จำเป็น) รหัส หน่วย จำนวน แล้วกด <span class="kbd">+ เพิ่ม</span> หรือ Enter)' },
            { m: 6, t: 'แท็บสินค้าในสต็อก: <b>พิมพ์รหัสหรือชื่อ</b> แล้วกดรายการที่ต้องการ (หรือกด Enter เลือกรายการแรก) — เพิ่มต่อได้หลายรายการ' },
            { m: 7, t: '<b>ผู้ขอซื้อ/ขอจ้าง</b> — กรอก<b>ชื่อ-นามสกุล</b> (ระบบเติมชื่อที่ใช้ล่าสุดให้ แก้ได้)' },
            { m: 8, t: '<b>ผู้อนุมัติ</b> — เลือกจากรายชื่อที่ผู้ดูแลระบบตั้งไว้ (มีคนเดียวระบบเลือกให้ หลายคนเลือกคนล่าสุดที่ใช้) หรือ <b>ไม่ระบุ</b> · ช่องนี้ไม่แสดงถ้ายังไม่ได้ตั้งผู้อนุมัติ' },
            { m: 9, t: 'ใส่หมายเหตุ (ถ้ามี) แล้วกด <span class="kbd">บันทึก</span> — ระบบออกเลขที่ สถานะเป็น <b>รออนุมัติ</b> เปิดใบเพื่อลงนามหรือพิมพ์ได้จากเมนูใบขอซื้อ' }
        ] },
        { title: '3. รายการใบขอซื้อ และสถานะ', shot: 'stock_pr_list', steps: [
            { m: 1, t: 'เมนู <b>จัดซื้อ → ใบขอซื้อ (PR)</b>' },
            { m: 2, t: '<span class="kbd">สร้างใบขอซื้อ</span> — ไปที่รายการสินค้าเพื่อเลือก' },
            { m: 3, t: '<b>กรองที่หัวคอลัมน์</b> — กดไอคอนกรอง (≡) ที่หัวคอลัมน์ เช่น วันที่ขอซื้อ (วันที่ / ช่วงวันที่), รายการสินค้า (รหัส/ชื่อ), ผู้ขอซื้อ, สถานะ (รออนุมัติ / อนุมัติ / ยกเลิก) · กดชื่อคอลัมน์เพื่อเรียงลำดับ · ช่องค้นหาด้านบนค้นได้ทั้งเลขที่ ผู้ขอ และชื่อสินค้า' },
            { m: 4, t: 'กดแถบ <b>PURCHASE REQUEST (n)</b> เพื่อดูรายการสินค้าและจำนวนที่ขอในใบนั้น' },
            { m: 5, t: '<b>🖨</b> — เปิดใบในแท็บใหม่ เลือกเองว่าจะ<b>ลงนาม</b>หรือ<b>พิมพ์</b> (หัวข้อ 4) · <b>✎ แก้ไข</b> — แก้วันที่ ผู้ขอ ผู้อนุมัติ หมายเหตุ และรายการ เลขที่เดิม · <b>⊘ ยกเลิก</b> — ต้องระบุเหตุผล' },
            { m: 6, t: '<b>สถานะ</b> — <span class="text-amber-700 font-semibold">รออนุมัติ</span> = ผู้อนุมัติยังไม่ลงนาม · <span class="text-emerald-700 font-semibold">อนุมัติ</span> = ผู้อนุมัติลงนามแล้ว · <span class="text-rose-600 font-semibold">ยกเลิก</span> = เลขที่ขีดฆ่า แสดงเหตุผลในช่องหมายเหตุ (ยังพิมพ์ได้ มีตรา "ยกเลิก")' },
            { m: 8, t: 'ใบที่<b>อนุมัติแล้ว แก้ไขและยกเลิกไม่ได้</b> เหลือปุ่มเปิดใบอย่างเดียว' },
            { m: 7, t: '<span class="kbd">ส่งออก Excel</span> — รายการใบขอซื้อตามตัวกรอง (รายการสินค้า สถานะ และเหตุผลที่ยกเลิก)' }
        ] },
        { title: 'บนมือถือ', shot: 'stock_pr_m', steps: [
            { m: 1, t: 'กด <b>ชื่อหน้า ▾</b> แล้วเลือก <b>ใบขอซื้อ (PR)</b> — ปุ่มข้างช่องค้นหาคือ สร้างใบขอซื้อ และส่งออก Excel' },
            { m: 2, t: '<b>สถานะ</b> — รออนุมัติ / อนุมัติ / ยกเลิก' },
            { m: 3, t: 'รายการสินค้าและจำนวนที่ขอ' },
            { m: 4, t: '<b>✎ แก้ไข</b> · <b>⊘ ยกเลิก</b> (เฉพาะใบที่รออนุมัติ) · <b>🖨</b> เปิดใบเพื่อลงนามหรือพิมพ์' }
        ] },
        { title: '4. เปิดใบ — เลือกลงนามหรือพิมพ์', shot: 'stock_pr_open', steps: [
            { m: 1, t: '<b>สถานะ</b>ของใบ' },
            { m: 2, t: '<span class="kbd">เซ็นผู้ขอซื้อ</span>' },
            { m: 3, t: '<span class="kbd">เซ็นผู้อนุมัติ</span> — ปุ่มเซ็นแสดงเฉพาะช่องที่คุณมีสิทธิ์และยังไม่ได้เซ็น' },
            { m: 4, t: '<span class="kbd">พิมพ์</span> — เปิดหน้าต่างสั่งพิมพ์' },
            { m: 5, t: 'กด <span class="kbd">ลงนาม</span> ในช่องลงนามท้ายใบก็ได้' }
        ] },
        { title: '5. ลงลายเซ็น', shot: 'stock_pr_sign', steps: [
            { m: 1, t: '<b>ชื่อ-นามสกุล</b> — ต้องมีทั้งชื่อและนามสกุล (เว้นวรรคคั่น) · ผู้อนุมัติที่บัญชีมีนามสกุลแล้ว ช่องนี้ล็อกเป็นชื่อในบัญชี' },
            { m: 2, t: '<b>เซ็น</b>ด้วยนิ้วหรือเมาส์' },
            { m: 3, t: '<span class="kbd">ล้าง</span> — เซ็นใหม่' },
            { m: 4, t: '<span class="kbd">บันทึกลายเซ็น</span> — ลายเซ็นและวันที่ขึ้นในใบทันที ผู้อนุมัติเซ็นแล้ว สถานะเป็น <b>อนุมัติ</b>' }
        ] },
        { title: '6. ใบที่ลงนามแล้ว', shot: 'stock_pr_print', steps: [
            { m: 1, t: '<b>เลขที่เอกสาร</b> PR-ปีเดือน-ลำดับ' },
            { m: 2, t: 'วันที่เอกสาร จัดส่งภายในวันที่ ผู้ขอซื้อ และจำนวนรายการ' },
            { m: 3, t: '<b>ตาราง</b> รหัสสินค้า รายการ จำนวน หน่วย หมายเหตุ — มีแถวว่างเติมให้เต็มหน้า A4 (รายการนอกสต็อกไม่มีรหัส)' },
            { m: 4, t: '<b>ช่องลงนาม</b> — ลายเซ็น ชื่อ-นามสกุล และวันที่ลงนาม (ยังไม่เซ็น = เว้นไว้ให้เซ็นบนกระดาษ)' },
            { m: 5, t: '<b>อนุมัติ</b> — แก้ไขและยกเลิกไม่ได้แล้ว' },
            { m: 6, t: '<span class="kbd">ลบลายเซ็น</span> — ลบลายเซ็นผู้อนุมัติ ใบจะกลับเป็น <b>รออนุมัติ</b> (เฉพาะผู้ที่เซ็น หรือ Super Admin)' }
        ] },
        { title: 'เปิดใบบนมือถือ', shot: 'stock_pr_sign_m', steps: [
            { m: 1, t: '<b>สถานะ</b>ของใบ' },
            { m: 2, t: 'รายการแสดงเป็นการ์ด — งานพิมพ์ยังเป็นแบบฟอร์ม A4' },
            { m: 3, t: '<b>เซ็นผู้ขอซื้อ / เซ็นผู้อนุมัติ / พิมพ์</b> อยู่ล่างจอ' }
        ] }],
        table: { title: 'ใครทำอะไรได้', rows: [
            ['สร้างใบขอซื้อ', 'ทุกคนที่เข้าเมนูจัดการสต็อกได้ ยกเว้นตำแหน่งช่าง'],
            ['แก้ไข / ยกเลิกใบ', 'ผู้สร้างใบ หรือผู้ดูแลระบบ — เฉพาะใบที่ <b>รออนุมัติ</b>'],
            ['ลงนามผู้ขอซื้อ', 'ผู้สร้างใบ หรือผู้ดูแลระบบ (ตำแหน่งช่างไม่ได้)'],
            ['ลงนามผู้อนุมัติ', 'คนที่ระบุในใบ · ใบไม่ระบุ = คนใดก็ได้ในรายชื่อผู้อนุมัติ PR · Super Admin เซ็นได้ แต่ชื่อผู้อนุมัติในใบเปลี่ยนเป็นผู้ที่เซ็น'],
            ['ลบลายเซ็น', 'ผู้ที่เซ็นเอง หรือ Super Admin (อนุมัติแล้วต้องลบลายเซ็นผู้อนุมัติก่อน จึงลบของผู้ขอได้)'],
            ['ดู / พิมพ์ / ส่งออก Excel', 'ทุกคนที่เข้าเมนูจัดการสต็อกได้ รวมถึงตำแหน่งช่าง'],
            ['กำหนดรายชื่อผู้อนุมัติ', 'Super Admin — ตั้งค่าข้อมูล → อะไหล่และวัสดุ → ผู้อนุมัติ PR']
        ] },
        tips: ['ชื่อผู้อนุมัติเก็บไว้กับใบ — เปลี่ยนรายชื่อในตั้งค่าภายหลัง ใบที่บันทึกแล้วไม่เปลี่ยน · ใบเก่าที่ไม่เคยเลือกจะแสดงชื่อเมื่อตั้งผู้อนุมัติไว้คนเดียว ถ้ามีหลายคนให้กดแก้ไขใบแล้วเลือก',
               'แก้ไขใบที่ผู้ขอเซ็นไว้แล้ว ลายเซ็นจะถูกล้าง ต้องเซ็นใหม่ · ใบที่ถูกแก้ระหว่างเปิดหน้าเซ็นค้างไว้ ต้องรีเฟรชก่อนลงนาม',
               'แก้ไขใบแล้ว <b>เลขที่เดิม</b> — ถ้าต้องการเลขใหม่ ให้ยกเลิกใบเดิม (ระบุเหตุผล) แล้วสร้างใบใหม่ · เลขที่ของใบที่ยกเลิกจะไม่ถูกนำกลับมาใช้',
               'ขอซื้อของที่ยังไม่มีในสต็อกได้ที่แท็บ <b>นอกสต็อก</b> ในกล่องเพิ่มรายการ — ถ้าจะใช้ประจำ แนะนำให้ <b>เพิ่มสินค้าใหม่</b> เข้าสต็อกก่อน จะได้เห็นคงเหลือและจุดสั่งซื้อ',
               'ใบพิมพ์มี วันที่ / ชื่อหน้า / URL ที่ขอบกระดาษ — เป็นหัวท้ายกระดาษของเบราว์เซอร์ ปิดได้ที่หน้าต่างสั่งพิมพ์ → More settings → เอาติ๊ก <b>Headers and footers</b> ออก',
               'ผู้ใช้ที่ <b>ตำแหน่ง</b> เป็น <b>ช่าง</b> (ตั้งที่หน้าตั้งค่าผู้ใช้งาน) <b>ดูข้อมูลสต็อกได้อย่างเดียว</b> — ไม่มีช่องติ๊กเลือกสินค้า จึงใช้ รับเข้า / ปรับยอด / ขอซื้อ ไม่ได้ (ดูและพิมพ์ใบขอซื้อได้)']
    }]
},
{
    // หน้าจอของผู้แจ้งซ่อม (main2.php) — ผู้แจ้งเห็นบทเหล่านี้ · ผู้ดูแลระบบเห็นด้วย (ไว้แนะนำผู้แจ้ง)
    id: 'reporter', title: 'สำหรับผู้แจ้งซ่อม', icon: 'user-round',
    lessons: [
    {
        id: 'rp_register', title: 'สมัครสมาชิก (ผู้แจ้งซ่อม)', perm: null, reporter: 'self', roles: ADMIN,
        intro: 'ผู้แจ้งซ่อมสมัครบัญชีของตัวเองได้จาก<b>ลิงก์หรือ QR สมัครสมาชิก</b>ที่ผู้ดูแลระบบส่งให้หรือติดประกาศไว้ — มีบัญชีแล้วติดตามงานที่แจ้งทั้งหมด คุยกับช่าง และรับแจ้งเตือนได้',
        parts: [{ shot: 'register_m', dev: 'both', steps: [
            { t: 'สแกน QR สมัครสมาชิก หรือเปิดลิงก์ที่ได้รับ' },
            { m: 1, t: '<b>ชื่อ</b> และนามสกุล — ชื่อนี้จะแสดงเป็นชื่อผู้แจ้งในใบงาน' },
            { m: 2, t: '<b>เบอร์โทรศัพท์</b> — ให้ช่างติดต่อกลับได้ (ใส่ให้อัตโนมัติตอนแจ้งซ่อม)' },
            { m: 3, t: '<b>อีเมล</b> — ต้องเป็นอีเมลที่เปิดอ่านได้จริง ระบบส่งรหัสยืนยันไปที่อีเมลนี้ และใช้รับรหัสเมื่อลืมรหัสผ่าน' },
            { m: 4, t: '<b>ชื่อผู้ใช้</b> สำหรับเข้าสู่ระบบ (เช่น somchai.j) — ภาษาอังกฤษหรือตัวเลข 4–20 ตัว ไม่เว้นวรรค ใช้จุด (.) ขีด (- _) ได้ (เงื่อนไขแสดงใต้ช่อง)' },
            { m: 5, t: '<b>รหัสผ่าน</b> อย่างน้อย 4 ตัวอักษร และยืนยันรหัสผ่าน' },
            { m: 6, t: 'กด <span class="kbd">สมัครสมาชิก</span> — ระบบส่ง<b>รหัสยืนยัน 6 หลัก</b>ไปที่อีเมล (ยังไม่สร้างบัญชีจนกว่าจะยืนยัน)' }
        ] },
        { title: '2. ยืนยันอีเมลด้วยรหัส OTP', shot: 'register_otp_m', dev: 'both', steps: [
            { m: 1, t: 'บอกอีเมลที่ส่งรหัสไป — เปิดอีเมลหัวข้อ <b>[EasyPro] รหัส OTP สำหรับยืนยันอีเมลสมัครสมาชิก (Ref: …)</b> (ไม่เห็น ให้ดูในจดหมายขยะ) รหัสใช้ได้ 10 นาที' },
            { m: 2, t: '<b>รหัสอ้างอิง (Ref)</b> — ใช้รหัสจากอีเมลที่ Ref ตรงกับหน้าจอ (ขอรหัสใหม่แล้ว อีเมลฉบับก่อนใช้ไม่ได้)' },
            { m: 3, t: '<b>รหัสยืนยัน 6 หลัก</b> จากอีเมล — ใส่ผิดได้ 5 ครั้ง' },
            { m: 4, t: 'กด <span class="kbd">ยืนยันและสมัครสมาชิก</span> — สร้างบัญชี เข้าสู่ระบบให้ทันที แล้วเปิดหน้าแจ้งซ่อม' },
            { m: 5, t: '<span class="kbd">ส่งรหัสอีกครั้ง</span> — กดได้หลังนับถอยหลังครบ 60 วินาที (ได้ Ref ใหม่)' },
            { m: 6, t: '<b>‹ แก้ไขข้อมูล / อีเมล</b> — กลับไปแก้อีเมลหรือข้อมูลอื่น (ข้อมูลที่กรอกไว้ยังอยู่)' }
        ] }],
        tips: ['ต้องยืนยันอีเมลก่อนจึงจะได้บัญชี — กันอีเมลพิมพ์ผิด และทำให้ตั้งรหัสผ่านใหม่เองได้เมื่อลืม (ดูบท ลืมรหัสผ่าน)', 'ลิงก์สมัครมีวันหมดอายุ — ถ้าเปิดแล้วขึ้นว่าใช้ไม่ได้ ให้ขอลิงก์ใหม่จากผู้ดูแลระบบ', 'ครั้งต่อไปเข้าสู่ระบบด้วยชื่อผู้ใช้และรหัสผ่านที่ตั้งไว้ — แนะนำให้ติดตั้งแอปบนมือถือ (ดูบท ติดตั้งแอปบนมือถือ และการแจ้งเตือน)']
    },
    {
        id: 'rp_request', title: 'แจ้งซ่อม (หน้าจอผู้แจ้ง)', perm: 'repair_request', reporter: 'self', roles: ADMIN,
        intro: 'หน้าจอของผู้แจ้งซ่อมเป็นแบบเรียบง่าย ใช้บนมือถือได้สะดวก — มีแถบเมนูด้านล่าง 5 ปุ่ม และแบบฟอร์มแจ้งซ่อมเหมือนของเจ้าหน้าที่',
        parts: [
        { title: '1. หน้าแจ้งซ่อม', shot: 'rp_main_m', dev: 'both', steps: [
            { m: 3, t: '<b>แจ้งซ่อม</b> (ปุ่มกลมตรงกลาง) — เปิดแบบฟอร์มแจ้งซ่อม' },
            { m: 5, t: '<b>ชื่อผู้แจ้ง</b> และเบอร์โทร ใส่จากบัญชีให้อัตโนมัติ — แล้วเลือกตำแหน่ง ความเร่งด่วน อธิบายปัญหา แนบรูป/วิดีโอ และกด <span class="kbd">ยืนยันแจ้งซ่อม</span>' },
            { m: 1, t: '<b>ติดตามงาน</b> — ดูงานที่แจ้งทั้งหมดและสถานะ (บทถัดไป)' },
            { m: 2, t: '<b>แชท</b> — คุยกับช่างของแต่ละงาน' },
            { m: 4, t: '<b>ชื่อผู้ใช้</b> — แตะเพื่อเปิดเมนูบัญชี (ดูหัวข้อที่ 3)' },
            { t: 'ปุ่ม <b>สแกน</b> ที่แถบด้านล่าง — ส่องกล้องไปที่ป้าย QR บนเครื่องจักร ระบบเปิดหน้าแจ้งซ่อมที่เลือกเครื่องและสถานที่ไว้ให้' },
            { t: 'ปุ่ม <b>เมนู</b> ที่แถบด้านล่าง — <b>คู่มือ</b> · <b>การแสดงผล</b> (ปรับขนาดตัวอักษร) · ติดตั้งแอป · ออกจากระบบ' }
        ] },
        { title: '2. แจ้งซ่อมสำเร็จ', shot: 'rp_success_m', dev: 'both', steps: [
            { t: 'ได้<b>เลขที่เอกสาร</b>ของงาน — ใช้อ้างอิงเมื่อสอบถาม' },
            { m: 1, t: '<b>QR ติดตามงาน</b> — ใครสแกนก็ดูสถานะงานนี้ได้โดยไม่ต้องเข้าสู่ระบบ' },
            { m: 2, t: '<span class="kbd">คัดลอกลิงก์</span> — คัดลอกลิงก์ติดตามงานไปวางส่งให้ผู้อื่น เช่น หัวหน้า' },
            { m: 3, t: '<span class="kbd">แชร์</span> — ส่งลิงก์ผ่านแอปในเครื่อง เช่น ส่งเข้ากลุ่ม LINE' },
            { m: 4, t: '<span class="kbd">เปิดดูสถานะ</span> — เปิดหน้าติดตามงาน' },
            { m: 5, t: '<span class="kbd">ตกลง</span> — ปิดหน้าต่าง' }
        ] },
        { title: '3. เมนูบัญชี', shot: 'rp_sheet_m', dev: 'both', steps: [
            { m: 1, t: '<span class="kbd">ทดสอบแจ้งเตือน</span> — ตรวจว่าเครื่องนี้รับแจ้งเตือนได้' },
            { m: 2, t: '<b>เปลี่ยนรหัสผ่าน</b> — กรอกรหัสผ่านเดิม รหัสผ่านใหม่ และยืนยัน' },
            { m: 3, t: '<b>อีเมลกู้รหัส</b> — อีเมลสำหรับรับรหัส OTP เมื่อลืมรหัสผ่าน (ดูบท ลืมรหัสผ่าน)' },
            { m: 4, t: '<b>ติดตั้งแอป</b> — ติดตั้ง EasyPro บนหน้าจอโฮม' },
            { m: 5, t: '<b>ออกจากระบบ</b>' }
        ] }]
    },
    {
        id: 'rp_track', title: 'ติดตามงานที่แจ้ง เตือนช่าง และประเมิน', perm: 'repair_request', reporter: 'self', roles: ADMIN,
        intro: 'ปุ่ม <b>ติดตามงาน</b> แสดงงานที่แจ้งไว้ทั้งหมดพร้อมสถานะ — เปิดดูความคืบหน้า เตือนช่างเมื่องานพักนาน และประเมินความพึงพอใจเมื่อซ่อมเสร็จ',
        parts: [
        { title: '1. รายการงานที่แจ้ง', shot: 'my_repairs_m', dev: 'both', steps: [
            { m: 1, t: 'ปุ่ม <b>ติดตามงาน</b> ที่แถบด้านล่าง' },
            { m: 2, t: '<b>ค้นหา</b> ชื่อผู้แจ้ง เลขที่ หรือปัญหาที่พบ' },
            { m: 3, t: '<b>ทั้งหมด</b> / <b>ยังไม่เสร็จ</b> / <b>เสร็จแล้ว</b> / <b>ยกเลิก</b> พร้อมจำนวน' },
            { m: 4, t: 'แตะงานเพื่อดูรายละเอียด — สีแถบซ้ายและป้ายบอกสถานะ: รอดำเนินการ / กำลังดำเนินการ / พักงาน / ซ่อมเสร็จแล้ว · ใต้เส้นประบอก<b>สถานที่</b> ผู้แจ้งและวันที่ และ<b>ชื่อช่าง</b>ที่รับงาน (มุมขวา)' }
        ] },
        { title: '2. งานที่พักไว้ — เหตุผล และเตือนช่าง', shot: 'my_repairs_hold_m', dev: 'both', steps: [
            { m: 2, t: '<b>แถบความคืบหน้า</b> — แจ้งซ่อม → รับเรื่อง → กำลังซ่อม → เสร็จ' },
            { m: 4, t: '<b>งานพักไว้ชั่วคราว — เหตุผล</b> (เช่น รออะไหล่) พร้อมรายละเอียด พักตั้งแต่ และ<b>คาดว่ากลับมาทำ</b> (ถ้าช่างยังไม่ระบุจะบอกไว้)' },
            { m: 3, t: 'งานที่ช่าง<b>พักไว้</b> (เช่น รออะไหล่) กด <span class="kbd">เตือนช่าง</span> ให้ช่างกลับมาติดตามงาน — กดได้วันละ 1 ครั้ง' },
            { m: 1, t: '<b>‹ รายการ</b> — กลับไปรายการงาน' }
        ] },
        { title: '3. ซ่อมเสร็จ — ประเมินความพึงพอใจ', shot: 'my_repairs_eval_m', dev: 'both', steps: [
            { t: 'งานที่ซ่อมเสร็จแสดง <b>ผลการซ่อม</b> และกล่องประเมิน' },
            { m: 1, t: 'แตะ<b>ดาว</b> 1–5' },
            { m: 2, t: '<b>ความคิดเห็นเพิ่มเติม</b> (ไม่บังคับ)' },
            { m: 3, t: '<span class="kbd">ส่งการประเมิน</span> — ประเมินได้งานละ 1 ครั้ง' }
        ] }],
        tips: ['เมื่อช่างรับงาน <b>พักงาน</b> (บอกเหตุผลและวันที่คาดว่ากลับมาทำ) <b>กลับมาดำเนินการ</b> หรือซ่อมเสร็จ จะมีแจ้งเตือนมาที่เครื่อง (ถ้าเปิดการแจ้งเตือนไว้) — แตะแจ้งเตือนเพื่อเปิดหน้าติดตามงานนั้น', 'กดปุ่ม ↻ มุมขวาบนของรายการเพื่อโหลดสถานะล่าสุด']
    },
    {
        id: 'rp_chat', title: 'แชทกับช่าง (หน้าจอผู้แจ้ง)', perm: 'repair_chat', reporter: 'self', roles: ADMIN,
        intro: 'สอบถามหรือแจ้งข้อมูลเพิ่มเติมกับช่างของแต่ละงานได้ในระบบ — คุยได้จนถึง 3 วันหลังปิดงาน',
        parts: [
        { title: '1. แชทในรายละเอียดงาน', shot: 'my_repairs_chat_m', dev: 'both', steps: [
            { t: 'เปิดงานจาก <b>ติดตามงาน</b> แล้วเลื่อนลงมาที่ <b>แชทกับช่าง</b>' },
            { m: 1, t: '<b>ข้อความ</b> — ข้อความของคุณอยู่ด้านขวา ของช่างอยู่ด้านซ้าย พร้อมชื่อและเวลา' },
            { m: 2, t: '<b>พิมพ์ข้อความถึงช่าง</b> แล้วกดส่ง — ช่างได้รับแจ้งเตือนทันที · ใต้ข้อความล่าสุดแสดง <b>✓ ส่งแล้ว</b> / <b>✓✓ อ่านแล้ว</b> เมื่อช่างเปิดอ่าน · ส่งไม่สำเร็จ => กด <b>ส่งอีกครั้ง</b>' },
            { m: 3, t: 'แถบ <b>‹ รายการ</b> ติดอยู่ด้านบนตลอดขณะเลื่อนดูรายละเอียด (เลื่อนลงแล้วแสดงเลขที่งานด้วย) — กดกลับไปรายการงานได้ทันทีไม่ต้องเลื่อนขึ้น' }
        ] },
        { title: '2. รวมแชททุกงาน', shot: 'my_chats_m', dev: 'both', steps: [
            { m: 1, t: 'ปุ่ม <b>แชท</b> ที่แถบด้านล่าง — รวมแชทของทุกงานที่แจ้ง' },
            { m: 2, t: 'แตะแชทเพื่อเปิด — มีแท็บ ทั้งหมด / ยังไม่อ่าน / ยังคุยได้ และช่องค้นหา' }
        ] }]
    },
    {
        id: 'rp_public', title: 'หน้าติดตามงาน (ลิงก์ / QR ไม่ต้องเข้าสู่ระบบ)', perm: null, reporter: 'self', roles: ADMIN,
        intro: 'ลิงก์หรือ QR ติดตามงานที่ได้หลังแจ้งซ่อม เปิดดูสถานะได้โดย<b>ไม่ต้องเข้าสู่ระบบ</b> — ส่งต่อให้ผู้เกี่ยวข้องได้',
        parts: [{ shot: 'track_m', dev: 'both', steps: [
            { m: 1, t: '<b>สถานะงาน</b> — ไทม์ไลน์ตั้งแต่แจ้งซ่อม รับเรื่อง ช่างกำลังดำเนินการ พักงาน (พร้อมวันที่คาดว่ากลับมาทำ) จนซ่อมเสร็จ' },
            { m: 4, t: '<b>งานพักไว้ชั่วคราว</b> — เหตุผล พักตั้งแต่ และวันที่คาดว่ากลับมาทำ' },
            { m: 2, t: '<span class="kbd">เตือนช่าง</span> — เมื่องานพักอยู่ กดได้วันละ 1 ครั้ง' },
            { m: 3, t: '<b>แชทกับช่าง</b> — สอบถามหรือแจ้งข้อมูลเพิ่มเติม' },
            { t: 'ด้านล่างมีปุ่ม <span class="kbd">คัดลอกลิงก์</span> และ <span class="kbd">แชร์</span> · งานที่ซ่อมเสร็จแล้วประเมินความพึงพอใจได้ที่หน้านี้' }
        ] }]
    }]
},
{
    id: 'admin', title: 'ผู้ดูแลระบบ', icon: 'shield-check',
    lessons: [
    {
        id: 'settings', title: 'วิธีใช้หน้าตั้งค่า และผู้ใช้งาน', roles: SUPER, href: 'settings.php',
        intro: 'เมนู <b>ตั้งค่าข้อมูล</b> แบ่งหัวข้อเป็น 7 หมวด เลือกจากเมนูด้านบน ทุกหน้าที่เป็นตารางใช้งานเหมือนกัน — บทนี้ใช้หน้า <b>ตั้งค่าผู้ใช้งาน</b> เป็นตัวอย่าง',
        parts: [{ shot: 'settings', steps: [
            { m: 1, t: '<b>เลือกหัวข้อ</b> — กดชื่อหน้า (▾) บนแถบด้านบน เลือกหมวด ตั้งค่าข้อมูลพื้นฐาน / อุปกรณ์เครื่องจักร / แจ้งซ่อม / บันทึกมิเตอร์ น้ำ/ไฟ / อะไหล่และวัสดุ / แผน PM / ระบบ (Super Admin)' },
            { m: 2, t: '<b>ค้นหา</b> ข้อมูลในตาราง' },
            { m: 3, t: '<span class="kbd">เพิ่มแถว</span> — ใส่จำนวนแถวที่ต้องการเพิ่มในช่องด้านซ้าย' },
            { m: 4, t: 'แก้ไขเสร็จแล้วกด <span class="kbd">บันทึกข้อมูล</span> — ถ้าไม่กด การแก้ไขจะไม่ถูกบันทึก' },
            { m: 5, t: '<b>ดับเบิลคลิกที่ช่อง</b> เพื่อแก้ไข ช่องสีเหลือง = มีการแก้ไข สีเขียว = รายการใหม่' },
            { m: 6, t: '<span class="kbd">ลิงก์สมัครสมาชิก</span> — สร้างลิงก์ / QR ให้ผู้แจ้งซ่อมสมัครเอง (ดูบท ลิงก์สมัครสมาชิกสำหรับผู้แจ้งซ่อม)' }
        ] },
        { title: 'เลือกหมวดและหน้า', shot: 'settings_menu', steps: [
            { m: 1, t: 'กดชื่อหน้า (▾) แล้วชี้/แตะหมวด เพื่อดูหน้าในหมวดนั้น' },
            { m: 2, t: '<b>ระบบ (Super Admin)</b> — ค่าที่ใช้ร่วมกันทุกหน่วยงาน' },
            { m: 3, t: '<b>ตั้งค่าอีเมล (SMTP)</b> — บัญชีอีเมลที่ระบบใช้ส่งแจ้งเตือนและแบบประเมิน (ดูบท ตั้งค่าอีเมล)' }
        ] },
        { title: 'รหัสผ่านของผู้ใช้ (คอลัมน์จัดการ)', shot: 'settings_user_actions', steps: [
            { m: 1, t: '<b>🔑 เปลี่ยนรหัสผ่าน</b> — ตั้งรหัสผ่านใหม่ให้ผู้ใช้ตามที่กำหนดเอง (กรอก 2 ครั้ง)' },
            { m: 2, t: '<b>↺ คืนค่ารหัสผ่านตั้งต้น</b> — ตั้งรหัสผ่านเป็น <b>' + DEFAULT_PW + '</b> ทันที ใช้เมื่อผู้ใช้ลืมรหัสผ่านและยังไม่ได้ตั้งอีเมล' },
            { m: 3, t: '<b>อีเมล (ลืมรหัสผ่าน)</b> — อีเมลที่ผู้ใช้ใช้รับรหัส OTP ตอนกด ลืมรหัสผ่าน? · กด ✎ แก้ไขเพื่อกรอก/แก้ให้ได้ (ผู้ใช้ตั้งเองได้ที่เมนูบัญชี)' }
        ] },
        { title: 'คืนค่ารหัสผ่านตั้งต้น', shot: 'settings_user_reset', steps: [
            { m: 1, t: 'ตรวจ <b>Username</b> ให้ถูกคน — รหัสผ่านจะเป็น ' + DEFAULT_PW + '' },
            { m: 2, t: 'กด <span class="kbd">คืนค่า</span> แล้วแจ้งผู้ใช้ให้เข้าสู่ระบบด้วย ' + DEFAULT_PW + ' และเปลี่ยนรหัสผ่านเองทันที (เมนูชื่อผู้ใช้มุมขวาบน → เปลี่ยนรหัสผ่าน)' }
        ] }],
        table: { title: 'ตั้งค่าผู้ใช้งาน', rows: [
            ['ระดับผู้ใช้', '<b>ผู้ใช้งานทั่วไป</b> (ผู้แจ้งซ่อม — ใช้หน้าจอแจ้งซ่อม/ติดตามงาน/แชท) · <b>ช่าง</b> · <b>หัวหน้าช่าง</b> · <b>ผู้ดูแลระบบ (Admin)</b> — เมนูที่เห็นของแต่ละระดับตั้งได้ที่หน้าตั้งค่าหน่วยงาน (ดูบท ระดับผู้ใช้และเมนูที่เห็น)'],
            ['ตำแหน่ง', 'เช่น ช่าง ผู้ว่าจ้าง เจ้าหน้าที่ธุรการ — ใช้แสดงในหน้าผู้ประเมิน PM / ผู้ตรวจรับ PM ด้วย · ตำแหน่ง <b>ช่าง</b> ดูข้อมูลสต็อกได้อย่างเดียว (รับเข้า / ปรับยอด / ขอซื้อ ไม่ได้)'],
            ['อีเมล (ลืมรหัสผ่าน)', 'อีเมลสำหรับรับรหัส OTP ตั้งรหัสผ่านใหม่เอง — ค้นหาผู้ใช้ด้วยอีเมลได้ · อีเมลเดียวใช้กับหลายบัญชีได้ (ตอนตั้งรหัสใหม่จะให้เลือกบัญชี)'],
            ['สถานะ', 'เอาติ๊ก Active ออกเพื่อปิดบัญชีโดยไม่ต้องลบ'],
            ['QR Login', 'QR สำหรับเข้าสู่ระบบด้วยมือถือ'],
            ['จัดการ (🔑 / ↺)', '🔑 ตั้งรหัสผ่านใหม่เอง · ↺ คืนค่ารหัสผ่านตั้งต้นเป็น ' + DEFAULT_PW + '']
        ] },
        tips: ['Export ตารางเป็น Excel ได้จากปุ่ม <b>Export</b> ทุกหน้า · เพิ่ม/แก้ข้อมูลทีละมาก ๆ จากไฟล์ Excel ได้ด้วยปุ่ม <b>นำเข้า Excel</b> (บทถัดไป)', 'กรอกอีเมลให้ผู้ใช้ไว้ — ผู้ใช้ลืมรหัสผ่านแล้วตั้งรหัสใหม่เองได้ ไม่ต้องรอผู้ดูแลระบบ (ดูบท ลืมรหัสผ่าน)', 'Admin คืนค่ารหัสผ่านได้เฉพาะผู้ใช้ในหน่วยงานของตัวเอง (คืนค่าของ Super Admin ไม่ได้) · Super Admin คืนค่าได้ทุกบัญชี']
    },
    {
        id: 'settings_import', title: 'นำเข้าข้อมูลตั้งค่าจาก Excel และ Template', roles: SUPER, href: 'settings.php',
        intro: 'เพิ่มหรือแก้ข้อมูลทีละมาก ๆ จากไฟล์ Excel แทนการพิมพ์ในตาราง — มีในหน้า ทะเบียนเครื่องจักร อะไหล่ คลังสินค้า พื้นที่หน่วยงาน ประเภทอุปกรณ์ ประเภทงาน ประเภทระบบ หัวข้อประเมิน PM มิเตอร์ รอบจดมิเตอร์ ผู้ใช้งาน และรายชื่ออีเมลรับแจ้งเตือน (ตั้งค่าเพิ่มเติม) · บทนี้ใช้หน้า <b>ทะเบียนเครื่องจักร</b> เป็นตัวอย่าง',
        parts: [
        { title: 'ปุ่มในหน้าตั้งค่า', shot: 'settings_import_btn', steps: [
            { m: 1, t: '<span class="kbd">Template</span> — ดาวน์โหลดไฟล์ Excel สำหรับกรอกข้อมูล' },
            { m: 2, t: '<span class="kbd">นำเข้า Excel</span> — เปิดหน้าต่างนำเข้า (เต็มจอ)' },
            { m: 3, t: '<span class="kbd">Export</span> เดิมยังใช้ส่งออกตารางตามปกติ · หน้าพื้นที่หน่วยงาน ปุ่มทั้งสองเป็นไอคอนเล็กข้างไอคอน Excel ที่หัว <b>รายชื่ออาคาร</b>' }
        ] },
        { title: 'ดาวน์โหลด Template', shot: 'settings_import_tpl', steps: [
            { m: 1, t: '<span class="kbd">Template ว่าง</span> — หัวคอลัมน์ + แถวตัวอย่าง 1 แถว ใช้เพิ่มข้อมูลใหม่' },
            { m: 2, t: '<span class="kbd">พร้อมข้อมูลปัจจุบัน</span> — ข้อมูลทั้งหมดของหน่วยงานในรูปแบบเดียวกัน แก้ใน Excel แล้วนำเข้ากลับได้ทันที' }
        ] },
        { title: 'ตรวจและนำเข้า', shot: 'settings_import', steps: [
            { m: 1, t: '<b>เลือกไฟล์</b> (.xlsx .xls .csv) — ไฟล์มีหลายชีตจะมีช่องเลือกชีตต่อท้าย' },
            { m: 2, t: '<b>หัวคอลัมน์ A B C …</b> — ระบบจับคู่คอลัมน์กับช่องให้จากชื่อหัวตาราง ถ้าไม่ตรงให้คลิกแล้วเลือกเอง (ชี้ดูข้อความในคอลัมน์ได้) · ระบบจำการจับคู่ไว้ใช้ครั้งหน้า' },
            { m: 3, t: '<b>แถวหัวตาราง</b> (ป้าย <span class="text-amber-600 font-semibold">หัว</span>) — แถวด้านบนไม่นำเข้า ถ้าระบบเลือกผิด คลิกเลขแถวที่เป็นหัวตาราง' },
            { m: 4, t: 'ติ๊กออกเพื่อ<b>ไม่นำเข้าแถวนั้น</b>' },
            { m: 5, t: '<b>ผลการตรวจ</b> — <span class="text-emerald-700 font-semibold">ใหม่</span> = เพิ่ม · <span class="text-sky-700 font-semibold">มีอยู่แล้ว</span> = พบในระบบ · <span class="text-rose-600 font-semibold">ผิดพลาด</span> = ต้องแก้ก่อน' },
            { m: 6, t: '<b>รายการที่มีอยู่แล้ว</b> เลือก <b>อัปเดตข้อมูลเดิม</b> หรือ <b>ข้าม</b> (เพิ่มเฉพาะรายการใหม่)' },
            { m: 7, t: 'แถวผิดพลาดแสดงช่องที่ผิดเป็นสีแดงและเหตุผลในช่อง <b>หมายเหตุ</b> — แก้ในไฟล์แล้วเลือกไฟล์ใหม่ หรือติ๊กแถวนั้นออก' },
            { m: 8, t: 'กด <span class="kbd">นำเข้า</span> (กดได้เมื่อไม่มีแถวผิดพลาด) แล้วยืนยัน — ตารางในหน้าโหลดใหม่ให้' }
        ] }],
        table: { title: 'ระบบใช้อะไรหารายการเดิม (มีอยู่แล้ว)', rows: [
            ['ทะเบียนเครื่องจักร', 'รหัสเครื่องจักร — ห้ามซ้ำกับหน่วยงานอื่น · อาคาร/ชั้น/ห้องต้องตรงกับข้อมูลพื้นที่หน่วยงาน'],
            ['อะไหล่', 'ชื่อสินค้า — สินค้าอยู่หลายคลัง = 1 แถวต่อคลัง · ไม่ใส่รหัสระบบสร้างให้ (รหัสประเภทงาน-ลำดับ) · <b>คงเหลือ</b> = ยอดยกมา ใช้เฉพาะคลังที่สินค้ายังไม่เคยผูก (บันทึกประวัติสต็อกให้) คลังเดิมแก้ได้แค่ สูงสุด/ขั้นต่ำ'],
            ['พื้นที่หน่วยงาน', '1 แถว = อาคาร / ชั้น / ห้อง — อาคาร ชั้น หรือห้องที่ยังไม่มีจะถูกสร้าง'],
            ['คลังสินค้า · ประเภทอุปกรณ์ · ประเภทงาน · ประเภทระบบ', 'ชื่อ'],
            ['หัวข้อประเมิน PM', 'ชื่อหัวข้อ — แก้ได้เฉพาะลำดับ/สถานะ (ไม่เปลี่ยนชื่อ เพราะผลประเมินเดิมอ้างอิงชื่อหัวข้อ)'],
            ['มิเตอร์', 'ประเภท + ชื่อมิเตอร์'],
            ['รอบจดมิเตอร์', 'ชื่อรอบ (เวลาเป็น ชั่วโมง:นาที เช่น 08:00)'],
            ['ผู้ใช้งาน', 'Username — ห้ามซ้ำกับหน่วยงานอื่น · ระดับ: ผู้ใช้งานทั่วไป / ช่าง / หัวหน้าช่าง / ผู้ดูแลระบบ (ตามชีต ค่าที่ใช้ได้) · ผู้ใช้ใหม่ได้รหัสผ่าน <b>' + DEFAULT_PW + '</b>'],
            ['อีเมลรับแจ้งเตือน (2 รายการ)', 'อีเมล']
        ] },
        tips: ['ตอนอัปเดต <b>ช่องที่เว้นว่างในไฟล์ = ไม่เปลี่ยนค่าเดิม</b> (รวมช่องบังคับ) — กรอกเฉพาะช่องที่จะแก้ก็ได้ · รายการใหม่ต้องกรอกช่องที่มี * ครบ', 'ถ้าในระบบมีรายการ<b>ชื่อซ้ำกันอยู่แล้ว</b> (เช่น อะไหล่ชื่อเดียวกัน 2 รายการ) ไฟล์ข้อมูลปัจจุบันจะขึ้น <b>ซ้ำกับแถวที่ …</b> เพราะระบบไม่รู้ว่าแถวไหนคือรายการไหน — แก้ชื่อในตารางให้ไม่ซ้ำก่อน หรือติ๊กแถวนั้นออก', 'มีแถวผิดพลาดแม้แถวเดียว ระบบจะไม่บันทึกเลย จึงไม่มีการนำเข้าค้างครึ่งทาง', 'ช่องแบบรายการ (ประเภท อาคาร คลัง แผนก …) ต้องพิมพ์ให้ตรงกับชีต <b>ค่าที่ใช้ได้</b> ใน Template · ชีต <b>คำอธิบาย</b> บอกว่าช่องไหนบังคับกรอก', 'นำเข้าได้ครั้งละไม่เกิน 5,000 แถว · ข้อมูลเข้าหน่วยงานที่เลือกอยู่เสมอ']
    },
    {
        id: 'invite', title: 'ลิงก์สมัครสมาชิกสำหรับผู้แจ้งซ่อม', roles: ADMIN, href: 'settings.php',
        intro: 'ให้ผู้แจ้งซ่อมสมัครบัญชีเองผ่านลิงก์หรือ QR แทนการสร้างบัญชีให้ทีละคน — ผู้ที่สมัครจะเป็นระดับ <b>ผู้ใช้งานทั่วไป</b> ของหน่วยงานนี้ ใช้งานได้ทันที (แจ้งซ่อม ติดตามงาน แชทกับช่าง)',
        parts: [
        { title: '1. สร้างลิงก์', shot: 'invite', steps: [
            { m: 1, t: 'หน้า <b>ตั้งค่าข้อมูล → ตั้งค่าผู้ใช้งาน</b> กด <span class="kbd">ลิงก์สมัครสมาชิก</span>' },
            { m: 2, t: '<b>อายุลิงก์</b> — เลือกว่าลิงก์ใช้ได้กี่วัน' },
            { m: 3, t: '<b>หมายเหตุ</b> (ไม่บังคับ) เช่น ติดบอร์ดชั้น 1 — ไว้จำว่าลิงก์นี้ใช้ที่ไหน' },
            { m: 4, t: 'กด <span class="kbd">สร้างลิงก์</span>' },
            { m: 5, t: '<b>ลิงก์ของหน่วยงาน</b> — สถานะ ใช้ได้ / ยกเลิกแล้ว จำนวนคนที่สมัครแล้ว และวันหมดอายุ' },
            { m: 6, t: '<span class="kbd">คัดลอก</span> — ส่งลิงก์ทาง LINE / อีเมล' },
            { m: 7, t: '<span class="kbd">ป้าย QR</span> — เปิดป้ายสำหรับพิมพ์ติดประกาศ (หัวข้อถัดไป)' },
            { m: 8, t: '<span class="kbd">ยกเลิก</span> — ปิดลิงก์ทันที คนที่สมัครไปแล้วยังใช้งานได้ตามปกติ' }
        ] },
        { title: '2. ป้าย QR สมัครสมาชิก', shot: 'register_qr', steps: [
            { m: 1, t: '<b>QR สมัครสมาชิก</b> พร้อมชื่อหน่วยงาน วันหมดอายุ และขั้นตอนสั้น ๆ สำหรับผู้สแกน' },
            { m: 2, t: '<span class="kbd">พิมพ์ป้าย</span> — พิมพ์ติดบอร์ดประชาสัมพันธ์ / หน้าลิฟต์' },
            { m: 3, t: '<span class="kbd">รูป QR</span> — บันทึกเป็นไฟล์รูป ส่งต่อในกลุ่ม LINE' },
            { m: 4, t: '<span class="kbd">คัดลอกลิงก์</span>' }
        ] }],
        tips: ['ผู้สมัครกรอกชื่อ-นามสกุล เบอร์โทร อีเมล ชื่อผู้ใช้ และรหัสผ่านเอง แล้วยืนยันอีเมลด้วยรหัส OTP (ดูบท สมัครสมาชิก ในหมวดสำหรับผู้แจ้งซ่อม) — ต้องตั้งค่าอีเมล (SMTP) ไว้ก่อน ไม่อย่างนั้นสมัครไม่ได้', 'ผู้ที่สมัครแล้วจะขึ้นในตารางผู้ใช้งาน — ปิดบัญชีได้ด้วยการเอาติ๊ก Active ออก', 'สร้างลิงก์ได้หลายอัน เช่น แยกตามอาคาร เพื่อดูว่าสมัครจากจุดไหนมากที่สุด']
    },
    {
        id: 'user_levels', title: 'ระดับผู้ใช้และเมนูที่เห็น', roles: SUPER, href: 'agency.php',
        intro: 'แต่ละหน่วยงานกำหนดได้ว่า<b>ผู้ใช้แต่ละระดับเห็นเมนูอะไรบ้าง</b> — ที่หน้า <b>ตั้งค่าหน่วยงาน</b> แท็บจัดการหน่วยงาน กด ✎ ของหน่วยงาน แล้วเลื่อนลงไปที่ <b>สิทธิ์การใช้งานระบบ</b>',
        parts: [
        { title: '1. เมนูของเจ้าหน้าที่', shot: 'agency_roles', steps: [
            { m: 1, t: '<b>ช่าง</b> — ตัวเลขคือจำนวนเมนูที่เปิดให้ระดับนี้' },
            { m: 2, t: '<b>หัวหน้าช่าง</b>' },
            { m: 3, t: '<b>Admin</b> (ผู้ดูแลระบบของหน่วยงาน)' },
            { m: 4, t: '<b>ผู้ใช้งานทั่วไป</b> — ผู้แจ้งซ่อม (หัวข้อถัดไป)' },
            { m: 5, t: 'คำอธิบายของแท็บที่เลือก — เปิด/ปิดสวิตช์ของแต่ละเมนูด้านล่าง' },
            { m: 6, t: '<b>เลือกทั้งหมด</b> — เปิดทุกเมนูของระดับนี้ · เสร็จแล้วกด <span class="kbd">บันทึกข้อมูล</span>' }
        ] },
        { title: '2. ผู้ใช้งานทั่วไป (ผู้แจ้งซ่อม)', shot: 'agency_roles_emp', steps: [
            { m: 1, t: 'แท็บ <b>ผู้ใช้งานทั่วไป</b> — ใช้หน้าจอของผู้แจ้งซ่อม' },
            { m: 2, t: 'เปิดได้ 2 เมนู: <b>แจ้งซ่อม · ติดตามงาน</b> และ <b>แชทกับช่าง</b>' }
        ] }],
        table: { title: 'ระดับผู้ใช้', rows: [
            ['ผู้ใช้งานทั่วไป', 'ผู้แจ้งซ่อม — แจ้งซ่อม ติดตามงานของตัวเอง แชทกับช่าง ประเมินงาน (หน้าจอแบบเรียบง่าย)'],
            ['ช่าง / หัวหน้าช่าง', 'เจ้าหน้าที่ — เห็นเมนูตามที่เปิดให้ระดับนั้นในหน่วยงาน'],
            ['ผู้ดูแลระบบ (Admin)', 'เมนูตามที่เปิดให้ + หน้าตั้งค่าข้อมูล (ผู้ใช้งาน ลิงก์สมัครสมาชิก โลโก้)'],
            ['Super Admin', 'ทุกเมนูทุกหน่วยงาน รวมถึงตั้งค่าหน่วยงาน และตั้งค่าอีเมล']
        ] },
        tips: ['เปลี่ยนระดับของผู้ใช้แต่ละคนได้ที่ ตั้งค่าข้อมูล → ตั้งค่าผู้ใช้งาน คอลัมน์ <b>ระดับผู้ใช้</b>', 'คู่มือนี้ก็แสดงบทตามระดับและเมนูที่เปิดให้ — ผู้แจ้งซ่อมจะเห็นเฉพาะบทของผู้แจ้ง']
    },
    {
        id: 'settings_mail', title: 'ตั้งค่าอีเมล (SMTP)', roles: SUPER, href: 'settings.php',
        intro: 'บัญชีอีเมลที่ระบบใช้<b>ส่งอีเมลแจ้งซ่อมและแบบประเมิน</b> — ใช้ร่วมกันทุกหน่วยงาน อยู่ที่ ตั้งค่าข้อมูล → <b>ระบบ (Super Admin) → ตั้งค่าอีเมล (SMTP)</b>',
        parts: [{ shot: 'settings_mail', steps: [
            { m: 1, t: '<b>เซิร์ฟเวอร์ SMTP</b> พอร์ต และการเข้ารหัส — ตามที่ผู้ให้บริการอีเมลกำหนด' },
            { m: 2, t: '<b>ชื่อผู้ใช้ (อีเมลบัญชี)</b> และ <b>รหัสผ่าน / App Password</b> (เว้นรหัสผ่านว่าง = ใช้รหัสเดิม)' },
            { m: 3, t: '<b>อีเมลผู้ส่ง</b> (ว่าง = ใช้ชื่อผู้ใช้) และ <b>ชื่อผู้ส่ง</b> ที่ผู้รับจะเห็น' },
            { m: 4, t: '<span class="kbd">ทดสอบการเชื่อมต่อ</span> — ตรวจว่าเข้าสู่ระบบอีเมลได้ ก่อนบันทึก' },
            { m: 5, t: '<span class="kbd">บันทึก</span>' },
            { m: 6, t: '<b>ส่งอีเมลทดสอบ</b> — ใส่อีเมลผู้รับ' },
            { m: 7, t: 'กด <span class="kbd">ส่งทดสอบ</span> แล้วตรวจกล่องจดหมาย (รวมถึงจดหมายขยะ)' }
        ] }],
        tips: ['บัญชีที่เปิดยืนยันตัวตน 2 ขั้น (เช่น Gmail, Zoho) ต้องใช้ <b>App Password</b> ที่สร้างในหน้าความปลอดภัยของบัญชี ไม่ใช่รหัสผ่านปกติ', 'ทดสอบไม่ผ่าน — ตรวจ Host พอร์ต และการเข้ารหัสให้ตรงกัน (เช่น 587 + TLS หรือ 465 + SSL)']
    },
    {
        id: 'settings_agency', title: 'ข้อมูลพื้นที่หน่วยงาน (อาคาร ชั้น ห้อง)', roles: SUPER, href: 'settings.php',
        intro: 'หมวด <b>ตั้งค่าข้อมูลพื้นฐาน → ข้อมูลพื้นที่หน่วยงาน</b> — อาคาร ชั้น และห้องที่ตั้งไว้ที่นี่ จะเป็นตัวเลือกตำแหน่งในหน้าแจ้งซ่อม ทะเบียนเครื่องจักร และมิเตอร์',
        parts: [{ shot: 'settings_agency', steps: [
            { m: 1, t: '<b>รายชื่ออาคาร</b> — กด ⊕ เพื่อเพิ่มอาคารใหม่ กดไอคอน Excel เพื่อ Export ข้อมูลทุกอาคาร' },
            { m: 2, t: '<b>ค้นหาอาคาร</b> แล้วกดเลือกอาคารที่จะแก้ไข' },
            { m: 3, t: '<b>ชั้น และห้อง/โซน</b> ของอาคารที่เลือก — ปิดใช้งานชั้นหรือห้องได้ด้วยช่อง Active' },
            { m: 4, t: '<span class="kbd">เพิ่มแถว</span> เพื่อเพิ่มชั้น/ห้อง' },
            { m: 5, t: 'กด <span class="kbd">บันทึกทั้งหมด</span>' }
        ] }]
    },
    {
        id: 'agency_contract', title: 'สัญญาหน่วยงาน และ Monitor', roles: SUPER, href: 'agency.php',
        intro: 'หน้า <b>ตั้งค่าหน่วยงาน</b> — ดูว่าแต่ละหน่วยงานต่อสัญญามาแล้วกี่ครั้ง ช่วงไหนบ้าง ต่อสัญญา และติดตามความเคลื่อนไหวของทุกหน่วยงาน',
        parts: [
        { title: '1. ประวัติสัญญา', shot: 'agency_contract', steps: [
            { t: 'แท็บ <b>จัดการหน่วยงาน</b> → กดไอคอน ✎ ของหน่วยงาน' },
            { m: 1, t: '<b>ต่อสัญญา N ครั้ง</b> — แสดงเมื่อมีมากกว่า 1 รอบ' },
            { m: 2, t: '<span class="kbd">ต่อสัญญา</span> — เพิ่มรอบถัดไปจากรอบล่าสุด' },
            { m: 3, t: '<b>รายการรอบสัญญา</b> — ช่วงวันที่ เลขที่ หมายเหตุ และสถานะ ปัจจุบัน / หมดแล้ว / ยังไม่เริ่ม' },
            { m: 4, t: '<b>✎ แก้ไข</b> / <b>🗑 ลบ</b> รอบนั้น (ต้องเหลืออย่างน้อย 1 รอบ)' },
            { m: 5, t: '<b>เพิ่มรอบสัญญา (ย้อนหลัง)</b> — บันทึกสัญญาเก่าก่อนมีระบบนี้' }
        ] },
        { title: '2. ต่อสัญญา', shot: 'agency_renew', steps: [
            { m: 1, t: '<b>วันเริ่ม / วันสิ้นสุด</b> — ระบบตั้งวันเริ่มเป็นวันถัดจากรอบล่าสุด ระยะเวลา 1 ปี (แก้ได้) ช่วงวันที่ทับรอบอื่นไม่ได้' },
            { m: 2, t: '<b>ปุ่มระยะเวลา</b> 6 เดือน / 1 / 2 / 3 ปี — คำนวณวันสิ้นสุดให้ ปุ่มที่เลือกเป็นสีน้ำเงิน' },
            { m: 3, t: '<b>เลขที่สัญญา</b> และหมายเหตุ (เว้นว่างได้)' },
            { m: 4, t: '<span class="kbd">บันทึก</span> — <b>บันทึกลงระบบทันที</b> ไม่ต้องกดบันทึกข้อมูลของฟอร์มอีก' }
        ] },
        { title: '3. Monitor หน่วยงาน', shot: 'agency_monitor', steps: [
            { m: 1, t: 'ใต้ชื่อหน่วยงาน — จำนวนครั้งที่ต่อสัญญา และสัญญาถึงวันไหน · เหลือไม่เกิน 60 วันขึ้นเตือนสีส้ม · ชี้เมาส์เพื่อดูข้อความเต็ม' },
            { m: 2, t: '<b>กรองตามสถานะ</b> — ใช้งานปกติ / เงียบ / ไม่เคลื่อนไหว / สัญญาหมด (แสดงเมื่อมี)' },
            { m: 3, t: '<b>ช่วงเวลา</b> 7 / 30 / 90 วัน หรือกำหนดเอง' },
            { m: 4, t: '<span class="kbd">Export Excel</span> — มีคอลัมน์รอบสัญญา และต่อสัญญา (ครั้ง)' },
            { m: 5, t: '<b>ตัวเลข</b> — กดเพื่อดูรายละเอียดของเรื่องนั้น' }
        ] }],
        tips: ['<b>วันเริ่ม / วันสิ้นสุดของหน่วยงาน = รอบล่าสุดเสมอ</b> จึงแก้ในช่องวันที่ของฟอร์มตรง ๆ ไม่ได้ ให้แก้ที่ประวัติสัญญา', 'เลยวันสิ้นสุดของรอบล่าสุด ผู้ใช้ของหน่วยงานนั้นจะเข้าสู่ระบบไม่ได้ — ต่อสัญญาแล้วใช้งานต่อได้']
    },
    {
        id: 'settings_agency_logo', title: 'โลโก้หน่วยงาน (ใบพิมพ์)', roles: ADMIN, href: 'settings.php',
        intro: 'ใส่<b>โลโก้บริษัทลูกค้า</b>ของหน่วยงาน เพื่อแสดงในใบพิมพ์ทุกใบ<b>คู่กับโลโก้ PROACTIVE</b> และจัดวางได้ — วางก่อนหรือต่อจากโลโก้ PROACTIVE ปรับขนาด การจัดแนวตั้ง และระยะห่าง (โลโก้ PROACTIVE ยังแสดงเหมือนเดิม ไม่ถูกแทนที่)',
        parts: [
        { title: '1. เปิดหน้าตั้งค่าโลโก้', shot: 'agency_logo_menu', steps: [
            { m: 1, t: 'ในหน้า <b>ตั้งค่าข้อมูล</b> กดชื่อหน้า (▾) บนแถบด้านบน' },
            { m: 2, t: 'เลือกหมวด <b>ตั้งค่าข้อมูลพื้นฐาน</b>' },
            { m: 3, t: 'เลือก <b>โลโก้หน่วยงาน (ใบพิมพ์)</b>' }
        ] },
        { title: '2. อัปโหลดโลโก้', shot: 'agency_logo_page', steps: [
            { m: 1, t: '<b>กรอบโลโก้</b> — แสดงโลโก้ปัจจุบัน (พื้นตารางหมากรุก = ส่วนที่โปร่งใส) และใช้อัปโหลดด้วย: <b>คลิกกรอบ</b>เพื่อเลือกไฟล์ หรือ<b>ลากไฟล์มาวางบนกรอบ</b> — บันทึกให้ทันที ถ้ามีโลโก้เดิมจะถูกแทนที่' },
            { m: 2, t: '<b>ปุ่มถังขยะ</b> (มุมขวาบนของกรอบ) — ลบโลโก้ ใบพิมพ์กลับไปแสดงเฉพาะโลโก้ PROACTIVE' },
            { m: 3, t: 'ขนาดรูปและขนาดไฟล์ของโลโก้ปัจจุบัน' },
            { m: 4, t: '<b>ตัวอย่างหัวใบพิมพ์</b> — แสดงโลโก้ตามการจัดวางที่เลือก เปลี่ยนตามทันทีที่ปรับ' }
        ] },
        { title: '3. จัดวางโลโก้', shot: 'agency_logo_layout', steps: [
            { m: 1, t: '<b>ตำแหน่งโลโก้หน่วยงาน</b> — <b>ก่อนโลโก้ PROACTIVE</b> (อยู่ซ้าย) หรือ<b>ต่อจากโลโก้ PROACTIVE</b> (อยู่ขวา ค่าเริ่มต้น)' },
            { m: 2, t: '<b>การจัดแนวตั้ง</b> — ชิดบน / กึ่งกลาง / ชิดล่าง ใช้เมื่อโลโก้สูงไม่เท่ากัน <b>ข้อความหัวรายงาน</b>จัดแนวตามด้วย' },
            { m: 3, t: '<b>ขนาดโลโก้หน่วยงาน</b> 50–250% (100% = สูงเท่าโลโก้ PROACTIVE) — เลื่อนแถบหรือกด <span class="kbd">−</span> <span class="kbd">+</span> · <span class="kbd">ค่าปกติ</span> กลับเป็น 100%' },
            { m: 4, t: '<b>ระยะห่างระหว่างโลโก้</b> 0–60 px (ค่าปกติ 10 px)' },
            { m: 5, t: '<b>ตัวอย่างหัวใบพิมพ์</b> — ตรวจผลก่อนบันทึก' },
            { m: 6, t: 'กด <span class="kbd">บันทึก</span> — ใช้กับใบพิมพ์ทุกใบของหน่วยงาน · ยังไม่บันทึกจะขึ้น "ยังไม่ได้บันทึก" กด <span class="kbd">ยกเลิก</span> เพื่อกลับค่าเดิม' }
        ] },
        { title: 'บนมือถือ', shot: 'agency_logo_m', steps: [
            { m: 1, t: 'แตะกรอบโลโก้เพื่อเลือกรูปจากเครื่องหรือถ่ายรูป' },
            { m: 2, t: 'ตัวอย่างหัวใบพิมพ์อยู่ด้านล่าง ถัดลงไปเป็นการจัดวางโลโก้' }
        ] },
        { title: 'ตัวอย่างในรายงาน PM', shot: 'agency_logo_print', steps: [
            { m: 1, t: 'โลโก้ <b>PROACTIVE</b> อยู่ตำแหน่งเดิม' },
            { m: 2, t: '<b>โลโก้หน่วยงาน</b> แสดงต่อทางขวา (ค่าเริ่มต้น — เปลี่ยนตำแหน่ง/ขนาดได้ที่ขั้นที่ 3)' }
        ] },
        { title: 'ตัวอย่างในใบงาน PM (MAINTENANCE TASKS REPORT)', shot: 'agency_logo_ws', steps: [
            { m: 1, t: 'โลโก้ PROACTIVE มุมขวาบนของใบงาน' },
            { m: 2, t: 'โลโก้หน่วยงานต่อทางขวา' }
        ] }],
        table: { title: 'ใบพิมพ์ที่แสดงโลโก้หน่วยงาน', rows: [
            ['ใบงานซ่อม (Service Report)', 'พิมพ์จากใบงานแจ้งซ่อม'],
            ['ใบงาน PM (MAINTENANCE TASKS REPORT)', 'พิมพ์จากใบงาน PM และที่แนบในรายงาน PM รายเครื่อง'],
            ['รายงาน PM', 'แบบสรุป แบบรายเครื่อง และ PM History'],
            ['แบบรายงานผลการบำรุงรักษาเชิงป้องกันรายเดือน', 'รายงานรายเดือน/รายวันของแผน PM'],
            ['สรุปการจดบันทึกมิเตอร์', 'น้ำประปา ไฟฟ้า แก๊ส และ TOU']
        ] },
        tips: ['แนะนำไฟล์ <b>PNG พื้นหลังโปร่งใส</b> ความสูงอย่างน้อย 100 px และตัดขอบว่างรอบโลโก้ออก — โลโก้จะดูใหญ่และคมชัดขึ้นในใบพิมพ์', 'รองรับ PNG, JPG, WEBP, GIF ขนาดไม่เกิน 2 MB (ไม่รองรับ SVG)', 'โลโก้ผูกกับ<b>หน่วยงานที่เลือกอยู่</b> — ถ้าดูแลหลายหน่วยงาน ให้สลับหน่วยงานก่อนแล้วตั้งโลโก้แยกของแต่ละที่', 'การจัดวาง (ตำแหน่ง ขนาด แนวตั้ง ระยะห่าง) ตั้งแยกต่อหน่วยงาน อัปโหลดโลโก้ใหม่แล้วการจัดวางเดิมยังอยู่ แต่ถ้า<b>ลบโลโก้</b> การจัดวางจะกลับเป็นค่าเริ่มต้น', 'อัปโหลด ลบ และจัดวางได้เฉพาะ Admin / Super Admin']
    },
    {
        id: 'settings_equip', title: 'ตั้งค่าอุปกรณ์เครื่องจักร', roles: SUPER, href: 'settings.php',
        intro: 'หมวด <b>อุปกรณ์เครื่องจักร</b> — ประเภทอุปกรณ์ใช้จัดกลุ่มเครื่องและผูกกับเช็คชีต PM',
        parts: [
        { title: 'ประเภทอุปกรณ์', shot: 'settings_equip_types', steps: [
            { m: 1, t: '<b>ค้นหาประเภทอุปกรณ์</b> — พิมพ์แล้วตารางกรองให้ทันที' },
            { m: 2, t: 'กด <span class="kbd">เพิ่มแถว</span> แล้วพิมพ์ชื่อประเภท เช่น เครื่องปรับอากาศ ปั๊มน้ำ (ดับเบิลคลิกที่ชื่อเพื่อแก้ไข)' },
            { m: 3, t: '<span class="kbd">Export</span> — ดาวน์โหลดข้อมูลในตารางเป็นไฟล์ Excel' },
            { m: 4, t: 'กด <span class="kbd">บันทึกข้อมูล</span>' }
        ] },
        { title: 'รายการอุปกรณ์', shot: 'settings_equip_list', steps: [
            { m: 1, t: 'ค้นหาเครื่อง แก้ไขหลายเครื่องพร้อมกันแบบตาราง (รหัส ประเภท ชื่อ ซีเรียล ยี่ห้อ รุ่น วันหมดประกัน บริษัทที่ดูแล)' },
            { m: 2, t: 'ใส่จำนวนแถวในช่องด้านซ้าย แล้วกด <span class="kbd">เพิ่มแถว</span> เพื่อเพิ่มเครื่องใหม่ในตาราง (แถวใหม่เป็นสีเขียว)' },
            { m: 3, t: '<span class="kbd">Export</span> เป็น Excel' },
            { m: 4, t: '<span class="kbd">บันทึกข้อมูล</span>' }
        ] }],
        tips: ['ลงทะเบียนทีละเครื่องพร้อมรูปและตำแหน่งได้ที่เมนู <b>ข้อมูลอุปกรณ์เครื่องจักร</b>']
    },
    {
        id: 'settings_repair', title: 'ตั้งค่างานแจ้งซ่อม', roles: SUPER, href: 'settings.php',
        intro: 'หมวด <b>แจ้งซ่อม</b> — ตัวเลือกที่ช่างใช้ตอนปิดงาน ระยะเวลา SLA และการแจ้งเตือนทางอีเมล',
        parts: [
        { title: 'ประเภทงาน', shot: 'settings_job_type', steps: [
            { m: 1, t: '<b>ค้นหาประเภทงาน (รหัส หรือชื่อ)</b> — พิมพ์แล้วตารางกรองให้ทันที' },
            { m: 2, t: 'กด <span class="kbd">เพิ่มแถว</span> แล้วใส่ <b>รหัส</b> (ใช้นำหน้ารหัสสินค้าสต็อก) และชื่อประเภทงาน เช่น AC ระบบปรับอากาศ EE ระบบไฟฟ้า — เอาติ๊ก Active ออกเพื่อซ่อนจากตัวเลือก' },
            { m: 3, t: '<span class="kbd">Export</span> — ดาวน์โหลดข้อมูลในตารางเป็นไฟล์ Excel' },
            { m: 4, t: 'กด <span class="kbd">บันทึกข้อมูล</span>' }
        ] },
        { title: 'ชนิดการให้บริการ', shot: 'settings_system_types', steps: [
            { m: 1, t: '<b>ค้นหาชนิดการให้บริการ</b> — พิมพ์แล้วตารางกรองให้ทันที' },
            { m: 2, t: 'ตัวเลือก <b>ชนิดของการบริการ</b> ที่ช่างเลือกตอนปิดงาน เช่น ซ่อมแซม บำรุงรักษา ติดตั้ง/ปรับปรุง — กด <span class="kbd">เพิ่มแถว</span> เพื่อเพิ่ม' },
            { m: 3, t: '<span class="kbd">Export</span> — ดาวน์โหลดข้อมูลในตารางเป็นไฟล์ Excel' },
            { m: 4, t: 'กด <span class="kbd">บันทึกข้อมูล</span>' }
        ] },
        { title: 'กำหนดระยะเวลา SLA', shot: 'settings_job_sla', steps: [
            { m: 1, t: '<b>ระยะเวลาตอบรับ</b> — นับจากแจ้งเรื่องถึงรับงาน' },
            { m: 2, t: '<b>ระยะเวลาแก้ไข</b> — นับจากรับงานถึงปิดงาน (พิมพ์ เช่น 1 hrs, 45 mins)' },
            { m: 3, t: '<span class="kbd">บันทึกข้อมูล</span>' },
            { t: '<b>แถบเตือนด้านบนตาราง</b> — แสดงเมื่อมีประเภทงานที่ยังไม่ได้กรอก <b>SLA 1</b> (ระยะเวลาตอบรับ) · <span class="text-sky-700 font-semibold">สีฟ้า</span> = หน่วยงานมีค่าเริ่มต้น (แถวที่ไม่ระบุประเภทงาน) ระบบใช้ค่านั้นแทน · <span class="text-amber-600 font-semibold">สีส้ม</span> = ไม่มีค่าเริ่มต้น งานประเภทนั้น<b>จะไม่มีการเตือนค้างรับงาน</b> — กดชื่อประเภทงานในแถบเพื่อค้นหาแถวนั้นในตาราง แล้วกรอกและบันทึก' },
            { t: '<b>แจ้งเตือนงานค้างรับ</b> — งานที่ยังไม่มีคนรับเกิน <b>ระยะเวลาตอบรับ</b> ระบบเตือนในกระดิ่งและมือถือ (⏰ ค้างรับงานเกิน SLA N งาน) แล้ว<b>เตือนซ้ำทุกรอบเวลา SLA</b> (อย่างน้อยทุก 15 นาที) จนกว่าจะมีคนรับงาน หรือครบ 24 ชั่วโมง — ส่งถึงช่างที่ได้รับมอบหมาย ถ้ายังไม่มอบหมายส่งถึงทุกคนในหน่วยงาน' }
        ] },
        { title: 'ตั้งค่าเพิ่มเติม', shot: 'settings_job_other', steps: [
            { m: 1, t: '<b>ตั้งค่าหน้าแจ้งซ่อม</b> — เช่น เปิด/ปิดหัวข้อระดับความเร่งด่วน (ปิดแล้วใช้ "ปานกลาง" เป็นค่าเริ่มต้น)' },
            { m: 2, t: '<b>อีเมลแจ้งเตือนแจ้งซ่อม</b> — รายชื่ออีเมลที่จะได้รับแจ้งเมื่อมีการแจ้งซ่อมใหม่' },
            { m: 3, t: '<b>อีเมลแจ้งเตือนประเมินงานซ่อม</b> — รายชื่อผู้รับแบบประเมิน · รายชื่ออีเมลทั้ง 2 หน้ามีปุ่ม <b>Template</b> / <b>นำเข้า Excel</b> เพิ่มทีละมาก ๆ ได้ (ดูบท นำเข้าข้อมูลตั้งค่าจาก Excel และ Template)' },
            { m: 4, t: '<span class="kbd">บันทึกการตั้งค่า</span>' }
        ] }]
    },
    {
        id: 'settings_meter', title: 'ตั้งค่ามิเตอร์', roles: SUPER, href: 'settings.php',
        intro: 'หมวด <b>บันทึกมิเตอร์ น้ำ/ไฟ</b>',
        parts: [
        { title: 'รายการมิเตอร์', shot: 'settings_meters', steps: [
            { m: 1, t: '<b>ค้นหามิเตอร์ (ชื่อ ประเภท หรือสถานที่)</b> — พิมพ์แล้วตารางกรองให้ทันที' },
            { m: 2, t: 'กด <span class="kbd">เพิ่มแถว</span> แล้วใส่ ประเภท (น้ำ / ไฟ / TOU / แก๊ส) ชื่อ ตำแหน่ง <b>ค่าสูงสุดหน้าปัด</b> และ <b>% ที่รับได้</b> — ใช้เตือนเมื่อใช้เกินเกณฑ์' },
            { m: 3, t: '<span class="kbd">Export</span> — ดาวน์โหลดข้อมูลในตารางเป็นไฟล์ Excel' },
            { m: 4, t: '<span class="kbd">บันทึกข้อมูล</span>' }
        ] },
        { title: 'ช่วงเวลาที่บันทึก', shot: 'settings_meters_time', steps: [
            { m: 1, t: '<b>ค้นหาช่วงเวลาที่บันทึก</b> — พิมพ์แล้วตารางกรองให้ทันที' },
            { m: 2, t: 'กด <span class="kbd">เพิ่มแถว</span> แล้วใส่ชื่อรอบและเวลา เช่น "รอบเช้า 08:00" — แสดงเป็นตัวเลือกตอนเพิ่มบันทึก' },
            { m: 3, t: '<span class="kbd">Export</span> — ดาวน์โหลดข้อมูลในตารางเป็นไฟล์ Excel' },
            { m: 4, t: 'กด <span class="kbd">บันทึกข้อมูล</span>' }
        ] }]
    },
    {
        id: 'settings_other', title: 'อะไหล่ คลังสินค้า ผู้อนุมัติ PR และผู้ประเมิน/ตรวจรับ PM', roles: SUPER, href: 'settings.php',
        intro: 'หมวด <b>อะไหล่และวัสดุ</b> และ <b>แผน PM</b>',
        parts: [
        { title: 'รายการอะไหล่และวัสดุ', shot: 'settings_spares', steps: [
            { m: 1, t: '<b>ค้นหาอะไหล่/วัสดุ (รหัส หรือชื่อ)</b> — พิมพ์แล้วตารางกรองให้ทันที' },
            { m: 2, t: 'กด <span class="kbd">เพิ่มแถว</span> แล้วแก้ไขรายการสินค้าแบบตาราง: รหัส ประเภทงาน ชื่อ รุ่น ราคา/หน่วย หน่วย และคลังที่จัดเก็บ' },
            { m: 3, t: '<span class="kbd">Export</span> — ดาวน์โหลดข้อมูลในตารางเป็นไฟล์ Excel' },
            { m: 4, t: '<span class="kbd">บันทึกข้อมูล</span> — จำนวนคงเหลือให้ใช้เมนู <b>จัดการสต็อก</b> (รับเข้า / ปรับยอด)' }
        ] },
        { title: 'คลังสินค้า / ตึก', shot: 'settings_warehouses', steps: [
            { m: 1, t: '<b>ค้นหา</b> ชื่อคลังสินค้า / ตึก' },
            { m: 2, t: 'กด <span class="kbd">เพิ่มแถว</span> แล้วพิมพ์ชื่อคลังสินค้า / ตึก (ดับเบิลคลิกที่ชื่อเพื่อแก้ไข) — ชื่อซ้ำในหน่วยงานเดียวกันไม่ได้ ช่องจะเป็นสีแดง' },
            { t: '<b>จำนวนรายการสินค้า</b> — จำนวนสินค้าที่อยู่ในคลังนั้น (แก้ไม่ได้)' },
            { t: '<b>สถานะ</b> — เอาติ๊ก Active ออก = ปิดใช้งาน เลือกคลังนี้ไม่ได้ตอนเพิ่มสินค้าเข้าคลัง ข้อมูลสต็อกเดิมยังอยู่ (ไม่มีการลบคลัง เพื่อไม่ให้ข้อมูลสต็อกค้าง)' },
            { m: 3, t: '<span class="kbd">Export</span> — ดาวน์โหลดรายการคลังเป็นไฟล์ Excel' },
            { m: 4, t: '<span class="kbd">บันทึกข้อมูล</span> — คลังที่เพิ่มหรือแก้ จะแสดงในเมนูคลังของหน้า <b>จัดการสต็อก</b> ทันที' }
        ] },
        { title: 'ผู้อนุมัติ PR', shot: 'settings_pr_approvers', steps: [
            { t: 'หมวด <b>อะไหล่และวัสดุ → ผู้อนุมัติ PR</b> — กำหนดว่าใครเป็น<b>ผู้อนุมัติใบขอซื้อ</b>ของหน่วยงานนี้ ชื่อจะเป็นตัวเลือกในฟอร์มใบขอซื้อ และแสดงในช่องลงนามของใบพิมพ์' },
            { m: 1, t: '<b>ค้นหา</b> ชื่อ Username หรือตำแหน่ง' },
            { m: 2, t: '<b>เฉพาะผู้อนุมัติ</b> — แสดงเฉพาะคนที่ติ๊กไว้ · ด้านบนตารางบอกจำนวนทั้งหมด' },
            { m: 3, t: '<b>ผู้อนุมัติ</b> — ติ๊กเพื่อเพิ่ม เอาติ๊กออกเพื่อยกเลิก (ช่องที่แก้เป็นสีเหลืองจนกว่าจะบันทึก)' },
            { m: 4, t: '<span class="kbd">Export</span> — ดาวน์โหลดรายชื่อเป็นไฟล์ Excel' },
            { m: 5, t: '<span class="kbd">บันทึกข้อมูล</span> — มีผลกับฟอร์มใบขอซื้อที่เปิดใหม่ทันที' }
        ] },
        { title: 'รายการหัวข้อประเมิน', shot: 'settings_pm_feedback', steps: [
            { m: 1, t: '<b>ค้นหาหัวข้อประเมิน</b> — พิมพ์แล้วตารางกรองให้ทันที' },
            { m: 2, t: 'หัวข้อที่ใช้ประเมินผลการปฏิบัติงาน PM และ <b>ลำดับการแสดงผล</b> — กด <span class="kbd">เพิ่มแถว</span> เพื่อเพิ่ม เอาติ๊ก Active ออกเพื่อไม่ใช้หัวข้อนั้น' },
            { m: 3, t: '<span class="kbd">Export</span> — ดาวน์โหลดข้อมูลในตารางเป็นไฟล์ Excel' },
            { m: 4, t: 'กด <span class="kbd">บันทึกข้อมูล</span>' }
        ] },
        { title: 'ผู้ประเมิน PM', shot: 'settings_pm_evaluators', steps: [
            { t: 'กำหนดว่าใครในหน่วยงานนี้<b>ประเมินผลงาน PM</b> ได้ (แท็บ <b>ประเมิน PM</b> ในเมนูวางแผน PM) — รายชื่อคือผู้ใช้ทุกคนของหน่วยงาน' },
            { m: 1, t: '<b>ค้นหา</b> ชื่อ Username หรือตำแหน่ง' },
            { m: 2, t: '<b>เฉพาะผู้ประเมิน</b> — แสดงเฉพาะคนที่ติ๊กไว้ · ด้านบนตารางบอกจำนวนผู้ประเมินทั้งหมด' },
            { m: 3, t: '<b>ผู้ประเมิน</b> — ติ๊กเพื่อให้สิทธิ์ประเมิน เอาติ๊กออกเพื่อยกเลิก (แถวที่แก้จะเป็นสีเหลืองจนกว่าจะบันทึก)' },
            { m: 4, t: '<span class="kbd">Export</span> — ดาวน์โหลดรายชื่อเป็นไฟล์ Excel' },
            { m: 5, t: '<span class="kbd">บันทึกข้อมูล</span> — มีผลทันที ผู้ประเมินเปิดแท็บประเมิน PM ใหม่ก็ประเมินได้' }
        ] },
        { title: 'ผู้ตรวจรับ PM', shot: 'settings_pm_approvers', steps: [
            { t: 'กำหนดว่าใคร<b>ตรวจรับ</b>หรือส่งกลับแก้ไขงาน PM ได้ — ใช้เมื่อเปิด <b>ต้องให้หัวหน้าช่างตรวจรับงาน</b> ที่หน้า <b>แผน PM → การบันทึกผล PM</b>' },
            { m: 1, t: '<b>ค้นหา</b> ชื่อ Username หรือตำแหน่ง' },
            { m: 2, t: '<b>เฉพาะผู้ตรวจรับ</b> — แสดงเฉพาะคนที่ติ๊กไว้ · ด้านบนตารางบอกจำนวนทั้งหมด' },
            { m: 3, t: '<b>ผู้ตรวจรับ</b> — ติ๊กเพื่อเพิ่ม เอาติ๊กออกเพื่อยกเลิก (ช่องที่แก้เป็นสีเหลืองจนกว่าจะบันทึก)' },
            { m: 4, t: '<span class="kbd">Export</span> — ดาวน์โหลดรายชื่อเป็นไฟล์ Excel' },
            { m: 5, t: '<span class="kbd">บันทึกข้อมูล</span> — ผู้ตรวจรับใช้แท็บ <b>ตรวจรับ PM</b> ในเมนูวางแผน PM (หน้างาน)' }
        ] }],
        tips: ['<b>Super Admin ประเมินและตรวจรับ PM ได้เสมอ</b> ไม่ต้องติ๊ก', 'คอลัมน์ <b>ตำแหน่ง</b> แสดงตามที่ตั้งในหน้า <b>ตั้งค่าผู้ใช้งาน</b> — แก้ตำแหน่งที่หน้านั้น', 'ระบบบันทึกชื่อ<b>ผู้ที่ล็อกอิน</b>เป็นผู้ประเมิน — ให้แต่ละคนใช้บัญชีของตัวเอง', 'ผู้ที่ไม่ได้เป็นผู้ประเมินยังเปิดแท็บประเมิน PM ได้ แต่ดูสถานะได้อย่างเดียว']
    }]
}];

// คำถามที่พบบ่อย: [หมวด, คำถาม, คำตอบ, id บทที่เกี่ยวข้อง (แสดงลิงก์เฉพาะบทที่ผู้ใช้มีสิทธิ์)]
const FAQ = [
    ['ทั่วไป', 'ไม่เห็นเมนูที่ต้องใช้', 'เมนูแสดงตามสิทธิ์ของบัญชี ติดต่อผู้ดูแลระบบเพื่อขอสิทธิ์', 'main'],
    ['ทั่วไป', 'ต้องการเปลี่ยนรหัสผ่านของตัวเอง', 'กดชื่อผู้ใช้ที่มุมขวาบน → เปลี่ยนรหัสผ่าน แล้วกรอกรหัสผ่านเดิม รหัสผ่านใหม่ และยืนยันรหัสผ่านใหม่', 'change_password'],
    ['ทั่วไป', 'ต้องการให้ใบพิมพ์มีโลโก้บริษัทลูกค้า', 'Admin ไปที่ ตั้งค่าข้อมูล → ตั้งค่าข้อมูลพื้นฐาน → โลโก้หน่วยงาน (ใบพิมพ์) แล้วคลิกหรือลากรูปมาวางที่กรอบโลโก้ — โลโก้จะแสดงคู่กับโลโก้ PROACTIVE ในใบพิมพ์ทุกใบ', 'settings_agency_logo'],
    ['ทั่วไป', 'โลโก้หน่วยงานในใบพิมพ์เล็กเกินไป หรืออยากย้ายไปไว้ซ้าย', 'ที่หน้าโลโก้หน่วยงาน (ใบพิมพ์) ส่วน <b>การจัดวางโลโก้</b> — ปรับ <b>ขนาด</b> (สูงสุด 250%) เลือก <b>ตำแหน่ง</b> ก่อน/ต่อจากโลโก้ PROACTIVE และ <b>การจัดแนวตั้ง</b> แล้วกดบันทึก · ถ้ายังดูเล็ก ให้ตัดขอบว่างรอบรูปโลโก้ออกก่อนอัปโหลด', 'settings_agency_logo'],
    ['ทั่วไป', 'บันทึกงานแจ้งซ่อมย้อนหลังแล้ว ตัวเลขใน Dashboard ไปอยู่วันไหน', 'Dashboard นับงานแจ้งซ่อมตาม <b>วันที่แจ้งซ่อม</b> ที่กรอกในใบแจ้ง ไม่ใช่วันที่บันทึกเข้าระบบ — งานที่บันทึกย้อนหลังจะไปอยู่ในวันที่แจ้งจริง ให้เลือกช่วงวันที่ให้ครอบคลุมวันนั้น', 'dashboard'],
    ['ทั่วไป', 'ลืมรหัสผ่าน', 'กด <b>ลืมรหัสผ่าน?</b> ที่หน้าเข้าสู่ระบบ กรอกอีเมลของบัญชี แล้วใส่รหัส OTP ที่ได้ทางอีเมลเพื่อตั้งรหัสใหม่ · ยังไม่ได้ตั้งอีเมล ให้ติดต่อผู้ดูแลระบบกดคืนค่ารหัสผ่านตั้งต้น (ปุ่ม ↺ ในหน้าตั้งค่าผู้ใช้งาน)', 'forgot_password'],
    ['ทั่วไป', 'ไม่ได้รับอีเมลรหัส OTP', 'ดูในจดหมายขยะ (Spam) · รอ 1–2 นาทีแล้วกดส่งรหัสอีกครั้ง · ตรวจว่าอีเมลตรงกับที่ตั้งไว้ในบัญชี (ระบบไม่บอกว่าอีเมลไหนมีบัญชี) · ยังไม่ได้ ให้ผู้ดูแลระบบตรวจหน้าตั้งค่าอีเมล (SMTP)', 'forgot_password'],
    ['ทั่วไป', 'มีรายชื่อเครื่องจักร / อะไหล่ / ผู้ใช้ เป็นไฟล์ Excel อยู่แล้ว ต้องพิมพ์ใหม่ไหม', 'ไม่ต้อง — ในหน้าตั้งค่ากดปุ่ม นำเข้า Excel แล้วเลือกไฟล์ (หรือกด Template เพื่อได้ไฟล์ที่มีหัวคอลัมน์ครบ) ระบบตรวจทุกแถวก่อนบันทึก รายการที่มีอยู่แล้วเลือกอัปเดตหรือข้ามได้', 'settings_import'],
    ['ทั่วไป', 'เพิ่มหรือแก้ชื่อคลังสินค้า / ตึก ทำที่ไหน', 'เมนู ตั้งค่าข้อมูล → อะไหล่และวัสดุ → คลังสินค้า / ตึก (สำหรับผู้ดูแลระบบ) — คลังที่ไม่ใช้แล้วให้เอาติ๊ก Active ออก', 'settings_other'],
    ['ทั่วไป', 'เข้าสู่ระบบไม่ได้ ขึ้นว่าหน่วยงานหมดสัญญาแล้ว', 'เลยวันสิ้นสุดสัญญาของหน่วยงานแล้ว ผู้ใช้ในหน่วยงานนั้นจึงเข้าสู่ระบบไม่ได้ (วันสิ้นสุดสัญญายังใช้ได้ทั้งวัน) — ติดต่อผู้ดูแลระบบเพื่อต่อสัญญา ถ้าบัญชีอยู่หลายหน่วยงาน จะเข้าได้เฉพาะหน่วยงานที่ยังไม่หมดสัญญา', null],
    ['ทั่วไป', 'บนมือถือ / แท็บเล็ตหาเมนูไม่เจอ', 'เมนูหลักอยู่ที่แถบด้านล่างของจอ (หน้าหลัก งานซ่อม แจ้งซ่อม แชท) ส่วนเมนูอื่นทั้งหมด รวมถึง สแกน QR ทดสอบแจ้งเตือน เปลี่ยนรหัสผ่าน และออกจากระบบ กดปุ่ม <b>เมนู</b> ที่มุมขวาล่าง', 'main'],
    ['ทั่วไป', 'ตัวอักษรเล็ก (หรือใหญ่) เกินไป', 'เลือกขนาดตัวอักษรที่เมนู "การแสดงผล" (จอมือถือแคบปรับได้สูงสุดประมาณ 110%–130%) มีผลทันทีกับทุกหน้า และจำไว้ในเครื่องนั้น', 'display_settings'],
    ['ทั่วไป', 'ส่งออกข้อมูลในตารางเป็น Excel ทำอย่างไร', 'กดปุ่ม "ส่งออก Excel" สีเขียวเหนือตาราง (หน้าข้อมูลแจ้งซ่อม ข้อมูลเครื่องจักร มิเตอร์ และสต๊อก) หรือคลิกขวาที่ตารางแล้วเลือก Excel Export — ใช้บนคอมพิวเตอร์/แท็บเล็ต', 'repair_list'],
    ['ทั่วไป', 'ข้อมูลไม่อัปเดต', 'กดปุ่มรีเฟรช/โหลดใหม่ของหน้านั้น หรือเลือกเมนูเดิมอีกครั้ง', null],
    ['ทั่วไป', 'ตัวเลขสีแดงบนกระดิ่งคืออะไร', 'จำนวนการแจ้งเตือนที่ยังไม่อ่าน กดกระดิ่งเพื่อดู หรือกด "อ่านทั้งหมด" ในหน้าการแจ้งเตือน', 'notifications'],
    ['ทั่วไป', 'ใช้บนมือถือได้ไหม', 'ได้ทุกเมนู หน้าจอปรับตามขนาดอัตโนมัติ และเข้าสู่ระบบด้วยการสแกน QR Code ได้', 'qr_login'],
    ['แจ้งซ่อม', 'ดูรูปที่แนบให้ใหญ่ / ซูม / เลื่อนรูปอย่างไร', 'กดที่รูปในรายการ จะเปิดเต็มจอ — ปัดซ้าย/ขวาหรือลากด้วยเมาส์เพื่อเปลี่ยนรูป ถ่างสองนิ้ว แตะสองครั้ง หรือหมุนล้อเมาส์เพื่อซูม กด ✕ หรือ Esc เพื่อปิด', 'repair_list'],
    ['แจ้งซ่อม', 'แนบรูปหรือวิดีโอไม่ได้', 'รูปแนบได้สูงสุด 5 รูป (JPG / PNG / WEBP) วิดีโอ 1 คลิป ไม่เกิน 30 วินาที — คลิปยาวให้ตัดช่วงก่อนส่ง', 'repair'],
    ['แจ้งซ่อม', 'แจ้งซ่อมแล้ว จะรู้ได้อย่างไรว่าช่างรับงานแล้ว', 'ดูสถานะในเมนูข้อมูลแจ้งซ่อม: รอดำเนินการ → กำลังดำเนินการ (ช่างรับงานแล้ว) → เสร็จสิ้น · งานที่ค้างรับเกิน SLA ระบบจะเตือนช่างซ้ำจนกว่าจะมีคนรับ', 'repair_list'],
    ['แจ้งซ่อม', 'ขึ้นเดือนใหม่แล้ว งานเดือนก่อนที่ยังไม่เสร็จหายไปไหม', 'ไม่หาย — การ์ดรอดำเนินการ / กำลังดำเนินการในหน้าหลักนับงานค้างทั้งหมด และมีแถบเตือนสีส้มบอกงานที่ค้างจากก่อนช่วงที่เลือก กด "ดูรายการ" เพื่อเปิดทั้งหมด (บนมือถือเลือกชิป "งานค้าง")', 'dashboard'],
    ['แจ้งซ่อม', 'งานรออะไหล่ / ส่งต่อผู้รับเหมา ควรบันทึกอย่างไร', 'เปิดรายละเอียดงานซ่อม แล้วกด "พักงาน" ในขั้นที่ 2 เลือกเหตุผล (รออะไหล่ให้ค้นหาอะไหล่จากทุกคลัง) — เมื่ออะไหล่เข้าคลังระบบแจ้งเตือน แล้วกด "กลับมาดำเนินการ"', 'repair_hold'],
    ['แจ้งซ่อม', 'อยากให้ไทม์ไลน์งานช่างแสดงวันที่ / ชื่อช่างเป็นหัวตาราง', 'เมนูประวัติงานช่าง แท็บไทม์ไลน์ (รายวัน) หรือ (ทีม) กดปุ่ม <b>สลับแกน</b> ข้างปุ่มซูม กดอีกครั้งเพื่อกลับ', 'work_history'],
    ['แจ้งซ่อม', 'แจ้งซ่อมผิด ต้องการยกเลิก', 'ในเมนูข้อมูลแจ้งซ่อม กดปุ่ม <b>⋯</b> ท้ายแถวของงาน → <b>ยกเลิกใบงาน</b> (ยกเลิกได้เฉพาะงานที่ยังไม่ปิด)', 'repair_list'],
    ['แจ้งซ่อม', 'ปุ่มพิมพ์ใบงาน / แบบประเมิน หายไปไหน', 'รวมอยู่ในปุ่ม <b>⋯</b> ท้ายแถวของงาน (พิมพ์ใบงาน · ตรวจสอบ/ส่งแบบประเมิน · ยกเลิกใบงาน) — จุดสีเขียวที่ปุ่ม ⋯ คือประเมินแล้ว', 'repair_list'],
    ['แชท', 'ผู้แจ้งส่งข้อความมา ดูได้ที่ไหน', 'เมนู <b>แชท</b> (มือถือ: ปุ่มแชทที่แถบด้านล่าง) หรือปุ่มแชทในแถวของงาน / ปุ่มแชทที่หัวใบงาน (เปิดกล่องแชทที่มุมขวาล่าง — บนมือถือเปิดเต็มจอ) — มีแจ้งเตือน 💬 ข้อความจากผู้แจ้ง ในกระดิ่ง แตะเพื่อเปิดแชทนั้นทันที', 'repair_chat'],
    ['แชท', 'ส่งข้อความในแชทไม่ได้', 'แชทคุยได้จนถึง 3 วันหลังปิดงาน (หรือยกเลิก) หลังจากนั้นอ่านย้อนหลังได้อย่างเดียว — ใช้แท็บ <b>ยังคุยได้</b> เพื่อดูเฉพาะแชทที่ยังส่งข้อความได้ · ข้อความที่ขึ้น <b>⚠ ส่งไม่สำเร็จ</b> จะแสดงสาเหตุไว้ กด <b>ส่งอีกครั้ง</b> หรือ <b>ลบ</b> (เน็ตหลุด => กลับมาออนไลน์แล้วส่งให้เอง)', 'repair_chat'],
    ['แชท', 'ช่างอีกคนตอบผู้แจ้งไปแล้วหรือยัง', 'ในกระดิ่งแจ้งเตือนจะขึ้น <b>✓ ตอบแล้วโดย (ชื่อ)</b> ต่อท้ายข้อความจากผู้แจ้ง และได้รับแจ้งเตือนแบบเงียบ — ในแชทดู ✓✓ อ่านแล้ว N ใต้ข้อความล่าสุดเพื่อดูว่าผู้แจ้งเปิดอ่านแล้วหรือยัง', 'repair_chat'],
    ['แชท', 'ไม่เห็นเมนูแชท', 'เมนูแชทเปิด/ปิดต่อหน่วยงานและต่อระดับผู้ใช้ — ให้ Super Admin เปิดที่หน้าตั้งค่าหน่วยงาน (สิทธิ์การใช้งานระบบ → แชทงานซ่อม) · ต้องเปิดทั้งฝั่ง<b>เจ้าหน้าที่</b>และ<b>ผู้ใช้งานทั่วไป</b> — ถ้าเปิดไว้ฝั่งเดียว ตอนบันทึกระบบจะเตือนและให้เลือกเปิด/ปิดอีกฝั่งให้ตรงกัน', 'user_levels'],
    ['แจ้งซ่อม', 'ส่งแบบประเมินไม่ได้', 'ต้องปิดงานให้เป็นสถานะเสร็จสิ้นก่อน จึงจะส่งแบบประเมินได้', 'repair_eval'],
    ['แจ้งซ่อม', 'สแกน QR ที่ตัวเครื่องแล้วไปหน้าไหน', 'เปิดหน้าประวัติเครื่องจักร ดูข้อมูลเครื่องและประวัติซ่อม แล้วกด "แจ้งซ่อมเครื่องจักรนี้" ได้เลย', 'qr'],
    ['งาน PM', 'งาน PM ไม่ขึ้นในปฏิทิน', 'ตรวจตัวกรองด้านซ้าย (กด "ล้างค่า") และเดือนที่ดูอยู่ — ถ้ายังไม่ขึ้น แผนอาจยังไม่ได้ใส่วันเริ่มทำ', 'pm_calendar'],
    ['งาน PM', 'ทำงาน PM ตามวันที่กำหนดไม่ได้', 'เลื่อนงานได้ที่แท็บเลื่อนแผน PM โดยต้องระบุเหตุผลทุกครั้ง', 'pm_postpone'],
    ['งาน PM', 'งาน PM ตรงกับวันหยุด', 'ตั้งวันหยุดและวิธีจัดการ (เลื่อนไป / เลื่อนมาก่อน / หยุดทำ) ที่แท็บจัดการวันหยุด แล้วกด "คำนวณแผนใหม่"', 'pm_holiday'],
    ['งาน PM', 'ตัวเลขในช่องของตารางแผน PM รายปีคืออะไร', 'จำนวนครั้งของงานในช่องนั้น (รายปีแบ่งเดือนละ 4 ช่อง) — ดูทีละวันได้ที่มุมมองรายเดือนหรือรายสัปดาห์', 'pm_schedule'],
    ['งาน PM', 'งานเช็คชีตเดียวกันมีหลายร้อยใบ ต้องกดบันทึกทีละใบไหม', 'ไม่ต้อง — กดที่งานในปฏิทินแล้วเลือก "บันทึกพร้อมกันหลายเครื่อง" (หรือกด +N ในช่องวัน) ตรวจทีละเครื่อง (ปกติแตะเดียว) แล้วเลือกผู้ตรวจและเซ็นครั้งเดียวตอนส่ง ระบบสร้างใบงานแยกให้ทุกเครื่อง', 'pm_batch'],
    ['งาน PM', 'บันทึกพร้อมกันแล้วบางเครื่องไม่สำเร็จ', 'เครื่องที่ไม่สำเร็จขึ้นสถานะ "ส่งไม่สำเร็จ" พร้อมเหตุผลในรายการ แก้แล้วกด "ส่งที่ครบแล้ว" อีกครั้ง — ถ้าทุกเครื่องขึ้นว่าไม่พบเลขที่เอกสาร ให้ผู้ดูแลใส่เลขที่เอกสารของเช็คชีตก่อน', 'pm_batch'],
    ['งาน PM', 'ใครประเมินผลงาน PM ได้ / ทำไมไม่เห็นแท็บประเมิน PM', 'แท็บประเมิน PM เห็นเฉพาะ Super Admin และผู้ที่ผู้ดูแลระบบกำหนดไว้ที่ ตั้งค่าข้อมูล → การประเมินผล PM → ผู้ประเมิน PM — ถ้าต้องประเมินแต่ไม่เห็นแท็บ ให้ผู้ดูแลระบบเพิ่มชื่อในรายชื่อผู้ประเมิน', 'pm_evaluate'],
    ['งาน PM', 'ออกรายงาน PM ส่งหน่วยงาน ทำที่ไหน', 'เมนูวางแผน PM → โหมดจัดการแผน → แท็บรายงาน PM เลือกช่วงข้อมูล แล้วเลือก PM History / รายงานสรุป / รายงานรายเครื่อง จากนั้นกดพิมพ์ (Save PDF) หรือดาวน์โหลด Excel', 'pm_report'],
    ['งาน PM', 'ข้อมูลเยอะ พิมพ์รายงานแล้วช้า / ค้าง', 'ในกล่องส่งออก เลือก "แบ่งไฟล์ละ" ให้น้อยลง (เช่น 200 ใบงาน หรือ 10–30 เครื่อง) แล้วกดพิมพ์ทีละไฟล์ — ไฟล์ที่พิมพ์แล้วเป็นสีเขียว และระบบเลื่อนไปไฟล์ถัดไปให้เอง', 'pm_report'],
    ['งาน PM', '"ครั้งก่อนหน้า" กับ "ทำล่าสุด" ในรายงาน PM ต่างกันอย่างไร', 'ทำล่าสุด = วันที่ทำ PM ล่าสุดของเครื่องนั้น นับถึงวันสุดท้ายของช่วงรายงาน · ครั้งก่อนหน้า = ครั้งที่ทำก่อนหน้านั้น (ตรงกับ "ทำครั้งล่าสุด" ที่แสดงในใบงานของรอบล่าสุด)', 'pm_report'],
    ['งาน PM', 'ดูผลการประเมินของใบงานได้ที่ไหน', 'เปิดใบงานที่บันทึกแล้ว (ดูประวัติ / ดูใบงาน) ท้ายใบงานมีการ์ด "ผลการประเมิน" — ในแท็บประเมิน PM เลือก "ประเมินแล้ว" เพื่อดูคะแนนเฉลี่ยของแต่ละใบ', 'pm_evaluate'],
    ['งาน PM', 'งานที่ต้องทำบนมือถือ หาปุ่มรายวัน/7 วัน หรือรวมงานค้างไม่เจอ', 'กดไอคอนตัวกรอง (แถบเลื่อน) ข้างปุ่มโหลดใหม่ — ถ้ามีจุดสีส้มแปลว่ามีตัวกรองที่ไม่ใช่ค่าเริ่มต้นอยู่', 'pm_daily'],
    ['งาน PM', 'บันทึกใบงาน PM ไม่ผ่าน', 'ดูขั้นสรุปว่ายังมีข้อที่ไม่ได้ตรวจหรือไม่ จุดที่บังคับถ่ายรูปต้องแนบรูป และต้องเลือกชื่อผู้ปฏิบัติงานพร้อมเซ็นชื่อ', 'pm_worksheet'],
    ['มิเตอร์และสต็อก', 'เลขมิเตอร์ครั้งนี้น้อยกว่าครั้งก่อน', 'ในหัวข้อ "เริ่มนับใหม่" ถ้าหน้าปัดวิ่งครบรอบให้เลือก "หน้าปัดวนรอบ" ถ้าเปลี่ยนมิเตอร์ใหม่ให้เลือก "เปลี่ยนมิเตอร์" แล้วกรอกเลขเริ่มต้นของมิเตอร์ใหม่', 'meter'],
    ['มิเตอร์และสต็อก', 'กราฟมิเตอร์ในหน้าหลักไม่ตรงกับหน้าบันทึกค่ามิเตอร์', 'กราฟ Energy Monitoring ใช้วิธีคำนวณเดียวกับช่อง "รวม" ของหน้าบันทึกค่ามิเตอร์ — ตรวจว่าเลือกช่วงวันที่ตรงกัน และวันที่ค่าสูงผิดปกติไม่ได้เลือก "เริ่มนับใหม่" ไว้โดยไม่ตั้งใจ มิเตอร์ชื่อซ้ำกันจะแยกเส้นโดยมีรหัสต่อท้าย เช่น (#70)', 'dashboard'],
    ['มิเตอร์และสต็อก', 'จำนวนอะไหล่ในระบบไม่ตรงกับของจริง', 'ใช้ปุ่ม "ปรับยอด" ในเมนูจัดการสต็อก เพื่อให้มีประวัติการแก้ไข', 'stock_move'],
    ['มิเตอร์และสต็อก', 'ต้องการทำใบขอซื้ออะไหล่ / ของที่ยังไม่มีในสต็อก', 'ติ๊กเลือกสินค้าในหน้าจัดการสต็อก แล้วกด <b>ขอซื้อ</b> — ในฟอร์มใช้กล่อง <b>เพิ่มรายการ</b>: แท็บ <b>สินค้าในสต็อก</b> ค้นหาเพิ่มสินค้า หรือแท็บ <b>นอกสต็อก</b> เพิ่มของที่ไม่มีในระบบ บันทึกแล้วพิมพ์ได้ที่เมนู ใบขอซื้อ (PR) · แก้ไขใบภายหลังก็เพิ่ม/เอารายการออกได้แบบเดียวกัน', 'stock_pr'],
    ['มิเตอร์และสต็อก', 'ใบขอซื้อไม่แสดงชื่อผู้อนุมัติ / ไม่มีช่องให้เลือก', 'ให้ Super Admin ตั้งรายชื่อที่ ตั้งค่าข้อมูล → อะไหล่และวัสดุ → ผู้อนุมัติ PR ก่อน แล้วกดแก้ไขใบเพื่อเลือกผู้อนุมัติ', 'stock_pr'],
    ['มิเตอร์และสต็อก', 'ไม่มีช่องติ๊กเลือกสินค้า / กดรับเข้า ปรับยอด ขอซื้อ ไม่ได้', 'ผู้ใช้ที่ตำแหน่งเป็น <b>ช่าง</b> ดูข้อมูลสต็อกได้อย่างเดียว ให้ผู้ที่มีตำแหน่งอื่น (เช่น เจ้าหน้าที่ธุรการ) หรือผู้ดูแลระบบเป็นผู้ทำรายการ', 'stock'],
    ['เครื่องจักร', 'แนบคู่มือการใช้งานของเครื่องจักรไว้ในระบบได้ไหม', 'ได้ ที่ช่องเอกสารแนบเพิ่มเติมในฟอร์มลงทะเบียน/แก้ไขเครื่องจักร ไม่เกิน 10 ไฟล์ต่อเครื่อง ไฟล์ละไม่เกิน 20 MB', 'machine'],
    ['เครื่องจักร', 'เลือกไฟล์เอกสารแนบแล้ว แต่ไม่ขึ้นในระบบ', 'ไฟล์ที่เลือกจะเป็นแถบเหลือง <b>รอบันทึก</b> ต้องกด <b>บันทึกข้อมูล</b> ก่อน — รองรับ PDF, Word, Excel, PowerPoint, JPG/PNG และ TXT', 'machine'],
    ['เครื่องจักร', 'สแกน QR ที่เครื่องแล้วไม่เห็นเอกสารแนบ', 'เอกสารแนบเปิดได้เฉพาะผู้ที่ล็อกอินในหน่วยงานของเครื่องนั้น — เปิดจากหน้าข้อมูลเครื่องจักร กดไอคอนประวัติการแจ้งซ่อม (หน้าที่เปิดจาก QR แสดงวันที่ติดตั้ง แต่ไม่แสดงเอกสาร)', 'machine'],
    ['เครื่องจักร', 'พิมพ์ QR Code หลายร้อยเครื่องแล้วช้า / เบราว์เซอร์ค้าง', 'เกิน 200 เครื่องจะมีช่อง <b>แบ่งพิมพ์เป็นชุด</b> เลือก 200 / 500 / 1000 ป้ายต่อชุด แล้วพิมพ์ทีละชุด', 'machine'],
    ['งาน PM', 'ผู้ตรวจรับ PM กับผู้ประเมิน PM ต่างกันอย่างไร', '<b>ผู้ตรวจรับ</b> ตรวจงานที่ช่างบันทึก แล้วรับงานหรือส่งกลับแก้ไข (งานจะนับว่าเสร็จเมื่อตรวจรับ) · <b>ผู้ประเมิน</b> ให้คะแนน 1–5 กับงานที่เสร็จแล้ว', 'pm_approve'],
    ['งาน PM', 'บันทึกผล PM แล้ว แต่งานยังไม่ขึ้นว่าเสร็จ', 'ถ้าสถานะเป็น <b>รอตรวจรับ</b> แสดงว่าหน่วยงานเปิดขั้นตรวจรับ งานจะเสร็จเมื่อหัวหน้าช่างกดตรวจรับ', 'pm_approve'],
    ['งาน PM', 'งาน PM ที่บันทึกแล้วกลับมาเป็นยังไม่ทำ', 'อาจถูกส่งกลับแก้ไขหรือยกเลิกผลบันทึก — เปิดใบงานจะเห็นเหตุผล แล้วตรวจและบันทึกใหม่ (ใช้เลขที่เอกสารเดิม)', 'pm_approve'],
    ['มิเตอร์และสต็อก', 'แก้ไขหรือยกเลิกใบขอซื้อไม่ได้', 'ทำได้เฉพาะผู้สร้างใบหรือผู้ดูแลระบบ และใบต้องเป็นสถานะ <b>รออนุมัติ</b> — ใบที่อนุมัติแล้วต้องให้ผู้อนุมัติ (หรือ Super Admin) ลบลายเซ็นผู้อนุมัติก่อน', 'stock_pr'],
    ['มิเตอร์และสต็อก', 'เปลี่ยนรายชื่อผู้อนุมัติ PR แล้ว ใบเก่าเปลี่ยนตามไหม', 'ใบที่เลือกผู้อนุมัติไว้แล้วไม่เปลี่ยน · ใบเก่าที่ไม่เคยเลือกจะแสดงชื่อเมื่อตั้งผู้อนุมัติไว้คนเดียว', 'stock_pr'],
    ['มิเตอร์และสต็อก', 'กดอนุมัติใบขอซื้อในระบบได้ไหม', 'ได้ — เปิดใบจากไอคอน 🖨 แล้วกด <b>เซ็นผู้อนุมัติ</b> สถานะจะเป็น <b>อนุมัติ</b> (ต้องเป็นผู้อนุมัติของใบนั้น)', 'stock_pr'],
    ['มิเตอร์และสต็อก', 'ชื่อในช่องลงนามใบขอซื้อไม่มีนามสกุล', 'ให้ผู้ดูแลระบบเติมนามสกุลของบัญชีที่หน้าตั้งค่าผู้ใช้งาน (กรณีชื่อในใบตรงกับชื่อบัญชี) หรือลบลายเซ็นแล้วเซ็นใหม่ โดยกรอกชื่อ-นามสกุลให้ครบ', 'stock_pr'],
    ['มิเตอร์และสต็อก', 'เปิดใบขอซื้อแล้วไม่มีปุ่มเซ็น', 'ปุ่มแสดงเฉพาะช่องที่มีสิทธิ์และยังไม่ได้เซ็น — ผู้อนุมัติต้องเป็นคนที่ระบุในใบ หรืออยู่ในรายชื่อผู้อนุมัติ PR (กรณีใบไม่ระบุ) และใบต้องไม่ถูกยกเลิก', 'stock_pr'],
    ['มิเตอร์และสต็อก', 'ใบพิมพ์มีวันที่ / URL ที่ขอบกระดาษ', 'เป็นหัวท้ายกระดาษของเบราว์เซอร์ ปิดได้ที่หน้าต่างสั่งพิมพ์ → More settings → เอาติ๊ก <b>Headers and footers</b> ออก', 'stock_pr'],
    ['สัญญาหน่วยงาน', 'แก้วันเริ่ม / วันสิ้นสุดในฟอร์มหน่วยงานไม่ได้', 'วันที่ของหน่วยงานมาจากรอบสัญญาล่าสุด ให้แก้ที่ <b>ประวัติสัญญา</b>', 'agency_contract', SUPER],
    ['สัญญาหน่วยงาน', 'ต่อสัญญาแล้วต้องกดบันทึกข้อมูลของฟอร์มอีกไหม', 'ไม่ต้อง — กดบันทึกในหน้าต่างรอบสัญญาแล้วมีผลทันที', 'agency_contract', SUPER],
    ['ติดตั้งแอป / แจ้งเตือน', 'ติดตั้งแอป EasyPro บนมือถืออย่างไร', 'เปิดหน้าติดตั้งแอป (เมนูชื่อผู้ใช้ → ติดตั้งแอปบนมือถือ หรือสแกน QR จากหน้านั้นบนคอม) — iPhone: Safari → แชร์ → เพิ่มไปยังหน้าจอโฮม · Android: กดปุ่ม ติดตั้งแอป', 'app', 'all'],
    ['ติดตั้งแอป / แจ้งเตือน', 'ไม่ได้รับแจ้งเตือนบนมือถือ', 'กด <b>ทดสอบแจ้งเตือน</b> ในเมนู ถ้าไม่เด้ง: ตรวจว่ากด <b>เปิด</b> การแจ้งเตือนและอนุญาตแล้ว · iPhone ต้องเป็น iOS 16.4 ขึ้นไปและเปิดจากไอคอนบนหน้าจอโฮม · เคยกดไม่อนุญาต ให้เปิดที่การตั้งค่าเครื่อง → การแจ้งเตือน · ปิดโหมดประหยัดแบตเตอรี่ / ห้ามรบกวน', 'app', 'all'],
    ['ติดตั้งแอป / แจ้งเตือน', 'ปัดแอปทิ้งแล้วยังได้แจ้งเตือนไหม', 'ได้ — แจ้งเตือนส่งถึงเครื่องโดยตรง แม้ปิดหรือปัดแอปทิ้งไปแล้ว (ต้องเปิดการแจ้งเตือนในเครื่องนั้นไว้ก่อน)', 'app', 'all'],
    ['ติดตั้งแอป / แจ้งเตือน', 'แอปต้องอัปเดตเองไหม', 'ไม่ต้อง — เมื่อมีเวอร์ชันใหม่จะขึ้นแถบ มีเวอร์ชันใหม่ของแอป กด อัปเดต (ถ้าพับแอปไว้นานแล้วกลับเข้ามา ระบบนับถอยหลัง 5 วินาทีแล้วอัปเดตให้เอง เว้นแต่กำลังพิมพ์ค้างอยู่หรือกด ไว้ทีหลัง) เสร็จแล้วขึ้นข้อความ อัปเดตเป็นเวอร์ชันล่าสุดแล้ว ไม่ต้องลบหรือติดตั้งใหม่', 'app', 'all'],
    ['ผู้แจ้งซ่อม', 'แจ้งซ่อมแล้ว ดูสถานะได้ที่ไหน', 'ปุ่ม <b>ติดตามงาน</b> ที่แถบด้านล่าง หรือสแกน QR / เปิดลิงก์ติดตามงานที่ได้หลังแจ้งซ่อม (ไม่ต้องเข้าสู่ระบบ) — เมื่อช่างรับงาน พักงาน กลับมาดำเนินการ หรือซ่อมเสร็จ จะมีแจ้งเตือนมาที่มือถือถ้าเปิดไว้', 'rp_track', ['employer', 'admin', 'super_admin']],
    ['ผู้แจ้งซ่อม', 'งานถูกพักไว้นานแล้ว อยากให้ช่างกลับมาดู', 'เปิดงานในหน้าติดตามงาน แล้วกด <b>เตือนช่าง</b> (วันละ 1 ครั้งต่องาน) หรือส่งข้อความในแชทกับช่าง', 'rp_track', ['employer', 'admin', 'super_admin']],
    ['ผู้แจ้งซ่อม', 'อยากสอบถามช่างเพิ่มเติม', 'ปุ่ม <b>แชท</b> ที่แถบด้านล่าง หรือเลื่อนลงไปที่ แชทกับช่าง ในรายละเอียดงาน — คุยได้จนถึง 3 วันหลังปิดงาน', 'rp_chat', ['employer', 'admin', 'super_admin']],
    ['ผู้แจ้งซ่อม', 'ประเมินความพึงพอใจได้ที่ไหน', 'เปิดงานที่ซ่อมเสร็จแล้วในหน้าติดตามงาน แตะดาว 1–5 แล้วกด ส่งการประเมิน (งานละ 1 ครั้ง)', 'rp_track', ['employer', 'admin', 'super_admin']],
    ['ผู้แจ้งซ่อม', 'ลืมรหัสผ่าน / เข้าสู่ระบบไม่ได้', 'กด <b>ลืมรหัสผ่าน?</b> ที่หน้าเข้าสู่ระบบ แล้วตั้งรหัสใหม่ด้วยรหัส OTP ทางอีเมลที่ใช้สมัคร · ไม่ได้ตั้งอีเมลไว้ ให้ติดต่อผู้ดูแลระบบของอาคารให้คืนค่ารหัสผ่าน', null, ['employer']],
    ['ผู้ดูแลระบบ', 'ให้ผู้แจ้งซ่อมสมัครบัญชีเองได้ไหม', 'ได้ — ตั้งค่าข้อมูล → ตั้งค่าผู้ใช้งาน → <b>ลิงก์สมัครสมาชิก</b> สร้างลิงก์แล้วส่งต่อ หรือพิมพ์ป้าย QR ติดประกาศ ผู้สมัครเป็นระดับผู้ใช้งานทั่วไปของหน่วยงานนั้น', 'invite', ADMIN],
    ['ผู้ดูแลระบบ', 'ช่างบางคนไม่ควรเห็นบางเมนู', 'Super Admin ตั้งเมนูของแต่ละระดับ (ช่าง / หัวหน้าช่าง / Admin / ผู้ใช้งานทั่วไป) ได้ที่หน้าตั้งค่าหน่วยงาน → ✎ → สิทธิ์การใช้งานระบบ แล้วกำหนดระดับของแต่ละคนที่ตั้งค่าผู้ใช้งาน', 'user_levels', ADMIN],
    ['ผู้ดูแลระบบ', 'ระบบไม่ส่งอีเมลแจ้งซ่อม / แบบประเมิน', 'Super Admin ตรวจที่ ตั้งค่าข้อมูล → ระบบ (Super Admin) → ตั้งค่าอีเมล (SMTP) กด ทดสอบการเชื่อมต่อ และส่งอีเมลทดสอบ — และตรวจรายชื่ออีเมลรับแจ้งเตือนในหมวดแจ้งซ่อม → ตั้งค่าเพิ่มเติม', 'settings_mail', ADMIN],
    ['คู่มือนี้', 'สถานะ "อ่านแล้ว" หายไป', 'สถานะอ่านแล้วเก็บไว้ในเบราว์เซอร์ของเครื่องนั้น เปลี่ยนเครื่อง/เบราว์เซอร์ หรือล้างข้อมูลเบราว์เซอร์จะเริ่มนับใหม่', null, 'all']
].filter(f => f[4] === 'all' || (REPORTER ? !!(f[4] && f[4].includes('employer')) : (!f[4] || f[4].includes(LEVEL))));   // ช่องที่ 5 = เฉพาะระดับที่เห็นคำถามนี้ ('all' = ทุกคนรวมผู้แจ้ง · ผู้แจ้งซ่อมเห็นเฉพาะที่ระบุ employer)

// ============================================================
// สิทธิ์ / ความคืบหน้า
// ============================================================
// ผู้แจ้งซ่อม: เฉพาะบทที่ติด reporter · เจ้าหน้าที่: ตาม roles / สิทธิ์เมนู (บทผู้แจ้งที่ไม่มี roles = ไม่แสดง)
const allowed = l => {
    if (REPORTER) return !!l.reporter && (!l.perm || PERMS.includes(l.perm));
    if (l.reporter === 'only') return false;
    return l.roles ? l.roles.includes(LEVEL) : (l.perm === null || PERMS.includes(l.perm));
};
const modules = MODULES.map(m => ({ ...m, lessons: m.lessons.filter(allowed) })).filter(m => m.lessons.length);

// ===== คอม / มือถือ: เปิดบนคอมแสดงภาพและขั้นตอนของคอม — เปิดบนมือถือแสดงของมือถือ =====
//  part.dev: 'd' = เฉพาะคอม, 'm' = เฉพาะมือถือ, 'both' = ทั้งสอง (มือถือซูมภาพคอมเข้าจุดที่อธิบาย)
//  ไม่ระบุ: ภาพมือถือ = 'm' · ภาพคอมที่มีภาพมือถือแทนแล้ว (DESK_ONLY: บท:ภาพ) = 'd' · ที่เหลือ = 'both'
const DESK_ONLY = new Set(['main:main', 'change_password:change_password_menu', 'dashboard:dashboard', 'repair_list:repair_list', 'repair_list:repair_list_more',
    'repair_chat:chat', 'repair_chat:chat_detail', 'repair_job:repair_job', 'repair_hold:repair_hold_list', 'work_history:work_history', 'work_history:wh_kanban',
    'pm_daily:pm_daily', 'pm_calendar:pm_calendar', 'pm_calendar:pm_calendar_filter', 'pm_popup:pm_popup', 'pm_worksheet:pm_worksheet', 'pm_worksheet:pm_worksheet_check',
    'pm_approve:pm_approve', 'pm_evaluate:pm_evaluate', 'pm_plan:pm_plan', 'pm_checksheet:pm_checksheet', 'pm_postpone:pm_postpone', 'pm_holiday:pm_holiday',
    'pm_report:pm_report', 'meter:meter', 'machine:machine', 'stock:stock', 'stock_move:stock_select', 'stock_pr:stock_pr_list', 'app:install_d']);
const MQ = window.matchMedia('(max-width: 767px)');
let MOBILE = MQ.matches;
//  ภาพมือถือของบทที่ไม่มีภาพคอมคู่กัน (เช่น สแกน QR) = 'both' — เปิดบนคอมก็ยังเห็น
const hasDesk = l => (l.parts || []).some(q => q.dev === 'd' || DESK_ONLY.has(l.id + ':' + q.shot));
const partDev = (l, p) => p.dev || (DESK_ONLY.has(l.id + ':' + p.shot) ? 'd' : (SHOTS[p.shot] && SHOTS[p.shot].mobile && hasDesk(l) ? 'm' : 'both'));
const roleOk = p => !p.roles || p.roles.includes(LEVEL);
// ส่วนของบทที่แสดงบนอุปกรณ์นี้ (ลำดับนี้ใช้ร่วมกับภาพขยาย data-part)
const visibleParts = l => (l.parts || []).filter(p => roleOk(p) && [MOBILE ? 'm' : 'd', 'both'].includes(partDev(l, p)));
// หัวข้อบนมือถือไม่ต้องมีคำว่า "บนมือถือ"
const partTitle = p => !MOBILE || !p.title ? (p.title || '') : p.title.replace(/^บนมือถือ(\s*\/\s*แท็บเล็ต)?\s*[:—–-]?\s*/, '').replace(/\s*บนมือถือ\s*/, ' ').trim();
const flat = modules.flatMap(m => m.lessons.map(l => ({ ...l, module: m })));
const byId = Object.fromEntries(flat.map(l => [l.id, l]));

const DONE_KEY = 'easypro_manual_done';
let done = new Set();
try { done = new Set(JSON.parse(localStorage.getItem(DONE_KEY) || '[]')); } catch (e) {}
const saveDone = () => { try { localStorage.setItem(DONE_KEY, JSON.stringify([...done])); } catch (e) {} };

const $ = id => document.getElementById(id);
const stripTags = s => String(s || '').replace(/<[^>]+>/g, ' ');
const icons = () => window.lucide && lucide.createIcons();

function updateProgress() {
    const n = flat.filter(l => done.has(l.id)).length;
    const pct = flat.length ? Math.round(n / flat.length * 100) : 0;
    ['progText', 'progTextM'].forEach(id => $(id).textContent = `${n}/${flat.length}`);
    ['progBar', 'progBarM'].forEach(id => $(id).style.width = pct + '%');
}

// ============================================================
// คำถามที่พบบ่อย
// ============================================================
const faqMatch = (f, q) => !q || (f[1] + ' ' + f[2]).toLowerCase().includes(q);
function faqListHtml(q, open) {
    const list = FAQ.filter(f => faqMatch(f, q));
    if (!list.length) return `<div class="rounded-xl border border-slate-200 bg-white px-4 py-8 text-center text-sm text-slate-400">ไม่พบคำถามที่ตรงกับ "${q.replace(/[<>&"]/g, '')}"</div>`;
    return `<div class="rounded-xl border border-slate-200 bg-white divide-y divide-slate-100 overflow-hidden">
        ${[...new Set(list.map(f => f[0]))].map(g => `<div class="px-4 pt-3 pb-1.5 text-[11px] font-semibold uppercase tracking-wide text-slate-400 bg-slate-50/70">${g}</div>`
            + list.filter(f => f[0] === g).map(([, fq, a, go]) => `<details class="group px-4 py-3" ${open ? 'open' : ''}><summary class="cursor-pointer list-none flex items-center justify-between gap-3 text-[14px] font-medium text-slate-800">${fq}<i data-lucide="chevron-down" class="w-4 h-4 flex-none text-slate-400 group-open:rotate-180 transition-transform"></i></summary><p class="mt-2 text-[14px] text-slate-600">${a}</p>${go && byId[go] ? `<button type="button" data-nav="${go}" class="mt-2 inline-flex items-center gap-1 text-[13px] font-medium text-sky-700 hover:underline"><i data-lucide="book-open" class="w-3.5 h-3.5"></i>ดูบท: ${byId[go].title}</button>` : ''}</details>`).join('')).join('')}
    </div>`;
}

function renderFaq() {
    const q = $('search').value.trim().toLowerCase();
    $('content').innerHTML = `
    <div class="max-w-5xl mx-auto px-4 sm:px-8 py-6 sm:py-8 fade-in">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-sky-50 text-[#006b9f] flex items-center justify-center flex-none"><i data-lucide="circle-help" class="w-5 h-5"></i></div>
            <div class="min-w-0">
                <h2 class="text-xl sm:text-2xl font-bold text-slate-900">คำถามที่พบบ่อย</h2>
                <p class="text-[13px] text-slate-500">${q ? `ผลการค้นหา "${q.replace(/[<>&"]/g, '')}" — <button type="button" id="faqClear" class="text-sky-700 font-medium hover:underline">ดูทั้งหมด</button>` : 'กดที่คำถามเพื่อดูคำตอบ หรือพิมพ์ในช่องค้นหาด้านซ้ายเพื่อหาคำถาม'}</p>
            </div>
        </div>
        <div class="mt-5">${faqListHtml(q, !!q)}</div>
        <p class="mt-6 text-[13px] text-slate-500">ไม่พบคำตอบที่ต้องการ? ติดต่อผู้ดูแลระบบของหน่วยงาน</p>
    </div>`;
    icons();
}

// ============================================================
// สารบัญ + ค้นหา
// ============================================================
let currentId = null;
function renderToc() {
    const q = $('search').value.trim().toLowerCase();
    const match = l => !q || [l.title, l.intro, l.module.title, ...visibleParts(l).flatMap(p => [p.title || '', ...p.steps.map(s => s.t)]), ...(l.tips || []), ...(l.blocks || []).map(b => b.title + ' ' + b.text)]
        .some(t => stripTags(t).toLowerCase().includes(q));
    const faqHits = FAQ.filter(f => faqMatch(f, q)).length;
    let html = `<button type="button" class="toc-item ${currentId === null ? 'active' : ''}" data-go=""><i data-lucide="home" class="w-4 h-4 text-slate-500"></i>เริ่มต้นที่นี่</button>`;
    if (!q || faqHits) html += `<button type="button" class="toc-item ${currentId === 'faq' ? 'active' : ''}" data-go="faq"><i data-lucide="circle-help" class="w-4 h-4 text-sky-700"></i><span class="flex-1">คำถามที่พบบ่อย</span>${q ? `<span class="rounded-full bg-sky-100 text-sky-700 text-[11px] font-semibold px-1.5">${faqHits}</span>` : ''}</button>`;
    let any = !!(q && faqHits);
    modules.forEach(m => {
        const ls = flat.filter(l => l.module.id === m.id && match(l));
        if (!ls.length) return;
        any = true;
        html += `<div class="mt-3 mb-1 px-2 flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-wide text-slate-400"><i data-lucide="${m.icon}" class="w-3.5 h-3.5"></i>${m.title}</div>`;
        html += ls.map(l => `<button type="button" class="toc-item ${l.id === currentId ? 'active' : ''} ${done.has(l.id) ? 'done' : ''}" data-go="${l.id}">
            <span class="toc-dot">${done.has(l.id) ? '✓' : ''}</span><span class="min-w-0">${l.title}</span></button>`).join('');
    });
    if (!any) html += `<div class="px-3 py-6 text-center text-sm text-slate-400">ไม่พบหัวข้อที่ตรงกับ "${q.replace(/[<>&"]/g, '')}"</div>`;
    $('tocList').innerHTML = html;
    icons();
}
$('tocList').addEventListener('click', e => {
    const b = e.target.closest('[data-go]');
    if (!b) return;
    location.hash = b.dataset.go ? '#' + b.dataset.go : '#';
    closeToc();
});
$('search').addEventListener('input', () => { renderToc(); if (currentId === 'faq') renderFaq(); });

// สารบัญบนมือถือ/แท็บเล็ต (แผ่นเลื่อนขึ้นจากด้านล่าง)
const openToc = () => { $('toc').classList.add('open'); $('tocBackdrop').classList.remove('hidden'); $('toc').querySelector('.toc-item.active')?.scrollIntoView({ block: 'center' }); };
const closeToc = () => { $('toc').classList.remove('open'); $('tocBackdrop').classList.add('hidden'); };
$('tocBtn').addEventListener('click', openToc);
$('tocBackdrop').addEventListener('click', closeToc);
$('tocClose').addEventListener('click', closeToc);

// ============================================================
// ภาพหน้าจอ + หมุด
// ============================================================
function shotHtml(key, partIdx) {
    const s = SHOTS[key];
    if (!s) return '';
    const pins = (s.markers || []).map((m, i) => m ? `
        <div class="pin-box" data-box="${partIdx}-${i + 1}" style="left:${m.x}%;top:${m.y}%;width:${m.w}%;height:${m.h}%"></div>
        <button type="button" class="pin" data-pin="${partIdx}-${i + 1}" style="left:${Math.min(97, Math.max(1.5, m.x))}%;top:${Math.min(97, Math.max(1.5, m.y))}%">${i + 1}</button>` : '').join('');
    return `<div class="shot ${s.mobile ? 'mobile' : ''}" data-shot="${key}" data-part="${partIdx}">
        <div class="shot-in"><img src="${s.src}?v=${VER}" alt="ภาพหน้าจอ" loading="lazy" width="${s.w}" height="${s.h}">${pins}</div>
        <button type="button" class="shot-reset" data-shot-reset title="ดูทั้งภาพ"><i data-lucide="zoom-out" class="w-4 h-4"></i><span>ดูทั้งภาพ</span></button></div>`;
}

// คอม: กดขั้นตอน => ภาพซูมเข้าไปที่จุดนั้น (กดซ้ำ / ปุ่มดูทั้งภาพ = กลับ)
function zoomShotTo(shotEl, mk) {
    if (!shotEl) return;
    const inn = shotEl.querySelector('.shot-in');
    const reset = () => { inn.style.transform = ''; inn.style.setProperty('--k', 1); shotEl.classList.remove('zoomed'); };
    if (!mk) return reset();
    const k = Math.min(1 / Math.max(mk.w / 100 * 1.6, 0.42), 1 / Math.max(mk.h / 100 * 1.6, 0.42), 2.4);
    if (k < 1.15) return reset();   // จุดใหญ่อยู่แล้ว ไม่ต้องซูม
    const cx = (mk.x + mk.w / 2) / 100, cy = (mk.y + mk.h / 2) / 100;
    const tx = Math.min(0, Math.max(1 - k, 0.5 - k * cx)), ty = Math.min(0, Math.max(1 - k, 0.5 - k * cy));
    inn.style.setProperty('--k', k);
    inn.style.transform = `translate(${tx * 100}%, ${ty * 100}%) scale(${k})`;
    shotEl.classList.add('zoomed');
}

// ===== มือถือ: หน้าบท = รายการขั้นตอนตัวใหญ่ + ปุ่ม "ดูวิธีทำ" => โหมดดูทีละขั้นแบบเต็มจอ (ทับแถบของแอป) =====
//  ภาพหน้าจอมือถือแสดงเต็มจอทั้งภาพ (สัดส่วนเท่าจอจริง) · ภาพคอมซูมเข้าไปที่จุด · จุดที่ต้องกดสว่าง ส่วนอื่นมืด
//  คำอธิบายอยู่ข้างจุดนั้น · แตะขวา/ปัดซ้าย = ถัดไป · แตะซ้าย/ปัดขวา = ย้อน · เล่นต่อเนื่องทุกส่วนของบท
function mPartHtml(p, pi) {
    const s = SHOTS[p.shot];
    const n = p.steps.length;
    const thumb = s ? `<span class="mt-thumb"><img src="${s.src}?v=${VER}" alt="" loading="lazy"></span>` : '';
    return `<section class="mt-6" data-mpart="${pi}">
        ${partTitle(p) ? `<h3 class="text-[16px] font-semibold text-slate-800 mb-2">${partTitle(p)}</h3>` : ''}
        ${s ? `<button type="button" class="mt-start" data-tour="${pi}-0">${thumb}
            <span class="min-w-0 flex-1 text-left"><span class="block text-[15px] font-semibold">ดูวิธีทำทีละขั้น</span><span class="block text-[12.5px] opacity-80">${n} ขั้นตอน · ภาพเต็มจอ</span></span>
            <span class="mt-play"><i data-lucide="play" class="w-5 h-5"></i></span></button>` : ''}
        <ol class="mt-2 grid">
            ${p.steps.map((st, i) => `<li><button type="button" class="mt-step" ${s ? `data-tour="${pi}-${i}"` : ''}>
                <span class="step-no ${st.m ? '' : 'plain'}">${st.m || '•'}</span>
                <span class="min-w-0 flex-1 text-left text-[15px] leading-relaxed text-slate-700">${st.t}</span>
                ${s ? '<i data-lucide="chevron-right" class="w-4 h-4 text-slate-300 flex-none mt-1"></i>' : ''}</button></li>`).join('')}
        </ol>
    </section>`;
}

let tour = null;   // { l, parts, seq: [{ pi, i }], k: ตำแหน่งใน seq, end: true เมื่ออยู่หน้าจบบท }
let tourHash = null;   // ปิดโหมดเต็มจอแล้วไปบทอื่น (รอ history.back() เสร็จก่อน)
const TOUR_HINT = 'easypro_manual_tour_hint';
function openTour(pi, i) {
    const l = byId[currentId];
    if (!l) return;
    const parts = visibleParts(l);
    const seq = [];
    parts.forEach((p, a) => { if (SHOTS[p.shot]) p.steps.forEach((st, b) => seq.push({ pi: a, i: b })); });
    if (!seq.length) return;
    let k = seq.findIndex(x => x.pi === pi && x.i === i);
    tour = { l, parts, seq, k: Math.max(0, k), end: false };
    let el = $('tour');
    if (!el) { el = document.createElement('div'); el.id = 'tour'; document.body.appendChild(el); }
    el.className = 'tour';
    el.setAttribute('role', 'dialog'); el.setAttribute('aria-modal', 'true'); el.setAttribute('aria-label', 'ดูวิธีทำ: ' + stripTags(l.title));
    el.innerHTML = `
        <div class="tour-top">
            <div class="tour-bar"><span></span></div>
            <div class="flex items-center gap-2 px-3 pt-2 pb-1.5">
                <div class="min-w-0 flex-1"><div class="tour-title truncate"></div><div class="tour-count"></div></div>
                <button type="button" class="tour-x" data-tour-close aria-label="ปิด"><i data-lucide="x" class="w-6 h-6"></i></button>
            </div>
        </div>
        <div class="tour-stage">
            <div class="tour-img"><img alt="ภาพหน้าจอ" draggable="false"></div>
            <div class="tour-dim"></div>
            <div class="tour-spot"></div>
            <div class="tour-cap"><span class="tour-arrow"></span><div class="tour-cap-in"></div></div>
            <div class="tour-hint">${MOBILE ? 'แตะด้านขวา = ขั้นถัดไป · แตะด้านซ้าย = ย้อนกลับ' : 'คลิกที่ภาพ หรือกดปุ่ม → เพื่อไปขั้นถัดไป · ← ย้อนกลับ · Esc ปิด'}</div>
            <div class="tour-end"></div>
        </div>
        <div class="tour-nav">
            <button type="button" data-tour-go="-1" aria-label="ขั้นก่อนหน้า"><i data-lucide="chevron-left" class="w-6 h-6"></i></button>
            <button type="button" data-tour-go="1" class="tour-next"><span>ถัดไป</span><i data-lucide="chevron-right" class="w-5 h-5"></i></button>
        </div>`;
    el.classList.add('open');
    document.documentElement.classList.add('tour-on');
    frameMax(true);
    try { history.pushState({ easyTour: 1 }, '', location.href); } catch (e) {}
    icons();
    let hint = false; try { hint = !localStorage.getItem(TOUR_HINT); localStorage.setItem(TOUR_HINT, '1'); } catch (e) {}
    el.querySelector('.tour-hint').classList.toggle('show', hint);
    if (hint) setTimeout(() => el.querySelector('.tour-hint')?.classList.remove('show'), 3200);
    // รอให้ iframe ขยายเต็มจอก่อนวัดขนาด
    requestAnimationFrame(() => requestAnimationFrame(() => tourShow(tour.k, true)));
}
function closeTour(afterHash) {
    if (!tour) return;
    tour = null;
    const el = $('tour');
    if (el) { el.classList.remove('open'); el.innerHTML = ''; }
    document.documentElement.classList.remove('tour-on');
    frameMax(false);
    tourHash = afterHash || null;
    if (history.state && history.state.easyTour) history.back();   // เอารายการที่ push ไว้ตอนเปิดออก (ปุ่มย้อนกลับของมือถือ = ปิด)
    else if (tourHash) { location.hash = tourHash; tourHash = null; }
}
window.addEventListener('popstate', () => {
    if (tour) closeTour();
    if (tourHash) { const h = tourHash; tourHash = null; setTimeout(() => { location.hash = h; }, 0); }
});

// ช่วงของภาพ (px ของภาพ) ที่จะแสดงเต็มเวที — สัดส่วนเท่าเวที
function tourRect(s, mk, SW, SH) {
    const W = s.w, H = s.h, A = SW / SH;
    const contain = W / H > A ? { w: W, h: W / A } : { w: H * A, h: H };
    contain.x = (W - contain.w) / 2; contain.y = (H - contain.h) / 2;
    if (s.mobile || !mk) return contain;   // ภาพมือถือ: ทั้งภาพเสมอ (เห็นเหมือนหน้าจอจริง)
    const mx = mk.x / 100 * W, my = mk.y / 100 * H, mw = mk.w / 100 * W, mh = mk.h / 100 * H;
    // ภาพคอม: ซูมจนตัวหนังสือใกล้ขนาดจริง (~0.9 เท่า) — จุดที่กว้างกว่าจอค่อยย่อให้เห็นทั้งจุด
    let w = Math.max(mw * 1.25 + 40, Math.min(W, SW / 0.9)), h = w / A;
    if (h < mh * 1.4 + 60) { h = mh * 1.4 + 60; w = h * A; }
    if (w >= contain.w) return contain;
    const x = Math.min(Math.max(0, mx + mw / 2 - w / 2), W - w);
    const y = h >= H ? (H - h) / 2 : Math.min(Math.max(0, my + mh / 2 - h / 2), H - h);
    return { x, y, w, h };
}
function tourShow(k, instant) {
    if (!tour) return;
    const el = $('tour');
    const { seq, parts, l } = tour;
    if (k >= seq.length) return tourEnd();
    k = Math.max(0, k);
    tour.k = k; tour.end = false;
    el.classList.remove('ended');
    const { pi, i } = seq[k];
    const p = parts[pi], st = p.steps[i], s = SHOTS[p.shot];
    const mk = st.m ? (s.markers || [])[st.m - 1] : null;
    // หัว: ชื่อบท / ส่วน + ความคืบหน้า
    el.querySelector('.tour-bar span').style.width = ((k + 1) / seq.length * 100) + '%';
    el.querySelector('.tour-title').textContent = stripTags(partTitle(p) || l.title).replace(/\s+/g, ' ').trim();
    el.querySelector('.tour-count').textContent = `ขั้นที่ ${k + 1} จาก ${seq.length}` + (parts.length > 1 && partTitle(p) ? ` · ${stripTags(l.title)}` : '');
    // ภาพ
    const stage = el.querySelector('.tour-stage');
    const SW = stage.clientWidth, SH = stage.clientHeight;
    const wrap = el.querySelector('.tour-img'), img = wrap.querySelector('img');
    const src = s.src + '?v=' + VER;
    if (img.getAttribute('src') !== src) { img.setAttribute('src', src); instant = true; }
    wrap.style.width = s.w + 'px'; wrap.style.height = s.h + 'px';
    const r = tourRect(s, mk, SW, SH), z = SW / r.w;
    const tx = -r.x * z, ty = -r.y * z;
    el.classList.toggle('instant', !!instant);
    wrap.style.transform = `translate(${tx}px, ${ty}px) scale(${z})`;
    // จุดที่ต้องกด (สว่าง) — ขยายกรอบเล็กน้อยให้กดง่ายต่อสายตา
    const spot = el.querySelector('.tour-spot');
    let box = null;
    if (mk) {
        const pad = 6;
        box = { x: tx + mk.x / 100 * s.w * z - pad, y: ty + mk.y / 100 * s.h * z - pad, w: mk.w / 100 * s.w * z + pad * 2, h: mk.h / 100 * s.h * z + pad * 2 };
        box.x = Math.max(2, box.x); box.y = Math.max(2, box.y);
        box.w = Math.min(SW - 2 - box.x, box.w); box.h = Math.min(SH - 2 - box.y, box.h);
        Object.assign(spot.style, { left: box.x + 'px', top: box.y + 'px', width: box.w + 'px', height: box.h + 'px' });
        spot.dataset.n = st.m;
    }
    el.classList.toggle('nospot', !mk);
    // คำอธิบาย: ใต้/เหนือจุด (ฝั่งที่ว่างมากกว่า) · จอกว้างและจุดสูง (เช่น เมนูซ้าย) => ข้างจุด · ไม่มีจุด = ล่างจอ
    //  จอกว้าง (คอม/แท็บเล็ต) กล่องกว้างไม่เกิน 480px และอยู่ใกล้จุด
    const cap = el.querySelector('.tour-cap'), capIn = cap.querySelector('.tour-cap-in');
    capIn.innerHTML = `<div class="flex gap-3 items-start"><span class="step-no ${st.m ? '' : 'plain'}">${st.m || '•'}</span><div class="min-w-0 flex-1">${st.t}</div></div>`;
    cap.style.top = cap.style.bottom = ''; capIn.style.maxHeight = '';
    cap.classList.remove('above', 'below', 'left', 'right');
    const arrow = cap.querySelector('.tour-arrow');
    arrow.style.left = arrow.style.top = '';
    const M = 12, MINH = 110;
    const CW = Math.min(SW - 2 * M, 480);
    const placeX = cx => { const x = Math.min(Math.max(cx - CW / 2, M), SW - M - CW); cap.style.left = x + 'px'; cap.style.width = CW + 'px'; return x; };
    if (box) {
        const below = SH - (box.y + box.h) - M - 10, above = box.y - M - 10;
        const rightRoom = SW - (box.x + box.w) - 2 * M, leftRoom = box.x - 2 * M;
        const cx = box.x + box.w / 2;
        let side = below >= above ? 'below' : 'above';
        let room = Math.max(below, above);
        // จุดสูงเกือบเต็มจอ แต่ด้านข้างว่างพอ (จอกว้าง) => วางข้างจุด
        if (room < 160 && Math.max(rightRoom, leftRoom) >= Math.min(CW, 320)) side = rightRoom >= leftRoom ? 'right' : 'left';
        cap.classList.add(side);
        if (side === 'below' || side === 'above') {
            const x = placeX(cx);
            if (side === 'below') cap.style.top = (box.y + box.h + M) + 'px'; else cap.style.bottom = (SH - box.y + M) + 'px';
            if (room < MINH) {   // ที่ว่างไม่พอทั้งบนและล่าง => ทับขอบล่างของจอ
                cap.classList.remove('above'); cap.classList.add('below'); cap.style.top = ''; cap.style.bottom = M + 'px';
                capIn.style.maxHeight = (SH * 0.45) + 'px'; arrow.style.display = 'none';
            } else {
                capIn.style.maxHeight = room + 'px';
                arrow.style.display = ''; arrow.style.left = Math.min(Math.max(cx - x - 7, 16), CW - 30) + 'px';
            }
        } else {
            const w = Math.min(CW, side === 'right' ? rightRoom : leftRoom);
            const x = side === 'right' ? box.x + box.w + M : box.x - M - w;
            cap.style.left = x + 'px'; cap.style.width = w + 'px';
            capIn.style.maxHeight = (SH - 2 * M) + 'px';
            const cy = Math.min(Math.max(box.y + box.h / 2, M + 40), SH - M - 40);
            cap.style.top = Math.max(M, cy - 60) + 'px';
            arrow.style.display = ''; arrow.style.top = Math.min(cy - Math.max(M, cy - 60) - 7, 40) + 'px';
        }
    } else {
        placeX(SW / 2);
        cap.classList.add('below'); cap.style.bottom = M + 'px'; capIn.style.maxHeight = (SH * 0.45) + 'px'; arrow.style.display = 'none';
    }
    capIn.scrollTop = 0;
    // ปุ่มล่าง
    el.querySelector('[data-tour-go="-1"]').disabled = k === 0;
    el.querySelector('.tour-next span').textContent = k === seq.length - 1 ? 'จบบทนี้' : 'ถัดไป';
    // โหลดภาพถัดไปไว้ก่อน
    const nx = seq[k + 1]; if (nx) { const ns = SHOTS[parts[nx.pi].shot]; if (ns) (new Image()).src = ns.src + '?v=' + VER; }
}
function tourEnd() {
    const el = $('tour');
    const l = tour.l;
    tour.end = true; tour.k = tour.seq.length;
    if (!done.has(l.id)) { done.add(l.id); saveDone(); }
    const idx = flat.indexOf(l), next = flat[idx + 1];
    el.classList.add('ended');
    el.querySelector('.tour-bar span').style.width = '100%';
    el.querySelector('.tour-title').textContent = stripTags(l.title);
    el.querySelector('.tour-count').textContent = 'จบบทนี้แล้ว';
    el.querySelector('.tour-end').innerHTML = `
        <div class="w-16 h-16 rounded-full bg-emerald-500/15 text-emerald-400 flex items-center justify-center mx-auto"><i data-lucide="circle-check" class="w-9 h-9"></i></div>
        <div class="mt-4 text-xl font-bold text-white">จบบท "${l.title}" แล้ว</div>
        <div class="mt-1 text-sm text-slate-400">บันทึกว่าอ่านแล้วให้อัตโนมัติ</div>
        <div class="mt-6 grid gap-2.5 w-full max-w-xs mx-auto">
            ${next ? `<button type="button" data-tour-next-lesson="${next.id}" class="h-12 rounded-xl bg-sky-500 text-white font-semibold px-4 truncate">บทถัดไป: ${stripTags(next.title)}</button>` : ''}
            <button type="button" data-tour-replay class="h-12 rounded-xl bg-white/10 text-white font-medium">ดูบทนี้อีกครั้ง</button>
            <button type="button" data-tour-close class="h-12 rounded-xl bg-white/10 text-white font-medium">ปิด</button>
        </div>`;
    el.querySelector('[data-tour-go="-1"]').disabled = false;
    icons();
}
function tourStep(d) {
    if (!tour) return;
    if (tour.end) { if (d < 0) tourShow(tour.seq.length - 1); return; }
    tourShow(tour.k + d);
}
document.addEventListener('click', e => {
    const el = $('tour');
    if (!tour || !el || !el.contains(e.target)) return;
    const a = e.target.closest('a[href^="#"]');
    if (a) { e.preventDefault(); closeTour(a.getAttribute('href').slice(1)); return; }
    if (e.target.closest('[data-tour-close]')) { closeTour(); return; }
    const go = e.target.closest('[data-tour-go]');
    if (go) { tourStep(+go.dataset.tourGo); return; }
    if (e.target.closest('[data-tour-replay]')) { tourShow(0); return; }
    const nl = e.target.closest('[data-tour-next-lesson]');
    if (nl) { closeTour(nl.dataset.tourNextLesson); return; }
    if (tour.end || e.target.closest('.tour-cap, .tour-top, .tour-nav')) return;
    // แตะที่ภาพ: ซ้าย 1/3 = ย้อน · ที่เหลือ = ถัดไป
    const stage = el.querySelector('.tour-stage').getBoundingClientRect();
    tourStep(e.clientX - stage.left < stage.width / 3 ? -1 : 1);
});
let tourSwipe = null;
document.addEventListener('touchstart', e => {
    tourSwipe = tour && e.touches.length === 1 && e.target.closest('.tour-stage') ? { x: e.touches[0].clientX, y: e.touches[0].clientY } : null;
}, { passive: true });
document.addEventListener('touchend', e => {
    if (!tourSwipe) return;
    const t = e.changedTouches[0], dx = t.clientX - tourSwipe.x, dy = t.clientY - tourSwipe.y;
    tourSwipe = null;
    if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy) * 1.3) { tourStep(dx < 0 ? 1 : -1); e.preventDefault(); }
}, { passive: false });
document.addEventListener('keydown', e => {
    if (!tour) return;
    if (e.key === 'Escape') closeTour();
    else if (e.key === 'ArrowRight' || e.key === ' ') { e.preventDefault(); tourStep(1); }
    else if (e.key === 'ArrowLeft') tourStep(-1);
});
window.addEventListener('resize', () => { if (tour && !tour.end) tourShow(tour.k, true); });

function setActive(root, key, on) {
    root.querySelectorAll(`[data-pin="${key}"], [data-step="${key}"]`).forEach(el => el.classList.toggle('active', on));
    root.querySelectorAll(`[data-box="${key}"]`).forEach(el => el.classList.toggle('show', on));
}

// ============================================================
// หน้าบทเรียน
// ============================================================
function goButton(l) {
    if (!l.href) return '';
    return `<button type="button" data-open="${l.id}" class="inline-flex items-center gap-2 rounded-lg bg-[#006b9f] hover:bg-[#04506f] text-white px-4 py-2 text-sm font-medium shadow-sm">
        <i data-lucide="external-link" class="w-4 h-4"></i> ไปที่หน้านี้</button>`;
}

function renderLesson(l) {
    const idx = flat.indexOf(l);
    const prev = flat[idx - 1], next = flat[idx + 1];
    const adminChip = !REPORTER && l.reporter && l.roles ? `<span class="inline-flex items-center gap-1 rounded-full bg-amber-50 text-amber-700 border border-amber-200 px-2 py-0.5 text-[11px] font-semibold"><i data-lucide="user-round" class="w-3 h-3"></i>หน้าจอของผู้แจ้งซ่อม (ไว้แนะนำผู้แจ้ง)</span>` : l.roles && !l.reporter ? `<span class="inline-flex items-center gap-1 rounded-full bg-violet-50 text-violet-700 border border-violet-200 px-2 py-0.5 text-[11px] font-semibold"><i data-lucide="shield-check" class="w-3 h-3"></i>${l.roles.includes('admin') ? 'สำหรับผู้ดูแลระบบ' : 'สำหรับ Super Admin'}</span>` : '';

    const parts = visibleParts(l).map((p, pi) => MOBILE ? mPartHtml(p, pi) : `
        <section class="mt-6">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                ${p.title ? `<h3 class="text-base font-semibold text-slate-800">${p.title}</h3>` : '<span></span>'}
                ${SHOTS[p.shot] ? `<button type="button" class="d-tour" data-tour="${pi}-0"><i data-lucide="play" class="w-4 h-4"></i>ดูวิธีทำทีละขั้น (เต็มจอ)</button>` : ''}
            </div>
            <div class="${SHOTS[p.shot]?.mobile ? 'grid md:grid-cols-[minmax(0,360px)_1fr] gap-6 items-start' : 'part-grid'}">
                ${shotHtml(p.shot, pi)}
                <ol class="${SHOTS[p.shot]?.mobile ? '' : 'mt-4'} grid gap-1">
                    ${p.steps.map(s => `<li class="step" ${s.m ? `data-step="${pi}-${s.m}" tabindex="0"` : ''}>
                        <span class="step-no ${s.m ? '' : 'plain'}">${s.m || '•'}</span><div class="text-[14px] leading-relaxed text-slate-600">${s.t}</div></li>`).join('')}
                </ol>
            </div>
        </section>`).join('');

    const blocks = (l.blocks || []).map(b => `
        <div class="flex gap-3 p-4 rounded-xl bg-white border border-slate-200">
            <div class="w-9 h-9 rounded-lg bg-sky-50 text-sky-700 flex items-center justify-center flex-none"><i data-lucide="${b.icon}" class="w-4 h-4"></i></div>
            <div><div class="font-semibold text-slate-800 text-[14px]">${b.title}</div><div class="text-[14px] text-slate-600 leading-relaxed mt-0.5">${b.text}</div></div>
        </div>`).join('');

    const table = l.table ? `
        <section class="mt-6">
            <h3 class="text-base font-semibold text-slate-800 mb-2">${l.table.title}</h3>
            <div class="rounded-xl border border-slate-200 bg-white overflow-hidden">
                ${l.table.rows.map(r => `<div class="flex gap-4 px-4 py-2.5 border-t first:border-t-0 border-slate-100 text-[14px]"><div class="w-40 flex-none font-medium text-slate-800 flex items-center">${r[0]}</div><div class="text-slate-600">${r[1]}</div></div>`).join('')}
            </div>
        </section>` : '';

    const tips = l.tips ? `
        <div class="mt-6 rounded-xl bg-amber-50 border border-amber-200 p-4">
            <div class="flex items-center gap-2 text-amber-800 font-semibold text-sm mb-1.5"><i data-lucide="lightbulb" class="w-4 h-4"></i> เคล็ดลับ</div>
            <ul class="list-disc pl-5 space-y-1 text-[14px] text-amber-900/90">${l.tips.map(t => `<li>${t}</li>`).join('')}</ul>
        </div>` : '';

    // แถบล่าง (ค้างที่ขอบล่างของจอ): บทก่อนหน้า | อ่านแล้ว | บทถัดไป — จอเล็กเหลือแค่ไอคอน
    const isDone = done.has(l.id);
    const navBtn = (x, dir) => x ? `<button type="button" data-nav="${x.id}" title="${dir === 'prev' ? 'บทก่อนหน้า' : 'บทถัดไป'}: ${x.title}"
        class="group flex items-center gap-2 min-w-0 h-10 sm:h-auto rounded-xl border border-slate-200 bg-white hover:border-sky-300 hover:bg-sky-50 px-2.5 sm:px-3.5 sm:py-2 ${dir === 'prev' ? 'justify-self-start' : 'justify-self-end flex-row-reverse'}">
        <i data-lucide="${dir === 'prev' ? 'chevron-left' : 'chevron-right'}" class="w-5 h-5 text-slate-500 group-hover:text-sky-700"></i>
        <span class="hidden sm:block min-w-0 ${dir === 'prev' ? 'text-left' : 'text-right'}">
            <span class="block text-[11px] text-slate-400">${dir === 'prev' ? 'บทก่อนหน้า' : 'บทถัดไป'}</span>
            <span class="block text-sm font-semibold text-slate-700 truncate max-w-[16rem]">${x.title}</span>
        </span></button>` : '<span></span>';

    $('content').innerHTML = `
    <div class="min-h-full flex flex-col">
    <article class="flex-1 w-full max-w-5xl mx-auto px-4 sm:px-8 py-6 sm:py-8 fade-in lesson-body">
        <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500">
            <span class="inline-flex items-center gap-1"><i data-lucide="${l.module.icon}" class="w-3.5 h-3.5"></i>${l.module.title}</span>
            <span>·</span><span>บทที่ ${idx + 1} จาก ${flat.length}</span>${adminChip}
        </div>
        <div class="mt-2 flex flex-wrap items-start justify-between gap-3">
            <h2 class="text-xl sm:text-2xl font-bold text-slate-900">${l.title}</h2>
            <div class="flex flex-wrap gap-2">${visibleParts(l).some(p => SHOTS[p.shot]) ? `<button type="button" class="d-tour !py-2 !px-4 !text-sm" data-tour="0-0"><i data-lucide="play" class="w-4 h-4"></i>ดูวิธีทำทั้งบท</button>` : ''}${goButton(l)}</div>
        </div>
        <p class="mt-2 text-[15px] text-slate-600">${l.intro}</p>
        ${parts}
        ${blocks ? `<div class="mt-6 grid gap-3 md:grid-cols-2">${blocks}</div>` : ''}
        ${table}
        ${tips}
    </article>
    <div class="sticky bottom-0 z-10 border-t border-slate-200 bg-white/95 backdrop-blur shadow-[0_-6px_16px_-10px_rgba(15,23,42,.25)]">
        <div class="max-w-5xl mx-auto px-3 sm:px-8 py-2 sm:py-2.5 grid grid-cols-[1fr_auto_1fr] items-center gap-2">
            ${navBtn(prev, 'prev')}
            <button type="button" id="doneBtn" title="${isDone ? 'อ่านบทนี้แล้ว (กดเพื่อยกเลิก)' : 'ทำเครื่องหมายว่าอ่านแล้ว'}" aria-pressed="${isDone}"
                class="inline-flex items-center justify-center gap-2 h-10 min-w-10 rounded-full px-2.5 sm:px-4 text-sm font-medium border ${isDone ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-white border-slate-300 text-slate-700 hover:bg-slate-50'}">
                <i data-lucide="${isDone ? 'circle-check' : 'circle'}" class="w-5 h-5"></i><span class="hidden sm:inline">${isDone ? 'อ่านบทนี้แล้ว' : 'ทำเครื่องหมายว่าอ่านแล้ว'}</span>
            </button>
            ${navBtn(next, 'next')}
        </div>
    </div>
    </div>`;
    icons();
}

function renderHome() {
    const card = m => {
        const ls = flat.filter(l => l.module.id === m.id);
        const n = ls.filter(l => done.has(l.id)).length;
        return `<button type="button" data-nav="${(ls.find(l => !done.has(l.id)) || ls[0]).id}" class="flex flex-col text-left rounded-2xl border border-slate-200 bg-white p-4 hover:border-sky-300 hover:shadow-md transition">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-sky-50 text-[#006b9f] flex items-center justify-center flex-none"><i data-lucide="${m.icon}" class="w-5 h-5"></i></div>
                <div class="min-w-0"><div class="font-semibold text-slate-800">${m.title}</div><div class="text-xs text-slate-500">${ls.length} บท · อ่านแล้ว ${n}</div></div>
            </div>
            <ul class="mt-3 space-y-1 text-[13px] text-slate-600">${ls.map(l => `<li class="flex items-center gap-1.5"><i data-lucide="${done.has(l.id) ? 'circle-check' : 'circle'}" class="w-3.5 h-3.5 ${done.has(l.id) ? 'text-emerald-500' : 'text-slate-300'}"></i>${l.title}</li>`).join('')}</ul>
        </button>`;
    };
    const first = flat.find(l => !done.has(l.id)) || flat[0];
    $('content').innerHTML = `
    <div class="max-w-5xl mx-auto px-4 sm:px-8 py-6 sm:py-8 fade-in">
        <div class="rounded-2xl bg-gradient-to-br from-[#006b9f] to-[#04506f] text-white p-6 sm:p-8 shadow-lg relative overflow-hidden">
            <i data-lucide="book-open-check" class="absolute -right-6 -bottom-6 w-40 h-40 text-white/10"></i>
            <h2 class="text-xl sm:text-2xl font-bold">ยินดีต้อนรับสู่คู่มือการใช้งาน</h2>
            <div class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-white/15 px-2.5 py-1 text-[12px] font-medium"><i data-lucide="${MOBILE ? 'smartphone' : 'monitor'}" class="w-3.5 h-3.5"></i>คู่มือสำหรับ${ROLE_LABEL[LEVEL] || 'ผู้ใช้งาน'} · หน้าจอ${MOBILE ? 'มือถือ' : 'คอมพิวเตอร์'}</div>
            <p class="mt-2 text-white/85 text-[15px] max-w-2xl">${MOBILE
                ? 'แต่ละบทอธิบายหน้าจอจริงทีละขั้นตอน ภาพจะซูมไปที่จุด <span class="inline-flex w-5 h-5 rounded-full bg-rose-500 text-white text-xs font-bold items-center justify-center align-middle">1</span> ที่กำลังอธิบายให้เอง — <b>ปัดซ้าย</b> หรือกด › เพื่อดูขั้นถัดไป แตะภาพเพื่อดูเต็มจอ'
                : 'แต่ละบทอธิบายหน้าจอจริงของระบบ ตัวเลข <span class="inline-flex w-5 h-5 rounded-full bg-rose-500 text-white text-xs font-bold items-center justify-center align-middle">1</span> บนภาพตรงกับขั้นตอนด้านข้าง ชี้ที่ขั้นตอนเพื่อดูตำแหน่งบนภาพ <b>กดที่ขั้นตอนเพื่อซูมเข้าไปดูใกล้ๆ</b> กดที่ภาพเพื่อขยายเต็มจอ'}</p>
            ${first ? `<button type="button" data-nav="${first.id}" class="mt-5 inline-flex items-center gap-2 rounded-lg bg-white text-[#04506f] px-4 py-2 text-sm font-semibold shadow hover:bg-sky-50">
                <i data-lucide="play" class="w-4 h-4"></i> ${done.size ? 'อ่านต่อ: ' + first.title : 'เริ่มบทแรก'}</button>` : ''}
        </div>
        <h3 class="mt-8 mb-3 font-semibold text-slate-800">หัวข้อทั้งหมด</h3>
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">${modules.map(card).join('')}</div>
        <h3 class="mt-8 mb-3 font-semibold text-slate-800">คำถามที่พบบ่อย</h3>
        ${faqListHtml('', false)}
    </div>`;
    icons();
}

// ============================================================
// เหตุการณ์ในเนื้อหา (ใช้ event delegation)
// ============================================================
const content = $('content');
content.addEventListener('mouseover', e => { const s = e.target.closest('[data-step]'); if (s) setActive(content, s.dataset.step, true); });
content.addEventListener('mouseout', e => { const s = e.target.closest('[data-step]'); if (s) setActive(content, s.dataset.step, false); });
content.addEventListener('focusin', e => { const s = e.target.closest('[data-step]'); if (s) setActive(content, s.dataset.step, true); });
content.addEventListener('focusout', e => { const s = e.target.closest('[data-step]'); if (s) setActive(content, s.dataset.step, false); });
content.addEventListener('click', e => {
    if (e.target.closest('#faqClear')) { $('search').value = ''; renderToc(); renderFaq(); return; }
    const nav = e.target.closest('[data-nav]');
    if (nav) {
        if (currentId && byId[currentId]) { done.add(currentId); saveDone(); }   // ไปบทถัดไป = อ่านบทนี้แล้ว
        location.hash = '#' + nav.dataset.nav; return;
    }
    const pin = e.target.closest('[data-pin]');
    if (pin) {
        // แตะหมุด => เลื่อนไปที่ขั้นตอนนั้นและไฮไลต์
        const step = content.querySelector(`[data-step="${pin.dataset.pin}"]`);
        content.querySelectorAll('.step.active, .pin.active').forEach(el => el.classList.remove('active'));
        content.querySelectorAll('.pin-box.show').forEach(el => el.classList.remove('show'));
        setActive(content, pin.dataset.pin, true);
        step?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return;
    }
    const step = e.target.closest('[data-step]');
    if (step) {
        // กดขั้นตอน => ไฮไลต์ + ซูมภาพเข้าไปที่จุดนั้น · กดขั้นเดิมซ้ำ = ดูทั้งภาพ
        const again = step.classList.contains('active') && step.dataset.zoomed === '1';
        content.querySelectorAll('.pin-box.show').forEach(el => el.classList.remove('show'));
        content.querySelectorAll('.step.active, .pin.active').forEach(el => el.classList.remove('active'));
        content.querySelectorAll('[data-step][data-zoomed]').forEach(el => delete el.dataset.zoomed);
        setActive(content, step.dataset.step, true);
        const [pi, m] = step.dataset.step.split('-');
        const shotEl = content.querySelector('.shot[data-part="' + pi + '"]');
        const mk = shotEl && SHOTS[shotEl.dataset.shot] ? (SHOTS[shotEl.dataset.shot].markers || [])[m - 1] : null;
        zoomShotTo(shotEl, again ? null : mk);
        if (!again && shotEl && shotEl.classList.contains('zoomed')) step.dataset.zoomed = '1';
        return;
    }
    if (e.target.closest('[data-shot-reset]')) {
        const sh = e.target.closest('.shot');
        zoomShotTo(sh, null);
        content.querySelectorAll('[data-step][data-zoomed]').forEach(el => delete el.dataset.zoomed);
        return;
    }
    // มือถือ: เปิดโหมดดูทีละขั้นแบบเต็มจอ (ลิงก์ในข้อความยังกดได้ตามปกติ)
    const tb = e.target.closest('[data-tour]');
    if (tb && !e.target.closest('a')) { const [pi, i] = tb.dataset.tour.split('-').map(Number); openTour(pi, i); return; }
    const shot = e.target.closest('.shot');
    if (shot) { openZoom(shot); return; }
    if (e.target.closest('#doneBtn')) {
        done.has(currentId) ? done.delete(currentId) : done.add(currentId);
        saveDone(); route(); return;
    }
    const open = e.target.closest('[data-open]');
    if (open) openPage(byId[open.dataset.open]);
});

// หมุนจอ / ปรับขนาดหน้าต่างข้ามขนาดมือถือ-คอม => แสดงรูปแบบใหม่
const onMQ = () => { if (MQ.matches !== MOBILE) { MOBILE = MQ.matches; closeZoom(); closeTour(); route(); } };
if (MQ.addEventListener) MQ.addEventListener('change', onMQ); else if (MQ.addListener) MQ.addListener(onMQ);

// ไปที่หน้าจริงในระบบ (หน้านี้อยู่ใน iframe ของ main.php)
function openPage(l) {
    try { if (l.tab) localStorage.setItem('activePMTab', l.tab); } catch (e) {}
    if (window.parent && window.parent !== window && typeof window.parent.navigate === 'function') window.parent.navigate(l.href);
    else location.href = l.href;
}

// ภาพขยาย: แตะตัวเลขบนภาพ => แสดงคำอธิบายของขั้นตอนนั้นใต้ภาพ เลื่อนทีละจุดด้วยปุ่ม ‹ › หรือปุ่มลูกศรบนคีย์บอร์ด
let zoomSteps = [];   // [{ m, html }] เรียงตามเลขหมุด
let zoomIdx = -1;
// เปิดใน main.php: ขอให้ขยาย iframe เต็มหน้าจอ ภาพขยายจะทับ navbar/sidebar
function frameMax(on) { try { if (window.parent !== window && typeof parent.setFrameMax === 'function') parent.setFrameMax(on); } catch (e) { /* ต่าง origin */ } }
function closeZoom() { $('zoom').classList.remove('open'); frameMax(false); }
function openZoom(shot) {
    const z = $('zoom');
    const l = byId[currentId];
    const part = l ? visibleParts(l)[+shot.dataset.part] : null;
    const byM = {};
    (part ? part.steps : []).forEach(st => { if (st.m) (byM[st.m] = byM[st.m] || []).push(st.t); });
    zoomSteps = Object.keys(byM).map(Number).sort((a, b) => a - b).map(m => ({ m, html: byM[m].join('<br>') }));
    zoomIdx = -1;
    z.innerHTML = `<button type="button" data-close class="absolute top-3 right-3 w-10 h-10 rounded-full bg-white/15 hover:bg-white/25 text-white flex items-center justify-center" title="ปิด (Esc)"><i data-lucide="x" class="w-5 h-5"></i></button>`
        + shotHtml(shot.dataset.shot, 'z')
        + (zoomSteps.length ? `<div id="zoomCap" class="bg-white rounded-2xl shadow-xl p-2 sm:p-3 flex items-center gap-2 sm:gap-3">
            <button type="button" data-zstep="-1" class="w-10 h-10 flex-none rounded-full border border-slate-200 hover:bg-slate-50 text-slate-600 flex items-center justify-center" title="จุดก่อนหน้า (←)"><i data-lucide="chevron-left" class="w-5 h-5"></i></button>
            <div id="zoomCapBody" class="flex-1 min-w-0 flex items-center gap-2.5 py-0.5"></div>
            <button type="button" data-zstep="1" class="w-10 h-10 flex-none rounded-full border border-slate-200 hover:bg-slate-50 text-slate-600 flex items-center justify-center" title="จุดถัดไป (→)"><i data-lucide="chevron-right" class="w-5 h-5"></i></button>
        </div>` : '');
    z.classList.add('open');
    frameMax(true);
    showZoomStep(-1);
    icons();
}
function showZoomStep(i) {
    const z = $('zoom');
    zoomIdx = i;
    const st = zoomSteps[i];
    z.querySelectorAll('.pin').forEach(p => p.classList.toggle('active', !!st && p.dataset.pin === 'z-' + st.m));
    z.querySelectorAll('.pin-box').forEach(b => b.classList.toggle('show', !!st && b.dataset.box === 'z-' + st.m));
    const body = $('zoomCapBody');
    if (!body) return;
    body.innerHTML = st
        ? `<span class="step-no">${st.m}</span><div class="cap-text flex-1 min-w-0 text-left text-[14px] leading-relaxed text-slate-600"><div>${st.html}</div></div><span class="ml-auto pl-2 text-[11px] text-slate-400 whitespace-nowrap">${i + 1}/${zoomSteps.length}</span>`
        : `<div class="self-center text-[14px] text-slate-500"><i data-lucide="mouse-pointer-click" class="w-4 h-4 inline -mt-0.5 mr-1 text-rose-500"></i>แตะตัวเลขบนภาพ หรือกด ‹ › เพื่อดูคำอธิบายทีละจุด</div>`;
    icons();
}
$('zoom').addEventListener('click', e => {
    const pin = e.target.closest('[data-pin]');
    if (pin) {
        const m = +pin.dataset.pin.split('-')[1];
        const i = zoomSteps.findIndex(s => s.m === m);
        if (i >= 0) showZoomStep(i);
        else {   // หมุดที่ไม่มีคำอธิบาย: ไฮไลต์อย่างเดียว
            $('zoom').querySelectorAll('.pin-box').forEach(b => b.classList.toggle('show', b.dataset.box === pin.dataset.pin));
        }
        return;
    }
    const nav = e.target.closest('[data-zstep]');
    if (nav) { stepZoom(+nav.dataset.zstep); return; }
    if (e.target === $('zoom') || e.target.closest('[data-close]')) closeZoom();
});
function stepZoom(d) {
    if (!zoomSteps.length) return;
    showZoomStep(zoomIdx < 0 ? (d > 0 ? 0 : zoomSteps.length - 1) : (zoomIdx + d + zoomSteps.length) % zoomSteps.length);
}
document.addEventListener('keydown', e => {
    if (!$('zoom').classList.contains('open')) return;
    if (e.key === 'Escape') closeZoom();
    else if (e.key === 'ArrowRight') stepZoom(1);
    else if (e.key === 'ArrowLeft') stepZoom(-1);
});

// ============================================================
// เส้นทาง (#lesson-id)
// ============================================================
function route() {
    const id = decodeURIComponent(location.hash.slice(1));
    const l = byId[id];
    currentId = l ? l.id : (id === 'faq' ? 'faq' : null);
    if (l) renderLesson(l); else if (id === 'faq') renderFaq(); else renderHome();
    renderToc();
    updateProgress();
    content.scrollTop = 0;
}
// ============================================================
// ส่งออก PDF: รวมทุกบทที่ผู้ใช้มีสิทธิ์ + คำถามที่พบบ่อย ในไฟล์เดียว (หน้าต่างพิมพ์ของเบราว์เซอร์ => บันทึกเป็น PDF)
// ============================================================
function printLessonHtml(l, no) {
    const parts = (l.parts || []).filter(p => !p.roles || p.roles.includes(LEVEL)).map((p, pi) => `
        <section class="pp-part">
            ${p.title ? `<h3 class="text-[13pt] font-semibold text-slate-800">${p.title}</h3>` : ''}
            <div class="pp-fig ${SHOTS[p.shot]?.mobile ? 'pp-mobile' : ''}">${shotHtml(p.shot, 'pp-' + l.id + '-' + pi).replace('loading="lazy"', 'loading="eager"')}</div>
            <ol class="pp-steps space-y-1.5">
                ${p.steps.map(st => `<li class="flex gap-2.5"><span class="step-no ${st.m ? '' : 'plain'}">${st.m || '•'}</span><div class="leading-relaxed text-slate-700">${st.t}</div></li>`).join('')}
            </ol>
        </section>`).join('');
    const blocks = (l.blocks || []).map(b => `<div class="pp-keep mt-3 rounded-lg border border-slate-200 p-3"><div class="font-semibold">${b.title}</div><div class="text-slate-600 mt-0.5">${b.text}</div></div>`).join('');
    const table = l.table ? `<div class="pp-keep mt-5"><h3 class="text-[12pt] font-semibold mb-1.5">${l.table.title}</h3>
        <table class="w-full border-collapse text-[10.5pt]">${l.table.rows.map(r => `<tr><td class="border border-slate-200 px-2 py-1.5 w-[45mm] font-medium">${r[0]}</td><td class="border border-slate-200 px-2 py-1.5 text-slate-600">${r[1]}</td></tr>`).join('')}</table></div>` : '';
    const tips = l.tips ? `<div class="pp-keep mt-5 rounded-lg bg-amber-50 border border-amber-200 p-3"><div class="font-semibold text-amber-800 mb-1">เคล็ดลับ</div>
        <ul class="list-disc pl-5 space-y-0.5 text-amber-900">${l.tips.map(t => `<li>${t}</li>`).join('')}</ul></div>` : '';
    return `<article class="pp-page">
        <div class="text-[10pt] text-slate-500">${l.module.title} · บทที่ ${no}</div>
        <h2 class="text-[18pt] font-bold text-slate-900 mt-1">${no}. ${l.title}</h2>
        <p class="mt-2 text-slate-600 leading-relaxed">${l.intro}</p>
        ${parts}${blocks}${table}${tips}
    </article>`;
}

function coverHtml(pageOf) {
    const dateTh = new Date().toLocaleDateString('th-TH', { day: 'numeric', month: 'long', year: 'numeric' });
    const toc = modules.map(m => `<div class="mt-2.5"><div class="font-semibold text-slate-800">${m.title}</div>
        <ol class="mt-0.5">${flat.filter(l => l.module.id === m.id).map(l => `<li class="flex gap-2 text-slate-600"><span class="w-7 text-right">${flat.indexOf(l) + 1}.</span><span class="flex-1">${l.title}</span><span class="w-10 text-right text-slate-400">${pageOf ? pageOf[l.id] : ''}</span></li>`).join('')}</ol></div>`).join('');
    return `<section>
        <div class="flex items-center gap-3">
            <div class="w-12 h-12 rounded-xl bg-[#006b9f] text-white flex items-center justify-center"><i data-lucide="book-open-check" class="w-6 h-6"></i></div>
            <div><div class="text-[28px] font-bold text-slate-900 leading-tight">คู่มือการใช้งาน EasyPro</div>
            <div class="text-slate-500">ระบบแจ้งซ่อม บำรุงรักษา (PM) และข้อมูลอาคาร</div></div>
        </div>
        <div class="mt-2 text-[13px] text-slate-400">จัดทำเมื่อ ${dateTh} · ${flat.length} บท</div>
        <h2 class="mt-6 text-[19px] font-bold text-slate-800 flex"><span class="flex-1">สารบัญ</span><span class="text-[12px] font-normal text-slate-400 self-end">หน้า</span></h2>
        ${toc}
        <div class="mt-3"><div class="font-semibold text-slate-800">ภาคผนวก</div><div class="flex text-slate-600 pl-9"><span class="flex-1">คำถามที่พบบ่อย</span><span class="w-10 text-right text-slate-400">${pageOf ? pageOf.faq : ''}</span></div></div>
    </section>`;
}
const faqSectionHtml = () => `<section><h2 class="text-[24px] font-bold text-slate-900">คำถามที่พบบ่อย</h2><div class="mt-4">${faqListHtml('', true)}</div></section>`;

// วาด HTML หนึ่งส่วนลง #printArea => {canvas, cuts (จุดที่ตัดหน้าได้, หน่วย px ของ canvas)}
async function renderSection(html) {
    const root = $('printArea');
    root.innerHTML = html;
    root.querySelectorAll('img').forEach(im => im.loading = 'eager');
    // ลิงก์ "ดูบท" กดไม่ได้ใน PDF => เปลี่ยนเป็นเลขบทที่อ้างอิง
    root.querySelectorAll('[data-nav]').forEach(b => {
        const l = byId[b.dataset.nav];
        const ref = document.createElement('div');
        ref.className = 'pp-ref mt-1';
        ref.textContent = l ? `→ ดูบทที่ ${flat.indexOf(l) + 1}: ${l.title}` : '';
        b.replaceWith(ref);
    });
    // ตัวเลขในวงกลม (หมุด/ขั้นตอน) => SVG: html2canvas วางตัวอักษรในวงกลมได้ไม่ตรงกึ่งกลาง
    root.querySelectorAll('.pin, .step-no').forEach(el => {
        const t = el.textContent.trim(), plain = el.classList.contains('plain'), pin = el.classList.contains('pin');
        const fill = plain ? '#e2e8f0' : '#f43f5e', ink = plain ? '#475569' : '#ffffff';
        el.innerHTML = `<svg width="22" height="22" viewBox="0 0 22 22" style="display:block"><circle cx="11" cy="11" r="${pin ? 10 : 11}" fill="${fill}" ${pin ? 'stroke="#ffffff" stroke-width="2"' : ''}/><text x="11" y="15.2" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="12" font-weight="700" fill="${ink}">${t}</text></svg>`;
        el.style.background = 'transparent'; el.style.boxShadow = 'none';
    });
    icons();
    await Promise.all([...root.querySelectorAll('img')].map(im => im.complete ? 0 : new Promise(r => { im.onload = im.onerror = r; })));
    if (document.fonts && document.fonts.ready) await document.fonts.ready;
    const scale = 1.5;
    const top = root.getBoundingClientRect().top;
    // จุดตัดหน้า: ใต้บล็อก (ภาพ/ขั้นตอน/กล่อง/รายการ) หรือเหนือหัวข้อ (ไม่ให้หัวข้อค้างท้ายหน้าโดยไม่มีเนื้อหา)
    const cuts = [
        ...[...root.querySelectorAll('p, .pp-fig, .pp-steps > li, .pp-keep, details, ol > li, table tr')].map(el => el.getBoundingClientRect().bottom - top + 6),
        ...[...root.querySelectorAll('h2, h3, .pp-part, section:not(.pp-part) > div')].map(el => el.getBoundingClientRect().top - top - 4)
    ].filter(v => v > 0).map(v => Math.round(v * scale));
    const canvas = await html2canvas(root, { scale, backgroundColor: '#ffffff', useCORS: true, logging: false, windowWidth: 1280 });
    return { canvas, cuts };
}

const PDF = { w: 210, h: 297, mx: 12, mt: 12, mb: 16 };   // A4 (มม.)
// แบ่ง canvas เป็นหน้า ๆ — ตัดที่ขอบบล็อกที่ใกล้ขอบล่างที่สุด (ไม่ตัดกลางภาพ/ขั้นตอน)
function slicePages({ canvas, cuts }) {
    const contentW = PDF.w - PDF.mx * 2, contentH = PDF.h - PDF.mt - PDF.mb;
    const pageH = Math.floor(canvas.width * contentH / contentW);
    const out = [];
    for (let y = 0; y < canvas.height - 2;) {
        let end = Math.min(canvas.height, y + pageH);
        if (end < canvas.height) {
            const best = cuts.filter(c => c > y + pageH * 0.35 && c <= end).sort((a, b) => b - a)[0];
            if (best) end = best;
        }
        out.push([y, end]);
        y = end;
    }
    return out;
}
function addSlices(pdf, canvas, slices, first) {
    const contentW = PDF.w - PDF.mx * 2;
    slices.forEach(([y0, y1], i) => {
        if (!(first && i === 0)) pdf.addPage();
        const c = document.createElement('canvas');
        c.width = canvas.width; c.height = y1 - y0;
        const ctx = c.getContext('2d');
        ctx.fillStyle = '#ffffff'; ctx.fillRect(0, 0, c.width, c.height);
        ctx.drawImage(canvas, 0, y0, canvas.width, y1 - y0, 0, 0, canvas.width, y1 - y0);
        pdf.addImage(c.toDataURL('image/jpeg', 0.82), 'JPEG', PDF.mx, PDF.mt, contentW, (y1 - y0) * contentW / canvas.width, undefined, 'FAST');
    });
}

let pdfBusy = false, pdfCancelled = false;
async function exportPdf() {
    const { jsPDF } = window.jspdf;
    const pdf = new jsPDF({ unit: 'mm', format: 'a4', compress: true });
    const total = flat.length + 2;
    const progress = (n, text) => {
        const pct = Math.round(n / total * 100);
        $('pdfStep').textContent = text; $('pdfPct').textContent = pct + '%'; $('pdfBar').style.width = pct + '%';
    };
    // ปกวาดทีหลัง (ต้องรู้เลขหน้าของแต่ละบทก่อน) — วัดจำนวนหน้าของปกไว้ก่อน
    progress(0, 'กำลังเตรียมหน้าปก...');
    const coverPages = slicePages(await renderSection(coverHtml(null))).length;
    const pageOf = {};
    let page = 0, first = true;
    for (let i = 0; i < flat.length; i++) {
        if (pdfCancelled) return false;
        progress(i + 1, `บทที่ ${i + 1}/${flat.length}: ${flat[i].title}`);
        const r = await renderSection(printLessonHtml(flat[i], i + 1));
        const sl = slicePages(r);
        pageOf[flat[i].id] = coverPages + page + 1;
        addSlices(pdf, r.canvas, sl, first); first = false;
        page += sl.length;
    }
    if (pdfCancelled) return false;
    progress(flat.length + 1, 'คำถามที่พบบ่อย');
    const rf = await renderSection(faqSectionHtml());
    const sf = slicePages(rf);
    pageOf.faq = coverPages + page + 1;
    addSlices(pdf, rf.canvas, sf, false);
    // หน้าปก (พร้อมเลขหน้าในสารบัญ) ย้ายไปไว้หน้าแรก
    progress(total, 'หน้าปกและสารบัญ');
    // ถ้าปกจริง (มีเลขหน้า) ยาวไม่เท่าที่วัดไว้ => เลื่อนเลขหน้าในสารบัญแล้ววาดใหม่
    let rc, sc, coverNow = coverPages;
    for (let tries = 0; tries < 3; tries++) {
        rc = await renderSection(coverHtml(pageOf));
        sc = slicePages(rc);
        if (sc.length === coverNow) break;
        const diff = sc.length - coverNow;
        Object.keys(pageOf).forEach(k => { pageOf[k] += diff; });
        coverNow = sc.length;
    }
    addSlices(pdf, rc.canvas, sc, false);
    const n = pdf.getNumberOfPages();
    for (let k = 0; k < sc.length; k++) pdf.movePage(n - sc.length + 1 + k, 1 + k);
    // เลขหน้าท้ายกระดาษ
    for (let p = 1; p <= n; p++) {
        pdf.setPage(p);
        pdf.setFontSize(9); pdf.setTextColor(148, 163, 184);
        pdf.text(`${p} / ${n}`, PDF.w / 2, PDF.h - 7, { align: 'center' });
    }
    $('printArea').innerHTML = '';
    pdf.save(`คู่มือการใช้งาน EasyPro ${new Date().toISOString().slice(0, 10)}.pdf`);
    return true;
}

const pdfModal = $('pdfModal');
const closePdf = () => { if (pdfBusy) pdfCancelled = true; pdfModal.classList.remove('open'); };
$('pdfBtn').addEventListener('click', () => {
    $('pdfInfo').textContent = `รวม ${flat.length} บท พร้อมภาพประกอบ และคำถามที่พบบ่อย ในไฟล์เดียว`;
    $('pdfProgress').classList.add('hidden');
    pdfModal.classList.add('open'); icons();
});
$('pdfCancel').addEventListener('click', closePdf);
pdfModal.addEventListener('click', e => { if (e.target === pdfModal && !pdfBusy) closePdf(); });
$('pdfGo').addEventListener('click', async () => {
    if (pdfBusy) return;
    const btn = $('pdfGo');
    pdfBusy = true; pdfCancelled = false;
    btn.disabled = true; btn.querySelector('span').textContent = 'กำลังสร้าง PDF...';
    $('pdfProgress').classList.remove('hidden');
    try {
        const ok = await exportPdf();
        if (ok) { $('pdfStep').textContent = 'ดาวน์โหลดเรียบร้อย'; setTimeout(() => pdfModal.classList.remove('open'), 900); }
    } catch (e) {
        console.error(e);
        $('pdfStep').textContent = 'สร้าง PDF ไม่สำเร็จ: ' + e.message;
    } finally {
        $('printArea').innerHTML = '';
        pdfBusy = false;
        btn.disabled = false; btn.querySelector('span').textContent = 'ดาวน์โหลด PDF';
    }
});

// ลิงก์ติดตั้งแอป (install.php) — คัดลอกส่งต่อให้ผู้ใช้ + QR
(function () {
    const btn = document.getElementById('appLinkBtn'), pop = document.getElementById('appLinkPop');
    const url = new URL('install.php', location.href).href;
    const qr = s => 'https://api.qrserver.com/v1/create-qr-code/?size=' + s + '&margin=10&data=' + encodeURIComponent(url);
    document.getElementById('appLinkUrl').value = url;
    document.getElementById('appLinkQrBig').href = qr('600x600');
    const toggle = show => {
        pop.classList.toggle('hidden', !show);
        btn.setAttribute('aria-expanded', show ? 'true' : 'false');
        if (show && !document.getElementById('appLinkQr').src) document.getElementById('appLinkQr').src = qr('300x300');
    };
    btn.addEventListener('click', e => { e.stopPropagation(); toggle(pop.classList.contains('hidden')); });
    pop.addEventListener('click', e => e.stopPropagation());
    document.addEventListener('click', () => toggle(false));
    document.addEventListener('keydown', e => { if (e.key === 'Escape') toggle(false); });
    const copyBtn = document.getElementById('appLinkCopy');
    copyBtn.addEventListener('click', () => {
        const label = copyBtn.querySelector('span');
        const done = () => { label.textContent = 'คัดลอกแล้ว ✓'; setTimeout(() => { label.textContent = 'คัดลอก'; }, 1800); };
        const fallback = () => { const i = document.getElementById('appLinkUrl'); i.select(); try { document.execCommand('copy') ? done() : prompt('คัดลอกลิงก์นี้', url); } catch (e) { prompt('คัดลอกลิงก์นี้', url); } };
        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(url).then(done, fallback); else fallback();
    });
})();

window.addEventListener('hashchange', route);
new ResizeObserver(() => content.classList.toggle('wide', content.clientWidth >= 700)).observe(content);
route();
</script>
</body>
</html>
