// หน้าต่าง "บันทึกสำเร็จ" ของ maintenance_request.php: เลขที่เอกสาร + QR / คัดลอก / แชร์ ลิงก์ติดตามงาน (track.php)
//  รายการงานที่แจ้งทั้งหมดดูได้ที่เมนู "ติดตามงานแจ้งซ่อม" (my_repairs.php — ดึงจาก server ตามบัญชีที่ล็อกอิน)
window.MyRepairs = (function () {
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  function successHtml(rp, url) {
    const qr = 'https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=' + encodeURIComponent(url);
    return `<div style="text-align:center">
      <div>เลขที่เอกสาร: <b>${esc(rp || '-')}</b></div>
      <div style="margin-top:10px;font-size:13px;color:#475569">ติดตามสถานะงานได้จาก QR หรือลิงก์นี้ (ไม่ต้องเข้าสู่ระบบ)</div>
      <img src="${esc(qr)}" alt="QR ติดตามงาน" width="150" height="150" style="margin:10px auto;border:1px solid #e2e8f0;border-radius:12px;padding:6px;background:#fff">
      <div style="display:flex;gap:8px;justify-content:center;flex-wrap:wrap">
        <button type="button" id="mr-copy" style="padding:8px 14px;border:1px solid #cbd5e1;border-radius:10px;font-size:13px;background:#fff">คัดลอกลิงก์</button>
        <button type="button" id="mr-share" style="display:none;padding:8px 14px;border:1px solid #cbd5e1;border-radius:10px;font-size:13px;background:#fff">แชร์</button>
        <a href="${esc(url)}" target="_blank" rel="noopener" style="padding:8px 14px;border-radius:10px;font-size:13px;background:#e0f2fe;color:#075985;text-decoration:none">เปิดดูสถานะ</a>
      </div>
      <div style="margin-top:10px;font-size:12px;color:#94a3b8">ดูงานที่แจ้งทั้งหมดได้ที่เมนู "ติดตามงานแจ้งซ่อม"</div>
    </div>`;
  }

  function bindShare(url, rp) {
    const c = document.getElementById('mr-copy'), s = document.getElementById('mr-share');
    if (c) c.addEventListener('click', () => {
      const done = () => { c.textContent = 'คัดลอกแล้ว ✓'; setTimeout(() => { c.textContent = 'คัดลอกลิงก์'; }, 1800); };
      if (navigator.clipboard) navigator.clipboard.writeText(url).then(done, () => prompt('คัดลอกลิงก์นี้', url)); else prompt('คัดลอกลิงก์นี้', url);
    });
    if (s && navigator.share) { s.style.display = ''; s.addEventListener('click', () => navigator.share({ title: 'ติดตามงานแจ้งซ่อม ' + (rp || ''), url }).catch(() => {})); }
  }

  return { successHtml, bindShare };
})();
