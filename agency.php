<?php
@session_start();
// ผู้ใช้งานทั่วไป (employer) / เข้าผ่าน QR Code (บัญชีกลาง) => ใช้ได้เฉพาะ main2.php (หน้านี้ไม่ได้เรียก checksession.php)
if (!empty($_SESSION['is_qr_user']) || ($_SESSION['sess_user_level_es'] ?? '') === 'employer') { header('Location: main2.php#maintenance_request.php'); exit(); }
$amIsSuper =(($_SESSION['sess_user_level_es'] ?? '') === 'super_admin');   // แท็บ Monitor เฉพาะ Super Admin (API ตรวจซ้ำ)
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>EasyPro - Management Portal</title>

  <!-- 1. Assets & Libraries -->
  <link rel="icon" type="image/png" href="logo-easypro-256.png?v=<?php echo (int)@filemtime(__DIR__ . '/logo-easypro-256.png'); ?>">
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
        integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>

  <script src="https://cdn.tailwindcss.com/3.4.17"></script>
  <script src="https://unpkg.com/lucide@0.400.0/dist/umd/lucide.min.js"></script>
  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
          integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>

  <!-- 2. Tailwind Configuration -->
  <script>
    tailwind.config = {
      theme: {
        extend: {
          fontFamily: { prompt: ['Prompt', 'sans-serif'] },
          colors: {
            'easy-primary': '#005e8e',
            'easy-secondary': '#003d5c',
            'easy-accent': '#0284c7',
            'easy-bg': '#f8fafc',
          }
        }
      }
    }
  </script>

  <!-- 3. Custom Styles -->
  <style>
    html { -webkit-tap-highlight-color: transparent; }
    body { font-family: 'Prompt', sans-serif; font-size: 13px; }

    .bg-overlay {
      background: linear-gradient(rgba(0, 50, 75, 0.75), rgba(0, 25, 40, 0.85)),
      url('https://images.unsplash.com/photo-1486406146926-c627a92ad1ab?auto=format&fit=crop&q=80&w=2000');
      background-size: cover;
      background-position: center;
      background-attachment: fixed;
    }

    .app-card {
      background: #ffffff;
      border-radius: 12px;
      box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08), 0 1px 3px rgba(0,0,0,0.05);
      border: 1px solid #f1f5f9;
    }

    .input-clean {
      width: 100%;
      padding: 0.5rem 0.75rem;
      font-size: 0.75rem;
      border-radius: 6px;
      border: 1px solid #e2e8f0;
      background-color: #f8fafc;
      color: #334155;
      transition: all 0.2s ease;
      outline: none;
    }
    .input-clean:hover { border-color: #cbd5e1; background-color: #ffffff; }
    .input-clean:focus { border-color: #0284c7; background-color: #ffffff; box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.1); }
    .input-clean::placeholder { color: #94a3b8; }
    .input-clean:disabled, .input-clean[readonly] { background-color: #f1f5f9; color: #64748b; cursor: not-allowed; }

    /* ===== Monitor หน่วยงาน (รายการแถวกะทัดรัด) ===== */
    /* ตารางหน่วยงาน / ผู้ใช้: พื้นที่แคบ => แต่ละแถวเป็นการ์ด (ไม่ต้องเลื่อนแนวนอนหาปุ่มแก้ไข/ลบ) */
    .rt-wrap { container-type: inline-size; }
    @container (max-width: 760px) {
      .rt { min-width: 0 !important; }
      .rt thead { display: none; }
      .rt, .rt tbody { display: block; }
      .rt tr { display: grid; grid-template-columns: minmax(0, 1fr) auto; column-gap: 10px; row-gap: 6px; padding: 12px 14px; }
      .rt td { display: block; padding: 0 !important; text-align: left !important; min-width: 0; }
      .rt td.rt-top { grid-column: 1; grid-row: 1; }
      .rt td.rt-main { grid-column: 1; grid-row: 2; }
      .rt td.rt-act { grid-column: 2; grid-row: 1 / span 2; align-self: start; }
      .rt td.rt-act.rt-r1 { grid-row: 1; }   /* ผู้ใช้: ไม่มีแถวที่ 2 */
      .rt td.rt-full { grid-column: 1 / -1; }
      .rt td.rt-hide { display: none; }
      .rt td[data-l]::before { content: attr(data-l); display: inline-block; min-width: 76px; font-size: 10px; font-weight: 700; color: #94a3b8; vertical-align: top; padding-top: 2px; }
      .rt td[data-l] > div { display: inline-flex; vertical-align: top; max-width: calc(100% - 80px); }
      .rt .rt-addr { max-width: none !important; }
    }
    .am-seg { display: inline-flex; background: #f1f5f9; border-radius: 9px; padding: 3px; gap: 2px; }
    .am-seg button { height: 28px; padding: 0 12px; border-radius: 7px; font-size: 12px; font-weight: 600; color: #64748b; }
    .am-seg button.on { background: #fff; color: #005e8e; box-shadow: 0 1px 2px rgba(15, 23, 42, .1); }
    .am-filter { display: inline-flex; align-items: center; gap: 6px; height: 28px; padding: 0 10px; border-radius: 999px; font-size: 12px; font-weight: 600; color: #475569; }
    .am-filter:hover { background: #f1f5f9; }
    .am-filter.on { background: #0f172a; color: #fff; }
    .am-filter b { font-weight: 700; }
    .am-dot { width: 8px; height: 8px; border-radius: 999px; display: inline-block; flex: none; }
    /* ตาราง: หน่วยงาน | สถานะ | ล่าสุด | แนวโน้ม | ตัวชี้วัด 7 คอลัมน์ | › */
    .am-grid { display: grid; grid-template-columns: minmax(220px, 1fr) 118px 96px 104px repeat(7, 78px) 20px; align-items: center; column-gap: 8px; }
    .am-head { position: sticky; top: 0; z-index: 2; background: #f8fafc; border-bottom: 1px solid #e2e8f0; padding: 9px 18px; font-size: 11px; font-weight: 600; color: #64748b; }
    .am-head .h { display: flex; align-items: center; gap: 4px; cursor: pointer; user-select: none; white-space: nowrap; }
    .am-head .h.num { justify-content: center; }
    .am-head .h:hover { color: #0f172a; }
    .am-head .h.on { color: #005e8e; }
    .am-head .h .ar { font-size: 9px; opacity: .8; }
    .am-r { padding: 0 18px; min-height: 58px; border-bottom: 1px solid #f1f5f9; cursor: pointer; transition: background .12s; }
    .am-r:hover { background: #f8fafc; }
    .am-r:last-child { border-bottom: 0; }
    .am-name { font-size: 13.5px; font-weight: 600; color: #1e293b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    /* ปุ่มระยะเวลาสัญญาที่เลือก (ชนะสี hover) */
    #ct-dur .ct-on, #ct-dur .ct-on:hover { background: #005e8e; border-color: #005e8e; color: #fff; box-shadow: 0 1px 2px rgba(0,94,142,.35); }
    #ct-dur .ct-on::before { content: '✓ '; }
    .am-meta { font-size: 11px; color: #94a3b8; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-top: 1px; }
    .am-state { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 500; color: #475569; white-space: nowrap; }
    .am-ago { font-size: 12px; color: #475569; white-space: nowrap; }
    .am-ago.old { color: #94a3b8; }
    .am-n { display: flex; flex-direction: column; align-items: center; justify-content: center; height: 40px; border-radius: 8px; font-variant-numeric: tabular-nums; }
    .am-n b { font-size: 14px; font-weight: 600; color: #1e293b; line-height: 1.2; }
    .am-n .x { font-size: 10px; color: #94a3b8; line-height: 1.2; white-space: nowrap; }
    .am-n .x.red { color: #dc2626; font-weight: 600; }
    .am-n.link:hover { background: #e0f2fe; }
    .am-n.link:hover b { color: #005e8e; }
    .am-n.zero b { color: #cbd5e1; font-weight: 500; }
    @media (max-width: 1180px) { .am-grid { grid-template-columns: minmax(200px, 1fr) 110px 88px repeat(7, 70px) 16px; } .am-col-spark { display: none !important; } }
    /* มือถือ / จอแคบ: การ์ด 2 ส่วน (ชื่อ+สถานะ / ตัวชี้วัด 3×2) */
    @media (max-width: 860px) {
      .am-head { display: none; }
      .am-grid.am-r { grid-template-columns: minmax(0, 1fr) auto; row-gap: 10px; padding: 12px 16px; }
      .am-r .am-col-ago, .am-r .am-col-arrow { display: none; }
      .am-r .am-col-metrics { grid-column: 1 / -1; display: grid !important; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 5px; }
      .am-r .am-col-metrics .am-n { background: #f8fafc; height: auto; min-height: 48px; padding: 4px 2px; }
      .am-r .am-col-metrics .am-n .lbl, .am-r .am-col-metrics .am-n .x { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
      .am-r .am-col-metrics .am-n .lbl { display: block !important; }
    }
    .am-col-metrics { display: contents; }

    .am-tab { height: 34px; padding: 0 12px; border-radius: 8px; font-size: 12.5px; font-weight: 600; color: #64748b; white-space: nowrap; display: inline-flex; align-items: center; gap: 6px; }
    .am-tab:hover { background: #f1f5f9; color: #0f172a; }
    .am-tab.on { background: #005e8e; color: #fff; }
    .am-tab .n { font-size: 11px; padding: 0 6px; border-radius: 999px; background: rgba(15, 23, 42, .07); }
    .am-tab.on .n { background: rgba(255, 255, 255, .2); }
    .am-tab { flex: none; }
    .am-tabs { display: flex; gap: 4px; overflow-x: auto; scrollbar-width: none; -webkit-overflow-scrolling: touch; scroll-padding: 0 24px; }
    .am-tabs::-webkit-scrollbar { display: none; }
    .am-tabs.fl { -webkit-mask-image: linear-gradient(to right, transparent, #000 28px); mask-image: linear-gradient(to right, transparent, #000 28px); }
    .am-tabs.fr { -webkit-mask-image: linear-gradient(to left, transparent, #000 28px); mask-image: linear-gradient(to left, transparent, #000 28px); }
    .am-tabs.fl.fr { -webkit-mask-image: linear-gradient(to right, transparent, #000 28px, #000 calc(100% - 28px), transparent); mask-image: linear-gradient(to right, transparent, #000 28px, #000 calc(100% - 28px), transparent); }
    .am-tabs.compact .am-tab { padding: 0 10px; }
    .am-tabs.compact .am-tab > svg { display: none; }   /* ที่ไม่พอ: ซ่อนไอคอนก่อน ยังไม่พอค่อยเลื่อน */
    @media (max-width: 639px) { .am-tab { height: 32px; padding: 0 10px; font-size: 12px; } }
    .swal2-close:focus { box-shadow: none !important; }
    .am-list td { padding: 9px 10px; border-bottom: 1px solid #f1f5f9; font-size: 12.5px; vertical-align: top; }
    /* มือถือ: ตารางรายการในหน้ารายละเอียด => การ์ดเรียงลง (วันเวลา + สถานะ / รายการ / โดย) */
    @media (max-width: 639px) {
      .am-list thead { display: none; }
      .am-list, .am-list tbody { display: block; }
      .am-list tr:not(.hidden) { display: grid; grid-template-columns: 1fr auto; column-gap: 8px; row-gap: 2px; padding: 9px 12px; border-bottom: 1px solid #f1f5f9; }
      .am-list td { display: block; padding: 0; border: 0; }
      .am-list td.c-t { font-size: 11px; }
      .am-list td.c-s { grid-column: 2; grid-row: 1; justify-self: end; }
      .am-list td.c-x, .am-list td.c-u { grid-column: 1 / -1; }
      .am-list td.c-u { font-size: 11.5px; color: #94a3b8; }
    }
    .am-list th { padding: 8px 10px; font-size: 11px; font-weight: 700; color: #64748b; text-align: left; background: #f8fafc; position: sticky; top: 0; z-index: 1; }
    /* หน้ารายละเอียด: หัวข้อส่วน / ความเคลื่อนไหวล่าสุด / ประวัติล็อกอิน / scrollbar บาง */
    .am-sec { font-size: 12.5px; font-weight: 700; color: #334155; margin-bottom: 8px; flex: none; }
    .am-day { position: sticky; top: 0; z-index: 1; background: #fff; padding: 6px 0 4px; margin-top: 4px; font-size: 11px; font-weight: 700; color: #64748b; border-bottom: 1px solid #f1f5f9; }
    .am-fi { width: 24px; height: 24px; border-radius: 7px; background: #f1f5f9; color: #64748b; display: flex; align-items: center; justify-content: center; flex: none; }
    /* แผงประวัติเข้าสู่ระบบ: หน้าต่างแยกทางขวาของหน้าต่างรายละเอียด (ปฏิทินรายเดือน มีเวลาในช่องวัน) */
    .am-user.on { background: #f0f9ff; }
    .am-user.on .am-caret { color: #0284c7; }
    #am-up { position: fixed; z-index: 2; background: #fff; border-radius: 16px; box-shadow: 0 12px 40px rgba(15, 23, 42, .2); display: flex; flex-direction: column; overflow: hidden; text-align: left; opacity: 0; transform: translateX(-8px); transition: opacity .18s, transform .18s; }
    #am-up.show { opacity: 1; transform: none; }
    /* ปุ่มปิดแผง: แบบเดียวกับปุ่มปิดของ SweetAlert2 */
    .am-up-x { position: absolute; top: 0; right: 0; z-index: 2; width: 48px; height: 48px; display: flex; align-items: center; justify-content: center; padding: 0; border: none; border-radius: 5px; background: transparent; color: #ccc; font-family: monospace; font-size: 40px; line-height: 1; cursor: pointer; transition: color .1s; }
    .am-up-x:hover { color: #f27474; }
    .am-upc { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 4px; }
    .am-upc .w { font-size: 10.5px; color: #94a3b8; text-align: center; padding-bottom: 2px; }
    .am-ud { min-height: 62px; border-radius: 8px; padding: 4px 6px; border: 1px solid #f1f5f9; font-variant-numeric: tabular-nums; text-align: left; display: flex; flex-direction: column; }
    .am-ud .hd { display: flex; align-items: center; justify-content: space-between; gap: 2px; }
    .am-ud .n { font-size: 11px; font-weight: 600; color: #cbd5e1; line-height: 18px; }
    .am-ud .c { font-size: 10px; font-weight: 700; color: #0369a1; background: #e0f2fe; border-radius: 999px; min-width: 18px; height: 16px; padding: 0 4px; display: inline-flex; align-items: center; justify-content: center; }
    .am-ud .f { margin-top: 5px; font-size: 12px; font-weight: 700; color: #0f172a; line-height: 1.2; }
    .am-ud .l { font-size: 10px; color: #94a3b8; line-height: 1.3; white-space: nowrap; }
    .am-tc { display: inline-flex; align-items: center; gap: 3px; padding: 3px 8px; border-radius: 6px; background: #fff; border: 1px solid #e2e8f0; font-size: 12px; font-weight: 600; color: #0f172a; font-variant-numeric: tabular-nums; }
    .am-tc.qr { background: #eef2ff; border-color: #c7d2fe; color: #3730a3; }
    .am-tc svg { width: 12px; height: 12px; color: #4f46e5; }
    .am-ud .c svg { width: 10px; height: 10px; margin-right: 2px; }
    .am-ud .c.q { background: #e0e7ff; color: #4338ca; }   /* วันที่มีเข้าด้วย QR */
    /* แผงแคบ (มือถือ): ช่องวันกะทัดรัด — ซ่อน "ถึง ..." และไอคอน QR (ป้ายสีม่วงแทน) */
    #am-up { container-type: inline-size; }
    @container (max-width: 420px) {
      .am-ud { min-height: 48px; padding: 3px 4px; }
      .am-ud .l, .am-ud .c svg { display: none; }
      .am-ud .f { font-size: 11.5px; }
      .am-upc { gap: 3px; }
    }
    .am-tc i { font-style: normal; font-size: 10.5px; font-weight: 600; color: #0369a1; }
    .am-ud.has { border-color: #e0f2fe; background: #f8fcff; cursor: pointer; }
    .am-ud.has .n { color: #0369a1; }
    .am-ud.has:hover { border-color: #7dd3fc; }
    .am-ud.sel { border-color: #0284c7; box-shadow: inset 0 0 0 1px #0284c7; }
    .am-ud.out { border-color: transparent; }
    .am-ud.out .n { color: #e2e8f0; }
    .am-ud.today .n { color: #fff; background: #334155; border-radius: 999px; padding: 0 5px; }
    .am-scroll { scrollbar-width: thin; scrollbar-color: #cbd5e1 transparent; }
    .am-scroll::-webkit-scrollbar { width: 6px; height: 6px; }
    .am-scroll::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 999px; }
    .am-scroll::-webkit-scrollbar-track { background: transparent; }
    .am-st { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; white-space: nowrap; }

    .admin-row-card { transition: all 0.2s ease; }
    .admin-row-card:hover { border-color: #bae6fd; background-color: #f0f9ff; }

    .tab-btn { transition: all 0.2s ease; position: relative; }
    /* จอแคบ (< lg): รายการ / ฟอร์ม เป็นแท็บย่อย แสดงทีละหน้า · จอกว้างแสดงคู่กันเหมือนเดิม */
    .sub-tabs { display: none; }
    @media (max-width: 1023px) {
      .sub-tabs { display: flex; gap: 4px; padding: 4px; border-radius: 12px; background: rgba(255, 255, 255, .1); border: 1px solid rgba(255, 255, 255, .12); }
      .sub-btn { flex: 1; height: 34px; border-radius: 9px; font-size: 12px; font-weight: 700; color: #cbd5e1; display: flex; align-items: center; justify-content: center; gap: 6px; }
      .sub-btn.on { background: #fff; color: #0f172a; box-shadow: 0 1px 3px rgba(15, 23, 42, .15); }
      [data-sub="list"] > .sub-form, [data-sub="form"] > .sub-list { display: none !important; }
      .sub-list { height: calc(100dvh - 215px) !important; min-height: 420px; }
    }
    .tab-btn.active { background: #005e8e; color: white; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1); border-color: transparent; }
    .tab-btn:not(.active) { color: #cbd5e1; background: transparent; border: 1px solid rgba(255,255,255,0.1); }
    .tab-btn:not(.active):hover { color: white; background: rgba(255, 255, 255, 0.05); }

    .custom-scrollbar::-webkit-scrollbar { width: 4px; height: 4px; }
    .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
    .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
    .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

    .leaflet-container { z-index: 10; font-family: 'Prompt', sans-serif; }
    .swal2-popup { font-family: 'Prompt', sans-serif !important; }
  </style>
</head>

<body class="bg-overlay p-4 md:p-6 text-slate-700 min-h-screen flex flex-col lg:h-screen lg:overflow-hidden relative">

<!-- ========================================== -->
<!-- Modal: Map Picker -->
<!-- ========================================== -->
<div id="map-modal" class="fixed inset-0 z-[60] bg-slate-900/60 backdrop-blur-sm hidden flex-col items-center justify-center p-4 opacity-0 transition-all duration-300">
  <div class="bg-white rounded-xl shadow-2xl w-full max-w-3xl flex flex-col overflow-hidden transform scale-95 transition-all duration-300" id="map-modal-content">

    <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between bg-slate-50 shrink-0">
      <h3 class="font-bold text-slate-800 text-sm flex items-center gap-2">
        <i data-lucide="map" class="w-4 h-4 text-easy-primary"></i> เลือกพิกัดหน่วยงาน
      </h3>
      <div class="flex items-center gap-3">
        <button onClick="toggleMapFullscreen()" class="text-slate-400 hover:text-easy-primary transition-colors" title="เต็มจอ">
          <i data-lucide="maximize" id="fullscreen-icon" class="w-4 h-4"></i>
        </button>
        <button onClick="closeMapModal()" class="text-slate-400 hover:text-red-500 transition-colors" title="ปิดหน้าต่าง">
          <i data-lucide="x" class="w-5 h-5"></i>
        </button>
      </div>
    </div>

    <div class="p-2 bg-slate-100 text-[11px] text-slate-600 flex items-center gap-2 border-b border-slate-200 shrink-0">
      <i data-lucide="info" class="w-3.5 h-3.5 text-blue-500"></i>
      สามารถคลิกบนแผนที่เพื่อปักหมุดตำแหน่งที่ต้องการ ระบบจะดึงที่อยู่ให้อัตโนมัติ
    </div>

    <div class="p-3 bg-white border-b border-slate-200 flex gap-2 items-center shrink-0">
      <div class="relative flex-1">
        <i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input type="text" id="map-search-input" onKeyDown="if(event.key === 'Enter') searchLocationOnMap()"
               placeholder="พิมพ์ชื่อสถานที่, ที่อยู่ หรือ พิกัด (Lat, Lng) แล้วกด Enter..." class="input-clean pl-9">
      </div>
      <button type="button" id="btn-map-search" onClick="searchLocationOnMap()"
              class="bg-slate-800 text-white px-4 py-2 rounded-lg text-xs font-bold hover:bg-slate-700 transition-colors flex items-center gap-1.5 shrink-0 h-[34px]">
        <i data-lucide="search" class="w-3.5 h-3.5"></i> ค้นหา
      </button>
    </div>

    <div id="map-view" class="w-full h-[350px] sm:h-[400px] bg-slate-200 transition-all duration-300"></div>

    <div class="p-4 bg-white flex flex-col sm:flex-row gap-4 justify-between items-start sm:items-center shrink-0">
      <div class="flex-1 w-full text-xs">
        <div class="font-bold text-slate-700 mb-1">ที่อยู่ที่เลือก:</div>
        <div id="map-address-preview" class="text-slate-500 min-h-[1.5rem] line-clamp-2">ยังไม่ได้เลือกตำแหน่ง...</div>
      </div>
      <div class="flex gap-2 w-full sm:w-auto shrink-0">
        <button onClick="closeMapModal()"
                class="flex-1 sm:flex-none px-4 py-2 border border-slate-200 text-slate-600 rounded-lg text-xs font-bold hover:bg-slate-50 transition-colors">
          ยกเลิก
        </button>
        <button onClick="confirmMapLocation()"
                class="flex-1 sm:flex-none px-4 py-2 bg-easy-primary text-white rounded-lg text-xs font-bold hover:bg-easy-secondary transition-colors flex items-center justify-center gap-2">
          <i data-lucide="check" class="w-3.5 h-3.5"></i> ยืนยันพิกัด
        </button>
      </div>
    </div>

  </div>
</div>

<!-- ========================================== -->
<!-- Top Header & Global Navigation -->
<!-- ========================================== -->
<div class="flex flex-col gap-4 mb-4 shrink-0">
  <div class="flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
      <div class="w-9 h-9 bg-white rounded-lg flex items-center justify-center text-easy-primary shadow-sm shrink-0">
        <i data-lucide="layout-grid" class="w-5 h-5"></i>
      </div>
      <div>
        <h1 class="text-base sm:text-lg font-bold text-white tracking-tight leading-none drop-shadow-sm">ตั้งค่าหน่วยงานใหม่</h1>
        <p class="text-[10px] text-slate-300 font-medium mt-1 uppercase tracking-wider">EasyPro Portal</p>
      </div>
    </div>
    <a href="main.php" class="flex items-center gap-2 bg-slate-900/40 hover:bg-slate-800/80 backdrop-blur-md px-3 sm:px-4 py-2 rounded-lg border border-white/10 shadow-sm transition-all shrink-0 group">
      <i data-lucide="arrow-left" class="w-4 h-4 text-slate-300 group-hover:-translate-x-1 group-hover:text-white transition-all"></i>
      <span class="text-xs font-bold text-white">กลับหน้าหลัก</span>
    </a>
  </div>

  <div class="flex gap-2 w-full max-w-3xl overflow-x-auto no-scrollbar">
    <?php if ($amIsSuper) { /* Monitor = แท็บแรกและเปิดเป็นค่าเริ่มต้น (super admin) */ ?>
    <button onClick="switchTab('monitor')" id="tab-monitor-btn" class="tab-btn active flex-1 py-2 px-2 sm:px-4 rounded-lg text-xs font-bold flex items-center justify-center gap-2">
      <i data-lucide="activity" class="w-3.5 h-3.5 hidden sm:block"></i> <span class="whitespace-nowrap">Monitor</span>
    </button>
    <?php } ?>
    <button onClick="switchTab('agency')" id="tab-agency-btn" class="tab-btn <?= $amIsSuper ? '' : 'active' ?> flex-1 py-2 px-2 sm:px-4 rounded-lg text-xs font-bold flex items-center justify-center gap-2">
      <i data-lucide="building-2" class="w-3.5 h-3.5 hidden sm:block"></i> <span class="whitespace-nowrap">จัดการหน่วยงาน</span>
    </button>
    <button onClick="switchTab('users')" id="tab-users-btn" class="tab-btn flex-1 py-2 px-2 sm:px-4 rounded-lg text-xs font-bold flex items-center justify-center gap-2">
      <i data-lucide="users" class="w-3.5 h-3.5 hidden sm:block"></i> <span class="whitespace-nowrap">ข้อมูลผู้ใช้</span>
    </button>
    <?php if ($amIsSuper) { ?>
    <button onClick="switchTab('health')" id="tab-health-btn" class="tab-btn flex-1 py-2 px-2 sm:px-4 rounded-lg text-xs font-bold flex items-center justify-center gap-2">
      <i data-lucide="heart-pulse" class="w-3.5 h-3.5 hidden sm:block"></i> <span class="whitespace-nowrap">สุขภาพระบบ</span>
    </button>
    <?php } ?>
    <button onClick="switchTab('version')" id="tab-version-btn" class="tab-btn flex-1 py-2 px-2 sm:px-4 rounded-lg text-xs font-bold flex items-center justify-center gap-2">
      <i data-lucide="sparkles" class="w-3.5 h-3.5 hidden sm:block"></i> <span class="whitespace-nowrap">เวอร์ชัน</span>
    </button>
  </div>
</div>

<!-- ========================================== -->
<!-- Main Content Container -->
<!-- ========================================== -->
<div class="flex-1 flex flex-col relative w-full lg:min-h-0">

  <!-- Tab 1: Agency Management -->
  <div id="view-agency" data-sub="list" class="<?= $amIsSuper ? 'hidden opacity-0' : 'flex' ?> flex-col lg:flex-row gap-4 flex-1 lg:min-h-0 w-full transition-opacity duration-300">
    <div class="sub-tabs" data-view="agency">
      <button type="button" class="sub-btn on" data-sub="list"><i data-lucide="list" class="w-3.5 h-3.5"></i>รายการหน่วยงาน</button>
      <button type="button" class="sub-btn" data-sub="form"><i data-lucide="square-pen" class="w-3.5 h-3.5"></i><span data-sub-lbl>เพิ่มหน่วยงาน</span></button>
    </div>

    <!-- Left: Agency Table -->
    <div class="sub-list w-full lg:w-8/12 xl:w-9/12 flex flex-col h-[500px] lg:h-full">
      <div class="app-card overflow-hidden flex flex-col h-full border border-slate-200">

        <div class="px-5 py-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white">
          <div class="flex items-center gap-2 shrink-0">
            <h2 class="text-sm font-bold text-slate-800">รายการหน่วยงาน</h2>
            <span class="bg-slate-100 text-slate-500 px-2 py-0.5 rounded text-[10px] font-bold border border-slate-200" id="stat-agencies">0</span>
          </div>
          <div class="flex flex-col sm:flex-row gap-2 w-full sm:w-auto">
            <div class="relative w-full sm:w-64">
              <i data-lucide="search" class="w-3.5 h-3.5 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
              <input type="text" id="agency-search" oninput="renderAgencyTable()" placeholder="ค้นหารหัส, format, ชื่อ, ที่อยู่..." class="input-clean pl-9">
            </div>
            <?php if ($amIsSuper) { ?>
            <button type="button" onclick="restoreAgency()" title="กู้คืนหน่วยงานที่ลบไปจากไฟล์สำรอง"
                    class="border border-slate-200 bg-white text-slate-600 px-3 py-2 sm:py-1.5 rounded-lg text-[11px] font-bold hover:bg-slate-50 transition-colors flex items-center justify-center gap-2 shrink-0">
              <i data-lucide="archive-restore" class="w-3.5 h-3.5"></i> <span>กู้คืนหน่วยงาน</span>
            </button>
            <?php } ?>
            <button onClick="resetForm(); subTab('agency', 'form'); document.getElementById('agency-code').focus()"
                    class="bg-slate-800 text-white px-4 py-2 sm:py-1.5 rounded-lg text-[11px] font-bold hover:bg-slate-700 transition-colors flex items-center justify-center gap-2 shrink-0">
              <i data-lucide="plus-square" class="w-3.5 h-3.5"></i> <span>เพิ่มหน่วยงาน</span>
            </button>
          </div>
        </div>

        <div class="rt-wrap flex-1 overflow-auto custom-scrollbar bg-white">
          <table class="rt w-full text-left border-collapse min-w-[820px]">
            <thead class="bg-slate-50 sticky top-0 z-20 border-b border-slate-200">
             <tr class="text-slate-500 text-[10px] uppercase tracking-wider font-bold">
			  <th class="px-5 py-3 w-28">รหัส</th>
			  <th class="px-5 py-3">ชื่อหน่วยงาน & ที่ตั้ง</th>
			  <th class="px-5 py-3">สิทธิ์การใช้งานระบบ</th>
			  <th class="px-5 py-3 text-center">ผู้ดูแล</th>
			  <th class="px-5 py-3">รายชื่อผู้ดูแล</th>
			  <th class="px-5 py-3 text-center">จัดการ</th>
			</tr>
            </thead>
            <tbody id="agency-table-body" class="divide-y divide-slate-100 text-xs text-slate-600"></tbody>
          </table>
        </div>

      </div>
    </div>

    <!-- Right: Agency Form -->
    <div class="sub-form w-full lg:w-4/12 xl:w-3/12 flex flex-col shrink-0">
      <div class="app-card p-5 flex flex-col lg:h-full border-t-4 border-easy-primary">

        <div class="mb-4 pb-3 border-b border-slate-100 shrink-0">
          <h2 id="form-title" class="text-sm font-bold text-slate-800 flex items-center gap-2">
            <i data-lucide="plus-square" class="w-4 h-4 text-easy-primary"></i> <span>เพิ่มหน่วยงานใหม่</span>
          </h2>
        </div>

        <form id="agencyForm" class="flex flex-col flex-1 lg:min-h-0" onSubmit="handleFormSubmit(event)">
          <input type="hidden" id="edit-id" value="">

          <div class="custom-scrollbar overflow-y-auto pr-2 -mr-2 space-y-5 flex-1 pb-4">

            <div>
              <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">ข้อมูลหน่วยงาน</label>
              <div class="space-y-3">

                <!-- ag_job = รหัสหน่วยงาน -->
                <div>
                  <label class="block text-[11px] font-medium text-slate-600 mb-1">รหัสหน่วยงาน <span class="text-red-500">*</span></label>
                  <input type="text" id="agency-code" required class="input-clean" placeholder="เช่น AG-001">
                </div>

				<div class="grid grid-cols-2 gap-2">
				  <div>
					<label class="block text-[11px] font-medium text-slate-600 mb-1">วันที่เริ่มต้นหน่วยงาน</label>
					<input type="date" id="agency-start-date" class="input-clean">
				  </div>
				  <div>
					<label class="block text-[11px] font-medium text-slate-600 mb-1">วันที่สิ้นสุดหน่วยงาน</label>
					<input type="date" id="agency-end-date" class="input-clean">
				  </div>
				</div>
				<p id="contract-date-hint" class="hidden -mt-1 text-[10.5px] text-slate-400">วันที่ด้านบน = สัญญารอบปัจจุบัน · ต่อสัญญาหรือแก้วันที่ที่ <b>ประวัติสัญญา</b> ด้านล่าง</p>

				<!-- ประวัติสัญญา (แสดงตอนแก้ไขหน่วยงาน) -->
				<div id="contract-panel" class="hidden rounded-lg border border-slate-200 bg-slate-50/60 p-2.5">
				  <div class="flex items-center justify-between gap-2 mb-2">
					<div class="flex items-center gap-1.5 min-w-0">
					  <i data-lucide="file-clock" class="w-3.5 h-3.5 text-easy-primary shrink-0"></i>
					  <span class="text-[11px] font-bold text-slate-700 whitespace-nowrap">ประวัติสัญญา</span>
					  <span id="contract-count" class="whitespace-nowrap text-[10px] font-bold px-1.5 py-0.5 rounded bg-sky-50 text-sky-700 border border-sky-100"></span>
					</div>
					<button type="button" onclick="contractForm('renew')" class="shrink-0 inline-flex items-center gap-1 text-[10.5px] font-bold px-2 py-1 rounded-md bg-easy-primary text-white hover:opacity-90">
					  <i data-lucide="refresh-cw" class="w-3 h-3"></i> ต่อสัญญา
					</button>
				  </div>
				  <div id="contract-list" class="space-y-1.5"></div>
				  <button type="button" onclick="contractForm('add')" class="mt-2 text-[10.5px] font-bold text-easy-primary hover:underline inline-flex items-center gap-1">
					<i data-lucide="plus" class="w-3 h-3"></i> เพิ่มรอบสัญญา (ย้อนหลัง)
				  </button>
				</div>
                <!-- ag_contract = ชื่อหน่วยงาน -->
                <div>
                  <label class="block text-[11px] font-medium text-slate-600 mb-1">ชื่อหน่วยงาน <span class="text-red-500">*</span></label>
                  <input type="text" id="agency-name" required placeholder="ระบุชื่อฝ่าย/แผนก" class="input-clean">
                </div>

                <!-- ag_format = format เลขที่เอกสารแจ้งซ่อม -->
                <div>
                  <label class="block text-[11px] font-medium text-slate-600 mb-1">เลขที่ Format เลขที่เอกสารแจ้งซ่อม</label>
                  <input type="text" id="agency-doc-format" class="input-clean" placeholder="เช่น EP-RP-{YYYY}-{####}">
                </div>
                <!-- ag_status = เปิด/ปิด -->
                <div>
                  <label class="block text-[11px] font-medium text-slate-600 mb-1">สถานะหน่วยงาน</label>
                  <select id="agency-status" class="input-clean cursor-pointer">
                    <option value="1">เปิดใช้งาน</option>
                    <option value="0">ปิดใช้งาน</option>
                  </select>
                </div>

              </div>
            </div>

            <div class="pt-3 border-t border-slate-50">
              <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">ข้อมูลที่ตั้ง (พิกัด)</label>
              <div class="space-y-3">
                <div>
                  <label class="block text-[11px] font-medium text-slate-600 mb-1">ที่อยู่ (ดึงอัตโนมัติจากแผนที่)</label>
                  <textarea id="agency-address" rows="2" class="input-clean resize-none" placeholder="รายละเอียดที่อยู่..."></textarea>
                </div>

                <div class="flex items-end">
                  <button type="button" onClick="openMapModal()"
                          class="w-full bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold py-2 px-2 rounded-md border border-slate-200 transition-colors flex items-center justify-center gap-1.5 h-[34px]">
                    <i data-lucide="map-pin" class="w-3.5 h-3.5 text-red-500"></i> เปิดแผนที่
                  </button>
                </div>

                <div class="grid grid-cols-2 gap-2">
                  <div>
                    <label class="block text-[11px] font-medium text-slate-600 mb-1">ละติจูด (Lat)</label>
                    <input type="text" id="agency-lat" class="input-clean text-[10px] bg-slate-50" readonly placeholder="--">
                  </div>
                  <div>
                    <label class="block text-[11px] font-medium text-slate-600 mb-1">ลองติจูด (Lng)</label>
                    <input type="text" id="agency-lng" class="input-clean text-[10px] bg-slate-50" readonly placeholder="--">
                  </div>
                </div>
              </div>
            </div>

            <!-- Employers (ค้นหาได้ + select) -->
            <div class="pt-3 border-t border-slate-50">
              <div class="flex items-center justify-between mb-2">
                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider">ผู้ดูแลระบบ</label>
                <button type="button" onClick="addAdminRow('')" class="text-easy-primary text-[10px] font-bold hover:underline flex items-center gap-1">
                  <i data-lucide="plus" class="w-3 h-3"></i> เพิ่มผู้ดูแล
                </button>
              </div>
              <div id="admin-inputs-container" class="space-y-2"></div>
            </div>
			<style>
			.toggle-switch {
  appearance:none;
  width:36px;
  height:20px;
  background:#e2e8f0;
  border-radius:999px;
  position:relative;
  cursor:pointer;
  transition:all .2s;
}

.toggle-switch:checked{
  background:#0284c7;
}

.toggle-switch::before{
  content:"";
  position:absolute;
  width:16px;
  height:16px;
  background:white;
  border-radius:50%;
  top:2px;
  left:2px;
  transition:all .2s;
}

.toggle-switch:checked::before{
  left:18px;
}
			</style>
			<!-- ⭐ สิทธิ์การใช้งาน -->
				<div class="pt-4 border-t border-slate-100">
				
				<div class="flex items-center justify-between mb-3">
				
				<label class="text-[11px] font-bold text-slate-500">
				สิทธิ์การใช้งานระบบ
				</label>
				
				<label class="flex items-center gap-2 text-xs cursor-pointer">
				
				<input type="checkbox"
				id="perm-select-all"
				class="w-4 h-4">
				
				<span class="font-semibold text-slate-600">
				เลือกทั้งหมด
				</span>
				
				</label>
				
				</div>
				
				<!-- ตั้งเมนูแยกตามระดับผู้ใช้ (config_ctrl/user_roles.php) -->
				<div id="perm-role-tabs" class="grid grid-cols-2 gap-1 p-1 mb-2 rounded-lg bg-slate-100"></div>
				<p id="perm-role-hint" class="text-[10px] text-slate-400 mb-3"></p>

				<div id="permission-container"
				class="space-y-3"></div>
				
				</div>          </div>

          <div class="pt-4 mt-2 shrink-0">
            <button type="submit" id="submit-btn"
                    class="w-full bg-easy-primary hover:bg-easy-secondary text-white text-xs font-bold py-2.5 rounded-lg transition-colors shadow-sm flex items-center justify-center gap-2">
              <i data-lucide="save" class="w-4 h-4"></i> บันทึกข้อมูล
            </button>
          </div>

        </form>

      </div>
    </div>
  </div>

  <!-- Tab 2: User Management -->
  <div id="view-users" data-sub="list" class="hidden flex-col lg:flex-row gap-4 flex-1 lg:min-h-0 w-full opacity-0 transition-opacity duration-300">
    <div class="sub-tabs" data-view="users">
      <button type="button" class="sub-btn on" data-sub="list"><i data-lucide="list" class="w-3.5 h-3.5"></i>รายชื่อผู้ใช้</button>
      <button type="button" class="sub-btn" data-sub="form"><i data-lucide="square-pen" class="w-3.5 h-3.5"></i><span data-sub-lbl>เพิ่มผู้ใช้</span></button>
    </div>

    <div class="sub-list w-full lg:w-8/12 xl:w-9/12 flex flex-col h-[500px] lg:h-full">
      <div class="app-card overflow-hidden flex flex-col h-full border border-slate-200">

        <div class="px-5 py-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white">
          <div class="flex items-center gap-2 shrink-0">
            <h2 class="text-sm font-bold text-slate-800">รายชื่อผู้ใช้งานระบบ</h2>
            <span class="bg-slate-100 text-slate-500 px-2 py-0.5 rounded text-[10px] font-bold border border-slate-200" id="stat-users">0</span>
          </div>
          <div class="flex flex-col sm:flex-row gap-2 w-full sm:w-auto">
            <div class="relative w-full sm:w-64">
              <i data-lucide="search" class="w-3.5 h-3.5 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
              <input type="text" id="user-search" oninput="renderUserTable()" placeholder="ค้นหาชื่อ, Username..." class="input-clean pl-9">
            </div>
            <button onClick="resetUserForm(); subTab('users', 'form'); document.getElementById('user-username').focus()"
                    class="bg-slate-800 text-white px-4 py-2 sm:py-1.5 rounded-lg text-[11px] font-bold hover:bg-slate-700 transition-colors flex items-center justify-center gap-2 shrink-0">
              <i data-lucide="user-plus" class="w-3.5 h-3.5"></i> <span>เพิ่มผู้ใช้</span>
            </button>
          </div>
        </div>

        <div class="rt-wrap flex-1 overflow-auto custom-scrollbar bg-white">
          <table class="rt w-full text-left border-collapse min-w-[1020px]">
            <thead class="bg-slate-50 sticky top-0 z-20 border-b border-slate-200">
              <tr class="text-slate-500 text-[10px] uppercase tracking-wider font-bold">
			  <th class="px-5 py-3">ผู้ใช้งาน (Name)</th>
			  <th class="px-5 py-3">Username</th>
			  <th class="px-5 py-3">email</th>
			  <th class="px-5 py-3">Role</th>
			  <th class="px-5 py-3">หน่วยงานที่ดูแล</th>
			  <th class="px-5 py-3">Status</th>
			  <th class="px-5 py-3 text-center w-20">จัดการ</th>
			</tr>
            </thead>
            <tbody id="user-table-body" class="divide-y divide-slate-100 text-xs text-slate-600"></tbody>
          </table>
        </div>

      </div>
    </div>

    <div class="sub-form w-full lg:w-4/12 xl:w-3/12 flex flex-col shrink-0">
      <div class="app-card p-5 flex flex-col lg:h-full border-t-4 border-slate-800">
        <div class="mb-4 pb-3 border-b border-slate-100 shrink-0">
          <h2 id="user-form-title" class="text-sm font-bold text-slate-800 flex items-center gap-2">
            <i data-lucide="user-plus" class="w-4 h-4 text-slate-800"></i> <span>เพิ่มผู้ใช้งานใหม่</span>
          </h2>
        </div>

        <form id="userForm" class="flex flex-col flex-1 lg:min-h-0" onSubmit="handleUserSubmit(event)">
          <input type="hidden" id="edit-user-id" value="">
          <div class="custom-scrollbar overflow-y-auto pr-2 -mr-2 space-y-5 flex-1 pb-4">

            <div>
              <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">บัญชีระบบ</label>
              <div class="space-y-3">
                <div>
                  <label class="block text-[11px] font-medium text-slate-600 mb-1">Username <span class="text-red-500">*</span></label>
                  <input type="text" id="user-username" required class="input-clean" autocomplete="off">
                </div>
                <div>
                  <label class="block text-[11px] font-medium text-slate-600 mb-1">Password <span class="text-red-500">*</span></label>
                  <div class="relative">
                    <input type="password" id="user-password" required class="input-clean pr-8" autocomplete="new-password">
                    <button type="button" onClick="togglePasswordVisibility('user-password')" class="absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 focus:outline-none">
                      <i data-lucide="eye" id="user-password-icon" class="w-3.5 h-3.5"></i>
                    </button>
                  </div>
                </div>
              </div>
            </div>

            <div>
              <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">ข้อมูลบุคคล</label>
              <div class="space-y-3">
                <div class="grid grid-cols-2 gap-2">
                  <div>
                    <label class="block text-[11px] font-medium text-slate-600 mb-1">ชื่อจริง <span class="text-red-500">*</span></label>
                    <input type="text" id="user-fname" required class="input-clean">
                  </div>
                  <div>
                    <label class="block text-[11px] font-medium text-slate-600 mb-1">นามสกุล <span class="text-red-500">*</span></label>
                    <input type="text" id="user-lname" required class="input-clean">
                  </div>
                </div>

                <div>
                  <label class="block text-[11px] font-medium text-slate-600 mb-1">อีเมล</label>
                  <input type="email" id="user-email" class="input-clean" placeholder="example@company.com" autocomplete="off">
                </div>
              </div>
            </div>

            <div class="grid grid-cols-2 gap-2">
              <div>
                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">สิทธิ์การใช้งาน</label>
                <select id="user-role" required class="input-clean cursor-pointer" onChange="toggleUserDepartment()">
                  <option value="super_admin">Super Admin (Dev)</option>
                  <option value="technician_lead">หัวหน้าช่าง</option>
                  <option value="technician">ช่าง</option>
                  <option value="employer">ผู้ใช้งานทั่วไป</option>
                </select>
              </div>
              <div>
                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">สถานะ</label>
                <select id="user-status" required class="input-clean cursor-pointer">
                  <option value="1">Active (ใช้งาน)</option>
                  <option value="0">Inactive (ระงับ)</option>
                </select>
              </div>
            </div>

			<div id="user-department-wrap" class="hidden">
			  <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">ประเภทผู้ใช้</label>
			  <select id="user-department" class="input-clean cursor-pointer">
				<option value="">-- กรุณาเลือกประเภท --</option>
				<option value="1">1 = ผู้ว่าจ้าง</option>
				<option value="3">3 = เจ้าหน้าที่ธุรการ</option>
			  </select>
			  <p class="text-[10px] text-slate-400 mt-1">
				ระดับอื่นที่ไม่ใช่ Super Admin ต้องเลือกประเภทเพื่อบันทึกลง user_department · ผู้ใช้งานทั่วไปเข้าหน้าแจ้งซ่อม (main2.php) ระดับอื่นเข้า main.php
			  </p>
			</div>
          </div>

          <div class="pt-4 mt-2 shrink-0">
            <button type="submit" class="w-full bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold py-2.5 rounded-lg transition-colors shadow-sm flex items-center justify-center gap-2">
              <i data-lucide="save" class="w-4 h-4"></i> บันทึกข้อมูล
            </button>
          </div>
        </form>

      </div>
    </div>

  </div>

  <?php if ($amIsSuper) { ?>
  <!-- Tab 3: Monitor ความเคลื่อนไหวของแต่ละหน่วยงาน (Super Admin) — handle_agency_monitor.php -->
  <div id="view-monitor" class="<?= $amIsSuper ? 'flex' : 'hidden opacity-0' ?> flex-col gap-4 flex-1 lg:min-h-0 w-full transition-opacity duration-300">
    <div class="app-card border border-slate-200 flex flex-col flex-1 lg:min-h-0 overflow-hidden">
      <div class="px-5 py-3.5 border-b border-slate-100 flex flex-wrap items-center gap-3">
        <div class="mr-auto">
          <h2 class="text-sm font-bold text-slate-800 flex items-center gap-2"><i data-lucide="activity" class="w-4 h-4 text-easy-primary"></i> Monitor หน่วยงาน</h2>
          <p class="text-[11px] text-slate-400 mt-0.5" id="am-updated">กำลังโหลด...</p>
        </div>
        <div class="relative w-full sm:w-auto">
          <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
          <input id="am-q" type="search" placeholder="ค้นหาหน่วยงาน" class="input-clean !pl-9 !py-1.5 w-full sm:w-52">
        </div>
        <div class="am-seg" id="am-days"><button type="button" data-days="7">7 วัน</button><button type="button" data-days="30" class="on">30 วัน</button><button type="button" data-days="90">90 วัน</button><button type="button" data-range title="เลือกช่วงวันที่ (ดูย้อนหลังได้)"><i data-lucide="calendar-range" class="w-3.5 h-3.5 inline -mt-0.5 mr-1"></i><span id="am-range-txt">กำหนดเอง</span></button></div>
        <button type="button" id="am-export" class="h-8 px-3 rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-700 text-xs font-bold flex items-center gap-1.5 hover:bg-emerald-100" title="ส่งออกสรุปทุกหน่วยงาน (ตามตัวกรอง)"><i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i> Export Excel</button>
        <button type="button" id="am-reload" class="w-8 h-8 rounded-lg border border-slate-200 text-slate-500 flex items-center justify-center hover:bg-slate-50 hover:text-easy-primary" title="โหลดใหม่"><i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i></button>
      </div>
      <div class="px-4 py-2 border-b border-slate-100 flex flex-wrap items-center gap-1 bg-slate-50/70">
        <div id="am-filters" class="flex flex-wrap items-center gap-1"></div>
        <select id="am-sort" class="ml-auto text-[12px] font-semibold text-slate-600 bg-transparent border-0 focus:ring-0 cursor-pointer">
          <option value="last">เรียงตาม: เคลื่อนไหวล่าสุด</option>
          <option value="total">เรียงตาม: เคลื่อนไหวมากสุด</option>
          <option value="idle">เรียงตาม: เงียบนานสุด</option>
          <option value="name">เรียงตาม: ชื่อหน่วยงาน</option>
          <option value="login">เรียงตาม: เข้าใช้งานมากสุด</option>
          <option value="repair">เรียงตาม: แจ้งซ่อมมากสุด</option>
          <option value="pm">เรียงตาม: PM มากสุด</option>
        </select>
      </div>
      <div id="am-alert" class="hidden"></div>
      <div class="flex-1 overflow-auto lg:min-h-0" style="min-height: 320px">
        <div id="am-list"></div>
      </div>
    </div>
  </div>
  <?php } ?>

  <?php if ($amIsSuper) { ?>
  <!-- Tab: สุขภาพระบบ — งานเบื้องหลัง (cron) · อีเมล · แจ้งเตือนมือถือ · พื้นที่ไฟล์แนบ (handle_system_health.php) -->
  <div id="view-health" class="hidden opacity-0 flex-col gap-4 flex-1 lg:min-h-0 w-full transition-opacity duration-300">
    <div class="app-card border border-slate-200 flex flex-col flex-1 lg:min-h-0 overflow-hidden">
      <div class="px-5 py-3.5 border-b border-slate-100 flex flex-wrap items-center gap-3">
        <div class="mr-auto">
          <h2 class="text-sm font-bold text-slate-800 flex items-center gap-2"><i data-lucide="heart-pulse" class="w-4 h-4 text-easy-primary"></i> สุขภาพระบบ</h2>
          <p class="text-[11px] text-slate-400 mt-0.5" id="sh-updated">กำลังโหลด...</p>
        </div>
        <button type="button" id="sh-reload" class="w-8 h-8 rounded-lg border border-slate-200 text-slate-500 flex items-center justify-center hover:bg-slate-50 hover:text-easy-primary" title="โหลดใหม่"><i data-lucide="refresh-cw" class="w-4 h-4"></i></button>
      </div>
      <div class="flex-1 overflow-auto lg:min-h-0 p-4 sm:p-5 bg-slate-50/50">
        <div id="sh-cards" class="grid grid-cols-1 lg:grid-cols-3 gap-4"></div>
        <div class="mt-4 bg-white border border-slate-200 rounded-2xl">
          <div class="px-4 py-3 border-b border-slate-100 flex flex-wrap items-center gap-2">
            <div class="mr-auto">
              <h3 class="text-[13px] font-bold text-slate-800 flex items-center gap-2"><i data-lucide="hard-drive" class="w-4 h-4 text-slate-400"></i> พื้นที่ไฟล์แนบแยกหน่วยงาน</h3>
              <p class="text-[11px] text-slate-400 mt-0.5">รูปแจ้งซ่อม/ปิดงาน · รูปผลตรวจและลายเซ็น PM · รูปจดมิเตอร์ · เอกสารเครื่องจักร — นับจากไฟล์จริงบน server</p>
            </div>
            <button type="button" id="sh-storage-btn" class="h-8 px-3 rounded-lg border border-sky-200 bg-sky-50 text-sky-700 text-xs font-bold flex items-center gap-1.5 hover:bg-sky-100"><i data-lucide="calculator" class="w-3.5 h-3.5"></i> คำนวณพื้นที่</button>
          </div>
          <div id="sh-storage" class="p-4 text-[12.5px] text-slate-400">กด “คำนวณพื้นที่” เพื่อนับขนาดไฟล์ (หน่วยงานที่มีไฟล์มากอาจใช้เวลาหลายวินาที)</div>
        </div>
      </div>
    </div>
  </div>
  <?php } ?>

  <!-- Tab: เวอร์ชัน — เวอร์ชันปัจจุบัน + บันทึกการปรับปรุง (config_ctrl/changelog.php) -->
  <?php
  require_once __DIR__ . '/config_ctrl/app_version.php';
  $verLog = @include __DIR__ . '/config_ctrl/changelog.php';
  if (!is_array($verLog)) $verLog = [];
  $verTs = (int)app_version();
  $verTh = function ($ymd, $withTime = false, $ts = 0) {
      static $m = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
      $p = explode('-', $ymd);
      if (count($p) !== 3) return htmlspecialchars($ymd);
      $s = (int)$p[2] . ' ' . $m[(int)$p[1]] . ' ' . ((int)$p[0] + 543);
      if ($withTime && $ts) { $d = new DateTime('@' . $ts); $d->setTimezone(new DateTimeZone('Asia/Bangkok')); $s .= ' ' . $d->format('H:i') . ' น.'; }
      return $s;
  };
  $verDate = '';
  if ($verTs) { $d = new DateTime('@' . $verTs); $d->setTimezone(new DateTimeZone('Asia/Bangkok')); $verDate = $d->format('Y-m-d'); }
  $verCode = $verTs ? $d->format('Y.m.d-Hi') : '-';
  $verTag = ['new' => ['ใหม่', 'bg-emerald-50 text-emerald-700 border-emerald-200'], 'imp' => ['ปรับปรุง', 'bg-sky-50 text-sky-700 border-sky-200'], 'fix' => ['แก้ไข', 'bg-amber-50 text-amber-700 border-amber-200']];
  $verCnt = ['new' => 0, 'imp' => 0, 'fix' => 0];
  foreach ($verLog as $rel) foreach ($rel['items'] as $it) if (isset($verCnt[$it['t']])) $verCnt[$it['t']]++;
  ?>
  <div id="view-version" class="hidden opacity-0 flex-col gap-4 flex-1 lg:min-h-0 w-full transition-opacity duration-300">
    <div class="app-card border border-slate-200 flex flex-col flex-1 lg:min-h-0 overflow-hidden">
      <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center gap-4">
        <div class="flex items-center gap-3 mr-auto min-w-0">
          <div class="w-11 h-11 rounded-xl bg-gradient-to-br from-sky-600 to-sky-800 text-white flex items-center justify-center shadow-md flex-none"><i data-lucide="sparkles" class="w-5 h-5"></i></div>
          <div class="min-w-0">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">เวอร์ชันปัจจุบัน</p>
            <h2 class="text-base font-bold text-slate-800 leading-tight">EasyPro <?php if (!empty($verLog[0]['v'])) { ?><span class="text-sky-700">v<?= htmlspecialchars($verLog[0]['v']) ?></span><?php } ?></h2>
            <p class="text-[11px] text-slate-500 mt-0.5">อัปเดตล่าสุด <?= $verTs ? $verTh($verDate, true, $verTs) : '-' ?> · <span class="font-mono" title="เลข build — เปลี่ยนทุกครั้งที่อัปโหลดไฟล์หน้าเว็บใหม่">build <?= htmlspecialchars($verCode) ?></span></p>
          </div>
        </div>
        <div class="relative w-full sm:w-auto">
          <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
          <input id="ver-q" type="search" placeholder="ค้นหา เช่น แชท, PM, มือถือ" class="input-clean !pl-9 !py-1.5 w-full sm:w-56">
        </div>
        <div class="flex gap-1.5 overflow-x-auto w-full sm:w-auto" id="ver-tags">
          <button type="button" data-t="" class="ver-chip on">ทั้งหมด <b><?= array_sum($verCnt) ?></b></button>
          <?php foreach ($verTag as $k => $t) { ?><button type="button" data-t="<?= $k ?>" class="ver-chip"><?= $t[0] ?> <b><?= $verCnt[$k] ?></b></button><?php } ?>
        </div>
      </div>
      <div class="flex-1 overflow-auto lg:min-h-0 px-5 py-4" style="min-height: 320px">
        <?php if (!$verLog) { ?>
          <p class="text-sm text-slate-400 text-center py-10">ยังไม่มีบันทึกการปรับปรุง</p>
        <?php } ?>
        <ol class="relative border-l-2 border-slate-100 ml-2 space-y-6" id="ver-list">
          <?php foreach ($verLog as $i => $rel) { ?>
          <li class="ver-rel pl-5 relative">
            <span class="absolute -left-[9px] top-1 w-4 h-4 rounded-full border-2 border-white shadow <?= $i === 0 ? 'bg-sky-600' : 'bg-slate-300' ?>"></span>
            <h3 class="text-sm font-bold text-slate-800 flex flex-wrap items-center gap-2">
              <?php if (!empty($rel['v'])) { ?><span class="font-mono text-[12px] font-bold rounded-md px-1.5 py-0.5 <?= $i === 0 ? 'bg-sky-600 text-white' : 'bg-slate-100 text-slate-600' ?>">v<?= htmlspecialchars($rel['v']) ?></span><?php } ?>
              <?= $verTh($rel['date']) ?>
              <?php if ($i === 0) { ?><span class="text-[10px] font-bold text-sky-700 bg-sky-50 border border-sky-200 rounded-full px-2 py-0.5">ปัจจุบัน</span><?php } ?>
              <span class="text-[11px] font-normal text-slate-400"><?= count($rel['items']) ?> รายการ</span>
            </h3>
            <ul class="mt-2 space-y-1.5">
              <?php foreach ($rel['items'] as $it) { $tg = isset($verTag[$it['t']]) ? $verTag[$it['t']] : ['อื่น ๆ', 'bg-slate-50 text-slate-600 border-slate-200']; ?>
              <li class="ver-it flex items-start gap-2 rounded-lg border border-slate-100 bg-white px-3 py-2 text-[13px] text-slate-700" data-t="<?= htmlspecialchars($it['t']) ?>">
                <span class="flex-none mt-0.5 text-[10px] font-bold border rounded-full px-2 py-0.5 <?= $tg[1] ?>"><?= $tg[0] ?></span>
                <span class="min-w-0"><b class="text-slate-800"><?= htmlspecialchars($it['a']) ?></b> — <?= $it['x'] ?></span>
              </li>
              <?php } ?>
            </ul>
          </li>
          <?php } ?>
        </ol>
        <p id="ver-empty" class="hidden text-sm text-slate-400 text-center py-10">ไม่พบรายการที่ตรงกับการค้นหา</p>
      </div>
    </div>
  </div>
</div>
<style>
  .ver-chip { flex: none; white-space: nowrap; height: 2rem; padding: 0 .75rem; border-radius: .5rem; border: 1px solid #e2e8f0; background: #fff; font-size: 12px; font-weight: 600; color: #475569; }
  .ver-chip b { margin-left: 2px; color: #94a3b8; }
  .ver-chip.on { background: #005e8e; border-color: #005e8e; color: #fff; }
  .ver-chip.on b { color: #bae6fd; }
  #ver-tags { scrollbar-width: none; } #ver-tags::-webkit-scrollbar { display: none; } .no-scrollbar { scrollbar-width: none; } .no-scrollbar::-webkit-scrollbar { display: none; }
</style>
<script>
  // แท็บเวอร์ชัน: กรองตามประเภท (ใหม่ / ปรับปรุง / แก้ไข) + ค้นหาข้อความ
  (function () {
    const q = document.getElementById('ver-q'), tags = document.getElementById('ver-tags');
    if (!q || !tags) return;
    let tag = '';
    function apply() {
      const s = q.value.trim().toLowerCase(); let any = false;
      document.querySelectorAll('#ver-list .ver-rel').forEach(rel => {
        let n = 0;
        rel.querySelectorAll('.ver-it').forEach(it => {
          const ok = (!tag || it.dataset.t === tag) && (!s || it.textContent.toLowerCase().includes(s));
          it.classList.toggle('hidden', !ok); if (ok) n++;
        });
        rel.classList.toggle('hidden', !n); if (n) any = true;
      });
      document.getElementById('ver-empty').classList.toggle('hidden', any || !document.querySelector('#ver-list .ver-rel'));
    }
    q.addEventListener('input', apply);
    tags.addEventListener('click', e => {
      const b = e.target.closest('[data-t]'); if (!b) return;
      tag = b.dataset.t; tags.querySelectorAll('.ver-chip').forEach(x => x.classList.toggle('on', x === b)); apply();
    });
  })();
</script>

<!-- ========================================== -->
<!-- Application Scripts (ONE BLOCK ONLY) -->
<!-- ========================================== -->
<script>

function toggleUserDepartment() {
  const role = document.getElementById('user-role').value;
  const wrap = document.getElementById('user-department-wrap');
  const department = document.getElementById('user-department');

  if (role !== 'super_admin') {   // ช่าง / หัวหน้าช่าง / ผู้ใช้งานทั่วไป ต้องมีประเภท
    wrap.classList.remove('hidden');
    department.setAttribute('required', 'required');
  } else {
    wrap.classList.add('hidden');
    department.value = '';
    department.removeAttribute('required');
  }
}

const SYSTEM_MENU = [

{
group:"Repair System",
menus:[
{key:"repair_request",name:"แจ้งซ่อม",icon:"wrench"},
{key:"repair_data",name:"ข้อมูลแจ้งซ่อม",icon:"clipboard-list"},
{key:"work_history",name:"ประวัติงานช่าง",icon:"hard-hat"},
{key:"repair_chat",name:"แชทงานซ่อม",icon:"messages-square"}
]
},

{
group:"Asset System",
menus:[
{key:"meter_data",name:"ข้อมูลมิเตอร์",icon:"activity"},
{key:"machine_data",name:"ข้อมูลเครื่องจักร",icon:"cpu"}
]
},

{
group:"Stock System",
menus:[
{key:"stock_manage",name:"จัดการสต็อก",icon:"package"}
]
},

{
group:"PM System",
menus:[
{key:"pm_plan",name:"วางแผน PM",icon:"notebook-pen"}
]
}

];

// ===== สิทธิ์เมนูแยกตามระดับผู้ใช้ — ผู้ใช้งานทั่วไปใช้ main2.php (เปิด/ปิดได้เฉพาะ "แจ้งซ่อม") =====
const PERM_ROLES = [
  { k: 'technician', l: 'ช่าง', hint: 'เมนูใน main.php ของผู้ใช้ระดับช่าง' },
  { k: 'technician_lead', l: 'หัวหน้าช่าง', hint: 'เมนูใน main.php ของผู้ใช้ระดับหัวหน้าช่าง' },
  { k: 'admin', l: 'Admin', hint: 'เมนูใน main.php ของผู้ดูแลระบบหน่วยงาน (Super Admin เห็นทุกเมนูที่เปิดให้ระดับใดระดับหนึ่ง)' },
  { k: 'employer', l: 'ผู้ใช้งานทั่วไป', hint: 'ผู้ใช้งานทั่วไปใช้หน้าแจ้งซ่อม (main2.php) · แชทงานซ่อมฝั่งผู้แจ้ง (รวมลิงก์ติดตามงาน / QR) ตั้งที่นี่' },
];
let PERM_ROLE = 'technician';
const EMPLOYER_KEYS = ['repair_request', 'repair_chat'];   // ผู้ใช้งานทั่วไป (main2.php) ตั้งได้เฉพาะ แจ้งซ่อม / แชทงานซ่อม — config_ctrl/user_roles.php ur_employer_perm_keys
let permByRole = {};
function permReset(keys) { permByRole = {}; PERM_ROLES.forEach(r => { permByRole[r.k] = (keys || []).filter(k => r.k !== 'employer' || EMPLOYER_KEYS.indexOf(k) !== -1); }); }
permReset([]);

// data: [] / [{sm_key, can_view}] (ทุกระดับเหมือนกัน — ล้างฟอร์ม) · ไม่ส่ง = วาดใหม่จาก permByRole
function renderPermissions(data) {
  if (Array.isArray(data)) { permReset(data.filter(x => x.can_view == 1).map(x => x.sm_key)); PERM_ROLE = 'technician'; }
  const container = document.getElementById("permission-container");
  const role = PERM_ROLES.find(r => r.k === PERM_ROLE) || PERM_ROLES[0];
  const on = permByRole[role.k] || [];

  document.getElementById('perm-role-tabs').innerHTML = PERM_ROLES.map(r => {
    const n = (permByRole[r.k] || []).length;
    return `<button type="button" data-perm-role="${r.k}" class="h-8 rounded-md text-[11px] font-semibold transition ${r.k === role.k ? 'bg-white text-easy-primary shadow-sm' : 'text-slate-500 hover:text-slate-700'}">${r.l} <span class="opacity-60">${n}</span></button>`;
  }).join('');
  document.getElementById('perm-role-hint').textContent = role.hint;

  const groups = role.k === 'employer'
    ? [{ group: 'Repair System', menus: SYSTEM_MENU[0].menus.filter(m => EMPLOYER_KEYS.indexOf(m.key) !== -1) }]
    : SYSTEM_MENU;
  container.innerHTML = groups.map(group => {
    const menus = group.menus.map(menu => {
      const checked = on.indexOf(menu.key) !== -1 ? "checked" : "";

      return `
        <div class="flex items-center justify-between p-3 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 transition">
          <div class="flex items-center gap-3">
            <div class="w-8 h-8 rounded-lg bg-slate-100 flex items-center justify-center">
              <i data-lucide="${menu.icon}" class="w-4 h-4 text-slate-600"></i>
            </div>
            <div>
              <div class="text-xs font-semibold text-slate-700">${role.k === 'employer' ? (menu.key === 'repair_chat' ? 'แชทกับช่าง' : menu.name + ' · ติดตามงาน') : menu.name}</div>
            </div>
          </div>

          <input type="checkbox" class="toggle-switch perm-check" value="${menu.key}" ${checked}>
        </div>
      `;
    }).join("");

    return `
      <div class="border rounded-lg p-3 bg-slate-50">
        <div class="text-[11px] font-bold text-slate-500 mb-2">${group.group}</div>
        <div class="space-y-2">${menus}</div>
      </div>
    `;
  }).join("");
  const all = document.getElementById('perm-select-all');
  if (all) { const boxes = container.querySelectorAll('.perm-check'); all.checked = boxes.length > 0 && [...boxes].every(b => b.checked); }

  lucide.createIcons();
}
function permCollect() { permByRole[PERM_ROLE] = Array.from(document.querySelectorAll('#permission-container .perm-check:checked')).map(el => el.value); }

document.addEventListener("click", (e) => {
  const t = e.target.closest('[data-perm-role]');
  if (!t) return;
  permCollect();
  PERM_ROLE = t.dataset.permRole;
  renderPermissions();
});

document.addEventListener("change",(e)=>{

if(e.target.id==="perm-select-all"){

const checked = e.target.checked;

document
.querySelectorAll("#permission-container .perm-check")
.forEach(el=>el.checked = checked);

}
if (e.target.id === "perm-select-all" || e.target.classList.contains('perm-check')) { permCollect(); const keep = document.getElementById('perm-select-all').checked; renderPermissions(); if (e.target.id === 'perm-select-all') document.getElementById('perm-select-all').checked = keep; }

});

 // โหลดสิทธิ์ทุกระดับของหน่วยงาน
 async function loadPermissions(ag_id){
  const res = await Promise.all(PERM_ROLES.map(r =>
    fetch(`api_agency.php?action=get_permissions&ag_id=${ag_id}&role=${r.k}`).then(x => x.json()).catch(() => null)));
  permReset([]);
  PERM_ROLES.forEach((r, i) => {
    const j = res[i];
    if (j && j.success) permByRole[r.k] = (j.data || []).filter(x => x.can_view == 1).map(x => x.sm_key);
  });
  PERM_ROLE = 'technician';
  renderPermissions();
}
 
  /** ==========================================
   * 0) API URL
   * ========================================== */
  const USER_API_URL   = "api_user.php";
  const AGENCY_API_URL = "api_agency.php";
  const AM_SUPER = <?= $amIsSuper ? "true" : "false" ?>;   // ลบ/กู้คืนหน่วยงาน เฉพาะ Super Admin
  const USERS_TABLE_ONLY_SUPER_ADMIN = false; // ถ้าจะ filter เฉพาะ super_admin ในตาราง users ให้เปลี่ยนเป็น true

  /** ==========================================
   * 1) State
   * ========================================== */
  let agencies = [];
  let allUsers = [];
  let adminMasterList = [];

  // Leaflet
  let map = null;
  let mapMarker = null;
  let tempLoc = { lat: '', lng: '', address: '' };
  let isMapFullscreen = false;

  /** ==========================================
   * 2) Helpers
   * ========================================== */
  function escapeHtml(s) {
    return String(s ?? '').replace(/[&<>"']/g, (m) => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    }[m]));
  }

  function stringToColor(str) {
    let hash = 0;
    for (let i = 0; i < str.length; i++) hash = str.charCodeAt(i) + ((hash << 5) - hash);
    return `hsl(${Math.abs(hash) % 360}, 65%, 45%)`;
  }

  function refreshIcons() {
    if (typeof lucide !== 'undefined') lucide.createIcons();
  }

  const Toast = Swal.mixin({
    toast: true,
    position: "top-end",
    showConfirmButton: false,
    timer: 3000,
    timerProgressBar: true,
    didOpen: (toast) => {
      toast.onmouseenter = Swal.stopTimer;
      toast.onmouseleave = Swal.resumeTimer;
    }
  });

  function showToast(msg, type = 'success') {
    Toast.fire({ icon: type === 'error' ? 'error' : 'success', title: msg });
  }

  async function apiGet(url) {
    const res = await fetch(url);
    return res.json();
  }
  async function apiPost(url, data) {
    const res = await fetch(url, {
      method: "POST",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=utf-8" },
      body: new URLSearchParams(data).toString()
    });
    return res.json();
  }

  /** ==========================================
   * 3) Tab Switch
   * ========================================== */
  // แท็บย่อย รายการ / ฟอร์ม (จอแคบ < lg) — label: ชื่อแท็บฟอร์ม (เพิ่ม… / แก้ไข…)
  function subTab(view, which, label) {
    const v = document.getElementById('view-' + view); if (!v) return;
    v.dataset.sub = which;
    v.querySelectorAll('.sub-btn').forEach(b => b.classList.toggle('on', b.dataset.sub === which));
    const lbl = v.querySelector('[data-sub-lbl]');
    if (lbl) lbl.textContent = label || (view === 'agency' ? 'เพิ่มหน่วยงาน' : 'เพิ่มผู้ใช้');
    if (window.innerWidth < 1024) window.scrollTo({ top: 0, behavior: 'smooth' });
  }
  document.querySelectorAll('.sub-tabs').forEach(t => t.addEventListener('click', e => {
    const b = e.target.closest('.sub-btn'); if (!b) return;
    // กดแท็บฟอร์มเองโดยยังไม่ได้เลือกแก้ไข => ฟอร์มเพิ่มใหม่ (คงค่าที่กรอกค้างไว้)
    const editing = t.dataset.view === 'agency' ? document.getElementById('edit-id').value : document.getElementById('edit-user-id').value;
    subTab(t.dataset.view, b.dataset.sub, editing ? (t.dataset.view === 'agency' ? 'แก้ไขหน่วยงาน' : 'แก้ไขผู้ใช้') : '');
  }));

  function switchTab(tabName) {
    ['agency', 'users', 'monitor', 'health', 'version'].forEach(function (name) {
      const view = document.getElementById('view-' + name);
      const btn = document.getElementById('tab-' + name + '-btn');
      if (!view) return;
      if (name === tabName) {
        view.classList.remove('hidden');
        view.classList.add('flex');
        setTimeout(() => view.classList.remove('opacity-0'), 20);
        if (btn) btn.classList.add('active');
      } else {
        view.classList.add('hidden', 'opacity-0');
        view.classList.remove('flex');
        if (btn) btn.classList.remove('active');
      }
    });
    if (tabName === 'monitor' && window.amOpen) window.amOpen();
    if (tabName === 'health' && window.shOpen) window.shOpen();
  }

  /** ==========================================
   * 4) Load Data
   * ========================================== */
  async function fetchUsers() {
    const json = await apiGet(`${USER_API_URL}?action=list`);
    if (!json.success) throw new Error(json.message || "load users failed");

    let data = json.data || [];
    if (USERS_TABLE_ONLY_SUPER_ADMIN) data = data.filter(u => u.user_level === 'super_admin');

    allUsers = data.map(u => {
      const first = (u.user_name || "").trim();
      const last  = (u.user_fname || "").trim();
      const avatar = ((first.charAt(0) || "") + (last.charAt(0) || "")).toUpperCase() || "U";
      return {
		  id: u.id,
		  username: u.user_id,
		  fname: first,
		  lname: last,
		  email: u.user_email || '',
		  role: u.user_level,
		  department: u.user_department || '',
		  agency_names: Array.isArray(u.agency_names) ? u.agency_names : [],
		  status_login: u.user_status_login,
		  status: (u.user_status_login == 1 ? "Active" : "Inactive"),
		  avatar
		};
    });
  }
  
  function getPermissionLabel(key) {
	  const map = {
		repair_request: 'แจ้งซ่อม',
		repair_data: 'ข้อมูลแจ้งซ่อม',
		work_history: 'ประวัติงานช่าง',
		repair_chat: 'แชทงานซ่อม',
		meter_data: 'ข้อมูลมิเตอร์',
		machine_data: 'ข้อมูลเครื่องจักร',
		stock_manage: 'จัดการสต็อก',
		pm_plan: 'วางแผน PM'
	  };
	
	  return map[key] || key;
	}

  async function fetchSuperAdmins() {
    const json = await apiGet(`${USER_API_URL}?action=list_super_admin`);
    if (!json.success) throw new Error(json.message || "load super_admin failed");

    adminMasterList = (json.data || []).map(u => ({
      user_id: u.user_id,
      name: `${(u.user_name || '').trim()} ${(u.user_fname || '').trim()}`.trim() || u.user_id,
      role: u.user_level
    }));
  }

  async function fetchAgencies() {
    const json = await apiGet(`${AGENCY_API_URL}?action=list`);
    if (!json.success) throw new Error(json.message || "load agencies failed");

    agencies = (json.data || []).map(a => ({
	  id: String(a.ag_id),
	  code: a.ag_job || '',
	  doc_format: a.ag_format || '',
	  name: a.ag_contract || '',
	  address: a.ag_located || '',
	  lat: a.ag_latitude || '',
	  lng: a.ag_longitude || '',
	  start_date: a.ag_start_date || '',
	  end_date: a.ag_end_date || '',
	  status: Number(a.ag_status ?? 0),
	  employers: a.employers || [],
	  permissions: a.permissions || [],
	  contract_rounds: Number(a.contract_rounds || 0)
	}));
  }

  window.addEventListener('DOMContentLoaded', async () => {
    if (document.getElementById('tab-monitor-btn') && window.amOpen) window.amOpen();   // Monitor เปิดเป็นค่าเริ่มต้น (super admin)
    try {
      await fetchUsers();
      await fetchSuperAdmins();
      await fetchAgencies();
 // ⭐ render permission เปล่าก่อน
    renderPermissions([]);
      renderUserTable();
      renderAgencyTable();
      addAdminRow('');
    toggleUserDepartment();

      setTimeout(refreshIcons, 100);
    } catch (err) {
      console.error(err);
      Swal.fire({ icon: 'error', title: 'โหลดข้อมูลไม่สำเร็จ', text: err.message || 'เกิดข้อผิดพลาด', confirmButtonColor: '#005e8e' });
    }
  });

  /** ==========================================
   * 5) Leaflet Map
   * ========================================== */
  function initLeafletMap() {
    if (map) return;
    map = L.map('map-view').setView([13.7563, 100.5018], 12);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '&copy; OpenStreetMap contributors' }).addTo(map);

    map.on('click', function(e) {
      updateLocationData(e.latlng.lat, e.latlng.lng);
    });
  }

  async function updateLocationData(lat, lng) {
    lat = parseFloat(lat).toFixed(6);
    lng = parseFloat(lng).toFixed(6);

    if (mapMarker) mapMarker.setLatLng([lat, lng]);
    else mapMarker = L.marker([lat, lng]).addTo(map);

    map.setView([lat, lng], 15);
    tempLoc.lat = lat;
    tempLoc.lng = lng;
    document.getElementById('map-address-preview').innerText = "กำลังค้นหาข้อมูลที่อยู่...";

    try {
      const res = await fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${lat}&lon=${lng}&accept-language=th`);
      const data = await res.json();
      if (data && data.display_name) {
        tempLoc.address = data.display_name;
        document.getElementById('map-address-preview').innerText = tempLoc.address;
      } else {
        tempLoc.address = '';
        document.getElementById('map-address-preview').innerText = `ละติจูด: ${lat}, ลองติจูด: ${lng} (ไม่พบรายละเอียดที่อยู่)`;
      }
    } catch (e) {
      document.getElementById('map-address-preview').innerText = `ละติจูด: ${lat}, ลองติจูด: ${lng}`;
    }
  }

  async function searchLocationOnMap() {
    const query = document.getElementById('map-search-input').value.trim();
    if (!query) return;

    const searchBtn = document.getElementById('btn-map-search');
    const originalText = searchBtn.innerHTML;
    searchBtn.innerHTML = `<i data-lucide="loader-2" class="w-3.5 h-3.5 animate-spin"></i> <span>กำลังหา...</span>`;
    searchBtn.disabled = true;
    refreshIcons();

    const coordRegex = /^[-+]?([1-8]?\d(\.\d+)?|90(\.0+)?)[,\s]+[-+]?(180(\.0+)?|((1[0-7]\d)|([1-9]?\d))(\.\d+)?)$/;

    try {
      if (coordRegex.test(query)) {
        const parts = query.split(/[,\s]+/).filter(Boolean);
        await updateLocationData(parts[0], parts[1]);
      } else {
        const res = await fetch(`https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(query)}&limit=1&accept-language=th`);
        const data = await res.json();
        if (data && data.length > 0) {
          await updateLocationData(data[0].lat, data[0].lon);
        } else {
          Swal.fire({ icon: 'warning', title: 'ไม่พบสถานที่', text: 'ไม่พบสถานที่ที่ค้นหา กรุณาลองใช้คำอื่น', confirmButtonColor: '#005e8e' });
          document.getElementById('map-address-preview').innerText = "ไม่พบสถานที่ กรุณาลองคลิกบนแผนที่เอง";
        }
      }
    } catch (err) {
      Swal.fire({ icon: 'error', title: 'ข้อผิดพลาด', text: 'เกิดข้อผิดพลาดในการเชื่อมต่อเซิร์ฟเวอร์แผนที่', confirmButtonColor: '#005e8e' });
    }

    searchBtn.innerHTML = originalText;
    searchBtn.disabled = false;
    refreshIcons();
  }

  function openMapModal() {
    const modal = document.getElementById('map-modal');
    const content = document.getElementById('map-modal-content');

    modal.classList.remove('hidden');
    modal.classList.add('flex');

    setTimeout(() => {
      modal.classList.remove('opacity-0');
      content.classList.remove('scale-95');
      initLeafletMap();

      setTimeout(() => {
        if (map) map.invalidateSize();

        const currentLat = document.getElementById('agency-lat').value;
        const currentLng = document.getElementById('agency-lng').value;

        if (currentLat && currentLng) {
          const l = [parseFloat(currentLat), parseFloat(currentLng)];
          map.setView(l, 15);
          if (!mapMarker) mapMarker = L.marker(l).addTo(map);
          else mapMarker.setLatLng(l);

          tempLoc = {
            lat: currentLat,
            lng: currentLng,
            address: document.getElementById('agency-address').value || ''
          };

          document.getElementById('map-address-preview').innerText =
            tempLoc.address || `ละติจูด: ${currentLat}, ลองติจูด: ${currentLng}`;
        }
      }, 300);
    }, 50);
  }

  function closeMapModal() {
    if (isMapFullscreen) toggleMapFullscreen();
    const modal = document.getElementById('map-modal');
    const content = document.getElementById('map-modal-content');

    modal.classList.add('opacity-0');
    content.classList.add('scale-95');
    setTimeout(() => { modal.classList.add('hidden'); modal.classList.remove('flex'); }, 300);
  }

  function toggleMapFullscreen() {
    const modal = document.getElementById('map-modal');
    const content = document.getElementById('map-modal-content');
    const mapView = document.getElementById('map-view');
    const icon = document.getElementById('fullscreen-icon');

    isMapFullscreen = !isMapFullscreen;
    if (isMapFullscreen) {
      modal.classList.remove('p-4');
      content.classList.remove('max-w-3xl', 'rounded-xl');
      content.classList.add('h-full', 'max-w-full', 'rounded-none');
      mapView.classList.remove('h-[350px]', 'sm:h-[400px]');
      mapView.classList.add('flex-1');
      icon.setAttribute('data-lucide', 'minimize');
    } else {
      modal.classList.add('p-4');
      content.classList.remove('h-full', 'max-w-full', 'rounded-none');
      content.classList.add('max-w-3xl', 'rounded-xl');
      mapView.classList.remove('flex-1');
      mapView.classList.add('h-[350px]', 'sm:h-[400px]');
      icon.setAttribute('data-lucide', 'maximize');
    }
    refreshIcons();
    setTimeout(() => { if (map) map.invalidateSize(); }, 350);
  }

  function confirmMapLocation() {
    if (!tempLoc.lat) {
      Swal.fire({ icon: 'warning', title: 'แจ้งเตือน', text: 'กรุณาคลิกเลือกตำแหน่งบนแผนที่ก่อน', confirmButtonColor: '#005e8e' });
      return;
    }
    document.getElementById('agency-lat').value = tempLoc.lat;
    document.getElementById('agency-lng').value = tempLoc.lng;
    if (tempLoc.address) document.getElementById('agency-address').value = tempLoc.address;
    closeMapModal();
  }

  /** ==========================================
   * 6) Agency UI
   * ========================================== */
  function renderAgencyTable() {
    const tbody = document.getElementById('agency-table-body');
    const searchTerm = (document.getElementById('agency-search')?.value || '').toLowerCase();

    const filtered = agencies.filter(a =>
      (a.code || '').toLowerCase().includes(searchTerm) ||
      (a.doc_format || '').toLowerCase().includes(searchTerm) ||
      (a.name || '').toLowerCase().includes(searchTerm) ||
      (a.address || '').toLowerCase().includes(searchTerm)
    );

    tbody.innerHTML = filtered.map(item => {
      const emps = Array.isArray(item.employers) ? item.employers : [];
      const empsNorm = emps.map(e => typeof e === 'string' ? ({ user_id: e, name: e }) : e);

      const badge = item.status == 1
        ? '<span class="ml-2 text-[10px] font-bold px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200">เปิด</span>'
        : '<span class="ml-2 text-[10px] font-bold px-2 py-0.5 rounded bg-slate-50 text-slate-600 border border-slate-200">ปิด</span>';
		
	  const perms = Array.isArray(item.permissions) ? item.permissions : [];
      const permBadges = perms.length > 0
        ? perms.map(p => `
            <span class="inline-flex items-center px-2 py-1 rounded-md bg-blue-50 text-blue-700 border border-blue-200 text-[10px] font-medium">
              ${escapeHtml(getPermissionLabel(p))}
            </span>
          `).join('')
        : `<span class="text-slate-400 text-[10px]">ไม่มีสิทธิ์</span>`;
		
			
      return `
        <tr class="hover:bg-slate-50 transition-colors">
          <td class="rt-top px-5 py-3 font-mono text-slate-500 text-[11px]">${escapeHtml(item.code)}</td>
          <td class="rt-main px-5 py-3">
			  <div class="font-bold text-slate-800 flex items-center gap-2">
				<span>${escapeHtml(item.name)}</span>
				${badge}
			  </div>
			
			  ${item.doc_format ? `
				<div class="text-[11px] text-slate-500 mt-1">
				  <span class="font-mono">${escapeHtml(item.doc_format)}</span>
				</div>` : ''}
			
			  ${(item.start_date || item.end_date) ? `
				  <div class="text-[11px] text-slate-500 mt-1 flex items-center gap-1">
					<i data-lucide="calendar-range" class="w-3.5 h-3.5"></i>
					<span>
					  ${item.start_date ? escapeHtml(formatThaiDate(item.start_date)) : '-'}
					  ถึง
					  ${item.end_date ? escapeHtml(formatThaiDate(item.end_date)) : '-'}
					</span>
					${item.contract_rounds > 1 ? `<span class="ml-1 shrink-0 whitespace-nowrap text-[10px] font-bold px-1.5 py-0.5 rounded bg-sky-50 text-sky-700 border border-sky-100" title="จำนวนรอบสัญญา ${item.contract_rounds} รอบ">ต่อสัญญา ${item.contract_rounds - 1} ครั้ง</span>` : ''}
				  </div>` : ''}
			
			  ${item.address ? `
				<div class="rt-addr text-[11px] text-slate-500 mt-1 flex items-start gap-1 max-w-[320px]">
				  <i data-lucide="map-pin" class="w-3.5 h-3.5 shrink-0 mt-0.5"></i>
				  <span class="line-clamp-2" title="${escapeHtml(item.address)}">${escapeHtml(item.address)}</span>
				</div>` : ''}
			</td>
			<td class="rt-full px-5 py-3" data-l="สิทธิ์ระบบ">
			  <div class="flex flex-wrap gap-1.5 max-w-[260px]">
				${permBadges}
			  </div>
			</td>
          <td class="rt-hide px-5 py-3 text-center">
            <span class="inline-flex items-center justify-center w-5 h-5 rounded-full bg-slate-100 text-slate-600 text-[10px] font-bold">${empsNorm.length}</span>
          </td>
          <td class="rt-full px-5 py-3" data-l="ผู้ดูแล (${empsNorm.length})">
            <div class="flex -space-x-1.5">
              ${empsNorm.length > 0 ? empsNorm.slice(0, 4).map(adm => `
                <div class="w-7 h-7 rounded-full border-2 border-white flex items-center justify-center text-[9px] font-bold shadow-sm text-white"
                     style="background-color:${stringToColor(adm.name || adm.user_id)}"
                     title="${escapeHtml((adm.name||adm.user_id) + ' (' + (adm.user_id||'') + ')')}">
                  ${(adm.name || adm.user_id || 'U').substring(0,2).toUpperCase()}
                </div>
              `).join('') : '<span class="text-slate-400 text-[10px]">ไม่มีผู้ดูแล</span>'}
              ${empsNorm.length > 4 ? `<div class="w-7 h-7 rounded-full border-2 border-white bg-slate-100 text-slate-500 flex items-center justify-center text-[9px] font-bold shadow-sm">+${empsNorm.length - 4}</div>` : ''}
            </div>
          </td>
          <td class="rt-act px-5 py-3 text-center">
            <div class="flex items-center justify-center gap-1.5">
              <button onclick="editAgency('${item.id}')" class="p-1.5 text-slate-400 hover:text-easy-primary hover:bg-blue-50 rounded transition-colors" title="Edit">
                <i data-lucide="edit-2" class="w-3.5 h-3.5"></i>
              </button>
              ${AM_SUPER ? `<button onclick="deleteAgency('${item.id}')" class="p-1.5 text-slate-400 hover:text-red-500 hover:bg-red-50 rounded transition-colors" title="ลบหน่วยงาน (สำรองข้อมูลก่อน)">
                <i data-lucide="trash" class="w-3.5 h-3.5"></i>
              </button>` : ""}
            </div>
          </td>
        </tr>
      `;
    }).join('');

    document.getElementById('stat-agencies').innerText = filtered.length;
    refreshIcons();
  }

  function addAdminRow(initialUserId = '', append = false) {
    const container = document.getElementById('admin-inputs-container');
    const div = document.createElement('div');
    div.className = 'admin-row-card p-2 rounded-lg border border-slate-200 bg-slate-50 space-y-2';

    div.innerHTML = `
      <div class="flex items-center gap-2">
        <div class="flex-1 relative">
          <i data-lucide="search" class="w-3.5 h-3.5 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
          <input type="text" class="input-clean pl-9 admin-search" placeholder="ค้นหาชื่อผู้ดูแล...">
        </div>
        <button type="button"
          onclick="this.closest('.admin-row-card').remove(); refreshIcons();"
          class="text-slate-400 hover:text-red-500 p-2 rounded hover:bg-white transition-colors shrink-0">
          <i data-lucide="x" class="w-4 h-4"></i>
        </button>
      </div>

      <select class="input-clean admin-select">
        <option value="">-- เลือกผู้ใช้ --</option>
        ${adminMasterList.map(u => `<option value="${u.user_id}" ${String(initialUserId)===String(u.user_id)?'selected':''}>${escapeHtml(u.name)} (${escapeHtml(u.user_id)})</option>`).join('')}
      </select>
    `;

    if (append) container.appendChild(div); else container.prepend(div);

    const searchInput = div.querySelector('.admin-search');
    const select = div.querySelector('.admin-select');

    searchInput.addEventListener('input', () => {
      const q = searchInput.value.trim().toLowerCase();
      const opts = adminMasterList.filter(u =>
        (u.name || '').toLowerCase().includes(q) || (u.user_id || '').toLowerCase().includes(q)
      );
      const cur = select.value;

      select.innerHTML = `<option value="">-- เลือกผู้ใช้ --</option>` +
        opts.map(u => `<option value="${u.user_id}" ${u.user_id===cur?'selected':''}>${escapeHtml(u.name)} (${escapeHtml(u.user_id)})</option>`).join('');
    });

    refreshIcons();
  }

  async function handleFormSubmit(e) {
  e.preventDefault();

  const editId        = document.getElementById('edit-id').value;
  const ag_job        = document.getElementById('agency-code').value.trim();
  const ag_format     = document.getElementById('agency-doc-format').value.trim();
  const ag_contract   = document.getElementById('agency-name').value.trim();
  const ag_located    = document.getElementById('agency-address').value.trim();
  const ag_latitude   = document.getElementById('agency-lat').value.trim();
  const ag_longitude  = document.getElementById('agency-lng').value.trim();
  const ag_status     = document.getElementById('agency-status').value;
  const ag_start_date = document.getElementById('agency-start-date').value;
  const ag_end_date   = document.getElementById('agency-end-date').value;

  const employerIds = Array.from(document.querySelectorAll('.admin-select'))
    .map(s => s.value)
    .filter(Boolean);

  if (!ag_job || !ag_contract) {
    showToast('กรุณากรอก รหัสหน่วยงาน และ ชื่อหน่วยงาน', 'error');
    return;
  }

  if (ag_start_date && ag_end_date && ag_start_date > ag_end_date) {
    showToast('วันที่เริ่มต้นต้องไม่มากกว่าวันที่สิ้นสุด', 'error');
    return;
  }

  // แชทงานซ่อมต้องเปิดทั้งสองฝั่ง: ผู้แจ้งเปิดแต่ไม่มีเจ้าหน้าที่เปิด (ข้อความไม่มีใครเห็น) หรือกลับกัน => ถาม
  permCollect();
  const STAFF_ROLES = ['technician', 'technician_lead', 'admin'];
  const staffChat = STAFF_ROLES.some(r => (permByRole[r] || []).includes('repair_chat'));
  const reporterChat = (permByRole.employer || []).includes('repair_chat');
  if (staffChat !== reporterChat) {
    const c = await Swal.fire({
      icon: 'warning',
      title: 'แชทงานซ่อมเปิดอยู่ฝั่งเดียว',
      html: reporterChat
        ? 'ผู้ใช้งานทั่วไป<b>ยังส่งแชทได้</b> แต่<b>ไม่มีเจ้าหน้าที่ระดับใด</b>เห็นแชท — ข้อความจะไม่มีใครตอบ'
        : 'เจ้าหน้าที่ใช้แชทได้ แต่<b>ผู้ใช้งานทั่วไปปิดแชทกับช่าง</b>อยู่ — ผู้แจ้งจะไม่เห็นข้อความของช่าง',
      showDenyButton: true, showCancelButton: true,
      confirmButtonText: reporterChat ? 'ปิดแชทของผู้ใช้งานทั่วไปด้วย' : 'เปิดแชทให้ผู้ใช้งานทั่วไปด้วย',
      denyButtonText: 'บันทึกตามนี้', cancelButtonText: 'กลับไปแก้',
      confirmButtonColor: '#005e8e', denyButtonColor: '#64748b'
    });
    if (c.isDismissed) return;
    if (c.isConfirmed) {
      const emp = (permByRole.employer || []).filter(k => k !== 'repair_chat');
      if (!reporterChat) emp.push('repair_chat');
      permByRole.employer = emp;
      if (PERM_ROLE === 'employer') renderPermissions();
    }
  }

  // ปุ่มบันทึก: สถานะกำลังบันทึก + กดซ้ำไม่ได้ (เดิมไม่มีอะไรบอกระหว่างรอ)
  const submitBtn = document.getElementById('submit-btn');
  const submitHtml = submitBtn ? submitBtn.innerHTML : '';
  if (submitBtn) {
    if (submitBtn.disabled) return;
    submitBtn.disabled = true;
    submitBtn.classList.add('opacity-70', 'cursor-wait');
    submitBtn.innerHTML = '<span class="w-4 h-4 rounded-full border-2 border-white/60 border-t-transparent animate-spin"></span> กำลังบันทึก...';
  }

  try {
    const payload = {
      action: editId ? 'update' : 'create',
      ag_id: editId || '',
      ag_job,
      ag_format,
      ag_contract,
      ag_located,
      ag_latitude,
      ag_longitude,
      ag_status,
      ag_start_date,
      ag_end_date,
      employers: JSON.stringify(employerIds),
      menus: JSON.stringify(getPermissions()),
      menus_by_role: (permCollect(), JSON.stringify(permByRole))
    };

    const json = await apiPost(AGENCY_API_URL, payload);
    if (!json.success) throw new Error(json.message || 'save failed');

    showToast(editId ? 'อัปเดตหน่วยงานสำเร็จ' : 'เพิ่มหน่วยงานสำเร็จ');

    await fetchAgencies();
    renderAgencyTable();
    resetForm();
    subTab('agency', 'list');
  } catch (err) {
    Swal.fire({
      icon:'error',
      title:'บันทึกไม่สำเร็จ',
      text: err.message || 'เกิดข้อผิดพลาด',
      confirmButtonColor:'#005e8e'
    });
  } finally {
    if (submitBtn) {
      submitBtn.disabled = false;
      submitBtn.classList.remove('opacity-70', 'cursor-wait');
      submitBtn.innerHTML = submitHtml;
      if (window.lucide) lucide.createIcons();
    }
  }
}

function formatThaiDate(dateStr) {
  if (!dateStr) return '-';

  const d = new Date(dateStr);
  if (isNaN(d.getTime())) return dateStr;

  return new Intl.DateTimeFormat('th-TH', {
    day: 'numeric',
    month: 'long',
    year: 'numeric'
  }).format(d);
}

// เมนูรวมทุกระดับ (ส่งคู่กับ menus_by_role — api_agency.php ใช้ menus_by_role ก่อน)
function getPermissions(){
permCollect();
const all = [];
Object.keys(permByRole).forEach(k => permByRole[k].forEach(p => { if (all.indexOf(p) === -1) all.push(p); }));
return all;
}
  async function editAgency(id) {
		  const a = agencies.find(x => String(x.id) === String(id));
		  if (!a) return;
		
		  document.getElementById('edit-id').value = a.id;
		  document.getElementById('agency-code').value = a.code || '';
		  document.getElementById('agency-doc-format').value = a.doc_format || '';
		  document.getElementById('agency-name').value = a.name || '';
		  document.getElementById('agency-address').value = a.address || '';
		  document.getElementById('agency-lat').value = a.lat || '';
		  document.getElementById('agency-lng').value = a.lng || '';
		  document.getElementById('agency-start-date').value = a.start_date || '';
		  document.getElementById('agency-end-date').value = a.end_date || '';
		  document.getElementById('agency-status').value = String(a.status ?? 1);
		
		  await loadPermissions(id);
		
		  document.getElementById('form-title').innerHTML =
			`<i data-lucide="edit-3" class="w-4 h-4 text-orange-500"></i> <span>แก้ไขหน่วยงาน</span>`;
		
		  const container = document.getElementById('admin-inputs-container');
		  container.innerHTML = '';
		
		  const emps = Array.isArray(a.employers) ? a.employers : [];
		  const ids = emps.map(e => (typeof e === 'string' ? e : (e.user_id || ''))).filter(Boolean);
		
		  if (ids.length) ids.forEach(uid => addAdminRow(uid, true));
		  else addAdminRow('', true);
		
		  refreshIcons();
		  subTab('agency', 'form', 'แก้ไขหน่วยงาน');
		  loadContracts(a.id);
		}

  /** ==========================================
   * ลบหน่วยงาน (Super Admin) — ต้องดาวน์โหลดไฟล์สำรองเก็บไว้ที่อื่นก่อน แล้วจึงยืนยันลบ
   *  ไฟล์สำรอง (ZIP) = ข้อมูลทุกตารางของหน่วยงาน + ไฟล์แนบ → กู้คืนได้ที่ปุ่ม "กู้คืนหน่วยงาน"
   * ========================================== */
  const AB_URL = 'handle_agency_backup.php';
  const abSize = b => { b = Number(b || 0); const u = ['B', 'KB', 'MB', 'GB', 'TB']; let i = 0; while (b >= 1024 && i < u.length - 1) { b /= 1024; i++; } return (i ? b.toFixed(b < 10 ? 1 : 0) : b) + ' ' + u[i]; };
  const abNum = n => Number(n || 0).toLocaleString('th-TH');
  const abDT = s => { if (!s) return '-'; const d = new Date(String(s).replace(' ', 'T')); return d.toLocaleString('th-TH', { day: 'numeric', month: 'short', year: '2-digit', hour: '2-digit', minute: '2-digit' }); };
  const AB_TBL = { repair_requests: 'ใบแจ้งซ่อม', pm_plans: 'แผน PM', pm_work_records: 'บันทึกงาน PM', tb_ass_list: 'ทรัพย์สิน/เครื่องจักร', tb_user: 'ผู้ใช้', tb_meter: 'มิเตอร์', tb_repair_product: 'สินค้า/อะไหล่', repair_chat_messages: 'ข้อความแชท' };

  async function deleteAgency(id) {
    if (!AM_SUPER) return Swal.fire({ icon: 'info', title: 'เฉพาะ Super Admin', text: 'การลบหน่วยงานต้องให้ Super Admin ทำ (ต้องสำรองข้อมูลก่อน)', confirmButtonColor: '#005e8e' });
    let s = null, busy = false;
    const load = async () => {
      const r = await (await fetch(`${AB_URL}?action=summary&ag=${encodeURIComponent(id)}`)).json();
      if (!r.success) throw new Error(r.error || 'โหลดข้อมูลไม่สำเร็จ');
      s = r; return r;
    };
    const ok = b => b && b.current && b.fresh;
    const view = () => {
      const b = s.backups[0];
      const top = Object.keys(AB_TBL).filter(t => s.counts[t]).map(t => `<span class="inline-flex px-2 py-0.5 rounded-md bg-slate-100 text-slate-600">${AB_TBL[t]} ${abNum(s.counts[t])}</span>`).join('');
      const bk = !b ? '<div class="text-[12px] text-slate-400">ยังไม่เคยสำรอง</div>'
        : `<div class="text-[12px] ${ok(b) ? 'text-emerald-700' : 'text-amber-700'}">${ok(b) ? '✓ ' : ''}สำรองล่าสุด ${abDT(b.at)} · ${abSize(b.bytes)} <span class="text-slate-400">(${escapeHtml(b.file || '')})</span>
           ${!b.current ? '<br>ข้อมูลเปลี่ยนไปหลังสำรอง — ต้องดาวน์โหลดใหม่' : !b.fresh ? '<br>เก่าเกิน 24 ชั่วโมง — ต้องดาวน์โหลดใหม่' : ''}</div>`;
      const can = ok(b);
      return `<div class="text-left">${abHead('trash-2', 'bg-rose-50 text-rose-600', 'ลบหน่วยงาน', 'สำรองข้อมูลเก็บไว้ที่อื่นก่อน แล้วจึงยืนยันลบ — กู้คืนได้เมื่อกลับมาร่วมงานกันอีกครั้ง')}<div class="px-5 sm:px-6 py-4 flex flex-col gap-3 text-[13px]">
        <div class="rounded-xl bg-rose-50 border border-rose-200 text-rose-800 p-3 text-[12.5px] leading-relaxed">ลบ <b>${escapeHtml(s.agency.name || '')}</b> (${escapeHtml(s.agency.code || '')}) และข้อมูลทั้งหมดของหน่วยงานนี้ออกจากระบบ:
          ข้อมูล <b>${abNum(s.rows)}</b> แถว · ไฟล์แนบ <b>${abNum(s.files)}</b> ไฟล์ (${abSize(s.files_bytes)})
          <div class="flex flex-wrap gap-1 mt-2 text-[11px]">${top}</div>
          ${s.users.shared ? `<div class="mt-2 text-[11.5px]">ผู้ใช้ ${abNum(s.users.shared)} คนที่ดูแลหน่วยงานอื่นด้วยจะไม่ถูกลบ (ย้ายไปหน่วยงานที่ดูแลอยู่)</div>` : ''}</div>
        <div class="rounded-xl border border-slate-200 p-3 flex flex-col gap-2">
          <div class="font-bold text-slate-800">1. ดาวน์โหลดไฟล์สำรอง แล้วเก็บไว้ที่อื่น</div>
          <div class="text-[12px] text-slate-500 leading-relaxed">ไฟล์ ZIP มีข้อมูลทุกตาราง + ไฟล์แนบ ใช้กู้คืนเมื่อกลับมาร่วมงานกันอีกครั้ง (เมนู กู้คืนหน่วยงาน) — เก็บไว้ใน Google Drive / คอมพิวเตอร์ / ฮาร์ดดิสก์สำรอง · ไฟล์มีข้อมูลผู้ใช้ เก็บในที่ปลอดภัย</div>
          ${bk}
          <button type="button" id="ab-dl" class="w-full sm:w-auto sm:self-start h-10 px-5 rounded-xl bg-slate-800 text-white text-[13px] font-bold hover:bg-slate-700 disabled:opacity-50 inline-flex items-center justify-center gap-2"><i data-lucide="download" class="w-4 h-4"></i>${b ? 'ดาวน์โหลดไฟล์สำรองใหม่' : 'ดาวน์โหลดไฟล์สำรอง'}</button>
          <div id="ab-prog" class="hidden text-[12px] text-sky-700"></div>
          ${s.files_missing ? `<div class="text-[11.5px] text-slate-400">มีไฟล์แนบ ${abNum(s.files_missing)} ไฟล์ที่ข้อมูลอ้างถึงแต่ไม่พบบน server (ไม่รวมในไฟล์สำรอง)</div>` : ''}
        </div>
        <div class="rounded-xl border ${can ? 'border-rose-200' : 'border-slate-200 opacity-60'} p-3 flex flex-col gap-2">
          <div class="font-bold text-slate-800">2. ยืนยันการลบ</div>
          <label class="flex items-start gap-2 text-[12.5px] text-slate-600"><input type="checkbox" id="ab-kept" class="mt-0.5" ${can ? '' : 'disabled'}> เก็บไฟล์สำรองไว้ที่อื่นแล้ว (ไม่ได้อยู่บน server นี้)</label>
          <input id="ab-code" class="input-clean" placeholder="พิมพ์รหัสหน่วยงาน “${escapeHtml(s.agency.code || '')}” เพื่อยืนยัน" autocomplete="off" ${can ? '' : 'disabled'}>
          <button type="button" id="ab-del" class="w-full sm:w-auto sm:self-start h-10 px-5 rounded-xl bg-rose-600 text-white text-[13px] font-bold hover:bg-rose-700 disabled:opacity-40 disabled:cursor-not-allowed" disabled>ลบหน่วยงานถาวร</button>
        </div></div></div>`;
    };
    const bind = () => {
      const pop = Swal.getHtmlContainer();
      const kept = pop.querySelector('#ab-kept'), code = pop.querySelector('#ab-code'), del = pop.querySelector('#ab-del');
      const chk = () => { del.disabled = busy || !(kept.checked && code.value.trim() === String(s.agency.code || '').trim()); };
      kept.addEventListener('change', chk); code.addEventListener('input', chk);
      pop.querySelector('#ab-dl').addEventListener('click', download);
      del.addEventListener('click', doDelete);
    };
    const redraw = () => { Swal.getHtmlContainer().innerHTML = view(); abIcons(); bind(); };
    async function download() {
      const pop = Swal.getHtmlContainer(), btn = pop.querySelector('#ab-dl'), pr = pop.querySelector('#ab-prog');
      busy = true; btn.disabled = true; pr.classList.remove('hidden'); pr.textContent = 'กำลังรวบรวมข้อมูลและไฟล์แนบ... (หน่วยงานที่มีไฟล์มากอาจใช้เวลาหลายนาที)';
      try {
        const res = await fetch(`${AB_URL}?action=export&ag=${encodeURIComponent(id)}`);
        if (!res.ok || !(res.headers.get('Content-Type') || '').includes('zip')) { let m = 'สร้างไฟล์สำรองไม่สำเร็จ'; try { m = (await res.json()).error || m; } catch (e) {} throw new Error(m); }
        const total = Number(res.headers.get('Content-Length') || 0), name = res.headers.get('X-Backup-Name') || 'easypro-backup.zip';
        const reader = res.body.getReader(), chunks = []; let got = 0;
        for (;;) { const { done, value } = await reader.read(); if (done) break; chunks.push(value); got += value.length; pr.textContent = `กำลังดาวน์โหลด ${abSize(got)}${total ? ' / ' + abSize(total) : ''}`; }
        const url = URL.createObjectURL(new Blob(chunks, { type: 'application/zip' }));
        const a = document.createElement('a'); a.href = url; a.download = name; document.body.appendChild(a); a.click(); a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 60000);
        await load(); busy = false; redraw();
        const pr2 = Swal.getHtmlContainer().querySelector('#ab-prog'); pr2.classList.remove('hidden'); pr2.className = 'text-[12px] text-emerald-700 font-semibold'; pr2.textContent = 'บันทึกไฟล์ ' + name + ' แล้ว — ย้ายไปเก็บไว้ที่อื่น (Google Drive / คอมพิวเตอร์) ก่อนลบ';
      } catch (e) { busy = false; btn.disabled = false; pr.textContent = e.message; pr.className = 'text-[12px] text-rose-600'; }
    }
    async function doDelete() {
      const pop = Swal.getHtmlContainer(), del = pop.querySelector('#ab-del');
      busy = true; del.disabled = true; del.textContent = 'กำลังลบ...';
      try {
        const r = await apiPost(AB_URL, { action: 'delete', ag: id, backup_id: s.backups[0].id, kept: '1', confirm_code: pop.querySelector('#ab-code').value.trim() });
        if (!r.success) { if (r.stale) { await load(); busy = false; redraw(); } throw new Error(r.error || 'ลบไม่สำเร็จ'); }
        Swal.fire({ icon: 'success', title: 'ลบหน่วยงานแล้ว', html: `ลบข้อมูล ${abNum(r.rows)} แถว · ไฟล์แนบ ${abNum(r.files)} ไฟล์${r.users_moved ? `<br>ย้ายผู้ใช้ ${abNum(r.users_moved)} คนไปหน่วยงานที่ดูแลอยู่` : ''}<br><span class="text-[12px] text-slate-500">กู้คืนได้จากไฟล์สำรองที่เมนู “กู้คืนหน่วยงาน”</span>`, confirmButtonColor: '#005e8e' });
        await fetchAgencies(); renderAgencyTable();
      } catch (e) {
        busy = false; del.textContent = 'ลบหน่วยงานถาวร'; del.disabled = false;
        Swal.showValidationMessage(e.message);
      }
    }
    Swal.fire({ html: '<div class="py-12 text-center text-slate-400 text-sm">กำลังตรวจสอบข้อมูล...</div>', width: '35rem', padding: 0, showConfirmButton: false, showCloseButton: true, customClass: { popup: 'rounded-2xl overflow-hidden', htmlContainer: '!m-0 !p-0' },
      allowOutsideClick: () => !busy,
      didOpen: async () => { try { await load(); redraw(); } catch (e) { Swal.getHtmlContainer().innerHTML = `<div class="py-6 text-rose-600 text-sm">${escapeHtml(e.message)}</div>`; } } });
  }

  // หัวหน้าต่าง (ลบ/กู้คืนหน่วยงาน): ไอคอน + ชื่อ + คำอธิบาย ชิดซ้าย
  const abHead = (icon, tone, title, sub) => `<div class="flex items-start gap-3 px-5 sm:px-6 pt-5 pb-4 pr-12 border-b border-slate-100">
      <span class="w-10 h-10 rounded-xl flex items-center justify-center flex-none ${tone}"><i data-lucide="${icon}" class="w-5 h-5"></i></span>
      <div class="min-w-0"><h3 class="text-[16px] font-bold text-slate-800 leading-snug">${title}</h3><p class="text-[12px] text-slate-500 mt-0.5 leading-relaxed">${sub}</p></div></div>`;
  const abIcons = () => { if (window.lucide) lucide.createIcons(); };

  /** กู้คืนหน่วยงานจากไฟล์สำรอง — 1 เลือกไฟล์ · 2 ตรวจสอบ · 3 กู้คืน (อัปโหลดทีละ 2 MB ไม่ติดขีดจำกัดของ server) */
  async function restoreAgency() {
    let busy = false, token = '', check = null;
    const q = sel => Swal.getHtmlContainer().querySelector(sel);
    const step = n => q('#ab-steps').querySelectorAll('[data-s]').forEach(e => {
      const s = +e.dataset.s;
      e.className = `flex items-center gap-1.5 ${s === n ? 'text-sky-700' : s < n ? 'text-emerald-600' : 'text-slate-400'}`;
      e.querySelector('b').className = `w-5 h-5 rounded-full text-[11px] flex items-center justify-center ${s === n ? 'bg-sky-600 text-white' : s < n ? 'bg-emerald-500 text-white' : 'bg-slate-100 text-slate-500'}`;
      e.querySelector('b').textContent = s < n ? '✓' : s;
    });
    const setBtn = (on, txt) => { const b = q('#ab-go'); b.disabled = !on; if (txt) b.textContent = txt; };
    const html = `<div class="text-left">
        ${abHead('archive-restore', 'bg-sky-50 text-sky-600', 'กู้คืนหน่วยงาน', 'นำข้อมูลและไฟล์แนบของหน่วยงานที่เคยลบกลับมา จากไฟล์สำรองที่ดาวน์โหลดไว้ตอนลบ')}
        <div class="px-5 sm:px-6 py-4 flex flex-col gap-3">
          <div id="ab-steps" class="flex items-center gap-2 text-[12px] font-semibold">
            <span data-s="1"><b></b>เลือกไฟล์</span><span class="flex-1 h-px bg-slate-200"></span>
            <span data-s="2"><b></b>ตรวจสอบ</span><span class="flex-1 h-px bg-slate-200"></span>
            <span data-s="3"><b></b>กู้คืน</span></div>
          <label id="ab-drop" class="flex flex-col items-center justify-center gap-1.5 text-center rounded-2xl border-2 border-dashed border-slate-200 bg-slate-50/60 px-4 py-7 cursor-pointer transition hover:border-sky-300 hover:bg-sky-50/50">
            <span class="w-11 h-11 rounded-full bg-white border border-slate-200 text-sky-600 flex items-center justify-center shadow-sm"><i data-lucide="upload-cloud" class="w-5 h-5"></i></span>
            <span class="text-[13.5px] font-bold text-slate-700 mt-1"><span class="hidden sm:inline">ลากไฟล์สำรอง (.zip) มาวางที่นี่ หรือ </span>เลือกไฟล์สำรอง</span>
            <span class="text-[11.5px] text-slate-400">ไฟล์ easypro-backup-….zip · ขนาดเท่าไรก็ได้</span>
            <input type="file" id="ab-file" accept=".zip,application/zip" class="hidden"></label>
          <div id="ab-card" class="hidden rounded-2xl border border-slate-200 p-3.5">
            <div class="flex items-center gap-3"><span class="w-9 h-9 rounded-xl bg-slate-100 text-slate-500 flex items-center justify-center flex-none"><i data-lucide="file-archive" class="w-4 h-4"></i></span>
              <div class="min-w-0 flex-1"><div id="ab-fn" class="text-[13px] font-semibold text-slate-700 truncate"></div><div id="ab-fs" class="text-[11.5px] text-slate-400"></div></div>
              <button type="button" id="ab-chg" class="flex-none text-[12px] font-bold text-sky-600 hover:underline">เปลี่ยนไฟล์</button></div>
            <div class="h-1.5 rounded-full bg-slate-100 overflow-hidden mt-3"><div id="ab-bar" class="h-full rounded-full bg-sky-500 transition-all" style="width:0"></div></div>
            <div id="ab-st" class="text-[12px] text-slate-500 mt-1.5"></div>
            <div id="ab-rs"></div></div>
          <ul class="text-[11.5px] text-slate-400 leading-relaxed list-disc pl-4">
            <li>ข้อมูลกลับมาด้วยรหัสเดิม (เลขใบแจ้งซ่อม แผน PM ผู้ใช้ รหัสผ่านเดิม)</li>
            <li>ใช้ได้เฉพาะไฟล์ที่ระบบนี้สร้าง และหน่วยงานนั้นต้องถูกลบไปแล้ว — <b class="font-semibold text-slate-500">กู้คืนก่อนเพิ่มหน่วยงานใหม่</b></li>
            <li>หลังกู้คืน ต่อสัญญา (วันสิ้นสุด) ก่อน ผู้ใช้จึงเข้าระบบได้</li></ul>
          <details id="ab-hist" class="hidden group rounded-xl border border-slate-100"><summary class="px-3 py-2 text-[12px] font-bold text-slate-600 cursor-pointer select-none flex items-center gap-1.5"><i data-lucide="history" class="w-3.5 h-3.5"></i>ประวัติลบ / กู้คืน <span id="ab-hn" class="text-slate-400 font-semibold"></span></summary>
            <div id="ab-hl" class="flex flex-col divide-y divide-slate-100 max-h-52 overflow-y-auto border-t border-slate-100"></div></details>
        </div>
        <div class="px-5 sm:px-6 py-3.5 border-t border-slate-100 bg-slate-50/70 grid grid-cols-2 sm:flex sm:justify-end gap-2">
          <button type="button" id="ab-x" class="h-10 px-5 rounded-xl border border-slate-200 bg-white text-slate-600 text-[13px] font-bold hover:bg-slate-50">ปิด</button>
          <button type="button" id="ab-go" class="h-10 px-5 rounded-xl bg-sky-700 text-white text-[13px] font-bold hover:bg-sky-800 disabled:opacity-40 disabled:cursor-not-allowed" disabled>กู้คืน</button></div></div>`;

    const loadHist = async () => {
      try {
        const r = await (await fetch(`${AB_URL}?action=history`)).json();
        if (!r.success || !r.items.length) return;
        q('#ab-hist').classList.remove('hidden'); q('#ab-hn').textContent = r.items.length + ' รายการ';
        q('#ab-hl').innerHTML = r.items.map(x => `<div class="px-3 py-2 text-[11.5px] flex items-start justify-between gap-2"><span class="min-w-0"><b class="text-slate-700">${escapeHtml(x.name || '')}</b> <span class="text-slate-400">${escapeHtml(x.code || '')}</span>
            <span class="block text-slate-400 truncate">${escapeHtml(x.file || '')}</span></span>
            <span class="shrink-0 text-right"><span class="inline-flex px-1.5 rounded-md text-[10.5px] font-bold ${x.kind === 'delete' ? 'bg-rose-50 text-rose-600' : 'bg-emerald-50 text-emerald-600'}">${x.kind === 'delete' ? 'ลบ' : 'กู้คืน'}</span> ${abDT(x.at)}<span class="block text-slate-400">${escapeHtml(x.by || '')}</span></span></div>`).join('');
      } catch (e) {}
    };
    const pick = async f => {
      if (!f || busy) return;
      if (!/\.zip$/i.test(f.name)) { Swal.showValidationMessage('เลือกไฟล์ .zip ที่ดาวน์โหลดไว้ตอนลบหน่วยงาน'); return; }
      Swal.resetValidationMessage(); check = null; setBtn(false, 'กู้คืน');
      q('#ab-drop').classList.add('hidden'); q('#ab-card').classList.remove('hidden');
      q('#ab-fn').textContent = f.name; q('#ab-fs').textContent = abSize(f.size); q('#ab-rs').innerHTML = '';
      const bar = q('#ab-bar'), st = q('#ab-st'); bar.className = 'h-full rounded-full bg-sky-500 transition-all';
      step(2); busy = true; q('#ab-chg').classList.add('invisible');
      try {
        const CH = 2 * 1024 * 1024; token = '';
        for (let off = 0; off < f.size; off += CH) {
          const pct = Math.round(off / f.size * 100);
          bar.style.width = pct + '%'; st.textContent = `กำลังอัปโหลด ${pct}% (${abSize(off)} / ${abSize(f.size)})`;
          const r = await (await fetch(`${AB_URL}?action=restore_chunk&token=${token}`, { method: 'POST', headers: { 'Content-Type': 'application/octet-stream' }, body: f.slice(off, off + CH) })).json();
          if (!r.success) throw new Error(r.error || 'อัปโหลดไม่สำเร็จ');
          token = r.token;
        }
        bar.style.width = '100%'; st.textContent = 'กำลังตรวจสอบไฟล์...';
        const c = await apiPost(AB_URL, { action: 'restore_check', token });
        if (!c.success) throw new Error(c.error);
        check = c;
        st.textContent = c.exists ? '' : 'ไฟล์ถูกต้อง พร้อมกู้คืน'; st.className = 'text-[12px] mt-1.5 ' + (c.exists ? 'text-amber-600' : 'text-emerald-600 font-semibold');
        bar.classList.replace('bg-sky-500', c.exists ? 'bg-amber-400' : 'bg-emerald-500');
        q('#ab-rs').innerHTML = `<div class="mt-3 rounded-xl ${c.exists ? 'bg-amber-50 border border-amber-200' : 'bg-slate-50'} p-3 grid grid-cols-2 gap-x-3 gap-y-2 text-[12px]">
            <div class="col-span-2"><div class="text-slate-400 text-[11px]">หน่วยงาน</div><div class="font-bold text-slate-800 text-[13.5px] leading-snug">${escapeHtml(c.agency.name || '')}</div><div class="text-slate-500">${escapeHtml(c.agency.code || '')}</div></div>
            <div><div class="text-slate-400 text-[11px]">สำรองเมื่อ</div><div class="font-semibold text-slate-700">${abDT(c.created_at)}</div><div class="text-slate-400 text-[11px]">โดย ${escapeHtml(c.created_by || '')}</div></div>
            <div><div class="text-slate-400 text-[11px]">ข้อมูลในไฟล์</div><div class="font-semibold text-slate-700">${abNum(c.rows)} แถว</div><div class="text-slate-400 text-[11px]">ไฟล์แนบ ${abNum(c.files)} ไฟล์</div></div>
            ${c.exists ? '<div class="col-span-2 text-amber-800 font-semibold">หน่วยงานนี้ยังอยู่ในระบบ — กู้คืนทับไม่ได้</div>' : ''}</div>`;
        setBtn(!c.exists);
      } catch (e) {
        bar.className = 'h-full rounded-full bg-rose-500'; bar.style.width = '100%';
        st.className = 'text-[12px] mt-1.5 text-rose-600'; st.textContent = e.message; step(1);
      }
      busy = false; q('#ab-chg').classList.remove('invisible');
    };
    const run = async () => {
      if (!check || busy) return;
      busy = true; step(3); setBtn(false, 'กำลังกู้คืน...'); q('#ab-chg').classList.add('invisible');
      q('#ab-st').className = 'text-[12px] mt-1.5 text-sky-700'; q('#ab-st').textContent = 'กำลังใส่ข้อมูลและไฟล์แนบกลับ อย่าปิดหน้านี้...';
      try {
        const r = await apiPost(AB_URL, { action: 'restore_run', token });
        if (!r.success) throw new Error(r.error || 'กู้คืนไม่สำเร็จ');
        Swal.getHtmlContainer().innerHTML = `<div class="text-left">${abHead(r.errors.length ? 'alert-triangle' : 'check-circle-2', r.errors.length ? 'bg-amber-50 text-amber-600' : 'bg-emerald-50 text-emerald-600', 'กู้คืนหน่วยงานแล้ว', escapeHtml(r.agency.name || ''))}
          <div class="px-5 sm:px-6 py-4 flex flex-col gap-3 text-[13px]">
            <div class="grid grid-cols-2 gap-2">
              <div class="rounded-xl bg-slate-50 p-3"><div class="text-[11px] text-slate-400">ข้อมูล</div><div class="text-[18px] font-bold text-slate-800">${abNum(r.inserted)}<span class="text-[12px] font-semibold text-slate-400"> / ${abNum(r.rows)} แถว</span></div></div>
              <div class="rounded-xl bg-slate-50 p-3"><div class="text-[11px] text-slate-400">ไฟล์แนบ</div><div class="text-[18px] font-bold text-slate-800">${abNum(r.files)}<span class="text-[12px] font-semibold text-slate-400"> ไฟล์</span></div></div></div>
            ${r.skipped ? `<div class="text-[12px] text-amber-700">ข้าม ${abNum(r.skipped)} แถว — มีอยู่แล้วในระบบ (เช่น ผู้ใช้ที่ยังดูแลหน่วยงานอื่น) หรือรหัสซ้ำกับข้อมูลปัจจุบัน</div>` : ''}
            ${r.errors.length ? `<div class="text-[11.5px] text-rose-600 bg-rose-50 rounded-xl p-3 break-words">${r.errors.map(escapeHtml).join('<br>')}</div>` : ''}
            <div class="rounded-xl bg-sky-50 text-sky-800 text-[12px] p-3 leading-relaxed"><b>ขั้นต่อไป:</b> แก้ไขหน่วยงาน → ต่อสัญญา (วันสิ้นสุด) แล้วผู้ใช้จะเข้าระบบด้วยรหัสผ่านเดิมได้</div></div>
          <div class="px-5 sm:px-6 py-3.5 border-t border-slate-100 bg-slate-50/70 flex justify-end"><button type="button" id="ab-done" class="h-10 px-6 rounded-xl bg-sky-700 text-white text-[13px] font-bold hover:bg-sky-800 w-full sm:w-auto">เสร็จสิ้น</button></div></div>`;
        abIcons(); busy = false;
        Swal.getHtmlContainer().querySelector('#ab-done').addEventListener('click', () => Swal.close());
        await fetchAgencies(); renderAgencyTable();
      } catch (e) {
        busy = false; step(2); setBtn(true, 'กู้คืน'); q('#ab-chg').classList.remove('invisible');
        q('#ab-st').className = 'text-[12px] mt-1.5 text-rose-600'; q('#ab-st').textContent = e.message;
      }
    };
    Swal.fire({ html, width: '34rem', padding: 0, showConfirmButton: false, showCloseButton: true, customClass: { popup: 'rounded-2xl overflow-hidden', htmlContainer: '!m-0 !p-0' },
      allowOutsideClick: () => !busy, allowEscapeKey: () => !busy,
      didOpen: () => {
        abIcons(); step(1); loadHist();
        const drop = q('#ab-drop'), inp = q('#ab-file');
        inp.addEventListener('change', e => pick(e.target.files[0]));
        ['dragenter', 'dragover'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('!border-sky-400', '!bg-sky-50'); }));
        ['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('!border-sky-400', '!bg-sky-50'); }));
        drop.addEventListener('drop', e => pick(e.dataTransfer.files[0]));
        q('#ab-chg').addEventListener('click', () => { inp.value = ''; inp.click(); });
        q('#ab-x').addEventListener('click', () => { if (!busy) Swal.close(); });
        q('#ab-go').addEventListener('click', run);
      } });
  }

  /** ==========================================
   * ประวัติสัญญา (tb_agency_contract) — ต่อสัญญากี่ครั้ง ช่วงไหนบ้าง
   *  วันเริ่ม/สิ้นสุดของหน่วยงาน = รอบล่าสุด (ระบบซิงก์ให้) · มีประวัติแล้ว ช่องวันที่ในฟอร์มจะแก้ไม่ได้
   * ========================================== */
  let contractRows = [];
  let contractAgId = '';

  const isoDate = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  const addDays = (iso, n) => { const d = new Date(iso + 'T00:00:00'); d.setDate(d.getDate() + n); return isoDate(d); };
  const addYearsMinus1 = (iso) => { const d = new Date(iso + 'T00:00:00'); d.setFullYear(d.getFullYear() + 1); d.setDate(d.getDate() - 1); return isoDate(d); };

  // rows = null => ซ่อน (ฟอร์มเพิ่มหน่วยงานใหม่)
  function showContracts(rows) {
    const panel = document.getElementById('contract-panel');
    const hint = document.getElementById('contract-date-hint');
    const sd = document.getElementById('agency-start-date');
    const ed = document.getElementById('agency-end-date');
    if (!panel) return;
    if (rows === null) {
      contractRows = []; contractAgId = '';
      panel.classList.add('hidden'); hint.classList.add('hidden');
      [sd, ed].forEach(el => { el.readOnly = false; el.classList.remove('bg-slate-50', 'text-slate-500'); });
      return;
    }
    contractRows = rows;
    panel.classList.remove('hidden');
    const has = rows.length > 0;
    hint.classList.toggle('hidden', !has);
    // มีประวัติแล้ว => วันที่ในฟอร์ม = รอบล่าสุด แก้ไม่ได้ (แก้ที่ประวัติสัญญา)
    [sd, ed].forEach(el => { el.readOnly = has; el.classList.toggle('bg-slate-50', has); el.classList.toggle('text-slate-500', has); });
    const latest = rows.reduce((b, r) => (!b || r.end_date > b.end_date || (r.end_date === b.end_date && r.start_date > b.start_date)) ? r : b, null);
    if (latest) { sd.value = latest.start_date; ed.value = latest.end_date; }
    document.getElementById('contract-count').textContent = has ? `${rows.length} รอบ · ต่อ ${rows.length - 1} ครั้ง` : 'ยังไม่มี';
    const today = isoDate(new Date());
    document.getElementById('contract-list').innerHTML = has ? rows.slice().reverse().map(r => {
      const st = r.end_date < today ? ['หมดแล้ว', 'bg-slate-100 text-slate-500 border-slate-200']
        : (r.start_date > today ? ['ยังไม่เริ่ม', 'bg-amber-50 text-amber-700 border-amber-200'] : ['ปัจจุบัน', 'bg-emerald-50 text-emerald-700 border-emerald-200']);
      const extra = [r.contract_no ? 'เลขที่ ' + r.contract_no : '', r.note || ''].filter(Boolean).join(' · ');
      return `<div class="flex items-start gap-2 rounded-md bg-white border border-slate-200 px-2 py-1.5">
          <span class="shrink-0 mt-0.5 w-12 text-[10px] font-bold text-slate-500">รอบที่ ${r.round}</span>
          <div class="min-w-0 flex-1">
            <div class="text-[11px] font-semibold text-slate-700">${escapeHtml(formatThaiDate(r.start_date))} – ${escapeHtml(formatThaiDate(r.end_date))}
              <span class="ml-1 inline-block whitespace-nowrap text-[9.5px] font-bold px-1.5 py-0.5 rounded border ${st[1]}">${st[0]}</span></div>
            ${extra ? `<div class="text-[10px] text-slate-500 truncate" title="${escapeHtml(extra)}">${escapeHtml(extra)}</div>` : ''}
          </div>
          <button type="button" onclick="contractForm('edit', ${r.ac_id})" class="shrink-0 p-1 rounded text-slate-400 hover:text-easy-primary hover:bg-sky-50" title="แก้ไขรอบนี้" aria-label="แก้ไขรอบที่ ${r.round}"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
          ${rows.length > 1 ? `<button type="button" onclick="contractDelete(${r.ac_id}, ${r.round})" class="shrink-0 p-1 rounded text-slate-400 hover:text-red-600 hover:bg-red-50" title="ลบรอบนี้" aria-label="ลบรอบที่ ${r.round}"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>` : ''}
        </div>`;
    }).join('') : '<div class="text-[10.5px] text-slate-400 px-1">ยังไม่มีประวัติสัญญา — กด <b>ต่อสัญญา</b> หรือ <b>เพิ่มรอบสัญญา</b></div>';
    refreshIcons();
  }

  async function loadContracts(agId) {
    contractAgId = String(agId);
    try {
      const r = await apiGet(`${AGENCY_API_URL}?action=contract_list&ag_id=${encodeURIComponent(agId)}`);
      if (!r.success) throw new Error(r.message || 'โหลดประวัติสัญญาไม่สำเร็จ');
      if (contractAgId === String(agId)) showContracts(r.data || []);
    } catch (e) {
      showToast(e.message, 'error');
    }
  }

  // หลังบันทึก/ลบรอบสัญญา: อัปเดตฟอร์ม + รายการหน่วยงาน (จำนวนครั้ง / วันที่)
  async function afterContractChange(r) {
    showContracts(r.data || []);
    try { await fetchAgencies(); renderAgencyTable(); } catch (e) { /* รายการโหลดใหม่ไม่สำเร็จ ไม่กระทบฟอร์ม */ }
  }

  // mode: renew = ต่อสัญญา (เริ่มต่อจากรอบล่าสุด 1 ปี) · add = เพิ่มรอบ (ย้อนหลัง) · edit = แก้รอบเดิม
  async function contractForm(mode, acId) {
    if (!contractAgId) return;
    const latest = contractRows.reduce((b, r) => (!b || r.end_date > b.end_date) ? r : b, null);
    let row = { start_date: '', end_date: '', contract_no: '', note: '' };
    if (mode === 'edit') row = Object.assign({}, contractRows.find(r => r.ac_id === acId) || row);
    if (mode === 'renew') {
      const start = latest ? addDays(latest.end_date, 1) : isoDate(new Date());
      row.start_date = start;
      row.end_date = addYearsMinus1(start);
    }
    const title = mode === 'edit' ? `แก้ไขสัญญารอบที่ ${row.round || ''}` : (mode === 'renew' ? `ต่อสัญญา (รอบที่ ${contractRows.length + 1})` : 'เพิ่มรอบสัญญา');
    const inp = 'w-full px-3 py-2 text-sm border border-slate-200 rounded-lg outline-none focus:border-sky-400';
    const res = await Swal.fire({
      title,
      html: `<div class="text-left space-y-2.5 text-sm">
          ${mode === 'renew' && latest ? `<p class="text-[12px] text-slate-500">รอบล่าสุดสิ้นสุด ${escapeHtml(formatThaiDate(latest.end_date))} — ระบบตั้งวันเริ่มเป็นวันถัดไป และระยะเวลา 1 ปี (แก้ได้)</p>` : ''}
          ${mode === 'add' ? `<p class="text-[12px] text-slate-500">ใช้บันทึกสัญญารอบเก่าย้อนหลัง — ช่วงวันที่ต้องไม่ทับรอบอื่น</p>` : ''}
          <div class="grid grid-cols-2 gap-2">
            <label class="block"><span class="block text-[11px] font-semibold text-slate-600 mb-1">วันเริ่มสัญญา *</span><input type="date" id="ct-start" class="${inp}" value="${escapeHtml(row.start_date)}"></label>
            <label class="block"><span class="block text-[11px] font-semibold text-slate-600 mb-1">วันสิ้นสุดสัญญา *</span><input type="date" id="ct-end" class="${inp}" value="${escapeHtml(row.end_date)}"></label>
          </div>
          <div class="flex flex-wrap gap-1.5" id="ct-dur">
            ${[['6 เดือน', 6], ['1 ปี', 12], ['2 ปี', 24], ['3 ปี', 36]].map(([l, m]) => `<button type="button" data-m="${m}" class="px-2 py-1 text-[11px] font-semibold rounded-md border border-slate-200 text-slate-600 hover:border-sky-300 hover:text-sky-700">${l}</button>`).join('')}
          </div>
          <label class="block"><span class="block text-[11px] font-semibold text-slate-600 mb-1">เลขที่สัญญา</span><input type="text" id="ct-no" maxlength="100" class="${inp}" value="${escapeHtml(row.contract_no || '')}" placeholder="ถ้ามี"></label>
          <label class="block"><span class="block text-[11px] font-semibold text-slate-600 mb-1">หมายเหตุ</span><input type="text" id="ct-note" maxlength="500" class="${inp}" value="${escapeHtml(row.note || '')}" placeholder="เช่น มูลค่าสัญญา / เงื่อนไขที่เปลี่ยน"></label>
        </div>`,
      showCancelButton: true,
      confirmButtonText: 'บันทึก',
      cancelButtonText: 'ยกเลิก',
      confirmButtonColor: '#005e8e',
      focusConfirm: false,
      didOpen: () => {
        // ปุ่มระยะเวลา (toggle): วันสิ้นสุด = วันเริ่ม + n เดือน − 1 วัน · ปุ่มที่ตรงกับช่วงวันที่ปัจจุบันจะไฮไลต์
        const dur = document.getElementById('ct-dur'), sEl = document.getElementById('ct-start'), eEl = document.getElementById('ct-end');
        const calc = m => { const d = new Date(sEl.value + 'T00:00:00'); d.setMonth(d.getMonth() + m); d.setDate(d.getDate() - 1); return isoDate(d); };
        const mark = () => dur.querySelectorAll('[data-m]').forEach(b => {
          const on = !!sEl.value && !!eEl.value && calc(Number(b.dataset.m)) === eEl.value;
          b.classList.toggle('ct-on', on);
          b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        dur.addEventListener('click', e => {
          const b = e.target.closest('[data-m]'); if (!b) return;
          if (!sEl.value) { Swal.showValidationMessage('กรุณาเลือกวันเริ่มสัญญาก่อน'); sEl.focus(); return; }
          Swal.resetValidationMessage();
          eEl.value = calc(Number(b.dataset.m)); mark();
        });
        // เปลี่ยนวันเริ่มขณะเลือกระยะเวลาไว้ => คงระยะเวลาเดิม
        sEl.addEventListener('change', () => { const on = dur.querySelector('.ct-on'); if (on && sEl.value) eEl.value = calc(Number(on.dataset.m)); mark(); });
        eEl.addEventListener('change', mark);
        mark();
      },
      preConfirm: async () => {
        const v = id => document.getElementById(id).value.trim();
        if (!v('ct-start') || !v('ct-end')) { Swal.showValidationMessage('กรุณาระบุวันเริ่มและวันสิ้นสุดสัญญา'); return false; }
        if (v('ct-start') > v('ct-end')) { Swal.showValidationMessage('วันเริ่มต้องไม่มากกว่าวันสิ้นสุด'); return false; }
        try {
          const r = await apiPost(AGENCY_API_URL, { action: 'contract_save', ag_id: contractAgId, ac_id: mode === 'edit' ? acId : '', start_date: v('ct-start'), end_date: v('ct-end'), contract_no: v('ct-no'), note: v('ct-note') });
          if (!r.success) throw new Error(r.message || 'บันทึกไม่สำเร็จ');
          return r;
        } catch (e) { Swal.showValidationMessage(e.message); return false; }
      }
    });
    if (!res.isConfirmed || !res.value) return;
    await afterContractChange(res.value);
    showToast(mode === 'renew' ? 'ต่อสัญญาแล้ว' : 'บันทึกรอบสัญญาแล้ว');
  }

  async function contractDelete(acId, round) {
    const c = await Swal.fire({ title: `ลบสัญญารอบที่ ${round}?`, text: 'วันเริ่ม/สิ้นสุดของหน่วยงานจะเป็นรอบล่าสุดที่เหลืออยู่', icon: 'warning', showCancelButton: true, confirmButtonText: 'ลบ', cancelButtonText: 'ยกเลิก', confirmButtonColor: '#ef4444' });
    if (!c.isConfirmed) return;
    try {
      const r = await apiPost(AGENCY_API_URL, { action: 'contract_delete', ag_id: contractAgId, ac_id: acId });
      if (!r.success) throw new Error(r.message || 'ลบไม่สำเร็จ');
      await afterContractChange(r);
      showToast('ลบรอบสัญญาแล้ว');
    } catch (e) { Swal.fire({ icon: 'error', title: 'ลบไม่สำเร็จ', text: e.message, confirmButtonColor: '#005e8e' }); }
  }

  function resetForm() {
    document.getElementById('agencyForm').reset();
    document.getElementById('edit-id').value = '';
    showContracts(null);
	 renderPermissions([]); // ⭐ clear permission
    document.getElementById('form-title').innerHTML =
      `<i data-lucide="plus-square" class="w-4 h-4 text-easy-primary"></i> <span>เพิ่มหน่วยงานใหม่</span>`;

    document.getElementById('admin-inputs-container').innerHTML = '';
    addAdminRow('');

    tempLoc = { lat: '', lng: '', address: '' };
    if (mapMarker && map) { map.removeLayer(mapMarker); mapMarker = null; }
    refreshIcons();
  }

  /** ==========================================
   * 7) Users UI + CRUD
   * ========================================== */
  function getRoleBadgeClass(role) {
    switch (role) {
      case 'super_admin': return 'bg-purple-50 text-purple-700 border-purple-200';
      case 'technician_lead': return 'bg-amber-50 text-amber-700 border-amber-200';
      case 'technician': return 'bg-sky-50 text-sky-700 border-sky-200';
      case 'employer': return 'bg-emerald-50 text-emerald-700 border-emerald-200';
      default: return 'bg-slate-50 text-slate-600 border-slate-200';
    }
  }

  function renderUserTable() {
  const tbody = document.getElementById('user-table-body');
  const searchTerm = (document.getElementById('user-search')?.value || '').toLowerCase();

  const filtered = allUsers.filter(u =>
    (u.username || '').toLowerCase().includes(searchTerm) ||
    (u.fname || '').toLowerCase().includes(searchTerm) ||
    (u.lname || '').toLowerCase().includes(searchTerm) ||
    (u.email || '').toLowerCase().includes(searchTerm)
  );

  tbody.innerHTML = filtered.map(user => {
    const agenciesHtml = (user.agency_names && user.agency_names.length)
      ? user.agency_names.map(name => `
          <span class="inline-flex px-2 py-0.5 rounded text-[10px] font-medium border bg-blue-50 text-blue-700 border-blue-200">
            ${escapeHtml(name)}
          </span>
        `).join('')
      : '<span class="text-[10px] text-slate-400">-</span>';

    return `
      <tr class="hover:bg-slate-50 transition-colors">
        <td class="rt-top px-5 py-3">
          <div class="flex items-center gap-3">
            <div class="w-8 h-8 rounded-full bg-slate-200 flex items-center justify-center text-slate-600 font-bold text-[10px] shrink-0 border border-slate-300">${escapeHtml(user.avatar)}</div>
            <div>
              <div class="font-bold text-slate-800 leading-tight">${escapeHtml(user.fname)} ${escapeHtml(user.lname)}</div>
              <div class="text-[10px] text-slate-400">ID: ${user.id}</div>
            </div>
          </div>
        </td>
        <td class="rt-full px-5 py-3 font-mono text-slate-500 text-[11px]" data-l="Username">${escapeHtml(user.username)}</td>
        <td class="rt-full px-5 py-3 text-slate-500 text-xs break-all" data-l="Email">${escapeHtml(user.email || '-')}</td>
        <td class="rt-full px-5 py-3" data-l="Role">
          <span class="inline-flex px-2 py-0.5 rounded text-[10px] font-bold border ${getRoleBadgeClass(user.role)}">${escapeHtml(({ super_admin: 'Super Admin (Dev)', admin: 'Admin', technician_lead: 'หัวหน้าช่าง', technician: 'ช่าง', employer: 'ผู้ใช้งานทั่วไป' })[user.role] || user.role || '-')}</span>
        </td>
        <td class="rt-full px-5 py-3" data-l="หน่วยงาน">
          <div class="flex flex-wrap gap-1.5 max-w-[220px]">
            ${agenciesHtml}
          </div>
        </td>
        <td class="rt-full px-5 py-3" data-l="Status">
          <div class="flex items-center gap-1.5">
            <span class="w-1.5 h-1.5 rounded-full ${user.status_login == 1 ? 'bg-emerald-500' : 'bg-slate-300'}"></span>
            <span class="text-[10px] ${user.status_login == 1 ? 'text-emerald-600' : 'text-slate-500'} font-medium">${escapeHtml(user.status)}</span>
          </div>
        </td>
        <td class="rt-act rt-r1 px-5 py-3 text-center">
          <div class="flex items-center justify-center gap-1.5">
            <button onclick="editUser(${user.id})" class="p-1.5 text-slate-400 hover:text-slate-800 hover:bg-slate-100 rounded transition-colors" title="Edit"><i data-lucide="edit-2" class="w-3.5 h-3.5"></i></button>
            <button onclick="deleteUser(${user.id})" class="p-1.5 text-slate-400 hover:text-red-500 hover:bg-red-50 rounded transition-colors" title="Delete"><i data-lucide="trash" class="w-3.5 h-3.5"></i></button>
          </div>
        </td>
      </tr>
    `;
  }).join('');

  document.getElementById('stat-users').innerText = filtered.length;
  refreshIcons();
}

  async function handleUserSubmit(e) {
    e.preventDefault();

    const editId   = document.getElementById('edit-user-id').value;
    const username = document.getElementById('user-username').value.trim();
    const pass     = document.getElementById('user-password').value;
    const fname    = document.getElementById('user-fname').value.trim(); // -> user_name
    const lname    = document.getElementById('user-lname').value.trim(); // -> user_fname
    const email    = (document.getElementById('user-email')?.value || '').trim();
    const role     = document.getElementById('user-role').value;         // -> user_level
    const status   = document.getElementById('user-status').value;       // -> user_status_login
	const userDepartment = document.getElementById('user-department').value;
	
	if (role !== 'super_admin' && !userDepartment) {
	  showToast('กรุณาเลือกประเภทผู้ใช้', 'error');
	  return;
	}

    if (!username || !fname) { showToast('กรุณากรอก Username และ ชื่อจริง', 'error'); return; }

    try {
      if (editId) {
        const json = await apiPost(USER_API_URL, {
          action: 'update',
          id: editId,
          user_id: username,
          user_password: pass, // ว่างได้
          user_name: fname,
          user_fname: lname,
          user_email: email,
          user_level: role,
		  user_department: role !== 'super_admin' ? userDepartment : '',
          user_status_login: status
        });
        if (!json.success) throw new Error(json.message || 'update failed');
        showToast('อัปเดตข้อมูลผู้ใช้สำเร็จ');
      } else {
        if (!pass) { showToast('กรุณากรอก Password', 'error'); return; }
        const json = await apiPost(USER_API_URL, {
          action: 'create',
          user_id: username,
          user_password: pass,
          user_name: fname,
          user_fname: lname,
          user_email: email,
          user_level: role,
		  user_department: role !== 'super_admin' ? userDepartment : '',
          user_status_login: status
        });
        if (!json.success) throw new Error(json.message || 'create failed');
        showToast('เพิ่มผู้ใช้งานใหม่เรียบร้อย');
      }

      await fetchUsers();
      await fetchSuperAdmins(); // เผื่อ user ใหม่เป็น super_admin จะไปโผล่ในผู้ดูแลหน่วยงาน
      renderUserTable();
      resetUserForm();
      subTab('users', 'list');
    } catch (err) {
      Swal.fire({ icon: 'error', title: 'บันทึกไม่สำเร็จ', text: err.message || 'เกิดข้อผิดพลาด', confirmButtonColor: '#005e8e' });
    }
  }

  function editUser(id) {
  const u = allUsers.find(item => item.id == id);
  if(!u) return;

  document.getElementById('edit-user-id').value = u.id;
  document.getElementById('user-username').value = u.username;
  document.getElementById('user-fname').value = u.fname;
  document.getElementById('user-lname').value = u.lname;
  document.getElementById('user-email').value = u.email || '';
  document.getElementById('user-role').value = u.role || 'super_admin';
  toggleUserDepartment();
  document.getElementById('user-department').value = u.department || '';
  document.getElementById('user-status').value = (u.status_login == 1 ? '1' : '0');

  document.getElementById('user-form-title').innerHTML =
    `<i data-lucide="edit-3" class="w-4 h-4 text-orange-500"></i> <span>แก้ไขผู้ใช้งาน</span>`;

  const passInput = document.getElementById('user-password');
  passInput.value = '';
  passInput.removeAttribute('required');
  passInput.placeholder = 'ปล่อยว่างหากไม่เปลี่ยนรหัส';

  refreshIcons();
  subTab('users', 'form', 'แก้ไขผู้ใช้');
}

 function resetUserForm() {
	  document.getElementById('userForm').reset();
	  document.getElementById('edit-user-id').value = '';
	  document.getElementById('user-form-title').innerHTML =
		`<i data-lucide="user-plus" class="w-4 h-4 text-slate-800"></i> <span>เพิ่มผู้ใช้งานใหม่</span>`;
	
	  const passInput = document.getElementById('user-password');
	  passInput.setAttribute('required', 'required');
	  passInput.placeholder = '';
	  passInput.type = 'password';
	
	  const passIcon = document.getElementById('user-password-icon');
	  if(passIcon) passIcon.setAttribute('data-lucide', 'eye');
	
	  document.getElementById('user-department').value = '';
	  toggleUserDepartment();
	
	  refreshIcons();
	}

  function deleteUser(id) {
    Swal.fire({
      title: 'ยืนยันการลบ?',
      text: "คุณต้องการลบข้อมูลผู้ใช้งานนี้ใช่หรือไม่?",
      icon: 'warning',
      showCancelButton: true,
      confirmButtonColor: '#ef4444',
      cancelButtonColor: '#94a3b8',
      confirmButtonText: 'ใช่, ลบเลย!',
      cancelButtonText: 'ยกเลิก'
    }).then(async (result) => {
      if (!result.isConfirmed) return;
      try {
        const json = await apiPost(USER_API_URL, { action: 'delete', id: id });
        if (!json.success) throw new Error(json.message || 'delete failed');

        showToast('ลบข้อมูลเรียบร้อย', 'success');
        await fetchUsers();
        await fetchSuperAdmins();
        renderUserTable();
      } catch (err) {
        console.error(err);
        Swal.fire({ icon: 'error', title: 'ลบไม่สำเร็จ', text: err.message || 'เกิดข้อผิดพลาด', confirmButtonColor: '#005e8e' });
      }
    });
  }

  function togglePasswordVisibility(inputId) {
    const input = document.getElementById(inputId);
    const icon = document.getElementById(inputId + '-icon');
    if (!input || !icon) return;

    if (input.type === 'password') {
      input.type = 'text';
      icon.setAttribute('data-lucide', 'eye-off');
    } else {
      input.type = 'password';
      icon.setAttribute('data-lucide', 'eye');
    }
    refreshIcons();
  }
</script>

<?php if ($amIsSuper) { ?>
<script>
/** ==========================================
 * Monitor ความเคลื่อนไหวของหน่วยงาน (Super Admin) — handle_agency_monitor.php
 *  รายการแถวกะทัดรัด: สถานะ · แนวโน้ม · ยอดรวม · ตัวเลขหลัก (กดเพื่อดูข้อมูลจริง)
 * ========================================== */
(function () {
  const $ = id => document.getElementById(id);
  const esc = v => String(v == null ? '' : v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const nf = n => Number(n || 0).toLocaleString('th-TH');
  const ico = (name, cls) => `<i data-lucide="${name}" class="${cls || 'w-3.5 h-3.5'}"></i>`;
  const thDT = s => { if (!s) return '-'; const d = new Date(String(s).replace(' ', 'T')); return isNaN(d) ? s : d.toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: '2-digit' }) + ' ' + d.toLocaleTimeString('th-TH', { hour: '2-digit', minute: '2-digit' }); };
  const thD = s => { if (!s) return '-'; const d = new Date(String(s).slice(0, 10) + 'T00:00:00'); return isNaN(d) ? s : d.toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: '2-digit' }); };
  function ago(s) {
    if (!s) return 'ไม่มีข้อมูล';
    const ms = Date.now() - new Date(String(s).replace(' ', 'T')).getTime();
    if (isNaN(ms)) return s;
    const m = Math.max(0, Math.floor(ms / 60000));
    if (m < 60) return m <= 1 ? 'เมื่อสักครู่' : m + ' นาทีก่อน';
    const h = Math.floor(m / 60); if (h < 24) return h + ' ชม.ก่อน';
    const d = Math.floor(h / 24); if (d < 60) return d + ' วันก่อน';
    return Math.floor(d / 30) + ' เดือนก่อน';
  }
  const STATE = { active: ['ใช้งานปกติ', '#22c55e'], quiet: ['เงียบ', '#f59e0b'], idle: ['ไม่เคลื่อนไหว', '#ef4444'], never: ['ไม่มีข้อมูล', '#cbd5e1'] };
  // ตัวเลขหลักที่กดดูข้อมูลได้: key, ไอคอน, ป้าย, ค่า
  const METRICS = [
    ['login', 'log-in', 'เข้าใช้งาน', a => a.login.n],
    ['repair', 'wrench', 'แจ้งซ่อม', a => a.repair.new],
    ['pm', 'clipboard-check', 'PM', a => a.pm.done],
    ['meter', 'gauge', 'มิเตอร์', a => a.meter.n],
    ['stock', 'package', 'สต็อก', a => a.stock.n],
    ['machine', 'cpu', 'เครื่องจักร', a => a.machine.added + a.machine.updated],
    ['data', 'settings', 'ตั้งค่า', a => a.setting.n]
  ];
  let DATA = [], days = 30, filter = '', sortKey = 'last', loaded = false, loading = false;
  // ช่วงเวลา: 7/30/90 วันล่าสุด หรือกำหนดเอง (range = { from, to } — ดูข้อมูลย้อนหลัง)
  let range = null;
  const qp = () => range ? `from=${range.from}&to=${range.to}` : `days=${days}`;
  const periodTxt = () => range ? `${thD(range.from)} – ${thD(range.to)}` : `${days} วันล่าสุด`;
  const periodTag = () => range ? `${range.from}_${range.to}` : `${days}d`;
  const total = a => a.spark.reduce((x, y) => x + y, 0);

  function spark(vals, color) {
    const w = 120, h = 28, n = vals.length, max = Math.max(1, ...vals);
    if (!vals.some(v => v)) return `<svg width="${w}" height="${h}"><line x1="0" y1="${h - 2}" x2="${w}" y2="${h - 2}" stroke="#e2e8f0" stroke-width="1.5" stroke-dasharray="3 4"/></svg>`;
    const pts = vals.map((v, i) => [(n === 1 ? w / 2 : i * w / (n - 1)), h - 2 - (v / max) * (h - 6)]);
    const line = pts.map((p, i) => (i ? 'L' : 'M') + p[0].toFixed(1) + ' ' + p[1].toFixed(1)).join(' ');
    return `<svg width="${w}" height="${h}" class="overflow-visible"><path d="${line} L${w} ${h} L0 ${h} Z" fill="${color}" fill-opacity=".1"/><path d="${line}" fill="none" stroke="${color}" stroke-width="1.6" stroke-linejoin="round"/></svg>`;
  }

  // สัญญา: เหลือกี่วัน (รอบล่าสุดในประวัติสัญญา หรือวันสิ้นสุดของหน่วยงาน) · ใกล้หมด = ≤ 30 วัน · เพิ่งหมด = หมดภายใน 30 วันที่ผ่านมา
  const CTR_WARN = 30;
  function daysLeft(a) {
    if (a.contract && a.contract.days_left != null) return a.contract.days_left;
    if (!a.end || a.end === '0000-00-00') return null;
    const t = new Date(); t.setHours(0, 0, 0, 0);
    return Math.round((new Date(a.end + 'T00:00:00') - t) / 86400000);
  }
  const isExpiring = a => a.enabled && !a.expired && (d => d != null && d >= 0 && d <= CTR_WARN)(daysLeft(a));
  const isRecentExpired = a => a.expired && (d => d != null && d < 0 && d >= -CTR_WARN)(daysLeft(a));

  // แถบเตือนสัญญาเหนือรายการ — กดเพื่อกรองเฉพาะหน่วยงานนั้น
  function renderAlert() {
    const soon = DATA.filter(isExpiring).sort((x, y) => daysLeft(x) - daysLeft(y));
    const gone = DATA.filter(isRecentExpired).sort((x, y) => daysLeft(y) - daysLeft(x));
    const box = $('am-alert');
    if (!soon.length && !gone.length) { box.className = 'hidden'; box.innerHTML = ''; return; }
    const names = (list, fn) => list.slice(0, 4).map(a => `<b>${esc(a.name)}</b> <span class="opacity-80">(${fn(a)})</span>`).join(', ') + (list.length > 4 ? ` และอีก ${list.length - 4} หน่วยงาน` : '');
    const line = (cls, icon, title, list, fn, f) => `<div class="flex items-start gap-2.5 px-4 py-2.5 ${cls}">${ico(icon, 'w-4 h-4 mt-0.5 flex-none')}
      <div class="min-w-0 flex-1 text-[12.5px] leading-relaxed"><span class="font-bold">${title} ${list.length} หน่วยงาน</span> — ${names(list, fn)}</div>
      <button type="button" data-filter="${f}" class="flex-none h-7 px-2.5 rounded-lg bg-white/70 border border-current/20 text-[12px] font-bold hover:bg-white">${filter === f ? 'แสดงอยู่' : 'ดูรายการ'}</button></div>`;
    box.className = 'border-b border-slate-100';
    box.innerHTML = (soon.length ? line('bg-amber-50 text-amber-800', 'calendar-clock', 'สัญญาใกล้หมดภายใน ' + CTR_WARN + ' วัน', soon, a => { const d = daysLeft(a); return d === 0 ? 'หมดวันนี้' : 'เหลือ ' + d + ' วัน'; }, 'expiring') : '')
      + (gone.length ? line('bg-rose-50 text-rose-800', 'calendar-x', 'เพิ่งหมดสัญญา (' + CTR_WARN + ' วันที่ผ่านมา) ผู้ใช้เข้าระบบไม่ได้แล้ว', gone, a => 'หมด ' + thD(a.end), 'expired') : '');
  }

  function renderFilters() {
    const c = { '': DATA.length, active: 0, quiet: 0, idle: 0, expired: 0 };
    c.expiring = 0;
    DATA.forEach(a => { c[a.state === 'never' ? 'idle' : a.state]++; if (a.expired) c.expired++; if (isExpiring(a)) c.expiring++; });
    const f = (k, label, color) => `<button type="button" class="am-filter ${filter === k ? 'on' : ''}" data-filter="${k}">${color ? `<span class="am-dot" style="background:${color}"></span>` : ''}${label} <b>${c[k]}</b></button>`;
    $('am-filters').innerHTML = f('', 'ทั้งหมด') + f('active', 'ใช้งานปกติ', '#10b981') + f('quiet', 'เงียบ', '#f59e0b') + f('idle', 'ไม่เคลื่อนไหว', '#ef4444') + (c.expiring ? f('expiring', 'สัญญาใกล้หมด', '#d97706') : '') + (c.expired ? f('expired', 'สัญญาหมด', '#64748b') : '');
  }

  // ตัวเลข 1 ช่อง (กดเพื่อดูข้อมูลจริง) — 0 = สีจาง ไม่ต้องกด
  function cell(a, key, val, sub, subRed) {
    const lbl = (METRICS.find(m => m[0] === key) || [])[2] || '';
    if (!val && !subRed) return `<div class="am-n zero" title="${lbl}: 0"><span class="lbl hidden text-[10px] text-slate-400">${lbl}</span><b>0</b></div>`;
    return `<div class="am-n link" data-ag="${a.ag_id}" data-tab="${key}" title="ดู${lbl}"><span class="lbl hidden text-[10px] text-slate-400">${lbl}</span><b>${nf(val)}</b>${sub ? `<span class="x ${subRed ? 'red' : ''}">${sub}</span>` : ''}</div>`;
  }

  // ข้อความสัญญาใต้ชื่อหน่วยงาน: ต่อสัญญากี่ครั้ง · สัญญาถึงวันไหน · เตือนใกล้หมด (≤ 60 วัน และไม่มีรอบถัดไป)
  function ctrMeta(a) {
    if (a.expired) return ` · <span style="color:#64748b;font-weight:600">สัญญาหมด ${esc(thD(a.end))}</span>`;
    const c = a.contract;
    if (!c) return a.end ? ` · สัญญาถึง ${esc(thD(a.end))}` : '';
    let s = c.rounds > 1 ? ` · <span style="color:#0369a1;font-weight:600">ต่อสัญญา ${c.rounds - 1} ครั้ง</span>` : '';
    if (c.cur_end && c.upcoming > 0) s += ` · รอบนี้ถึง ${esc(thD(c.cur_end))} (ต่อแล้วถึง ${esc(thD(c.last_end))})`;
    else if (c.last_end) s += ` · สัญญาถึง ${esc(thD(c.last_end))}`;
    if (c.days_left !== null && c.days_left >= 0 && c.days_left <= 60) s += ` · <span style="color:#d97706;font-weight:600">เหลือ ${c.days_left} วัน</span>`;
    return s;
  }

  function row(a) {
    const st = STATE[a.state];
    const idleDays = a.last ? (Date.now() - new Date(String(a.last).replace(' ', 'T'))) / 86400000 : 999;
    return `<div class="am-grid am-r" data-ag="${a.ag_id}" data-tab="overview">
      <div class="min-w-0">
        <div class="am-name" title="${esc(a.name)}">${esc(a.name)}</div>
        <div class="am-meta" onmouseenter="this.title = this.textContent">${esc(a.code || '-')} · ผู้ใช้ ${nf(a.users)} คน${ctrMeta(a)}${a.enabled ? '' : ' · ปิดใช้งาน'}</div>
      </div>
      <div><span class="am-state"><span class="am-dot" style="background:${st[1]}"></span>${st[0]}</span></div>
      <div class="am-col-ago"><div class="am-ago ${idleDays > 14 ? 'old' : ''}" title="${esc(thDT(a.last))}">${esc(ago(a.last))}</div></div>
      <div class="am-col-spark">${spark(a.spark, '#38bdf8')}</div>
      <div class="am-col-metrics">
        ${cell(a, 'login', a.login.n, a.login.n ? nf(a.login.users) + '/' + nf(a.users) + ' คน' : '')}
        ${cell(a, 'repair', a.repair.new, a.repair.backlog ? 'ค้าง ' + nf(a.repair.backlog) : '')}
        ${cell(a, 'pm', a.pm.done, a.pm.overdue ? 'เลย ' + nf(a.pm.overdue) : '', !!a.pm.overdue)}
        ${cell(a, 'meter', a.meter.n)}
        ${cell(a, 'stock', a.stock.n)}
        ${cell(a, 'machine', a.machine.added + a.machine.updated, a.machine.added ? 'ใหม่ ' + nf(a.machine.added) : '')}
        ${cell(a, 'data', a.setting.n)}
      </div>
      <div class="am-col-arrow text-slate-300">${ico('chevron-right', 'w-4 h-4')}</div>
    </div>`;
  }

  function headHtml() {
    const h = (key, label, num, cls) => `<div class="h ${num ? 'num' : ''} ${sortKey === key ? 'on' : ''} ${cls || ''}" data-sort="${key}">${label}${sortKey === key ? '<span class="ar">▼</span>' : ''}</div>`;
    return `<div class="am-grid am-head">${h('name', 'หน่วยงาน')}${h('state', 'สถานะ')}${h('last', 'ล่าสุด')}<div class="h am-col-spark" style="cursor:default">แนวโน้ม ${range ? 'ช่วงที่เลือก' : days + ' วัน'}</div>
      ${h('login', 'เข้าใช้งาน', 1)}${h('repair', 'แจ้งซ่อม', 1)}${h('pm', 'PM', 1)}${h('meter', 'มิเตอร์', 1)}${h('stock', 'สต็อก', 1)}${h('machine', 'เครื่องจักร', 1)}${h('data', 'ตั้งค่า', 1)}<div></div></div>`;
  }

  function currentRows() {
    const q = $('am-q').value.trim().toLowerCase();
    const rows = DATA.filter(a => (!filter || (filter === 'expired' ? a.expired : filter === 'expiring' ? isExpiring(a) : filter === 'idle' ? (a.state === 'idle' || a.state === 'never') : a.state === filter))
      && (!q || (a.name || '').toLowerCase().includes(q) || (a.code || '').toLowerCase().includes(q)));
    const num = f => (x, y) => f(y) - f(x);
    const ORD = { active: 0, quiet: 1, idle: 2, never: 3 };
    const by = {
      last: (x, y) => (y.last || '').localeCompare(x.last || ''), total: num(total),
      idle: (x, y) => (x.last || '').localeCompare(y.last || ''), name: (x, y) => (x.name || '').localeCompare(y.name || '', 'th'),
      state: (x, y) => ORD[x.state] - ORD[y.state], login: num(a => a.login.n), repair: num(a => a.repair.new), pm: num(a => a.pm.done),
      meter: num(a => a.meter.n), stock: num(a => a.stock.n), machine: num(a => a.machine.added + a.machine.updated), data: num(a => a.setting.n)
    }[sortKey] || ((x, y) => (y.last || '').localeCompare(x.last || ''));
    rows.sort((x, y) => by(x, y) || (x.name || '').localeCompare(y.name || '', 'th'));
    return rows;
  }

  function render() {
    renderFilters();
    renderAlert();
    const rows = currentRows();
    $('am-list').innerHTML = (rows.length ? headHtml() + rows.map(row).join('')
      : `<div class="py-16 text-center text-slate-400 text-sm">ไม่พบหน่วยงานตามเงื่อนไข</div>`);
    if (window.lucide) lucide.createIcons();
  }

  async function load() {
    if (loading) return;
    loading = true;
    $('am-list').innerHTML = Array.from({ length: 6 }, () => '<div class="am-r flex items-center gap-4 !cursor-default animate-pulse"><div class="h-4 bg-slate-100 rounded w-56"></div><div class="h-4 bg-slate-100 rounded w-20"></div><div class="h-4 bg-slate-100 rounded flex-1"></div></div>').join('');
    try {
      const r = await (await fetch('handle_agency_monitor.php?action=summary&' + qp())).json();
      if (!r.success) throw new Error(r.error || 'โหลดไม่สำเร็จ');
      DATA = r.agencies; loaded = true;
      $('am-updated').textContent = 'ความเคลื่อนไหว ' + periodTxt() + ' ของทุกหน่วยงาน · อัปเดต ' + new Date().toLocaleTimeString('th-TH', { hour: '2-digit', minute: '2-digit' }) + ' น.';
      render();
    } catch (e) {
      $('am-list').innerHTML = `<div class="py-16 text-center text-red-500 text-sm">${esc(e.message)}</div>`;
    } finally { loading = false; }
  }
  window.amOpen = () => { if (!loaded) load(); };

  // ---------- รายละเอียดหน่วยงาน (แท็บ: ภาพรวม + ข้อมูลจริงแต่ละประเภท) ----------
  const SERIES = [
    ['login', 'เข้าใช้งาน', '#94a3b8'], ['repair_new', 'แจ้งซ่อมใหม่', '#f59e0b'], ['repair_closed', 'ปิดงานซ่อม', '#10b981'], ['pm_done', 'PM ทำแล้ว', '#0ea5e9'],
    ['meter', 'จดมิเตอร์', '#8b5cf6'], ['stock', 'สต็อก', '#ec4899'], ['machine', 'เครื่องจักร', '#14b8a6'], ['setting', 'ตั้งค่า', '#cbd5e1']
  ];
  const FEED_ICON = { login: 'log-in', repair: 'wrench', repair_done: 'check-circle-2', pm: 'clipboard-check', meter: 'gauge', stock: 'package', machine: 'cpu', setting: 'settings' };
  const ST_LABEL = {
    pending: ['รอดำเนินการ', '#fffbeb', '#b45309'], inprogress: ['กำลังดำเนินการ', '#f0f9ff', '#0369a1'], completed: ['เสร็จสิ้น', '#ecfdf5', '#047857'],
    feedback: ['ประเมินแล้ว', '#f5f3ff', '#6d28d9'], cancel: ['ยกเลิก', '#fef2f2', '#b91c1c'], cencel: ['ยกเลิก', '#fef2f2', '#b91c1c'],
    done: ['ทำแล้ว', '#ecfdf5', '#047857'], evaluated: ['ประเมินแล้ว', '#f5f3ff', '#6d28d9'],
    IN: ['รับเข้า', '#ecfdf5', '#047857'], OUT: ['เบิกจ่าย', '#fffbeb', '#b45309'], ADJUST: ['ปรับยอด', '#f1f5f9', '#475569'],
    add: ['เพิ่ม', '#ecfdf5', '#047857'], edit: ['แก้ไข', '#f0f9ff', '#0369a1'],
    QR: ['QR', '#eef2ff', '#4338ca'], 'รหัสผ่าน': ['รหัสผ่าน', '#f1f5f9', '#475569']
  };
  const stBadge = s => { const x = ST_LABEL[s]; return x ? `<span class="am-st" style="background:${x[1]};color:${x[2]}">${x[0]}</span>` : ''; };
  let detailChart = null, cur = null, listCache = {};

  function tabCounts(a) {
    return { login: a.login.n, repair: a.repair.new, pm: a.pm.done, meter: a.meter.n, stock: a.stock.n, machine: a.machine.added + a.machine.updated, data: a.setting.n };
  }

  // ประวัติเข้าสู่ระบบของผู้ใช้ (ช่วงที่เลือก) จัดกลุ่มตามวัน
  // ป้ายวัน: วันนี้ / เมื่อวาน / "พ. 21 ต.ค. 69"
  function dayLabel(ymdStr) {
    const d = new Date(ymdStr + 'T00:00:00'), t = new Date(); t.setHours(0, 0, 0, 0);
    const diff = Math.round((t - d) / 86400000);
    if (diff === 0) return 'วันนี้';
    if (diff === 1) return 'เมื่อวาน';
    return d.toLocaleDateString('th-TH', { weekday: 'short', day: 'numeric', month: 'short', year: '2-digit' });
  }

  // แผงประวัติเข้าสู่ระบบ: หน้าต่างแยกทางขวาของหน้าต่างรายละเอียด (ไม่ทับกัน) · ปฏิทินทีละเดือน เวลาเข้าแสดงในช่องวัน
  const UP_W = 460, UP_GAP = 12;
  let upUser = null;

  // ความกว้างหน้าต่างรายละเอียด: ใช้ขนาดเดียวกับตอนเปิดแผงไว้ตั้งแต่แรก จะได้ไม่ย่อขยายตอนเปิด/ปิดแผง
  function detailWidth() {
    const vw = document.documentElement.clientWidth, side = 16;
    const split = Math.min(1056, vw - side * 2 - Math.min(UP_W, vw - side * 2) - UP_GAP);
    return split >= 640 ? split : Math.min(1056, vw - side * 2);
  }
  function fitDetail() {
    const pop = Swal.getPopup(); if (!pop) return;
    if (upUser) { placeUserPanel(); return; }
    pop.style.width = detailWidth() + 'px'; pop.style.transform = '';
  }

  function placeUserPanel() {
    const pn = $('am-up'), pop = Swal.getPopup(); if (!pn || !pop) return;
    const vw = document.documentElement.clientWidth, vh = window.innerHeight, side = 16;
    const w = Math.min(UP_W, vw - side * 2);
    const popW = Math.min(1056, vw - side * 2 - w - UP_GAP);
    pn.style.width = w + 'px';
    if (popW >= 640) {
      // จอกว้างพอ: เลื่อนหน้าต่างรายละเอียดไปซ้าย วางแผงชิดขวา
      pop.style.width = popW + 'px';
      pop.style.transform = `translateX(${-(w + UP_GAP) / 2}px)`;
      const r = pop.getBoundingClientRect();
      pn.style.left = ((vw - (popW + UP_GAP + w)) / 2 + popW + UP_GAP) + 'px';
      pn.style.top = r.top + 'px'; pn.style.height = r.height + 'px';
    } else {
      // จอแคบ (มือถือ/แท็บเล็ตแนวตั้ง): แผงซ้อนทับหน้าต่างรายละเอียดพอดีทั้งบาน — กด × เพื่อกลับ
      pop.style.width = detailWidth() + 'px'; pop.style.transform = '';
      const r = pop.getBoundingClientRect();
      pn.style.left = r.left + 'px'; pn.style.top = r.top + 'px';
      pn.style.width = r.width + 'px'; pn.style.height = r.height + 'px';
    }
  }

  function closeUserPanel() {
    upUser = null;
    const pn = $('am-up'); if (pn) pn.remove();
    fitDetail();
    document.querySelectorAll('#am-users .am-user.on').forEach(x => x.classList.remove('on'));
  }

  async function toggleUserLog(btn) {
    const user = btn.dataset.user;
    if (upUser === user) { closeUserPanel(); return; }
    document.querySelectorAll('#am-users .am-user.on').forEach(x => x.classList.remove('on'));
    btn.classList.add('on'); upUser = user;
    let pn = $('am-up');
    if (!pn) {
      pn = document.createElement('div'); pn.id = 'am-up';
      Swal.getContainer().appendChild(pn);
    }
    const name = btn.querySelector('.am-uname').textContent;
    pn.innerHTML = `<div class="px-5 pt-4 pb-3 border-b border-slate-100 flex-none">
        <button type="button" data-x class="am-up-x" title="ปิด" aria-label="ปิด">×</button>
        <div class="min-w-0 pr-10"><div class="text-[11px] text-slate-400">ประวัติเข้าสู่ระบบ · ${esc(periodTxt())}</div><div class="text-[15px] font-bold text-slate-800 truncate">${esc(name)}</div></div>
        <div data-sum class="text-[12px] text-slate-500 mt-0.5"></div></div>
      <div data-body class="am-scroll flex-1 min-h-0 overflow-y-auto px-4 py-3"><div class="text-xs text-slate-400 py-6 text-center">กำลังโหลด...</div></div>`;
    pn.onclick = e => { if (e.target.closest('[data-x]')) closeUserPanel(); };
    if (window.lucide) lucide.createIcons();
    placeUserPanel();
    requestAnimationFrame(() => pn.classList.add('show'));
    const body = pn.querySelector('[data-body]');
    try {
      const r = await (await fetch(`handle_agency_monitor.php?action=user_logins&ag=${cur.ag_id}&user=${encodeURIComponent(user)}&${qp()}`)).json();
      if (!r.success) throw new Error(r.error || 'โหลดไม่สำเร็จ');
      if (upUser !== user) return;   // ระหว่างโหลดผู้ใช้กดคนอื่นแล้ว
      pn.querySelector('[data-sum]').textContent = r.days.length
        ? `รวม ${nf(r.total)} ครั้ง ใน ${nf(r.days.length)} วัน${r.by_type && (r.by_type.qr || r.by_type.password) ? ` (QR ${nf(r.by_type.qr)} · รหัสผ่าน ${nf(r.by_type.password)}${r.total - r.by_type.qr - r.by_type.password > 0 ? ` · ไม่ระบุ ${nf(r.total - r.by_type.qr - r.by_type.password)}` : ""})` : ''}${r.total >= 1000 ? ' (แสดง 1,000 ครั้งล่าสุด)' : ''}`
        : `ไม่ได้เข้าสู่ระบบในช่วงนี้${r.last_ever ? ' · เข้าล่าสุด ' + thDT(r.last_ever) : ' · ยังไม่เคยเข้าสู่ระบบ'}`;
      if (!r.days.length) { body.innerHTML = '<div class="text-xs text-slate-400 py-6 text-center">ไม่มีข้อมูลการเข้าสู่ระบบ</div>'; return; }
      const byDay = {};
      const kindDay = {};   // วิธีเข้าเรียงตรงกับ byDay
      r.days.forEach(d => {
        const p = d.times.map((t, i) => ({ t: t.slice(0, 5), k: (d.types || [])[i] || '' })).sort((a, b) => a.t < b.t ? -1 : a.t > b.t ? 1 : 0);   // เช้า → เย็น
        byDay[d.d] = p.map(x => x.t); kindDay[d.d] = p.map(x => x.k);
      });
      const pad = n => String(n).padStart(2, '0');
      const ymdOf = dt => dt.getFullYear() + '-' + pad(dt.getMonth() + 1) + '-' + pad(dt.getDate());
      const today = range ? new Date(range.to + 'T00:00:00') : new Date(); today.setHours(0, 0, 0, 0);   // วันสุดท้ายของช่วง
      const from = range ? new Date(range.from + 'T00:00:00') : new Date(today); if (!range) from.setDate(from.getDate() - (days - 1));
      const months = [];   // เก่า → ใหม่
      for (let m = new Date(from.getFullYear(), from.getMonth(), 1); m <= today; m.setMonth(m.getMonth() + 1)) months.push(new Date(m));
      const latest = r.days[0].d;
      let mi = months.findIndex(m => ymdOf(m).slice(0, 7) === latest.slice(0, 7)); if (mi < 0) mi = months.length - 1;
      let sel = latest;
      // เวลาซ้ำนาทีเดียวกันรวมเป็น ×N
      const grouped = (t, k) => { const o = []; t.forEach((x, i) => { const g = o[o.length - 1], q = (k || [])[i] === 'qr'; if (g && g.t === x && g.q === q) g.n++; else o.push({ t: x, n: 1, q }); }); return o; };
      const qrN = key => (kindDay[key] || []).filter(k => k === 'qr').length;
      const render = () => {
        const m = months[mi], y = m.getFullYear(), mo = m.getMonth(), last = new Date(y, mo + 1, 0).getDate();
        let cells = '', cnt = 0;
        for (let i = 0; i < new Date(y, mo, 1).getDay(); i++) cells += '<span></span>';
        for (let d = 1; d <= last; d++) {
          const dt = new Date(y, mo, d), key = ymdOf(dt), t = byDay[key] || [], inRange = dt >= from && dt <= today;
          cnt += t.length;
          const cls = 'am-ud' + (t.length ? ' has' : '') + (!inRange ? ' out' : '') + (key === sel ? ' sel' : '') + (key === ymdOf(today) ? ' today' : '');
          // ช่องวัน: เวลาเข้าครั้งแรก (ตัวหนา) + "ถึง" เวลาล่าสุด · จำนวนครั้งมุมขวาบน
          const times = t.length ? `<span class="f">${t[0]}</span>${t[t.length - 1] !== t[0] ? `<span class="l">ถึง ${t[t.length - 1]}</span>` : ''}` : '';
          const qn = qrN(key);   // มีเข้าด้วย QR => ไอคอน QR ในป้ายจำนวน
          cells += `<div class="${cls}" ${t.length ? `data-d="${key}" title="${esc(dayLabel(key) + ' · ' + t.length + ' ครั้ง' + (qn ? ` (QR ${qn})` : '') + ': ' + t.join(', '))}"` : ''}><div class="hd"><span class="n">${d}</span>${t.length ? `<span class="c${qn ? ' q' : ''}">${qn ? ico('qr-code') : ''}${t.length}</span>` : ''}</div>${times}</div>`;
        }
        const st = byDay[sel] || [];
        body.innerHTML = `<div class="flex items-center justify-between mb-2">
            <button type="button" data-mv="-1" class="w-8 h-8 rounded-lg flex items-center justify-center text-slate-500 hover:bg-slate-100 disabled:opacity-30 disabled:hover:bg-transparent" ${mi === 0 ? 'disabled' : ''} title="เดือนก่อน">${ico('chevron-left', 'w-4 h-4')}</button>
            <div class="text-[13px] font-bold text-slate-700">${m.toLocaleDateString('th-TH', { month: 'long', year: 'numeric' })} <span class="font-normal text-slate-400 text-[11.5px]">· ${cnt ? nf(cnt) + ' ครั้ง' : 'ไม่ได้เข้า'}</span></div>
            <button type="button" data-mv="1" class="w-8 h-8 rounded-lg flex items-center justify-center text-slate-500 hover:bg-slate-100 disabled:opacity-30 disabled:hover:bg-transparent" ${mi === months.length - 1 ? 'disabled' : ''} title="เดือนถัดไป">${ico('chevron-right', 'w-4 h-4')}</button></div>
          <div class="am-upc">${['อา', 'จ', 'อ', 'พ', 'พฤ', 'ศ', 'ส'].map(w => `<span class="w">${w}</span>`).join('')}${cells}</div>
          ${st.length ? `<div class="mt-3 rounded-lg bg-slate-50 px-3 py-2.5">
              <div class="flex items-baseline justify-between gap-2 text-[12px]"><b class="text-slate-700">${esc(dayLabel(sel))}</b><span class="text-slate-400">${st.length} ครั้ง${qrN(sel) ? ` · QR ${qrN(sel)}` : ''}${st[0] !== st[st.length - 1] ? ` · ${st[0]} – ${st[st.length - 1]}` : ''}</span></div>
              <div class="flex flex-wrap gap-1.5 mt-2">${grouped(st, kindDay[sel]).map(g => `<span class="am-tc${g.q ? ' qr' : ''}" title="${g.q ? 'เข้าด้วย QR' : ''}">${g.q ? ico('qr-code') : ''}${g.t}${g.n > 1 ? `<i>×${g.n}</i>` : ''}</span>`).join('')}</div>
              ${qrN(sel) ? `<div class="text-[10.5px] text-slate-400 mt-2 flex items-center gap-1">${ico('qr-code', 'w-3 h-3')} = เข้าด้วย QR</div>` : ''}</div>` : ''}`;
        if (window.lucide) lucide.createIcons();
      };
      body.onclick = e => {
        const mv = e.target.closest('[data-mv]:not([disabled])');
        if (mv) { mi += +mv.dataset.mv; render(); return; }
        const c = e.target.closest('.am-ud[data-d]');
        if (c) { sel = c.dataset.d; render(); }
      };
      render();
    } catch (e) { if (upUser === user) body.innerHTML = `<div class="text-xs text-red-500 py-6 text-center">${esc(e.message)}</div>`; }
  }

  async function showTab(tab) {
    const a = cur; if (!a) return;
    closeUserPanel();
    document.querySelectorAll('#am-tabs .am-tab').forEach(b => b.classList.toggle('on', b.dataset.tab === tab));
    const onBtn = document.querySelector('#am-tabs .am-tab.on'); if (onBtn) onBtn.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'smooth' });
    const body = $('am-tabbody');
    if (detailChart) { detailChart.destroy(); detailChart = null; }
    if (tab === 'overview') {
      // ความสูงคงที่: กราฟสูงตายตัว ส่วน "ล่าสุด" และ "ผู้ใช้งาน" ยืดเต็มที่เหลือแล้วเลื่อนในกล่องของตัวเอง
      body.innerHTML = `<div class="grid grid-cols-1 lg:grid-cols-5 gap-5 lg:h-full lg:min-h-0">
          <div class="lg:col-span-3 flex flex-col gap-4 lg:min-h-0">
            <div class="flex-none"><div class="am-sec">ความเคลื่อนไหวรายวัน</div><div style="height: 190px"><canvas id="am-chart"></canvas></div></div>
            <div class="flex flex-col lg:flex-1 lg:min-h-0"><div class="am-sec">ความเคลื่อนไหวล่าสุด</div><div id="am-feed" class="am-scroll lg:flex-1 lg:min-h-0 overflow-y-auto pr-2" style="max-height: 420px"><div class="text-xs text-slate-400 py-4">กำลังโหลด...</div></div></div>
          </div>
          <div class="lg:col-span-2 flex flex-col lg:min-h-0 lg:border-l lg:border-slate-100 lg:pl-5">
            <div class="am-sec">ผู้ใช้งาน <span class="font-normal text-slate-400 text-[11px]">· กดชื่อเพื่อเปิดปฏิทินเข้าสู่ระบบ</span></div>
            <div id="am-users" class="am-scroll lg:flex-1 lg:min-h-0 overflow-y-auto pr-2" style="max-height: 520px"></div>
          </div>
        </div>`;
      try {
        const r = listCache.overview || (listCache.overview = await (await fetch(`handle_agency_monitor.php?action=detail&ag=${a.ag_id}&${qp()}`)).json());
        if (!r.success) throw new Error(r.error || 'โหลดไม่สำเร็จ');
        if (cur !== a || !$('am-chart')) return;
        const labels = r.days.map(d => new Date(d + 'T00:00:00').toLocaleDateString('th-TH', { day: 'numeric', month: 'short' }));
        detailChart = new Chart($('am-chart'), {
          type: 'bar',
          data: { labels, datasets: SERIES.map(([k, label, color]) => ({ label, data: r.daily[k], backgroundColor: color, borderRadius: 2, stack: 's', maxBarThickness: 18, hidden: k === 'setting' || k === 'machine' })) },
          options: { responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
            scales: { x: { stacked: true, grid: { display: false }, ticks: { font: { family: 'Prompt', size: 10 }, color: '#94a3b8', maxRotation: 0, autoSkip: true } },
                      y: { stacked: true, beginAtZero: true, border: { display: false }, grid: { color: '#f1f5f9' }, ticks: { precision: 0, font: { family: 'Prompt', size: 10 }, color: '#94a3b8' } } },
            plugins: { legend: { position: 'bottom', labels: { font: { family: 'Prompt', size: 11 }, boxWidth: 7, boxHeight: 7, usePointStyle: true, pointStyle: 'circle', padding: 12 } }, tooltip: { filter: i => i.raw > 0 } } }
        });
        // จัดกลุ่มตามวัน (หัววันติดด้านบนขณะเลื่อน) · เวลาอยู่คอลัมน์ซ้าย ไม่ต้องอ่านวันที่ซ้ำทุกบรรทัด
        let lastDay = '';
        $('am-feed').innerHTML = r.feed.length ? r.feed.slice(0, 40).map(f => {
          const d = String(f.t).slice(0, 10), head = d !== lastDay ? `<div class="am-day">${esc(dayLabel(d))}</div>` : '';
          lastDay = d;
          return head + `<div class="flex items-start gap-3 py-1.5">
            <span class="w-10 flex-none text-[11.5px] text-slate-400 tabular-nums pt-[3px]">${esc(String(f.t).slice(11, 16))}</span>
            <span class="am-fi">${ico(FEED_ICON[f.type] || 'settings', 'w-3.5 h-3.5')}</span>
            <div class="min-w-0 flex-1"><div class="text-[12.5px] text-slate-700 leading-snug break-words">${esc(f.text)}${f.more ? ` <span class="text-[11px] text-slate-400">และอีก ${f.more} รายการ</span>` : ''}</div>
            ${f.user_name ? `<div class="text-[11px] text-slate-400 mt-0.5">${esc(f.user_name)}</div>` : ''}</div></div>`;
        }).join('') : '<div class="text-xs text-slate-400 py-4">ยังไม่มีความเคลื่อนไหว</div>';
        const maxN = Math.max(1, ...r.users.map(u => u.n));
        $('am-users').innerHTML = r.users.length ? r.users.map(u => `<div class="border-b border-slate-100 last:border-0">
            <button type="button" class="am-user w-full text-left py-2 px-1.5 -mx-1.5 rounded-lg hover:bg-slate-50" data-user="${esc(u.user_id)}" title="กดเพื่อดูวัน เวลาที่เข้าสู่ระบบ">
              <div class="flex items-baseline justify-between gap-2"><span class="text-[12.5px] font-semibold text-slate-700 truncate flex items-center gap-1"><span class="am-caret text-slate-300 transition-transform">${ico('chevron-right', 'w-3.5 h-3.5')}</span><span class="am-uname truncate">${esc(u.name || u.user_id)}</span></span><span class="text-[12.5px] font-bold ${u.n ? 'text-slate-800' : 'text-slate-300'}">${nf(u.n)}</span></div>
              <div class="flex items-center gap-2 mt-1 pl-[18px]"><div class="flex-1 h-1 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full bg-sky-500" style="width:${Math.round(u.n * 100 / maxN)}%"></div></div><span class="text-[10.5px] text-slate-400 whitespace-nowrap">${u.last ? esc(ago(u.last)) : 'ไม่เคยเข้า'}</span></div>
            </button>
          </div>`).join('') : '<div class="text-xs text-slate-400 py-4">ไม่มีผู้ใช้ในหน่วยงานนี้</div>';
        $('am-users').addEventListener('click', e => { const b = e.target.closest('.am-user'); if (b) toggleUserLog(b); });
        if (window.lucide) lucide.createIcons();
      } catch (e) { body.innerHTML = `<div class="py-10 text-center text-red-500 text-sm">${esc(e.message)}</div>`; }
      return;
    }
    body.innerHTML = '<div class="py-10 text-center text-slate-400 text-sm">กำลังโหลด...</div>';
    try {
      const r = listCache[tab] || (listCache[tab] = await (await fetch(`handle_agency_monitor.php?action=list&type=${tab}&ag=${a.ag_id}&${qp()}`)).json());
      if (!r.success) throw new Error(r.error || 'โหลดไม่สำเร็จ');
      if (cur !== a) return;
      const showSt = ['login', 'repair', 'pm', 'stock', 'machine', 'data'].includes(tab);
      body.innerHTML = r.rows.length ? `<div class="flex flex-col h-full min-h-0"><div class="flex flex-wrap items-center justify-between gap-2 mb-2 flex-none"><div class="text-[12px] text-slate-500">${nf(r.rows.length)} รายการ${r.rows.length >= r.limit ? ' (แสดง ' + r.limit + ' รายการล่าสุด)' : ''} · ${esc(periodTxt())}</div>
          <input type="search" id="am-lq" placeholder="ค้นหาในรายการ" class="input-clean !py-1 !text-[12px] w-full sm:w-48"></div>
        <div class="am-scroll border border-slate-200 rounded-lg overflow-auto flex-1 min-h-0"><table class="am-list w-full"><thead><tr><th class="w-[130px]">วันเวลา</th><th>รายการ</th>${showSt ? `<th class="w-[110px]">${tab === 'login' ? 'วิธีเข้า' : 'สถานะ'}</th>` : ''}<th class="w-[170px]">โดย</th></tr></thead><tbody>
        ${r.rows.map(x => `<tr data-s="${esc((x.title + ' ' + x.sub + ' ' + x.user_name).toLowerCase())}"><td class="c-t whitespace-nowrap text-slate-500">${esc(thDT(x.t))}</td>
          <td class="c-x"><div class="text-slate-800 break-words">${esc(x.title)}</div>${x.sub ? `<div class="text-[11px] text-slate-400">${esc(x.sub)}</div>` : ''}${x.done_at ? `<div class="text-[11px] text-emerald-600">ปิดงาน ${esc(thDT(x.done_at))}</div>` : ''}</td>
          ${showSt ? `<td class="c-s">${stBadge(x.status)}</td>` : ''}<td class="c-u text-slate-600">${esc(x.user_name || '-')}</td></tr>`).join('')}</tbody></table></div></div>`
        : '<div class="py-12 text-center text-slate-400 text-sm">ไม่มีข้อมูลในช่วงนี้</div>';
      const lq = $('am-lq');
      if (lq) lq.addEventListener('input', () => { const q = lq.value.trim().toLowerCase(); body.querySelectorAll('tbody tr').forEach(tr => tr.classList.toggle('hidden', !!q && !tr.dataset.s.includes(q))); });
    } catch (e) { body.innerHTML = `<div class="py-10 text-center text-red-500 text-sm">${esc(e.message)}</div>`; }
  }

  // ---------- Export Excel (ExcelJS โหลดเมื่อกดครั้งแรก) ----------
  let excelReady = null;
  function loadExcel() {
    if (window.ExcelJS) return Promise.resolve();
    return excelReady || (excelReady = new Promise((ok, fail) => {
      const sc = document.createElement('script');
      sc.src = 'https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js';
      sc.onload = ok; sc.onerror = () => { excelReady = null; fail(new Error('โหลดตัวสร้างไฟล์ Excel ไม่สำเร็จ')); };
      document.head.appendChild(sc);
    }));
  }
  // sheets: [{ name, title, columns: [[หัวคอลัมน์, กว้าง]], rows: [[...]] }]
  async function saveXlsx(filename, sheets) {
    await loadExcel();
    const wb = new ExcelJS.Workbook();
    wb.creator = 'EasyPro';
    sheets.forEach(sh => {
      const ws = wb.addWorksheet(sh.name.replace(/[\\/?*\[\]:]/g, '-').slice(0, 31));
      let r0 = 1;
      if (sh.title) {
        ws.mergeCells(1, 1, 1, sh.columns.length);
        Object.assign(ws.getCell(1, 1), { value: sh.title });
        ws.getCell(1, 1).font = { bold: true, size: 13 };
        r0 = 3;
      }
      const hr = ws.getRow(r0);
      sh.columns.forEach((c, i) => {
        const cell = hr.getCell(i + 1);
        cell.value = c[0];
        cell.font = { bold: true, color: { argb: 'FFFFFFFF' } };
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF005E8E' } };
        cell.alignment = { vertical: 'middle', horizontal: 'center', wrapText: true };
        ws.getColumn(i + 1).width = c[1] || 14;
      });
      hr.height = 22;
      sh.rows.forEach(row => ws.addRow(row));
      ws.views = [{ state: 'frozen', ySplit: r0 }];
      if (sh.rows.length) ws.autoFilter = { from: { row: r0, column: 1 }, to: { row: r0 + sh.rows.length, column: sh.columns.length } };
    });
    const buf = await wb.xlsx.writeBuffer();
    const link = document.createElement('a');
    link.href = URL.createObjectURL(new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }));
    link.download = filename;
    document.body.appendChild(link); link.click(); link.remove();
    setTimeout(() => URL.revokeObjectURL(link.href), 5000);
  }
  const ymd = () => new Date().toISOString().slice(0, 10);
  const dtx = s => s ? String(s).slice(0, 16) : '';   // วันเวลาในไฟล์: YYYY-MM-DD HH:mm (เรียง/กรองใน Excel ได้)
  const stName = st => (STATE[st] || ['-'])[0];

  // สรุปทุกหน่วยงาน (ตามตัวกรอง/ค้นหา/เรียงที่แสดงอยู่)
  async function exportSummary() {
    const rows = currentRows();
    if (!rows.length) { Swal.fire({ icon: 'info', title: 'ไม่มีข้อมูลให้ส่งออก', confirmButtonColor: '#005e8e' }); return; }
    const btn = $('am-export'); btn.disabled = true;
    try {
      await saveXlsx(`monitor-agencies-${periodTag()}-${ymd()}.xlsx`, [{
        name: 'สรุปหน่วยงาน', title: `Monitor หน่วยงาน — ความเคลื่อนไหว ${periodTxt()} (ข้อมูล ณ ${new Date().toLocaleString('th-TH')})`,
        columns: [['หน่วยงาน', 36], ['รหัส', 16], ['สถานะ', 14], ['เคลื่อนไหวล่าสุด', 18], ['ความเคลื่อนไหวรวม', 12], ['เริ่มสัญญา', 12], ['สิ้นสุดสัญญา', 12], ['สัญญาหมด', 10], ['รอบสัญญา', 9], ['ต่อสัญญา (ครั้ง)', 11],
          ['ผู้ใช้ทั้งหมด', 10], ['เข้าใช้งาน (ครั้ง)', 12], ['ผู้ใช้ที่เข้า', 10], ['แจ้งซ่อมใหม่', 11], ['ปิดงานซ่อม', 11], ['งานซ่อมค้าง', 11],
          ['PM ทำแล้ว', 10], ['PM ถึงกำหนด', 11], ['PM เลยกำหนดสะสม', 13], ['จดมิเตอร์', 10], ['สต็อก', 9], ['เครื่องจักร เพิ่ม', 12], ['เครื่องจักร แก้ไข', 12], ['เครื่องจักรทั้งหมด', 12], ['ตั้งค่า', 9]],
        rows: rows.map(a => [a.name, a.code, stName(a.state), dtx(a.last), total(a), a.start || '', a.end || '', a.expired ? 'หมดแล้ว' : '', a.contract ? a.contract.rounds : '', a.contract ? Math.max(0, a.contract.rounds - 1) : '',
          a.users, a.login.n, a.login.users, a.repair.new, a.repair.closed, a.repair.backlog, a.pm.done, a.pm.due, a.pm.overdue,
          a.meter.n, a.stock.n, a.machine.added, a.machine.updated, a.machine.total, a.setting.n])
      }]);
    } catch (e) { Swal.fire({ icon: 'error', title: 'ส่งออกไม่สำเร็จ', text: e.message, confirmButtonColor: '#005e8e' }); }
    finally { btn.disabled = false; }
  }

  // ข้อมูลทั้งหมดของหน่วยงาน: สรุป + ทุกประเภท + ผู้ใช้งาน + ประวัติล็อกอิน
  async function exportAgency(a) {
    const btn = $('am-export-ag'); btn.disabled = true;
    const label = btn.innerHTML; btn.innerHTML = 'กำลังเตรียมไฟล์...';
    try {
      const get = async q => { const r = await (await fetch('handle_agency_monitor.php?' + q)).json(); if (!r.success) throw new Error(r.error || 'โหลดไม่สำเร็จ'); return r; };
      const base = `ag=${a.ag_id}&${qp()}`;
      const [detail, login, repair, pm, meter, stock, machine, data] = await Promise.all([
        get('action=detail&' + base), get('action=list&type=login&export=1&' + base), get('action=list&type=repair&export=1&' + base), get('action=list&type=pm&export=1&' + base),
        get('action=list&type=meter&export=1&' + base), get('action=list&type=stock&export=1&' + base), get('action=list&type=machine&export=1&' + base), get('action=list&type=data&export=1&' + base)
      ]);
      const stTxt = s => (ST_LABEL[s] || [s || ''])[0];
      const listSheet = (name, r, withStatus, extra) => ({
        name, columns: [['วันเวลา', 18], ['รายการ', 60], ['รายละเอียด', 40]].concat(withStatus ? [['สถานะ', 14]] : []).concat(extra ? extra.cols : []).concat([['โดย', 26], ['Username', 18]]),
        rows: r.rows.map(x => [dtx(x.t), x.title, x.sub || ''].concat(withStatus ? [stTxt(x.status)] : []).concat(extra ? extra.val(x) : []).concat([x.user_name || '', x.user || '']))
      });
      const lastLogin = {};
      detail.users.forEach(u => { lastLogin[u.user_id] = u.last; });
      await saveXlsx(`monitor-${(a.code || a.ag_id)}-${periodTag()}-${ymd()}.xlsx`, [
        { name: 'สรุป', title: `${a.name} (${a.code || '-'}) — ${periodTxt()}`, columns: [['หัวข้อ', 30], ['ค่า', 26]], rows: [
          ['สถานะ', stName(a.state)], ['เคลื่อนไหวล่าสุด', dtx(a.last)], ['สัญญา', (a.start || '-') + ' ถึง ' + (a.end || '-') + (a.expired ? ' (หมดแล้ว)' : '')],
          ['ผู้ใช้ทั้งหมด (คน)', a.users], ['เข้าใช้งาน (ครั้ง)', a.login.n], ['ผู้ใช้ที่เข้าใช้งาน (คน)', a.login.users],
          ['แจ้งซ่อมใหม่', a.repair.new], ['ปิดงานซ่อม', a.repair.closed], ['งานซ่อมค้าง', a.repair.backlog],
          ['PM ทำแล้ว', a.pm.done], ['PM ถึงกำหนดในช่วงนี้', a.pm.due], ['PM เลยกำหนดสะสม', a.pm.overdue],
          ['จดมิเตอร์', a.meter.n], ['สต็อก (รายการ)', a.stock.n], ['เครื่องจักร เพิ่ม / แก้ไข', a.machine.added + ' / ' + a.machine.updated], ['เครื่องจักรทั้งหมด', a.machine.total], ['ตั้งค่า (สร้าง/แก้ไข)', a.setting.n]] },
        { name: 'รายวัน', columns: [['วันที่', 12]].concat(SERIES.map(sr => [sr[1], 12])), rows: detail.days.map((d, i) => [d].concat(SERIES.map(sr => detail.daily[sr[0]][i]))) },
        { name: 'ผู้ใช้งาน', columns: [['ชื่อ', 30], ['Username', 20], ['ระดับ', 12], ['ตำแหน่ง', 18], ['เข้าใช้งานในช่วงนี้ (ครั้ง)', 14], ['เข้าล่าสุด', 18]],
          rows: detail.users.map(u => [u.name || '', u.user_id, u.user_level || '', u.user_position || '', u.n, dtx(u.last)]) },
        { name: 'ประวัติล็อกอิน', columns: [['วันที่', 12], ['เวลา', 10], ['วิธีเข้า', 10], ['ชื่อ', 30], ['Username', 20]],
          rows: login.rows.map(x => [String(x.t).slice(0, 10), String(x.t).slice(11, 19), x.status || '', x.user_name || '', x.user || '']) },
        listSheet('แจ้งซ่อม', repair, true, { cols: [['ปิดงานเมื่อ', 18]], val: x => [dtx(x.done_at)] }),
        listSheet('PM', pm, true), listSheet('มิเตอร์', meter, false), listSheet('สต็อก', stock, true), listSheet('เครื่องจักร', machine, true), listSheet('ข้อมูล-ตั้งค่า', data, true)
      ]);
    } catch (e) { alert('ส่งออกไม่สำเร็จ: ' + e.message); }   // ไม่ใช้ Swal เพราะจะปิดหน้ารายละเอียด
    finally { btn.disabled = false; btn.innerHTML = label; if (window.lucide) lucide.createIcons(); }
  }

  // แถบแท็บที่เลื่อนได้: ขอบจางด้านที่ยังมีแท็บซ่อนอยู่
  function tabFade() {
    const t = $('am-tabs'); if (!t) return;
    if (!tabFade.lock) { t.classList.remove('compact'); if (t.scrollWidth > t.clientWidth + 1) t.classList.add('compact'); }
    t.classList.toggle('fl', t.scrollLeft > 4);
    t.classList.toggle('fr', t.scrollLeft + t.clientWidth < t.scrollWidth - 4);
  }

  function openDetail(agId, tab) {
    const a = DATA.find(x => x.ag_id === agId); if (!a) return;
    cur = a; listCache = {};
    const st = STATE[a.state], cnt = tabCounts(a);
    const tabs = [['overview', 'ภาพรวม', 'layout-dashboard', null]].concat(METRICS.map(m => [m[0], m[2], m[1], cnt[m[0]]]));
    Swal.fire({
      width: '66rem', showConfirmButton: false, showCloseButton: true, padding: 0, customClass: { popup: 'rounded-2xl overflow-hidden' },
      html: `<div class="text-left">
        <div class="px-4 sm:px-6 pt-5 pb-3">
          <!-- จอเล็ก: ชื่อหน่วยงานขึ้นบรรทัดใหม่ได้ (ไม่ตัด) · ปุ่ม Export เหลือแต่ไอคอน -->
          <div class="flex items-start gap-2 pr-8"><span class="am-dot flex-none mt-[9px]" style="background:${st[1]}"></span>
            <h3 class="min-w-0 flex-1 text-[16px] sm:text-[17px] font-bold text-slate-800 leading-snug [overflow-wrap:anywhere]">${esc(a.name)} <span class="text-[12px] font-semibold whitespace-nowrap align-middle" style="color:${st[1]}">${st[0]}</span></h3>
            <button type="button" id="am-viewas" class="h-8 px-2.5 sm:px-3 rounded-lg border border-amber-200 bg-amber-50 text-amber-700 text-xs font-bold flex items-center gap-1.5 hover:bg-amber-100 flex-none" title="เปิดหน้าจอแบบที่ผู้ใช้ของหน่วยงานนี้เห็น (อ่านอย่างเดียว ไม่บันทึกอะไร)" aria-label="ดูในมุมมองผู้ใช้">${ico('eye', 'w-3.5 h-3.5')}<span class="hidden sm:inline">ดูในมุมมองผู้ใช้</span></button>
            <button type="button" id="am-export-ag" class="h-8 px-2.5 sm:px-3 rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-700 text-xs font-bold flex items-center gap-1.5 hover:bg-emerald-100 flex-none" title="ส่งออกข้อมูลทั้งหมดของหน่วยงานนี้" aria-label="Export Excel">${ico('file-spreadsheet', 'w-3.5 h-3.5')}<span class="hidden sm:inline">Export Excel</span></button></div>
          <div class="text-[12px] text-slate-500 mt-0.5 pl-4">${esc(a.code || '')} · สัญญา ${esc(thD(a.start))} – ${esc(thD(a.end))}${a.expired ? ' (หมดแล้ว)' : ''}${a.contract && a.contract.rounds > 1 ? ` · ${a.contract.rounds} รอบ (ต่อสัญญา ${a.contract.rounds - 1} ครั้ง)` : ''} · เคลื่อนไหวล่าสุด ${esc(thDT(a.last))}</div>
          <div id="am-tabs" class="am-tabs mt-4 pb-1 -mx-4 px-4 sm:mx-0 sm:px-0">${tabs.map(t => `<button type="button" class="am-tab" data-tab="${t[0]}">${ico(t[2], 'w-3.5 h-3.5')}${t[1]}${t[3] != null ? `<span class="n">${nf(t[3])}</span>` : ''}</button>`).join('')}</div>
        </div>
        <div id="am-tabbody" class="px-4 sm:px-6 pb-5 pt-4 border-t border-slate-100 overflow-y-auto lg:overflow-hidden" style="height: min(580px, calc(100vh - 230px))"></div>
      </div>`,
      didOpen: () => {
        fitDetail();
        window.addEventListener('resize', fitDetail); window.addEventListener('resize', tabFade);
        if (window.lucide) lucide.createIcons();
        $('am-tabs').addEventListener('click', e => { const b = e.target.closest('[data-tab]'); if (b) showTab(b.dataset.tab); });
        $('am-tabs').addEventListener('scroll', () => { tabFade.lock = true; tabFade(); tabFade.lock = false; }, { passive: true }); tabFade();
        // เมาส์: หมุนล้อ = เลื่อนแท็บซ้าย-ขวา (เมื่อแท็บล้น)
        $('am-tabs').addEventListener('wheel', e => { const t = e.currentTarget; if (t.scrollWidth <= t.clientWidth || Math.abs(e.deltaX) > Math.abs(e.deltaY)) return; t.scrollLeft += e.deltaY; e.preventDefault(); }, { passive: false });
        $('am-export-ag').addEventListener('click', () => exportAgency(a));
        $('am-viewas').addEventListener('click', () => viewAs(a));
        showTab(tab || 'overview');
      },
      willClose: () => { window.removeEventListener('resize', fitDetail); window.removeEventListener('resize', tabFade); closeUserPanel(); if (detailChart) { detailChart.destroy(); detailChart = null; } cur = null; }
    });
  }

  // ดูในมุมมองผู้ใช้ (อ่านอย่างเดียว) — เลือกผู้ใช้ของหน่วยงาน แล้วเปิดหน้าหลักแบบที่ผู้ใช้นั้นเห็น (handle_view_as.php)
  async function viewAs(a) {
    let r;
    try { r = await (await fetch('handle_view_as.php?action=users&ag=' + a.ag_id)).json(); } catch (e) { r = { success: false, error: 'โหลดรายชื่อไม่สำเร็จ' }; }
    if (!r.success) { Swal.fire({ icon: 'error', title: 'เปิดไม่ได้', text: r.error || 'ไม่สำเร็จ' }).then(() => openDetail(a.ag_id)); return; }
    if (!r.users.length) { Swal.fire({ icon: 'info', title: 'ยังไม่มีผู้ใช้ในหน่วยงานนี้' }).then(() => openDetail(a.ag_id)); return; }
    const LV = { admin: '#0369a1', technician_lead: '#7c3aed', technician: '#0f766e', employer: '#64748b' };
    let chosen = '';
    await Swal.fire({
      title: 'ดูในมุมมองผู้ใช้', width: '30rem', showCancelButton: true, showConfirmButton: false, cancelButtonText: 'ยกเลิก',
      html: `<div class="text-left">
        <div class="text-[12.5px] text-slate-500 mb-3">${esc(r.agency)} · เปิดหน้าจอแบบที่ผู้ใช้คนนี้เห็น (เมนู สิทธิ์ งานของตัวเอง) <b class="text-amber-700">อ่านอย่างเดียว</b> — กดบันทึก/ลบ/ส่งข้อความ ระบบจะไม่ทำ · กลับได้ที่แถบด้านบน</div>
        <input id="va-q" type="search" placeholder="ค้นหาชื่อ / รหัสผู้ใช้" class="input-clean w-full mb-2">
        <div id="va-list" class="max-h-[50vh] overflow-y-auto -mx-1">${r.users.map(u => `<button type="button" class="va-u w-full flex items-center gap-3 px-3 py-2 rounded-xl hover:bg-slate-50 text-left ${u.active ? '' : 'opacity-50'}" data-id="${esc(u.id)}" data-k="${esc((u.name + ' ' + u.id).toLowerCase())}">
          <span class="w-8 h-8 rounded-full flex items-center justify-center text-white text-[12px] font-bold flex-none" style="background:${LV[u.level] || '#94a3b8'}">${esc((u.name || u.id).trim().charAt(0))}</span>
          <span class="min-w-0 flex-1"><span class="block text-[13.5px] font-semibold text-slate-800 truncate">${esc(u.name || u.id)}</span>
            <span class="block text-[11.5px] text-slate-400 truncate">${esc(u.id)} · ${esc(u.label)}${u.assigned ? ' · มอบหมายจากหน่วยงานอื่น' : ''}${u.active ? '' : ' · ปิดใช้งาน'}</span></span>
          ${ico('chevron-right', 'w-4 h-4 text-slate-300 flex-none')}</button>`).join('')}</div></div>`,
      didOpen: () => {
        if (window.lucide) lucide.createIcons();
        $('va-q').addEventListener('input', e => { const q = e.target.value.trim().toLowerCase(); document.querySelectorAll('.va-u').forEach(b => b.style.display = !q || b.dataset.k.includes(q) ? '' : 'none'); });
        $('va-list').addEventListener('click', e => { const b = e.target.closest('.va-u'); if (b) { chosen = b.dataset.id; Swal.close(); } });
      }
    });
    if (!chosen) { openDetail(a.ag_id); return; }
    const fd = new FormData(); fd.append('action', 'start'); fd.append('ag', a.ag_id); fd.append('user', chosen);
    Swal.fire({ title: 'กำลังเปิด...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
    try {
      const s = await (await fetch('handle_view_as.php', { method: 'POST', body: fd })).json();
      if (!s.success) throw new Error(s.error || 'ไม่สำเร็จ');
      window.top.location.href = s.home;
    } catch (e) { Swal.fire({ icon: 'error', title: 'เปิดไม่ได้', text: e.message }); }
  }

  // เลือกช่วงวันที่เอง (ดูย้อนหลัง) — ไม่เกิน 1 ปี และไม่เกินวันนี้
  async function pickRange() {
    const iso = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    const now = new Date(), t = iso(now), f0 = new Date(now); f0.setDate(f0.getDate() - (days - 1));
    const cur0 = range || { from: iso(f0), to: t };
    const q = (y, m) => iso(new Date(y, m, 1));
    const y = now.getFullYear(), m = now.getMonth();
    const presets = [['เดือนนี้', q(y, m), t], ['เดือนที่แล้ว', q(y, m - 1), iso(new Date(y, m, 0))], ['3 เดือนที่แล้ว', q(y, m - 3), iso(new Date(y, m, 0))], ['ปีนี้', q(y, 0), t]];
    const r = await Swal.fire({
      title: 'เลือกช่วงวันที่', width: '28rem', showCancelButton: true, confirmButtonText: 'ดูข้อมูล', cancelButtonText: 'ยกเลิก', confirmButtonColor: '#005e8e',
      html: `<div class="text-left">
        <div class="flex flex-wrap gap-1.5 mb-3">${presets.map(p => `<button type="button" class="am-rp h-7 px-2.5 rounded-lg border border-slate-200 text-[12px] font-semibold text-slate-600 hover:bg-slate-50" data-f="${p[1]}" data-t="${p[2]}">${p[0]}</button>`).join('')}</div>
        <div class="grid grid-cols-2 gap-3">
          <label class="text-[12px] font-semibold text-slate-500">ตั้งแต่<input type="date" id="am-rf" max="${t}" value="${cur0.from}" class="input-clean w-full mt-1"></label>
          <label class="text-[12px] font-semibold text-slate-500">ถึง<input type="date" id="am-rt" max="${t}" value="${cur0.to}" class="input-clean w-full mt-1"></label>
        </div><div class="text-[11.5px] text-slate-400 mt-2">ดูย้อนหลังได้ ช่วงละไม่เกิน 1 ปี</div></div>`,
      didOpen: () => document.querySelectorAll('.am-rp').forEach(b => b.onclick = () => { $('am-rf').value = b.dataset.f; $('am-rt').value = b.dataset.t; }),
      preConfirm: () => {
        const f = $('am-rf').value, to = $('am-rt').value;
        if (!f || !to) return Swal.showValidationMessage('กรุณาเลือกวันที่ให้ครบ');
        if (f > to) return Swal.showValidationMessage('วันที่เริ่มต้องไม่เกินวันที่สิ้นสุด');
        if (to > t) return Swal.showValidationMessage('วันที่สิ้นสุดต้องไม่เกินวันนี้');
        if ((new Date(to) - new Date(f)) / 86400000 > 365) return Swal.showValidationMessage('เลือกช่วงได้ไม่เกิน 1 ปี');
        return { from: f, to };
      }
    });
    if (!r.isConfirmed) return;
    range = r.value;
    days = Math.round((new Date(range.to) - new Date(range.from)) / 86400000) + 1;
    $('am-range-txt').textContent = periodTxt();
    document.querySelectorAll('#am-days button').forEach(x => x.classList.toggle('on', x.hasAttribute('data-range')));
    load();
  }
  $('am-days').addEventListener('click', e => {
    if (e.target.closest('[data-range]')) { pickRange(); return; }
    const b = e.target.closest('[data-days]'); if (!b) return;
    days = +b.dataset.days; range = null;
    $('am-range-txt').textContent = 'กำหนดเอง';
    document.querySelectorAll('#am-days button').forEach(x => x.classList.toggle('on', x === b));
    load();
  });
  $('am-filters').addEventListener('click', e => { const b = e.target.closest('[data-filter]'); if (b) { filter = b.dataset.filter; render(); } });
  $('am-alert').addEventListener('click', e => { const b = e.target.closest('[data-filter]'); if (b) { filter = filter === b.dataset.filter ? '' : b.dataset.filter; render(); } });
  $('am-q').addEventListener('input', render);
  $('am-sort').addEventListener('change', e => { sortKey = e.target.value; render(); });
  $('am-reload').addEventListener('click', load);
  $('am-export').addEventListener('click', exportSummary);
  // กดตัวเลข => เปิดรายละเอียดที่แท็บข้อมูลนั้น · กดแถว => ภาพรวม
  $('am-list').addEventListener('click', e => {
    const h = e.target.closest('.am-head [data-sort]');
    if (h) { sortKey = h.dataset.sort; const sel = $('am-sort'); if ([...sel.options].some(o => o.value === sortKey)) sel.value = sortKey; render(); return; }
    const el = e.target.closest('[data-ag][data-tab]'); if (el) openDetail(+el.dataset.ag, el.dataset.tab);
  });
})();
</script>
<?php } ?>
<?php if ($amIsSuper) { ?>
<script>
// แท็บ สุขภาพระบบ (Super Admin) — handle_system_health.php
(function () {
  const $ = id => document.getElementById(id);
  const esc = v => String(v == null ? '' : v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const nf = n => Number(n || 0).toLocaleString('th-TH');
  const ico = (n, c) => `<i data-lucide="${n}" class="${c || 'w-4 h-4'}"></i>`;
  const thDT = s => { if (!s) return '-'; const d = new Date(String(s).replace(' ', 'T')); return isNaN(d) ? s : d.toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: '2-digit' }) + (String(s).length > 10 ? ' ' + d.toLocaleTimeString('th-TH', { hour: '2-digit', minute: '2-digit' }) + ' น.' : ''); };
  function ago(sec) {
    if (sec == null) return '';
    const m = Math.floor(sec / 60); if (m < 1) return 'เมื่อสักครู่'; if (m < 60) return m + ' นาทีก่อน';
    const h = Math.floor(m / 60); if (h < 24) return h + ' ชม.ก่อน';
    return Math.floor(h / 24) + ' วันก่อน';
  }
  const size = b => { b = Number(b || 0); const u = ['B', 'KB', 'MB', 'GB', 'TB']; let i = 0; while (b >= 1024 && i < u.length - 1) { b /= 1024; i++; } return (i ? b.toFixed(b < 10 ? 1 : 0) : b) + ' ' + u[i]; };
  const DOT = { ok: ['#10b981', 'ปกติ'], warn: ['#f59e0b', 'ช้ากว่าปกติ'], bad: ['#ef4444', 'ไม่ทำงาน'], never: ['#94a3b8', 'ยังไม่เคยทำงาน'] };
  // หัวการ์ด: สรุปรวม (ไม่ใช่สถานะของงานเดียว)
  const HEAD = { ok: 'ปกติ', warn: 'ควรตรวจสอบ', bad: 'มีปัญหา', never: 'ควรตรวจสอบ' };
  const dot = (st, head) => `<span class="inline-flex items-center gap-1.5 text-[11.5px] font-bold" style="color:${DOT[st][0]}"><span class="w-2 h-2 rounded-full" style="background:${DOT[st][0]}"></span>${head ? HEAD[st] : DOT[st][1]}</span>`;
  const card = (icon, title, body, st) => `<div class="bg-white border ${st === 'bad' ? 'border-rose-200' : st === 'warn' ? 'border-amber-200' : 'border-slate-200'} rounded-2xl p-4 flex flex-col gap-3">
      <div class="flex items-center gap-2"><span class="w-8 h-8 rounded-xl bg-slate-100 text-slate-500 flex items-center justify-center">${ico(icon)}</span><h3 class="text-[13.5px] font-bold text-slate-800 mr-auto">${title}</h3>${st ? dot(st, true) : ''}</div>${body}</div>`;
  const row = (label, val, sub) => `<div class="flex items-start justify-between gap-3 text-[12.5px]"><span class="text-slate-500">${label}</span><span class="text-right font-semibold text-slate-700">${val}${sub ? `<span class="block text-[11px] font-normal text-slate-400">${sub}</span>` : ''}</span></div>`;
  const worst = list => ['bad', 'never', 'warn', 'ok'].find(s => list.includes(s)) || 'ok';
  let loaded = false;

  async function load() {
    $('sh-cards').innerHTML = '<div class="lg:col-span-3 py-12 text-center text-slate-400 text-sm">กำลังตรวจสอบ...</div>';
    try {
      const r = await (await fetch('handle_system_health.php?action=summary')).json();
      if (!r.success) throw new Error(r.error || 'โหลดไม่สำเร็จ');
      loaded = true;
      $('sh-updated').textContent = 'ตรวจเมื่อ ' + thDT(r.now) + ' · PHP ' + r.php;
      render(r);
    } catch (e) { $('sh-cards').innerHTML = `<div class="lg:col-span-3 py-12 text-center text-red-500 text-sm">${esc(e.message)}</div>`; }
  }

  function render(r) {
    const j = r.jobs, m = r.mail, p = r.push, d = r.disk;
    const cronUrl = location.href.replace(/[^/]*$/, '') + 'cron.php';
    const cronHint = j.cron.status === 'ok' ? '' : `<div class="rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-[12px] p-3 leading-relaxed">
        cron ของ server ${j.cron.status === 'never' ? 'ยังไม่เคยเรียก' : 'ไม่ได้เรียกมา ' + ago(j.cron.age)} — แจ้งเตือน SLA / PM ถึงมือถือจะทำงานเฉพาะตอนมีคนเปิดแอปอยู่<br>
        ตั้งใน cPanel → Cron Jobs ทุก 5 นาที:<code class="block mt-1.5 px-2 py-1.5 rounded-lg bg-white/80 text-[11.5px] text-slate-700 break-all select-all">*/5 * * * * wget -q -O /dev/null ${esc(cronUrl)}</code></div>`;
    const jobsCard = card('timer', 'งานเบื้องหลัง', `<div class="flex flex-col gap-2.5">
        ${row('cron ของ server (ทุก 5 นาที)', dot(j.cron.status), j.cron.last ? thDT(j.cron.last) + ' · ' + ago(j.cron.age) : '')}
        ${row('ตรวจงานเกิน SLA', dot(j.sla.status), j.sla.last ? thDT(j.sla.last) + ' · ' + ago(j.sla.age) : '')}
        ${row('แจ้งเตือน PM ประจำวัน (หลัง 07:00)', dot(j.pm.status), j.pm.last ? 'ล่าสุด ' + thDT(j.pm.last) : '')}
      </div>${cronHint}`, worst([j.cron.status, j.sla.status, j.pm.status]));

    const failN = m.kinds.reduce((s, k) => s + k.fail, 0);
    const mailSt = !m.configured ? 'warn' : (m.test_ok === 0 || failN ? 'warn' : 'ok');
    const mailCard = card('mail', 'อีเมล', `<div class="flex flex-col gap-2.5">
        ${row('SMTP', m.configured ? esc(m.host) : '<span class="text-amber-600">ยังไม่ได้ตั้งค่า</span>', m.configured ? esc(m.from) : 'ตั้งค่าข้อมูล → ตั้งค่าอีเมล')}
        ${row('ทดสอบล่าสุด', m.test_at ? (m.test_ok ? '<span class="text-emerald-600">สำเร็จ</span>' : '<span class="text-rose-600">ไม่สำเร็จ</span>') : '-', m.test_at ? thDT(m.test_at) : '')}
        ${m.kinds.map(k => row(esc(k.label) + ' <span class="text-[11px] text-slate-400">30 วัน</span>', k.logged ? `<span class="text-emerald-600">ส่ง ${nf(k.ok)}</span>${k.fail ? ` · <span class="text-rose-600">ไม่สำเร็จ ${nf(k.fail)}</span>` : ''}` : '<span class="text-slate-400">เริ่มบันทึกหลังอัปเดตนี้</span>', k.last ? 'ล่าสุด ' + thDT(k.last) : '')).join('')}
      </div>${m.fails.length ? `<div class="border-t border-slate-100 pt-2.5"><div class="text-[11.5px] font-bold text-rose-700 mb-1.5">ส่งไม่สำเร็จล่าสุด</div>
        <div class="flex flex-col gap-1.5 max-h-44 overflow-y-auto">${m.fails.map(f => `<div class="text-[11.5px] leading-snug"><span class="font-semibold text-slate-700">${esc(f.to)}</span> <span class="text-slate-400">· ${esc(f.kind)}${f.ag ? ' · ' + esc(f.ag) : ''} · ${thDT(f.at)}</span>
          <span class="block text-rose-600 break-words">${esc(f.error || '-')}</span></div>`).join('')}</div></div>` : ''}`, mailSt);

    const diskPct = d ? Math.round((1 - d.free / d.total) * 100) : null;
    const diskSt = d ? (diskPct >= 95 ? 'bad' : diskPct >= 85 ? 'warn' : 'ok') : null;
    const otherCard = card('smartphone', 'แจ้งเตือนมือถือ · ดิสก์', `<div class="flex flex-col gap-2.5">
        ${p ? row('อุปกรณ์ที่เปิดรับแจ้งเตือน', nf(p.devices) + ' เครื่อง', 'ใช้งานใน 30 วัน ' + nf(p.active) + ' เครื่อง') : ''}
        ${p ? row('ส่งไม่ถึง (กำลังลองใหม่)', p.failing ? `<span class="text-amber-600">${nf(p.failing)} เครื่อง</span>` : '0') : ''}
        ${p ? row('ข้อความค้างเกิน 1 วัน', p.stuck ? `<span class="text-amber-600">${nf(p.stuck)}</span>` : '0') : ''}
        ${d ? `<div class="pt-1"><div class="flex justify-between text-[12.5px] mb-1"><span class="text-slate-500">พื้นที่ดิสก์ server</span><span class="font-semibold text-slate-700">ใช้ ${diskPct}% · ว่าง ${size(d.free)}</span></div>
          <div class="h-2 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full" style="width:${diskPct}%;background:${diskPct >= 95 ? '#ef4444' : diskPct >= 85 ? '#f59e0b' : '#0ea5e9'}"></div></div>
          <div class="text-[11px] text-slate-400 mt-1">ทั้งหมด ${size(d.total)}</div></div>` : row('พื้นที่ดิสก์', '<span class="text-slate-400">อ่านไม่ได้ (server ไม่อนุญาต)</span>')}
      </div>`, p && (p.failing || p.stuck) ? worst(['warn', diskSt || 'ok']) : diskSt);
    $('sh-cards').innerHTML = jobsCard + mailCard + otherCard;
    if (window.lucide) lucide.createIcons();
  }

  const CAT = [['repair', 'แจ้งซ่อม', '#f59e0b'], ['pm', 'PM', '#0ea5e9'], ['meter', 'มิเตอร์', '#8b5cf6'], ['machine', 'เอกสารเครื่องจักร', '#14b8a6']];
  let stData = null;
  const stOn = new Set(CAT.map(c => c[0]));   // หมวดที่เลือกแสดง (กดที่ legend เพื่อเปิด/ปิด แบบกราฟ)
  async function loadStorage() {
    const btn = $('sh-storage-btn'); btn.disabled = true;
    $('sh-storage').innerHTML = '<div class="py-6 text-center">กำลังนับขนาดไฟล์...</div>';
    try {
      const r = await (await fetch('handle_system_health.php?action=storage')).json();
      if (!r.success) throw new Error(r.error || 'คำนวณไม่สำเร็จ');
      stData = r;
      renderStorage();
    } catch (e) { $('sh-storage').innerHTML = `<div class="py-6 text-center text-red-500">${esc(e.message)}</div>`; }
    finally { btn.disabled = false; }
  }
  // วาดใหม่ตามหมวดที่เลือก: ความยาวแท่ง/ยอดรวม/ลำดับ คิดเฉพาะหมวดที่เปิดอยู่ — เลือกหมวดเดียวก็เห็นหมวดเล็กชัด
  function renderStorage() {
    const r = stData; if (!r) return;
    const cats = CAT.filter(c => stOn.has(c[0]));
    const all = cats.length === CAT.length;
    const selTotal = a => cats.reduce((s, c) => s + Number(a.cats[c[0]] || 0), 0);
    // แถว/ลำดับคงที่ (เรียงตามขนาดรวมทุกหมวด) — เปลี่ยนหมวดแล้วกล่องไม่ย่อ/ขยาย ไม่สลับแถว
    const rows = r.agencies.slice().sort((x, y) => y.total - x.total).map(a => ({ a, t: all ? Number(a.total) : selTotal(a) }));
    const max = Math.max(1, ...rows.map(x => x.t));
    const catSum = k => r.agencies.reduce((s, a) => s + Number(a.cats[k] || 0), 0);
    const sum = all ? r.agencies.reduce((s, a) => s + Number(a.total), 0) + r.other.bytes : cats.reduce((s, c) => s + catSum(c[0]), 0);
    const legend = CAT.map(c => {
      const on = stOn.has(c[0]);
      return `<button type="button" data-cat="${c[0]}" title="กดเพื่อ${on ? 'ซ่อน' : 'แสดง'} · ดับเบิลคลิกเพื่อดูหมวดนี้หมวดเดียว" class="inline-flex items-center gap-1.5 h-7 px-2.5 rounded-lg border text-[11.5px] select-none transition ${on ? 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50' : 'border-dashed border-slate-200 bg-slate-50 text-slate-400 line-through'}">
        <span class="w-2.5 h-2.5 rounded-sm" style="background:${on ? c[2] : '#cbd5e1'}"></span>${c[1]} <b class="font-semibold ${on ? 'text-slate-500' : ''}">${size(catSum(c[0]))}</b></button>`;
    }).join('');
    const pct = (v, t) => t ? Math.round(v / t * 100) : 0;
    $('sh-storage').innerHTML = `<div class="flex flex-wrap items-center gap-2 mb-1.5"><span class="text-[12.5px] font-bold text-slate-700 mr-1 min-w-[11rem]">${all ? 'รวมทั้งหมด' : 'รวมที่เลือก'} ${size(sum)}</span>${legend}</div>
      <div class="flex items-start gap-3 text-[11px] text-slate-400 mb-2 min-h-[20px]"><span class="flex-1">กดที่ชื่อหมวดเพื่อซ่อน/แสดง · ดับเบิลคลิกเพื่อดูหมวดเดียว — แท่งจะขยายตามหมวดที่เลือก</span>
        <button type="button" data-cat="*" class="flex-none font-bold text-sky-600 hover:underline ${all ? 'invisible' : ''}">แสดงทั้งหมด</button></div>
      <div class="flex flex-col divide-y divide-slate-100">${rows.map(({ a, t }) => `<div class="py-2 grid grid-cols-[minmax(0,1fr)_auto] sm:grid-cols-[minmax(0,16rem)_minmax(0,1fr)_7rem] items-center gap-x-4 gap-y-1">
        <div class="min-w-0"><div class="text-[12.5px] font-semibold text-slate-700 truncate" title="${esc(a.name)}">${esc(a.name)}</div><div class="text-[11px] text-slate-400">${esc(a.code || '')} · ${nf(a.files)} ไฟล์</div></div>
        <div class="order-3 sm:order-none col-span-2 sm:col-span-1 min-w-0">
          <div class="h-2.5 rounded-full bg-slate-100 overflow-hidden flex">${cats.map(c => a.cats[c[0]] ? `<div title="${c[1]} ${size(a.cats[c[0]])}" style="width:${(a.cats[c[0]] / max * 100).toFixed(2)}%;background:${c[2]}"></div>` : '').join('')}</div>
          <div class="flex gap-x-3 mt-1 h-4 overflow-hidden whitespace-nowrap text-[10.5px] text-slate-400">${cats.filter(c => a.cats[c[0]]).map(c => `<span class="inline-flex items-center gap-1"><span class="w-1.5 h-1.5 rounded-full" style="background:${c[2]}"></span>${c[1]} ${size(a.cats[c[0]])}${cats.length > 1 ? ` <span class="text-slate-300">${pct(a.cats[c[0]], t)}%</span>` : ''}</span>`).join('')}</div></div>
        <div class="text-right text-[12.5px] font-bold ${t ? 'text-slate-700' : 'text-slate-300'}">${t ? size(t) : '-'}</div></div>`).join('')}
        ${r.other.files ? `<div class="py-2 flex ${all ? '' : 'opacity-40'} items-center justify-between text-[12px] text-slate-500"><span>ไฟล์อื่นที่ไม่ระบุหน่วยงาน (${nf(r.other.files)} ไฟล์)</span><b class="text-slate-600">${size(r.other.bytes)}</b></div>` : ''}
        ${!rows.length && !r.other.files ? '<div class="py-6 text-center">ยังไม่มีไฟล์แนบ</div>' : ''}</div>`;
  }
  let stClickT = null;
  $('sh-storage').addEventListener('click', e => {
    const b = e.target.closest('[data-cat]'); if (!b) return;
    const k = b.dataset.cat;
    if (k === '*') { CAT.forEach(c => stOn.add(c[0])); renderStorage(); return; }
    clearTimeout(stClickT);   // รอแยกคลิกเดียว/ดับเบิลคลิก
    stClickT = setTimeout(() => { stOn.has(k) ? stOn.delete(k) : stOn.add(k); renderStorage(); }, 220);
  });
  $('sh-storage').addEventListener('dblclick', e => {
    const b = e.target.closest('[data-cat]'); if (!b || b.dataset.cat === '*') return;
    clearTimeout(stClickT);
    stOn.clear(); stOn.add(b.dataset.cat); renderStorage();
  });

  window.shOpen = () => { if (!loaded) load(); };
  $('sh-reload').addEventListener('click', load);
  $('sh-storage-btn').addEventListener('click', loadStorage);
})();
</script>
<?php } ?>
</body>
</html>