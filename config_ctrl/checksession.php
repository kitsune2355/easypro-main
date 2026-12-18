<?php 
	error_reporting(E_ALL ^ E_NOTICE);
	@session_start();
	
	if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// โหมดดูในมุมมองผู้ใช้ของ Super Admin = อ่านอย่างเดียว (ไม่มีผลกับผู้ใช้ปกติ)
require_once __DIR__ . '/view_as_guard.php';

// login.php ในโฟลเดอร์ของระบบที่เปิดอยู่ (/es/, /es1/, localhost ...) — ไม่ฝังโดเมน/โฟลเดอร์
//  แอปที่ติดตั้ง (PWA) ใช้ได้เฉพาะในโฟลเดอร์ที่ติดตั้ง ถ้าพาไปโฟลเดอร์อื่น Chrome จะแสดงแถบ URL ด้านบน
$loginUrl = 'login.php';
$ckRoot = str_replace('\\', '/', (string)realpath(dirname(__DIR__)));
$ckDir  = str_replace('\\', '/', (string)realpath(dirname((string)($_SERVER['SCRIPT_FILENAME'] ?? ''))));
if ($ckRoot !== '' && $ckDir !== '' && strpos($ckDir . '/', $ckRoot . '/') === 0) {
    $ckSub  = substr($ckDir, strlen($ckRoot));                                       // โฟลเดอร์ย่อยของสคริปต์ใต้รากระบบ เช่น '' หรือ '/config_ctrl'
    $ckPath = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/')));
    if ($ckSub === '' || substr($ckPath, -strlen($ckSub)) === $ckSub) {
        $loginUrl = rtrim(substr($ckPath, 0, strlen($ckPath) - strlen($ckSub)), '/') . '/login.php';
    }
}

/* ??????? session ????????????? login */
/* จดจำการเข้าสู่ระบบ 30 วัน (config_ctrl/remember_login.php): session หาย => สร้างคืนจาก token */
require_once __DIR__ . '/remember_login.php';
if ((empty($_SESSION['sess_user_id_es']) || empty($_SESSION['sess_user_level_es'])) && !empty($_COOKIE[RM_COOKIE])) {
    rm_restore(isset($connect) ? $connect : null);
}

if (
    empty($_SESSION['sess_user_id_es']) ||
    empty($_SESSION['sess_user_level_es'])
) {
    session_unset();
    session_destroy();

    header("Location: " . $loginUrl);
    exit();
}

/* ??????????? session_time ???????? */
if (empty($_SESSION['session_time'])) {
    $_SESSION['session_time'] = time();
}

/* ??????????? 1 ??????? */
$overtime = time() - (int)$_SESSION['session_time'];

/* หน่วยงานหมดสัญญาระหว่างที่ยังล็อกอินอยู่ => ออกจากระบบพร้อมข้อความ (super_admin ใช้งานต่อได้) */
if ($_SESSION['sess_user_level_es'] !== 'super_admin' && empty($_SESSION['sess_viewas']) && !empty($_SESSION['sess_ag_end_date'])) {
    require_once __DIR__ . '/agency_contract.php';
    if (agc_is_expired($_SESSION['sess_ag_end_date'])) {
        agc_block(agc_message([['name' => (string)($_SESSION['sess_agency_name'] ?? ''), 'end' => $_SESSION['sess_ag_end_date']]]), $loginUrl);
    }
}

// ไม่ได้ใช้งานเกิน 1 ชั่วโมง => ออกจากระบบ เว้นแต่ยังมี token จดจำการเข้าสู่ระบบของผู้ใช้คนนี้
if ($overtime > 3600 && !rm_valid_for_session(isset($connect) ? $connect : null)) {
    session_unset();
    session_destroy();

    header("Location: " . $loginUrl);
    exit();
}

/* ระดับผู้ใช้ (config_ctrl/user_roles.php): ย้ายข้อมูลครั้งแรก + อ่านระดับล่าสุดจากฐานข้อมูล */
require_once __DIR__ . '/user_roles.php';
if (!empty($connect)) { ur_migrate($connect); ur_sync_level($connect); }

/* ผู้ใช้งานทั่วไป (employer) หรือเข้าผ่าน QR Code (บัญชีกลางของหน่วยงาน — config_ctrl/qr_autologin.php) => ใช้ได้เฉพาะ main2.php (แจ้งซ่อม / ติดตามงานแจ้งซ่อม)
   หน้าเมนูของระบบเต็ม (main.php ฯลฯ) พิมพ์ URL เข้าเองก็ไม่ได้ => พากลับ main2.php ทั้งหน้าต่าง (กัน main2 ซ้อนในกรอบ)
   ไม่บล็อกไฟล์ handler / API ที่หน้าแจ้งซ่อมเรียกใช้ */
if (ur_is_reporter()) {
    $qrScript = strtolower(basename($_SERVER['SCRIPT_NAME'] ?? ''));
    $qrBlocked = ['main.php', 'dashboard.php', 'maintenance_info.php', 'work_history.php', 'meter_info.php', 'machine_info.php',
                  'stock.php', 'pm.php', 'settings.php', 'agency.php', 'notifications.php', 'chat.php'];   // display_settings.php / tutorial.php เปิดได้ (เมนู main2: การแสดงผล · คู่มือสำหรับผู้แจ้ง)
    if (in_array($qrScript, $qrBlocked, true) || strpos($qrScript, 'settings_') === 0 || strpos($qrScript, 'agency_') === 0) {
        $qrHome = 'main2.php#maintenance_request.php';
        if (!headers_sent()) header('Content-Type: text/html; charset=utf-8');
        // อยู่ในกรอบของ main2 => เปลี่ยนเฉพาะกรอบเป็นหน้าแจ้งซ่อม (เปลี่ยน # ของหน้าบนอย่างเดียวเบราว์เซอร์ไม่โหลดใหม่) · เปิดตรง => ไป main2
        echo '<!DOCTYPE html><meta charset="utf-8"><script>if (window.top !== window) location.replace("maintenance_request.php"); else location.replace(' . json_encode($qrHome) . ');</script>'
           . '<noscript><a href="' . $qrHome . '">กลับหน้าแจ้งซ่อม</a></noscript>';
        exit();
    }
}

/* ??????? session */
$_SESSION['session_time'] = time();
rm_sync(isset($connect) ? $connect : null);   // เก็บสำเนา session ล่าสุด (เช่น เปลี่ยนหน่วยงาน)
	
	$sess_member_id			= $_SESSION['sess_member_id'];
	$sess_id				= $_SESSION['sess_id_es'];
	$sess_user_id			= $_SESSION['sess_user_id_es'];
	$sess_user_code			= $_SESSION['sess_user_code'];
	$sess_member_status		= $_SESSION['sess_member_status'];
	$sess_user_password		= $_SESSION['sess_user_password'];
	$sess_user_name			= $_SESSION['sess_user_name_es'];
	$sess_user_fname		= $_SESSION['sess_user_fname_es']; 
	$sess_user_position		= $_SESSION['sess_user_position_es'];
	$sess_user_level		= $_SESSION['sess_user_level_es'];
	$sess_user_dep_id		= $_SESSION['sess_user_dep_id'];
	$sess_user_email		= $_SESSION['sess_user_email_es'];
	$sess_tmp_usr_id		= $_SESSION['sess_tmp_usr_id_es'];
	$sess_server_id			= $_SESSION['sess_server_id_es'];
	$sess_business_title	= $_SESSION['sess_business_title'];
	$sess_SYSTEM_CTRL		= $_SESSION['sess_SYSTEM_CTRL'];
	$sess_chk_cashire		= $_SESSION['sess_chk_cashire'];		
	$sess_chk_tax		 	= $_SESSION['sess_chk_tax'];			
	$sess_chk_it			= $_SESSION['sess_chk_it'];			
	$sess_chk_finance		= $_SESSION['sess_chk_finance'];		
	$sess_mem_expire		= $_SESSION['sess_mem_expire'];
	$actual_link 			= 'http://'.$_SERVER['HTTP_HOST'];
	$sess_user_shop 		= $_SESSION['sess_user_shop'];	
	$sess_status_login		= $_SESSION['sess_status_login'];
	$sess_buttoncontorno	= $_SESSION['sess_buttoncontorno'];
	$sess_agency_name		= $_SESSION['sess_agency_name'];
	$sess_agency_code		= $_SESSION['sess_agency_code'];
	$sess_user_agency		= $_SESSION['sess_user_agency'];
	 
	
	$sess_username	   	    = $_SESSION['sess_username'];
	$sess_userfname	   	    = $_SESSION['sess_user_fname'];
	$sess_position_level    = $_SESSION['sess_position_level'];
	$needAgencyPopupES    	= $_SESSION['needAgencyPopupES']; 
	$sess_Ag_mul			= $_SESSION['sess_Ag_mul'];
	$sess_user_agency_es    = $_SESSION['sess_user_agency'];	
	
	
	$sess_ag_start_date    	= $_SESSION['sess_ag_start_date'];	
	$sess_ag_end_date    	= $_SESSION['sess_ag_end_date'];	
	
	 
	 
	 
?>