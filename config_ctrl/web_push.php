<?php
// config_ctrl/web_push.php — Web Push สำหรับแอป EasyPro (PWA · sw.js) — ฟรี ไม่พึ่งบริการ/ไลบรารีภายนอก
//  - push แบบไม่มีเนื้อหา + VAPID (ES256): ไม่ต้องเข้ารหัส payload (ต้องใช้ openssl_pkey_derive ซึ่งมีใน PHP 7.3+)
//    sw.js ได้ push แล้วดึงข้อความจาก push_pull.php (คิว push_queue) มาแสดงเอง
//  - กุญแจ VAPID สร้างครั้งแรกอัตโนมัติ เก็บในตาราง push_vapid (ไม่อยู่ใน git)
//  - การสมัครรับแจ้งเตือน: push_subscriptions (ต่อเครื่อง/เบราว์เซอร์) — push_subscribe.php
//  ใช้: wp_notify_agency_staff() งานแจ้งซ่อมใหม่ · wp_notify_users() / wp_notify_subs() ข้อความแชท
//  PHP 7.1+ (production) · ต้องมี extension openssl + curl

if (!function_exists('wp_ensure')) {

    function wp_ensure($connect) {
        static $done = false;
        if ($done) return;
        $done = true;
        mysqli_query($connect, "CREATE TABLE IF NOT EXISTS push_vapid (
            id TINYINT NOT NULL PRIMARY KEY, private_pem TEXT NOT NULL, public_key VARCHAR(120) NOT NULL, created_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        mysqli_query($connect, "CREATE TABLE IF NOT EXISTS push_subscriptions (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            ep_hash CHAR(64) NOT NULL,
            endpoint TEXT NOT NULL,
            user_id VARCHAR(50) NOT NULL DEFAULT '',
            ag_id VARCHAR(15) NOT NULL DEFAULT '',
            is_qr TINYINT NOT NULL DEFAULT 0,
            user_agent VARCHAR(255) NULL,
            created_at DATETIME NOT NULL,
            last_seen DATETIME NULL,
            fail_count SMALLINT NOT NULL DEFAULT 0,
            UNIQUE KEY uq_push_ep (ep_hash),
            KEY idx_push_user (user_id),
            KEY idx_push_ag (ag_id, is_qr)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        mysqli_query($connect, "CREATE TABLE IF NOT EXISTS push_queue (
            id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            sub_id INT NOT NULL,
            title VARCHAR(150) NOT NULL,
            body VARCHAR(500) NOT NULL DEFAULT '',
            url VARCHAR(255) NOT NULL DEFAULT '',
            tag VARCHAR(80) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            pulled_at DATETIME NULL,
            KEY idx_pq_sub (sub_id, pulled_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // เครื่องที่ติดตามงาน (ผู้แจ้ง) — รับแจ้งเตือนข้อความแชทของงานนั้น
        mysqli_query($connect, "CREATE TABLE IF NOT EXISTS push_watch (
            sub_id INT NOT NULL, rp_id INT NOT NULL, created_at DATETIME NOT NULL,
            PRIMARY KEY (sub_id, rp_id), KEY idx_pw_rp (rp_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    function wp_b64u($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }

    // Windows (เครื่องพัฒนา) ต้องระบุ openssl.cnf ตอนสร้างกุญแจ — Linux (server) ไม่ต้อง
    function wp_ssl_cfg() {
        $c = ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC];
        if (DIRECTORY_SEPARATOR === '\\' && !getenv('OPENSSL_CONF')) {
            foreach ([dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf', 'C:/php83/extras/ssl/openssl.cnf'] as $f) if (is_file($f)) { $c['config'] = $f; break; }
        }
        return $c;
    }

    // ['pem' => private key PEM, 'pub' => public key (base64url, 65 bytes uncompressed)] — สร้างครั้งแรกถ้ายังไม่มี
    function wp_vapid($connect) {
        static $k = null;
        if ($k) return $k;
        wp_ensure($connect);
        $r = mysqli_query($connect, "SELECT private_pem, public_key FROM push_vapid WHERE id = 1");
        if ($r && ($row = mysqli_fetch_assoc($r))) return $k = ['pem' => $row['private_pem'], 'pub' => $row['public_key']];
        $cfg = wp_ssl_cfg();
        $key = openssl_pkey_new($cfg);
        if (!$key) return null;
        $d = openssl_pkey_get_details($key);
        $pub = wp_b64u("\x04" . str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT));
        if (!openssl_pkey_export($key, $pem, null, $cfg)) return null;
        $st = mysqli_prepare($connect, "INSERT IGNORE INTO push_vapid (id, private_pem, public_key, created_at) VALUES (1, ?, ?, NOW())");
        mysqli_stmt_bind_param($st, 'ss', $pem, $pub);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
        $k = null;
        return wp_vapid($connect);   // อ่านค่าที่บันทึกจริง (กันสร้างซ้อนกันสองคำขอ)
    }

    // ลายเซ็น ECDSA แบบ DER => R||S (64 bytes) ตามที่ JWT ES256 ต้องการ
    function wp_der2raw($der) {
        $o = 2;
        if ((ord($der[1]) & 0x80)) $o += ord($der[1]) & 0x7f;
        $parts = [];
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$o + 1]);
            $v = substr($der, $o + 2, $len);
            $parts[] = str_pad(ltrim($v, "\0"), 32, "\0", STR_PAD_LEFT);
            $o += 2 + $len;
        }
        return $parts[0] . $parts[1];
    }

    // Authorization header ของ VAPID สำหรับ endpoint นี้ (aud = origin ของบริการ push)
    function wp_vapid_header($connect, $endpoint) {
        $k = wp_vapid($connect);
        if (!$k) return '';
        $u = parse_url($endpoint);
        $aud = $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '');
        $h = wp_b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $p = wp_b64u(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => 'mailto:no-reply@proactivemanagement.co.th'], JSON_UNESCAPED_SLASHES));
        if (!openssl_sign($h . '.' . $p, $der, $k['pem'], OPENSSL_ALGO_SHA256)) return '';
        return 'vapid t=' . $h . '.' . $p . '.' . wp_b64u(wp_der2raw($der)) . ', k=' . $k['pub'];
    }

    // ผลการส่งของแต่ละเครื่อง: 404/410 = เครื่องยกเลิกการสมัครแล้ว => ลบ · ล้มเหลวอื่น ๆ นับไว้ (ครบ 20 ครั้งเลิกส่ง)
    function wp_mark($connect, $id, $code) {
        $id = (int)$id;
        if ($code === 404 || $code === 410) {
            mysqli_query($connect, "DELETE FROM push_queue WHERE sub_id = $id");
            mysqli_query($connect, "DELETE FROM push_watch WHERE sub_id = $id");
            mysqli_query($connect, "DELETE FROM push_subscriptions WHERE id = $id");
        } elseif ($code >= 200 && $code < 300) {
            mysqli_query($connect, "UPDATE push_subscriptions SET fail_count = 0 WHERE id = $id");
        } else {
            mysqli_query($connect, "UPDATE push_subscriptions SET fail_count = fail_count + 1 WHERE id = $id");
        }
    }

    // ส่ง push (ไม่มีเนื้อหา) ไปหลายเครื่องพร้อมกัน (curl_multi) — คืนจำนวนที่ส่งสำเร็จ
    function wp_send_many($connect, array $subs) {
        if (!$subs || !function_exists('curl_multi_init')) return 0;
        $mh = curl_multi_init();
        $hs = [];
        foreach ($subs as $s) {
            $auth = wp_vapid_header($connect, $s['endpoint']);
            if ($auth === '') continue;
            $ch = curl_init($s['endpoint']);
            curl_setopt_array($ch, [
                CURLOPT_POST => true, CURLOPT_POSTFIELDS => '', CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 8,
                CURLOPT_HTTPHEADER => ['TTL: 86400', 'Urgency: high', 'Content-Length: 0', 'Authorization: ' . $auth],
            ]);
            curl_multi_add_handle($mh, $ch);
            $hs[] = [$ch, (int)$s['id']];
        }
        do {
            $st = curl_multi_exec($mh, $running);
            if ($running) curl_multi_select($mh, 1.0);
        } while ($running && $st === CURLM_OK);
        $ok = 0;
        foreach ($hs as $h) {
            $code = (int)curl_getinfo($h[0], CURLINFO_HTTP_CODE);
            if ($code >= 200 && $code < 300) $ok++;
            wp_mark($connect, $h[1], $code);
            curl_multi_remove_handle($mh, $h[0]);
            curl_close($h[0]);
        }
        curl_multi_close($mh);
        return $ok;
    }

    // ใส่ข้อความลงคิวของแต่ละเครื่อง แล้วส่ง push ปลุก — $msg: title, body, url, tag
    function wp_notify_subs($connect, array $subs, array $msg) {
        if (!$subs) return 0;
        wp_ensure($connect);
        $uniq = [];
        foreach ($subs as $s) $uniq[(int)$s['id']] = $s;
        $subs = array_values($uniq);
        $title = mb_substr((string)(isset($msg['title']) ? $msg['title'] : 'EasyPro'), 0, 150);
        $body = mb_substr((string)(isset($msg['body']) ? $msg['body'] : ''), 0, 500);
        $url = mb_substr((string)(isset($msg['url']) ? $msg['url'] : 'main.php'), 0, 255);
        $tag = mb_substr((string)(isset($msg['tag']) ? $msg['tag'] : ''), 0, 80);
        // ข้อความมีอีโมจิ (🔧 🟡 💬) — การเชื่อมต่อต้องเป็น utf8mb4 ไม่งั้นบันทึกคิวไม่ได้ (MySQL strict) แต่ push ยังส่งไป
        //  => เครื่องดึงคิวไม่เจอ ขึ้น "มีการแจ้งเตือนใหม่" · ตั้ง utf8mb4 ชั่วคราวแล้วคืนค่าเดิม
        $prevCs = (string)mysqli_character_set_name($connect);
        if (strtolower($prevCs) !== 'utf8mb4') mysqli_set_charset($connect, 'utf8mb4');
        $st = mysqli_prepare($connect, "INSERT INTO push_queue (sub_id, title, body, url, tag, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
        $queued = [];
        foreach ($subs as $s) {
            $sid = (int)$s['id'];
            mysqli_stmt_bind_param($st, 'issss', $sid, $title, $body, $url, $tag);
            if (mysqli_stmt_execute($st)) { $queued[] = $s; continue; }
            // บันทึกไม่ได้ (เช่น ฐานข้อมูลไม่รองรับอีโมจิ) => ตัดอีโมจิแล้วลองอีกครั้ง
            $err = mysqli_stmt_error($st);
            $t2 = trim(preg_replace('/[\x{10000}-\x{10FFFF}\x{2600}-\x{27BF}\x{FE0F}]/u', '', $title));
            $b2 = trim(preg_replace('/[\x{10000}-\x{10FFFF}\x{2600}-\x{27BF}\x{FE0F}]/u', '', $body));
            mysqli_stmt_bind_param($st, 'issss', $sid, $t2, $b2, $url, $tag);
            if (mysqli_stmt_execute($st)) $queued[] = $s;
            else error_log('web_push: queue insert failed sub=' . $sid . ' — ' . $err . ' / ' . mysqli_stmt_error($st));
        }
        mysqli_stmt_close($st);
        if (strtolower($prevCs) !== 'utf8mb4' && $prevCs !== '') mysqli_set_charset($connect, $prevCs);
        // ส่ง push เฉพาะเครื่องที่มีข้อความในคิวแล้ว (ไม่มีข้อความ = ขึ้นแจ้งเตือนว่าง)
        return wp_send_many($connect, $queued);
    }

    // ส่งคำตอบให้เบราว์เซอร์ก่อน แล้วค่อยส่ง push (ผู้ใช้ไม่ต้องรอ) — PHP-FPM / LiteSpeed; อย่างอื่นทำต่อท้ายตามปกติ
    function wp_finish_response() {
        if (function_exists('fastcgi_finish_request')) { @fastcgi_finish_request(); return; }
        if (function_exists('litespeed_finish_request')) { @litespeed_finish_request(); return; }
        @ignore_user_abort(true);
        @flush();
    }

    function wp_subs_where($connect, $where, $types = '', $params = []) {
        wp_ensure($connect);
        $st = mysqli_prepare($connect, "SELECT id, endpoint FROM push_subscriptions WHERE fail_count < 20 AND $where");
        if (!$st) return [];
        if ($types !== '') {
            $refs = [$types];
            foreach ($params as $i => $v) $refs[] = &$params[$i];
            call_user_func_array([$st, 'bind_param'], $refs);
        }
        mysqli_stmt_execute($st);
        $res = mysqli_stmt_get_result($st);
        $out = [];
        if ($res) while ($r = mysqli_fetch_assoc($res)) $out[] = $r;
        mysqli_stmt_close($st);
        return $out;
    }

    // ผู้ใช้ที่ระบุ (ทุกเครื่องที่เปิดแจ้งเตือน ยกเว้นเครื่องบัญชีกลาง QR) — ยกเว้น $exceptUser (คนส่ง)
    // ฝั่งช่าง/เจ้าหน้าที่ไม่รวมผู้ใช้งานทั่วไป (employer ใช้ main2.php — ได้แจ้งเตือนเฉพาะงานที่ตัวเองแจ้ง: wp_notify_reporter)
    if (!defined('WP_NOT_REPORTER')) define('WP_NOT_REPORTER', "user_id NOT IN (SELECT user_id FROM tb_user WHERE user_level = 'employer')");

    function wp_notify_users($connect, array $userIds, array $msg, $exceptUser = '') {
        $userIds = array_values(array_unique(array_filter(array_map('strval', $userIds), function ($u) use ($exceptUser) { return $u !== '' && $u !== (string)$exceptUser; })));
        if (!$userIds) return 0;
        $subs = wp_subs_where($connect, "is_qr = 0 AND " . WP_NOT_REPORTER . " AND user_id IN (" . implode(',', array_fill(0, count($userIds), '?')) . ")", str_repeat('s', count($userIds)), $userIds);
        return wp_notify_subs($connect, $subs, $msg);
    }

    // เจ้าหน้าที่ทุกคนของหน่วยงานที่เปิดแจ้งเตือน (ไม่รวมบัญชีกลางที่เข้าผ่าน QR และคนส่ง)
    function wp_notify_agency_staff($connect, $ag_id, array $msg, $exceptUser = '') {
        $subs = wp_subs_where($connect, "is_qr = 0 AND " . WP_NOT_REPORTER . " AND ag_id = ? AND user_id <> ?", 'ss', [(string)$ag_id, (string)$exceptUser]);
        return wp_notify_subs($connect, $subs, $msg);
    }

    // ผู้แจ้งของงาน: เครื่องที่ "ติดตาม" งานนี้ (แจ้งซ่อม/แชทจากเครื่องนั้น — บัญชี QR ใช้ร่วมกันหลายคน จึงผูกรายเครื่อง)
    //   + เครื่องที่ล็อกอินปกติด้วยบัญชีผู้แจ้ง (created_by) — ยกเว้นเครื่อง $exceptSub (คนส่ง)
    function wp_notify_reporter($connect, $rp_id, $createdBy, array $msg, $exceptSub = 0) {
        $subs = wp_subs_where($connect, "(id IN (SELECT sub_id FROM push_watch WHERE rp_id = ?) OR (is_qr = 0 AND user_id = ?)) AND id <> ?", 'isi', [(int)$rp_id, (string)$createdBy, (int)$exceptSub]);
        return wp_notify_subs($connect, $subs, $msg);
    }

    function wp_sub_id($connect, $endpoint) {
        wp_ensure($connect);
        $h = hash('sha256', (string)$endpoint);
        $st = mysqli_prepare($connect, "SELECT id FROM push_subscriptions WHERE ep_hash = ?");
        mysqli_stmt_bind_param($st, 's', $h);
        mysqli_stmt_execute($st);
        $res = mysqli_stmt_get_result($st);
        $r = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($st);
        return $r ? (int)$r['id'] : 0;
    }

    // ให้เครื่องนี้ติดตามงาน (รับแจ้งเตือนข้อความแชทของงาน)
    function wp_watch($connect, $sub_id, $rp_id) {
        wp_ensure($connect);
        $sub_id = (int)$sub_id; $rp_id = (int)$rp_id;
        if ($sub_id > 0 && $rp_id > 0) mysqli_query($connect, "INSERT IGNORE INTO push_watch (sub_id, rp_id, created_at) VALUES ($sub_id, $rp_id, NOW())");
    }

    // ===== แจ้งเตือนกระดิ่ง => Web Push ด้วย (เด้งแม้พับแอป / ล็อกจอ) =====
    // เจ้าหน้าที่ของหน่วยงานที่ระดับมีสิทธิ์เมนู $perm (agency.php) — super_admin: มีระดับใดระดับหนึ่งเปิดไว้ · $perm = '' => ทุกคน
    //  ไม่รวมบัญชี QR / ผู้ใช้งานทั่วไป · ยกเว้น $exceptUser (คนทำรายการ)
    function wp_notify_agency_perm($connect, $agId, $perm, array $msg, $exceptUser = '') {
        $agId = (string)$agId;
        if ($agId === '' || $agId === '0') return 0;
        $where = "is_qr = 0 AND " . WP_NOT_REPORTER . " AND ag_id = ? AND user_id <> ?";
        $types = 'ss';
        $params = [$agId, (string)$exceptUser];
        if ($perm !== '') {
            require_once __DIR__ . '/user_roles.php';
            $roles = [];
            foreach (['technician', 'technician_lead', 'admin'] as $r) if (in_array($perm, ur_perms($connect, (int)$agId, $r), true)) $roles[] = $r;
            if (!$roles) return 0;
            $roles[] = 'super_admin';
            $where .= " AND user_id IN (SELECT user_id FROM tb_user WHERE user_level IN ('" . implode("','", $roles) . "'))";
        }
        return wp_notify_subs($connect, wp_subs_where($connect, $where, $types, $params), $msg);
    }

    // ส่งตอนจบคำขอ (หลังตอบหน้าเว็บแล้ว) — เรียกจากกลางโค้ดที่ยังตอบไม่เสร็จได้ ผู้ใช้ไม่ต้องรอ · ข้อผิดพลาดไม่กระทบงานหลัก
    //  $fn($db): $db = การเชื่อมต่อเดิม หรือเชื่อมต่อใหม่ (ฐานข้อมูลเดียวกัน) ถ้าไฟล์ปิดไปแล้ว (เช่น handle_stock.php ปิดท้ายไฟล์)
    function wp_defer($connect, callable $fn) {
        static $queue = null;
        if ($queue === null) {
            $queue = new ArrayObject();
            $r = @mysqli_query($connect, "SELECT DATABASE() AS d");
            $dbName = ($r && ($row = mysqli_fetch_assoc($r))) ? (string)$row['d'] : '';
            register_shutdown_function(function () use ($queue, $connect, $dbName) {
                if (!count($queue)) return;
                wp_finish_response();
                $db = $connect;
                $alive = false;
                try { $alive = (bool)@mysqli_query($db, "SELECT 1"); } catch (Throwable $e) { $alive = false; }
                if (!$alive) {
                    global $host_mysql, $user_mysql, $password_mysql, $port_mysql;   // config_ctrl/connect.php
                    $db = @mysqli_connect($host_mysql, $user_mysql, $password_mysql, $dbName, (int)$port_mysql);
                    if (!$db) { error_log('wp_defer: reconnect failed'); return; }
                    mysqli_set_charset($db, 'utf8mb4');
                }
                foreach ($queue as $f) { try { $f($db); } catch (Throwable $e) { error_log('wp_defer: ' . $e->getMessage()); } }
            });
        }
        $queue[] = $fn;
    }
}
