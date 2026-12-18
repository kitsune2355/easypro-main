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
        var vv = window.visualViewport, root = document.documentElement, fullH = window.innerHeight, lastH = 0, wasKb = false;
        // แอปบนหน้าโฮมของ iPhone/iPad: ความสูงจอคงที่ (ไม่มีแถบเครื่องมือเบราว์เซอร์ยืดหด · หน้าต่างย่อ/ขยายไม่ได้)
        //  แอปที่ติดตั้งบน PC/Mac ไม่นับ — หน้าต่างปรับขนาดได้ ต้องใช้ความสูงจริงเสมอ
        var iosLike = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        var standalone = iosLike && (window.navigator.standalone === true || (window.matchMedia && matchMedia('(display-mode: standalone)').matches));
        // แป้นพิมพ์บนจอมีเฉพาะอุปกรณ์จอสัมผัส — PC ย่อหน้าต่างให้เตี้ยลงไม่ใช่แป้นพิมพ์เปิด (เดิมซ่อนแถบล่าง/หัวหน้าจอผิด)
        var touch = !!(window.matchMedia && matchMedia('(pointer: coarse)').matches);
        function setAppH() {
          var h = vv ? vv.height : window.innerHeight;
          if (window.innerHeight > fullH) fullH = window.innerHeight;
          if (h > fullH) fullH = h;
          var kb = touch && h < fullH * 0.75;
          if (kb && Math.round(h) !== lastH) revealSoon();   // คีย์บอร์ดเพิ่งเปิด / สูงขึ้น-ลง (ไม่ใช่แค่เลื่อนจอ)
          lastH = Math.round(h);
          root.classList.toggle('kb-open', kb);
          // iPhone หลังปิดแป้นพิมพ์: บางครั้งคืนความสูงไม่ครบ (สั้นกว่าจอ) และค้างตำแหน่งเลื่อนหน้าไว้ => แถบว่างบน-ล่าง
          //  แอปบนหน้าโฮม + แป้นพิมพ์ปิด => ใช้ความสูงเต็มจอที่เคยวัดได้ · ปิดแป้นพิมพ์แล้วเลื่อนหน้ากลับบนสุด
          if (!kb && standalone) h = fullH;
          if (wasKb && !kb) resetScroll();
          wasKb = kb;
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
        // หน้าโครงหลัก (แถบเมนูล่าง) ไม่ได้ออกแบบให้ทั้งหน้าเลื่อน — iOS เลื่อนให้ตอนแตะช่องกรอก แล้วบางครั้งไม่เลื่อนกลับหลังปิดแป้นพิมพ์
        function resetScroll() {
          if (!root.classList.contains('bn-mode')) return;
          [0, 120, 400].forEach(function (ms) {
            setTimeout(function () {
              if (root.classList.contains('kb-open')) return;
              if (window.scrollY || window.pageYOffset) window.scrollTo(0, 0);
              if (document.scrollingElement && document.scrollingElement.scrollTop) document.scrollingElement.scrollTop = 0;
            }, ms);
          });
        }
        // แป้นพิมพ์ปิด (ช่องกรอกเสียโฟกัส) — iOS บางครั้งไม่แจ้งว่าขนาดจอเปลี่ยน => วัดใหม่เองอีก 2-3 ครั้ง
        var blurT = [];
        function recheckSoon() {
          blurT.forEach(clearTimeout);
          blurT = [100, 350, 800].map(function (ms) { return setTimeout(setAppH, ms); });
        }
        function watchFocus(doc) {
          doc.addEventListener('focusin', function () { if (root.classList.contains('kb-open')) revealSoon(); });
          doc.addEventListener('focusout', recheckSoon);
        }
        watchFocus(document);
        setAppH();
        window.addEventListener('resize', setAppH);
        if (vv) { vv.addEventListener('resize', setAppH); vv.addEventListener('scroll', setAppH); }
        window.addEventListener('orientationchange', function () { setTimeout(function () { fullH = window.innerHeight; setAppH(); }, 300); });
        window.addEventListener('pageshow', recheckSoon);   // กลับเข้าแอปหลังพับไว้
        document.addEventListener('visibilitychange', function () { if (!document.hidden) recheckSoon(); });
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
    <script>
      // iPhone/iPad เปิดจากไอคอนหน้าโฮม แต่แอปไม่เต็มจอ (แถบขาวบน-ล่าง): ไอคอนถูกติดตั้งด้วยการตั้งค่าเก่า
      //  iOS จำแบบแถบสถานะไว้ตอนกด "เพิ่มไปยังหน้าจอโฮม" — เว็บเปลี่ยนให้ไม่ได้ ต้องลบไอคอนแล้วเพิ่มใหม่ => แนะนำผู้ใช้ทีละขั้น
      //  ตรวจ: เต็มจอจริง => ระยะเว้นแถบสถานะ (safe-area-inset-top) ≥ 20px ตอนจอแนวตั้ง · เป็น 0 = ไม่เต็มจอ
      //  เฉพาะหน้าหลัก (main / main2 — html.bn-mode) · "ภายหลัง" = ถามใหม่ใน 3 วัน · "ไม่ต้องแสดงอีก" = ไม่ถามอีก · เต็มจอแล้วล้างค่าที่จำไว้
      (function () {
        var ios = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        var standalone = window.navigator.standalone === true || (window.matchMedia && matchMedia('(display-mode: standalone)').matches);
        if (!ios || !standalone) return;
        var KEY = 'easypro_reinstall_hint';
        function insetTop() {
          var d = document.createElement('div');
          d.style.cssText = 'position:fixed;top:0;left:0;visibility:hidden;pointer-events:none;padding-top:env(safe-area-inset-top)';
          document.body.appendChild(d);
          var v = parseFloat(getComputedStyle(d).paddingTop) || 0;
          d.remove();
          return v;
        }
        function check() {
          if (!document.documentElement.classList.contains('bn-mode') || window.innerWidth > window.innerHeight) return;
          var saved = ''; try { saved = localStorage.getItem(KEY) || ''; } catch (e) {}
          if (insetTop() >= 20) { if (saved) try { localStorage.removeItem(KEY); } catch (e) {} return; }   // เต็มจอแล้ว
          if (saved === 'never' || (saved && Date.now() < +saved)) return;
          show();
        }
        function show() {
          if (document.getElementById('ep-reinstall')) return;
          var link = location.href.replace(/[?#].*$/, '').replace(/[^\/]*$/, '') + 'install.php';
          var w = document.createElement('div');
          w.id = 'ep-reinstall';
          w.innerHTML =
            '<style>#ep-reinstall{position:fixed;inset:0;z-index:2147483000;display:flex;align-items:flex-end;justify-content:center;background:rgba(2,6,23,.55);font-family:Prompt,Sarabun,sans-serif}' +
            '#ep-reinstall .s{width:100%;max-width:480px;max-height:90%;overflow:auto;background:#fff;color:#1e293b;border-radius:20px 20px 0 0;padding:20px 20px calc(16px + env(safe-area-inset-bottom));box-shadow:0 -8px 30px rgba(0,0,0,.25)}' +
            '#ep-reinstall h3{margin:0 0 6px;font-size:17px;color:#006b9f}#ep-reinstall p{margin:0 0 10px;font-size:14px;line-height:1.5;color:#475569}' +
            '#ep-reinstall ol{list-style:decimal;margin:0 0 12px;padding-left:22px;font-size:14px;line-height:1.55}#ep-reinstall li{margin-bottom:6px}#ep-reinstall b{color:#0f172a}' +
            '#ep-reinstall .lk{display:flex;gap:8px;margin-bottom:14px}#ep-reinstall .lk input{flex:1;min-width:0;height:40px;padding:0 10px;border:1px solid #cbd5e1;border-radius:10px;font-size:16px;color:#334155;background:#f8fafc}' +
            '#ep-reinstall button{height:40px;padding:0 14px;border-radius:10px;border:0;font:inherit;font-size:14px;font-weight:600;cursor:pointer}' +
            '#ep-reinstall .cp{background:#006b9f;color:#fff}#ep-reinstall .row{display:flex;gap:8px}#ep-reinstall .row button{flex:1;height:44px}' +
            '#ep-reinstall .later{background:#006b9f;color:#fff}#ep-reinstall .never{background:#f1f5f9;color:#475569}</style>' +
            '<div class="s" role="dialog" aria-modal="true" aria-labelledby="ep-ri-t">' +
            '<h3 id="ep-ri-t">ทำให้แอปแสดงเต็มจอ</h3>' +
            '<p>ไอคอน EasyPro บน iPhone เครื่องนี้ติดตั้งไว้ด้วยการตั้งค่าเดิม จึงมีแถบขาวด้านบนและด้านล่าง ติดตั้งไอคอนใหม่ครั้งเดียวก็หาย:</p>' +
            '<ol><li>กด <b>คัดลอกลิงก์</b> ด้านล่าง</li>' +
            '<li>ที่หน้าโฮม กดค้างที่ไอคอน EasyPro → <b>ลบแอป</b> → <b>ลบออกจากหน้าจอโฮม</b></li>' +
            '<li>เปิด <b>Safari</b> วางลิงก์ แล้วกดปุ่ม <b>แชร์</b> → <b>เพิ่มไปยังหน้าจอโฮม</b></li>' +
            '<li>เปิดแอปจากไอคอนใหม่ แล้วเข้าสู่ระบบอีกครั้ง</li></ol>' +
            '<div class="lk"><input type="text" readonly aria-label="ลิงก์ติดตั้งแอป"><button type="button" class="cp">คัดลอกลิงก์</button></div>' +
            '<div class="row"><button type="button" class="never">ไม่ต้องแสดงอีก</button><button type="button" class="later">ภายหลัง</button></div></div>';
          var inp = w.querySelector('input'); inp.value = link;
          function close(v) { try { localStorage.setItem(KEY, v); } catch (e) {} w.remove(); }
          w.querySelector('.later').onclick = function () { close(String(Date.now() + 3 * 86400000)); };
          w.querySelector('.never').onclick = function () { close('never'); };
          w.querySelector('.cp').onclick = function () {
            var b = this, done = function () { b.textContent = 'คัดลอกแล้ว ✓'; };
            inp.select(); inp.setSelectionRange(0, 9999);
            if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(link).then(done, function () { try { document.execCommand('copy'); done(); } catch (e) {} });
            else { try { document.execCommand('copy'); done(); } catch (e) {} }
          };
          document.body.appendChild(w);
        }
        // รอหน้าวาดเสร็จ (ค่า safe-area พร้อม) แล้วค่อยตรวจ
        window.addEventListener('load', function () { setTimeout(check, 1500); });
      })();
    </script>
