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
      /* หน้าโครงที่มีแถบเมนูล่าง (main / main2): สูงเท่าพื้นที่ที่มองเห็นจริง — --app-h = innerHeight (สำรองให้เบราว์เซอร์ที่ไม่รู้จัก 100dvh:
         iOS ก่อน 15.4 / Chrome Android ก่อน 108 ใช้ 100vh ที่รวมแถบเครื่องมือ ทำให้แถบล่างโดนบังหรือไม่ชิดขอบล่าง) */
      @media (max-width: 1024px) {
        html.bn-mode body, html.bn-mode main, html.bn-mode #sidebar { height: var(--app-h, 100dvh) !important; min-height: 0 !important; }
      }
      /* เปิดเป็นแอป (iPhone: แถบสถานะโปร่ง) — เว้นขอบบนไม่ให้หัวหน้าจอทับนาฬิกา · ขอบล่างของแถบเมนูใช้ env(safe-area-inset-bottom) อยู่แล้ว */
      @media (display-mode: standalone) {
        html.bn-mode main > header { padding-top: calc(.75rem + env(safe-area-inset-top)); }
      }
    </style>
    <script>
      (function () {
        // viewport-fit=cover: ให้ env(safe-area-inset-*) มีค่าจริงบน iPhone (ขีดปุ่มโฮม/รอยบาก) — แถบเมนูล่างชิดขอบล่างพอดี
        var VP = 'width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover';
        var m = document.querySelector('meta[name="viewport"]');
        if (m) {
          if (!/maximum-scale/.test(m.content)) m.content = m.content.replace(/\s*$/, '') + ', maximum-scale=1.0, user-scalable=no';
          if (!/viewport-fit/.test(m.content)) m.content += ', viewport-fit=cover';
        } else { m = document.createElement('meta'); m.name = 'viewport'; m.content = VP; document.head.appendChild(m); }
        // ความสูงที่มองเห็นจริง (px) => --app-h — อัปเดตเมื่อหมุนจอ / แถบเครื่องมือเบราว์เซอร์ยืดหด
        function setAppH() { document.documentElement.style.setProperty('--app-h', window.innerHeight + 'px'); }
        setAppH();
        window.addEventListener('resize', setAppH);
        window.addEventListener('orientationchange', function () { setTimeout(setAppH, 300); });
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
            blockZoom(d);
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
