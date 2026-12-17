<?php
// config_ctrl/app_version.php — เลขเวอร์ชันของแอป = เวลาแก้ไขล่าสุดของไฟล์หน้าเว็บ (หน้า .php / js / css)
//  อัปโหลดไฟล์หน้าเว็บใหม่ => เลขเปลี่ยนเอง ไม่ต้องแก้มือ · js/app_update.js เทียบกับเลขที่ฝังในหน้า แล้วโหลดหน้าใหม่ให้
//  ไม่นับไฟล์ฝั่ง server ล้วน (handle_ / get_ / api_ / *_api.php / cron ...) — แก้แล้วมีผลทันทีอยู่แล้ว ไม่ต้องโหลดหน้าใหม่
//  PHP 7.1+ (production)
if (!function_exists('app_version')) {
    function app_version() {
        static $v = null;
        if ($v !== null) return $v;
        $root = dirname(__DIR__);
        $files = array_merge(
            glob($root . '/*.php') ?: [], glob($root . '/js/*.js') ?: [], glob($root . '/css/*.css') ?: [],
            [$root . '/config_ctrl/pwa_head.php', $root . '/sw.js']
        );
        $max = 0;
        foreach ($files as $f) {
            if (preg_match('/^(handle_|get_|api_|process_|save_|send_|push_|cron|app_version)|_api\.php$/', basename($f))) continue;
            $t = (int)@filemtime($f);
            if ($t > $max) $max = $t;
        }
        return $v = (string)$max;
    }
}
