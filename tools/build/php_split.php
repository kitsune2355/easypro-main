<?php
// tools/build/php_split.php — แยกไฟล์ PHP เป็นส่วน HTML / PHP ด้วย tokenizer ของ PHP เอง (แม่นกว่า regex)
//  ใช้: php php_split.php FILE  => JSON [["h","html..."],["p","php..."], ...]
//  ส่วน "p" รวมแท็กเปิด/ปิดของ PHP ไว้ครบ — ต่อกลับตามลำดับได้ไฟล์เดิมทุกไบต์
$src = file_get_contents($argv[1]);
$out = [];
$cur = null; $buf = '';
foreach (token_get_all($src) as $t) {
    $type = is_array($t) && $t[0] === T_INLINE_HTML ? 'h' : 'p';
    $text = is_array($t) ? $t[1] : $t;
    if ($type !== $cur) { if ($cur !== null) $out[] = [$cur, $buf]; $cur = $type; $buf = ''; }
    $buf .= $text;
}
if ($cur !== null) $out[] = [$cur, $buf];
// ตรวจว่าต่อกลับได้ไฟล์เดิม
$join = '';
foreach ($out as $s) $join .= $s[1];
if ($join !== $src) { fwrite(STDERR, "split mismatch\n"); exit(2); }
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
