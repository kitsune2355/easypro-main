<?php
// config_ctrl/ux_head.php — ส่วนร่วมของหน้าเนื้อหา (ใส่ใน <head>): ใช้งานบนมือถือ/อ่านง่ายขึ้น
//  1) iPhone/iPad: ไม่ซูมเองเวลาแตะช่องกรอก (เฉพาะ iOS — ยังถ่างนิ้วซูมได้ · Android ไม่ซูมเองอยู่แล้ว จึงไม่แตะ)
//     หน้าใน main.php / main2.php ซูมที่หน้าหลัก => ตั้งที่ main.php / main2.php ด้วย · ตรงนี้สำหรับเปิดหน้าเดี่ยว
//  2) ตัวหนังสือขั้นต่ำ: text-[8–10.5px] ขยายเป็น 10–11px (ผู้ใช้สูงอายุอ่านยาก)
//  3) js/th_date.js: วันที่แบบไทยใต้ช่องเลือกวันที่
//  4) js/ag_th.js: ตาราง ag-grid ภาษาไทย (ต้องโหลดก่อน ag-grid — ใส่ include นี้ไว้ต้น <head>)
//  PHP 7.1+ (production)
$__uxv = (int)@filemtime(__DIR__ . '/../js/th_date.js');
$__agv = (int)@filemtime(__DIR__ . '/../js/ag_th.js');
?>
<script>
(function () {
  var ios = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  if (!ios) return;
  var m = document.querySelector('meta[name="viewport"]');
  if (m && !/maximum-scale/.test(m.content)) m.content += ', maximum-scale=1';
})();
</script>
<style>
  .text-\[8px\], .text-\[8\.5px\], .text-\[9px\], .text-\[9\.5px\] { font-size: 10px !important; }
  .text-\[10px\], .text-\[10\.5px\] { font-size: 11px !important; }
</style>
<script src="js/ag_th.js?v=<?php echo $__agv; ?>"></script>
<script src="js/th_date.js?v=<?php echo $__uxv; ?>" defer></script>
