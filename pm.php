<?php 
@session_start();
include "config_ctrl/connect.php";
include "config_ctrl/checksession.php";
ini_set('memory_limit', '300M');
ini_set('max_execution_time', 5000);
date_default_timezone_set('Asia/Bangkok');

if (ur_is_reporter()) {   // ผู้ใช้งานทั่วไป / QR => main2.php
    header("Location: main2.php#maintenance_request.php");
    exit();
}

// โหมด "จัดการแผน": ช่าง (technician ที่ตำแหน่งขึ้นต้นด้วย "ช่าง" เช่น ช่างไฟฟ้า ช่างประปา) ใช้ได้เฉพาะโหมดหน้างาน
//  หัวหน้าช่าง (technician_lead) / ตำแหน่งอื่น / admin / super_admin จัดการแผนได้ — อ่านตำแหน่งจากฐานข้อมูล (แก้ตำแหน่งแล้วมีผลทันที)
$pmCanManage = true;
if (($_SESSION['sess_user_level_es'] ?? '') === 'technician') {
    $stPos = $connect->prepare("SELECT user_position FROM tb_user WHERE user_id = ?");
    $uidPos = (string)($_SESSION['sess_user_id_es'] ?? '');
    $stPos->bind_param('s', $uidPos);
    $stPos->execute();
    $rowPos = $stPos->get_result()->fetch_assoc();
    $stPos->close();
    if ($rowPos && mb_strpos(trim((string)$rowPos['user_position']), 'ช่าง') === 0) $pmCanManage = false;
}
// แท็บ "ประเมิน PM": เฉพาะ super_admin และผู้ที่อยู่ในรายชื่อผู้ประเมิน PM ของหน่วยงาน (ตั้งค่าข้อมูล → ผู้ประเมิน PM)
$pmCanEvaluate = (($_SESSION['sess_user_level_es'] ?? '') === 'super_admin');
if (!$pmCanEvaluate) {
    try {
        $stEv = $connect->prepare("SELECT 1 FROM pm_evaluators WHERE ag_id = ? AND user_id = ? LIMIT 1");
        $agEv = (int)($_SESSION['sess_user_agency'] ?? 0);
        $uidEv = (string)($_SESSION['sess_user_id_es'] ?? '');
        $stEv->bind_param('is', $agEv, $uidEv);
        $stEv->execute();
        $pmCanEvaluate = (bool)$stEv->get_result()->fetch_row();
        $stEv->close();
    } catch (Throwable $e) { $pmCanEvaluate = false; }   // ยังไม่มีตาราง = ยังไม่ได้ตั้งผู้ประเมิน
}
// แท็บ "ตรวจรับ PM": หน่วยงานเปิดขั้นตรวจรับ (หรือยังมีงานรอตรวจรับค้างอยู่) + super_admin / ผู้ตรวจรับ PM ของหน่วยงาน
require_once __DIR__ . '/config_ctrl/pm_record_setting.php';
require_once __DIR__ . '/config_ctrl/pm_approve.php';
require_once __DIR__ . '/config_ctrl/pm_tab_badges.php';   // ตัวเลขบนแท็บ
$pmApAg = (int)($_SESSION['sess_user_agency'] ?? 0);
$pmBadges = pmtb_counts($connect, $pmApAg);
$pmApPending = $pmBadges['approve'];
// หน่วยงานใช้ขั้นตรวจรับ (เปิดอยู่ หรือยังมีงานรอตรวจรับ) => ปฏิทินแสดงสถานะ/ตัวกรอง "รอตรวจรับ"
$pmApproveOn = pmrs_get($connect, $pmApAg)['approve_required'] || $pmApPending > 0;
$pmCanApprove = $pmApproveOn
    && pmap_is_approver($connect, $pmApAg, (string)($_SESSION['sess_user_id_es'] ?? ''));
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . "/config_ctrl/ux_head.php"; /* มือถือ: ไม่ซูมเอง (iOS) · วันที่ไทยใต้ช่องวันที่ · ตัวหนังสือขั้นต่ำ */ ?>
    <title>Enterprise Machine Asset Management - PM</title>
    
    <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/handsontable@17.0.1/dist/handsontable.full.min.css" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
    <script src="https://cdn.tailwindcss.com/3.4.17"></script>
    <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>
    <script src="https://unpkg.com/lucide@1.94.0/dist/umd/lucide.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        // ไม่ให้ SweetAlert ตั้ง body เป็น height:auto ตอนเปิด popup (แท็บที่สูงเต็มจอจะยุบ)
        window.Swal = Swal.mixin({ heightAuto: false });
    </script>
    <script src='https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js'></script>
    <script type="text/javascript" src="https://cdn.jsdelivr.net/npm/handsontable@17.0.1/dist/handsontable.full.min.js"></script>
    <script src="js/handsontable-light.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/choices.js/public/assets/scripts/choices.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/ag-grid-enterprise/dist/ag-grid-enterprise.min.js"></script>
    <script src="js/img-carousel.js"></script>
    <script src="js/search-select.js?v=<?php echo @filemtime(__DIR__ . '/js/search-select.js'); ?>"></script>   <!-- ทุก select ในหน้าวางแผน PM ค้นหาได้ -->
    <script src="js/pm_cs_import.js?v=<?php echo @filemtime(__DIR__ . '/js/pm_cs_import.js'); ?>"></script>   <!-- นำเข้าจุดตรวจจาก Excel — ?v= เวลาแก้ไฟล์: อัปโหลดใหม่แล้วเบราว์เซอร์โหลดใหม่ (ไม่ค้างแคชเก่า) -->
    <script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>

    <style>
        :root {
            --color-bg-light: #F0F4F8;
            --color-primary: #006B9F; 
            --color-secondary: #04ADFF;
            --font-family: 'Kanit', sans-serif;
        }
        
        body {
            font-family: var(--font-family);
            background-color: var(--color-bg-light); 
            height: 100vh;
            overflow: hidden; 
        }

        .btn-gradient {
            background: linear-gradient(to right, #006B9F, #04ADFF);
            color: white;
            transition: all 0.3s ease;
        }
        .btn-gradient:hover {
            box-shadow: 0 10px 20px -5px rgba(0, 107, 159, 0.4);
            transform: translateY(-1px);
        }

        .ag-theme-alpine {
            --ag-font-family: var(--font-family);
            --ag-border-radius: 12px;
            --ag-header-background-color: #f8fafc;
            --ag-row-hover-color: rgba(4, 173, 255, 0.05);
            --ag-selected-row-background-color: rgba(4, 173, 255, 0.08);
            border: none !important;
        }
        .ag-header { border-bottom: 1px solid rgba(0, 0, 0, 0.05) !important; }
        .ag-root-wrapper { border: none !important; background: transparent !important; }

        /* Custom Scrollbar */
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

        /* Handsontable Customization */
        .handsontable, 
        .handsontable .colHeader, 
        .handsontable .rowHeader, 
        .handsontable .htCore,
        .handsontable .htDropdownMenuTable {
            font-family: 'Kanit', sans-serif !important;
        }

        .handsontable th.colHeader {
            font-weight: 500; 
            color: #334155;   
            font-size: 13px;
        }
        .ht_master tr th { background-color: #f8fafc; color: #334155; font-weight: 500; }
        
        /* Top Tab active state */
        .nav-item { border-bottom: 2px solid transparent; color: #64748b; transition: all 0.2s; }
        .nav-item:hover { color: #0f172a; border-color: #cbd5e1; }
        .nav-item.active { color: var(--color-primary); border-color: var(--color-primary); font-weight: 500; }
        .nav-item.active i { color: var(--color-primary); }
        
        /* สลับโหมด หน้างาน / จัดการแผน */
        .pm-mode { display: inline-flex; background: #f1f5f9; border-radius: .8rem; padding: 3px; flex: none; }
        .pm-mode button { display: inline-flex; align-items: center; gap: .4rem; padding: .45rem .9rem; border-radius: .65rem; font-size: 13px; font-weight: 600; color: #64748b; white-space: nowrap; transition: all .15s; }
        .pm-mode button:hover { color: #0f172a; }
        .pm-mode button.on { background: #fff; color: var(--color-primary); box-shadow: 0 1px 3px rgba(15,23,42,.12); }
        @media (max-width: 400px) { .pm-mode button { padding: .45rem .6rem; } }

        /* Hide scrollbar for tabs */
        .hide-scrollbar::-webkit-scrollbar { display: none; }
        .hide-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }

        /* แผงซ้ายของแท็บจัดการวันหยุด พับได้บนจอใหญ่ (ดู togglePmPanel) — มือถือใช้ลิ้นชักเดิม
           (ปฏิทิน / เลื่อนแผน PM ใช้ปุ่ม "ตัวกรอง" แบบ popover แทนแผงซ้ายแล้ว) */
        .pm-expand-btn { display: none; }
        @media (min-width: 1024px) {
            #tab-holiday.pm-collapsed #holiday-drawer { display: none; }
            #tab-holiday.pm-collapsed > .lg\:col-span-8 { grid-column: 1 / -1; }
            #tab-holiday.pm-collapsed .pm-expand-btn { display: inline-flex; }
        }

        #tab-holiday, #tab-holiday, #tab-plan, #tab-holiday
        {
            height: calc(100vh - 180px) !important;
            min-height: 400px;
        }
        /* ตัวเลขบนแท็บ (config_ctrl/pm_tab_badges.php) */
        .pm-tab-badge { margin-left: 2px; min-width: 1.25rem; height: 1.25rem; padding: 0 .375rem; border-radius: 999px; color: #fff; font-size: 11px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; line-height: 1; }
        .pm-tab-badge.hidden { display: none; }
        /* สถานะ รอตรวจรับ: เขียวอ่อน ขอบเส้นปะ (ทำแล้ว = เขียว ขอบทึบ) */
        .pm-review { background: #f0fdf4; color: #047857; border: 1px dashed #059669; }
    </style>
    <style>
        /* ===== มือถือ: การ์ดแทนตาราง AG Grid (ดู PmGridCards) ===== */
        .pm-mcards { display: none; }
        @media (max-width: 767.98px) {
            /* ตารางจริงยังทำงานอยู่นอกจอ (โหลดข้อมูล/แบ่งหน้า/กรอง) การ์ดอ่านข้อมูลจากตาราง */
            .pm-grid-wrap { position: absolute !important; left: -12000px !important; top: 0; width: 1000px !important; height: 700px !important; overflow: hidden !important; }
            .pm-grid-wrap > .ag-theme-alpine { height: 700px !important; }
            .pm-mcards { display: flex; flex-direction: column; flex: 1 1 auto; min-height: 0; gap: .6rem; }
            #tab-holiday { height: auto !important; min-height: 0 !important; }
            #tab-holiday > .lg\:col-span-8 { min-height: 0 !important; }
        }
        .pm-mc-list { display: flex; flex-direction: column; gap: .6rem; min-height: 0; overflow-y: auto; }
        .pm-mc { background: #fff; border: 1px solid #e2e8f0; border-radius: 1rem; padding: .8rem; box-shadow: 0 1px 2px rgba(15,23,42,.04); }
        .pm-mc.is-off { background: #f8fafc; }
        .pm-mc.is-off .pm-mc-title { color: #94a3b8; }
        .pm-mc-title { font-weight: 700; color: #1e293b; font-size: 14px; line-height: 1.35; }
        .pm-mc-sub { font-size: 12px; color: #64748b; }
        .pm-mc-kv { background: #f8fafc; border-radius: .6rem; padding: .35rem .55rem; min-width: 0; }
        .pm-mc-kv b { display: block; font-size: 10px; font-weight: 600; color: #94a3b8; }
        .pm-mc-kv span { display: block; font-size: 12.5px; font-weight: 600; color: #334155; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .pm-mc-btn { width: 2.25rem; height: 2.25rem; border-radius: .7rem; border: 1px solid #e2e8f0; display: inline-flex; align-items: center; justify-content: center; color: #64748b; background: #fff; }
        .pm-mc-btn:active { background: #f1f5f9; }
        .pm-mc-chip { display: inline-flex; align-items: center; gap: .25rem; padding: .1rem .5rem; border-radius: 9999px; font-size: 11px; font-weight: 600; white-space: nowrap; }
        .pm-mc-pager { display: flex; align-items: center; justify-content: space-between; gap: .5rem; padding: .25rem 0; }
        .pm-mc-pager button { width: 2.5rem; height: 2.5rem; border-radius: .75rem; border: 1px solid #e2e8f0; background: #fff; color: #334155; }
        .pm-mc-pager button:disabled { opacity: .35; }
        .pm-switch { position: relative; display: inline-flex; align-items: center; gap: .4rem; cursor: pointer; font-size: 12px; font-weight: 600; }
        .pm-switch input { position: absolute; opacity: 0; width: 0; height: 0; }
        .pm-switch i { width: 2.1rem; height: 1.2rem; border-radius: 9999px; background: #e2e8f0; position: relative; transition: .2s; }
        .pm-switch i::after { content: ''; position: absolute; top: 2px; left: 2px; width: calc(1.2rem - 4px); height: calc(1.2rem - 4px); border-radius: 9999px; background: #fff; box-shadow: 0 1px 2px rgba(0,0,0,.2); transition: .2s; }
        .pm-switch input:checked + i { background: #10b981; }
        .pm-switch input:checked + i::after { transform: translateX(.9rem); }
    </style>
    <script>
        /* โหลดแท็บเมื่อเปิดครั้งแรก: แต่ละแท็บลงทะเบียนโค้ดเริ่มต้นด้วย pmLazy('tabId', fn) แทน DOMContentLoaded
           switchTab เรียก pmRunLazy(tabId) ตอนเปิดแท็บนั้นครั้งแรก => หน้าเว็บไม่ต้องโหลดข้อมูลของทุกแท็บพร้อมกัน */
        window.pmLazyQueue = {};
        window.pmLazyDone = {};
        window.pmLazy = function (tabId, fn) {
            if (window.pmLazyDone[tabId]) { fn(); return; }   // แท็บเปิดไปแล้ว => รันทันที
            (window.pmLazyQueue[tabId] = window.pmLazyQueue[tabId] || []).push(fn);
        };
        // คืนค่า true เมื่อเพิ่งเริ่มต้นแท็บนี้ (ครั้งแรก)
        window.pmRunLazy = function (tabId) {
            if (window.pmLazyDone[tabId]) return false;
            window.pmLazyDone[tabId] = true;
            const fns = window.pmLazyQueue[tabId] || [];
            delete window.pmLazyQueue[tabId];
            fns.forEach(fn => { try { fn(); } catch (e) { console.error('เริ่มต้นแท็บ ' + tabId + ' ไม่สำเร็จ', e); } });
            return fns.length > 0;
        };
        /* ให้ el สูงเต็มพื้นที่ที่เหลือของหน้าจอ (ถึงขอบล่างของการ์ดที่ครอบ + ขอบล่างของ main) — แท็บที่ข้อมูลน้อย/ยังไม่มีข้อมูลไม่ค้างครึ่งจอ
           pmFillRest(tabId, el, min, { hideShort }) => คืนฟังก์ชัน fit() ไว้เรียกเมื่อเนื้อหาเปลี่ยน · ปรับให้เองเมื่อเปิดแท็บ / ย่อขยายหน้าต่าง
           hideShort: ที่เหลือน้อยกว่า min (เช่น มือถือที่ฟอร์มกินเกือบทั้งจอ) => ซ่อน el แทนการดันหน้าให้เลื่อน — ใช้กับกล่องว่างที่ไม่มีข้อมูลสำคัญ */
        window.pmFillRest = function (tabId, el, min, opts) {
            const tab = document.getElementById('tab-' + tabId), hideShort = !!(opts && opts.hideShort);
            const fit = () => {
                const main = el && el.closest('main');
                if (!main) return;
                if (hideShort) el.style.display = '';   // วัดใหม่ทุกครั้ง (เคยซ่อนเพราะที่ไม่พอ)
                if (!el.offsetParent) return;   // แท็บ/กล่องซ่อนอยู่
                // ระยะใต้ el = ขอบล่างของการ์ดที่ครอบ (padding) + margin ล่างของการ์ด
                const mr = main.getBoundingClientRect(), r = el.getBoundingClientRect(), card = el.parentElement && el.parentElement.closest('.rounded-xl');
                const below = card ? card.getBoundingClientRect().bottom - r.bottom + (parseFloat(getComputedStyle(card).marginBottom) || 0) : 0;
                const padB = parseFloat(getComputedStyle(main).paddingBottom) || 0;
                const top = r.top - mr.top + main.scrollTop;
                const rest = Math.floor(main.clientHeight - top - below - padB);
                if (hideShort && rest < (min || 200)) { el.style.display = 'none'; return; }
                const h = Math.max(min || 200, rest) + 'px';
                if (el.style.height !== h) el.style.height = h;   // ค่าเดิม => ไม่ตั้งซ้ำ (กัน ResizeObserver วน)
            };
            window.addEventListener('resize', fit);
            // เนื้อหาด้านบนเปลี่ยนสูง (ข้อความที่โหลดทีหลัง ไอคอน ปุ่มตัดบรรทัด) => ปรับตาม
            const card = el.parentElement && el.parentElement.closest('.rounded-xl');
            if (card && window.ResizeObserver) new ResizeObserver(() => fit()).observe(card);
            if (tab) new MutationObserver(() => { if (!tab.classList.contains('hidden')) fit(); }).observe(tab, { attributes: true, attributeFilter: ['class'] });
            fit();
            return fit;
        };
    </script>
    <script>
        /* มือถือ: แสดงแถวของตาราง AG Grid หน้าปัจจุบันเป็นการ์ด (ตารางยังเป็นตัวจัดการข้อมูล/แบ่งหน้า/กรอง)
           PmGridCards(api, wrapEl, { card(data) => html, empty, search: placeholder, onSearch(text) }) */
        window.PmGridCards = function (api, wrap, opts) {
            if (!api || !wrap) return null;
            const isMobile = () => window.innerWidth < 768;
            wrap.classList.add('pm-grid-wrap');
            const box = document.createElement('div');
            box.className = 'pm-mcards';
            box.innerHTML = (opts.search ? `<div class="relative"><i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>`
                    + `<input type="search" class="pm-mc-q w-full pl-9 pr-3 py-2.5 bg-white border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-sky-500/30" placeholder="${opts.search}"></div>` : '')
                + `<div class="pm-mc-list"></div>`
                + `<div class="pm-mc-pager"><button type="button" data-p="prev" aria-label="หน้าก่อนหน้า"><i data-lucide="chevron-left" class="w-4 h-4 mx-auto"></i></button>`
                + `<span class="pm-mc-info text-xs font-semibold text-slate-500 text-center"></span>`
                + `<button type="button" data-p="next" aria-label="หน้าถัดไป"><i data-lucide="chevron-right" class="w-4 h-4 mx-auto"></i></button></div>`;
            wrap.insertAdjacentElement('afterend', box);
            const list = box.querySelector('.pm-mc-list'), info = box.querySelector('.pm-mc-info');
            let retry = null, tries = 0;

            function render() {
                if (!isMobile()) return;
                const size = api.paginationGetPageSize(), page = api.paginationGetCurrentPage();
                const pages = Math.max(1, api.paginationGetTotalPages() || 1);
                const total = api.paginationGetRowCount ? api.paginationGetRowCount() : api.getDisplayedRowCount();
                const html = [];
                let pending = false;
                for (let i = page * size; i < page * size + size; i++) {
                    const node = api.getDisplayedRowAtIndex(i);
                    if (!node) break;
                    if (!node.data) { pending = true; continue; }
                    html.push(opts.card(node.data, node));
                }
                list.innerHTML = html.length ? html.join('')
                    : (pending ? `<div class="py-12 text-center text-slate-400 text-sm">กำลังโหลด...</div>`
                               : `<div class="py-12 text-center text-slate-400 text-sm"><i data-lucide="inbox" class="w-8 h-8 mx-auto mb-2"></i>${opts.empty || 'ไม่พบข้อมูล'}</div>`);
                info.textContent = `หน้า ${Math.min(page + 1, pages)} / ${pages}` + (total ? ` · ${total} รายการ` : '');
                box.querySelector('[data-p="prev"]').disabled = page <= 0;
                box.querySelector('[data-p="next"]').disabled = page >= pages - 1;
                box.querySelector('.pm-mc-pager').style.display = pages > 1 ? '' : 'none';
                if (window.lucide) lucide.createIcons({ root: box });
                // แถวที่ยังโหลดจากเซิร์ฟเวอร์ไม่เสร็จ (infinite row model) => ลองวาดใหม่อีกครั้ง
                clearTimeout(retry);
                if (pending && tries++ < 20) retry = setTimeout(render, 300); else if (!pending) tries = 0;
            }
            box.addEventListener('click', e => {
                const b = e.target.closest('[data-p]');
                if (!b) return;
                if (b.dataset.p === 'prev') api.paginationGoToPreviousPage(); else api.paginationGoToNextPage();
                list.scrollTop = 0;
                box.scrollIntoView({ block: 'nearest' });
            });
            if (opts.search) {
                let tm = null;
                box.querySelector('.pm-mc-q').addEventListener('input', e => {
                    clearTimeout(tm);
                    tm = setTimeout(() => opts.onSearch(e.target.value.trim()), 300);
                });
            }
            ['modelUpdated', 'paginationChanged', 'rowDataUpdated', 'cellValueChanged'].forEach(ev => api.addEventListener(ev, () => { tries = 0; render(); }));
            let wasMobile = isMobile();
            window.addEventListener('resize', () => { const m = isMobile(); if (m && !wasMobile) render(); wasMobile = m; });
            setTimeout(render, 0);
            return { render };
        };
    </script>
</head>
<body class="flex flex-col antialiased text-slate-700 h-screen w-full relative">

    <nav class="flex-none px-4 sm:px-6 py-3 sm:py-4 flex items-center justify-between border-b border-slate-200 bg-white z-20 shadow-sm">
        <div class="flex items-center gap-4 min-w-0 mr-3">
            <div class="hidden sm:block p-2 bg-[#006B9F] rounded-lg shadow-md text-white">
                <i data-lucide="notebook-pen" class="w-6 h-6"></i>
            </div>
            <div class="min-w-0">
                <h2 class="text-base sm:text-lg font-bold text-slate-800 leading-tight truncate" id="header-title"><span class="sm:hidden">งาน PM</span><span class="hidden sm:inline">Preventive Maintenance</span></h2>
                <p class="hidden sm:block text-xs text-slate-500 mt-1" id="header-subtitle">ติดตามและตรวจสอบแผนการบำรุงรักษา</p>
            </div>
        </div>
        <!-- สลับโหมด: หน้างาน (ช่าง) / จัดการแผน (ผู้วางแผน) -->
        <?php if ($pmCanManage): /* ช่างมีโหมดเดียว => ไม่ต้องแสดงตัวสลับโหมด */ ?>
        <div id="pm-mode" class="pm-mode" role="tablist" aria-label="โหมดการใช้งาน">
            <button type="button" data-mode="field" onclick="switchPmMode('field')" role="tab">
                <i data-lucide="hard-hat" class="w-4 h-4"></i><span>หน้างาน</span>
            </button>
            <button type="button" data-mode="manage" onclick="switchPmMode('manage')" role="tab">
                <i data-lucide="settings-2" class="w-4 h-4"></i><span>จัดการแผน</span>
            </button>
        </div>
        <?php endif; ?>
    </nav>

    <div class="flex-none bg-white border-b border-slate-200 px-2 sm:px-6 z-10 shadow-sm relative">
        <!-- แท็บของโหมดที่เลือก (data-mode) — ซ่อนแท็บของอีกโหมดใน switchTab -->
        <ul id="pm-tabs" class="flex gap-5 sm:gap-8 px-2 sm:px-0 overflow-x-auto hide-scrollbar">
            <li data-mode="field">
                <button onclick="switchTab('daily')" class="nav-item flex items-center gap-2 py-3.5 text-sm whitespace-nowrap outline-none">
                    <i data-lucide="list-checks" class="w-4 h-4"></i> งานที่ต้องทำ<?php echo pmtb_badge('todo', $pmBadges['todo'], 'bg-red-500'); ?>
                </button>
            </li>
            <li data-mode="field">
                <button onclick="switchTab('dashboard')" class="nav-item flex items-center gap-2 py-3.5 text-sm whitespace-nowrap outline-none">
                    <i data-lucide="calendar" class="w-4 h-4"></i> ปฏิทิน
                </button>
            </li>
            <?php if ($pmCanApprove): ?>
            <li data-mode="field">
                <button onclick="switchTab('approve')" class="nav-item flex items-center gap-2 py-3.5 text-sm whitespace-nowrap outline-none">
                    <i data-lucide="badge-check" class="w-4 h-4"></i> ตรวจรับ PM<?php echo pmtb_badge('approve', $pmBadges['approve'], 'bg-emerald-600'); ?>
                </button>
            </li>
            <?php endif; ?>
            <?php if ($pmCanEvaluate): ?>
            <li data-mode="field">
                <button onclick="switchTab('evaluate')" class="nav-item flex items-center gap-2 py-3.5 text-sm whitespace-nowrap outline-none">
                    <i data-lucide="star" class="w-4 h-4"></i> ประเมิน PM<?php echo pmtb_badge('evaluate', $pmBadges['evaluate'], 'bg-amber-500'); ?>
                </button>
            </li>
            <?php endif; ?>
            <?php if ($pmCanManage): ?>
            <li data-mode="manage">
                <button onclick="switchTab('schedule')" class="nav-item flex items-center gap-2 py-3.5 text-sm whitespace-nowrap outline-none">
                    <i data-lucide="table-2" class="w-4 h-4"></i> ตารางแผน PM
                </button>
            </li>
            <li data-mode="manage">
                <button onclick="switchTab('plan')" class="nav-item flex items-center gap-2 py-3.5 text-sm whitespace-nowrap outline-none">
                    <i data-lucide="clipboard-list" class="w-4 h-4"></i> จัดการแผน PM
                </button>
            </li>
            <li data-mode="manage">
                <button onclick="switchTab('checksheet')" class="nav-item flex items-center gap-2 py-3.5 text-sm whitespace-nowrap outline-none">
                    <i data-lucide="file-spreadsheet" class="w-4 h-4"></i> สร้างเช็คชีต
                </button>
            </li>
            <li data-mode="manage">
                <button onclick="switchTab('import')" class="nav-item flex items-center gap-2 py-3.5 text-sm whitespace-nowrap outline-none">
                    <i data-lucide="file-up" class="w-4 h-4"></i> นำเข้าแผนจาก Excel
                </button>
            </li>
            <li data-mode="manage">
                <button onclick="switchTab('postpone')" class="nav-item flex items-center gap-2 py-3.5 text-sm whitespace-nowrap outline-none">
                    <i data-lucide="calendar-clock" class="w-4 h-4"></i> เลื่อนแผน PM
                </button>
            </li>
            <li data-mode="manage">
                <button onclick="switchTab('holiday')" class="nav-item flex items-center gap-2 py-3.5 text-sm whitespace-nowrap outline-none">
                    <i data-lucide="calendar-days" class="w-4 h-4"></i> จัดการวันหยุด
                </button>
            </li>
            <li data-mode="manage">
                <button onclick="switchTab('report')" class="nav-item flex items-center gap-2 py-3.5 text-sm whitespace-nowrap outline-none">
                    <i data-lucide="file-bar-chart" class="w-4 h-4"></i> รายงาน PM
                </button>
            </li>
            <?php if (($_SESSION['sess_user_level_es'] ?? '') === 'super_admin'): ?>
            <li data-mode="manage">
                <button onclick="switchTab('revisions')" class="nav-item flex items-center gap-2 py-3.5 text-sm whitespace-nowrap outline-none">
                    <i data-lucide="history" class="w-4 h-4"></i> ประวัติการแก้ไข
                </button>
            </li>
            <?php endif; ?>
            <?php endif; ?>
        </ul>
        <!-- มือถือ: เงาจางขอบขวา บอกว่ายังมีแท็บให้เลื่อนดู -->
        <span id="pm-tabs-fade" class="pointer-events-none absolute right-0 top-0 bottom-0 w-10 bg-gradient-to-l from-white to-transparent"></span>
    </div>

    <div class="flex-1 flex flex-col overflow-hidden bg-[var(--color-bg-light)]">
        <main class="flex-1 overflow-y-auto px-2 sm:px-4 pt-3 sm:pt-4 pb-4 relative">
            <?php include 'pm_dashboard.php'; ?>
            <?php if ($pmCanApprove) include 'pm_approve.php'; ?>
            <?php if ($pmCanEvaluate) include 'pm_evaluate.php'; ?>
            <?php include 'pm_daily.php'; ?>
            <?php include 'pm_postpone.php'; ?>
            <?php include 'pm_plan.php'; ?>
            <?php include 'pm_checksheet.php'; ?>
            <?php include 'pm_holiday.php'; ?>
            <?php include 'pm_import.php'; ?>
            <?php include 'pm_schedule.php'; ?>
            <?php if ($pmCanManage) include 'pm_report.php'; ?>
            <?php if (($_SESSION['sess_user_level_es'] ?? '') === 'super_admin') include 'pm_revisions.php'; ?>
        </main>
    </div>

    <div id="drawer-overlay" class="fixed inset-0 bg-slate-900/40 z-[60] hidden transition-opacity duration-300 opacity-0 backdrop-blur-sm" onclick="closePlanDrawer()"></div>
    
    <div id="plan-drawer" class="fixed top-0 right-0 h-full w-full max-w-md bg-white shadow-2xl z-[70] transform translate-x-full transition-transform duration-300 flex flex-col">
        <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200 bg-slate-50">
            <h3 class="text-lg font-bold text-slate-800" id="drawer-title">สร้างแผน PM ใหม่</h3>
            <button type="button" title="ปิด" aria-label="ปิด" onclick="closePlanDrawer()" class="p-2 text-slate-400 hover:text-slate-600 hover:bg-slate-200 rounded-full transition-colors">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>
        
        <div class="flex-1 overflow-y-auto p-6">
            <form id="plan-form" onsubmit="window.handlePlanSubmit(event)" class="space-y-4">
                <input type="hidden" id="plan-id" value="">
                
                <div>
                    <label class="block text-[13px] font-medium text-slate-700 mb-1.5">เลือกอาคาร</label>
                    <select id="plan-building" required class="w-full border border-slate-300 rounded-lg py-2.5 px-3 text-sm focus:ring-2 focus:ring-sky-500 outline-none transition-shadow">
                        <option value="">-- เลือกอาคาร --</option>
                        <option value="อาคาร A">อาคาร A (สำนักงาน)</option>
                        <option value="อาคาร B">อาคาร B (โรงงานผลิต)</option>
                        <option value="อาคาร C">อาคาร C (คลังสินค้า)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[13px] font-medium text-slate-700 mb-1.5">เลือกเครื่องจักร/อุปกรณ์</label>
                    <select id="plan-machine" required class="w-full border border-slate-300 rounded-lg py-2.5 px-3 text-sm focus:ring-2 focus:ring-sky-500 outline-none transition-shadow">
                        <option value="">-- เลือกเครื่องจักร --</option>
                        <option value="AHU-01 (แอร์รวม)">AHU-01 (แอร์รวม)</option>
                        <option value="Chiller-01 (ระบบทำความเย็น)">Chiller-01 (ระบบทำความเย็น)</option>
                        <option value="Air Compressor #1">Air Compressor #1</option>
                        <option value="Generator-01">Generator-01 (เครื่องปั่นไฟ)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[13px] font-medium text-slate-700 mb-1.5">เช็คชีตที่ใช้ (Checksheet)</label>
                    <select id="plan-form-select" required class="w-full border border-slate-300 rounded-lg py-2.5 px-3 text-sm focus:ring-2 focus:ring-sky-500 outline-none transition-shadow">
                        <option value="">-- เลือกรูปแบบฟอร์ม --</option>
                    </select>
                </div>
                <div class="pt-4 mt-2 border-t border-slate-100">
                    <label class="block text-[13px] font-medium text-slate-700 mb-1.5">ประเภทความถี่</label>
                    <select id="plan-type" class="w-full border border-slate-300 rounded-lg py-2.5 px-3 text-sm focus:ring-2 focus:ring-sky-500 outline-none mb-4 transition-shadow">
                        <option value="Time-based">ตามระยะเวลา (Time-based)</option>
                        <option value="Usage-based">ตามชั่วโมงการทำงาน (Usage-based)</option>
                    </select>

                    <label class="block text-[13px] font-medium text-slate-700 mb-1.5">กำหนดรอบ (ความถี่)</label>
                    <div class="flex gap-2 mb-4">
                        <input type="number" id="plan-cycle-num" value="1" min="1" required class="w-24 border border-slate-300 rounded-lg py-2.5 px-3 text-sm text-center focus:ring-2 focus:ring-sky-500 outline-none transition-shadow">
                        <select id="plan-cycle-unit" class="flex-1 border border-slate-300 rounded-lg py-2.5 px-3 text-sm focus:ring-2 focus:ring-sky-500 outline-none transition-shadow">
                            <option value="เดือน">เดือน</option>
                            <option value="วัน">วัน</option>
                            <option value="ปี">ปี</option>
                        </select>
                    </div>

                    <label class="block text-[13px] font-medium text-slate-700 mb-1.5">วันที่เริ่มแผน (Start Date)</label>
                    <input type="date" id="plan-date" required class="w-full border border-slate-300 rounded-lg py-2.5 px-3 text-sm focus:ring-2 focus:ring-sky-500 outline-none transition-shadow mb-4">

                    <label class="block text-[13px] font-medium text-slate-700 mb-1.5">ผู้รับผิดชอบ (Assignees)</label>
                    <div class="mb-4">
                        <select id="plan-assignees" multiple required class="w-full text-sm">
                            <option value="สมชาย ช่างยนต์">สมชาย ช่างยนต์</option>
                            <option value="วิชัย การไฟฟ้า">วิชัย การไฟฟ้า</option>
                            <option value="มานะ ซ่อมบำรุง">มานะ ซ่อมบำรุง</option>
                            <option value="ทีม Outsource">ทีม Outsource</option>
                        </select>
                    </div>

                    <label class="block text-[13px] font-medium text-slate-700 mb-1.5">การจัดการเมื่อตรงวันหยุด</label>
                    <select id="plan-holiday-action" class="w-full border border-slate-300 rounded-lg py-2.5 px-3 text-sm focus:ring-2 focus:ring-sky-500 outline-none transition-shadow">
                        <option value="เลื่อนไป 1 วัน">เลื่อนไป 1 วันทำการถัดไป</option>
                        <option value="ทำก่อน 1 วัน">เลื่อนมาทำก่อน 1 วันทำการ</option>
                        <option value="ข้าม (หยุดทำ)">ข้ามไปรอบถัดไป</option>
                        <option value="ไม่หยุดทำ (ทำตามปกติ)">ไม่หยุดทำ</option>
                    </select>
                </div>
            </form>
        </div>
        
        <div class="p-5 border-t border-slate-200 bg-white flex justify-end gap-3 shadow-[0_-4px_6px_-1px_rgba(0,0,0,0.05)]">
            <button type="button" onclick="closePlanDrawer()" class="px-5 py-2.5 border border-slate-300 rounded-lg text-slate-700 font-medium hover:bg-slate-50 transition-colors text-sm">ยกเลิก</button>
            <button type="submit" form="plan-form" class="btn-gradient px-5 py-2.5 rounded-lg text-white font-medium text-sm flex items-center gap-2">
                <i data-lucide="save" class="w-4 h-4"></i> บันทึกแผน
            </button>
        </div>
    </div>

    <script>
        window.checksheetTemplates = [];
        window.pmPlans = [];
        window.pmHistory = [];
        window.holidays = [];

        window.calendar = null;
        window.hotChecksheet = null;
        window.checksheetGridOptions = null;
        window.assigneesChoiceInstance = null;

        lucide.createIcons();

        // ---------- โหมด หน้างาน (ช่าง) / จัดการแผน (ผู้วางแผน) ----------
        const PM_MODE_DEFAULT = { field: 'daily', manage: 'schedule' };
        // ช่าง: เปิดแท็บของโหมดจัดการแผนไม่ได้ (แท็บที่จำไว้ / ลิงก์จากคู่มือ => ไปงานที่ต้องทำแทน)
        const PM_CAN_MANAGE = <?php echo $pmCanManage ? 'true' : 'false'; ?>;
        const PM_CAN_EVALUATE = <?php echo $pmCanEvaluate ? 'true' : 'false'; ?>;
        const PM_CAN_APPROVE = <?php echo $pmCanApprove ? 'true' : 'false'; ?>;
        // ตัวเลขบนแท็บ (handle_pm_badges.php) — เรียกหลังปิดใบงาน/หน้าต่างบันทึก ตรวจรับ ประเมิน
        window.pmRefreshBadges = async function () {
            let r;
            try { r = await (await fetch('handle_pm_badges.php', { cache: 'no-store' })).json(); } catch (e) { return; }
            if (!r || !r.success) return;
            document.querySelectorAll('[data-badge]').forEach(b => {
                const n = +r[b.dataset.badge] || 0;
                b.textContent = n > 99 ? '99+' : n;
                b.classList.toggle('hidden', !n);
            });
        };
        const PM_MANAGE_TABS = ['schedule', 'plan', 'checksheet', 'import', 'postpone', 'holiday', 'report', 'revisions'];
        const pmModeOf = tabId => document.querySelector(`#pm-tabs li button[onclick*="'${tabId}'"]`)?.closest('li').dataset.mode || 'field';
        const pmLastTabs = () => { try { return JSON.parse(localStorage.getItem('pmModeTabs')) || {}; } catch (e) { return {}; } };

        function applyPmMode(mode) {
            document.querySelectorAll('#pm-mode button').forEach(b => {
                const on = b.dataset.mode === mode;
                b.classList.toggle('on', on);
                b.setAttribute('aria-selected', on ? 'true' : 'false');
            });
            document.querySelectorAll('#pm-tabs li').forEach(li => li.classList.toggle('hidden', li.dataset.mode !== mode));
            // จำนวนแท็บเปลี่ยน => คำนวณเงาจางขอบขวาใหม่
            document.getElementById('pm-tabs')?.dispatchEvent(new Event('scroll'));
            document.getElementById('header-subtitle').textContent = mode === 'manage'
                ? 'ตั้งค่าเช็คชีต วางแผน และติดตามภาพรวมการบำรุงรักษา'
                : 'งาน PM ที่ต้องทำ และบันทึกผลการปฏิบัติงาน';
        }

        // กดสลับโหมด => กลับไปแท็บล่าสุดของโหมดนั้น
        window.switchPmMode = function(mode) {
            const last = pmLastTabs()[mode];
            window.switchTab(last && pmModeOf(last) === mode ? last : PM_MODE_DEFAULT[mode]);
        };

        // กล่อง "ไม่มีข้อมูล" (data-fit-empty) สูงพอดีจอ — ยืดลงถึงขอบล่างของพื้นที่เลื่อน ข้อความอยู่กลางกล่อง (แท็บงานที่ต้องทำ / ประเมิน PM)
        window.pmFitEmpty = function (el) {
            const main = el && el.closest('main'), tab = el && el.closest('.tab-content');
            if (!main || !tab || !el.offsetParent) return;   // แท็บซ่อนอยู่ => วัดตอนเปิดแท็บ
            el.style.minHeight = '';
            const mr = main.getBoundingClientRect();
            const free = mr.top + main.clientHeight - parseFloat(getComputedStyle(main).paddingBottom) - (tab.getBoundingClientRect().bottom + main.scrollTop);
            el.style.minHeight = Math.max(160, el.offsetHeight + free) + 'px';
        };
        window.addEventListener('resize', () => document.querySelectorAll('[data-fit-empty]').forEach(window.pmFitEmpty));

        window.switchTab = function(tabId, opts) {
            if (!document.getElementById('tab-' + tabId)) tabId = PM_MODE_DEFAULT.field;
            if (!PM_CAN_MANAGE && PM_MANAGE_TABS.includes(tabId)) tabId = PM_MODE_DEFAULT.field;
            if (!PM_CAN_EVALUATE && tabId === 'evaluate') tabId = PM_MODE_DEFAULT.field;   // ไม่ใช่ผู้ประเมิน => งานที่ต้องทำ
            if (!PM_CAN_APPROVE && tabId === 'approve') tabId = PM_MODE_DEFAULT.field;     // ไม่ใช่ผู้ตรวจรับ / หน่วยงานไม่ได้เปิด
            const mode = pmModeOf(tabId);
            applyPmMode(mode);
            const lastTabs = pmLastTabs();
            lastTabs[mode] = tabId;
            try { localStorage.setItem('pmModeTabs', JSON.stringify(lastTabs)); } catch (e) { /* โหมดส่วนตัว: ไม่จำค่า */ }

            document.querySelectorAll('.tab-content').forEach(tab => tab.classList.add('hidden'));
            document.querySelectorAll('.nav-item').forEach(btn => btn.classList.remove('active'));

            const targetTab = document.getElementById('tab-' + tabId);
            if(targetTab) targetTab.classList.remove('hidden');

            const activeBtn = document.querySelector(`button[onclick*="'${tabId}'"]`);
            if (activeBtn) {
                activeBtn.classList.add('active');
                // มือถือ: เลื่อนแถบแท็บให้เห็นแท็บที่เลือก
                const ul = document.getElementById('pm-tabs');
                if (ul) ul.scrollTo({ left: activeBtn.offsetLeft - (ul.clientWidth - activeBtn.offsetWidth) / 2, behavior: 'smooth' });
            }

            localStorage.setItem('activePMTab', tabId);
            if (targetTab) targetTab.querySelectorAll('[data-fit-empty]').forEach(window.pmFitEmpty);   // วาดไว้ตอนแท็บซ่อน => วัดใหม่

            // เปิดครั้งแรก => โค้ดเริ่มต้นของแท็บโหลดข้อมูลเอง ไม่ต้องรีเฟรชซ้ำด้านล่าง
            if (window.pmRunLazy(tabId) && ['dashboard', 'postpone'].includes(tabId)) return;

            if (tabId === 'dashboard') {
                if (window.calendar) {
                    window.calendar.updateSize();
                    if (typeof window.refreshCalendarEvents === 'function') window.refreshCalendarEvents();
                }
            } else if (tabId === 'postpone') {
                if (typeof window.fetchPostponeData === 'function') {
                    window.fetchPostponeData(); 
                }
                
                setTimeout(() => {
                    if (window.hotInstance) {
                        window.hotInstance.render();
                    }
                }, 100);
            } else if (tabId === 'feedback') {
                // เพิ่มเงื่อนไขนี้เข้าไป
                if (typeof window.initFeedbackTab === 'function') {
                    window.initFeedbackTab();
                }
            } else if (tabId === 'evaluate') {
                if (typeof window.reloadEvaluateTab === 'function') window.reloadEvaluateTab();
            } else if (tabId === 'approve') {
                if (typeof window.reloadApproveTab === 'function') window.reloadApproveTab();
            } else if (tabId === 'daily') {
                if (typeof window.initDailyTab === 'function') {
                    window.initDailyTab(opts);
                }
            } else if (tabId === 'schedule') {
                if (typeof window.initScheduleTab === 'function') {
                    window.initScheduleTab();
                }
            }
        }

        // ---------- แผงซ้าย (ตัวกรอง/ตัวจัดการ) พับได้บนจอใหญ่ — จำสถานะแยกแต่ละแท็บ ----------
        const PM_PANEL_KEY = 'pmPanelCollapsed';
        const pmPanelState = () => { try { return JSON.parse(localStorage.getItem(PM_PANEL_KEY)) || {}; } catch (e) { return {}; } };

        window.togglePmPanel = function(tabId, collapse) {
            const tab = document.getElementById('tab-' + tabId);
            if (!tab) return;
            const on = collapse ?? !tab.classList.contains('pm-collapsed');
            tab.classList.toggle('pm-collapsed', on);
            const state = pmPanelState();
            state[tabId] = on;
            try { localStorage.setItem(PM_PANEL_KEY, JSON.stringify(state)); } catch (e) { /* โหมดส่วนตัว: ไม่จำสถานะ */ }
            // พื้นที่เปลี่ยน => ให้ปฏิทิน/ตารางในแท็บคำนวณขนาดใหม่
            requestAnimationFrame(() => {
                window.dispatchEvent(new Event('resize'));
                if (tabId === 'dashboard' && window.calendar) window.calendar.updateSize();
            });
        };

        Object.entries(pmPanelState()).forEach(([tabId, on]) => {
            document.getElementById('tab-' + tabId)?.classList.toggle('pm-collapsed', !!on);
        });

        (function () {
            const ul = document.getElementById('pm-tabs'), fade = document.getElementById('pm-tabs-fade');
            if (!ul || !fade) return;
            const upd = () => { fade.style.opacity = ul.scrollLeft + ul.clientWidth >= ul.scrollWidth - 4 ? '0' : '1'; };
            ul.addEventListener('scroll', upd, { passive: true });
            window.addEventListener('resize', upd);
            setTimeout(upd, 0);
        })();

        document.addEventListener('DOMContentLoaded', () => {
            // เข้าเมนูใหม่ (หรือจากการแจ้งเตือน) => หน้างาน > งานที่ต้องทำ, ลิงก์จากคู่มือกำหนด activePMTab ไว้
            const savedTab = localStorage.getItem('activePMTab') || PM_MODE_DEFAULT.field;
            
            // ตัวเลือกจากการ์ดหน้าหลัก (เช่น { filter: 'overdue' }) ใช้ครั้งเดียว
            let tabOpts;
            try { tabOpts = JSON.parse(localStorage.getItem('pmTabOpts') || 'null') || undefined; localStorage.removeItem('pmTabOpts'); } catch (e) { tabOpts = undefined; }

            // เปิดจากแจ้งเตือน PM (?pm_date=YYYY-MM-DD) => หน้างาน > งานที่ต้องทำ ของวันที่กำหนดทำ
            const pmDate = new URLSearchParams(window.location.search).get('pm_date') || '';
            if (/^\d{4}-\d{2}-\d{2}$/.test(pmDate)) {
                window.switchTab('daily', Object.assign({}, tabOpts, { date: pmDate }));
                return;
            }

            // สลับไปยังแท็บที่เคยเปิดไว้
            window.switchTab(savedTab, tabOpts);
        });

        window.openPlanDrawer = function() {
            document.getElementById('drawer-overlay').classList.remove('hidden');
            setTimeout(() => {
                document.getElementById('drawer-overlay').classList.remove('opacity-0');
                document.getElementById('plan-drawer').classList.remove('translate-x-full');
            }, 10);
        }

        window.closePlanDrawer = function() {
            document.getElementById('plan-drawer').classList.add('translate-x-full');
            document.getElementById('drawer-overlay').classList.add('opacity-0');
            setTimeout(() => {
                document.getElementById('drawer-overlay').classList.add('hidden');
            }, 300);
            
            const form = document.getElementById('plan-form');
            if(form) form.reset();
            document.getElementById('plan-id').value = '';
            document.getElementById('drawer-title').innerText = 'สร้างแผน PM ใหม่';
            if(window.assigneesChoiceInstance) {
                window.assigneesChoiceInstance.removeActiveItems();
            }
        }

        window.formatDate = function(dateStr, showTime = true) {
            if (!dateStr || dateStr === '0000-00-00' || dateStr === '0000-00-00 00:00:00') return '-';
            
            const d = new Date(dateStr);
            if (isNaN(d.getTime())) return dateStr;

            const datePart = d.toLocaleDateString('th-TH', {
                day: 'numeric',
                month: 'short',
                year: 'numeric'
            });

            if (!showTime) {
                return datePart;
            }

            const hours = String(d.getHours()).padStart(2, '0');
            const minutes = String(d.getMinutes()).padStart(2, '0');

            return `${datePart}, ${hours}:${minutes} น.`;
        };

        // หน้าทำงานของช่าง (ใบงาน PM / บันทึกพร้อมกันหลายเครื่อง): เปิดเป็น dialog บนหน้านี้ แทนหน้าต่างใหม่
        //  สร้าง iframe ใหม่ทุกครั้ง/ลบทิ้งตอนปิด (ไม่ทิ้งประวัติ back ของ iframe ไว้) · ปุ่มย้อนกลับของมือถือ = ปิด dialog
        (function () {
            let dlg = null, ignorePop = false;
            // หน้าก่อนหน้า (เช่น รายการเครื่องของวัน) — ใบงานแสดงปุ่ม "กลับ" เมื่อมี และหลังบันทึกสำเร็จจะกลับไปหน้านั้น
            let dlgBack = null;
            window.pmDialogBack = () => (dlgBack ? { label: dlgBack.label || 'กลับ' } : null);
            const frameWin = () => { try { return dlg.querySelector('iframe').contentWindow; } catch (e) { return null; } };
            const busy = () => { try { const w = frameWin(); return !!(w.pmBatchBusy && w.pmBatchBusy()); } catch (e) { return false; } };
            // หน้าข้างในมีข้อมูลที่กรอกแต่ยังไม่บันทึก (ใบงาน PM) — หน้าบันทึกพร้อมกันเก็บร่างเองจึงไม่ถาม
            const dirty = () => { try { const w = frameWin(); return !!(w.pmDirty && w.pmDirty()); } catch (e) { return false; } };
            const confirmLeave = () => Swal.fire({ icon: 'warning', title: 'ปิดใบงาน?', text: 'ข้อมูลที่กรอกไว้ยังไม่ได้บันทึก ถ้าปิดจะหายไป',
                showCancelButton: true, confirmButtonText: 'ปิดเลย', cancelButtonText: 'กลับไปกรอกต่อ', confirmButtonColor: '#dc2626', reverseButtons: true }).then(r => r.isConfirmed);
            const isOpen = () => !!dlg;
            function teardown(goBack) {
                dlg.remove(); dlg = null;
                const back = dlgBack; dlgBack = null;
                document.body.style.overflow = '';
                // ข้อมูลอาจเปลี่ยน => โหลดปฏิทิน / งานที่ต้องทำใหม่
                if (window.calendar && typeof window.refreshCalendarEvents === 'function') window.refreshCalendarEvents();
                window.dispatchEvent(new CustomEvent('pm:batch-closed'));
                window.pmRefreshBadges();
                if (goBack && back && typeof back.fn === 'function') setTimeout(back.fn, 0);
            }
            // opts.back = { fn, label } หน้าที่จะกลับไป (กดปุ่มกลับในใบงาน / บันทึกสำเร็จ)
            window.openPmDialog = function (url, label, opts) {
                if (dlg) return;
                dlgBack = (opts && opts.back) || null;
                dlg = document.createElement('div');
                dlg.className = 'fixed inset-0 z-[1000] bg-slate-900/50 flex items-center justify-center sm:p-4';
                dlg.setAttribute('role', 'dialog'); dlg.setAttribute('aria-modal', 'true'); dlg.setAttribute('aria-label', label || 'งาน PM');
                dlg.innerHTML = '<div class="w-full h-full sm:h-[94vh] sm:max-w-4xl sm:rounded-2xl overflow-hidden bg-white shadow-2xl"><iframe class="w-full h-full border-0 block" allow="camera"></iframe></div>';
                dlg.querySelector('iframe').src = url + (url.includes('?') ? '&' : '?') + 'embed=1';
                // คลิกพื้นหลังรอบกรอบ (นอกหน้าต่าง) = ปิด
                dlg.addEventListener('click', e => { if (e.target === dlg) window.closePmDialog(); });
                document.body.appendChild(dlg);
                document.body.style.overflow = 'hidden';
                try { history.pushState({ pmBatch: 1 }, ''); } catch (e) {}
            };
            window.openPmBatchDialog = (url, opts) => window.openPmDialog(url, 'บันทึกพร้อมกันหลายเครื่อง', opts);
            window.openPmWorksheetDialog = (planId, history, opts) => window.openPmDialog('pm_worksheet.php?plan_id=' + encodeURIComponent(planId) + (history ? '&mode=history' : ''), 'ใบงาน PM', opts);
            // force = ปิดโดยไม่ถาม (เช่น หลังบันทึกสำเร็จ)
            //  goBack = กลับไปหน้าก่อนหน้าหลังปิด (ปุ่ม "กลับ" ในใบงาน / บันทึกสำเร็จ)
            window.closePmBatchDialog = window.closePmDialog = async function (force, goBack) {
                if (!isOpen()) return;
                if (busy()) { Swal.fire({ icon: 'info', title: 'กำลังบันทึกข้อมูล', text: 'รอให้บันทึกเสร็จก่อนจึงปิดได้', confirmButtonColor: '#006b9f' }); return; }
                if (force !== true && dirty() && !(await confirmLeave())) return;
                if (!isOpen()) return;
                teardown(goBack === true);
                if (history.state && history.state.pmBatch) { ignorePop = true; history.back(); }
            };
            window.addEventListener('popstate', () => {
                if (ignorePop) { ignorePop = false; return; }
                if (!isOpen()) return;
                if (busy()) { try { history.pushState({ pmBatch: 1 }, ''); } catch (e) {} return; }
                if (dirty()) {   // ย้อนกลับแต่ยังไม่บันทึก => ถามก่อน (ยกเลิก = คงอยู่ในใบงาน)
                    try { history.pushState({ pmBatch: 1 }, ''); } catch (e) {}
                    window.closePmDialog();
                    return;
                }
                teardown();
            });
            document.addEventListener('keydown', e => { if (e.key === 'Escape' && isOpen() && !Swal.isVisible()) window.closePmDialog(); });
        })();
    </script>
</body>
</html>