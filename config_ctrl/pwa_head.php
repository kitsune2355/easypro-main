<?php
// config_ctrl/pwa_head.php — แท็ก PWA ใน <head> (manifest / ไอคอน / ลงทะเบียน service worker)
//  include ใน main.php, main2.php, login.php, install.php — path อ้างจากหน้าที่อยู่รากโปรเจกต์
$pwaV = @filemtime(dirname(__DIR__) . '/sw.js');
?>
    <link rel="manifest" href="manifest.php">
    <meta name="google" content="notranslate"><!-- ไม่แสดงไอคอน/แถบแปลภาษาของ Chrome (หน้าเป็นภาษาไทยอยู่แล้ว) -->
    <script>document.documentElement.setAttribute('translate', 'no');</script>
    <meta name="theme-color" content="#006B9F">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="EasyPro">
    <link rel="apple-touch-icon" href="img/pwa/apple-touch-icon.png">
    <?php if (!empty($pwaPush)) { /* หน้าที่ล็อกอินแล้ว (main / main2): แจ้งเตือน */ ?>
    <script src="js/push.js?v=<?php echo (int)@filemtime(dirname(__DIR__) . '/js/push.js'); ?>" defer></script>
    <?php } ?>
    <!-- มือถือ: ไม่ให้ซูม (จีบนิ้ว / แตะสองครั้ง / iOS ซูมเองตอนแตะช่องกรอก) + ไม่ให้ทั้งหน้าเลื่อนซ้าย-ขวา
         ใช้กับหน้าหลักและทุกหน้าที่เปิดในกรอบเนื้อหา (iframe ของ main / main2) — ตาราง/กราฟที่เลื่อนในกล่องของตัวเองยังเลื่อนได้ -->
    <style id="easypro-noscroll-x">
      html { touch-action: manipulation; -webkit-text-size-adjust: 100%; }
      html, body { overflow-x: hidden; overflow-x: clip; max-width: 100%; }
      /* ช่องกรอกที่ถูกเลื่อนขึ้นมาให้พ้นคีย์บอร์ด — เว้นระยะจากขอบล่างเล็กน้อย ไม่ชิดคีย์บอร์ดพอดี */
      input, textarea, select, [contenteditable] { scroll-margin-bottom: 14px; }
      /* หน้าโครงที่มีแถบเมนูล่าง (main / main2): สูงเท่าพื้นที่ที่มองเห็นจริง — --app-h = innerHeight (สำรองให้เบราว์เซอร์ที่ไม่รู้จัก 100dvh:
         iOS ก่อน 15.4 / Chrome Android ก่อน 108 ใช้ 100vh ที่รวมแถบเครื่องมือ ทำให้แถบล่างโดนบังหรือไม่ชิดขอบล่าง) */
      @media (max-width: 1024px) {
        /* พื้นหลังนอกตัวแอป (แถบสถานะ / ขีดปุ่มโฮม / ช่วงที่แถบเครื่องมือ Safari ยืดหด) เป็นสีน้ำเงินเข้มเดียวกับพื้นหลังแอป ไม่เป็นแถบขาว */
        html.bn-mode { background-color: #002a3f; }
        html.bn-mode body, html.bn-mode main, html.bn-mode #sidebar { height: var(--app-h, 100dvh) !important; min-height: 0 !important; }
        /* คีย์บอร์ดเปิด (html.kb-open): ทั้งแอปย่อลงเหลือเท่าพื้นที่เหนือคีย์บอร์ด (--app-h = visualViewport.height)
           ซ่อนหัวหน้าจอ ให้รายการข้อความ (เช่น แชท) เหลือที่มากที่สุดและยังเลื่อนดูข้อความก่อนหน้าได้
           iPhone เลื่อนจอที่มองเห็นลงเองตอนแตะช่องกรอก => เลื่อนตัวแอปตาม (--vv-top) ไม่ให้ส่วนบนหลุดจอ */
        html.bn-mode.kb-open main > header { display: none !important; }
        html.bn-mode.kb-open { overflow: hidden; }
        html.bn-mode.kb-open body { transform: translateY(var(--vv-top, 0px)); }
      }
      /* เปิดเป็นแอป (iPhone: แถบสถานะโปร่ง) — เว้นขอบบนไม่ให้หัวหน้าจอทับนาฬิกา · ขอบล่างของแถบเมนูใช้ env(safe-area-inset-bottom) อยู่แล้ว */
      @media (display-mode: standalone) {
        html.bn-mode main > header { padding-top: calc(.75rem + env(safe-area-inset-top)); }
      }
    </style>
    <script>
      (function () {
        // viewport-fit=cover: ให้ env(safe-area-inset-*) มีค่าจริงบน iPhone (ขีดปุ่มโฮม/รอยบาก) — แถบเมนูล่างชิดขอบล่างพอดี
        // interactive-widget=resizes-content: Chrome Android ย่อหน้าเว็บเมื่อคีย์บอร์ดเปิด (แทนการให้คีย์บอร์ดทับ)
        var VP = 'width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover, interactive-widget=resizes-content';
        var m = document.querySelector('meta[name="viewport"]');
        if (m) {
          if (!/maximum-scale/.test(m.content)) m.content = m.content.replace(/\s*$/, '') + ', maximum-scale=1.0, user-scalable=no';
          if (!/viewport-fit/.test(m.content)) m.content += ', viewport-fit=cover';
          if (!/interactive-widget/.test(m.content)) m.content += ', interactive-widget=resizes-content';
        } else { m = document.createElement('meta'); m.name = 'viewport'; m.content = VP; document.head.appendChild(m); }
        // ความสูงที่มองเห็นจริง (px) => --app-h — อัปเดตเมื่อหมุนจอ / แถบเครื่องมือเบราว์เซอร์ยืดหด / คีย์บอร์ดเปิด-ปิด
        //  ใช้ visualViewport (ไม่รวมส่วนที่คีย์บอร์ดบัง — iPhone ไม่ย่อ innerHeight ตอนคีย์บอร์ดเปิด)
        //  html.kb-open = คีย์บอร์ดเปิด (พื้นที่มองเห็นเหลือน้อยกว่า 75% ของความสูงเต็ม) — main / main2 ซ่อนแถบล่าง + หัวหน้าจอ
        var vv = window.visualViewport, root = document.documentElement, fullH = window.innerHeight, lastH = 0;
        function setAppH() {
          var h = vv ? vv.height : window.innerHeight;
          if (window.innerHeight > fullH) fullH = window.innerHeight;
          if (h > fullH) fullH = h;
          var kb = h < fullH * 0.75;
          if (kb && Math.round(h) !== lastH) revealSoon();   // คีย์บอร์ดเพิ่งเปิด / สูงขึ้น-ลง (ไม่ใช่แค่เลื่อนจอ)
          lastH = Math.round(h);
          root.classList.toggle('kb-open', kb);
          root.style.setProperty('--app-h', Math.round(h) + 'px');
          root.style.setProperty('--vv-top', (kb && vv ? Math.max(0, Math.round(vv.offsetTop)) : 0) + 'px');
        }
        // คีย์บอร์ดเปิด => เลื่อนช่องที่กำลังพิมพ์ (ในหน้านี้ หรือในกรอบเนื้อหา) ให้อยู่เหนือคีย์บอร์ด
        //  เบราว์เซอร์เลื่อนให้เองตอนแตะ แต่ตอนนั้นจอยังไม่ย่อ — หลังจอย่อ ช่องกรอกจึงอาจไปอยู่ใต้ขอบล่าง (เหมือนแอปมือถือทั่วไปที่ช่องกรอกอยู่เหนือแป้นเสมอ)
        var revealT = null;
        function focusedField() {
          var el = document.activeElement;
          try { while (el && el.tagName === 'IFRAME' && el.contentDocument) el = el.contentDocument.activeElement; } catch (e) { return null; }
          if (!el) return null;
          return (/^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName) && !/^(button|submit|reset|checkbox|radio|range|file|color|image)$/i.test(el.type || '')) || el.isContentEditable ? el : null;
        }
        function revealSoon() {
          clearTimeout(revealT);
          revealT = setTimeout(function () {
            var el = focusedField();
            if (el && el.scrollIntoView) { try { el.scrollIntoView({ block: 'nearest' }); } catch (e) { el.scrollIntoView(false); } }
          }, 150);
        }
        function watchFocus(doc) { doc.addEventListener('focusin', function () { if (root.classList.contains('kb-open')) revealSoon(); }); }
        watchFocus(document);
        setAppH();
        window.addEventListener('resize', setAppH);
        if (vv) { vv.addEventListener('resize', setAppH); vv.addEventListener('scroll', setAppH); }
        window.addEventListener('orientationchange', function () { setTimeout(function () { fullH = window.innerHeight; setAppH(); }, 300); });
        // iOS ไม่สน user-scalable=no => ยกเลิกท่าทางซูมเอง (หน้านี้ + หน้าในกรอบ)
        function blockZoom(doc) {
          ['gesturestart', 'gesturechange', 'gestureend'].forEach(function (t) { doc.addEventListener(t, function (e) { e.preventDefault(); }, { passive: false }); });
          doc.addEventListener('touchmove', function (e) { if (e.touches && e.touches.length > 1) e.preventDefault(); }, { passive: false });
        }
        blockZoom(document);
        var css = document.getElementById('easypro-noscroll-x').textContent;
        function patchFrame(f) {
          try {
            var d = f.contentDocument;
            if (!d || !d.head || d.getElementById('easypro-noscroll-x')) return;
            var s = d.createElement('style'); s.id = 'easypro-noscroll-x'; s.textContent = css; d.head.appendChild(s);
            blockZoom(d); watchFocus(d);
          } catch (e) { /* คนละโดเมน — ข้าม */ }
        }
        document.addEventListener('DOMContentLoaded', function () {
          Array.prototype.forEach.call(document.querySelectorAll('iframe'), function (f) { f.addEventListener('load', function () { patchFrame(f); }); patchFrame(f); });
        });
      })();
    </script>
    <script>
      // service worker (sw.js) — ทำให้ติดตั้งเป็นแอปได้ + รับแจ้งเตือน · ไม่รองรับ/ลงทะเบียนไม่ได้ => ใช้งานเว็บได้ตามปกติ
      if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost')) {
        window.EASYPRO_SW = 'sw.js?v=<?php echo (int)$pwaV; ?>';   // js/push.js ใช้ URL เดียวกัน
        window.addEventListener('load', function () { navigator.serviceWorker.register(window.EASYPRO_SW).catch(function () {}); });
      }
    </script>
