// js/account.js — บัญชีของฉัน: เปลี่ยนรหัสผ่าน / อีเมลสำหรับลืมรหัสผ่าน (ใช้ใน main.php และ main2.php)
//  EasyAccount.changePassword()  เปลี่ยนรหัสผ่าน (ต้องกรอกรหัสเดิม) — handle_account.php?action=change_my_password
//  EasyAccount.editEmail()       ตั้ง/แก้อีเมล (ต้องกรอกรหัสผ่านปัจจุบัน) — get_me / set_my_email
//  ใช้ SweetAlert2 (โหลดเองถ้าหน้านั้นยังไม่มี)
(function () {
  'use strict';
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  function needSwal() {
    if (window.Swal) return Promise.resolve();
    return new Promise((res, rej) => {
      const s = document.createElement('script');
      s.src = 'https://cdn.jsdelivr.net/npm/sweetalert2@11';
      s.onload = () => res(); s.onerror = () => rej(new Error('โหลดหน้าต่างไม่สำเร็จ'));
      document.head.appendChild(s);
    });
  }
  async function post(action, body) {
    try {
      const r = await fetch('handle_account.php?action=' + action, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body || {}) });
      return await r.json();
    } catch (e) { return { success: false, error: 'เชื่อมต่อเซิร์ฟเวอร์ไม่ได้' }; }
  }

  const EYE = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg>';
  const INP = 'width:100%;height:42px;padding:0 12px;border:1px solid #cbd5e1;border-radius:10px;font-size:15px;font-family:inherit;box-sizing:border-box';
  function field(id, label, opt) {
    opt = opt || {};
    const pw = opt.type === 'password';
    return `<div style="text-align:left">
      <label for="${id}" style="display:block;font-size:12px;color:#64748b;font-weight:600;margin-bottom:4px">${label}</label>
      <div style="position:relative">
        <input id="${id}" type="${opt.type || 'text'}" ${opt.attrs || ''} placeholder="${esc(opt.ph || '')}" value="${esc(opt.value || '')}" style="${INP}${pw ? ';padding-right:40px' : ''}">
        ${pw ? `<button type="button" data-eye="${id}" tabindex="-1" aria-label="แสดงรหัสผ่าน" style="position:absolute;top:0;right:0;bottom:0;padding:0 11px;color:#94a3b8;background:none;border:0;cursor:pointer">${EYE}</button>` : ''}
      </div>
      ${opt.hint ? `<div style="font-size:12px;color:#94a3b8;margin-top:4px">${opt.hint}</div>` : ''}
    </div>`;
  }
  function bindEyes(pop) {
    pop.querySelectorAll('[data-eye]').forEach(b => b.addEventListener('click', () => {
      const inp = pop.querySelector('#' + b.dataset.eye);
      inp.type = inp.type === 'password' ? 'text' : 'password';
      b.style.color = inp.type === 'password' ? '#94a3b8' : '#0284c7';
    }));
  }
  const BASE = { focusConfirm: false, showCancelButton: true, cancelButtonText: 'ยกเลิก', confirmButtonColor: '#006B9F', showLoaderOnConfirm: true, allowOutsideClick: () => !Swal.isLoading() };

  async function changePassword() {
    await needSwal();
    const r = await Swal.fire(Object.assign({}, BASE, {
      title: 'เปลี่ยนรหัสผ่าน',
      html: `<div style="display:flex;flex-direction:column;gap:12px">
        ${field('cp-current', 'รหัสผ่านเดิม', { type: 'password', ph: 'กรอกรหัสผ่านปัจจุบัน', attrs: 'autocomplete="current-password"' })}
        ${field('cp-new1', 'รหัสผ่านใหม่', { type: 'password', ph: 'อย่างน้อย 4 ตัวอักษร', attrs: 'autocomplete="new-password"' })}
        ${field('cp-new2', 'ยืนยันรหัสผ่านใหม่', { type: 'password', ph: 'กรอกรหัสผ่านใหม่อีกครั้ง', attrs: 'autocomplete="new-password"' })}
        <div style="font-size:12px;color:#94a3b8;text-align:left">จำรหัสเดิมไม่ได้? ออกจากระบบ แล้วกด <b>ลืมรหัสผ่าน?</b> ที่หน้าเข้าสู่ระบบ</div>
      </div>`,
      confirmButtonText: 'บันทึกรหัสผ่าน',
      didOpen: pop => { pop.querySelector('#cp-current').focus(); bindEyes(pop); },
      preConfirm: async () => {
        const cur = document.getElementById('cp-current').value;
        const p1 = document.getElementById('cp-new1').value;
        const p2 = document.getElementById('cp-new2').value;
        if (!cur || !p1 || !p2) return Swal.showValidationMessage('กรุณากรอกให้ครบทุกช่อง');
        if (p1.length < 4) return Swal.showValidationMessage('รหัสผ่านใหม่ต้องมีอย่างน้อย 4 ตัวอักษร');
        if (p1 !== p2) return Swal.showValidationMessage('รหัสผ่านใหม่ทั้งสองช่องไม่ตรงกัน');
        if (p1 === cur) return Swal.showValidationMessage('รหัสผ่านใหม่ต้องไม่ซ้ำกับรหัสผ่านเดิม');
        const j = await post('change_my_password', { current: cur, password: p1 });
        if (!j.success) return Swal.showValidationMessage(j.error || 'เปลี่ยนรหัสผ่านไม่สำเร็จ');
        return j;
      }
    }));
    if (r.isConfirmed) Swal.fire({ icon: 'success', title: 'เปลี่ยนรหัสผ่านเรียบร้อยแล้ว', text: 'ครั้งหน้าใช้รหัสผ่านใหม่เข้าสู่ระบบ', timer: 2200, showConfirmButton: false });
  }

  async function editEmail() {
    await needSwal();
    const me = await post('get_me');
    if (!me.success) { Swal.fire({ icon: 'error', title: me.error || 'โหลดข้อมูลไม่สำเร็จ', confirmButtonColor: '#006B9F' }); return; }
    if (me.qr) { Swal.fire({ icon: 'info', title: 'ใช้ไม่ได้กับการเข้าด้วย QR Code', text: 'บัญชีนี้ใช้ร่วมกันผ่าน QR — เข้าสู่ระบบด้วยบัญชีของคุณเองเพื่อตั้งอีเมล', confirmButtonColor: '#006B9F' }); return; }
    const has = !!me.email;
    const r = await Swal.fire(Object.assign({}, BASE, {
      title: 'อีเมลสำหรับลืมรหัสผ่าน',
      html: `<div style="display:flex;flex-direction:column;gap:12px">
        <div style="font-size:13px;color:#475569;text-align:left;background:${has ? '#f0f9ff' : '#fffbeb'};border:1px solid ${has ? '#bae6fd' : '#fde68a'};border-radius:10px;padding:10px 12px">
          ${has ? 'ลืมรหัสผ่าน → กด <b>ลืมรหัสผ่าน?</b> ที่หน้าเข้าสู่ระบบ ระบบส่งรหัส OTP ไปที่อีเมลนี้ แล้วตั้งรหัสใหม่ได้เอง'
                : '<b>ยังไม่ได้ตั้งอีเมล</b> — ถ้าลืมรหัสผ่านจะตั้งรหัสใหม่เองไม่ได้ ต้องให้ผู้ดูแลระบบรีเซ็ตให้'}
        </div>
        ${field('em-email', 'อีเมล', { type: 'email', value: me.email, ph: 'name@example.com', attrs: 'inputmode="email" autocomplete="email" autocapitalize="none" spellcheck="false" maxlength="50"' })}
        ${field('em-current', 'รหัสผ่านปัจจุบัน (ยืนยันว่าเป็นคุณ)', { type: 'password', attrs: 'autocomplete="current-password"' })}
      </div>`,
      confirmButtonText: 'บันทึกอีเมล',
      didOpen: pop => { const e = pop.querySelector('#em-email'); e.focus(); e.select(); bindEyes(pop); },
      preConfirm: async () => {
        const email = document.getElementById('em-email').value.trim().toLowerCase();
        const cur = document.getElementById('em-current').value;
        if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) return Swal.showValidationMessage('รูปแบบอีเมลไม่ถูกต้อง');
        if (!email && has) {
          // ล้างอีเมล = ใช้ลืมรหัสผ่านเองไม่ได้
          if (!window.confirm('ลบอีเมลออก? ถ้าลืมรหัสผ่านจะตั้งรหัสใหม่เองไม่ได้')) return false;
        }
        if (!email && !has) return Swal.showValidationMessage('กรุณากรอกอีเมล');
        if (!cur) return Swal.showValidationMessage('กรุณากรอกรหัสผ่านปัจจุบัน');
        const j = await post('set_my_email', { email: email, current: cur });
        if (!j.success) return Swal.showValidationMessage(j.error || 'บันทึกไม่สำเร็จ');
        return j;
      }
    }));
    if (r.isConfirmed) Swal.fire({ icon: 'success', title: r.value.email ? 'บันทึกอีเมลแล้ว' : 'ลบอีเมลแล้ว', text: r.value.email ? 'ลืมรหัสผ่านครั้งหน้า ใช้อีเมล ' + r.value.email + ' รับรหัส OTP' : '', timer: 2600, showConfirmButton: false });
  }

  window.EasyAccount = { changePassword: changePassword, editEmail: editEmail };
})();
