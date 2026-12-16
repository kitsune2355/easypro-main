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
    <script>
      // service worker (sw.js) — ทำให้ติดตั้งเป็นแอปได้ + รับแจ้งเตือน · ไม่รองรับ/ลงทะเบียนไม่ได้ => ใช้งานเว็บได้ตามปกติ
      if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost')) {
        window.EASYPRO_SW = 'sw.js?v=<?php echo (int)$pwaV; ?>';   // js/push.js ใช้ URL เดียวกัน
        window.addEventListener('load', function () { navigator.serviceWorker.register(window.EASYPRO_SW).catch(function () {}); });
      }
    </script>
