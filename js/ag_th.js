/* js/ag_th.js — ตาราง ag-grid เป็นภาษาไทย (ตัวแบ่งหน้า เมนูคอลัมน์ ตัวกรอง)
 * โหลดก่อน ag-grid (config_ctrl/ux_head.php) => ดัก window.agGrid แล้วเติม localeText ให้ทุก createGrid
 * หน้าไหนตั้ง localeText เองแล้ว ค่าของหน้านั้นชนะ
 */
(function () {
  if (window.AG_TH) return;
  var L = window.AG_TH = {
    // ตัวแบ่งหน้า
    page: 'หน้า', of: 'จาก', to: '–', more: 'มากกว่า', pageSizeSelectorLabel: 'แสดงต่อหน้า:',
    firstPage: 'หน้าแรก', previousPage: 'ก่อนหน้า', nextPage: 'ถัดไป', lastPage: 'หน้าสุดท้าย',
    pageLastRowUnknown: '?', ariaPageSizeSelectorLabel: 'แสดงต่อหน้า',
    noRowsToShow: 'ไม่มีข้อมูล', loadingOoo: 'กำลังโหลด...', loadingError: 'โหลดไม่สำเร็จ',
    // ตัวกรอง
    filterOoo: 'กรอง...', searchOoo: 'ค้นหา...', selectAll: '(เลือกทั้งหมด)', selectAllSearchResults: '(เลือกผลค้นหาทั้งหมด)',
    blanks: '(ว่าง)', noMatches: 'ไม่พบ', applyFilter: 'ใช้ตัวกรอง', resetFilter: 'ล้าง', clearFilter: 'ล้าง', cancelFilter: 'ยกเลิก',
    equals: 'เท่ากับ', notEqual: 'ไม่เท่ากับ', contains: 'มีคำว่า', notContains: 'ไม่มีคำว่า', startsWith: 'ขึ้นต้นด้วย', endsWith: 'ลงท้ายด้วย',
    blank: 'ว่าง', notBlank: 'ไม่ว่าง', lessThan: 'น้อยกว่า', greaterThan: 'มากกว่า', lessThanOrEqual: 'น้อยกว่าหรือเท่ากับ',
    greaterThanOrEqual: 'มากกว่าหรือเท่ากับ', inRange: 'อยู่ระหว่าง', inRangeStart: 'ตั้งแต่', inRangeEnd: 'ถึง',
    before: 'ก่อน', after: 'หลัง', andCondition: 'และ', orCondition: 'หรือ', dateFormatOoo: 'yyyy-mm-dd',
    // เมนูคอลัมน์ / คลิกขวา
    pinColumn: 'ตรึงคอลัมน์', pinLeft: 'ตรึงซ้าย', pinRight: 'ตรึงขวา', noPin: 'ไม่ตรึง',
    autosizeThisColumn: 'ปรับความกว้างคอลัมน์นี้', autosizeAllColumns: 'ปรับความกว้างทุกคอลัมน์', resetColumns: 'คืนค่าคอลัมน์',
    columns: 'คอลัมน์', filters: 'ตัวกรอง', chooseColumns: 'เลือกคอลัมน์ที่แสดง', columnFilter: 'ตัวกรองคอลัมน์',
    sortAscending: 'เรียงน้อยไปมาก', sortDescending: 'เรียงมากไปน้อย', sortUnSort: 'ยกเลิกการเรียง', columnChooser: 'เลือกคอลัมน์',
    hideColumn: 'ซ่อนคอลัมน์', copy: 'คัดลอก', copyWithHeaders: 'คัดลอกพร้อมหัวคอลัมน์', copyWithGroupHeaders: 'คัดลอกพร้อมหัวกลุ่ม',
    cut: 'ตัด', paste: 'วาง', export: 'ส่งออก', csvExport: 'ส่งออก CSV', excelExport: 'ส่งออก Excel',
    expandAll: 'ขยายทั้งหมด', collapseAll: 'ย่อทั้งหมด', group: 'กลุ่ม', groupBy: 'จัดกลุ่มตาม', ungroupBy: 'ยกเลิกจัดกลุ่ม',
    rowGroupColumnsEmptyMessage: 'ลากคอลัมน์มาวางเพื่อจัดกลุ่ม', totalRows: 'ทั้งหมด', totalAndFilteredRows: 'แถว',
  };
  function wrap(g) {
    if (!g || g.__th || typeof g.createGrid !== 'function') return g;
    var c = g.createGrid;
    // ag-grid ส่งออก createGrid เป็น getter ที่เขียนทับไม่ได้ => สร้างอ็อบเจ็กต์ใหม่ที่สืบทอดของเดิมทั้งหมด แล้วตั้ง createGrid ของตัวเอง
    var w = Object.create(g);
    Object.defineProperty(w, 'createGrid', { enumerable: true, value: function (el, o) {
      if (o) { var m = {}, k; for (k in L) m[k] = L[k]; if (o.localeText) for (k in o.localeText) m[k] = o.localeText[k]; o.localeText = m; }
      return c.apply(g, arguments);
    } });
    Object.defineProperty(w, '__th', { value: 1 });
    return w;
  }
  if (window.agGrid) { try { window.agGrid = wrap(window.agGrid); } catch (e) {} return; }
  var cur;
  try {
    Object.defineProperty(window, 'agGrid', { configurable: true, enumerable: true, get: function () { return cur; }, set: function (v) { cur = wrap(v); } });
  } catch (e) {}
})();
