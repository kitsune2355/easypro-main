<?php 
@session_start();
include "config_ctrl/connect.php";
include "config_ctrl/checksession.php";
ini_set('memory_limit', '300M');
ini_set('max_execution_time', 5000);
date_default_timezone_set('Asia/Bangkok');

if($_SESSION['session_time']!=""){
    $overtime=time()-$_SESSION['session_time'];
    if($overtime>3600){
        echo '<script language="javascript">
        alert("กรุณาล็อกอินเข้าสู่ระบบใหม่");
        window.location.href="config_ctrl/logout.php"
        </script>';
    }else{
        $_SESSION['session_time']=time();
    }
}

// main2.php สำหรับผู้ใช้งานทั่วไป (employer) และบัญชีที่เข้าผ่าน QR Code เท่านั้น — ระดับอื่นใช้ main.php
if (!ur_is_reporter()) {
    header("Location: main.php");
    exit();
}

/* =========================
   ดึง permission ตาม agency + role
========================= */
$rolePerms = array();

/*
  ปรับชื่อตัวแปร session ให้ตรงระบบจริง
  ตัวอย่างนี้สมมติว่ามี:
  - $sess_user_agency_es
  - $sess_user_role_es
*/

     $agId = (int)$sess_user_agency_es; 

    // สิทธิ์ "แจ้งซ่อม" ของผู้ใช้งานทั่วไป (role = employer · ตั้งที่หน้าหน่วยงาน agency.php)
    $rolePerms = array_values(array_intersect(ur_perms($connect, $agId, 'employer'), ur_employer_perm_keys()));   // แจ้งซ่อม / แชทงานซ่อม
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <script>
        // แถบเมนูด้านล่าง: มือถือ (<768px) และ iPad/แท็บเล็ตจอสัมผัส (≤1366px) — ตั้งก่อนแสดงผลกันหน้ากระพริบ (เหมือน main.php)
        (function () {
            var q = window.matchMedia('(max-width: 767px), (pointer: coarse) and (max-width: 1366px)');
            var set = function () { document.documentElement.classList.toggle('bn-mode', q.matches); };
            set();
            if (q.addEventListener) q.addEventListener('change', set); else if (q.addListener) q.addListener(set);
        })();
    </script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover"><!-- viewport-fit=cover ตั้งแต่แรก: iPhone วาดหน้าเต็มจอใต้แถบสถานะ/ขีดปุ่มโฮม (ตั้งทีหลังด้วย JS บางรุ่นไม่รับ => ขอบขาวบน-ล่าง) -->
    <script>/* iPhone/iPad: ไม่ซูมเองเวลาแตะช่องกรอก (หน้าใน iframe ซูมที่หน้านี้) · ยังถ่างนิ้วซูมได้ */(function(){var ios=/iPad|iPhone|iPod/.test(navigator.userAgent)||(navigator.platform==="MacIntel"&&navigator.maxTouchPoints>1);var m=document.querySelector('meta[name="viewport"]');if(ios&&m&&!/maximum-scale/.test(m.content))m.content+=", maximum-scale=1";})();</script>
    <title>EasyPro</title>
    <script>
        // ขนาดตัวอักษรที่บันทึกไว้ในเครื่อง (เมนู การแสดงผล — display_settings.php เรียก applyFontScale) — ใช้ก่อนวาดหน้า · เหมือน main.php
        window.FONT_SCALE_KEY = 'easypro_font_scale';
        // ขยายด้วยการซูมทั้งหน้า => จอแคบซูมมากเกินจะเหลือพื้นที่จริงน้อยกว่าที่หน้าออกแบบไว้ (ของล้นจอ)
        //  เพดาน = ให้พื้นที่หลังซูมกว้างอย่างน้อย 320px (จอ 360 => 110% · 390 => 120% · 430 => 130% · แท็บเล็ต/คอม 150%)
        //  ค่าที่ผู้ใช้เลือกเก็บไว้ตามเดิม ใช้จริง = ไม่เกินเพดานของจอขณะนั้น (หมุนจอ/จอใหญ่ขึ้น => ได้ขนาดที่เลือก)
        window.fontScaleCap = function () {
            const w = Math.min(window.innerWidth || 9999, (window.screen && screen.width) || 9999);
            return Math.max(1, Math.min(1.5, Math.floor(w / 320 / 0.05 + 1e-6) * 0.05));
        };
        window.applyFontScale = function (z) {
            z = Math.min(1.5, Math.max(0.8, parseFloat(z) || 1));
            try { localStorage.setItem(window.FONT_SCALE_KEY, String(z)); } catch (e) {}
            const eff = Math.round(Math.min(z, window.fontScaleCap()) * 100) / 100;
            const h = document.documentElement;
            h.style.setProperty('--fs', eff);
            h.classList.toggle('fs-scaled', eff !== 1);
            return eff;
        };
        (function () {
            const saved = function () { let z = 1; try { z = parseFloat(localStorage.getItem(window.FONT_SCALE_KEY)) || 1; } catch (e) {} return z; };
            if (saved() !== 1) window.applyFontScale(saved());
            let t = 0;
            window.addEventListener('resize', function () { clearTimeout(t); t = setTimeout(function () { if (saved() !== 1) window.applyFontScale(saved()); }, 150); });
        })();
    </script>
    <link rel="icon" type="image/png" href="logo-easypro-256.png?v=<?php echo (int)@filemtime(__DIR__ . '/logo-easypro-256.png'); ?>">
    <!-- <link rel="icon" type="image/png" href="../es/Pro_EP1.jpg"> -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/driver.js@1.0.1/dist/driver.css"/>
    <script src="https://cdn.jsdelivr.net/npm/driver.js@1.0.1/dist/driver.js.iife.js"></script>
    <script src="js/tour-guide.js" defer></script>
    <script src="https://unpkg.com/lucide@1.94.0/dist/umd/lucide.min.js"></script>
    <script src="https://cdn.tailwindcss.com/3.4.17"></script>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0,0&icon_names=alternate_email,chevron_left,chevron_right,close,corporate_fare,done_all,expand_more,install_mobile,lock_reset,logout,menu,notifications,notifications_active,notifications_off,person,visibility&display=block" />
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        prompt: ['Prompt', 'sans-serif'],
                    },
                    colors: {
                        'easy-primary': '#006b9f',
                        'easy-secondary': ' #004a6f ',
                    }
                }
            }
        }
    </script>

    <style>
        body {
            font-family: 'Prompt', sans-serif;
            font-size: 14px;
        }
        .bg-overlay {
            background: linear-gradient(rgba(0, 74, 111, 0.6), rgba(0, 42, 63, 0.7)), 
                        url('bg_easypro1.jpg');
            background-size: cover;
            background-position: center;
        }
        .glass-card {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.3);
        }
        .glass-card-loading {
            background: rgba(255, 255, 255, 1);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .sidebar-transition {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        .sidebar-expanded { width: 240px; }
        .sidebar-collapsed { width: 70px; }

        /* มือถือ/แท็บเล็ต: กรอบหลักสูงเท่าพื้นที่ที่มองเห็นจริง (100dvh — ไม่รวมแถบเครื่องมือของเบราว์เซอร์) แล้วให้ iframe กินพื้นที่ที่เหลือ
           แถบเมนูล่างจึงอยู่ขอบล่างจอพอดีทุกรุ่น (เดิมกรอบเนื้อหาสูงตายตัว 80vh — จอสูงแถบลอย / จอเตี้ยแถบเลยจอ) · เหมือน main.php */
        @media (max-width: 1024px) {
            body {
                min-height: 0 !important;
                height: 100vh;
                height: 100dvh;
            }

            main,
            #sidebar {
                height: 100vh !important;
                height: 100dvh !important;
            }

            .flex-1.px-3.pb-3 {
                min-height: 0;
            }
        }

        @media (max-width: 766px) {
            .sidebar-mobile-hidden {
                transform: translateX(-100%);
            }
            .sidebar-mobile-hidden #mobile-logout-btn {
                display: none !important;
            }
            .sidebar-mobile-visible {
                transform: translateX(0);
                width: 280px !important;
                height: 100dvh !important; 
                display: flex;
                flex-direction: column;
            }
            .sidebar-mobile-visible #mobile-logout-btn {
                display: block !important;
            }
            #toggle-btn { display: none !important; }
            #mobile-close-btn { display: none; }
            .sidebar-mobile-visible #mobile-close-btn { display: block; }
            #sidebar {
                overflow-y: auto;
                height: 100%;
            }
        }
        
        @media (min-width: 769px) {
            #mobile-close-btn { display: none !important; }
        }

        .material-symbols-rounded {
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
            font-size: 22px;
        }
        
        #content-iframe {
            width: 100%;
            height: 100%;
            border: none;
        }

        /* ===== ขนาดตัวอักษรทั้งโปรแกรม (เมนู การแสดงผล) — --fs = ตัวคูณ (1 = ปกติ) · เหมือน main.php =====
           หน้าใน iframe ขยายด้วย transform แล้วลดขนาดกรอบลงตามสัดส่วน · แถบด้านบน/เมนูซ้ายใช้ zoom */
        html.fs-scaled .sidebar-expanded { width: calc(240px * var(--fs)); }
        html.fs-scaled .sidebar-collapsed { width: calc(70px * var(--fs)); }
        html.fs-scaled #sidebar > :not(#toggle-btn), html.fs-scaled main > header { zoom: var(--fs); }
        html.fs-scaled #content-iframe { transform-origin: 0 0; transform: scale(var(--fs)); width: calc(100% / var(--fs)) !important; height: calc(100% / var(--fs)) !important; }
        /* หน้าใน iframe ขอแสดงเต็มจอชั่วคราว (ภาพขยายในคู่มือ) — setFrameMax() */
        html.frame-max #content-iframe { position: fixed !important; inset: 0 !important; width: 100vw !important; height: 100vh !important; height: 100dvh !important; z-index: 2147483000; border-radius: 0; }
        html.frame-max.fs-scaled #content-iframe { width: calc(100vw / var(--fs)) !important; height: calc(100dvh / var(--fs)) !important; }
        html.frame-max :has(> #content-iframe) { backdrop-filter: none !important; -webkit-backdrop-filter: none !important; }

        /* ===== มือถือ: แถบเมนูด้านล่าง (bottom navigation) — ชุดเดียวกับ main.php ===== */
        #bottom-nav { display: none; }
        html.bn-mode #sidebar, html.bn-mode #sidebar-backdrop, html.bn-mode #toggle-btn { display: none !important; }
        html.bn-mode #mobile-toggle { display: none !important; }    /* ใช้แถบล่างแทนปุ่ม ☰ */
        html.bn-mode #app-footer { display: none !important; }
        html.bn-mode #bottom-nav {
            display: grid; grid-auto-flow: column; grid-auto-columns: minmax(0, 120px); justify-content: center;
            align-items: end; flex-shrink: 0; position: relative; z-index: 20;
            background: rgba(255, 255, 255, .97); -webkit-backdrop-filter: blur(12px); backdrop-filter: blur(12px);
            border-top: 1px solid rgba(15, 23, 42, .08);
            box-shadow: 0 -6px 20px rgba(15, 23, 42, .12);
            padding: 4px 4px calc(4px + env(safe-area-inset-bottom));
        }
        /* มือถือ: แตะชื่อผู้ใช้มุมขวาบน => แผ่นบัญชี (ติดตั้งแอป / ออกจากระบบ) แทนปุ่ม "เมนู" ในแถบล่าง */
        .uc-more { display: none; }
        html.bn-mode #user-chip { cursor: pointer; -webkit-tap-highlight-color: transparent; }
        html.bn-mode #user-chip .uc-more { display: inline-block; }
        html.bn-mode #bottom-nav.kb-open { display: none; }          /* คีย์บอร์ดเปิด => ซ่อน ไม่บังช่องกรอก */
        html.bn-mode .content-wrap-m { padding-bottom: 8px !important; }
        @media (min-width: 768px) {
            html.bn-mode .bn-item { font-size: 12px; }
            html.bn-mode #more-sheet .ms-panel { max-width: 600px; margin: 0 auto; }
        }
        .bn-item {
            display: flex; flex-direction: column; align-items: center; justify-content: flex-end; gap: 2px;
            min-height: 52px; padding: 4px 2px; border-radius: 12px; color: #64748b;
            font-size: 10.5px; font-weight: 500; line-height: 1.2; position: relative;
            -webkit-tap-highlight-color: transparent; transition: color .15s;
        }
        .bn-item .bn-ico { width: 44px; height: 28px; border-radius: 999px; display: flex; align-items: center; justify-content: center; transition: background .2s; }
        .bn-item .bn-ico svg { width: 21px; height: 21px; }
        .bn-item.active { color: #005a87; font-weight: 600; }
        .bn-badge { position: absolute; top: -4px; right: 2px; min-width: 18px; height: 18px; padding: 0 5px; border-radius: 999px; background: #f43f5e; color: #fff; font-size: 10px; font-weight: 700; line-height: 18px; text-align: center; box-shadow: 0 0 0 2px #fff; }
        .bn-item.active .bn-ico { background: #e0f2fe; }
        .bn-item:active .bn-ico { transform: scale(.92); }
        .bn-label { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .bn-main .bn-ico {
            width: 52px; height: 52px; margin-top: -24px; color: #fff;
            background: linear-gradient(135deg, #0ea5e9, #005a87);
            box-shadow: 0 6px 16px rgba(0, 90, 135, .4); border: 4px solid #fff;
        }
        .bn-main .bn-ico svg { width: 24px; height: 24px; }
        .bn-main.active .bn-ico { background: linear-gradient(135deg, #0284c7, #004a6f); }
        /* แผ่นเมนูเพิ่มเติม (bottom sheet) */
        #more-sheet { position: fixed; inset: 0; z-index: 9999; visibility: hidden; }   /* เหนือแถบ "เปิดการแจ้งเตือน" (9995) */
        #more-sheet.open { visibility: visible; }
        #more-sheet .ms-backdrop { position: absolute; inset: 0; background: rgba(15, 23, 42, .45); opacity: 0; transition: opacity .25s; }
        #more-sheet.open .ms-backdrop { opacity: 1; }
        #more-sheet .ms-panel {
            position: absolute; left: 0; right: 0; bottom: 0; max-height: 85dvh; overflow-y: auto;
            background: #fff; border-radius: 22px 22px 0 0; transform: translateY(100%);
            transition: transform .28s cubic-bezier(.2, .8, .2, 1);
            padding: 8px 16px calc(16px + env(safe-area-inset-bottom));
        }
        #more-sheet.open .ms-panel { transform: translateY(0); }
        .ms-tile { display: flex; flex-direction: column; align-items: center; gap: 6px; padding: 10px 4px; border-radius: 14px; color: #334155; font-size: 11.5px; text-align: center; line-height: 1.25; }
        .ms-tile .ms-ico { width: 46px; height: 46px; border-radius: 14px; background: #f1f5f9; color: #005a87; display: flex; align-items: center; justify-content: center; }
        .ms-tile .ms-ico svg { width: 22px; height: 22px; }
        .ms-tile.active .ms-ico { background: #005a87; color: #fff; }
        .ms-tile:active { background: #f8fafc; }
        /* สแกน QR เครื่องจักร (ปุ่มในแถบล่าง) => แจ้งซ่อมเครื่องนั้น · เหนือแผ่นเมนู/แถบแจ้งเตือน */
        #qr-scan { position: fixed; inset: 0; z-index: 10000; background: #0f172a; display: none; flex-direction: column; }
        #qr-scan.open { display: flex; }
        #qr-reader { flex: 1; min-height: 0; display: flex; align-items: center; justify-content: center; overflow: hidden; }
        #qr-reader video { width: 100% !important; height: 100% !important; object-fit: cover; }
        #more-grid.hidden + div { border-top: 0; margin-top: 0; padding-top: 4px; }   /* ไม่มีเมนูเพิ่ม => ไม่ให้เส้นคั่นซ้อน 2 เส้น */
    </style>
<?php $pwaPush = true; include __DIR__ . "/config_ctrl/pwa_head.php"; /* PWA: ติดตั้งเป็นแอป + แจ้งเตือน */ ?>
</head>
<body class="bg-overlay flex min-h-screen overflow-hidden">
<?php include __DIR__ . "/config_ctrl/view_as_bar.php"; /* Super Admin ดูในมุมมองผู้ใช้ (อ่านอย่างเดียว) */ ?>

<?php
$needAgencyPopup = 0;
if (isset($_SESSION['sess_user_level_es']) && ($_SESSION['sess_user_level_es'] == 'super_admin' || $_SESSION['sess_user_level_es_check'] == '1')) {
    if($sess_user_agency_es == '0'){
        $needAgencyPopup = 1;
    }
} 
?>

<?php if (isset($_SESSION['sess_user_level_es']) && ($_SESSION['sess_user_level_es'] == 'super_admin' || $_SESSION['sess_user_level_es_check'] == '1')) { ?>
<div id="agencyModal" class="fixed inset-0 z-[9999] hidden items-center justify-center p-0 md:p-4 backdrop-blur-md bg-black/40 transition-all duration-300">
  
  <div class="relative w-full h-full md:h-auto md:max-w-[800px] bg-white rounded-none md:rounded-[24px] shadow-[0_20px_50px_rgba(0,0,0,0.15)] border-0 md:border border-gray-100 overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
    
    <div class="flex items-center justify-between px-6 py-4 md:px-8 md:py-6 bg-gradient-to-r from-easy-primary to-easy-primary/80 text-white shrink-0">
      <div>
        <h2 class="text-xl font-bold tracking-tight">เลือกหน่วยงาน</h2>
        <p class="text-white/70 text-xs font-light mt-0.5">Select your company to proceed</p>
      </div>
      <button id="btnAddAgency" class="group flex items-center gap-2 bg-white/10 hover:bg-white/20 border border-white/20 px-4 py-2 rounded-full transition-all text-sm font-medium">
        <i data-lucide="plus" class="w-4 h-4"></i>
        <span class="hidden sm:inline">เพิ่มหน่วยงานใหม่</span>
        <span class="sm:hidden">เพิ่ม</span>
      </button>
    </div>

    <div class="flex-1 flex flex-col p-4 md:p-8 overflow-hidden">
      
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4 md:mb-6 shrink-0">
        <div class="relative group">
          <label class="text-[10px] uppercase font-bold text-gray-400 mb-1 ml-1 block">Company Code</label>
          <input id="fCode" class="w-full bg-gray-50 border-2 border-gray-100 rounded-xl px-4 py-3 text-sm focus:bg-white focus:border-easy-primary focus:ring-4 focus:ring-easy-primary/10 outline-none transition-all placeholder:text-gray-300" placeholder="e.g. AG001">
        </div>
        <div class="relative group">
          <label class="text-[10px] uppercase font-bold text-gray-400 mb-1 ml-1 block">Company Name</label>
          <input id="fName" class="w-full bg-gray-50 border-2 border-gray-100 rounded-xl px-4 py-3 text-sm focus:bg-white focus:border-easy-primary focus:ring-4 focus:ring-easy-primary/10 outline-none transition-all placeholder:text-gray-300" placeholder="e.g. Global Logistics Co.">
        </div>
      </div>

      <div class="flex-1 bg-gray-50/50 rounded-2xl border border-gray-100 overflow-hidden shadow-inner flex flex-col min-h-0">
        <div class="grid grid-cols-[80px_1fr] md:grid-cols-[120px_1fr] bg-white border-b px-4 md:px-6 py-4 text-[11px] uppercase tracking-widest font-black text-gray-400 shrink-0">
          <div>Code</div>
          <div>Company Name</div>
        </div>
        
        <div class="flex-1 overflow-y-auto bg-white"> 
          <table class="w-full text-left border-collapse">
            <tbody id="agencyTbody" class="divide-y divide-gray-100">
              <tr>
                <td class="px-4 md:px-6 py-4 text-sm text-gray-400" colspan="2">กำลังโหลดข้อมูล...</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
      
      <div class="flex items-center justify-between pt-3 pb-1 md:py-3 text-sm shrink-0">
        <div class="text-gray-500 text-xs md:text-sm">
          แสดง <span id="startRange">1</span> - <span id="endRange">10</span> จาก <span id="totalItems">0</span>
        </div>
        <div class="flex gap-2">
          <button id="prevPage" class="p-2 rounded-lg hover:bg-gray-100 disabled:opacity-30 transition-colors">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" /></svg>
          </button>
          <div id="pageNumbers" class="flex gap-1"></div>
          <button id="nextPage" class="p-2 rounded-lg hover:bg-gray-100 disabled:opacity-30 transition-colors">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
          </button>
        </div>
      </div>

      <div class="flex flex-col md:flex-row items-center justify-between mt-4 md:mt-8 gap-4 shrink-0">
        <div class="hidden md:flex items-center gap-2 text-amber-600 bg-amber-50 px-3 py-1.5 rounded-lg border border-amber-100">
          <i data-lucide="triangle-alert" class="w-4 h-4"></i>
          <span class="text-[11px] font-medium">โปรดเลือกหน่วยงานเพื่อเริ่มใช้งานระบบ</span>
        </div>
        
        <div class="flex gap-3 w-full md:w-auto">
          <button id="btnSelectAgency" 
                  disabled
                  class="flex-1 md:flex-none bg-easy-primary text-white px-10 py-3 rounded-xl font-bold shadow-lg shadow-easy-primary/25 disabled:opacity-40 disabled:shadow-none transition-all active:scale-95">
            ยืนยัน
          </button>
        </div>
      </div>

    </div>
  </div>
  
</div>
<?php } ?>

<div id="sidebar-backdrop" class="fixed inset-0 bg-black/50 z-20 hidden md:hidden transition-opacity duration-300 opacity-0"></div>

<aside id="sidebar" class="sidebar-transition sidebar-expanded fixed md:relative h-screen bg-easy-secondary/95 backdrop-blur-md text-white flex flex-col shadow-2xl z-30 sidebar-mobile-hidden md:sidebar-expanded">
    
    <button id="toggle-btn" class="hidden md:flex absolute -right-3 top-8 bg-easy-primary text-white w-6 h-6 rounded-full items-center justify-center border-2 border-white hover:bg-white hover:text-easy-primary shadow-lg transition-all z-50">
        <span id="toggle-icon" class="material-symbols-rounded !text-[14px]">chevron_left</span>
    </button>

    <div class="px-4 py-3 flex items-center gap-3 border-b border-white/10 cursor-pointer">
        <div class="bg-white rounded-lg flex items-center justify-center shadow-md overflow-hidden w-10 h-10 shrink-0" onClick="navigate('maintenance_request.php')" title="แจ้งซ่อม">
            <!-- <img src="../es/Pro_EP1.jpg" alt="logo" class="w-full h-full object-contain" /> -->
             <img src="logo-easypro-256.png" alt="logo" class="w-full h-full object-contain" />
        </div>
        <span id="logo-text" class="sidebar-text font-bold text-lg tracking-tight whitespace-nowrap overflow-hidden transition-all duration-300" onClick="navigate('maintenance_request.php')">
            EasyPro
        </span>
        <button id="mobile-close-btn" class="ml-auto p-1 hover:bg-white/10 rounded-full transition-colors">
            <span class="material-symbols-rounded">close</span>
        </button>
    </div>

    <nav id="menu-container" class="sidebar-nav flex-1 mt-4 px-2.5 space-y-1 overflow-y-auto overflow-x-hidden">
    </nav>

    <div id="mobile-logout-btn" class="p-3 border-t border-white/10 mt-auto">
        <a href="install.php" id="install-app-link" class="w-full flex items-center gap-3 p-2.5 mb-1 rounded-lg text-white/80 hover:bg-white/10 hover:text-white transition-all text-sm">
            <span class="material-symbols-rounded min-w-[24px] text-center">install_mobile</span>
            <span class="sidebar-text whitespace-nowrap transition-all duration-300">ติดตั้งแอปบนมือถือ</span>
        </a>
        <?php if (empty($_SESSION['is_qr_user'])): ?>
        <button type="button" id="side-change-password" class="w-full flex items-center gap-3 p-2.5 mb-1 rounded-lg text-white/80 hover:bg-white/10 hover:text-white transition-all text-sm">
            <span class="material-symbols-rounded min-w-[24px] text-center">lock_reset</span>
            <span class="sidebar-text whitespace-nowrap transition-all duration-300">เปลี่ยนรหัสผ่าน</span>
        </button>
        <button type="button" id="side-email" class="w-full flex items-center gap-3 p-2.5 mb-1 rounded-lg text-white/80 hover:bg-white/10 hover:text-white transition-all text-sm">
            <span class="material-symbols-rounded min-w-[24px] text-center">alternate_email</span>
            <span class="sidebar-text whitespace-nowrap transition-all duration-300">อีเมลสำหรับลืมรหัสผ่าน</span>
        </button>
        <?php endif; ?>
        <button id="logout-btn" onClick="window.location.href='config_ctrl/logout.php'" class="w-full flex items-center gap-3 p-2.5 rounded-lg text-red-300 hover:bg-red-500/70 hover:text-red-100 transition-all text-sm group">
            <span class="material-symbols-rounded min-w-[24px] text-center">logout</span>
            <span class="sidebar-text logout-label whitespace-nowrap transition-all duration-300">ออกจากระบบ</span>
        </button>
    </div>
</aside>

<main class="flex-1 flex flex-col h-screen overflow-hidden relative">
    <header class="flex items-center justify-between p-3 md:p-4 md:px-6 text-white shrink-0 relative z-10">
      <div class="flex items-center gap-2 md:gap-4 min-w-0">
          <button id="mobile-toggle" class="md:hidden p-2 hover:bg-white/10 rounded-lg shrink-0">
              <span class="material-symbols-rounded">menu</span>
          </button>
          <h3 id="page-title" class="text-base md:text-lg font-medium opacity-90 truncate transition-opacity duration-300">
              หน้าหลัก
          </h3>
      </div>

      <div class="flex items-center gap-1.5 md:gap-2 bg-black/20 p-1 pr-2 md:pr-3 rounded-full backdrop-blur-sm border border-white/10 max-w-[60%] md:max-w-none">
          
          <div id="agency-selector-trigger" 
              class="flex items-center gap-1.5 bg-white/10 px-2 md:px-3 py-1 rounded-full shrink min-w-0 lg:shrink-0
              <?php echo (isset($_SESSION['sess_user_level_es']) && $_SESSION['sess_user_level_es'] == 'super_admin') ? 'cursor-pointer hover:bg-white/20 transition-colors' : ''; ?>">
              <span class="material-symbols-rounded text-[18px] md:text-sm shrink-0">corporate_fare</span> 
              <p class="text-[11px] md:text-sm font-medium truncate max-w-[70px] md:max-w-[150px] lg:max-w-none">
                  <?php echo isset($sess_agency_name) ? $sess_agency_name : 'หน่วยงาน'; ?>
              </p>
          </div>

          <div id="user-chip" class="flex items-center gap-1.5 shrink-0" title="บัญชีผู้ใช้">
              <span class="material-symbols-rounded text-easy-primary bg-white rounded-full p-0.5 shrink-0" style="font-size: 18px;">
                  person
              </span>
              <p class="text-[11px] md:text-sm font-medium truncate max-w-[60px] md:max-w-[120px]">
                  <?php echo isset($sess_user_name) ? $sess_user_name : 'ผู้ใช้งาน'; ?>
              </p>
              <span class="uc-more material-symbols-rounded shrink-0 -ml-1" style="font-size: 18px;">expand_more</span>
          </div>
      </div>
  </header>

    <div class="flex-1 px-3 pb-3 md:px-5 md:pb-5 overflow-hidden content-wrap-m">
        <div class="glass-card-loading rounded-2xl h-full shadow-2xl overflow-hidden relative ิเ">
            <div id="iframe-loading" class="absolute inset-0 flex items-center justify-center bg-white/60 z-10 hidden">
                <div class="flex flex-col items-center gap-3">
                    <div class="animate-spin rounded-full h-10 w-10 border-4 border-easy-primary border-t-transparent"></div>
                    <p class="text-easy-secondary font-medium animate-pulse">กำลังโหลด...</p>
                </div>
            </div>
            <iframe id="content-iframe" name="mainFrame" class="w-full h-full" allowfullscreen></iframe>
        </div>
    </div>

    <div id="app-footer" class="flex justify-end items-center px-6 py-2 bg-easy-secondary/10 shrink-0">
        <a target="_blank" href="https://www.proactivemanagement.co.th/">
            <p class="text-[10px] md:text-xs font-medium text-white/80">PROACTIVE MANAGEMENT CO,.LTD</p>
        </a>
    </div>

    <!-- มือถือ: แถบเมนูด้านล่าง (สร้างจาก menuItems ตามสิทธิ์ ใน renderBottomNav) -->
    <nav id="bottom-nav" aria-label="เมนูหลัก"></nav>
</main>

<!-- สแกน QR เครื่องจักรของระบบ (ป้าย QR จาก machine_info_print.php) => หน้าแจ้งซ่อมที่เลือกเครื่อง + สถานที่ไว้ให้ -->
<div id="qr-scan" role="dialog" aria-label="สแกน QR เครื่องจักร">
    <div class="flex items-center gap-3 px-4 pt-[calc(12px+env(safe-area-inset-top))] pb-3 text-white">
        <button type="button" id="qr-close" class="w-10 h-10 rounded-full bg-white/10 flex items-center justify-center" aria-label="ปิด"><i data-lucide="x" class="w-5 h-5"></i></button>
        <div class="min-w-0"><div class="font-semibold">สแกน QR เครื่องจักร</div><div class="text-xs text-white/60">ส่องกล้องไปที่ป้าย QR บนเครื่อง เพื่อแจ้งซ่อมเครื่องนั้น</div></div>
    </div>
    <div id="qr-reader"></div>
    <div id="qr-msg" class="px-4 pt-3 pb-[calc(16px+env(safe-area-inset-bottom))] text-center text-sm text-white/80 min-h-[56px]"></div>
</div>

<!-- มือถือ: แผ่นเมนู (ปุ่ม "เมนู" ในแถบล่าง หรือแตะชื่อผู้ใช้มุมขวาบน) — คู่มือ / การแสดงผล / ติดตั้งแอป / ออกจากระบบ -->
<div id="more-sheet" aria-hidden="true">
    <div class="ms-backdrop" data-close-sheet></div>
    <div class="ms-panel" role="dialog" aria-label="เมนูทั้งหมด">
        <div class="w-10 h-1.5 rounded-full bg-slate-200 mx-auto mb-3"></div>
        <div class="flex items-center gap-3 pb-3 mb-2 border-b border-slate-100">
            <span class="material-symbols-rounded text-easy-primary bg-sky-50 rounded-full p-2" style="font-size:24px">person</span>
            <div class="min-w-0 flex-1">
                <p class="text-sm font-semibold text-slate-800 truncate"><?php echo isset($sess_user_name) ? htmlspecialchars($sess_user_name) : 'ผู้ใช้งาน'; ?></p>
                <p class="text-xs text-slate-400 truncate"><?php echo htmlspecialchars(isset($sess_agency_name) ? (string)$sess_agency_name : ''); ?></p>
            </div>
            <button type="button" class="p-2 rounded-full text-slate-400 hover:bg-slate-100" data-close-sheet aria-label="ปิด"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div id="more-grid" class="grid grid-cols-4 gap-1"></div>
        <div class="grid grid-cols-2 gap-2 mt-3 pt-3 border-t border-slate-100">
            <button type="button" onclick="window.easyTestPush && easyTestPush(this)" class="col-span-2 flex items-center justify-center gap-2 h-11 rounded-xl bg-sky-50 text-sky-700 text-sm font-medium"><span class="material-symbols-rounded text-[19px]">notifications_active</span><span data-label>ทดสอบแจ้งเตือน</span></button>
            <?php if (empty($_SESSION['is_qr_user'])): /* บัญชีของตัวเอง (ไม่ใช่ QR ที่ใช้ร่วมกัน) => เปลี่ยนรหัสผ่าน / อีเมลลืมรหัส (js/account.js) */ ?>
            <button type="button" id="ms-change-password" class="flex items-center justify-center gap-2 h-11 rounded-xl bg-slate-100 text-slate-700 text-sm font-medium"><span class="material-symbols-rounded text-[19px]">lock_reset</span>เปลี่ยนรหัสผ่าน</button>
            <button type="button" id="ms-email" class="flex items-center justify-center gap-2 h-11 rounded-xl bg-slate-100 text-slate-700 text-sm font-medium"><span class="material-symbols-rounded text-[19px]">alternate_email</span>อีเมลกู้รหัส</button>
            <?php endif; ?>
            <a href="install.php" class="flex items-center justify-center gap-2 h-11 rounded-xl bg-slate-100 text-slate-700 text-sm font-medium"><span class="material-symbols-rounded text-[19px]">install_mobile</span>ติดตั้งแอป</a>
            <button type="button" onclick="window.location.href='config_ctrl/logout.php'" class="flex items-center justify-center gap-2 h-11 rounded-xl bg-red-50 text-red-600 text-sm font-medium"><span class="material-symbols-rounded text-[19px]">logout</span>ออกจากระบบ</button>
        </div>
    </div>
</div>

<script src="js/account.js?v=<?php echo (int)@filemtime(__DIR__ . '/js/account.js'); ?>"></script>
<script>
const rolePerms = <?php echo json_encode($rolePerms); ?>;
const currentUserRole = '<?php echo $_SESSION['sess_user_level_es']; ?>';
const allMenuItems = [
    // { icon: 'layout-dashboard', label: 'หน้าหลัก', href: 'dashboard.php', perm: null },
    { icon: 'wrench', label: 'แจ้งซ่อม', href: 'maintenance_request.php', perm: 'repair_request' },
    { icon: 'list-checks', label: 'ติดตามงานแจ้งซ่อม', href: 'my_repairs.php', perm: 'repair_request' },   // งานที่แจ้งจากเครื่องนี้ (js/my_repairs.js)
    { icon: 'messages-square', label: 'แชท', href: 'my_chats.php', perm: 'repair_chat' },             // แชทกับช่าง (ตัวเลข = ข้อความที่ยังไม่อ่าน)
    { icon: 'book-open-check', label: 'คู่มือการใช้งาน', href: 'tutorial.php', perm: null },          // คู่มือสำหรับผู้แจ้ง (tutorial.php แสดงบทของผู้แจ้งเอง)
    { icon: 'type', label: 'การแสดงผล', href: 'display_settings.php', perm: null },                   // ขนาดตัวอักษร
    // { icon: 'clipboard-list', label: 'ข้อมูลแจ้งซ่อม', href: 'maintenance_info.php', perm: 'repair_data' },
    // { icon: 'gauge', label: 'ข้อมูลมิเตอร์', href: 'meter_info.php', perm: 'meter_data' },
    // { icon: 'drill', label: 'ข้อมูลอุปกรณ์เครื่องจักร', href: 'machine_info.php', perm: 'machine_data' },
    // { icon: 'package', label: 'จัดการสต็อก', href: 'stock.php', perm: 'stock_manage' },
    // { icon: 'notebook-pen', label: 'วางแผน PM', href: 'pm.php', perm: 'pm_plan' },
    // { icon: 'settings', label: 'ตั้งค่าข้อมูล', href: 'settings.php', roles: ['admin', 'super_admin'] }
];

const menuItems = allMenuItems.filter(function(item) {
    if (item.roles) {
        return item.roles.indexOf(currentUserRole) !== -1;
    }

    if (item.perm === null) {
        return true;
    }

    return rolePerms.indexOf(item.perm) !== -1;
});

const sidebar = document.getElementById('sidebar');
const iframe = document.getElementById('content-iframe');
window.setFrameMax = function (on) { document.documentElement.classList.toggle('frame-max', !!on); };   // คู่มือ: ภาพขยายเต็มจอ
iframe.addEventListener('load', () => window.setFrameMax(false));
const loader = document.getElementById('iframe-loading');
const backdrop = document.getElementById('sidebar-backdrop');
const toggleBtn = document.getElementById('toggle-btn');
const toggleIcon = document.getElementById('toggle-icon');
const mobileToggle = document.getElementById('mobile-toggle');
const mobileCloseBtn = document.getElementById('mobile-close-btn');
const pageTitle = document.getElementById('page-title');
const logoutBtn = document.getElementById('logout-btn');
const btnAddAgency = document.getElementById('btnAddAgency');

function initSidebarState() {
    if (window.innerWidth > 768) {
        const savedState = localStorage.getItem('easypro_sidebar_state');
        if (savedState === 'collapsed') {
            sidebar.classList.remove('sidebar-expanded');
            sidebar.classList.add('sidebar-collapsed');
            toggleIcon.textContent = 'chevron_right';
        } else {
            sidebar.classList.add('sidebar-expanded');
            sidebar.classList.remove('sidebar-collapsed');
            toggleIcon.textContent = 'chevron_left';
        }
    }
}

initSidebarState();

if (btnAddAgency) {
    btnAddAgency.addEventListener('click', function(e) {
        e.preventDefault();
        window.location.href = 'agency.php';
    });
}

// ===== ตัวเลขข้อความจากช่างที่ยังไม่อ่าน (เมนู "แชท" / แถบล่าง) — handle_chat_inbox.php?as=reporter · ทุก 30 วินาที (รับ Web Push อยู่ => เมื่อมี push / ทุก 3 นาที) =====
let chatUnread = 0;
function chatBadgeHtml(collapsed) {
    if (!chatUnread) return '';
    const n = chatUnread > 99 ? '99+' : chatUnread;
    return collapsed
        ? '<span class="absolute top-1 right-1 min-w-[16px] h-4 px-1 rounded-full bg-rose-500 text-white text-[10px] font-bold leading-4 text-center">' + n + '</span>'
        : '<span class="ml-auto min-w-[20px] h-5 px-1.5 rounded-full bg-rose-500 text-white text-[11px] font-bold leading-5 text-center">' + n + '</span>';
}
function currentHref() { const h = (window.location.hash || '').replace('#', '').split('?')[0]; return h || (menuItems[0] ? menuItems[0].href : ''); }
window.refreshChatBadge = function () {
    if (!menuItems.some(function (m) { return m.href === 'my_chats.php'; })) return;
    fetch('handle_chat_inbox.php?action=unread_total&as=reporter', { cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (j) {
        if (!j || !j.success || j.unread === chatUnread) return;
        chatUnread = j.unread;
        renderMenu(currentHref()); renderBottomNav(currentHref());
    }).catch(function () {});
};
setTimeout(window.refreshChatBadge, 1500);
// เครื่องนี้รับ Web Push อยู่ (js/push.js) => ข้อความแชทใหม่มี push สั่งอัปเดตทันที — ถามเองแค่ทุก 3 นาที (สำรอง)
let chatBadgeAt = Date.now();   // ตอนเปิดหน้าดึงไปแล้ว (setTimeout ด้านบน)
setInterval(function () {
    if (document.hidden) return;
    if (window.EasyPushOn && Date.now() - chatBadgeAt < 179000) return;
    chatBadgeAt = Date.now(); window.refreshChatBadge();
}, 30000);
document.addEventListener('visibilitychange', function () { if (!document.hidden) { chatBadgeAt = Date.now(); window.refreshChatBadge(); } });
window.addEventListener('easypro-push', function () { chatBadgeAt = Date.now(); window.refreshChatBadge(); });

function renderMenu(activeHref) {
    const container = document.getElementById('menu-container');
    const isDesktop = window.innerWidth > 768;
    const isCollapsed = sidebar.classList.contains('sidebar-collapsed');
    const logoText = document.getElementById('logo-text');
    const logoutLabel = document.querySelector('.logout-label');
    const mobileLogoutBtn = document.getElementById('mobile-logout-btn');
    
    const shouldCollapse = isDesktop && isCollapsed;
    
    if (shouldCollapse) {
        logoText.classList.add('hidden');
        logoutLabel.classList.add('hidden');
        logoutBtn.classList.add('justify-center');
        logoutBtn.classList.remove('justify-start');
    } else {
        logoText.classList.remove('hidden');
        logoutLabel.classList.remove('hidden');
        logoutBtn.classList.remove('justify-center');
        logoutBtn.classList.add('justify-start');
        mobileLogoutBtn.classList.remove('hidden');
    }

    if (!menuItems.length) {
        container.innerHTML = '<div class="text-white/70 text-sm px-3 py-3">ไม่พบเมนูที่มีสิทธิ์ใช้งาน</div>';
        return;
    }

    container.innerHTML = menuItems.map(function(item) {
        const isActive = item.href === activeHref;
        return '' +
        '<a href="#' + item.href + '" ' +
        'onclick="navigate(\'' + item.href + '\')" ' +
        'class="menu-link relative flex items-center gap-3 p-2.5 rounded-lg transition-all group ' + 
        (shouldCollapse ? 'justify-center' : 'justify-start') + ' ' + 
        (isActive ? 'bg-white/15 text-white shadow-sm ring-1 ring-white/20' : 'text-white/70 hover:bg-white/10 hover:text-white') + '">' +
            '<i data-lucide="' + item.icon + '" class="w-5 h-5 transition-all ' + 
            (shouldCollapse ? '' : 'min-w-[24px]') + ' ' + 
            (isActive ? 'text-white' : 'text-white/70 group-hover:text-white') + '"></i>' +
            '<span class="sidebar-text whitespace-nowrap transition-all duration-300 text-sm font-medium ' + 
            (shouldCollapse ? 'hidden' : 'block') + '">' + 
            item.label +
            '</span>' +
            (item.href === 'my_chats.php' ? chatBadgeHtml(shouldCollapse) : '') +
        '</a>';
    }).join('');

    if (window.lucide) {
        lucide.createIcons();
    }
}

// queryString (ไม่บังคับ) เช่น '?id=123' — หน้าแชทกด "ดูงาน" => my_repairs.php?id=
window.navigate = function(href, queryString) {
    if (!href) return;

    // --- ส่วนที่เพิ่มใหม่: ป้องกันการแก้ URL ---
    // ตรวจสอบว่า href ที่เข้ามา อยู่ในรายการเมนูที่ผ่านการกรองสิทธิ์ (menuItems) หรือไม่
    let selectedMenu = menuItems.find(function(m) { return m.href === href; });

    if (!selectedMenu) {
        // หากไม่มีสิทธิ์ หรือพิมพ์ URL หน้าที่ไม่มีอยู่จริง
        // ให้แจ้งเตือนและบังคับกลับไปหน้าแรกที่ผู้ใช้มีสิทธิ์เข้าถึงได้
        alert('คุณไม่มีสิทธิ์เข้าถึงหน้านี้ หรือหน้าดังกล่าวไม่มีอยู่จริง');
        const defaultHref = menuItems.length ? menuItems[0].href : '';
        
        if (!defaultHref) return; // ถ้าไม่มีสิทธิ์เลยสักหน้า ให้หยุดการทำงาน
        
        href = defaultHref;
        window.location.hash = href;
        selectedMenu = menuItems[0]; // กำหนดเมนูที่เลือกใหม่เป็นหน้าแรก
    }
    // -------------------------------------

    if (href !== 'pm.php') {
        localStorage.removeItem('activePMTab');
    }

    window.location.hash = href;

    if (selectedMenu && pageTitle) {
        pageTitle.style.opacity = '0';
        setTimeout(function() {
            pageTitle.textContent = selectedMenu.label;
            pageTitle.style.opacity = '0.9';
        }, 150);
    }

    if (queryString || iframe.src.indexOf(href) === -1) {
        loader.classList.remove('hidden');
        iframe.src = href + (queryString || '');
    }
    
    if (window.innerWidth <= 768) closeMobileSidebar();
    renderMenu(href);
    renderBottomNav(href);
};

// ===== มือถือ: แถบเมนูด้านล่าง (แบบเดียวกับ main.php) =====
// ติดตามงาน · แชท · [แจ้งซ่อม ตรงกลาง] · สแกน · เมนู (คู่มือ / การแสดงผล / บัญชี — แบบเดียวกับ main.php)
//  สแกน = ป้าย QR เครื่องจักร => หน้าแจ้งซ่อมที่เลือกเครื่องไว้ให้ (ผู้ใช้ main2 ไม่เปิดหน้าประวัติเครื่องจักร) · มีเฉพาะผู้ที่แจ้งซ่อมได้
const BN_MAIN = 'maintenance_request.php';
const BN_PRIORITY = ['my_repairs.php', 'my_chats.php'];          // ช่องก่อนปุ่มแจ้งซ่อม
const BN_SHORT = { 'my_repairs.php': 'ติดตามงาน' };
const MY_AG_ID = '<?php echo (int)$sess_user_agency_es; ?>';      // ป้าย QR ของหน่วยงานอื่น => ไม่เปิด

function bnEsc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

function renderBottomNav(activeHref) {
    const nav = document.getElementById('bottom-nav');
    if (!nav) return;
    const allowed = function (href) { return menuItems.some(function (m) { return m.href === href; }); };
    const item = function (href) { return menuItems.find(function (m) { return m.href === href; }); };
    const side = BN_PRIORITY.filter(allowed).slice(0, 2).map(item);
    const main = allowed(BN_MAIN) ? item(BN_MAIN) : null;
    const inBar = side.map(function (m) { return m.href; }).concat(main ? [main.href] : []);
    const rest = menuItems.filter(function (m) { return inBar.indexOf(m.href) === -1; });
    const btn = function (m, extra) {
        return '<a href="#' + m.href + '" onclick="navigate(\'' + m.href + '\'); return false;" class="bn-item ' + (extra || '') + (m.href === activeHref ? ' active' : '') + '"' + (m.href === activeHref ? ' aria-current="page"' : '') + '>' +
            '<span class="bn-ico"><i data-lucide="' + m.icon + '"></i></span><span class="bn-label">' + bnEsc(BN_SHORT[m.href] || m.label) + '</span></a>';
    };
    // แชท: ตัวเลขข้อความที่ยังไม่อ่าน
    const cell = function (m) {
        if (m.href !== 'my_chats.php') return btn(m);
        const n = chatUnread > 99 ? '99+' : chatUnread;
        return btn(m).replace('<span class="bn-ico">', '<span class="bn-ico relative">' + (chatUnread ? '<span class="bn-badge">' + n + '</span>' : ''));
    };
    const cells = side.map(cell);
    if (main) cells.push(btn(main, 'bn-main'));   // แจ้งซ่อมไว้ตรงกลาง
    if (main) cells.push('<button type="button" id="bn-scan" class="bn-item"><span class="bn-ico"><i data-lucide="scan-line"></i></span><span class="bn-label">สแกน</span></button>');
    const restActive = rest.some(function (m) { return m.href === activeHref; });
    cells.push('<button type="button" id="bn-more" class="bn-item' + (restActive ? ' active' : '') + '" aria-haspopup="dialog">' +
        '<span class="bn-ico"><i data-lucide="layout-grid"></i></span><span class="bn-label">เมนู</span></button>');
    nav.innerHTML = cells.join('');
    document.getElementById('bn-more').addEventListener('click', openMoreSheet);
    if (main) document.getElementById('bn-scan').addEventListener('click', openQrScan);

    const grid = document.getElementById('more-grid');
    grid.innerHTML = rest.map(function (m) {
        return '<a href="#' + m.href + '" onclick="closeMoreSheet(); navigate(\'' + m.href + '\'); return false;" class="ms-tile' + (m.href === activeHref ? ' active' : '') + '">' +
            '<span class="ms-ico"><i data-lucide="' + m.icon + '"></i></span><span>' + bnEsc(m.label) + '</span></a>';
    }).join('');
    grid.classList.toggle('hidden', !rest.length);
    if (window.lucide) lucide.createIcons();
}

function openMoreSheet() {
    const sh = document.getElementById('more-sheet');
    sh.classList.add('open'); sh.setAttribute('aria-hidden', 'false');
}
function closeMoreSheet() {
    const sh = document.getElementById('more-sheet');
    sh.classList.remove('open'); sh.setAttribute('aria-hidden', 'true');
}
window.closeMoreSheet = closeMoreSheet;
document.getElementById('user-chip').addEventListener('click', function () {
    if (document.documentElement.classList.contains('bn-mode')) openMoreSheet();
});
document.querySelectorAll('[data-close-sheet]').forEach(function (el) { el.addEventListener('click', closeMoreSheet); });
// บัญชีของฉัน (js/account.js): เปลี่ยนรหัสผ่าน / อีเมลสำหรับลืมรหัสผ่าน
[['ms-change-password', 'changePassword'], ['ms-email', 'editEmail'], ['side-change-password', 'changePassword'], ['side-email', 'editEmail']].forEach(function (p) {
    const b = document.getElementById(p[0]);
    if (b) b.addEventListener('click', function () { closeMoreSheet(); if (window.EasyAccount) EasyAccount[p[1]](); });
});
document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeMoreSheet(); closeQrScan(); } });

// ===== สแกน QR เครื่องจักร => แจ้งซ่อมเครื่องนั้น =====
//  ป้าย QR ของระบบ = .../machine_history_view.php?asset_id=รหัสเครื่อง&ag_id=หน่วยงาน
//  ถามตำแหน่งเครื่อง (handle_machine_info.php?action=get_public_history — ตัวเดียวกับหน้าประวัติเครื่อง) แล้วเปิดหน้าแจ้งซ่อมพร้อม
//  asset_code / area_id / ac_id / ar_id ให้หน้าแจ้งซ่อมเลือกสถานที่ + เครื่องให้เอง · กล้องใช้ได้เฉพาะ https (หรือ localhost)
let qrScanner = null;
function qrMsg(html) { document.getElementById('qr-msg').innerHTML = html; }
function loadQrLib() {
    if (window.Html5Qrcode) return Promise.resolve();
    return new Promise(function (res, rej) {
        const s = document.createElement('script');
        s.src = 'https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js';
        s.onload = res; s.onerror = rej;
        document.head.appendChild(s);
    });
}
function machineFromQr(text) {
    let u;
    try { u = new URL(String(text).trim(), window.location.href); } catch (e) { return null; }
    if (!/machine_history_view\.php$/i.test(u.pathname)) return null;
    const code = u.searchParams.get('asset_id') || u.searchParams.get('id');
    return code ? { code: code, ag: u.searchParams.get('ag_id') || '' } : null;
}
async function repairQueryFor(qr) {
    const url = new URL('handle_machine_info.php', window.location.href);
    url.searchParams.set('action', 'get_public_history');
    url.searchParams.set('asset_id', qr.code);
    url.searchParams.set('ag_id', MY_AG_ID);
    url.searchParams.set('per_page', 1);
    const json = await (await fetch(url.toString(), { cache: 'no-store' })).json();
    if (!json || !json.success || !json.data || !json.data.machine) return null;
    const m = json.data.machine, p = new URLSearchParams();
    p.set('asset_code', m.asset_id || qr.code);
    if (m.area_id) p.set('area_id', m.area_id);
    if (m.ac_id) p.set('ac_id', m.ac_id);
    if (m.ar_id) p.set('ar_id', m.ar_id);
    return { query: '?' + p.toString(), name: m.machine_name || m.asset_id || qr.code };
}
async function openQrScan() {
    const box = document.getElementById('qr-scan');
    box.classList.add('open');
    if (window.lucide) lucide.createIcons();
    qrMsg('กำลังเปิดกล้อง...');
    if (!window.isSecureContext) { qrMsg('เปิดกล้องไม่ได้ — ต้องเข้าเว็บผ่าน https'); return; }
    try { await loadQrLib(); } catch (e) { qrMsg('โหลดตัวสแกนไม่สำเร็จ ตรวจสอบอินเทอร์เน็ตแล้วลองใหม่'); return; }
    let busy = false;
    qrScanner = new Html5Qrcode('qr-reader');
    try {
        await qrScanner.start({ facingMode: 'environment' }, { fps: 10, qrbox: function (w, h) { const s = Math.floor(Math.min(w, h) * 0.7); return { width: s, height: s }; } },
            async function (text) {
                if (busy) return;
                const qr = machineFromQr(text);
                if (!qr) { qrMsg('<span class="text-amber-300">QR นี้ไม่ใช่ป้ายเครื่องจักรของระบบ</span>'); return; }
                if (qr.ag && String(qr.ag) !== String(MY_AG_ID)) { qrMsg('<span class="text-amber-300">ป้ายนี้เป็นเครื่องจักรของหน่วยงานอื่น</span>'); return; }
                busy = true;
                qrMsg('<span class="text-emerald-400">✓</span> พบป้ายเครื่องจักร กำลังเปิดหน้าแจ้งซ่อม...');
                let r = null;
                try { r = await repairQueryFor(qr); } catch (e) { r = null; }
                if (!r) { busy = false; qrMsg('<span class="text-amber-300">ไม่พบเครื่องจักรนี้ในหน่วยงานของคุณ</span>'); return; }
                await closeQrScan();
                navigate(BN_MAIN, r.query);
            });
        qrMsg('ส่องกล้องไปที่ป้าย QR บนเครื่องจักร');
    } catch (e) {
        qrMsg('เปิดกล้องไม่ได้ — อนุญาตให้เว็บใช้กล้องในการตั้งค่าเบราว์เซอร์แล้วลองใหม่');
    }
}
async function closeQrScan() {
    document.getElementById('qr-scan').classList.remove('open');
    if (qrScanner) {
        try { if (qrScanner.isScanning) await qrScanner.stop(); qrScanner.clear(); } catch (e) {}
        qrScanner = null;
    }
}
document.getElementById('qr-close').addEventListener('click', closeQrScan);

// คีย์บอร์ดบนมือถือเปิด (ความสูงจอที่มองเห็นลดลงมาก) => ซ่อนแถบล่าง ไม่ให้ดันขึ้นมาบังช่องกรอก
(function () {
    const vv = window.visualViewport;
    if (!vv) return;
    const base = { h: window.innerHeight };
    const check = function () {
        if (!document.documentElement.classList.contains('bn-mode')) return;
        if (vv.height > base.h) base.h = vv.height;
        // เฉพาะจอสัมผัส — PC ย่อหน้าต่างให้เตี้ยลงไม่ใช่แป้นพิมพ์เปิด
        const touch = window.matchMedia && matchMedia('(pointer: coarse)').matches;
        document.getElementById('bottom-nav').classList.toggle('kb-open', !!touch && vv.height < base.h * 0.75);
    };
    vv.addEventListener('resize', check);
    window.addEventListener('orientationchange', function () { setTimeout(function () { base.h = window.innerHeight; check(); }, 400); });
})();

if (toggleBtn) {
    toggleBtn.addEventListener('click', function() {
        if (sidebar.classList.contains('sidebar-expanded')) {
            sidebar.classList.remove('sidebar-expanded');
            sidebar.classList.add('sidebar-collapsed');
            toggleIcon.textContent = 'chevron_right';
            localStorage.setItem('easypro_sidebar_state', 'collapsed');
        } else {
            sidebar.classList.remove('sidebar-collapsed');
            sidebar.classList.add('sidebar-expanded');
            toggleIcon.textContent = 'chevron_left';
            localStorage.setItem('easypro_sidebar_state', 'expanded');
        }
        renderMenu((iframe.src.split('/').pop()) || (menuItems[0] ? menuItems[0].href : ''));
    });
}

function openMobileSidebar() {
    sidebar.classList.remove('sidebar-mobile-hidden');
    sidebar.classList.add('sidebar-mobile-visible');
    backdrop.classList.remove('hidden');
    setTimeout(function() {
        backdrop.classList.add('opacity-100');
    }, 10);
    document.body.style.overflow = 'hidden';
    renderMenu((iframe.src.split('/').pop()) || (menuItems[0] ? menuItems[0].href : ''));
}

function closeMobileSidebar() {
    sidebar.classList.remove('sidebar-mobile-visible');
    sidebar.classList.add('sidebar-mobile-hidden');
    backdrop.classList.remove('opacity-100');
    setTimeout(function() {
        backdrop.classList.add('hidden');
        document.body.style.overflow = '';
    }, 300);
}

if (mobileToggle) mobileToggle.addEventListener('click', openMobileSidebar);
if (mobileCloseBtn) mobileCloseBtn.addEventListener('click', closeMobileSidebar);
if (backdrop) backdrop.addEventListener('click', closeMobileSidebar);

window.addEventListener('resize', function() {
    const currentPath = (iframe.src.split('/').pop()) || (menuItems[0] ? menuItems[0].href : '');
    
    if (window.innerWidth > 768) {
        backdrop.classList.add('hidden');
        sidebar.classList.remove('sidebar-mobile-hidden', 'sidebar-mobile-visible');
        document.body.style.overflow = '';
        
        if (!sidebar.classList.contains('sidebar-collapsed') && !sidebar.classList.contains('sidebar-expanded')) {
            const savedState = localStorage.getItem('easypro_sidebar_state');
            if(savedState === 'collapsed'){
                sidebar.classList.add('sidebar-collapsed');
                toggleIcon.textContent = 'chevron_right';
            } else {
                sidebar.classList.add('sidebar-expanded');
                toggleIcon.textContent = 'chevron_left';
            }
        }
    } else {
        if (!sidebar.classList.contains('sidebar-mobile-visible')) {
            sidebar.classList.add('sidebar-mobile-hidden');
        }
    }
    renderMenu(currentPath);
});

iframe.onload = function() {
    loader.classList.add('hidden');
};

// #หน้า?query (เช่น แจ้งเตือน "มีหลายงานรอประเมิน" => #my_repairs.php?status=completed) => เปิดหน้าใน iframe พร้อม query
function navigateFromHash() {
    const hash = window.location.hash.replace('#', '');
    const q = hash.indexOf('?');
    const defaultHref = menuItems.length ? menuItems[0].href : '';
    if (q > 0) navigate(hash.slice(0, q), hash.slice(q));
    else navigate(hash || defaultHref);
}
window.onload = navigateFromHash;
// แอปเปิดค้างอยู่แล้วกดแจ้งเตือน (service worker เปลี่ยนแค่ #) => เปิดหน้านั้นด้วย · navigate() ตั้ง # เดิมซ้ำไม่โหลดใหม่
window.addEventListener('hashchange', function () { if (window.location.hash.indexOf('?') > 0) navigateFromHash(); });

const agencyTrigger = document.getElementById('agency-selector-trigger');
const isSuperAdmin = <?php echo (isset($_SESSION['sess_user_level_es']) && ($_SESSION['sess_user_level_es'] == 'super_admin' || $_SESSION['sess_user_level_es_check'] == '1')) ? 'true' : 'false'; ?>;

let agencyModalInited = false;

function showAgencyModal() {
    const modal = document.getElementById('agencyModal');
    if (!modal) return;

    modal.classList.remove('hidden');
    modal.classList.add('flex');
    document.body.style.overflow = 'hidden';
}

function hideAgencyModal() {
    const modal = document.getElementById('agencyModal');
    if (!modal) return;

    modal.classList.add('hidden');
    modal.classList.remove('flex');
    document.body.style.overflow = '';
}

async function initAgencyModalOnce() {
    const modal = document.getElementById('agencyModal');
    if (!modal || agencyModalInited) return;
    agencyModalInited = true;

    const tbody = document.getElementById('agencyTbody');
    const fCode = document.getElementById('fCode');
    const fName = document.getElementById('fName');
    const btnSelect = document.getElementById('btnSelectAgency');

    const prevPageBtn = document.getElementById('prevPage');
    const nextPageBtn = document.getElementById('nextPage');
    const pageNumbers = document.getElementById('pageNumbers');
    const startRange = document.getElementById('startRange');
    const endRange = document.getElementById('endRange');
    const totalItems = document.getElementById('totalItems');

    let allData = [];
    let filteredData = [];
    let currentPage = 1;
    const rowsPerPage = 10;
    let selectedId = null;

    function norm(s){ return (s || '').toString().toLowerCase().trim(); }

    function escapeHtml(str){
        return String(str || '')
            .replace(/&/g,'&amp;')
            .replace(/</g,'&lt;')
            .replace(/>/g,'&gt;')
            .replace(/"/g,'&quot;')
            .replace(/'/g,'&#039;');
    }

    function applyFilter() {
        const c = norm(fCode.value);
        const n = norm(fName.value);

        filteredData = allData.filter(function(x) {
            return (c === '' || norm(x.code).indexOf(c) !== -1) &&
                   (n === '' || norm(x.name).indexOf(n) !== -1);
        });

        currentPage = 1;
        selectedId = null;
        btnSelect.disabled = true;
        renderTable();
    }

    async function selectAgency(idOverride) {
        const agId = idOverride || selectedId;
        if (!agId) return;

        const fd = new FormData();
        fd.append('ag_id', String(agId));

        try {
            const res = await fetch('get_set_agency.php', {
                method: 'POST',
                body: fd,
                credentials: 'same-origin'
            });
            const json = await res.json();
            if (!json.ok) throw new Error(json.message || 'save_failed');

            hideAgencyModal();
            location.reload();
        } catch (err) {
            alert('บันทึกหน่วยงานไม่สำเร็จ: ' + err.message);
        }
    }

    function renderTable() {
        const totalPages = Math.ceil(filteredData.length / rowsPerPage) || 1;
        if (currentPage > totalPages) currentPage = totalPages;

        const start = (currentPage - 1) * rowsPerPage;
        const end = start + rowsPerPage;
        const items = filteredData.slice(start, end);

        if (!items.length) {
            tbody.innerHTML = '<tr><td colspan="2" class="px-6 py-4 text-sm text-gray-400">ไม่พบข้อมูลหน่วยงาน</td></tr>';
        } else {
            tbody.innerHTML = items.map(function(item) {
                return '' +
                '<tr class="agency-row hover:bg-easy-primary/5 cursor-pointer transition-colors group border-b border-gray-50 ' + 
                (selectedId === item.ag_id ? 'bg-easy-primary/10' : '') + '" data-id="' + item.ag_id + '">' +
                    '<td class="px-6 py-[13.5px] text-sm font-semibold text-gray-700">' + escapeHtml(item.code) + '</td>' +
                    '<td class="px-6 py-[13.5px] text-sm text-gray-600 group-hover:text-easy-primary">' + escapeHtml(item.name) +
                        (item.ended ? ' <span class="inline-flex items-center ml-1.5 px-2 py-0.5 rounded-full bg-red-50 border border-red-200 text-red-600 text-xs font-medium whitespace-nowrap align-middle">' + escapeHtml(item.ended) + '</span>' : '') + '</td>' +
                '</tr>';
            }).join('');
        }

        const rows = tbody.querySelectorAll('.agency-row');
        for (let i = 0; i < rows.length; i++) {
            rows[i].addEventListener('click', function() {
                selectedId = parseInt(this.getAttribute('data-id'), 10);
                btnSelect.disabled = false;
                renderTable();
            });

            rows[i].addEventListener('dblclick', function() {
                selectedId = parseInt(this.getAttribute('data-id'), 10);
                btnSelect.disabled = false;
                selectAgency(selectedId);
            });
        }

        totalItems.textContent = filteredData.length;
        startRange.textContent = filteredData.length ? (start + 1) : 0;
        endRange.textContent = Math.min(end, filteredData.length);

        prevPageBtn.disabled = currentPage === 1;
        nextPageBtn.disabled = currentPage === totalPages;

        pageNumbers.innerHTML = '';
        const maxShow = 5;
        let s = Math.max(1, currentPage - 2);
        let e = Math.min(totalPages, s + maxShow - 1);
        s = Math.max(1, e - maxShow + 1);

        for (let p = s; p <= e; p++) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'px-3 py-1 rounded-lg text-sm ' + (p === currentPage ? 'bg-easy-primary text-white' : 'hover:bg-gray-100 text-gray-700');
            btn.textContent = p;
            btn.addEventListener('click', function() {
                currentPage = p;
                renderTable();
            });
            pageNumbers.appendChild(btn);
        }
    }

    try {
        const res = await fetch('get_agency_list.php', { credentials: 'same-origin' });
        const json = await res.json();
        if (!json.ok) throw new Error(json.message || 'load_failed');

        allData = (json.data || []).map(function(x) {
            return {
                ag_id: parseInt(x.ag_id, 10),
                code: String(x.code || ''),
                name: String(x.name || ''),
                ended: String(x.ended || '')   // หมดสัญญา … (เฉพาะ super_admin เห็น) => ป้ายสีแดง
            };
        });

        filteredData = allData;
        renderTable();
    } catch (err) {
        alert('โหลดรายการหน่วยงานไม่สำเร็จ: ' + err.message);
        return;
    }

    fCode.addEventListener('input', applyFilter);
    fName.addEventListener('input', applyFilter);

    prevPageBtn.addEventListener('click', function() {
        if (currentPage > 1) {
            currentPage--;
            renderTable();
        }
    });

    nextPageBtn.addEventListener('click', function() {
        const totalPages = Math.ceil(filteredData.length / rowsPerPage) || 1;
        if (currentPage < totalPages) {
            currentPage++;
            renderTable();
        }
    });

    btnSelect.addEventListener('click', function() {
        selectAgency();
    });
}

if (isSuperAdmin && agencyTrigger) {
    agencyTrigger.addEventListener('click', async function() {
        await initAgencyModalOnce();
        showAgencyModal();
    });
}

// ===== ต่ออายุการใช้งานขณะเปิดหน้าค้างไว้ (handle_keepalive.php) =====
//  ทุก 5 นาทีขณะแท็บเปิดอยู่ + ทันทีที่กลับมาที่แท็บ (มือถือสลับแอป) — session หายจะสร้างคืนจาก token 30 วัน
(function () {
    let last = Date.now();
    const ping = () => {
        last = Date.now();
        fetch('handle_keepalive.php', { cache: 'no-store', credentials: 'same-origin' }).then(r => r.json()).then(r => {
            if (r && r.success && !r.logged_in) window.location.href = 'login.php';   // token หมดอายุ / ถูกยกเลิก
        }).catch(() => {});
    };
    setInterval(() => { if (document.visibilityState === 'visible') ping(); }, 5 * 60 * 1000);
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible' && Date.now() - last > 60 * 1000) ping(); });
})();

const needAgencyPopup = <?php echo ($needAgencyPopup == 1) ? 'true' : 'false'; ?>;
if (isSuperAdmin && needAgencyPopup) {
    (async function() {
        await initAgencyModalOnce();
        showAgencyModal();
    })();
}
</script>

<?php require_once __DIR__ . '/config_ctrl/app_version.php'; /* อัปโหลดไฟล์หน้าเว็บใหม่ => แอปโหลดหน้าใหม่เอง (js/app_update.js) */ ?>
<script>window.APP_VER = '<?php echo app_version(); ?>';</script>
<script src="js/app_update.js?v=<?php echo (int)@filemtime(__DIR__ . '/js/app_update.js'); ?>" defer></script>
</body>
</html>