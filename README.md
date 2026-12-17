# EasyPro — ระบบแจ้งซ่อมและบำรุงรักษาอาคาร (CMMS)

เว็บแอปจัดการงานซ่อมบำรุงสำหรับอาคาร/หน่วยงานลูกค้าหลายแห่ง: แจ้งซ่อม → มอบหมายช่าง → ติดตาม/พักงาน → ปิดงาน → ประเมินความพึงพอใจ
พร้อมแผน PM, มิเตอร์, ทะเบียนเครื่องจักร, สต็อก/PR, แชทระหว่างผู้แจ้งกับช่าง, แจ้งเตือน (กระดิ่ง + Web Push) และติดตั้งเป็นแอปบนมือถือ (PWA)

เอกสารนี้สำหรับนักพัฒนา — อธิบายว่าระบบใช้อะไร จัดโครงสร้างอย่างไร และต้องระวังอะไรเวลาแก้

---

## สารบัญ
1. [Tech stack](#1-tech-stack)
2. [รันบนเครื่อง (local)](#2-รันบนเครื่อง-local)
3. [โครงสร้างโปรเจกต์](#3-โครงสร้างโปรเจกต์)
4. [หน้าหลักและการนำทาง](#4-หน้าหลักและการนำทาง)
5. [หน่วยงาน ระดับผู้ใช้ และสิทธิ์](#5-หน่วยงาน-ระดับผู้ใช้-และสิทธิ์)
6. [ล็อกอินและเซสชัน](#6-ล็อกอินและเซสชัน)
7. [โมดูลหลัก](#7-โมดูลหลัก)
8. [แจ้งเตือน: กระดิ่ง · Web Push · cron](#8-แจ้งเตือน-กระดิ่ง--web-push--cron)
9. [PWA (ติดตั้งเป็นแอป)](#9-pwa-ติดตั้งเป็นแอป)
10. [อีเมล](#10-อีเมล)
11. [ฐานข้อมูล](#11-ฐานข้อมูล)
12. [ขึ้นเซิร์ฟเวอร์ (deploy)](#12-ขึ้นเซิร์ฟเวอร์-deploy)
13. [ข้อตกลงและข้อควรระวัง](#13-ข้อตกลงและข้อควรระวัง)

---

## 1. Tech stack

| ส่วน | ใช้อะไร |
|---|---|
| Backend | **PHP ล้วน** (ไม่มี framework) · `mysqli` · production = **PHP 7.1–7.3** |
| Database | **MySQL / MariaDB** · charset `utf8mb4` |
| Frontend | HTML ในไฟล์ `.php` + JavaScript ล้วน (ไม่มี bundler) · jQuery ในหน้าเก่าบางหน้า |
| CSS | **Tailwind CSS ผ่าน CDN** (`cdn.tailwindcss.com` — สร้าง CSS ตอนรันในเบราว์เซอร์) · ฟอนต์ Prompt / Kanit |
| ไอคอน | Lucide (`unpkg.com/lucide`) · Material Symbols · Font Awesome (บางหน้า) |
| UI libs | SweetAlert2 (popup) · AG Grid (ตารางข้อมูลแจ้งซ่อม) · Handsontable (ตารางตั้งค่าแบบ spreadsheet) · ECharts / ApexCharts (กราฟ) · driver.js (tour) · html5-qrcode (สแกน QR) · QRCode.js |
| อีเมล | PHPMailer **v5.0.2** (`PHPMailer_v5.0.2/`) ผ่าน SMTP (ค่าเริ่มต้น Zoho) |
| แจ้งเตือนมือถือ | Web Push (VAPID เขียนเองใน `config_ctrl/web_push.php` — ไม่ใช้ library) + Service Worker `sw.js` |
| แอปมือถือเดิม | โปรเจกต์ Expo แยก (`API_es/` — อยู่ใน `.gitignore`) — กำลังถูกแทนด้วย PWA |

> `package.json`, `composer.json`, `docker-compose.yml`, `Dockerfile`, `docs/`, `dist/`, `plugins/` มาจาก template **AdminLTE** ตอนเริ่มโปรเจกต์ — ไม่ได้ใช้ build/รันระบบนี้

---

## 2. รันบนเครื่อง (local)

ใช้ PHP built-in server + MariaDB แบบ portable (ไม่ต้องลง XAMPP)

```bash
# 1) ฐานข้อมูล MariaDB (พอร์ต 3307 · user root ไม่มีรหัส · DB happylandc_wha)
C:/mariadb/bin/mariadbd.exe --defaults-file=C:/mariadb/data/my.ini --console

# 2) เว็บแอป (จากโฟลเดอร์โปรเจกต์) → http://localhost:8080
C:/php83/php.exe -S localhost:8080 -t . C:/php83/router.php

# 3) phpMyAdmin (ถ้าต้องการ) → http://localhost:8081
cd C:/phpmyadmin && C:/php83/php.exe -S localhost:8081 -t .
```

- **ตั้งค่าเชื่อมต่อ DB:** คัดลอก `config_ctrl/connect.example.php` → `config_ctrl/connect.php` แล้วแก้ค่า (`connect.php` อยู่ใน `.gitignore` — ห้าม commit)
- **`router.php`** (อยู่นอก repo ที่ `C:/php83/router.php`): บน production ระบบอยู่ใต้ `/es/` — router ทำให้ `/es/xxx` บนเครื่องชี้มาที่ไฟล์ในโปรเจกต์ (รูป/โลโก้หลายที่อ้าง `../es/...`)
- **เปิด Web Push บนเครื่อง:** PHP บน Windows ไม่มี CA bundle — curl ไปหา FCM ไม่ผ่าน SSL ให้รันด้วย
  `-d "curl.cainfo=C:/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt"`
- **ข้อมูลตัวอย่าง:** หน่วยงาน **ag_id 21 "อาคารสำนักงานตัวอย่าง (Demo)"** (ผู้ใช้ `demo_admin`, `demo_staff`, … รหัส `4123`) ใช้ทดสอบและถ่ายภาพคู่มือ
- ⚠️ ฐานข้อมูลบนเครื่องอาจเป็นข้อมูลที่ใช้งานจริงด้วย — **ห้าม DROP / ล้างตาราง** และสำรองแถวที่การทดสอบจะแก้ (เช่น รหัสผ่าน — ล็อกอินครั้งแรกจะแปลงรหัสเป็นแบบใหม่) แล้วคืนค่าหลังทดสอบ

---

## 3. โครงสร้างโปรเจกต์

ไฟล์ส่วนใหญ่อยู่ที่รากโปรเจกต์ (ไม่มี routing — 1 ไฟล์ = 1 URL)

| รูปแบบชื่อ | คืออะไร |
|---|---|
| `main.php` · `main2.php` | **หน้าโครง (shell)** — sidebar / แถบล่างมือถือ / กระดิ่ง + `<iframe>` แสดงหน้าเนื้อหา |
| `<ชื่อหน้า>.php` เช่น `dashboard.php`, `maintenance_info.php`, `pm.php` | **หน้าเนื้อหา** ที่เปิดใน iframe (HTML + JS ในไฟล์เดียว) |
| `handle_*.php` · `api_*.php` · `*_api.php` · `get_*.php` | **API** ตอบ JSON ให้หน้าเนื้อหา (`?action=...`) |
| `settings.php` + `settings_*.php` | หน้าตั้งค่า (settings.php เป็นเมนู + iframe ย่อย) |
| `*_print.php` · `print*.php` | หน้าพิมพ์ (ใบงาน, รายงาน PM, QR เครื่องจักร) |
| `config_ctrl/` | **โค้ดร่วม** (include): เชื่อม DB, ตรวจเซสชัน, สิทธิ์, ฟังก์ชันของแต่ละโมดูล |
| `js/` | JS ร่วมหลายหน้า (`push.js`, `repair_chat.js`, `img-carousel.js`, …) |
| `img/pwa/` | ไอคอนแอป · `manifest.php` · `sw.js` · `offline.html` · `install.php` |
| `manual/` + `tutorial.php` | คู่มือการใช้งาน (ภาพหน้าจอจริงจากหน่วยงาน Demo) |
| `tools/build/` | สคริปต์ทำไฟล์ฉบับอัปโหลด (ย่อ/obfuscate) → ผลลัพธ์ที่ `build/` |
| `sql/` | สคริปต์ SQL ที่รันมือ (ไฟล์ `*.sql` อยู่ใน `.gitignore`) |
| `menu_*.php`, `process_9_9_9_*`, `fn_save_center.php`, `setting*.php`, `index*.html` | **ระบบหลังบ้านรุ่นเก่า** (AdminLTE) — ยังมีไฟล์อยู่ ไม่ใช่ส่วนที่พัฒนาต่อ |

ไฟล์สำคัญใน `config_ctrl/`:

| ไฟล์ | หน้าที่ |
|---|---|
| `connect.php` | เชื่อมต่อ DB → `$connect` (ไม่อยู่ใน git) |
| `checksession.php` | include ทุกหน้าที่ต้องล็อกอิน: กู้ session จาก "จดจำการเข้าสู่ระบบ", timeout 1 ชม., หน่วยงานหมดสัญญา, กันผู้ใช้ทั่วไป/QR เข้าหน้าเจ้าหน้าที่ |
| `checkmember.php` | รับฟอร์มล็อกอิน → ตั้ง session → พาไปหน้าแรกตามระดับ |
| `user_roles.php` | ระดับผู้ใช้ + สิทธิ์เมนูต่อหน่วยงาน (`ur_perms`, `ur_home`, `ur_is_reporter`, `ur_migrate`) |
| `password.php` | `pw_hash` / `pw_verify` (bcrypt + รองรับ md5×3 แบบเดิม) |
| `remember_login.php` | token จดจำการเข้าสู่ระบบ 30 วัน (ตาราง `tb_login_token`) |
| `web_push.php` | Web Push: VAPID, คิวข้อความ, ส่งถึงผู้ใช้/หน่วยงาน/ผู้แจ้ง |
| `pwa_head.php` | แท็ก PWA ใน `<head>` + กันซูม/เลื่อนซ้าย-ขวาบนมือถือ |
| `repair_track.php` · `repair_hold.php` · `repair_chat.php` · `repair_remind.php` | ติดตามงาน (ลิงก์ track) · พักงาน · แชท · เตือนช่าง |
| `sla_alert.php` · `pm_alert.php` | งานเบื้องหลัง: เตือนเกิน SLA · แจ้งเตือน PM |
| `mail_settings.php` | ค่า SMTP กลาง (ตาราง `app_mail_settings`) + ทดสอบส่ง |
| `user_invite.php` | ลิงก์เชิญสมัครสมาชิกของหน่วยงาน |

---

## 4. หน้าหลักและการนำทาง

```
login.php ──► config_ctrl/checkmember.php ──► ur_home()
                                               ├─ main.php   (เจ้าหน้าที่: Super Admin / Admin / หัวหน้าช่าง / ช่าง)
                                               └─ main2.php  (ผู้ใช้งานทั่วไป / บัญชี QR — แจ้งซ่อม + ติดตามงาน + แชท)
```

- **main.php / main2.php** มี `allMenuItems` (JS) → กรองตาม `rolePerms` (จาก `ur_perms`) → วาด sidebar และแถบเมนูล่าง (มือถือ/แท็บเล็ตจอสัมผัส, class `html.bn-mode`)
- **`navigate('page.php', '?query')`** โหลดหน้าเนื้อหาเข้า `#content-iframe` และเก็บใน URL hash เช่น `main.php#maintenance_info.php?id=123` (กดลิงก์จากแจ้งเตือนก็เปิดหน้าตรงนั้นได้)
- หน้าเนื้อหาเรียกของหน้าโครงผ่าน `window.parent` เช่น `parent.navigate(...)`, `parent.refreshChatBadge()`
- หน้าเนื้อหาส่วนใหญ่มี **2 layout**: ตาราง (จอคอม) และการ์ด (มือถือ) ในไฟล์เดียวกัน
- **ไม่ต้องล็อกอิน:** `track.php?t=` (ติดตามงานด้วยโทเคน + แชท) · `register.php?t=` (สมัครด้วยลิงก์เชิญ) · `install.php` · `repair_evaluation.php` (แบบประเมิน) · `login_qr.php` / `config_ctrl/qr_autologin.php` (ล็อกอินด้วย QR ของหน่วยงาน)

---

## 5. หน่วยงาน ระดับผู้ใช้ และสิทธิ์

- **หน่วยงาน (agency)** = ลูกค้า/อาคาร — ตาราง `tb_agency` · ข้อมูลเกือบทุกตารางผูก `ag_id` · หน่วยงานที่หมดสัญญา (`ag_end_date`) ล็อกอินไม่ได้ (`agency_contract.php`)
- **ระดับผู้ใช้** (`tb_user.user_level`):

| ระดับ | ใช้หน้า | หมายเหตุ |
|---|---|---|
| `super_admin` | main.php | ดูแลทุกหน่วยงาน (เลือกหน่วยงานที่หัวจอ) · ตั้งค่าส่วนกลาง (อีเมล) |
| `admin` | main.php | ผู้ดูแลของหน่วยงาน |
| `technician_lead` | main.php | หัวหน้าช่าง |
| `technician` | main.php | ช่าง (PM: ใช้ได้เฉพาะโหมดหน้างาน) |
| `employer` | main2.php | **ผู้ใช้งานทั่วไป** (ผู้แจ้งซ่อม) |
| บัญชี QR (`$_SESSION['is_qr_user']`) | main2.php | บัญชีกลางของหน่วยงานสำหรับสแกนแจ้งซ่อม |

- **สิทธิ์เมนู:** ตาราง `tb_agency_role_permission (ag_id, role, perm_key, can_view)` — ตั้งแยกตามระดับที่หน้า `agency.php` · perm_key เช่น `repair_request`, `repair_data`, `meter_data`, `machine_data`, `stock_manage`, `pm_plan`, `work_history`, `repair_chat`
- **ผู้ใช้งานทั่วไป/QR** ถูกกันไม่ให้เปิดหน้าของเจ้าหน้าที่ที่ `checksession.php` (พิมพ์ URL เองก็พากลับ main2.php)
- **สมัครสมาชิกเอง:** Admin สร้างลิงก์/QR เชิญที่ ตั้งค่าผู้ใช้งาน → `register.php` → ได้ระดับ `employer` ของหน่วยงานนั้นทันที

---

## 6. ล็อกอินและเซสชัน

- **รหัสผ่าน:** `password_hash()` (bcrypt) — บัญชีเก่าที่เป็น `md5(md5(md5()))` ยังล็อกอินได้ และถูกแปลงเป็นแบบใหม่ตอนล็อกอินสำเร็จ (`pw_upgrade`)
  ⚠️ แอป Expo เดิม (`API_es/login.php`) เทียบ md5 ตรง ๆ — บัญชีที่แปลงแล้วใช้แอปนั้นไม่ได้
- **Session PHP** + `$_SESSION['session_time']` — ไม่ได้ใช้งานเกิน 1 ชม. ถือว่าหมดอายุ **เว้นแต่** มี token "จดจำการเข้าสู่ระบบ" (cookie `easypro_rm`, 30 วัน) → สร้าง session คืนให้เอง
- `handle_keepalive.php` — main/main2 เรียกทุก 5 นาที และตอนกลับมาที่แอป เพื่อต่ออายุ/กู้ session
- ตัวแปร session ที่ใช้บ่อย: `sess_user_id_es` (username), `sess_user_level_es`, `sess_user_agency` (ag_id ที่เลือกอยู่), `sess_agency_name`, `is_qr_user`
- ทุก API ที่ต้องล็อกอินตรวจ `$_SESSION['sess_user_id_es']` เอง และใช้ **หน่วยงานจาก session** (ไม่เชื่อ `ag_id` ที่ส่งมาจากหน้าเว็บ)

---

## 7. โมดูลหลัก

| โมดูล | หน้า | API / โค้ดร่วม | ตารางหลัก |
|---|---|---|---|
| หน้าหลัก (Dashboard) | `dashboard.php`, `dashboard_sla.php` | `get_all_dashboard.php` | — |
| แจ้งซ่อม | `maintenance_request.php` | `save_repair_api2.php` | `repair_requests` |
| ข้อมูลแจ้งซ่อม (จัดการงาน) | `maintenance_info.php` | `handle_repair_requests.php` (+ บันทึกบางส่วนผ่าน `maintenance_info.php?action=`) | `repair_requests`, `repair_request_responsible` |
| พักงาน / อะไหล่ | (ใน maintenance_info) `js/repair-hold.js` | `handle_repair_hold.php`, `config_ctrl/repair_hold.php` | `repair_holds`, `repair_hold_parts` |
| ติดตามงาน (ผู้แจ้ง) | `my_repairs.php`, `track.php` | `handle_my_repairs.php`, `config_ctrl/repair_track.php` | `repair_track` |
| แชท | `chat.php`, `my_chats.php`, `js/repair_chat.js` | `handle_repair_chat.php`, `handle_chat_inbox.php` | `repair_chat_messages`, `repair_chat_reads` |
| เตือนช่าง (งานพัก) | (ใน my_repairs / track) | `handle_repair_remind.php` | `repair_reminders` |
| ประเมินความพึงพอใจ | `repair_evaluation.php` | `repair_evaluation_api.php` | — |
| ประวัติงานช่าง | `work_history.php` | `handle_work_history.php` | — |
| มิเตอร์ | `meter_info.php` | `handle_meter_info.php`, `handle_meters*.php` | `tb_meter` |
| เครื่องจักร / ทรัพย์สิน | `machine_info.php`, `machine_history_view.php` | `handle_machine_info.php`, `handle_machine_docs.php` | `tb_ass_list` |
| สต็อก / PR | `stock.php` | `handle_stock*.php`, `handle_spares.php`, `handle_wh_stock.php` | `tb_repair_product`, … |
| PM (บำรุงรักษาเชิงป้องกัน) | `pm.php` + `pm_*.php` | `handle_pm_*.php`, `pm_plan_functions.php` | `pm_plans`, `pm_plan_events`, … |
| แจ้งเตือน (กระดิ่ง) | dropdown ใน main.php, `notifications.php` | `notification_api.php` | `notifications`, `notification_reads` |
| หน่วยงาน / ผู้ใช้ | `agency.php`, `settings_user.php` | `api_agency.php`, `api_user.php`, `handle_user.php`, `handle_invite.php` | `tb_agency`, `tb_user`, `tb_agency_role_permission` |
| ตั้งค่า | `settings.php` → `settings_*.php` | `handle_*` ตามหัวข้อ | `job_sla_settings`, `app_mail_settings`, … |
| คู่มือ | `tutorial.php` | `manual/shots.json` | — |

**สถานะงานซ่อม** (`repair_requests.status`): `pending` (รอรับงาน) → `inprogress` → `completed` → `feedback` (ประเมินแล้ว) · `cancel` · การพักงานเก็บแยกที่ `repair_holds` · เลขที่ใบงาน `rp_format` สร้างตามรูปแบบของหน่วยงาน (`config_ctrl/gen_agency_format.php`)

**SLA** (`settings_job_sla.php` → `job_sla_settings`): ต่อหน่วยงาน × ประเภทงาน (`repair_requests.job_type` = `rps_id`) — SLA 1 = แจ้ง → รับงาน · SLA 2 = รับงาน → ปิดงาน

---

## 8. แจ้งเตือน: กระดิ่ง · Web Push · cron

**กระดิ่ง** — ตาราง `notifications (type, related_id, rp_format, created_at)` ไม่มีคอลัมน์หน่วยงาน: `notification_api.php` กรองหน่วยงานโดย JOIN จาก `related_id` ไปที่ตารางของประเภทนั้น (เช่น `repair_requests.ag_id`) — **เพิ่มประเภทใหม่ต้องเพิ่มใน `n.type IN (...)` ทั้ง 2 จุด** + ข้อความใน `notification_api.php` + การคลิกใน `main.php` (`openNotification`) และ `notifications.php`

**Web Push** (ทำงานแม้ปิดแอป):
```
เหตุการณ์ (แจ้งซ่อม / แชท / เตือนช่าง / SLA …)
  └─ wp_notify_users / wp_notify_agency_staff / wp_notify_reporter   (config_ctrl/web_push.php)
       ├─ บันทึกข้อความลงคิว push_queue (ต่อเครื่อง)
       └─ ส่ง push "ไม่มีเนื้อหา" + VAPID ไปที่บริการของเบราว์เซอร์ (FCM ฯลฯ)
sw.js (ในเครื่อง) ได้ push → POST push_pull.php {endpoint} → ได้ข้อความ 1 รายการ → แสดงแจ้งเตือน
```
- push ไม่มีเนื้อหาเพราะการเข้ารหัส payload ต้องใช้ฟังก์ชันที่ PHP 7.x ไม่มี — ข้อความจึงอยู่ในคิวแล้วให้เครื่องดึงเอง
- กุญแจ VAPID สร้างครั้งแรกอัตโนมัติ เก็บในตาราง `push_vapid` (ไม่อยู่ในโค้ด)
- เครื่องสมัครที่ `push_subscribe.php` (`js/push.js` → `window.EasyPush`) · ทดสอบได้จากเมนู "ทดสอบแจ้งเตือน"
- iPhone: รับ Web Push ได้เฉพาะเมื่อติดตั้งแอปลงหน้าจอโฮม (iOS 16.4+)

**งานเบื้องหลัง** — `cron.php` (เตือนงานเกิน SLA รับงาน + แจ้งเตือน PM)
```
*/5 * * * * php /home/<user>/public_html/es/cron.php
```
ไม่ได้ตั้ง cron ก็ยังทำงาน แต่เฉพาะตอนมีคนเปิดแอป (`notification_api.php` เรียกหลังตอบหน้าเว็บ ไม่เกินนาทีละครั้ง)

---

## 9. PWA (ติดตั้งเป็นแอป)

- `config_ctrl/pwa_head.php` — include ใน `login.php`, `main.php`, `main2.php`, `install.php`, `register.php`: manifest, ไอคอน, ลงทะเบียน `sw.js?v=<mtime>`, กันซูม + กันทั้งหน้าเลื่อนซ้าย-ขวา (รวมหน้าใน iframe)
- `manifest.php` — `start_url = app.php` (เลือกหน้าแรกตามผู้ใช้ตอนเปิดแอป) · `scope = ./` (โฟลเดอร์ที่ติดตั้ง — **ห้ามมีลิงก์/redirect ไปโฟลเดอร์อื่น** ไม่งั้นแอปขึ้นแถบ URL)
- `sw.js` — ไม่ cache หน้า PHP (ดึงจาก server ทุกครั้ง) · มีหน้า `offline.html` · รับ Web Push · **แก้ไฟล์นี้ให้เปลี่ยน `VERSION`**
- `install.php` — หน้าติดตั้งตามรุ่นเครื่อง (Android / iPhone / คอม) · `app_version.php` + `js/app_update.js` — แจ้ง/โหลดหน้าใหม่เมื่ออัปโหลดเวอร์ชันใหม่

---

## 10. อีเมล

- ใช้ PHPMailer v5.0.2 ผ่าน SMTP — **ค่า SMTP ตั้งที่ ตั้งค่าข้อมูล → ระบบ (Super Admin) → ตั้งค่าอีเมล** (`settings_mail.php`, ตาราง `app_mail_settings`) มีปุ่มทดสอบการเชื่อมต่อ / ส่งอีเมลทดสอบ
- ผู้ใช้: `repair_evaluation_api.php` (ส่งแบบประเมิน) · `send_repair_email.php` (แจ้งซ่อมทางอีเมล) — ยังไม่บันทึกที่หน้าตั้งค่า => ใช้ค่าเดิมในไฟล์
- PHPMailer รุ่นนี้ `echo` ข้อความ error ออกมาเอง — ครอบ `Send()` ด้วย `ob_start()/ob_end_clean()` ใน API ที่ตอบ JSON

---

## 11. ฐานข้อมูล

- DB หลัก: `happylandc_wha` · ตารางเดิมขึ้นต้น `tb_` (`tb_user`, `tb_agency`, `tb_area*`, `tb_meter`, `tb_ass_list`, …) · ตารางใหม่ใช้ชื่อเต็ม (`repair_*`, `push_*`, `pm_*`, `app_*`)
- **ตารางใหม่สร้างเองจากโค้ด** ตอนใช้ครั้งแรก (`CREATE TABLE IF NOT EXISTS` ในฟังก์ชัน `*_ensure()` เช่น `wp_ensure`, `rc_ensure`, `inv_ensure`, `sla_alert_ensure`, `ms_ensure`) — ไม่ต้องรัน migration ตอน deploy
- **ย้ายข้อมูลครั้งเดียว** ใช้ตาราง `app_migrations (name, done_at)` + `GET_LOCK` กันรันซ้อน (ดู `ur_migrate()` ใน `config_ctrl/user_roles.php`)
- ตารางใหม่ควรมีคอลัมน์ `created_at, created_by, updated_at, updated_by`
- สคริปต์ที่ต้องรันมืออยู่ใน `sql/` (ชื่อขึ้นต้นด้วยวันที่)

---

## 12. ขึ้นเซิร์ฟเวอร์ (deploy)

- Production: `https://happylandgroup.biz/es/` (โฟลเดอร์ `/es/` · มีชุดทดสอบที่ `/es1/`) — อัปโหลดไฟล์ด้วยมือ (ไม่มี CI)
- **ฉบับอัปโหลด (ย่อ/obfuscate JS):**
  ```bash
  cd tools/build && npm install      # ครั้งแรก
  node tools/build/build.js          # ทั้งหมด → build/
  node tools/build/build.js main.php js/push.js   # เฉพาะไฟล์
  ```
  อัปโหลดไฟล์จาก `build/` แทนต้นฉบับ (path เดียวกัน) · ไฟล์อื่น (รูป, `config_ctrl/`, ไลบรารี) อัปโหลดจากต้นฉบับ
- `config_ctrl/connect.php` บน server ตั้งแยก (ไม่อยู่ใน git) — ควรใช้ `mysqli_set_charset($connect, 'utf8mb4')`
- ตั้ง cron `cron.php` ทุก 5 นาที (ดูข้อ 8)
- Web Push / ติดตั้งแอปต้องเป็น **https**

---

## 13. ข้อตกลงและข้อควรระวัง

- **PHP 7.1–7.3 บน production** — ห้ามใช้ `fn() =>`, `??=`, `?->`, `match`, named arguments, `str_contains` / `str_starts_with` ฯลฯ (`??`, `intdiv`, `random_bytes`, `password_hash` ใช้ได้) · ตรวจด้วย `php -l`
- **ห้ามฝัง URL/โฟลเดอร์** (`https://happylandgroup.biz/es/...`) — ใช้ path สัมพัทธ์ หรือคำนวณจากโฟลเดอร์ที่รันอยู่ (ระบบรันได้ทั้ง `/es/`, `/es1/`, localhost)
- **Tailwind CDN สร้าง CSS หลังใส่ element ลงหน้า** — ถ้าต้องวัดขนาดทันทีหลังสร้าง element ใช้ inline style แทนคลาส arbitrary (`min-w-[220px]` ฯลฯ)
- **utf8mb4 / อีโมจิ:** ข้อความแจ้งเตือนมีอีโมจิ — การเชื่อมต่อแบบ `utf8` + MySQL strict จะบันทึกไม่ได้
- **ข้อความ JSON:** API ห้ามมี output อื่นปน (warning, echo ของไลบรารี) — `ini_set('display_errors','0')` และ `ob_start()` รอบไลบรารีที่ echo เอง
- **ความปลอดภัย:** ใช้ prepared statement กับค่าจากผู้ใช้ · ใช้หน่วยงานจาก session · ตรวจระดับผู้ใช้ใน API ทุกครั้ง (หน้าเว็บซ่อนปุ่มอย่างเดียวไม่พอ) · ห้ามเก็บรหัสผ่าน/คีย์ในโค้ด
- **ไฟล์หลายไฟล์ใช้ CRLF** — เวลาแก้ด้วยสคริปต์ให้คงรูปแบบบรรทัดเดิม
- คอมเมนต์ในโค้ดเขียนภาษาไทย อธิบาย "ทำไม" และไฟล์/ฟังก์ชันที่เกี่ยวข้อง — หัวไฟล์ใหม่ควรบอกว่าไฟล์ทำอะไร ใครเรียก และรับ/ส่งอะไร
