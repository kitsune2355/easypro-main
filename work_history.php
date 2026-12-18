<?php 
@session_start();
include "config_ctrl/checksession.php"; 
?>
<!DOCTYPE html>
<html lang="th">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <?php include __DIR__ . "/config_ctrl/ux_head.php"; /* มือถือ: ไม่ซูมเอง (iOS) · วันที่ไทยใต้ช่องวันที่ · ตัวหนังสือขั้นต่ำ */ ?>
    <title>ประวัติงานช่าง | Technician Work History</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link
      href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap"
      rel="stylesheet"
    />
    <link rel="stylesheet" href="css/style.css" />
    <script src="https://cdn.tailwindcss.com/3.4.17"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2"></script>
    <script src="https://cdn.jsdelivr.net/npm/xlsx/dist/xlsx.full.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/exceljs@4.4.0/dist/exceljs.min.js"></script>
    <script src="https://unpkg.com/lucide@1.94.0/dist/umd/lucide.min.js"></script>
    <script src="js/search-select.js?v=<?php echo @filemtime(__DIR__ . '/js/search-select.js'); ?>"></script>   <!-- เลือกช่าง: พิมพ์ค้นหาชื่อได้ -->

    <script>
      tailwind.config = {
        theme: {
          extend: {
            fontFamily: { prompt: ["Prompt", "sans-serif"] },
            boxShadow: {
              soft: "0 16px 45px rgba(15, 23, 42, 0.10)",
              card: "0 8px 28px rgba(15, 23, 42, 0.08)",
            },
          },
        },
      };
    </script>
    <style>
      :root {
        --color-bg-light: #f0f4f8;
        --color-main-surface: rgba(255, 255, 255, 0.95);
        --color-border-glass: rgba(0, 0, 0, 0.1);
        --color-primary: #006b9f;
        --color-secondary: #04adff;
        --dark-blue: #004a6f;
        --color-text-dark: #333333;
        --color-placeholder: #777777;
        --shadow-glass: 0 8px 32px 0 rgba(0, 0, 0, 0.15);
      }

      * {
        font-family: "Prompt", "Kanit", "Noto Sans Thai", sans-serif;
      }
      body {
        background: var(--color-bg-light);
        color: var(--color-text-dark);
      }
      .glass-card {
        background: var(--color-main-surface) !important;
        border-color: var(--color-border-glass) !important;
        box-shadow: var(--shadow-glass) !important;
        backdrop-filter: blur(10px);
      }
      .hero-gradient {
        background: linear-gradient(
          135deg,
          var(--color-primary),
          var(--color-secondary),
          var(--dark-blue)
        );
      }
      .text-theme-primary {
        color: var(--color-primary) !important;
      }
      .border-theme {
        border-color: var(--color-border-glass) !important;
      }
      .bg-slate-950,
      .bg-indigo-600,
      .bg-indigo-500 {
        background-color: var(--color-primary) !important;
      }
      .text-indigo-700,
      .text-indigo-600,
      .text-indigo-500 {
        color: var(--color-primary) !important;
      }
      .border-indigo-200 {
        border-color: rgba(4, 173, 255, 0.35) !important;
      }

      .calendar-grid {
        display: grid;
        grid-template-columns: repeat(7, minmax(0, 1fr));
      }
      .calendar-day {
        min-height: 90px;
      }
      @media (max-width: 768px) {
        .calendar-day {
          min-height: 70px;
        }
      }

      .event-pill {
        transition: all 0.18s ease;
      }
      .event-pill:hover {
        transform: translateY(-1px);
        filter: brightness(0.98);
      }
      .scrollbar-thin::-webkit-scrollbar {
        width: 6px;
        height: 6px;
      }
      .scrollbar-thin::-webkit-scrollbar-thumb {
        background: #cbd5e1;
        border-radius: 999px;
      }
      .status-dot {
        width: 8px;
        height: 8px;
        border-radius: 999px;
        display: inline-block;
      }
      .swal2-popup {
        font-family: "Prompt", sans-serif !important;
        border-radius: 16px !important;
      }

      .tab-btn {
        transition: all 0.2s ease;
        border-bottom: 2px solid transparent;
        color: #64748b;
      }
      .tab-btn.active {
        background: transparent;
        color: var(--color-primary);
        border-color: var(--color-primary);
        font-weight: 600;
      }
      .tab-btn:not(.active):hover {
        background: #eef6fb;
        color: var(--color-primary);
      }
      .hide-scrollbar::-webkit-scrollbar {
        display: none;
      }
      .hide-scrollbar {
        -ms-overflow-style: none;
        scrollbar-width: none;
      }

      /* Custom Scrollbar */
      ::-webkit-scrollbar {
        width: 6px;
        height: 6px;
      }
      ::-webkit-scrollbar-track {
        background: transparent;
      }
      ::-webkit-scrollbar-thumb {
        background: #cbd5e1;
        border-radius: 10px;
      }
      ::-webkit-scrollbar-thumb:hover {
        background: #94a3b8;
      }

      .kanban-col {
        display: flex;
        flex-direction: column;
        max-height: calc(100vh - 240px);
        min-height: 500px;
      }
      .kanban-cards-container {
        flex: 1;
        overflow-y: auto;
        padding-right: 4px;
      }

      .fullscreen-panel:fullscreen {
        width: 100vw;
        height: 100vh;
        overflow: auto;
        background: #ffffff;
        border-radius: 0;
      }

      /* กราฟฝั่งขวา: ปุ่มสลับเมื่อพื้นที่เตี้ย + legend ของโดนัท */
      .wh-side-switch { display: flex; background: #f1f5f9; border-radius: 10px; padding: 3px; gap: 2px; flex: none; }
      .wh-side-switch button { flex: 1; height: 30px; border-radius: 8px; font-size: 12px; font-weight: 600; color: #64748b; white-space: nowrap; }
      .wh-side-switch button.on { background: #fff; color: var(--color-primary); box-shadow: 0 1px 2px rgba(15, 23, 42, .08); }
      #calSide.compact > #calSideSwitch { display: flex !important; }
      #calSide.compact > [data-side-card]:not(.side-on) { display: none !important; }
      #calSide.compact > [data-side-card] h2 { display: none; }   /* ชื่อกราฟอยู่บนปุ่มสลับแล้ว */
      #perfLegend li { display: flex; align-items: center; gap: 6px; min-width: 0; }
      #perfLegend .dot { width: 8px; height: 8px; border-radius: 999px; flex: none; }
      #perfLegend .lbl { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #475569; }
      #perfLegend .num { font-weight: 700; color: #0f172a; font-variant-numeric: tabular-nums; }
      #perfLegend .pct { width: 34px; text-align: right; color: #94a3b8; font-size: 11px; font-variant-numeric: tabular-nums; }
      #perfLegend li.zero { opacity: .45; }

      #techJobsCard.fullscreen-panel:fullscreen {
        display: flex;
        flex-direction: column;
      }
      #techJobsCard.fullscreen-panel:fullscreen #techJobsChartWrap {
        flex: 1;
        height: auto;
        min-height: 0;
      }
      
      /* Timeline CSS (Notion Style) */
      .timeline-container {
        display: flex;
        flex-direction: column;
        overflow: auto;
        border: 1px solid #e2e8f0;
        border-radius: 0.75rem;
        background: #fff;
        max-height: calc(100vh - 240px);
        min-height: 400px;
      }
      .fullscreen-panel:fullscreen .timeline-container {
        max-height: calc(100vh - 90px);
        min-height: 100%;
      }
      .timeline-container::-webkit-scrollbar {
        width: 8px;
        height: 8px;
      }
      .timeline-container::-webkit-scrollbar-track {
        background: transparent;
        border-radius: 8px;
      }
      .timeline-container::-webkit-scrollbar-thumb {
        background: #cbd5e1;
        border-radius: 8px;
      }
      .timeline-container::-webkit-scrollbar-thumb:hover {
        background: #94a3b8;
      }
      
      .timeline-header {
        display: flex;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        position: sticky;
        top: 0;
        z-index: 20;
        width: max-content; min-width: 100%;
      }
      .timeline-body {
        display: flex;
        flex-direction: column;
        width: max-content; min-width: 100%;
      }
      .timeline-row {
        display: flex;
        border-bottom: 1px solid #f1f5f9;
        min-height: 60px;
        width: max-content; min-width: 100%;
      }
      .timeline-row:last-child {
        border-bottom: none;
      }
      .timeline-sidebar {
        width: 200px;
        min-width: 200px;
        padding: 0.75rem;
        border-right: 1px solid #e2e8f0;
        background: #fff;
        position: sticky;
        left: 0;
        z-index: 10;
        display: flex;
        align-items: center;
        font-size: 0.75rem;
        font-weight: 600;
        color: #334155;
      }
      /* แถวที่งานซ้อนกันหลายชั้นจะสูงมาก — ชิดบนให้เห็นชื่อช่าง/วันที่เสมอ */
      .timeline-body .timeline-sidebar { align-items: flex-start; }
      .timeline-header .timeline-sidebar {
        background: #f8fafc;
        z-index: 30;
      }
      .timeline-content {
        flex: 1;
        position: relative;
        min-width: 800px; 
        background-image: linear-gradient(to right, #f1f5f9 1px, transparent 1px);
        background-size: calc(100% / 24) 100%; 
      }
      /* ช่วงพักงานบนแถบงาน: สีฟ้าอ่อนลายทาง (ต่างจากแถบฟ้าทึบของ "กำลังดำเนินการ") + ป้ายสาเหตุ */
      .tl-hold { position: absolute; top: 0; bottom: 0; z-index: 2; pointer-events: none;
        display: flex; align-items: center; gap: 3px; padding: 0 6px; overflow: hidden; white-space: nowrap;
        font-size: 0.62rem; font-weight: 700; color: #fff;
        background: repeating-linear-gradient(-45deg, #7dd3fc 0 5px, #e0f2fe 5px 10px);
        box-shadow: inset 2px 0 0 #0369a1, inset -2px 0 0 #0369a1; }
      .tl-hold-tag { background: #075985; border-radius: 4px; padding: 1px 5px; text-shadow: none; overflow: hidden; text-overflow: ellipsis; }
      .timeline-bar > .tl-label { position: relative; z-index: 1; overflow: hidden; text-overflow: ellipsis; }
      .tl-legend-hold { display: inline-block; width: 22px; height: 10px; border-radius: 3px; vertical-align: -1px;
        background: repeating-linear-gradient(-45deg, #7dd3fc 0 3px, #e0f2fe 3px 6px); }
      .timeline-bar {
        position: absolute;
        height: 28px;
        border-radius: 6px;
        padding: 4px 8px;
        font-size: 0.65rem;
        color: #fff;
        display: flex;
        align-items: center;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        cursor: pointer;
        transition: transform 0.15s;
        border: 1px solid #ffffff;
      }
      .timeline-bar:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        z-index: 5 !important;
      }
      .timeline-header-cell {
        flex: 1;
        text-align: center;
        padding: 0.5rem;
        font-size: 0.7rem;
        font-weight: 500;
        color: #64748b;
        border-right: 1px solid #f1f5f9;
        background: #f8fafc;
      }
      .timeline-header-cell:last-child {
        border-right: none;
      }
      .timeline-header-content {
        flex: 1;
        display: flex;
        min-width: 800px;
        background: #f8fafc;
      }

      /* ===== จอคอม (lg+): ทุกแท็บสูงพอดีจอ — หน้าไม่เลื่อน เลื่อนเฉพาะในกล่อง (ปฏิทิน / คอลัมน์ Kanban / ไทม์ไลน์) ===== */
      @media (min-width: 1024px) {
        #whMain { display: flex; flex-direction: column; overflow: hidden; }
        #whToolbar { flex: none; }
        #whTabs { flex: 1 1 auto; min-height: 0; display: flex; flex-direction: column; }
        #whTabs > .tab-panel:not(.hidden) { flex: 1 1 auto; min-height: 0; }
        /* ปฏิทิน: KPI + (ปฏิทิน | กราฟ 2 กล่อง) */
        #tab-calendar:not(.hidden) { display: flex; flex-direction: column; }
        #tab-calendar > #kpiCards { flex: none; }
        #calGrid { flex: 1 1 auto; min-height: 0; grid-template-rows: minmax(0, 1fr); }
        #calCard { display: flex; flex-direction: column; min-height: 0; }
        #calCard > div:first-child { flex: none; }
        #monthCalendarWrap:not(.hidden), #dayTimelineWrap:not(.hidden), #yearCalendarWrap:not(.hidden) { flex: 1 1 auto; min-height: 0; overflow-y: auto; }
        #monthCalendarWrap:not(.hidden) { display: flex; flex-direction: column; }
        #monthCalendar { flex: 1 1 0; min-height: 0; grid-auto-rows: minmax(46px, 1fr); }
        #monthCalendar .calendar-day { min-height: 0; padding: 6px; }
        #monthCalendar .calendar-day > div:first-child { margin-bottom: 2px; }
        #calSide { display: flex; flex-direction: column; min-height: 0; }
        #calSide > * { margin: 0 !important; }
        #calSide > * + * { margin-top: .75rem !important; }
        #perfCard, #techJobsCard { flex: 1 1 0; min-height: 0; display: flex; flex-direction: column; }
        #perfWrap, #techJobsChartWrap { flex: 1 1 auto; min-height: 120px; height: auto !important; position: relative; }
        /* Kanban: คอลัมน์สูงเต็มพื้นที่ เลื่อนการ์ดในคอลัมน์ */
        #tab-kanban > div { height: 100%; }
        #kanbanContainer { height: 100%; }
        #kanbanContainer .kanban-col { max-height: none; min-height: 0; height: 100%; }
        /* ไทม์ไลน์ */
        #timelineDailyPanel, #timelineTeamPanel { height: 100%; }
        #timelineDailyPanel > div:last-child, #timelineTeamPanel > div:last-child { min-height: 0; }
        #timelineDailyContainer, #timelineTeamContainer { flex: 1 1 auto; min-height: 0; max-height: none; }
      }

      /* ===== แถบเครื่องมือ / ชิปสถานะ ===== */
      .wh-icon-btn { width: 32px; height: 32px; display: inline-flex; align-items: center; justify-content: center; border-radius: 8px; border: 1px solid #e2e8f0; background: #fff; color: #475569; flex: none; }
      .wh-icon-btn:hover { background: #f8fafc; color: var(--color-primary); }
      .wh-icon-btn[aria-expanded="true"] { background: #eef6fb; color: var(--color-primary); border-color: rgba(0,107,159,.3); }
      .wh-seg { display: inline-flex; background: #f1f5f9; border-radius: 10px; padding: 3px; gap: 2px; flex: none; }
      .wh-seg .view-btn { padding: 4px 12px; border-radius: 8px; font-size: 12.5px; font-weight: 600; color: #64748b; white-space: nowrap; }
      .wh-seg .view-btn.on { background: #fff; color: var(--color-primary); box-shadow: 0 1px 2px rgba(15,23,42,.12); }
      .wh-input { height: 32px; border: 1px solid #e2e8f0; border-radius: 8px; background: #fff; padding: 0 10px; font-size: 12.5px; color: #334155; outline: none; min-width: 0; }
      .wh-input:focus { border-color: var(--color-primary); box-shadow: 0 0 0 3px rgba(0,107,159,.12); }
      .wh-chip { flex: none; display: inline-flex; align-items: center; gap: 6px; padding: 4px 11px; border-radius: 999px; border: 1px solid #e2e8f0; background: #fff; font-size: 12px; font-weight: 600; color: #475569; white-space: nowrap; }
      .wh-chip b { font-weight: 700; color: #0f172a; }
      .wh-chip:hover { border-color: #cbd5e1; }
      .wh-chip.on { background: #0f3d55; border-color: #0f3d55; color: #fff; }
      .wh-chip.on b { color: #fff; }
      /* KPI: มือถือเลื่อนแนวนอน / จอใหญ่ 5 ช่อง */
      .wh-kpis { display: flex; gap: 10px; overflow-x: auto; scrollbar-width: none; margin: 0 -2px; padding: 0 2px 2px; }
      .wh-kpis::-webkit-scrollbar { display: none; }
      .wh-kpis > * { flex: 0 0 150px; }
      @media (min-width: 768px) { .wh-kpis { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); overflow: visible; } .wh-kpis > * { flex: none; } }
      /* ปฏิทินเดือน: มือถือแสดงจุดสถานะแทนชื่องาน */
      .cal-dot { width: 6px; height: 6px; border-radius: 999px; display: inline-block; }
      .calendar-day.is-today { background: #f0f9ff !important; }
      .calendar-day.is-weekend .cal-num { color: #e11d48; }
      /* Kanban มือถือ: เลือกดูทีละสถานะ */
      .kb-switch { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 4px; background: #f1f5f9; border-radius: 10px; padding: 3px; margin-bottom: 10px; }
      .kb-switch button { padding: 6px 2px; border-radius: 8px; font-size: 11.5px; font-weight: 600; color: #64748b; line-height: 1.2; }
      .kb-switch button b { display: block; font-size: 14px; }
      .kb-switch button.on { background: #fff; box-shadow: 0 1px 2px rgba(15,23,42,.12); }
      @media (max-width: 639.98px) {
        .kanban-col { max-height: none; min-height: 0; }
        .kanban-col.kb-off { display: none; }
        .kanban-col > div:first-child { display: none; }   /* หัวคอลัมน์ซ้ำกับปุ่มเลือก */
      }
      /* ไทม์ไลน์: วันนี้ / เส้นเวลาปัจจุบัน / วันหยุดสุดสัปดาห์ */
      .timeline-row.is-today .timeline-sidebar { background: #f0f9ff; color: var(--color-primary); box-shadow: inset 3px 0 0 var(--color-primary); }
      .timeline-row.is-today .timeline-content { background-color: #f8fcff; }
      .timeline-now { position: absolute; top: 0; bottom: 0; width: 2px; background: #ef4444; z-index: 4; pointer-events: none; }
      .timeline-now::before { content: ""; position: absolute; top: -3px; left: -3px; width: 8px; height: 8px; border-radius: 50%; background: #ef4444; }
      .timeline-header-cell.is-today { background: #e0f2fe; color: var(--color-primary); font-weight: 700; }
      .timeline-header-cell.is-weekend { color: #e11d48; }
      .tl-day-col { position: absolute; top: 0; bottom: 0; pointer-events: none; }
      .tl-day-col.is-today { background: rgba(14,165,233,.07); }
      .tl-day-col.is-weekend { background: rgba(241,245,249,.7); }
      @media (max-width: 639.98px) {
        .timeline-sidebar { width: 104px; min-width: 104px; padding: .5rem; }
        .timeline-container { max-height: calc(100vh - 290px); }
      }

      /* ไทม์ไลน์แบบสลับแกน: เวลา/วันที่อยู่ด้านซ้าย — วันที่/ช่างเป็นหัวคอลัมน์ */
      .tlv { width: max-content; min-width: 100%; flex: none; }
      .tlv-row { display: flex; }
      .tlv-head { position: sticky; top: 0; z-index: 20; background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
      .tlv-axis { flex: none; width: var(--axis); position: sticky; left: 0; z-index: 10; background: #fff; border-right: 1px solid #e2e8f0; font-size: .7rem; font-weight: 500; color: #64748b; }
      .tlv-head .tlv-axis { z-index: 30; background: #f8fafc; padding: .6rem .5rem; font-size: .75rem; font-weight: 600; color: #334155; display: flex; align-items: center; justify-content: center; text-align: center; }
      .tlv-tick { border-top: 1px solid #f1f5f9; padding: 2px 6px; text-align: right; white-space: nowrap; overflow: hidden; line-height: 1.2; box-sizing: border-box; }
      .tlv-tick:first-child { border-top: 0; }
      .tlv-tick.is-weekend { color: #e11d48; }
      .tlv-tick.is-today { background: #e0f2fe; color: var(--color-primary); font-weight: 700; }
      .tlv-col { flex: 1 0 var(--w); min-width: var(--w); border-right: 1px solid #e2e8f0; box-sizing: border-box; }
      .tlv-col:last-child { border-right: 0; }
      .tlv-head .tlv-col { padding: .45rem .5rem; font-size: .75rem; font-weight: 600; color: #334155; }
      .tlv-head .tlv-col.is-today { background: #e0f2fe; color: var(--color-primary); box-shadow: inset 0 3px 0 var(--color-primary); }
      .tlv-col-name { position: sticky; left: calc(var(--axis) + .5rem); display: inline-flex; align-items: center; gap: 6px; max-width: calc(var(--w) - 1rem); min-width: 0; }
      .tlv-body .tlv-col.is-today { background-color: #f8fcff; }
      .tlv-grid { position: relative; background-image: linear-gradient(to bottom, #f1f5f9 1px, transparent 1px); }
      .tlv .timeline-bar { height: auto; align-items: flex-start; white-space: normal; padding: 4px 6px; overflow: hidden; overflow: clip; box-sizing: border-box; }
      .tlv .timeline-bar:hover { transform: translateX(2px); }
      .tlv .timeline-bar > .tl-label { position: sticky; top: 62px; z-index: 3; background: inherit; max-height: 2.5em; line-height: 1.3; word-break: break-word; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; }
      .tlv .tl-hold { left: 0; right: 0; bottom: auto; padding: 1px 4px; align-items: flex-end; box-shadow: inset 0 2px 0 #0369a1, inset 0 -2px 0 #0369a1; }
      .tlv .timeline-now { left: 0; right: 0; bottom: auto; width: auto; height: 2px; }
      .tlv .tl-day-col { top: auto; bottom: auto; left: 0; right: 0; }
      .tl-swap-btn[aria-pressed="true"] { background: #e0f2fe; border-color: #7dd3fc; color: var(--color-primary); }

      /* Zoom controls */
      .timeline-zoom-controls {
        display: flex;
        align-items: center;
        gap: 2px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 0.65rem;
        padding: 2px;
      }
      .timeline-zoom-btn {
        width: 26px;
        height: 26px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
        border: none;
        background: transparent;
        color: #475569;
        transition: all 0.15s ease;
        cursor: pointer;
      }
      .timeline-zoom-btn:hover:not(:disabled) {
        background: #fff;
        color: var(--color-primary);
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.12);
      }
      .timeline-zoom-btn:disabled {
        opacity: 0.35;
        cursor: not-allowed;
      }
      .timeline-zoom-label {
        font-size: 10.5px;
        font-weight: 600;
        color: #475569;
        min-width: 38px;
        text-align: center;
        user-select: none;
      }
    </style>
  </head>
  <body class="font-prompt text-slate-800 text-sm">
    <div
      class="flex flex-col antialiased text-slate-700 h-screen w-full relative overflow-hidden"
    >
      <header class="w-full bg-white shadow-sm flex flex-col flex-none z-50">
        <nav class="px-6 py-4 flex items-center justify-between border-b border-slate-200">
          <div class="flex items-center gap-4">
            <div class="p-2 bg-[#006B9F] rounded-lg shadow-md text-white">
              <i data-lucide="hard-hat" class="w-6 h-6"></i>
            </div>
            <div>
              <h2 class="text-lg font-bold text-slate-800 leading-tight" id="header-title">
                Technician Work History
              </h2>
              <p class="text-xs text-slate-500 mt-1" id="header-subtitle">
                ติดตามและตรวจสอบประวัติงานช่าง
              </p>
            </div>
          </div>
        </nav>

        <div class="border-b border-slate-200 px-6">
          <div class="flex overflow-x-auto hide-scrollbar">
            <button type="button" data-tab="calendar" class="tab-btn text-sm active flex items-center gap-1.5 px-3 py-3.5 whitespace-nowrap outline-none">
              <i data-lucide="calendar" class="w-4 h-4"></i> ปฏิทินงาน
            </button>
            <button type="button" data-tab="kanban" class="tab-btn text-sm flex items-center gap-1.5 px-3 py-3.5 whitespace-nowrap outline-none">
              <i data-lucide="kanban-square" class="w-4 h-4"></i> บอร์ดสถานะงาน
            </button>
            <button type="button" data-tab="timeline_daily" class="tab-btn text-sm flex items-center gap-1.5 px-3 py-3.5 whitespace-nowrap outline-none">
              <i data-lucide="clock" class="w-4 h-4"></i> ไทม์ไลน์ (รายวัน)
            </button>
            <button type="button" data-tab="timeline_team" class="tab-btn text-sm flex items-center gap-1.5 px-3 py-3.5 whitespace-nowrap outline-none">
              <i data-lucide="users" class="w-4 h-4"></i> ไทม์ไลน์ (ทีม)
            </button>
          </div>
        </div>
      </header>

      <main id="whMain" class="relative z-10 px-4 pb-4 flex-1 min-h-0 overflow-y-auto scrollbar-thin">
        <!-- แถบเครื่องมือ (ทุกแท็บ): ช่วงเวลา ‹ › / รายวัน-เดือน-ปี / ค้นหา ช่าง วันที่ / ชิปสถานะ (กดเพื่อกรอง) -->
        <section id="whToolbar" class="mt-4 bg-white rounded-xl shadow-card border border-slate-100 p-3 space-y-2.5">
          <div class="flex flex-wrap items-center gap-2">
            <div class="flex items-center gap-1 min-w-0">
              <button id="btnPrevPeriod" type="button" class="wh-icon-btn" title="ช่วงก่อนหน้า" aria-label="ช่วงก่อนหน้า"><i data-lucide="chevron-left" class="w-4 h-4"></i></button>
              <button id="btnNextPeriod" type="button" class="wh-icon-btn" title="ช่วงถัดไป" aria-label="ช่วงถัดไป"><i data-lucide="chevron-right" class="w-4 h-4"></i></button>
              <h2 id="periodLabel" class="ml-1 text-[15px] sm:text-base font-bold text-slate-900 truncate"></h2>
            </div>
            <button id="btnToday" type="button" class="rounded-lg border border-slate-200 bg-white px-3 h-8 text-xs font-semibold text-slate-700 hover:bg-slate-50">วันนี้</button>
            <div class="wh-seg ml-auto md:ml-2" role="group" aria-label="ช่วงเวลา">
              <button class="view-btn" data-view="day">รายวัน</button>
              <button class="view-btn" data-view="month">รายเดือน</button>
              <button class="view-btn" data-view="year">รายปี</button>
            </div>
            <!-- มือถือ: ตัวกรองเพิ่มเติมพับไว้ -->
            <button id="filterToggleBtn" type="button" class="md:hidden wh-icon-btn relative" title="ตัวกรองเพิ่มเติม" aria-label="ตัวกรองเพิ่มเติม" aria-expanded="false">
              <i data-lucide="sliders-horizontal" class="w-4 h-4"></i>
              <span id="filterDot" class="hidden absolute -top-1 -right-1 w-2.5 h-2.5 rounded-full bg-amber-500 ring-2 ring-white"></span>
              <i id="filterChevron" class="hidden"></i>
            </button>
            <div id="filterDropdown" class="hidden md:flex w-full md:w-auto md:ml-auto flex-wrap items-end gap-2">
              <div class="relative flex-1 md:flex-none min-w-[160px] md:w-56">
                <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
                <input id="jobSearchInput" type="text" placeholder="ค้นหาเลขที่งาน / ชื่อ..." class="wh-input pl-8 w-full" aria-label="ค้นหา" />
              </div>
              <select id="technicianSelect" class="wh-input flex-1 md:flex-none md:w-44" aria-label="เลือกช่าง"></select>
              <div class="flex items-center gap-1.5 w-full md:w-auto">
                <input id="startDatePicker" type="date" class="wh-input flex-1 md:w-[132px]" aria-label="เริ่มต้น" />
                <span class="text-slate-400 text-xs">–</span>
                <input id="endDatePicker" type="date" class="wh-input flex-1 md:w-[132px]" aria-label="สิ้นสุด" />
              </div>
              <button id="btnReset" type="button" class="h-8 px-3 rounded-lg text-xs font-semibold text-slate-500 hover:bg-slate-100 hover:text-slate-700 inline-flex items-center gap-1" title="ล้างตัวกรอง">
                <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i> ล้าง
              </button>
            </div>
          </div>
          <div id="statusLegend" class="flex items-center gap-2 overflow-x-auto hide-scrollbar -mx-1 px-1" role="group" aria-label="กรองตามสถานะ"></div>
        </section>

          <section id="whTabs" class="mt-3">
            <!-- ปฏิทินงาน -->
            <div id="tab-calendar" class="tab-panel space-y-3">
              <div class="wh-kpis" id="kpiCards"></div>

              <div id="calGrid" class="grid grid-cols-1 lg:grid-cols-3 gap-3">
                <div id="calCard" class="lg:col-span-2 bg-white rounded-xl shadow-card border border-slate-100 overflow-hidden">
                  <div class="p-3 border-b border-slate-100 flex flex-col xs:flex-row xs:items-center xs:justify-between gap-2">
                    <div class="flex justify-between items-center gap-2">
                      <div>
                        <h2 id="calendarTitle" class="text-base font-bold text-slate-950">ปฏิทินงาน</h2>
                        <p id="calendarSubtitle" class="text-[11px] text-slate-500 mt-0.5">รายการงานของช่างในช่วงเวลาที่เลือก</p>
                      </div>
                      <span id="jobCountBadge" class="px-2 py-1 rounded-full bg-slate-100 text-slate-700 font-medium">0 งาน</span>
                    </div>
                  </div>
                  <div id="monthCalendarWrap" class="p-2.5">
                    <div class="calendar-grid text-center text-[10px] xs:text-[11px] font-semibold text-slate-500 border-b border-slate-100 pb-1.5">
                      <div>อา.</div><div>จ.</div><div>อ.</div><div>พ.</div><div>พฤ.</div><div>ศ.</div><div>ส.</div>
                    </div>
                    <div id="monthCalendar" class="calendar-grid mt-1"></div>
                  </div>
                  <div id="dayTimelineWrap" class="hidden p-3">
                    <div id="dayTimeline" class="space-y-1.5"></div>
                  </div>
                  <div id="yearCalendarWrap" class="hidden p-3">
                    <div id="yearGrid" class="grid grid-cols-1 xs:grid-cols-2 lg:grid-cols-3 gap-2.5"></div>
                  </div>
                </div>

                <div id="calSide" class="space-y-3">
                  <!-- พื้นที่เตี้ย: รวม 2 กราฟเป็นกล่องเดียว สลับด้วยปุ่มนี้ (updateSideMode) -->
                  <div id="calSideSwitch" class="wh-side-switch hidden" role="tablist" aria-label="เลือกกราฟ">
                    <button type="button" role="tab" data-side="perfCard" class="on">ประสิทธิภาพ</button>
                    <button type="button" role="tab" data-side="techJobsCard">จำนวนงานรายช่าง</button>
                  </div>
                  <div id="perfCard" data-side-card class="side-on bg-white rounded-xl shadow-card border border-slate-100 p-3">
                    <div class="flex items-start justify-between gap-2">
                      <div>
                        <h2 class="text-base font-bold text-slate-950">ประสิทธิภาพ</h2>
                        <p class="text-[11px] text-slate-500 mt-0.5">สรุปรายการตามข้อมูลที่กรอง</p>
                      </div>
                      <span id="scoreBadge" class="px-2 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-semibold">0%</span>
                    </div>
                    <div id="perfWrap" class="mt-3 h-40 relative flex items-center gap-3">
                      <div id="perfDonut" class="relative h-full aspect-square max-w-[52%] flex-none">
                        <canvas id="performanceChart"></canvas>
                        <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none">
                          <b id="perfTotal" class="text-xl font-bold text-slate-800 leading-none">0</b><span class="text-[10px] text-slate-500 mt-0.5">งาน</span>
                        </div>
                      </div>
                      <ul id="perfLegend" class="flex-1 min-w-0 space-y-1.5 text-[12px]"></ul>
                    </div>
                  </div>

                  <div id="techJobsCard" data-side-card class="fullscreen-panel bg-white rounded-xl shadow-card border border-slate-100 p-3 relative group/card flex flex-col">
                    <div class="flex items-center justify-between gap-2 mb-3">
                      <h2 class="text-base font-bold text-slate-950">จำนวนงานรายช่าง</h2>
                      <button id="btnFullscreenTechJobs" type="button" class="p-1 text-slate-400 hover:text-slate-600 hover:bg-slate-100 rounded-lg" title="ขยายเต็มจอ">
                        <i data-lucide="maximize-2" class="w-4 h-4"></i>
                      </button>
                    </div>
                    <div id="techJobsChartWrap" class="h-[200px] overflow-y-auto overflow-x-hidden"><div id="techJobsInner" class="relative" style="height:100%"><canvas id="techJobsChart"></canvas></div></div>
                  </div>
                </div>
              </div>
            </div>

            <!-- บอร์ดสถานะงาน (Kanban) -->
            <div id="tab-kanban" class="tab-panel hidden">
              <div class="bg-white rounded-xl shadow-card border border-slate-100 overflow-hidden h-full flex flex-col">
                <div class="p-3 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                  <div>
                    <h2 id="kanbanTitle" class="text-base font-bold text-slate-950">บอร์ดสถานะงาน (Kanban)</h2>
                    <p id="kanbanSubtitle" class="text-[11px] text-slate-500 mt-0.5">จัดกลุ่มงานตามสถานะในช่วงเวลาและช่างที่เลือก</p>
                  </div>
                </div>
                <div class="p-3 sm:p-4 flex-1 min-h-0 bg-slate-50/50">
                  <div id="kanbanSwitch" class="kb-switch sm:hidden" role="tablist" aria-label="เลือกสถานะ"></div>
                  <div id="kanbanContainer" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 h-full"></div>
                </div>
              </div>
            </div>

            <!-- ไทม์ไลน์ (รายวัน) แท็บใหม่ -->
            <div id="tab-timeline_daily" class="tab-panel hidden">
              <div id="timelineDailyPanel" class="fullscreen-panel bg-white rounded-xl shadow-card border border-slate-100 overflow-clip flex flex-col">
                <div class="p-3 border-b border-slate-100 flex items-center justify-between gap-2 flex-wrap">
                  <div>
                    <h2 class="text-base xs:text-lg font-bold text-slate-950">ไทม์ไลน์งานรายวัน (Timeline)</h2>
                    <p class="text-[11px] text-slate-500 mt-1">แสดงงานในแต่ละวันตามช่วงเวลา 24 ชั่วโมง · <span class="tl-legend-hold"></span> ช่วงพักงาน</p>
                  </div>
                  <div class="flex items-center gap-2 flex-wrap">
                    <button id="btnSwapDaily" type="button" data-swap="daily" aria-pressed="false" title="สลับแกน: วันที่ ⇄ เวลา" class="tl-swap-btn inline-flex h-8 items-center gap-1.5 px-2.5 rounded-lg border border-slate-200 bg-white text-slate-600 text-xs font-semibold shadow-sm hover:bg-slate-50">
                      <i data-lucide="arrow-left-right" class="h-4 w-4"></i> สลับแกน
                    </button>
                    <div class="timeline-zoom-controls" title="กด Ctrl/⌘ + เลื่อนล้อเมาส์เพื่อซูมได้เช่นกัน">
                      <button id="btnZoomOutDaily" type="button" title="ซูมออก" class="timeline-zoom-btn">
                        <i data-lucide="zoom-out" class="h-3.5 w-3.5"></i>
                      </button>
                      <span id="zoomLabelDaily" class="timeline-zoom-label">100%</span>
                      <button id="btnZoomInDaily" type="button" title="ซูมเข้า" class="timeline-zoom-btn">
                        <i data-lucide="zoom-in" class="h-3.5 w-3.5"></i>
                      </button>
                      <button id="btnZoomResetDaily" type="button" title="รีเซ็ตซูม" class="timeline-zoom-btn">
                        <i data-lucide="rotate-ccw" class="h-3.5 w-3.5"></i>
                      </button>
                    </div>
                    <button id="btnExportTimelineDaily" type="button" title="Export Excel" class="inline-flex h-8 items-center gap-1.5 px-3 rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-700 text-xs font-semibold shadow-sm hover:bg-emerald-100">
                      <i data-lucide="file-spreadsheet" class="h-4 w-4"></i> Export Excel
                    </button>
                    <button id="btnFullscreenTimelineDaily" type="button" title="แสดงเต็มจอ" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 shadow-sm hover:bg-slate-50 hover:text-slate-800">
                      <i data-lucide="maximize-2" class="h-4 w-4"></i>
                    </button>
                  </div>
                </div>
                <div class="p-3 flex-1 flex flex-col">
                  <div id="timelineDailyContainer" class="timeline-container w-full"></div>
                </div>
              </div>
            </div>

            <!-- ไทม์ไลน์ (รายทีม) แท็บใหม่ -->
            <div id="tab-timeline_team" class="tab-panel hidden">
              <div id="timelineTeamPanel" class="fullscreen-panel bg-white rounded-xl shadow-card border border-slate-100 overflow-clip flex flex-col">
                <div class="p-3 border-b border-slate-100 flex items-center justify-between gap-2 flex-wrap">
                  <div>
                    <h2 class="text-base xs:text-lg font-bold text-slate-950">ไทม์ไลน์ทีม (Team Timeline)</h2>
                    <p class="text-[11px] text-slate-500 mt-1">แสดงงานแยกตามช่างในช่วงเวลาที่เลือก · <span class="tl-legend-hold"></span> ช่วงพักงาน</p>
                  </div>
                  <div class="flex items-center gap-2 flex-wrap">
                    <button id="btnSwapTeam" type="button" data-swap="team" aria-pressed="false" title="สลับแกน: ช่าง ⇄ วันที่" class="tl-swap-btn inline-flex h-8 items-center gap-1.5 px-2.5 rounded-lg border border-slate-200 bg-white text-slate-600 text-xs font-semibold shadow-sm hover:bg-slate-50">
                      <i data-lucide="arrow-left-right" class="h-4 w-4"></i> สลับแกน
                    </button>
                    <div class="timeline-zoom-controls" title="กด Ctrl/⌘ + เลื่อนล้อเมาส์เพื่อซูมได้เช่นกัน">
                      <button id="btnZoomOutTeam" type="button" title="ซูมออก" class="timeline-zoom-btn">
                        <i data-lucide="zoom-out" class="h-3.5 w-3.5"></i>
                      </button>
                      <span id="zoomLabelTeam" class="timeline-zoom-label">100%</span>
                      <button id="btnZoomInTeam" type="button" title="ซูมเข้า" class="timeline-zoom-btn">
                        <i data-lucide="zoom-in" class="h-3.5 w-3.5"></i>
                      </button>
                      <button id="btnZoomResetTeam" type="button" title="รีเซ็ตซูม" class="timeline-zoom-btn">
                        <i data-lucide="rotate-ccw" class="h-3.5 w-3.5"></i>
                      </button>
                    </div>
                    <button id="btnExportTimelineTeam" type="button" title="Export Excel" class="inline-flex h-8 items-center gap-1.5 px-3 rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-700 text-xs font-semibold shadow-sm hover:bg-emerald-100">
                      <i data-lucide="file-spreadsheet" class="h-4 w-4"></i> Export Excel
                    </button>
                    <button id="btnFullscreenTimelineTeam" type="button" title="แสดงเต็มจอ" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 shadow-sm hover:bg-slate-50 hover:text-slate-800">
                      <i data-lucide="maximize-2" class="h-4 w-4"></i>
                    </button>
                  </div>
                </div>
                <div class="p-3 flex-1 flex flex-col">
                  <div id="timelineTeamContainer" class="timeline-container w-full"></div>
                </div>
              </div>
            </div>

          </section>
      </main>
    </div>

    <script>
      // ฟังก์ชันสำหรับจัดการเปิด/ปิด ตัวกรองในมือถือ
      const filterToggleBtn = document.getElementById("filterToggleBtn");
      const filterDropdown = document.getElementById("filterDropdown");
      const filterChevron = document.getElementById("filterChevron");

      // มือถือ: กดไอคอนตัวกรองเพื่อกาง/พับแถวตัวกรอง (จอใหญ่แสดงตลอด)
      if (filterToggleBtn && filterDropdown) {
        filterToggleBtn.addEventListener("click", () => {
          const open = filterDropdown.classList.toggle("hidden") === false;
          filterDropdown.classList.toggle("flex", open);
          filterToggleBtn.setAttribute("aria-expanded", open ? "true" : "false");
        });
      }

      lucide.createIcons();

      const mockData = {
        technicians: [
          { id: "all", name: "ช่างทั้งหมด", role: "รวมทุกทีม", avatar: "https://placehold.co/120x120/e0e7ff/3730a3?text=ALL" },
          { id: "unassigned", name: "ยังไม่มอบหมายช่าง", role: "งานที่ยังไม่ได้มอบหมายช่าง", avatar: "https://placehold.co/120x120/fef3c7/b45309?text=%3F" },
        ],
        status: {
          pending: { label: "รอดำเนินการ", color: "amber", className: "bg-amber-50 text-amber-700 border-amber-200" },
          in_progress: { label: "กำลังดำเนินการ", color: "sky", className: "bg-sky-50 text-sky-700 border-sky-200" },
          completed: { label: "เสร็จสิ้น", color: "emerald", className: "bg-emerald-50 text-emerald-700 border-emerald-200" },
          cencel: { label: "ยกเลิก", color: "rose", className: "bg-rose-50 text-rose-700 border-rose-200" },
        },
        jobs: [],
      };

      const TODAY = new Date();
      const byId = (id) => document.getElementById(id);

      const state = {
        technicianId: "all",
        view: "month", // 'day', 'month', 'year'
        startDate: new Date(TODAY.getFullYear(), TODAY.getMonth(), 1),
        endDate: new Date(TODAY.getFullYear(), TODAY.getMonth() + 1, 0),
        activeTab: "calendar",
        status: "all",          // กรองสถานะจากชิปในแถบเครื่องมือ
        kanbanCol: "pending",   // มือถือ: คอลัมน์ Kanban ที่เลือกดู
        zoomDailyIdx: 2, // index into ZOOM_STEPS -> 1x (100%)
        zoomTeamIdx: 2,
      };

      // ระดับซูมของไทม์ไลน์ (0.5x - 4x)
      const ZOOM_STEPS = [0.5, 0.75, 1, 1.5, 2, 3, 4];
      const BASE_HOUR_WIDTH = 55; // px ต่อ 1 ชั่วโมง ที่ซูม 100% (ไทม์ไลน์รายวัน)
      const BASE_DAY_WIDTH = 90; // px ต่อ 1 วัน ที่ซูม 100% (ไทม์ไลน์ทีม)
      // สลับแกน (เวลาอยู่ด้านซ้าย): ความสูงต่อชั่วโมง/วัน, ความกว้างของงาน 1 เลน, ความสูงขั้นต่ำของแถบงาน
      const SWAP_HOUR_HEIGHT = 44, SWAP_DAY_HEIGHT = 48, SWAP_LANE_WIDTH = 140, SWAP_MIN_BAR = 38;
      const SWAP_KEY = (type) => "easypro_wh_swap_" + type;   // จำไว้ในเครื่องของผู้ใช้
      const swapped = { daily: false, team: false };
      Object.keys(swapped).forEach((t) => { try { swapped[t] = localStorage.getItem(SWAP_KEY(t)) === "1"; } catch (e) {} });

      const els = {
        technicianSelect: byId("technicianSelect"),
        jobSearchInput: byId("jobSearchInput"),
        startDatePicker: byId("startDatePicker"),
        endDatePicker: byId("endDatePicker"),
        calendarTitle: byId("calendarTitle"),
        calendarSubtitle: byId("calendarSubtitle"),
        jobCountBadge: byId("jobCountBadge"),
        monthCalendarWrap: byId("monthCalendarWrap"),
        monthCalendar: byId("monthCalendar"),
        dayTimelineWrap: byId("dayTimelineWrap"),
        dayTimeline: byId("dayTimeline"),
        yearCalendarWrap: byId("yearCalendarWrap"),
        yearGrid: byId("yearGrid"),
        kpiCards: byId("kpiCards"),
        statusLegend: byId("statusLegend"),
        scoreBadge: byId("scoreBadge"),
        kanbanContainer: byId("kanbanContainer"),
        kanbanTitle: byId("kanbanTitle"),
        kanbanSubtitle: byId("kanbanSubtitle"),
        timelineDailyContainer: byId("timelineDailyContainer"),
        timelineTeamContainer: byId("timelineTeamContainer"),
        zoomLabelDaily: byId("zoomLabelDaily"),
        zoomLabelTeam: byId("zoomLabelTeam"),
        btnZoomInDaily: byId("btnZoomInDaily"),
        btnZoomOutDaily: byId("btnZoomOutDaily"),
        btnZoomResetDaily: byId("btnZoomResetDaily"),
        btnZoomInTeam: byId("btnZoomInTeam"),
        btnZoomOutTeam: byId("btnZoomOutTeam"),
        btnZoomResetTeam: byId("btnZoomResetTeam"),
      };

      let chart;
      let techChart;

      const fmtDate = (dateStr, opts = {}) =>
        new Intl.DateTimeFormat("th-TH", {
          dateStyle: "medium",
          timeStyle: opts.time ? "short" : undefined,
        }).format(new Date(dateStr));
      
      const fmtShortDate = (date) =>
        new Intl.DateTimeFormat("th-TH", { day: "2-digit", month: "short" }).format(date);
        
      const fmtTime = (dateStr) =>
        new Intl.DateTimeFormat("th-TH", { hour: "2-digit", minute: "2-digit" }).format(new Date(dateStr));
      
      const pad = (n) => String(n).padStart(2, "0");
      const toYMD = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;

      const UNASSIGNED_TECH = {
        id: "unassigned",
        name: "ยังไม่มอบหมายช่าง",
        role: "รอมอบหมายช่าง",
        avatar: "https://placehold.co/120x120/fef3c7/b45309?text=%3F",
      };
      
      const getTech = (id) => {
        if (!id) return UNASSIGNED_TECH;
        return mockData.technicians.find((t) => t.id === id) || UNASSIGNED_TECH;
      };
      const getJobTech = (job) => getTech(job.technicianId);

      const avatarTones = [
        "bg-indigo-100 text-indigo-700", "bg-emerald-100 text-emerald-700",
        "bg-amber-100 text-amber-700", "bg-rose-100 text-rose-700",
        "bg-sky-100 text-sky-700", "bg-fuchsia-100 text-fuchsia-700",
      ];
      
      function getInitials(name) {
        const trimmed = (name || "").trim();
        return trimmed ? trimmed.slice(0, 2) : "?";
      }
      
      function getAvatarTone(seed) {
        const key = String(seed || "");
        let hash = 0;
        for (let i = 0; i < key.length; i++) hash = (hash * 31 + key.charCodeAt(i)) >>> 0;
        return avatarTones[hash % avatarTones.length];
      }
      
      function renderAvatarLabel(tech, sizeClasses) {
        return `<div class="${sizeClasses} ${getAvatarTone(tech.id || tech.name)} flex items-center justify-center font-bold shrink-0" title="${tech.name}">${getInitials(tech.name)}</div>`;
      }

      function fireSwal(options) {
        const fsEl = document.fullscreenElement;
        return Swal["fire"](fsEl ? { target: fsEl, ...options } : options);
      }

      const fullscreenTargets = [
        { buttonId: "btnFullscreenTimelineDaily", targetId: "timelineDailyPanel", name: "ไทม์ไลน์รายวัน" },
        { buttonId: "btnFullscreenTimelineTeam", targetId: "timelineTeamPanel", name: "ไทม์ไลน์ทีม" },
        { buttonId: "btnFullscreenTechJobs", targetId: "techJobsCard", name: "จำนวนงานรายช่าง" }
      ];

      function isFullscreenTarget(target) { return document.fullscreenElement === target; }

      async function toggleFullscreen(target) {
        if (!target?.requestFullscreen) return;
        if (isFullscreenTarget(target)) {
          await document.exitFullscreen();
        } else {
          if (document.fullscreenElement) await document.exitFullscreen();
          await target.requestFullscreen();
        }
      }

      function updateFullscreenButtons() {
        fullscreenTargets.forEach(({ buttonId, targetId, name }) => {
          const button = byId(buttonId);
          const target = byId(targetId);
          if (!button || !target) return;
          const active = isFullscreenTarget(target);
          button.title = active ? "ออกจากเต็มจอ" : "แสดงเต็มจอ";
          button.innerHTML = `<i data-lucide="${active ? "minimize-2" : "maximize-2"}" class="h-4 w-4"></i>`;
        });
        lucide.createIcons();
      }

      function bindFullscreenTables() {
        fullscreenTargets.forEach(({ buttonId, targetId }) => {
          byId(buttonId)?.addEventListener("click", () => toggleFullscreen(byId(targetId)));
        });
        document.addEventListener("fullscreenchange", () => {
          updateFullscreenButtons();
          if (techChart) techChart.resize();
          if (chart) chart.resize();
        });
      }

      function initTabs() {
        document.querySelectorAll(".tab-btn").forEach((btn) => {
          btn.addEventListener("click", () => setActiveTab(btn.dataset.tab));
        });
        setActiveTab(state.activeTab);
      }

      function setActiveTab(tab) {
        state.activeTab = tab;
        document.querySelectorAll(".tab-btn").forEach((btn) => {
          btn.classList.toggle("active", btn.dataset.tab === tab);
        });
        document.querySelectorAll(".tab-panel").forEach((panel) => {
          panel.classList.toggle("hidden", panel.id !== `tab-${tab}`);
        });
        if (tab === "calendar" && chart) {
          chart.resize();
          if (techChart) techChart.resize();
        }
        // ปฏิทินเดือน: คำนวณจำนวนชื่องานต่อช่องใหม่ตามความสูงจริง (ตอนซ่อนอยู่วัดไม่ได้)
        if (tab === "calendar" && state.view === "month" && mockData.jobs.length) renderMonthCalendar(getFilteredJobs());
        // ไทม์ไลน์รายวัน: วาดใหม่ตอนเปิดแท็บ เพื่อเลื่อนไปชั่วโมงแรกที่มีงาน (ตอนซ่อนอยู่เลื่อนไม่ได้)
        if (tab === "timeline_daily" && mockData.jobs.length) renderTimelineDaily(getFilteredJobs());
        if (tab === "timeline_team" && mockData.jobs.length) renderTimelineTeam(getFilteredJobs());
      }

      // ==================== API ====================
      const API_URL = "handle_work_history.php";
      const AG_ID = <?php echo isset($sess_user_agency_es) ? $sess_user_agency_es : "1"; ?>; // จำลอง AG_ID ถ้าไม่มีค่า
      const apiState = { search: "" };

      function getQueryDateRange() {
        return { startDate: toYMD(state.startDate), endDate: toYMD(state.endDate) };
      }

      function buildJobsQuery() {
        const { startDate, endDate } = getQueryDateRange();
        const params = new URLSearchParams({
          action: "get_jobs", ag_id: AG_ID, startDate, endDate,
          search: apiState.search || "", technicianId: "all",
        });
        return `${API_URL}?${params.toString()}`;
      }

      async function fetchTechniciansFromApi() {
        try {
          const res = await fetch(`${API_URL}?action=get_technicians&ag_id=${encodeURIComponent(AG_ID)}`);
          const data = await res.json();
          if (data.success && Array.isArray(data.rows)) {
            const rest = data.rows.filter((t) => t.id !== "all");
            mockData.technicians = [
              mockData.technicians[0],
              mockData.technicians[1],
              ...rest.map((t) => ({
                ...t,
                avatar: t.avatar || `https://placehold.co/120x120/e0e7ff/3730a3?text=${encodeURIComponent((t.name || "?").slice(0, 2))}`,
              }))
            ];
          }
        } catch (err) { console.error(err); }
      }

      async function fetchJobsFromApi() {
        try {
          const res = await fetch(buildJobsQuery());
          const data = await res.json();
          if (data.success && Array.isArray(data.rows)) {
            mockData.jobs = data.rows.map((job) => ({
              ...job,
              technicianId: job.technicianId || "unassigned",
            }));
          }
        } catch (err) { console.error(err); }
      }

      async function loadDataFromApi() {
        await Promise.all([fetchTechniciansFromApi(), fetchJobsFromApi()]);
      }

      async function refreshJobsAndRender() {
        await fetchJobsFromApi();
        render();
      }

      let searchDebounceTimer = null;
      function onJobSearchChange(value) {
        apiState.search = value.trim();
        clearTimeout(searchDebounceTimer);
        searchDebounceTimer = setTimeout(async () => {
          await fetchJobsFromApi();
          render();
        }, 350);
      }

      async function init() {
        await loadDataFromApi();
        renderTechnicianOptions();
        renderStatusLegend();
        bindEvents();
        bindFullscreenTables();
        bindExportButtons();
        initTabs();
        initZoomControls();
        syncDateInput();
        render();
      }

      function renderTechnicianOptions() {
        els.technicianSelect.innerHTML = mockData.technicians
          .map((t) => `<option value="${t.id}">${t.name}</option>`)
          .join("");
        els.technicianSelect.value = state.technicianId;
      }

      // ชิปสถานะ: จำนวนงานตามสถานะ (ไม่ขึ้นกับสถานะที่เลือก) — กดเพื่อกรอง กดซ้ำ = ทั้งหมด
      const STATUS_DOT = { completed: "bg-emerald-400", in_progress: "bg-sky-400", pending: "bg-amber-400", cencel: "bg-rose-400" };
      function renderStatusLegend() {
        const chip = (key, label, dot) => `<button type="button" class="wh-chip ${state.status === key ? "on" : ""}" data-st="${key}">
            ${dot ? `<span class="status-dot ${dot}"></span>` : ""}${label} <b id="legend-${key}">0</b></button>`;
        els.statusLegend.innerHTML = chip("all", "ทั้งหมด", "")
          + Object.entries(mockData.status).map(([key, s]) => chip(key, s.label, STATUS_DOT[key])).join("");
        els.statusLegend.onclick = (e) => {
          const b = e.target.closest("[data-st]");
          if (!b) return;
          state.status = b.dataset.st === state.status ? "all" : b.dataset.st;
          els.statusLegend.querySelectorAll("[data-st]").forEach((x) => x.classList.toggle("on", x.dataset.st === state.status));
          render();
        };
      }

      // ‹ › เลื่อนช่วงเวลา: รายวัน ±1 วัน / รายเดือน ±1 เดือน / รายปี ±1 ปี — ช่วงที่กำหนดเอง เลื่อนเท่าความยาวช่วง
      function shiftPeriod(dir) {
        const s = new Date(state.startDate), e = new Date(state.endDate);
        const isMonth = s.getDate() === 1 && toYMD(e) === toYMD(new Date(s.getFullYear(), s.getMonth() + 1, 0));
        const isYear = s.getMonth() === 0 && s.getDate() === 1 && e.getMonth() === 11 && e.getDate() === 31 && s.getFullYear() === e.getFullYear();
        if (state.view === "year" && isYear) {
          state.startDate = new Date(s.getFullYear() + dir, 0, 1);
          state.endDate = new Date(s.getFullYear() + dir, 11, 31);
        } else if (state.view === "month" && isMonth) {
          state.startDate = new Date(s.getFullYear(), s.getMonth() + dir, 1);
          state.endDate = new Date(s.getFullYear(), s.getMonth() + dir + 1, 0);
        } else {
          const days = Math.round((new Date(e.getFullYear(), e.getMonth(), e.getDate()) - new Date(s.getFullYear(), s.getMonth(), s.getDate())) / 864e5) + 1;
          state.startDate = new Date(s.getFullYear(), s.getMonth(), s.getDate() + dir * days);
          state.endDate = new Date(e.getFullYear(), e.getMonth(), e.getDate() + dir * days);
        }
        syncDateInput();
        refreshJobsAndRender();
      }

      // ชื่อช่วงเวลาในแถบเครื่องมือ
      function periodLabelText() {
        const s = state.startDate, e = state.endDate;
        const th = (d, o) => new Intl.DateTimeFormat("th-TH", o).format(d);
        if (toYMD(s) === toYMD(e)) return th(s, { weekday: "short", day: "numeric", month: "short", year: "numeric" });
        if (s.getDate() === 1 && toYMD(e) === toYMD(new Date(s.getFullYear(), s.getMonth() + 1, 0))) return th(s, { month: "long", year: "numeric" });
        if (s.getMonth() === 0 && s.getDate() === 1 && e.getMonth() === 11 && e.getDate() === 31 && s.getFullYear() === e.getFullYear()) return "ปี " + th(s, { year: "numeric" });
        return `${th(s, { day: "numeric", month: "short" })} – ${th(e, { day: "numeric", month: "short", year: "numeric" })}`;
      }

      function bindEvents() {
        els.technicianSelect.addEventListener("change", (e) => {
          state.technicianId = e.target.value;
          render();
        });
        
        if (els.jobSearchInput) {
          els.jobSearchInput.addEventListener("input", (e) => {
            onJobSearchChange(e.target.value);
          });
        }
        
        document.querySelectorAll(".view-btn").forEach((btn) =>
          btn.addEventListener("click", () => {
            state.view = btn.dataset.view;
            const d = new Date(TODAY);
            if(state.view === "day") {
                state.startDate = new Date(d);
                state.endDate = new Date(d);
            } else if (state.view === "month") {
                state.startDate = new Date(d.getFullYear(), d.getMonth(), 1);
                state.endDate = new Date(d.getFullYear(), d.getMonth() + 1, 0);
            } else if (state.view === "year") {
                state.startDate = new Date(d.getFullYear(), 0, 1);
                state.endDate = new Date(d.getFullYear(), 11, 31);
            }
            syncDateInput();
            refreshJobsAndRender();
          })
        );
        
        els.startDatePicker.addEventListener("change", (e) => {
          state.startDate = new Date(e.target.value);
          if(state.startDate > state.endDate) {
              state.endDate = new Date(state.startDate);
          }
          syncDateInput();
          refreshJobsAndRender();
        });
        
        els.endDatePicker.addEventListener("change", (e) => {
          state.endDate = new Date(e.target.value);
          if(state.endDate < state.startDate) {
              state.startDate = new Date(state.endDate);
          }
          syncDateInput();
          refreshJobsAndRender();
        });

        byId("btnToday").addEventListener("click", () => {
          state.view = "day";
          state.startDate = new Date(TODAY);
          state.endDate = new Date(TODAY);
          syncDateInput();
          refreshJobsAndRender();
        });

        // ย่อ/ขยายหน้าต่าง => ปฏิทินเดือนจัดจำนวนชื่องานต่อช่องใหม่
        let resizeTimer = null;
        window.addEventListener("resize", () => {
          clearTimeout(resizeTimer);
          resizeTimer = setTimeout(() => { if (state.activeTab === "calendar" && state.view === "month") renderMonthCalendar(getFilteredJobs()); }, 200);
        });

        byId("btnPrevPeriod").addEventListener("click", () => shiftPeriod(-1));
        byId("btnNextPeriod").addEventListener("click", () => shiftPeriod(1));

        byId("btnReset").addEventListener("click", () => {
          state.technicianId = "all";
          state.status = "all";
          renderStatusLegend();
          state.view = "month";
          state.startDate = new Date(TODAY.getFullYear(), TODAY.getMonth(), 1);
          state.endDate = new Date(TODAY.getFullYear(), TODAY.getMonth() + 1, 0);
          
          if (els.jobSearchInput) {
            els.jobSearchInput.value = "";
          }
          apiState.search = ""; 

          els.technicianSelect.value = "all";
          syncDateInput();
          refreshJobsAndRender();
        });
      }

      function syncDateInput() {
        document.querySelectorAll(".view-btn").forEach((btn) => btn.classList.toggle("on", btn.dataset.view === state.view));
        els.startDatePicker.value = toYMD(state.startDate);
        els.endDatePicker.value = toYMD(state.endDate);
        byId("periodLabel").textContent = periodLabelText();
      }

      // ===== ช่วงเวลางาน + ช่วงพักงาน =====
      // จบงาน: เวลาปิดงานจริง / ยังไม่ปิด = แสดง 1 ชม.
      // openToNow (ไทม์ไลน์ทีม): งานกำลังดำเนินการยืดถึงตอนนี้ — เห็นช่วงที่ช่างติดงาน/พักงานอยู่
      function jobEndDate(job, openToNow = false) {
        const s = new Date(job.workStart);
        if (job.workEnd) { const e = new Date(job.workEnd); if (!isNaN(e.getTime())) return e; }
        // openToNow = "hold" (ไทม์ไลน์รายวัน): ยืดเฉพาะงานที่มีการพักงาน — งานค้างทั่วไปไม่ยืด จะได้ไม่รก
        if (openToNow && job.status === "in_progress" && (openToNow !== "hold" || jobHolds(job).length)) {
          const now = new Date();
          return now > s ? now : new Date(s.getTime() + 36e5);
        }
        return new Date(s.getTime() + 36e5);
      }
      function jobHolds(job) { return Array.isArray(job.holds) ? job.holds : []; }
      // ms ที่พักงานทับกับช่วง [from, to]
      function holdMsBetween(job, from, to) {
        return jobHolds(job).reduce((sum, h) => {
          const hs = Math.max(from, new Date(h.start));
          const he = Math.min(to, h.end ? new Date(h.end) : new Date());
          return he > hs ? sum + (he - hs) : sum;
        }, 0);
      }
      // เวลาทำงานสุทธิ (หักพักงาน) — เฉพาะงานที่มีเวลาเริ่ม-จบจริง
      function jobNetMs(job) {
        if (!job.workStart || !job.workEnd) return null;
        const s = new Date(job.workStart), e = new Date(job.workEnd);
        if (isNaN(s.getTime()) || isNaN(e.getTime()) || e < s) return null;
        return Math.max(0, (e - s) - holdMsBetween(job, s, e));
      }
      function jobHoldMs(job) {
        if (!job.workStart) return 0;
        return holdMsBetween(job, new Date(job.workStart), jobEndDate(job, true));
      }
      function holdRangeText(h) {
        const end = h.end ? fmtDate(h.end, { time: true }) : "ปัจจุบัน";
        return `${h.label || "พักงาน"}: ${fmtDate(h.start, { time: true })} – ${end}`;
      }
      // แถบลายทางช่วงพักงานภายในแถบงาน (ใช้พิกัด % เดียวกับไทม์ไลน์)
      function holdOverlayHtml(job, calcLeft, vertical) {
        if (!jobHolds(job).length || !job.renderWidth || !job.renderStart) return "";
        // ตัดตามช่วงที่แสดง แล้วรวมรอบพักที่ติดกัน (ห่างกันไม่เกิน 10 นาที) เป็นแถบเดียว
        const segs = [];
        jobHolds(job).forEach((h) => {
          const hs = Math.max(job.renderStart, new Date(h.start));
          const he = Math.min(job.renderEnd, h.end ? new Date(h.end) : new Date());
          if (he <= hs) return;
          const last = segs[segs.length - 1];
          if (last && hs - last.e <= 10 * 60000) { last.e = Math.max(last.e, he); last.n++; if (!last.labels.includes(h.label)) last.labels.push(h.label); }
          else segs.push({ s: hs, e: he, n: 1, labels: [h.label || ""] });
        });
        return segs.map((g) => {
          const l = Math.min(100, Math.max(0, (calcLeft(new Date(g.s)) - job.renderLeft) / job.renderWidth * 100));
          const w = Math.min(100 - l, (calcLeft(new Date(g.e)) - calcLeft(new Date(g.s))) / job.renderWidth * 100);
          const text = `⏸ พักงาน${g.n > 1 ? ` ${g.n} ครั้ง` : ""} · ${escapeHtmlLite(g.labels.filter(Boolean).join(", "))}`;
          if (vertical) return `<span class="tl-hold" style="top:min(${l}%, calc(100% - 18px));height:max(18px, ${w}%)"><b class="tl-hold-tag">${text}</b></span>`;
          // ช่วงสั้นมาก (ไม่กี่นาที) ยังต้องมองเห็น: กว้างอย่างน้อย 28px และไม่ล้นท้ายแถบ
          return `<span class="tl-hold" style="left:min(${l}%, calc(100% - 28px));width:max(28px, ${w}%)"><b class="tl-hold-tag">${text}</b></span>`;
        }).join("");
      }
      function barTitle(job, timeText) {
        return [`${job.id} ${job.title} | ${timeText}`, ...jobHolds(job).map((h) => "⏸ " + holdRangeText(h))].join("\n").replace(/"/g, "&quot;");
      }
      function holdTagHtml(job, cls = "") {
        if (!job.onHold) return "";
        const cur = jobHolds(job).filter((h) => !h.end).map(holdRangeText)[0] || "";
        return `<span class="inline-flex items-center gap-0.5 rounded-md bg-sky-100 text-sky-800 border border-sky-200 px-1.5 py-0.5 text-[9px] font-semibold ${cls}" title="${cur.replace(/"/g, "&quot;")}"><i data-lucide="pause" class="w-2.5 h-2.5"></i>พักงาน</span>`;
      }

      // งานตามตัวกรอง — ignoreStatus = ไม่สนชิปสถานะ (ใช้นับจำนวนบนชิป)
      // openToNow = นับงานกำลังดำเนินการว่ายังอยู่ในช่วงถึงปัจจุบัน (ใช้กับไทม์ไลน์ทีม)
      function getFilteredJobs(ignoreStatus, openToNow) {
        const jobs = getFilteredJobsAllStatus(openToNow);
        return ignoreStatus || state.status === "all" ? jobs : jobs.filter((j) => j.status === state.status);
      }

      function getFilteredJobsAllStatus(openToNow) {
        return mockData.jobs
          .filter((job) => {
            const workStart = new Date(job.workStart);
            let workEnd = job.workEnd ? new Date(job.workEnd) : (openToNow ? jobEndDate(job, openToNow) : workStart);
            // กันเคส workEnd เป็นสตริงวันที่ไม่สมบูรณ์ (เช่น "2026-07-16T" ไม่มีเวลา)
            // ซึ่ง JS parse เป็น Invalid Date แล้วจะทำให้เงื่อนไขเทียบวันที่ผิดพลาด
            // และงานนั้นถูกกรองทิ้งไปเงียบๆ โดยไม่มี error ให้เห็น
            if (isNaN(workEnd.getTime())) workEnd = workStart;
            const matchTech = state.technicianId === "all" || job.technicianId === state.technicianId;
            
            // งานในช่วง = วันที่แจ้งซ่อมอยู่ในช่วงที่เลือก (ตรงกับหน้าหลัก) — ไม่มีวันที่แจ้ง => ใช้วันเริ่มงาน
            const day = String(job.reportDate || "").slice(0, 10) || toYMD(workStart);
            const matchDate = day >= toYMD(state.startDate) && day <= toYMD(state.endDate);
            return matchTech && matchDate;
          })
          .sort((a, b) => new Date(a.workStart) - new Date(b.workStart));
      }

      function render() {
        const jobs = getFilteredJobs();
        updateHeaders(jobs);
        renderKPIs(jobs);
        renderCalendar(jobs); // Calendar remains working on state.startDate
        renderTechJobsChart(jobs);
        renderChart(jobs);
        updateLegends(jobs);
        renderKanban(jobs);
        
        renderTimelineDaily(jobs);
        renderTimelineTeam(jobs);
      }

      function updateHeaders(jobs) {
        const tech = getTech(state.technicianId);
        let titleDate = "";
        if(toYMD(state.startDate) === toYMD(state.endDate)) {
            titleDate = fmtDate(state.startDate);
        } else {
            titleDate = `${fmtShortDate(state.startDate)} - ${fmtShortDate(state.endDate)}`;
        }

        els.calendarTitle.textContent = `ปฏิทินงาน: ${titleDate}`;
        els.calendarSubtitle.textContent = `${tech.name} • ${tech.role}`;
        els.jobCountBadge.textContent = `${jobs.length} งาน`;

        els.kanbanTitle.textContent = `บอร์ดสถานะงาน: ${titleDate}`;
        els.kanbanSubtitle.textContent = `${tech.name} • แสดงใบแจ้งซ่อมตามสถานะในปัจจุบัน`;
      }

      // --- Timeline (Notion Style) Logic ---
      
      const statusColors = {
        pending: "bg-amber-500",
        in_progress: "bg-sky-500",
        completed: "bg-emerald-500",
        cencel: "bg-rose-500"
      };

      function calculateTimelineLanes(jobs, startBound, endBound, calcLeftPct, calcWidthPct, totalPx, openToNow, minPx) {
        const sorted = [...jobs].filter(j => j.workStart).sort((a, b) => new Date(a.workStart) - new Date(b.workStart));
        const lanes = []; // เก็บตำแหน่ง % ฝั่งขวาสุดของแต่ละเลน (เพื่อกันภาพทับกัน)
        
        // กำหนดความกว้างขั้นต่ำประมาณ 160px เพื่อให้เห็นรหัสงานและชื่องานครบถ้วน
        const MIN_PX = minPx || 160; 
        const minWidthPct = totalPx ? (MIN_PX / totalPx) * 100 : 0;
        
        sorted.forEach(job => {
            job.renderWidth = undefined;   // ล้างค่าจากการวาดครั้งก่อน
            let start = new Date(job.workStart);
            let end = jobEndDate(job, openToNow);
            
            if (start < startBound) start = new Date(startBound);
            if (end > endBound) end = new Date(endBound);
            if (end <= start) return;

            const left = calcLeftPct(start);
            const width = calcWidthPct(start, end);
            
            // ความกว้างที่จะแสดงผลจริง (ป้องกันไม่ให้สั้นกว่าค่าขั้นต่ำ)
            const renderWidth = Math.max(minWidthPct, width);
            const rightPct = left + renderWidth; // จุดที่แท่งงานนี้จะไปสิ้นสุดบนหน้าจอ

            let placed = false;
            for (let i = 0; i < lanes.length; i++) {
                // เช็คว่าพื้นที่สายตาในเลนนี้ ว่างพอสำหรับตำแหน่งเริ่มต้นของงานนี้หรือไม่
                if (lanes[i] <= left) {
                    lanes[i] = rightPct;
                    job.lane = i;
                    placed = true;
                    break;
                }
            }
            if (!placed) {
                lanes.push(rightPct);
                job.lane = lanes.length - 1;
            }
            job.renderLeft = Math.max(0, left);
            job.renderWidth = renderWidth;
            job.renderStart = start;   // ช่วงที่ตัดตามขอบเขตแล้ว — ใช้วางช่วงพักงาน
            job.renderEnd = end;
        });
        
        return { processedJobs: sorted, totalLanes: lanes.length };
    }

      function getDatesInRange(start, end) {
        const dates = [];
        let curr = new Date(start);
        curr.setHours(0,0,0,0);
        let endD = new Date(end);
        endD.setHours(0,0,0,0);
        
        while(curr <= endD) {
            dates.push(new Date(curr));
            curr.setDate(curr.getDate() + 1);
        }
        return dates;
      }

      // วาดไทม์ไลน์แบบสลับแกน — cols: [{ head, cls, jobs, calcLeft, calcWidth, start, end, now, timeText }] · ticks: [{ label, cls }]
      function renderSwapped(container, { corner, axisW, ticks, totalPx, cols, openToNow, emptyW, bands, emptyText }) {
        let overflowPx = 0;
        const built = cols.map((c) => {
          const { processedJobs, totalLanes } = calculateTimelineLanes(c.jobs, c.start, c.end, c.calcLeft, c.calcWidth, totalPx, openToNow, SWAP_MIN_BAR);
          const bars = processedJobs.map((job) => {
            if (job.renderWidth === undefined) return "";
            overflowPx = Math.max(overflowPx, Math.ceil((job.renderLeft + job.renderWidth - 100) / 100 * totalPx));
            return `<div class="timeline-bar ${statusColors[job.status] || "bg-slate-500"}"
                style="top:${job.renderLeft}%; height:${job.renderWidth}%; left:${6 + job.lane * SWAP_LANE_WIDTH}px; width:${SWAP_LANE_WIDTH - 6}px;"
                onclick="openJobDetail('${job.id}')" title="${barTitle(job, c.timeText(job))}">
                ${holdOverlayHtml(job, c.calcLeft, true)}<span class="tl-label">${job.onHold ? "⏸ " : ""}${job.id} ${job.title}</span></div>`;
          }).join("");
          return { c, bars, w: Math.max(emptyW, totalLanes * SWAP_LANE_WIDTH + 8) };
        });
        const keep = [container.scrollLeft, container.scrollTop];
        const tickH = totalPx / ticks.length;
        container.innerHTML = !cols.length ? `<div class="p-8 text-center text-slate-400 text-sm">${emptyText || "ไม่พบข้อมูล"}</div>` : `
          <div class="tlv" style="--axis:${axisW}px">
            <div class="tlv-row tlv-head"><div class="tlv-axis">${corner}</div>${built.map((b) => `<div class="tlv-col ${b.c.cls || ""}" style="--w:${b.w}px"><div class="tlv-col-name">${b.c.head}</div></div>`).join("")}</div>
            <div class="tlv-row tlv-body" style="padding-bottom:${overflowPx ? overflowPx + 6 : 0}px"><div class="tlv-axis">${ticks.map((t) => `<div class="tlv-tick ${t.cls || ""}" style="height:${tickH}px">${t.label}</div>`).join("")}</div>${built.map((b) => `<div class="tlv-col ${b.c.cls || ""}" style="--w:${b.w}px"><div class="tlv-grid" style="height:${totalPx}px;background-size:100% ${tickH}px">${bands || ""}${b.bars}${b.c.now === undefined ? "" : `<div class="timeline-now" style="top:${b.c.now}%" title="ตอนนี้ ${fmtTime(new Date())}"></div>`}</div></div>`).join("")}</div>
          </div>`;
        container.scrollLeft = keep[0]; container.scrollTop = keep[1];
      }
      // เลื่อนให้เห็นคอลัมน์ที่ i (เว้นคอลัมน์ก่อนหน้า 1 คอลัมน์)
      function scrollToSwapCol(container, i) {
        const col = container.querySelectorAll(".tlv-head .tlv-col")[Math.max(0, i - 1)];
        container.scrollLeft = col ? col.offsetLeft - col.parentElement.firstElementChild.offsetWidth : 0;
      }
      function updateSwapUI(type) {
        const btn = document.querySelector(`[data-swap="${type}"]`);
        if (btn) btn.setAttribute("aria-pressed", swapped[type] ? "true" : "false");
      }
      function initSwapControls() {
        document.querySelectorAll("[data-swap]").forEach((btn) => {
          const type = btn.dataset.swap;
          updateSwapUI(type);
          btn.addEventListener("click", () => {
            swapped[type] = !swapped[type];
            try { localStorage.setItem(SWAP_KEY(type), swapped[type] ? "1" : "0"); } catch (e) {}
            updateSwapUI(type);
            const c = type === "daily" ? els.timelineDailyContainer : els.timelineTeamContainer;
            c.scrollLeft = c.scrollTop = 0;
            if (type === "daily") { dailyScrollKey = ""; renderTimelineDaily(); } else { teamScrollKey = ""; renderTimelineTeam(); }
          });
        });
      }
      const dailyTimeText = (job) => `${fmtTime(job.workStart)} - ${job.workEnd ? fmtTime(job.workEnd) : (job.status === "in_progress" ? "ยังไม่เสร็จ" : "N/A")}`;
      const teamTimeText = (job) => `${fmtDate(job.workStart, {time:true})} - ${job.workEnd ? fmtDate(job.workEnd, {time:true}) : (job.status === "in_progress" ? "ยังไม่เสร็จ" : "-")}`;

      // รายวันแบบสลับแกน: หัวคอลัมน์ = วันที่, ด้านซ้าย = เวลา 24 ชม.
      function renderTimelineDailySwapped() {
        const jobs = getFilteredJobs(false, "hold");
        const box = els.timelineDailyContainer, todayYMD = toYMD(new Date());
        const totalPx = Math.round(SWAP_HOUR_HEIGHT * ZOOM_STEPS[state.zoomDailyIdx] * 24);
        const dates = getDatesInRange(state.startDate, state.endDate);
        const calcLeft = (t) => ((t.getHours() * 60 + t.getMinutes()) / 1440) * 100;
        const calcWidth = (s, e) => ((e - s) / 60000) / 1440 * 100;
        let firstHour = 99, firstCol = -1;
        const cols = dates.map((day, i) => {
          const start = new Date(day), end = new Date(day);
          start.setHours(0, 0, 0, 0); end.setHours(23, 59, 59, 999);
          const dayJobs = jobs.filter((j) => new Date(j.workStart) <= end && jobEndDate(j, "hold") >= start);
          const isToday = toYMD(day) === todayYMD, isWeekend = day.getDay() === 0 || day.getDay() === 6;
          dayJobs.forEach((j) => { const s = new Date(j.workStart); if (s >= start) firstHour = Math.min(firstHour, s.getHours()); });
          if (firstCol < 0 && dayJobs.length) firstCol = i;
          return { jobs: dayJobs, start, end, calcLeft, calcWidth, timeText: dailyTimeText, cls: isToday ? "is-today" : "", now: isToday ? calcLeft(new Date()) : undefined,
            head: `<span class="min-w-0"><span class="block whitespace-nowrap ${isWeekend && !isToday ? "text-rose-600" : ""}">${new Intl.DateTimeFormat("th-TH", { weekday: "short" }).format(day)} ${fmtShortDate(day)}</span><span class="block text-[10px] text-slate-400 font-normal whitespace-nowrap">${dayJobs.length} งาน${isToday ? " · วันนี้" : ""}</span></span>` };
        });
        renderSwapped(box, { corner: "เวลา", axisW: 60, totalPx, cols, openToNow: "hold", emptyW: 104, ticks: Array.from({ length: 24 }, (_, h) => ({ label: pad(h) + ":00" })) });
        const rangeKey = toYMD(state.startDate) + toYMD(state.endDate) + state.technicianId;
        if (dailyScrollKey !== rangeKey && box.offsetParent) {
          dailyScrollKey = rangeKey;
          box.scrollTop = (totalPx / 24) * (firstHour === 99 ? 7 : Math.max(0, firstHour - 1));
          const t = dates.findIndex((d) => toYMD(d) === todayYMD);
          scrollToSwapCol(box, t >= 0 ? t : Math.max(0, firstCol));
        }
        updateZoomUI("daily");
      }

      // ทีมแบบสลับแกน: หัวคอลัมน์ = ช่าง, ด้านซ้าย = วันที่
      function renderTimelineTeamSwapped() {
        const jobs = getFilteredJobs(false, true);
        const box = els.timelineTeamContainer, todayYMD = toYMD(new Date());
        const dates = getDatesInRange(state.startDate, state.endDate), n = dates.length;
        const totalPx = Math.round(SWAP_DAY_HEIGHT * ZOOM_STEPS[state.zoomTeamIdx] * n);
        const start = new Date(state.startDate), end = new Date(state.endDate);
        start.setHours(0, 0, 0, 0); end.setHours(23, 59, 59, 999);
        const calcLeft = (t) => ((t - start) / (end - start)) * 100;
        const calcWidth = (s, e) => ((e - s) / (end - start)) * 100;
        let bands = "";
        const ticks = dates.map((day, i) => {
          const isToday = toYMD(day) === todayYMD, isWeekend = day.getDay() === 0 || day.getDay() === 6;
          if (isToday || isWeekend) bands += `<div class="tl-day-col ${isToday ? "is-today" : "is-weekend"}" style="top:${(i / n) * 100}%; height:${100 / n}%"></div>`;
          return { label: `${new Intl.DateTimeFormat("th-TH", { weekday: "narrow" }).format(day)} ${fmtShortDate(day)}`, cls: `${isToday ? "is-today" : ""} ${isWeekend ? "is-weekend" : ""}` };
        });
        const cols = mockData.technicians.filter((t) => t.id !== "all" && (state.technicianId === "all" || t.id === state.technicianId)).map((tech) => {
          const techJobs = jobs.filter((j) => j.technicianId === tech.id);
          return { jobs: techJobs, start, end, calcLeft, calcWidth, timeText: teamTimeText,
            head: `${renderAvatarLabel(tech, "h-7 w-7 rounded-lg text-[11px] flex-none")}<span class="min-w-0"><span class="block text-[11px] leading-tight truncate" title="${tech.name}">${tech.name}</span><span class="block text-[10px] text-slate-400 font-normal">${techJobs.length} งาน</span></span>` };
        });
        renderSwapped(box, { corner: "วันที่", axisW: 84, totalPx, cols, ticks, bands, openToNow: true, emptyW: 150, emptyText: "ไม่พบข้อมูลช่าง" });
        const rangeKey = toYMD(state.startDate) + toYMD(state.endDate) + state.technicianId;
        if (teamScrollKey !== rangeKey && box.offsetParent) {
          teamScrollKey = rangeKey;
          let idx = dates.findIndex((d) => toYMD(d) === todayYMD);
          if (idx < 0) { const first = jobs.filter((j) => j.workStart).map((j) => new Date(j.workStart)).sort((a, b) => a - b)[0];
            idx = first ? Math.max(0, Math.floor((first - start) / 864e5)) : 0; }
          box.scrollTop = Math.max(0, (idx - 1) * (totalPx / n));
        }
        updateZoomUI("team");
      }

      let dailyScrollKey = "";   // ช่วงเวลาที่เลื่อนอัตโนมัติไปแล้ว (เลื่อนเองแล้วไม่ดึงกลับ)
      function renderTimelineDaily() {
        if (swapped.daily) return renderTimelineDailySwapped();
        const jobs = getFilteredJobs(false, "hold");
        let firstHour = 99;
        const dates = getDatesInRange(state.startDate, state.endDate);
        const zoom = ZOOM_STEPS[state.zoomDailyIdx];
        const totalPx = Math.round(BASE_HOUR_WIDTH * zoom * 24);

        let headerCellsHtml = "";
        for(let i=0; i<24; i++) {
            headerCellsHtml += `<div class="timeline-header-cell">${pad(i)}:00</div>`;
        }
        let headerHtml = `<div class="timeline-sidebar">วันที่</div><div class="timeline-header-content" style="min-width:${totalPx}px;">${headerCellsHtml}</div>`;
        
        let bodyHtml = "";
        
        dates.forEach(day => {
            const dayYMD = toYMD(day);
            const startOfDay = new Date(day);
            startOfDay.setHours(0,0,0,0);
            const endOfDay = new Date(day);
            endOfDay.setHours(23,59,59,999);
            
            const dayJobs = jobs.filter(j => {
                const s = new Date(j.workStart);
                const e = jobEndDate(j, "hold");
                return s <= endOfDay && e >= startOfDay;
            });

            const calcLeft = (t) => ((t.getHours() * 60 + t.getMinutes()) / 1440) * 100;
            const calcWidth = (s, e) => ((e - s) / 60000) / 1440 * 100;

            // ส่ง totalPx เพื่อให้แท่งงานกว้างอย่างน้อย 160px (เห็นเลขที่งาน + ชื่อ) และจัดเลนไม่ทับกัน
            const { processedJobs, totalLanes } = calculateTimelineLanes(dayJobs, startOfDay, endOfDay, calcLeft, calcWidth, totalPx, "hold");

            // 40px per lane + 20px padding
            const rowHeight = totalLanes === 0 ? 60 : Math.max(60, (totalLanes * 34) + 16);
            const isToday = dayYMD === toYMD(new Date());
            const isWeekend = day.getDay() === 0 || day.getDay() === 6;
            // ชั่วโมงแรกที่มีงาน "เริ่ม" (งานต่อเนื่องจากเมื่อวานไม่นับ ไม่งั้นเลื่อนไป 00:00 ตลอด)
            dayJobs.forEach((j) => { const s = new Date(j.workStart); if (s >= startOfDay) firstHour = Math.min(firstHour, s.getHours()); });
            
            let barsHtml = "";
            processedJobs.forEach(job => {
                if(job.renderWidth === undefined) return;
                const bgColor = statusColors[job.status] || "bg-slate-500";
                const topPos = 8 + (job.lane * 34);
                barsHtml += `
                    <div class="timeline-bar ${bgColor}" 
                         style="left: ${job.renderLeft}%; width: ${Math.max(1, job.renderWidth)}%; top: ${topPos}px;"
                         onclick="openJobDetail('${job.id}')"
                         title="${barTitle(job, `${fmtTime(job.workStart)} - ${job.workEnd ? fmtTime(job.workEnd) : (job.status === "in_progress" ? "ยังไม่เสร็จ" : "N/A")}`)}">
                        ${holdOverlayHtml(job, calcLeft)}<span class="tl-label">${job.onHold ? "⏸ " : ""}${job.id} ${job.title}</span>
                    </div>
                `;
            });

            // วันนี้: เส้นสีแดง ณ เวลาปัจจุบัน
            const nowLine = isToday ? `<div class="timeline-now" style="left:${calcLeft(new Date())}%" title="ตอนนี้ ${fmtTime(new Date())}"></div>` : "";
            bodyHtml += `
                <div class="timeline-row ${isToday ? "is-today" : ""}" style="height: ${rowHeight}px;">
                    <div class="timeline-sidebar flex-col !items-start justify-center gap-0.5">
                        <span class="text-[13px] ${isWeekend && !isToday ? "text-rose-600" : ""}">${new Intl.DateTimeFormat("th-TH", { weekday: "short" }).format(day)} ${fmtShortDate(day)}${isToday ? ' <span class="text-[10px] font-bold">· วันนี้</span>' : ""}</span>
                        <span class="text-[10px] text-slate-400 font-normal">${dayJobs.length} งาน</span>
                    </div>
                    <div class="timeline-content" style="min-width:${totalPx}px; background-size: calc(100% / 24) 100%;">
                        ${barsHtml}${nowLine}
                    </div>
                </div>
            `;
        });

        const prevLeft = els.timelineDailyContainer.scrollLeft;
        els.timelineDailyContainer.innerHTML = `
            <div class="timeline-header">${headerHtml}</div>
            <div class="timeline-body">${bodyHtml}</div>
        `;
        // เลื่อนไปที่ชั่วโมงแรกที่มีงาน (เว้น 1 ชม.) ครั้งแรก / เปลี่ยนช่วงเวลา — ไม่มีงานเริ่มที่ 07:00
        const rangeKey = toYMD(state.startDate) + toYMD(state.endDate) + state.technicianId;
        if (dailyScrollKey !== rangeKey && els.timelineDailyContainer.offsetParent) {   // แท็บซ่อนอยู่ เลื่อนไม่ได้ => รอเปิดแท็บ
            dailyScrollKey = rangeKey;
            const hr = firstHour === 99 ? 7 : Math.max(0, firstHour - 1);
            els.timelineDailyContainer.scrollLeft = (totalPx / 24) * hr;
        } else {
            els.timelineDailyContainer.scrollLeft = prevLeft;
        }
        updateZoomUI("daily");
      }

      let teamScrollKey = "";   // ช่วงเวลาที่เลื่อนอัตโนมัติไปแล้ว
      function renderTimelineTeam() {
        if (swapped.team) return renderTimelineTeamSwapped();
        const jobs = getFilteredJobs(false, true);
        const dates = getDatesInRange(state.startDate, state.endDate);
        const totalDays = dates.length;
        const zoom = ZOOM_STEPS[state.zoomTeamIdx];
        const totalPx = Math.round(BASE_DAY_WIDTH * zoom * totalDays);

        // หัวคอลัมน์วัน: วันนี้ = พื้นฟ้า, เสาร์-อาทิตย์ = ตัวแดง / แถบพื้นหลังของวันเดียวกันในทุกแถว
        const todayYMD = toYMD(new Date());
        let headerCellsHtml = "";
        let dayColsHtml = "";
        dates.forEach((day, i) => {
            const isToday = toYMD(day) === todayYMD, isWeekend = day.getDay() === 0 || day.getDay() === 6;
            headerCellsHtml += `<div class="timeline-header-cell border-l border-slate-200 ${isToday ? "is-today" : ""} ${isWeekend ? "is-weekend" : ""}">${new Intl.DateTimeFormat("th-TH", { weekday: "narrow" }).format(day)} ${fmtShortDate(day)}</div>`;
            if (isToday || isWeekend) dayColsHtml += `<div class="tl-day-col ${isToday ? "is-today" : "is-weekend"}" style="left:${(i / totalDays) * 100}%; width:${100 / totalDays}%"></div>`;
        });
        let headerHtml = `<div class="timeline-sidebar">ชื่อช่าง</div><div class="timeline-header-content" style="min-width:${totalPx}px;">${headerCellsHtml}</div>`;

        const startBound = new Date(state.startDate);
        startBound.setHours(0,0,0,0);
        const endBound = new Date(state.endDate);
        endBound.setHours(23,59,59,999);
        const totalMs = endBound - startBound;

        // Filter valid technicians to show
        const techsToShow = mockData.technicians.filter(t => t.id !== 'all' && (state.technicianId === 'all' || t.id === state.technicianId));
        
        let bodyHtml = "";
        
        techsToShow.forEach(tech => {
            const techJobs = jobs.filter(j => j.technicianId === tech.id);
            
            const calcLeft = (t) => ((t - startBound) / totalMs) * 100;
            const calcWidth = (s, e) => ((e - s) / totalMs) * 100;

            // ส่ง totalPx เพื่อให้แท่งงานกว้างอย่างน้อย 160px (เดิมแท่งงานสั้นเหลือแค่ตัว "D")
            const { processedJobs, totalLanes } = calculateTimelineLanes(techJobs, startBound, endBound, calcLeft, calcWidth, totalPx, true);
            
            const rowHeight = totalLanes === 0 ? 70 : Math.max(70, (totalLanes * 34) + 20);
            
            let barsHtml = "";
            processedJobs.forEach(job => {
                if(job.renderWidth === undefined) return;
                const bgColor = statusColors[job.status] || "bg-slate-500";
                const topPos = 10 + (job.lane * 34);
                barsHtml += `
                    <div class="timeline-bar ${bgColor}" 
                         style="left: ${job.renderLeft}%; width: ${Math.max(0.5, job.renderWidth)}%; top: ${topPos}px;"
                         onclick="openJobDetail('${job.id}')"
                         title="${barTitle(job, `${fmtDate(job.workStart, {time:true})} - ${job.workEnd ? fmtDate(job.workEnd, {time:true}) : (job.status === "in_progress" ? "ยังไม่เสร็จ" : "-")}`)}">
                        ${holdOverlayHtml(job, calcLeft)}<span class="tl-label">${job.onHold ? "⏸ " : ""}${job.id} ${job.title}</span>
                    </div>
                `;
            });

            bodyHtml += `
                <div class="timeline-row" style="height: ${rowHeight}px;">
                    <div class="timeline-sidebar gap-2">
                        ${renderAvatarLabel(tech, "h-8 w-8 rounded-lg text-xs")}
                        <div class="min-w-0 flex-1">
                            <div class="text-[11px] leading-tight truncate">${tech.name}</div>
                            <div class="text-[9px] text-slate-400 font-normal mt-0.5">${techJobs.length} งาน</div>
                        </div>
                    </div>
                    <div class="timeline-content" style="min-width:${totalPx}px; background-size: calc(100% / ${totalDays}) 100%;">
                        ${dayColsHtml}${barsHtml}
                    </div>
                </div>
            `;
        });

        if (techsToShow.length === 0) {
            bodyHtml = `<div class="p-8 text-center text-slate-400 text-sm">ไม่พบข้อมูลช่าง</div>`;
        }

        const prevLeft = els.timelineTeamContainer.scrollLeft;
        els.timelineTeamContainer.innerHTML = `
            <div class="timeline-header">${headerHtml}</div>
            <div class="timeline-body">${bodyHtml}</div>
        `;
        // เลื่อนไปวันนี้ (ถ้าอยู่ในช่วง) หรือวันแรกที่มีงาน — ครั้งแรก / เปลี่ยนช่วงเวลา
        const rangeKey = toYMD(state.startDate) + toYMD(state.endDate) + state.technicianId;
        if (teamScrollKey !== rangeKey && els.timelineTeamContainer.offsetParent) {
            teamScrollKey = rangeKey;
            let idx = dates.findIndex((d) => toYMD(d) === todayYMD);
            if (idx < 0) { const first = jobs.filter((j) => j.workStart).map((j) => new Date(j.workStart)).sort((a, b) => a - b)[0];
                idx = first ? Math.max(0, Math.floor((first - startBound) / 864e5)) : 0; }
            els.timelineTeamContainer.scrollLeft = Math.max(0, (idx - 1) * (totalPx / totalDays));
        } else {
            els.timelineTeamContainer.scrollLeft = prevLeft;
        }
        updateZoomUI("team");
      }

      // --- Export Excel (ไทม์ไลน์ + รายการข้อมูล) ---

      // เวลาทำงานสุทธิ (หักช่วงพักงาน)
      function getJobDurationText(job) {
        const net = jobNetMs(job);
        if (net !== null) return formatDurationText(net);
        return job.workDuration || "-";
      }

      function getJobListSheetRows(jobs) {
        const header = [
          "เลขที่งาน", "ชื่องาน", "ช่างผู้รับผิดชอบ", "บทบาท", "สถานะ",
          "วันที่แจ้งซ่อม", "ผู้แจ้ง", "เบอร์โทร", "สถานที่",
          "วันที่เข้าดำเนินการ", "เวลาเข้าดำเนินการ",
          "วันที่เสร็จสิ้น", "เวลาเสร็จสิ้น", "ระยะเวลาทำงาน (หักพักงาน)", "เวลาพักงาน", "ช่วงพักงาน",
          "รายละเอียด/สาเหตุที่แจ้งซ่อม", "วิธีที่ช่างแก้ไขปัญหา",
        ];
        const rows = jobs.map((job) => {
          const tech = getJobTech(job);
          const status = mockData.status[job.status]?.label || job.status || "-";
          return [
            job.id || "-",
            job.title || "-",
            tech.name,
            tech.role,
            status,
            job.reportDate ? fmtDate(job.reportDate, { time: true }) : "-",
            job.reporter || "-",
            job.phone || "-",
            job.location || "-",
            job.workStart ? fmtDate(job.workStart) : "-",
            job.workStart ? fmtTime(job.workStart) : "-",
            job.workEnd ? fmtDate(job.workEnd) : "-",
            job.workEnd ? fmtTime(job.workEnd) : "-",
            getJobDurationText(job),
            jobHoldMs(job) ? formatDurationText(jobHoldMs(job)) : "-",
            jobHolds(job).length ? jobHolds(job).map(holdRangeText).join("\n") : "-",
            job.issueDetail || "-",
            job.solution || "-",
          ];
        });
        return [header, ...rows];
      }

      // ชุดสีสำหรับระบายเซลล์ตามรหัสงาน (สีเดียวกันเสมอสำหรับรหัสงานเดียวกัน)
      const JOB_COLOR_PALETTE = [
        { bg: "FFDCEFFB", font: "FF004A6F" },
        { bg: "FFDCFCE7", font: "FF14532D" },
        { bg: "FFFEF3C7", font: "FF78350F" },
        { bg: "FFFCE7F3", font: "FF831843" },
        { bg: "FFEDE9FE", font: "FF4C1D95" },
        { bg: "FFFFE4E6", font: "FF881337" },
        { bg: "FFE0E7FF", font: "FF312E81" },
        { bg: "FFD1FAE5", font: "FF065F46" },
        { bg: "FFFFEDD5", font: "FF7C2D12" },
        { bg: "FFCCFBF1", font: "FF134E4A" },
        { bg: "FFFAE8FF", font: "FF701A75" },
        { bg: "FFE2E8F0", font: "FF1E293B" },
      ];
      const jobColorCache = {};
      function getJobColor(jobId) {
        const key = String(jobId || "-");
        if (jobColorCache[key]) return jobColorCache[key];
        let hash = 0;
        for (let i = 0; i < key.length; i++) hash = (hash * 31 + key.charCodeAt(i)) >>> 0;
        const color = JOB_COLOR_PALETTE[hash % JOB_COLOR_PALETTE.length];
        jobColorCache[key] = color;
        return color;
      }

      const THIN_BORDER = { style: "thin", color: { argb: "FFD9DEE4" } };
      const CELL_BORDER = { top: THIN_BORDER, left: THIN_BORDER, bottom: THIN_BORDER, right: THIN_BORDER };

      function styleHeaderRow(row) {
        row.eachCell((cell) => {
          cell.font = { name: "Tahoma", bold: true, size: 10, color: { argb: "FFFFFFFF" } };
          cell.fill = { type: "pattern", pattern: "solid", fgColor: { argb: "FF006B9F" } };
          cell.alignment = { vertical: "middle", horizontal: "center", wrapText: true };
          cell.border = CELL_BORDER;
        });
        row.height = 22;
      }

      // จัดสรร "เลน" (lane) ให้กับงานที่เวลาทับกัน (index-based) แบบเดียวกับอัลกอริทึม
      // calculateTimelineLanes ที่หน้าเว็บใช้แสดงผลไทม์ไลน์ ป้องกันไม่ให้งานคาบเกี่ยวกันถูกยัดรวมในช่องเดียว
      function assignLanesByIndex(items) {
        items.sort((a, b) => a.startIdx - b.startIdx || a.endIdx - b.endIdx);
        const laneEnd = [];
        items.forEach((it) => {
          let lane = laneEnd.findIndex((endIdx) => endIdx < it.startIdx);
          if (lane === -1) { lane = laneEnd.length; laneEnd.push(it.endIdx); }
          else laneEnd[lane] = it.endIdx;
          it.lane = lane;
        });
        return Math.max(1, laneEnd.length);
      }

      // แผ่นไทม์ไลน์รายวัน: แต่ละวันจะถูกแบ่งเป็นหลาย "เลน" ย่อย (แถวซ้อนใต้กัน) เพื่อไม่ให้งานที่
      // เวลาทับกันในชั่วโมงเดียวกันปนกันอยู่ในช่องเดียว — เหมือนแท่งงานหลายแถวบนหน้าเว็บ
      function getDailyTimelineBlocks() {
        const jobs = getFilteredJobs(false, "hold");
        const dates = getDatesInRange(state.startDate, state.endDate);
        return dates.map((day) => {
          const startOfDay = new Date(day); startOfDay.setHours(0, 0, 0, 0);
          const endOfDay = new Date(day); endOfDay.setHours(23, 59, 59, 999);

          const items = jobs
            .filter((j) => {
              const s = new Date(j.workStart);
              const e = jobEndDate(j, "hold");
              return s <= endOfDay && e >= startOfDay;
            })
            .map((j) => {
              let s = new Date(j.workStart);
              let e = jobEndDate(j, "hold");
              if (s < startOfDay) s = new Date(startOfDay);
              if (e > endOfDay) e = new Date(endOfDay);
              let startIdx = s.getHours();
              let endIdx = e.getHours();
              if (e.getMinutes() === 0 && e.getSeconds() === 0 && endIdx > startIdx) endIdx -= 1;
              endIdx = Math.min(23, Math.max(startIdx, endIdx));
              return { id: j.id, title: j.title, startIdx, endIdx };
            });

          const laneCount = assignLanesByIndex(items);
          const laneRows = Array.from({ length: laneCount }, () => Array.from({ length: 24 }, () => null));
          items.forEach((it) => {
            for (let h = it.startIdx; h <= it.endIdx; h++) laneRows[it.lane][h] = { id: it.id, title: it.title };
          });

          return { label: fmtShortDate(day), laneRows };
        });
      }

      // แผ่นไทม์ไลน์ทีม: แต่ละช่างแบ่งเป็นหลาย "เลน" ย่อยตามงานที่ช่วงวันที่ทับกัน
      function getTeamTimelineBlocks() {
        const jobs = getFilteredJobs(false, true);
        const dates = getDatesInRange(state.startDate, state.endDate);
        const rangeStart = dates[0];
        const dayMs = 24 * 60 * 60 * 1000;
        const dateIndex = (d) => {
          const dd = new Date(d); dd.setHours(0, 0, 0, 0);
          return Math.round((dd - rangeStart) / dayMs);
        };
        const clamp = (v) => Math.min(dates.length - 1, Math.max(0, v));

        const techsToShow = mockData.technicians.filter(
          (t) => t.id !== "all" && (state.technicianId === "all" || t.id === state.technicianId)
        );

        const rows = techsToShow.map((tech) => {
          const items = jobs
            .filter((j) => j.technicianId === tech.id)
            .map((j) => {
              const s = new Date(j.workStart);
              const e = jobEndDate(j, true);
              const startIdx = clamp(dateIndex(s));
              const endIdx = Math.max(startIdx, clamp(dateIndex(e)));
              return { id: j.id, title: j.title, startIdx, endIdx };
            });

          const laneCount = assignLanesByIndex(items);
          const laneRows = Array.from({ length: laneCount }, () => Array.from({ length: dates.length }, () => null));
          items.forEach((it) => {
            for (let d = it.startIdx; d <= it.endIdx; d++) laneRows[it.lane][d] = { id: it.id, title: it.title };
          });

          return { label: tech.name, laneRows };
        });

        return { dates, rows };
      }

      // เติมข้อมูลลงแถวเลนเดียว (แต่ละช่องมีได้อย่างมาก 1 งาน) พร้อมระบายสีตามรหัสงาน
      // และ merge เซลล์ที่เป็นรหัสงานเดียวกันติดต่อกัน
      function fillLaneRow(ws, row, laneCells, colOffset) {
        const rowNum = row.number;
        for (let i = 0; i < laneCells.length; i++) {
          const col = colOffset + i;
          const cellData = laneCells[i];
          const cell = row.getCell(col);
          cell.alignment = { vertical: "middle", horizontal: "center", wrapText: true };
          cell.border = CELL_BORDER;

          if (!cellData) { cell.value = ""; continue; }

          let endIdx = i;
          while (endIdx + 1 < laneCells.length && laneCells[endIdx + 1] && laneCells[endIdx + 1].id === cellData.id) endIdx++;
          const color = getJobColor(cellData.id);
          const startCol = colOffset + i;
          const endCol = colOffset + endIdx;
          for (let c = startCol; c <= endCol; c++) {
            const cc = row.getCell(c);
            cc.fill = { type: "pattern", pattern: "solid", fgColor: { argb: color.bg } };
            cc.font = { name: "Tahoma", size: 9, bold: true, color: { argb: color.font } };
            cc.alignment = { vertical: "middle", horizontal: "center", wrapText: true };
            cc.border = CELL_BORDER;
          }
          row.getCell(startCol).value = `${cellData.id}\n${cellData.title}`;
          if (endCol > startCol) ws.mergeCells(rowNum, startCol, rowNum, endCol);
          i = endIdx;
        }
      }

      // เพิ่มบล็อกแถว (label + เลนย่อยหลายแถว) ลงชีต แล้ว merge ช่องป้ายกำกับตามแนวตั้งให้ครอบทุกเลน
      function addLaneBlock(ws, label, laneRows) {
        const firstRowNum = ws.rowCount + 1;
        laneRows.forEach((laneCells) => {
          const row = ws.addRow([""]);
          fillLaneRow(ws, row, laneCells, 2);
          row.height = 30;
        });
        const lastRowNum = ws.rowCount;
        const labelCell = ws.getCell(firstRowNum, 1);
        labelCell.value = label;
        labelCell.font = { name: "Tahoma", bold: true, size: 10 };
        labelCell.alignment = { vertical: "middle", horizontal: "left", wrapText: true };
        for (let r = firstRowNum; r <= lastRowNum; r++) ws.getCell(r, 1).border = CELL_BORDER;
        if (lastRowNum > firstRowNum) ws.mergeCells(firstRowNum, 1, lastRowNum, 1);
      }

      function addDailyTimelineSheet(wb, jobs) {
        const ws = wb.addWorksheet("ไทม์ไลน์รายวัน", { views: [{ state: "frozen", xSplit: 1, ySplit: 1 }] });
        const header = ["วันที่", ...Array.from({ length: 24 }, (_, i) => `${pad(i)}:00`)];
        styleHeaderRow(ws.addRow(header));
        getDailyTimelineBlocks(jobs).forEach(({ label, laneRows }) => addLaneBlock(ws, label, laneRows));
        ws.getColumn(1).width = 14;
        for (let c = 2; c <= 25; c++) ws.getColumn(c).width = 15;
      }

      function addTeamTimelineSheet(wb, jobs) {
        const ws = wb.addWorksheet("ไทม์ไลน์ทีม", { views: [{ state: "frozen", xSplit: 1, ySplit: 1 }] });
        const { dates, rows } = getTeamTimelineBlocks(jobs);
        const header = ["ช่าง", ...dates.map((d) => fmtShortDate(d))];
        styleHeaderRow(ws.addRow(header));
        rows.forEach(({ label, laneRows }) => addLaneBlock(ws, label, laneRows));
        ws.getColumn(1).width = 20;
        for (let c = 2; c <= dates.length + 1; c++) ws.getColumn(c).width = 18;
      }

      function addJobListSheet(wb, jobs) {
        const ws = wb.addWorksheet("รายการข้อมูล");
        const [header, ...rows] = getJobListSheetRows(jobs);
        styleHeaderRow(ws.addRow(header));
        rows.forEach((r) => {
          const row = ws.addRow(r);
          row.eachCell((cell) => {
            cell.border = CELL_BORDER;
            cell.font = { name: "Tahoma", size: 9 };
            cell.alignment = { vertical: "middle", wrapText: true };
          });
        });
        ws.columns.forEach((col, i) => { col.width = i === 0 ? 14 : 22; });
      }

      async function downloadWorkbook(wb, filenamePrefix) {
        const buffer = await wb.xlsx.writeBuffer();
        const blob = new Blob([buffer], { type: "application/octet-stream" });
        const now = new Date();
        const stamp = `${now.getFullYear()}${pad(now.getMonth() + 1)}${pad(now.getDate())}_${pad(now.getHours())}${pad(now.getMinutes())}`;
        const url = URL.createObjectURL(blob);
        const a = document.createElement("a");
        a.href = url;
        a.download = `${filenamePrefix}_${stamp}.xlsx`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
      }

      async function exportTimelineDaily() {
        const jobs = getFilteredJobs();
        if (!jobs.length) { Swal.fire({ icon: "info", title: "ไม่มีข้อมูลสำหรับส่งออก", confirmButtonColor: "#006B9F" }); return; }
        const wb = new ExcelJS.Workbook();
        addDailyTimelineSheet(wb, jobs);
        addJobListSheet(wb, jobs);
        await downloadWorkbook(wb, "ไทม์ไลน์รายวัน");
      }

      async function exportTimelineTeam() {
        const jobs = getFilteredJobs();
        if (!jobs.length) { Swal.fire({ icon: "info", title: "ไม่มีข้อมูลสำหรับส่งออก", confirmButtonColor: "#006B9F" }); return; }
        const wb = new ExcelJS.Workbook();
        addTeamTimelineSheet(wb, jobs);
        addJobListSheet(wb, jobs);
        await downloadWorkbook(wb, "ไทม์ไลน์ทีม");
      }

      function bindExportButtons() {
        byId("btnExportTimelineDaily")?.addEventListener("click", exportTimelineDaily);
        byId("btnExportTimelineTeam")?.addEventListener("click", exportTimelineTeam);
      }

      // --- Zoom controls (ซูมเข้า/ออก ไทม์ไลน์) ---

      function updateZoomUI(type) {
        const idx = type === "daily" ? state.zoomDailyIdx : state.zoomTeamIdx;
        const label = type === "daily" ? els.zoomLabelDaily : els.zoomLabelTeam;
        const btnIn = type === "daily" ? els.btnZoomInDaily : els.btnZoomInTeam;
        const btnOut = type === "daily" ? els.btnZoomOutDaily : els.btnZoomOutTeam;
        if (label) label.textContent = `${Math.round(ZOOM_STEPS[idx] * 100)}%`;
        if (btnIn) btnIn.disabled = idx >= ZOOM_STEPS.length - 1;
        if (btnOut) btnOut.disabled = idx <= 0;
      }

      function setZoom(type, newIdx, container, anchorClientX, anchorClientY) {
        const clampedIdx = Math.max(0, Math.min(ZOOM_STEPS.length - 1, newIdx));
        const key = type === "daily" ? "zoomDailyIdx" : "zoomTeamIdx";
        if (state[key] === clampedIdx) return;

        // สลับแกน: เวลาอยู่แนวตั้ง => คงตำแหน่งแนวตั้ง
        if (swapped[type] && container) {
          const y = anchorClientY !== undefined ? anchorClientY - container.getBoundingClientRect().top : container.clientHeight / 2;
          const headH = () => { const h = container.querySelector(".tlv-head"); return h ? h.offsetHeight : 0; };
          const k = ZOOM_STEPS[clampedIdx] / ZOOM_STEPS[state[key]], at = container.scrollTop + y - headH();
          state[key] = clampedIdx;
          if (type === "daily") renderTimelineDaily(); else renderTimelineTeam();
          container.scrollTop = at * k + headH() - y;
          return;
        }

        // จำตำแหน่งสัดส่วนการเลื่อนสกอลล์ไว้ เพื่อให้จุดที่มองอยู่คงที่ตอนซูม
        let ratio = 0;
        if (container) {
          const rect = container.getBoundingClientRect();
          const anchorX = (anchorClientX ?? rect.left + rect.width / 2) - rect.left + container.scrollLeft;
          ratio = container.scrollWidth > 0 ? anchorX / container.scrollWidth : 0;
        }

        state[key] = clampedIdx;
        const jobs = getFilteredJobs();
        if (type === "daily") renderTimelineDaily(jobs); else renderTimelineTeam(jobs);

        if (container) {
          requestAnimationFrame(() => {
            const newAnchorX = ratio * container.scrollWidth;
            container.scrollLeft = newAnchorX - (anchorClientX !== undefined ? (anchorClientX - container.getBoundingClientRect().left) : container.clientWidth / 2);
          });
        }
      }

      function changeZoom(type, direction, container, anchorClientX, anchorClientY) {
        const key = type === "daily" ? "zoomDailyIdx" : "zoomTeamIdx";
        setZoom(type, state[key] + direction, container, anchorClientX, anchorClientY);
      }

      function resetZoom(type, container) {
        setZoom(type, ZOOM_STEPS.indexOf(1), container);
      }

      function initZoomControls() {
        initSwapControls();
        const configs = [
          { type: "daily", inBtn: els.btnZoomInDaily, outBtn: els.btnZoomOutDaily, resetBtn: els.btnZoomResetDaily, container: els.timelineDailyContainer },
          { type: "team", inBtn: els.btnZoomInTeam, outBtn: els.btnZoomOutTeam, resetBtn: els.btnZoomResetTeam, container: els.timelineTeamContainer },
        ];
        configs.forEach(({ type, inBtn, outBtn, resetBtn, container }) => {
          if (inBtn) inBtn.addEventListener("click", () => changeZoom(type, 1, container));
          if (outBtn) outBtn.addEventListener("click", () => changeZoom(type, -1, container));
          if (resetBtn) resetBtn.addEventListener("click", () => resetZoom(type, container));
          if (container) {
            // รองรับ Ctrl/⌘ + เลื่อนล้อเมาส์เพื่อซูมเข้า-ออก
            container.addEventListener(
              "wheel",
              (e) => {
                if (!(e.ctrlKey || e.metaKey)) return;
                e.preventDefault();
                changeZoom(type, e.deltaY < 0 ? 1 : -1, container, e.clientX, e.clientY);
              },
              { passive: false }
            );
          }
        });
      }

      // --- End Timeline Logic ---

      function calcStats(jobs) {
        const total = jobs.length;
        const completed = jobs.filter((j) => j.status === "completed").length;
        const cencel = jobs.filter((j) => j.status === "cencel").length;
        const pending = jobs.filter((j) => j.status === "pending").length;
        const inProgress = jobs.filter((j) => j.status === "in_progress").length;
        // ชม.ทำงานสุทธิ = เริ่ม→เสร็จ หักช่วงพักงาน
        const totalHours = jobs.reduce((sum, j) => { const net = jobNetMs(j); return net === null ? sum : sum + net / 36e5; }, 0);
        const holdHours = jobs.reduce((sum, j) => jobNetMs(j) === null ? sum : sum + holdMsBetween(j, new Date(j.workStart), new Date(j.workEnd)) / 36e5, 0);
        const onHold = jobs.filter((j) => j.onHold).length;
        const avgHours = total ? totalHours / total : 0;
        const onTime = completed; // Simplified for demo
        const efficiency = total ? Math.round(((completed * 0.55 + onTime * 0.35 + Math.max(0, total - cencel) * 0.1) / total) * 100) : 0;
        const avgRating = 0;
        return { total, completed, cencel, pending, inProgress, totalHours, avgHours, onTime, efficiency, avgRating, holdHours, onHold };
      }

      function renderKPIs(jobs) {
        const s = calcStats(jobs);
        const cards = [
          // งานทั้งหมด ไม่นับงานที่ยกเลิก (เหมือนหน้าหลัก)
          { label: "งานทั้งหมด", value: s.total - s.cencel, icon: "briefcase", hint: s.cencel ? `ไม่รวมยกเลิก ${s.cencel} งาน` : "ตามวันที่แจ้งซ่อม", color: "from-indigo-500 to-blue-500", iconColor: "text-indigo-500" },
          { label: "เสร็จสิ้น", value: s.completed, icon: "check-circle-2", hint: "ปิดงานเรียบร้อย", color: "from-emerald-500 to-teal-500", iconColor: "text-emerald-500" },
          { label: "ตรงเวลา", value: `${s.onTime}/${s.total}`, icon: "clock", hint: "เสร็จก่อนกำหนด", color: "from-sky-500 to-cyan-500", iconColor: "text-sky-500" },
          { label: "ชม.ทำงาน", value: s.totalHours.toFixed(1), icon: "timer", hint: s.holdHours > 0 ? `หักพักงาน ${s.holdHours.toFixed(1)} ชม.${s.onHold ? ` · พักอยู่ ${s.onHold} งาน` : ""}` : `เฉลี่ย ${s.avgHours.toFixed(1)} ชม./งาน`, color: "from-amber-500 to-orange-500", iconColor: "text-amber-500" },
          { label: "คะแนนเฉลี่ย", value: s.avgRating ? s.avgRating.toFixed(1) : "-", icon: "star", hint: "จากผู้แจ้งซ่อม", color: "from-fuchsia-500 to-pink-500", iconColor: "text-fuchsia-500" },
        ];

        els.kpiCards.innerHTML = cards.map((c) => `
          <div class="bg-white rounded-xl p-3 shadow-card border border-slate-100 overflow-hidden relative">
            <div class="absolute -right-4 -top-4 h-12 w-12 bg-gradient-to-br ${c.color} opacity-10 rounded-full"></div>
            <div class="flex items-start justify-between relative">
              <div>
                <p class="text-[11px] font-medium text-slate-500">${c.label}</p>
                <h3 class="mt-0.5 text-lg xs:text-xl font-bold text-slate-950 leading-none">${c.value}</h3>
                <p class="mt-1 text-[10px] text-slate-400">${c.hint}</p>
              </div>
              <div class="p-1.5 rounded-lg bg-slate-50 border border-slate-100">
                 <i data-lucide="${c.icon}" class="w-4 h-4 ${c.iconColor}"></i>
              </div>
            </div>
          </div>
        `).join("");

        els.scoreBadge.textContent = `${s.efficiency}%`;
        if (window.lucide) lucide.createIcons();
      }

      // ======================================================================
      // กลับมาใช้ปฏิทินแบบ Original 100% (Day, Month, Year View)
      // ======================================================================

      function renderMonthEventPill(job) {
        const s = mockData.status[job.status] || { className: 'bg-slate-100 text-slate-800' }; 
        return `<button onclick="openJobDetail('${job.id}')" class="w-full text-left border ${s.className} rounded-xl px-2 py-1.5 mb-1 text-[11px] xs:text-xs leading-tight truncate hover:opacity-80 transition-opacity">${job.onHold ? "⏸ " : ""}<span class="font-semibold">${fmtTime(job.workStart)}</span> ${job.title}</button>`;
      }

      function jobBadge(job, compact = false) {
        const s = mockData.status[job.status] || { className: 'bg-slate-100 text-slate-800' };
        const tech = getJobTech(job);
        return `<button onclick="openJobDetail('${job.id}')" class="event-pill w-full text-left rounded-xl border ${s.className} px-2 py-1.5 mb-1 text-[11px] xs:text-xs leading-tight">
          <div class="font-semibold truncate">${job.onHold ? "⏸ " : ""}${fmtTime(job.workStart)} ${job.title}</div>
          ${compact ? "" : `<div class="opacity-80 truncate">${tech.name}</div>`}
        </button>`;
      }

      function renderCalendar(jobs) {
        els.monthCalendarWrap.classList.toggle("hidden", state.view !== "month");
        els.dayTimelineWrap.classList.toggle("hidden", state.view !== "day");
        els.yearCalendarWrap.classList.toggle("hidden", state.view !== "year");
        
        if (state.view === "month") renderMonthCalendar(jobs);
        if (state.view === "day") renderDayTimeline(jobs);
        if (state.view === "year") renderYearGrid(jobs);
      }

      function renderMonthCalendar(jobs) {
        const year = state.startDate.getFullYear();
        const month = state.startDate.getMonth();
        const first = new Date(year, month, 1);
        const startDay = first.getDay();
        const daysInMonth = new Date(year, month + 1, 0).getDate();
        const cells = [];
        // จอคอม (สูงพอดีจอ): จำนวนชื่องานต่อช่องตามความสูงของแถวจริง (ที่เหลือเป็น "+ อีก N งาน")
        const weeks = Math.ceil((startDay + daysInMonth) / 7);
        const gridH = els.monthCalendar.clientHeight;
        //  ช่องสูง rowH: ส่วนคงที่ 42px (ขอบ 6+6 + เลขวัน 28 + 2), ชื่องาน 32px/รายการ, บรรทัด "+ อีก N งาน" 20px (วัดจากหน้าจริง)
        const fitMode = window.innerWidth >= 1024 && gridH > 0;
        const rowH = fitMode ? gridH / weeks - 1 : 0;   // -1 = เส้นขอบล่าง
        const pillsFor = (n) => {
          if (!fitMode) return n > 2 ? 2 : n;                      // เดิม: 2 รายการแรก
          const all = Math.floor((rowH - 42) / 32);
          return n <= all ? n : Math.max(0, Math.floor((rowH - 42 - 20) / 32));
        };
        
        for (let i = 0; i < startDay; i++) {
          cells.push(`<div class="calendar-day border-b border-r border-slate-100 bg-slate-50/60"></div>`);
        }
        
        for (let day = 1; day <= daysInMonth; day++) {
          const d = new Date(year, month, day);
          const currentYMD = toYMD(d);
          const dayJobs = jobs.filter((j) => toYMD(new Date(j.workStart)) === currentYMD);
          dayJobs.sort((a, b) => new Date(a.workStart) - new Date(b.workStart));
          const isToday = currentYMD === toYMD(new Date());
          const isWeekend = d.getDay() === 0 || d.getDay() === 6;
          const shown = pillsFor(dayJobs.length);
          // มือถือ: จุดสีตามสถานะ (สูงสุด 4) แตะทั้งช่องเพื่อดูงานของวันนั้น / จอใหญ่: ชื่องาน 2 รายการแรก
          const dots = dayJobs.slice(0, 4).map((j) => `<span class="cal-dot ${STATUS_DOT[j.status] || "bg-slate-400"}"></span>`).join("")
            + (dayJobs.length > 4 ? `<span class="text-[9px] font-bold text-slate-400 leading-none">+${dayJobs.length - 4}</span>` : "");
          cells.push(`
            <div class="calendar-day relative border-b border-r border-slate-100 p-1.5 sm:p-2 bg-white hover:bg-slate-50/70 transition overflow-hidden ${isToday ? "is-today" : ""} ${isWeekend ? "is-weekend" : ""}">
              <div class="flex items-center justify-between mb-1 sm:mb-1.5">
                <span class="cal-num ${isToday ? "!bg-indigo-600 !text-white" : "text-slate-500"} h-6 w-6 sm:h-7 sm:w-7 rounded-full inline-flex items-center justify-center text-[12px] sm:text-sm font-semibold">${day}</span>
                ${dayJobs.length ? `<span class="hidden sm:inline text-[10px] px-2 py-0.5 rounded-full bg-slate-100 text-slate-500">${dayJobs.length}</span>` : ""}
              </div>
              <div class="hidden sm:flex flex-col gap-0.5 max-h-[86px] overflow-visible">
                ${dayJobs.slice(0, shown).map((j) => renderMonthEventPill(j)).join("")}
                ${dayJobs.length > shown && (shown || rowH - 42 >= 20) ? `<button onclick="openDayJobs('${currentYMD}')" class="text-[11px] text-indigo-600 font-medium mt-0.5 w-full text-left truncate hover:underline">${shown ? `+ อีก ${dayJobs.length - shown} งาน` : `${dayJobs.length} งาน`}</button>` : ""}
              </div>
              ${fitMode && dayJobs.length && !shown && rowH - 42 < 20 ? `<button type="button" class="hidden sm:block absolute inset-0" onclick="openDayJobs('${currentYMD}')" title="${dayJobs.length} งาน — คลิกเพื่อดู" aria-label="งานวันที่ ${day} (${dayJobs.length} งาน)"></button>` : ""}
              ${dayJobs.length ? `<div class="sm:hidden flex flex-wrap items-center gap-1 px-0.5">${dots}</div>
                <button type="button" class="sm:hidden absolute inset-0" onclick="openDayJobs('${currentYMD}')" aria-label="งานวันที่ ${day} (${dayJobs.length} งาน)"></button>` : ""}
            </div>
          `);
        }
        
        const totalCells = Math.ceil((startDay + daysInMonth) / 7) * 7;
        for (let i = startDay + daysInMonth; i < totalCells; i++) {
          cells.push(`<div class="calendar-day border-b border-r border-slate-100 bg-slate-50/60"></div>`);
        }
        els.monthCalendar.innerHTML = cells.join("");
      }

      function renderDayTimeline(jobs) {
        const hours = Array.from({ length: 24 }, (_, i) => i);
        els.dayTimeline.innerHTML = hours
          .map((h) => {
            const hourJobs = jobs.filter((j) => new Date(j.workStart).getHours() === h);
            return `<div class="flex items-start gap-3 mb-2.5">
        <div class="w-10 shrink-0 pt-3.5 text-[13px] font-bold text-slate-400">${pad(h)}:00</div>
        <div class="flex-1 min-h-[54px] rounded-2xl bg-slate-50 border border-slate-100 p-3.5">
          ${
            hourJobs.length
              ? hourJobs.map((j) => `<div class="mb-1.5 last:mb-0">${jobBadge(j, true)}</div>`).join("")
              : '<span class="text-[13px] font-medium text-slate-300 block">ว่าง</span>'
          }
        </div>
      </div>`;
          })
          .join("");
      }

      function renderYearGrid(jobs) {
        const months = Array.from({ length: 12 }, (_, m) => new Date(state.startDate.getFullYear(), m, 1));
        els.yearGrid.innerHTML = months
          .map((mDate) => {
            const mJobs = jobs.filter((j) => {
              const jobStart = new Date(j.workStart);
              const jobEnd = j.workEnd ? new Date(j.workEnd) : jobStart;
              const monthStart = new Date(mDate.getFullYear(), mDate.getMonth(), 1);
              const monthEnd = new Date(mDate.getFullYear(), mDate.getMonth() + 1, 0, 23, 59, 59);
              return jobStart <= monthEnd && jobEnd >= monthStart;
            });
            const stats = calcStats(mJobs);
            const monthName = new Intl.DateTimeFormat("th-TH", { month: "long" }).format(mDate);
            const topTypes = Object.entries(mJobs.reduce((acc, j) => { acc[j.type] = (acc[j.type] || 0) + 1; return acc; }, {})).sort((a, b) => b[1] - a[1]).slice(0, 2);
            
            return `<button onclick="switchToMonth(${mDate.getMonth()})" class="text-left rounded-[24px] bg-slate-50 hover:bg-white border border-slate-100 hover:shadow-card p-5 transition">
      <div class="flex items-center justify-between gap-2">
        <h3 class="font-bold text-slate-950">${monthName}</h3>
        <span class="px-2.5 py-1 rounded-full bg-white text-slate-500 text-xs font-medium">${mJobs.length} งาน</span>
      </div>
      <div class="mt-4 grid grid-cols-3 gap-2 text-center">
        <div class="rounded-2xl bg-white p-2"><div class="text-lg font-bold text-emerald-600">${stats.completed}</div><div class="text-[11px] text-slate-400">เสร็จ</div></div>
        <div class="rounded-2xl bg-white p-2"><div class="text-lg font-bold text-rose-600">${stats.cencel}</div><div class="text-[11px] text-slate-400">เกิน</div></div>
        <div class="rounded-2xl bg-white p-2"><div class="text-lg font-bold text-indigo-600">${stats.efficiency}</div><div class="text-[11px] text-slate-400">คะแนน</div></div>
      </div>
      <div class="mt-3 text-xs text-slate-500 min-h-5">${topTypes.length ? "งานหลัก: " + topTypes.map((t) => t[0] + " " + t[1]).join(", ") : "ไม่มีงาน"}</div>
    </button>`;
          }).join("");
      }

      function switchToMonth(month) {
        state.view = "month";
        state.startDate = new Date(state.startDate.getFullYear(), month, 1);
        state.endDate = new Date(state.startDate.getFullYear(), month + 1, 0);
        syncDateInput();
        render();
      }

      function openDayJobs(ymd) {
        const jobs = getFilteredJobs().filter((j) => toYMD(new Date(j.workStart)) === ymd);
        fireSwal({
          title: `ตารางงานวันที่ ${fmtDate(ymd + "T00:00:00")}`,
          html: `<div class="text-left space-y-2.5 p-1 max-h-[60vh] overflow-y-auto overflow-x-hidden pr-1.5 overscroll-contain">${jobs
            .map((j) => `
              <button onclick="Swal.close(); setTimeout(()=>openJobDetail('${j.id}', '${ymd}'),120)" 
                      class="group w-full flex flex-col p-3.5 bg-white border border-slate-200 rounded-2xl shadow-[0_2px_8px_-4px_rgba(0,0,0,0.1)] hover:shadow-md hover:border-blue-400 transition-all duration-300 text-left relative overflow-hidden">
                <div class="flex justify-between items-start w-full mb-3 gap-2">
                  <div class="flex-1 overflow-hidden">
                    <h4 class="text-sm font-semibold text-slate-800 truncate group-hover:text-blue-600 transition-colors">${j.title}</h4>
                    <div class="flex items-center text-xs text-slate-500 mt-1.5 font-medium">
                      <i data-lucide="clock" class="w-3.5 h-3.5 mr-1 text-slate-400"></i>
                      ${fmtTime(j.workStart)} - ${j.workEnd ? fmtTime(j.workEnd) : ''}
                    </div>
                  </div>
                  <span class="shrink-0 px-2.5 py-1 rounded-lg text-[10px] font-bold border shadow-sm ${mockData.status[j.status]?.className || ''}">
                    ${mockData.status[j.status]?.label || j.status}
                  </span>
                </div>
                <div class="flex justify-between items-center w-full pt-2.5 border-t border-slate-100">
                  <div class="text-xs font-semibold text-slate-700 flex items-center">
                    <div class="w-6 h-6 rounded-full bg-gradient-to-tr from-blue-100 to-blue-50 text-blue-600 flex items-center justify-center mr-2 text-[10px] border border-blue-100">
                      ${getJobTech(j).name.charAt(0)}
                    </div>
                    ${getJobTech(j).name}
                  </div>
                  <i data-lucide="chevron-right" class="w-4 h-4 text-slate-300 group-hover:text-blue-500 group-hover:translate-x-1 transition-all duration-300"></i>
                </div>
              </button>
            `).join("")}</div>`,
          width: 680,
          showCloseButton: true,
          showConfirmButton: false,
          customClass: {
            popup: 'rounded-[2rem] p-4',
            title: 'text-xl font-bold text-slate-800 pb-2',
            closeButton: 'focus:outline-none hover:bg-slate-100 rounded-full transition-colors',
            htmlContainer: '!overflow-hidden'
          },
          didOpen: () => lucide.createIcons(),
        });
      }

      function renderKanban(jobs) {
        const columns = [
          { id: "pending", title: "รอ/เตรียมการ", color: "amber", bgHeader: "bg-amber-100/50", border: "border-amber-200", text: "text-amber-800" },
          { id: "in_progress", title: "กำลังดำเนินการ", color: "sky", bgHeader: "bg-sky-100/50", border: "border-sky-200", text: "text-sky-800" },
          { id: "completed", title: "เสร็จสิ้น", color: "emerald", bgHeader: "bg-emerald-100/50", border: "border-emerald-200", text: "text-emerald-800" },
          { id: "cencel", title: "ยกเลิก", color: "rose", bgHeader: "bg-rose-100/50", border: "border-rose-200", text: "text-rose-800" },
        ];
        // มือถือ: ปุ่มเลือกสถานะ (แสดงทีละคอลัมน์) — เลือกชิปสถานะไว้ => เปิดคอลัมน์นั้น
        if (state.status !== "all") state.kanbanCol = state.status;
        const sw = byId("kanbanSwitch");
        if (sw) {
          sw.innerHTML = columns.map((col) => `<button type="button" role="tab" data-kb="${col.id}" class="${col.id === state.kanbanCol ? "on " + col.text : ""}" aria-selected="${col.id === state.kanbanCol}">
              <b>${jobs.filter((j) => j.status === col.id).length}</b>${col.title}</button>`).join("");
          sw.onclick = (e) => { const b = e.target.closest("[data-kb]"); if (b) { state.kanbanCol = b.dataset.kb; renderKanban(getFilteredJobs()); } };
        }
        let html = "";
        columns.forEach((col) => {
          const colJobs = jobs.filter((j) => j.status === col.id);
          html += `
            <div class="kanban-col ${col.id === state.kanbanCol ? "" : "kb-off"} bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden flex flex-col">
                <div class="p-3 border-b ${col.border} ${col.bgHeader} flex items-center justify-between sticky top-0 z-10">
                    <h3 class="font-bold text-sm ${col.text}">${col.title}</h3>
                    <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-white text-xs font-bold shadow-sm ${col.text}">${colJobs.length}</span>
                </div>
                <div class="kanban-cards-container p-2 space-y-2 bg-slate-50/50 scrollbar-thin">
                    ${colJobs.length > 0 ? colJobs.map((job) => createKanbanCard(job)).join("") : `<div class="p-4 text-center border-2 border-dashed border-slate-200 rounded-lg text-slate-400 text-xs">ไม่มีงานในสถานะนี้</div>`}
                </div>
            </div>
        `;
        });
        els.kanbanContainer.innerHTML = html;
        if (window.lucide) lucide.createIcons();
      }

      function createKanbanCard(job) {
        const tech = getJobTech(job);
        let priorityText = "", priorityColor = "text-slate-500 bg-slate-100";
        if (job.priority === "critical") { priorityText = "เร่งด่วน"; priorityColor = "text-amber-600 bg-amber-50 border border-amber-100"; }
        return `
        <button onclick="openJobDetail('${job.id}')" class="w-full text-left bg-white p-3 rounded-lg border border-slate-200 shadow-sm hover:shadow-md hover:border-indigo-300 transition-all cursor-pointer group">
            <div class="flex justify-between items-start mb-1.5 gap-2">
                <span class="text-[10px] font-medium text-slate-400 group-hover:text-indigo-500 transition-colors">${job.id}</span>
                <span class="flex items-center gap-1 shrink-0">${holdTagHtml(job)}<span class="text-[9px] px-1.5 py-0.5 rounded-md font-medium ${priorityColor}">${priorityText || job.priority}</span></span>
            </div>
            <h4 class="text-[13px] font-semibold text-slate-800 leading-tight mb-1.5 line-clamp-2">${job.title}</h4>
            <div class="flex flex-col gap-1 mb-2.5">
                <p class="text-[11px] text-slate-500 truncate flex items-center gap-1"><i data-lucide="map-pin" class="w-3 h-3 shrink-0"></i> ${job.location}</p>
                <p class="text-[11px] text-slate-500 truncate flex items-center gap-1"><i data-lucide="clock" class="w-3 h-3 shrink-0"></i> ${fmtDate(job.workStart, { time: true })}</p>
            </div>
            <div class="flex items-center gap-2 pt-2.5 border-t border-slate-100">
                ${renderAvatarLabel(tech, "w-5 h-5 rounded-md object-cover border border-slate-200 text-xs")}
                <div class="text-[11px] font-medium text-slate-600 truncate flex-1">${tech.name}</div>
            </div>
        </button>`;
      }

      // จำนวนงานรายช่าง: แท่งแนวนอน (ชื่ออ่านง่าย ไม่ต้องเอียง) เรียงมาก→น้อย — ช่างเยอะ => เลื่อนในกล่อง
      let techRows = 0;
      function sizeTechInner() {
        const wrap = byId("techJobsChartWrap"), inner = byId("techJobsInner");
        if (!wrap || !inner) return;
        const need = techRows * 24 + 28;   // ~24px ต่อช่าง + แกน
        const h = wrap.clientHeight;
        inner.style.height = h && need > h ? need + "px" : "100%";
      }
      function renderTechJobsChart(jobs) {
        const ctx = byId("techJobsChart").getContext("2d");
        const techCounts = {};
        const techsToDisplay = state.technicianId === "all" ? mockData.technicians.filter((t) => t.id !== "all") : mockData.technicians.filter((t) => t.id === state.technicianId);
        techsToDisplay.forEach((tech) => { techCounts[tech.name] = 0; });
        jobs.forEach((job) => {
          const tech = mockData.technicians.find((t) => t.id === job.technicianId);
          if (tech && techCounts[tech.name] !== undefined) techCounts[tech.name] += 1;
        });
        const rows = Object.entries(techCounts).sort((x, y) => y[1] - x[1] || x[0].localeCompare(y[0], "th"));
        techRows = rows.length;
        sizeTechInner();

        if (techChart) techChart.destroy();
        techChart = new Chart(ctx, {
          type: "bar", plugins: [ChartDataLabels],
          data: { labels: rows.map((r) => r[0]), datasets: [{ label: "จำนวนงาน", data: rows.map((r) => r[1]), backgroundColor: "#006B9F", borderRadius: 4, barThickness: "flex", maxBarThickness: 18 }] },
          options: {
            indexAxis: "y", responsive: true, maintainAspectRatio: false, layout: { padding: { right: 26 } },
            scales: {
              x: { beginAtZero: true, ticks: { precision: 0, font: { family: "Prompt", size: 10 } }, grid: { color: "#f1f5f9" } },
              y: {
                grid: { display: false },
                ticks: {
                  autoSkip: false, font: { family: "Prompt", size: 11 }, color: "#334155",
                  callback(value) { const n = String(this.getLabelForValue(value)); return n.length > 16 ? n.slice(0, 15) + "…" : n; }
                }
              }
            },
            plugins: {
              legend: { display: false },
              tooltip: { callbacks: { label: (c) => ` ${c.parsed.x} งาน` } },
              datalabels: { anchor: "end", align: "end", offset: 4, clamp: true, color: "#004a6f", font: { family: "Prompt", weight: "600", size: 11 }, formatter: (value) => (value > 0 ? value : "") }
            }
          }
        });
      }

      // ประสิทธิภาพ: โดนัท + legend ข้างวง (จำนวน / %) ไม่กินความสูง
      const PERF_STATUS = [
        { key: "completed", label: "เสร็จสิ้น", color: "#10b981" },
        { key: "in_progress", label: "กำลังดำเนินการ", color: "#0ea5e9" },
        { key: "pending", label: "รอดำเนินการ", color: "#f59e0b" },
        { key: "cencel", label: "ยกเลิก", color: "#f43f5e" }
      ];
      function renderChart(jobs) {
        const grouped = jobs.reduce((acc, j) => { acc[j.status] = (acc[j.status] || 0) + 1; return acc; }, {});
        const vals = PERF_STATUS.map((st) => grouped[st.key] || 0);
        const total = vals.reduce((x, y) => x + y, 0);
        byId("perfTotal").textContent = total.toLocaleString("th-TH");
        byId("perfLegend").innerHTML = PERF_STATUS.map((st, i) => `
          <li class="${vals[i] ? "" : "zero"}"><span class="dot" style="background:${st.color}"></span><span class="lbl">${st.label}</span>
            <span class="num">${vals[i].toLocaleString("th-TH")}</span><span class="pct">${total ? Math.round(vals[i] * 100 / total) : 0}%</span></li>`).join("");
        const ctx = byId("performanceChart");
        if (chart) chart.destroy();
        chart = new Chart(ctx, {
          type: "doughnut",
          data: {
            labels: PERF_STATUS.map((st) => st.label),
            datasets: [{ data: total ? vals : [1], borderWidth: 0, hoverOffset: total ? 6 : 0, backgroundColor: total ? PERF_STATUS.map((st) => st.color) : ["#e2e8f0"] }]
          },
          options: { responsive: true, maintainAspectRatio: false, cutout: "70%", plugins: { legend: { display: false }, tooltip: { enabled: total > 0 } } }
        });
      }

      // พื้นที่ฝั่งขวาเตี้ย (โหมดพอดีจอ) => รวม 2 กราฟเป็นกล่องเดียว สลับด้วยปุ่ม
      function updateSideMode() {
        const side = byId("calSide");
        if (!side) return;
        const compact = window.innerWidth >= 1024 && side.clientHeight > 0 && side.clientHeight < 440;
        if (side.classList.contains("compact") !== compact) {
          side.classList.toggle("compact", compact);
          requestAnimationFrame(sizeTechInner);
        }
      }
      (function () {
        const sw = byId("calSideSwitch");
        sw.addEventListener("click", (e) => {
          const b = e.target.closest("[data-side]"); if (!b) return;
          sw.querySelectorAll("[data-side]").forEach((x) => { const on = x === b; x.classList.toggle("on", on); x.setAttribute("aria-selected", on ? "true" : "false"); });
          document.querySelectorAll("#calSide [data-side-card]").forEach((card) => card.classList.toggle("side-on", card.id === b.dataset.side));
          requestAnimationFrame(sizeTechInner);
        });
        if (window.ResizeObserver) {
          new ResizeObserver(updateSideMode).observe(byId("calSide"));
          new ResizeObserver(sizeTechInner).observe(byId("techJobsChartWrap"));
        } else window.addEventListener("resize", () => { updateSideMode(); sizeTechInner(); });
      })();

      function updateLegends() {
        const all = getFilteredJobs(true);
        const grouped = all.reduce((acc, j) => { acc[j.status] = (acc[j.status] || 0) + 1; return acc; }, {});
        Object.keys(mockData.status).forEach((k) => { const el = byId(`legend-${k}`); if (el) el.textContent = grouped[k] || 0; });
        const t = byId("legend-all"); if (t) t.textContent = all.length;
        // มือถือ: จุดบนปุ่มตัวกรองเมื่อมีการค้นหา / เลือกช่าง
        const dot = byId("filterDot"); if (dot) dot.classList.toggle("hidden", !(apiState.search || state.technicianId !== "all"));
      }

      function escapeHtmlLite(t) { return String(t).replace(/[&<>"]/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" })[c]); }
      function formatDurationText(diffMs) {
        if (!(diffMs > 0)) return "-";
        const totalMinutes = Math.floor(diffMs / 60000);
        const days = Math.floor(totalMinutes / (60 * 24));
        const hours = Math.floor((totalMinutes % (60 * 24)) / 60);
        const mins = totalMinutes % 60;
        const parts = [];
        if (days > 0) parts.push(`${days} วัน`);
        if (hours > 0) parts.push(`${hours} ชม.`);
        if (mins > 0) parts.push(`${mins} นาที`);
        return parts.length ? parts.join(" ") : "น้อยกว่า 1 นาที";
      }

      window.__carouselData = window.__carouselData || {};
      function moveCarouselImage(carouselId, direction) {
        const data = window.__carouselData[carouselId];
        const wrap = document.getElementById(carouselId);
        if (!data || !wrap) return;
        const total = data.imgs.length;
        data.index = (data.index + direction + total) % total;
        const imgEl = wrap.querySelector(".carousel-img");
        const counterEl = wrap.querySelector(".carousel-counter");
        if (imgEl) imgEl.src = data.imgs[data.index];
        if (counterEl) counterEl.textContent = `${data.index + 1} / ${total}`;
      }
      window.moveCarouselImage = moveCarouselImage;

      function renderImageSection(title, imgs, sectionKey) {
        if (!imgs || imgs.length === 0) {
          return `<div><h4 class="font-semibold text-sm text-slate-950 mb-1.5">${title}</h4><div class="rounded-lg bg-slate-50 border border-dashed border-slate-200 p-4 text-xs text-slate-400 text-center">ไม่มีรูปภาพ</div></div>`;
        }
        if (imgs.length === 1) {
          return `<div><h4 class="font-semibold text-sm text-slate-950 mb-1.5">${title}</h4><img src="${imgs[0]}" class="rounded-lg border border-slate-100 w-full h-48 object-cover" alt="${title}"></div>`;
        }
        const carouselId = `carousel_${sectionKey}`;
        window.__carouselData[carouselId] = { imgs, index: 0 };
        return `<div>
      <h4 class="font-semibold text-sm text-slate-950 mb-1.5">${title}</h4>
      <div id="${carouselId}" class="relative rounded-lg overflow-hidden border border-slate-100 bg-slate-50">
        <img src="${imgs[0]}" class="carousel-img w-full h-48 object-cover" alt="${title}">
        <button type="button" onclick="moveCarouselImage('${carouselId}', -1)" class="absolute left-1.5 top-1/2 -translate-y-1/2 h-7 w-7 rounded-full bg-black/50 text-white text-sm flex items-center justify-center hover:bg-black/70">‹</button>
        <button type="button" onclick="moveCarouselImage('${carouselId}', 1)" class="absolute right-1.5 top-1/2 -translate-y-1/2 h-7 w-7 rounded-full bg-black/50 text-white text-sm flex items-center justify-center hover:bg-black/70">›</button>
        <div class="carousel-counter absolute bottom-1.5 right-1.5 text-[10px] bg-black/60 text-white px-1.5 py-0.5 rounded-full">1 / ${imgs.length}</div>
      </div>
    </div>`;
      }

      function openJobDetail(jobId, fromDayYmd) {
        const job = mockData.jobs.find((j) => j.id === jobId);
        if (!job) return;
        const tech = getJobTech(job);
        const status = mockData.status[job.status] || { label: job.status, className: '' };
        
        const holdMs = jobHoldMs(job);
        let durationText = getJobDurationText(job);
        if (!job.workEnd && job.status === "in_progress" && job.workStart) {
          const sofar = new Date() - new Date(job.workStart) - holdMs;
          if (sofar > 0) durationText = `${formatDurationText(sofar)} <span class="block text-[10px] font-normal text-slate-400">(ยังไม่เสร็จ)</span>`;
        }
        const holdsHtml = jobHolds(job).length ? `<div class="rounded-xl border border-sky-200 bg-sky-50/60 p-2.5 text-xs">
            <div class="flex items-center justify-between mb-1.5"><h4 class="font-semibold text-sm text-sky-900 flex items-center gap-1"><span class="tl-legend-hold"></span> ช่วงพักงาน</h4><span class="text-[11px] text-sky-800">${holdMs ? `รวม ${formatDurationText(holdMs)}` : "ไม่มีช่วงที่หักเวลา"}</span></div>
            <ul class="space-y-1.5">${jobHolds(job).map((h) => {
              const ms = (h.end ? new Date(h.end) : new Date()) - new Date(h.start);
              const outside = job.workEnd && new Date(h.start) >= new Date(job.workEnd);   // พักหลังเวลาปิดงาน (ข้อมูลไม่สอดคล้อง)
              const live = (h.end ? "" : ' <span class="text-[10px] font-semibold text-sky-700">· กำลังพัก</span>')
                + (outside ? ' <span class="text-[10px] font-semibold text-rose-600">· หลังเวลาปิดงาน (ไม่นับ)</span>' : "");
              return `<li class="flex justify-between gap-2"><div class="min-w-0"><span class="font-medium text-sky-900">${h.label || "พักงาน"}</span>${live}<div class="text-[11px] text-slate-500">${fmtDate(h.start, { time: true })} – ${h.end ? fmtDate(h.end, { time: true }) : "ปัจจุบัน"}${h.note ? " · " + escapeHtmlLite(h.note) : ""}</div></div><span class="shrink-0 text-[11px] text-sky-800">${formatDurationText(ms)}</span></li>`;
            }).join("")}</ul></div>` : "";

        const stockHtml = (job.stockUsed && job.stockUsed.length)
          ? `<div class="max-h-48 overflow-y-auto overflow-x-auto rounded-lg border border-slate-100"><table class="w-full text-xs border-collapse">
        <thead class="sticky top-0"><tr class="bg-slate-50 text-slate-500"><th class="text-left px-2 py-1.5 rounded-l-lg">รหัส</th><th class="text-left px-2 py-1.5">อุปกรณ์</th><th class="text-right px-2 py-1.5 rounded-r-lg">จำนวน</th></tr></thead>
        <tbody>${job.stockUsed.map((i) => `<tr class="border-b border-slate-100"><td class="px-2 py-1.5">${i.itemCode}</td><td class="px-2 py-1.5">${i.itemName}</td><td class="px-2 py-1.5 text-right">${i.qty} ${i.unit}</td></tr>`).join("")}</tbody>
      </table></div>`
          : '<div class="rounded-lg bg-slate-50 p-2.5 text-xs text-slate-500">ยังไม่มีการเบิกใช้อุปกรณ์จากสต็อก</div>';

        const jobIdSafe = String(job.id).replace(/[^a-zA-Z0-9_-]/g, "_");

        const backButtonHtml = fromDayYmd
          ? `<button onclick="Swal.close(); setTimeout(()=>openDayJobs('${fromDayYmd}'),120)" class="shrink-0 h-7 w-7 rounded-full hover:bg-slate-100 flex items-center justify-center text-slate-500 hover:text-slate-800 transition-colors" title="กลับไปยังรายการงานวันนี้">
        <i data-lucide="arrow-left" class="w-4 h-4"></i>
      </button>`
          : "";

        fireSwal({
          title: `<div class="text-left flex items-center gap-1.5">${backButtonHtml}<div><div class="text-xs text-slate-400 font-normal leading-tight">${job.id}</div><div class="text-base mt-0.5">${job.title}</div></div></div>`,
          html: `
      <div class="text-left grid grid-cols-1 sm:grid-cols-2 gap-5"> 
        <div class="space-y-3">
          <div class="grid grid-cols-1 gap-2 text-xs">
            <div class="rounded-xl border border-slate-100 p-2.5"><div class="text-[11px] text-slate-400 mb-0.5">วันที่แจ้งซ่อม</div><div class="font-medium">${fmtDate(job.reportDate, { time: true })}</div></div>
            <div class="rounded-xl border border-slate-100 p-2.5"><div class="text-[11px] text-slate-400 mb-0.5">ชื่อผู้แจ้ง / เบอร์โทร</div><div class="font-medium">${job.reporter} • ${job.phone}</div></div>
            <div class="rounded-xl border border-slate-100 p-2.5"><div class="text-[11px] text-slate-400 mb-0.5">สถานที่</div><div class="font-medium">${job.location}</div></div>
          </div>
          <div class="rounded-xl bg-white border border-slate-100 p-3"><h4 class="font-semibold text-sm text-slate-950">รายละเอียด/สาเหตุที่แจ้งซ่อม</h4><p class="mt-1 text-xs text-slate-600">${job.issueDetail}</p></div>
          ${renderImageSection("รูปภาพที่แจ้งซ่อม", job.beforeImages, `${jobIdSafe}_before`)}
        </div>
        <div class="space-y-3">
          <div class="flex flex-col xs:flex-row gap-2 xs:items-center xs:justify-between rounded-xl bg-slate-50 p-2.5">
            <div class="flex items-center gap-2.5">${renderAvatarLabel(tech, "h-11 w-11 rounded-2xl text-sm")}<div><div class="text-sm font-semibold text-slate-950 leading-tight">${tech.name}</div><div class="text-[11px] text-slate-500 mt-0.5">${tech.role}</div></div></div>
            <span class="flex items-center gap-1">${holdTagHtml(job, "!text-[11px] !py-1")}<span class="inline-flex w-fit px-2.5 py-1 rounded-full border text-[11px] font-medium ${status.className}">${status.label}</span></span>
          </div>
          <div class="rounded-xl border border-slate-100 p-2.5 text-xs flex justify-between items-center bg-white shadow-sm">
            <div>
              <div class="text-[11px] text-slate-400 mb-0.5">วันที่ช่างเข้าดำเนินการ</div><div class="font-medium text-slate-700 mb-2">${fmtDate(job.workStart, { time: true })}</div>
              <div class="text-[11px] text-slate-400 mb-0.5">วันที่ดำเนินการสำเร็จ</div><div class="font-medium text-slate-700">${job.workEnd ? fmtDate(job.workEnd, { time: true }) : '-'}</div>
            </div>
            <div class="text-right pl-3 border-l border-slate-100"><div class="text-[11px] text-slate-400 mb-0.5">ใช้เวลาทำงาน${holdMs ? " (หักพักงาน)" : ""}</div><div class="font-semibold text-indigo-600">${durationText}</div>${holdMs ? `<div class="text-[11px] text-sky-700 mt-1">พักงาน ${formatDurationText(holdMs)}</div>` : ""}</div>
          </div>
          ${holdsHtml}
          <div class="rounded-xl bg-emerald-50 border border-emerald-100 p-3"><h4 class="font-semibold text-sm text-emerald-900">วิธีที่ช่างแก้ไขปัญหา</h4><p class="mt-1 text-xs text-emerald-800">${job.solution ? job.solution : '-'}</p></div>
          ${renderImageSection("รูปภาพหลังแก้ไข", job.afterImages, `${jobIdSafe}_after`)}
          <div><h4 class="font-semibold text-sm text-slate-950 mb-1.5">ข้อมูลอุปกรณ์ที่นำไปใช้จริง</h4>${stockHtml}</div>
        </div>
      </div>`,
          width: 1000,
          showCloseButton: true,
          showConfirmButton: false,
          didOpen: () => lucide.createIcons(),
        });
      }
      
      window.openJobDetail = openJobDetail;
      window.switchToMonth = switchToMonth;
      window.openDayJobs = openDayJobs;
      init();
    </script>
  </body>
</html>