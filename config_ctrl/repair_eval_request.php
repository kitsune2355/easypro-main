<?php
// config_ctrl/repair_eval_request.php — ช่าง "ขอให้ผู้แจ้งประเมิน" งานที่ซ่อมเสร็จแล้วแต่ผู้แจ้งยังไม่ประเมิน
//  - ทวงได้วันละ 1 ครั้งต่อใบงาน (ER_COOLDOWN_HOURS) · สูงสุด ER_MAX ครั้งต่อใบงาน — ไม่ให้ผู้แจ้งรำคาญ
//  - คะแนนมาจากผู้แจ้งเท่านั้น (handle_repair_eval.php) — ที่นี่แค่ส่งแจ้งเตือน + ข้อความในแชท + บันทึกว่าใครทวงเมื่อไร
//  - ใช้ร่วม: handle_repair_eval_request.php (ทวง/สถานะ) · handle_repair_chat.php (ปุ่มในกล่องแชท)
//  PHP 7.1+

if (!function_exists('er_ensure')) {

    define('ER_COOLDOWN_HOURS', 24);
    define('ER_MAX', 3);
    define('ER_CK_PREFIX', 'evalreq-');   // client_key ของข้อความแชทที่ระบบใส่ตอนทวง => js/repair_chat.js แสดงปุ่ม "ประเมินงาน"

    function er_ensure($connect) {
        static $done = false;
        if ($done) return;
        $done = true;
        mysqli_query($connect, "CREATE TABLE IF NOT EXISTS repair_eval_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            rp_id INT NOT NULL,
            ag_id VARCHAR(15) NOT NULL,
            created_by VARCHAR(50) NOT NULL DEFAULT '',
            created_name VARCHAR(100) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            KEY idx_er_rp (rp_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    // งานนี้ยังรอผู้แจ้งประเมินอยู่ไหม — ซ่อมเสร็จ (completed) + ยังไม่มีผลประเมิน
    function er_waiting($connect, $rp) {
        if (strtolower(trim((string)$rp['status'])) !== 'completed') return false;
        if ((int)($rp['has_feedback'] ?? 0) === 1) return false;
        $ev = function_exists('tk_eval') ? tk_eval($connect, $rp['id'], $rp['ag_id']) : null;
        return !($ev && !empty($ev['done']));
    }

    // สถานะการทวงของใบงาน: count, max, last, next (เวลาที่ทวงได้อีก|null), can, log [{at, by}] (เก่า => ใหม่)
    function er_state($connect, $rpId) {
        er_ensure($connect);
        $st = mysqli_prepare($connect, "SELECT created_name, created_by, created_at FROM repair_eval_requests WHERE rp_id = ? ORDER BY id ASC");
        $rpId = (int)$rpId;
        mysqli_stmt_bind_param($st, 'i', $rpId);
        mysqli_stmt_execute($st);
        mysqli_stmt_bind_result($st, $name, $by, $at);
        $log = [];
        while (mysqli_stmt_fetch($st)) $log[] = ['at' => $at, 'by' => $name !== '' ? $name : $by];
        mysqli_stmt_close($st);
        $cnt = count($log);
        $last = $cnt ? $log[$cnt - 1]['at'] : null;
        $next = null;
        if ($last) {
            $t = strtotime($last) + ER_COOLDOWN_HOURS * 3600;
            if ($t > time()) $next = date('Y-m-d H:i:s', $t);
        }
        return ['count' => $cnt, 'max' => ER_MAX, 'last' => $last, 'next' => $next,
            'can' => $cnt < ER_MAX && $next === null, 'log' => $log];
    }

    // รูปแบบสำหรับหน้าเว็บ (วันที่ภาษาไทย)
    function er_state_out($s) {
        $fmt = function ($d) { return $d ? (function_exists('tk_thdate') ? tk_thdate($d) : $d) : ''; };
        return ['count' => $s['count'], 'max' => $s['max'], 'can' => $s['can'], 'last' => $fmt($s['last']), 'next' => $fmt($s['next']),
            'full' => $s['count'] >= $s['max'],
            'log' => array_map(function ($x) use ($fmt) { return ['at' => $fmt($x['at']), 'by' => $x['by']]; }, $s['log'])];
    }

    // ผู้ใช้นี้ทวงงานนี้ได้ไหม — หัวหน้าช่าง/ผู้ดูแล ทุกงาน · ช่าง เฉพาะงานที่ตัวเองรับงาน/รับผิดชอบ
    function er_allowed($connect, array $rp, $me, $level) {
        if (in_array($level, ['admin', 'technician_lead', 'super_admin'], true) || (string)$rp['received_by'] === (string)$me) return true;
        $st = mysqli_prepare($connect, "SELECT 1 FROM repair_request_responsible WHERE repair_request_id = ? AND user_id = ? LIMIT 1");
        $id = (int)$rp['id']; $me = (string)$me;
        mysqli_stmt_bind_param($st, 'is', $id, $me);
        mysqli_stmt_execute($st);
        mysqli_stmt_store_result($st);
        $ok = mysqli_stmt_num_rows($st) > 0;
        mysqli_stmt_close($st);
        return $ok;
    }

    // ทวง 1 ใบงาน: ล็อก => ตรวจโควตาอีกครั้ง => บันทึก + ข้อความในแชทของงาน (ไม่ส่ง push — คนเรียกส่งเอง)
    //  คืน ['ok' => true, 'state' => er_state] หรือ ['ok' => false, 'error', 'code', 'state']
    function er_send($connect, array $rp, $me, $name, $level) {
        $rpId = (int)$rp['id'];
        $lock = 'er_' . $rpId;
        $q = mysqli_prepare($connect, "SELECT GET_LOCK(?, 5)");
        mysqli_stmt_bind_param($q, 's', $lock); mysqli_stmt_execute($q); mysqli_stmt_store_result($q); mysqli_stmt_close($q);
        $state = er_state($connect, $rpId);
        $ok = false;
        if ($state['can']) {
            $ag = (string)$rp['ag_id'];
            $st = mysqli_prepare($connect, "INSERT INTO repair_eval_requests (rp_id, ag_id, created_by, created_name, created_at) VALUES (?, ?, ?, ?, NOW())");
            mysqli_stmt_bind_param($st, 'isss', $rpId, $ag, $me, $name);
            $ok = mysqli_stmt_execute($st);
            $reqId = (int)mysqli_insert_id($connect);
            mysqli_stmt_close($st);
        }
        $q = mysqli_prepare($connect, "SELECT RELEASE_LOCK(?)");
        mysqli_stmt_bind_param($q, 's', $lock); mysqli_stmt_execute($q); mysqli_stmt_store_result($q); mysqli_stmt_close($q);
        if (!$state['can']) {
            $o = er_state_out($state);
            return ['ok' => false, 'code' => 429, 'state' => $state,
                'error' => $o['full'] ? 'ทวงครบ ' . ER_MAX . ' ครั้งแล้ว — ไม่ส่งเพิ่ม เพื่อไม่ให้ผู้แจ้งรำคาญ' : 'วันนี้ทวงไปแล้ว — ทวงได้อีกครั้ง ' . $o['next']];
        }
        if (!$ok) return ['ok' => false, 'code' => 500, 'state' => $state, 'error' => 'ส่งคำขอไม่สำเร็จ'];

        // ข้อความในแชทของงาน (ฝั่งช่าง) — client_key ER_CK_PREFIX => ผู้แจ้งเห็นปุ่ม "ประเมินงานนี้" ใต้ข้อความ (js/repair_chat.js)
        //  ใส่ได้แม้แชทปิดแล้ว (เกิน 3 วันหลังปิดงาน) — ผู้แจ้งยังเปิดอ่านประวัติแชทได้
        try {
            rc_ensure($connect);
            $ag = (string)$rp['ag_id'];
            $body = 'รบกวนช่วยประเมินความพึงพอใจงานซ่อม ' . $rp['rp_format'] . ' ให้ด้วย ⭐ ใช้เวลาไม่ถึง 1 นาที ความเห็นของคุณช่วยให้เราบริการได้ดีขึ้น — ขอบคุณ';
            $ck = ER_CK_PREFIX . $reqId;
            $st = mysqli_prepare($connect, "INSERT INTO repair_chat_messages (rp_id, ag_id, sender_type, sender_id, sender_name, body, created_at, client_key) VALUES (?, ?, 'staff', ?, ?, ?, NOW(), ?)");
            mysqli_stmt_bind_param($st, 'isssss', $rpId, $ag, $me, $name, $body, $ck);
            if (mysqli_stmt_execute($st)) rc_mark_read($connect, $rpId, 'staff', (int)mysqli_insert_id($connect), $me, $level === 'super_admin');
            mysqli_stmt_close($st);
        } catch (Throwable $e) { /* แชทไม่สำเร็จไม่กระทบการทวง */ }
        return ['ok' => true, 'state' => er_state($connect, $rpId)];
    }

    // ===== ทวงทีละหลายงาน (ปุ่ม "ขอให้ประเมินทั้งหมด" ตัวกรอง รอประเมิน) =====
    define('ER_BULK_LIMIT', 300);

    // งานรอประเมินทั้งหมดของหน่วยงาน (เงื่อนไขเดียวกับ er_waiting) + แยกว่าส่งได้ / ข้ามเพราะอะไร
    //  คืน ['send' => [rp...], 'skip' => ['today' => n, 'full' => n, 'notmine' => n], 'total' => n, 'reporters' => n]
    function er_bulk_plan($connect, $agId, $me, $level) {
        er_ensure($connect);
        $rows = tk_rows($connect, "SELECT r.id, r.ag_id, r.rp_format, r.name, r.created_by, r.status, r.has_feedback, r.received_by
            FROM repair_requests r
            WHERE r.ag_id = ? AND LOWER(TRIM(r.status)) = 'completed' AND COALESCE(r.has_feedback, 0) <> 1
              AND NOT EXISTS (SELECT 1 FROM tb_repair_evaluation ev WHERE ev.rp_id = r.id AND ev.ag_id = r.ag_id AND ev.status = 'completed')
            ORDER BY r.id DESC LIMIT " . (int)ER_BULK_LIMIT, 's', [(string)$agId]);
        $out = ['send' => [], 'skip' => ['today' => 0, 'full' => 0, 'notmine' => 0], 'total' => count($rows), 'reporters' => 0];
        if (!$rows) return $out;
        $ids = array_map(function ($r) { return (int)$r['id']; }, $rows);
        $in = implode(',', $ids);   // ตัวเลขล้วน
        // โควตาของแต่ละงาน (ครั้งที่ทวง + ล่าสุด) ในคำค้นเดียว
        $q = [];
        $res = mysqli_query($connect, "SELECT rp_id, COUNT(*) AS n, MAX(created_at) AS last FROM repair_eval_requests WHERE rp_id IN ($in) GROUP BY rp_id");
        if ($res) while ($x = mysqli_fetch_assoc($res)) $q[(int)$x['rp_id']] = $x;
        $mine = [];
        if (!in_array($level, ['admin', 'technician_lead', 'super_admin'], true)) {
            foreach (tk_rows($connect, "SELECT repair_request_id AS id FROM repair_request_responsible WHERE user_id = ? AND repair_request_id IN ($in)", 's', [(string)$me]) as $x) $mine[(int)$x['id']] = true;
        }
        $who = [];
        foreach ($rows as $r) {
            $id = (int)$r['id'];
            $lead = in_array($level, ['admin', 'technician_lead', 'super_admin'], true);
            if (!$lead && (string)$r['received_by'] !== (string)$me && empty($mine[$id])) { $out['skip']['notmine']++; continue; }
            $n = isset($q[$id]) ? (int)$q[$id]['n'] : 0;
            if ($n >= ER_MAX) { $out['skip']['full']++; continue; }
            if ($n && strtotime($q[$id]['last']) + ER_COOLDOWN_HOURS * 3600 > time()) { $out['skip']['today']++; continue; }
            $out['send'][] = $r;
            $who[(string)$r['created_by'] !== '' ? 'u:' . $r['created_by'] : 'n:' . $r['name']] = true;
        }
        $out['reporters'] = count($who);
        return $out;
    }

    // Web Push รวมต่อเครื่อง: เครื่องของผู้แจ้งที่มีหลายงานรอประเมิน ได้แจ้งเตือนเดียว "มี N งานรอให้คุณประเมิน"
    //  ผู้รับต่องาน = เหมือน wp_notify_reporter (เครื่องที่ติดตามงาน + เครื่องที่ล็อกอินด้วยบัญชีผู้แจ้ง)
    //  $sent: [['rp' => row, 'tk' => track token]] · คืนจำนวนเครื่องที่ส่ง
    function er_bulk_push($connect, array $sent, $byName) {
        if (!$sent || !function_exists('wp_subs_where')) return 0;
        $bySub = [];   // sub_id => ['sub', 'jobs' => [], 'acct' => user_id บัญชีผู้แจ้ง|'' ]
        foreach ($sent as $s) {
            $rp = $s['rp'];
            $acct = (string)$rp['created_by'];
            foreach (wp_subs_where($connect, "id IN (SELECT sub_id FROM push_watch WHERE rp_id = ?)", 'i', [(int)$rp['id']]) as $sub) {
                $k = (int)$sub['id'];
                if (!isset($bySub[$k])) $bySub[$k] = ['sub' => $sub, 'jobs' => [], 'acct' => ''];
                $bySub[$k]['jobs'][(int)$rp['id']] = $s;
            }
            if ($acct === '') continue;
            foreach (wp_subs_where($connect, "is_qr = 0 AND user_id = ?", 's', [$acct]) as $sub) {
                $k = (int)$sub['id'];
                if (!isset($bySub[$k])) $bySub[$k] = ['sub' => $sub, 'jobs' => [], 'acct' => ''];
                $bySub[$k]['jobs'][(int)$rp['id']] = $s;
                $bySub[$k]['acct'] = $acct;
            }
        }
        if (!$bySub) return 0;
        // บัญชีผู้แจ้งที่เป็น ผู้ใช้งานทั่วไป ใช้ main2.php => ลิงก์ไปหน้าติดตามงาน (งานเสร็จแล้ว)
        $accts = array_values(array_unique(array_filter(array_map(function ($b) { return $b['acct']; }, $bySub))));
        $isEmp = [];
        if ($accts) foreach (tk_rows($connect, "SELECT user_id FROM tb_user WHERE user_level = 'employer' AND user_id IN (" . implode(',', array_fill(0, count($accts), '?')) . ")", str_repeat('s', count($accts)), $accts) as $x) $isEmp[(string)$x['user_id']] = true;
        $n = 0;
        foreach ($bySub as $b) {
            $jobs = array_values($b['jobs']);
            $first = $jobs[0];
            if (count($jobs) === 1) {
                $msg = ['title' => '⭐ ช่วยประเมินงานซ่อม · ' . $first['rp']['rp_format'],
                    'body' => 'ช่าง ' . $byName . ' ขอให้ช่วยประเมินงานซ่อมนี้ — แตะเพื่อให้คะแนน (ไม่ถึง 1 นาที)',
                    'url' => 'track.php?t=' . $first['tk'] . '#eval', 'tag' => 'evalreq-' . (int)$first['rp']['id']];
            } else {
                $codes = array_map(function ($j) { return $j['rp']['rp_format']; }, $jobs);
                $list = implode(', ', array_slice($codes, 0, 4)) . (count($codes) > 4 ? ' และอีก ' . (count($codes) - 4) . ' งาน' : '');
                $msg = ['title' => '⭐ มี ' . count($jobs) . ' งานซ่อมรอให้คุณประเมิน',
                    'body' => 'ช่าง ' . $byName . ' ขอให้ช่วยประเมิน: ' . $list . ' — แตะเพื่อให้คะแนน (งานละไม่ถึง 1 นาที)',
                    'url' => ($b['acct'] !== '' && !empty($isEmp[$b['acct']])) ? 'main2.php#my_repairs.php?status=completed' : 'track.php?t=' . $first['tk'] . '#eval',
                    'tag' => 'evalreq-bulk'];
            }
            $n += (int)wp_notify_subs($connect, [$b['sub']], $msg);
        }
        return $n;
    }
}
