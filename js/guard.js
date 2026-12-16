/* js/guard.js — กันกด View Source / DevTools แบบพื้นฐาน (ใส่ให้ทุกหน้าตอน build เท่านั้น — tools/build/build.js)
 *  ปิด: Ctrl+U (ดูซอร์ส) · F12 / Ctrl+Shift+I/J/C (DevTools) · Ctrl+S (บันทึกหน้า) · คลิกขวา (ยกเว้นช่องกรอกข้อความ)
 *  หมายเหตุ: เป็นแค่ตัวกันคนทั่วไป — ผู้ที่ตั้งใจยังเปิดดูได้ (เช่น พิมพ์ view-source: เอง / เมนูเบราว์เซอร์)
 */
(function () {
  if (window.__epGuard) return;
  window.__epGuard = 1;
  var editable = function (el) {
    return !!(el && el.closest && el.closest('input, textarea, select, [contenteditable=""], [contenteditable="true"]'));
  };
  document.addEventListener('contextmenu', function (e) { if (!editable(e.target)) e.preventDefault(); }, true);
  document.addEventListener('keydown', function (e) {
    var k = (e.key || '').toLowerCase(), c = e.ctrlKey || e.metaKey;
    if (e.keyCode === 123 ||                                             // F12
        (c && e.shiftKey && (k === 'i' || k === 'j' || k === 'c')) ||    // DevTools
        (e.metaKey && e.altKey && (k === 'i' || k === 'j' || k === 'c' || k === 'u')) ||   // Mac
        (c && !e.shiftKey && (k === 'u' || k === 's'))) {                // ดูซอร์ส / บันทึกหน้า
      e.preventDefault(); e.stopPropagation();
    }
  }, true);
})();
