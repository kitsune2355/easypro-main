#!/usr/bin/env node
/* tools/build/build.js — ทำไฟล์ฉบับอัปโหลด (อ่านยาก) ไว้ในโฟลเดอร์ build/ · ไฟล์ต้นฉบับไม่ถูกแก้
 *
 *  ใช้:  cd tools/build && npm install          (ครั้งแรกครั้งเดียว)
 *        node tools/build/build.js              ทุกไฟล์ (หน้า PHP ที่รากโปรเจกต์ + js/*.js)
 *        node tools/build/build.js main.php js/push.js   เฉพาะไฟล์ที่ระบุ
 *        --no-guard   ไม่ใส่ js/guard.js (กันคลิกขวา / Ctrl+U / F12)
 *  แล้วอัปโหลดไฟล์จาก build/ แทนไฟล์ต้นฉบับ (path เดียวกัน) — ไฟล์อื่น (รูป, plugins, config_ctrl) อัปโหลดจากต้นฉบับตามเดิม
 *
 *  ทำอะไร:
 *   - js/*.js            javascript-obfuscator (ชื่อตัวแปรเป็นเลขฐาน 16 · ข้อความเข้ารหัส base64 · ตัดคอมเมนต์/ช่องว่าง)
 *   - หน้า PHP           <script> ในหน้า: terser (ย่อ + เปลี่ยนชื่อตัวแปรภายใน) · ลบคอมเมนต์ HTML/CSS · ตัดย่อหน้า
 *                        โค้ด PHP ไม่ถูกแตะ (แยกด้วย tokenizer ของ PHP แล้วใส่กลับที่เดิมทุกไบต์)
 *                        <script> ที่มี PHP ปนแบบย่อแล้วเสี่ยง (เช่น if/foreach ของ PHP คร่อมโค้ด JS) => คงเดิม
 *   - ใส่ <script src="js/guard.js"> ต่อจาก <head> ทุกหน้า
 *   - ตรวจผล: JS ต้อง parse ผ่าน · PHP ต้องผ่าน php -l — ไม่ผ่าน => ใช้ไฟล์ต้นฉบับ (แจ้งในรายงาน)
 *  ไม่รวม config_ctrl/connect*.php และไลบรารีภายนอก (plugins/, dist/, PHPMailer…)
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const { execFileSync } = require('child_process');
const { minify } = require('terser');
const Obfuscator = require('javascript-obfuscator');

const ROOT = path.resolve(__dirname, '../..');
const OUT = path.join(ROOT, 'build');
const PHP = process.env.PHP_BIN || (fs.existsSync('C:/php83/php.exe') ? 'C:/php83/php.exe' : 'php');
const args = process.argv.slice(2);
const GUARD = !args.includes('--no-guard');
const only = args.filter(a => !a.startsWith('--')).map(a => a.replace(/\\/g, '/').replace(/^\.\//, ''));

// ---------- รายการไฟล์ ----------
function listFiles() {
  if (only.length) return only;
  const out = execFileSync('git', ['ls-files', '--cached', '--others', '--exclude-standard'], { cwd: ROOT, encoding: 'utf8' });
  return [...new Set(out.split(/\r?\n/).filter(Boolean))]
    .filter(f => /^[^/]+\.php$/i.test(f) || /^js\/[^/]+\.js$/i.test(f))
    .filter(f => fs.existsSync(path.join(ROOT, f)))
    .sort();
}

const parsesJs = code => { try { new vm.Script(code); return true; } catch (e) { return false; } };

// ---------- js/*.js ----------
function obfuscateJs(src) {
  return Obfuscator.obfuscate(src, {
    compact: true, simplify: true, target: 'browser',
    identifierNamesGenerator: 'hexadecimal', renameGlobals: false,
    stringArray: true, stringArrayThreshold: 0.75, stringArrayEncoding: ['base64'], stringArrayRotate: true, stringArrayShuffle: true,
    splitStrings: false, unicodeEscapeSequence: false, transformObjectKeys: false,
    controlFlowFlattening: false, deadCodeInjection: false, selfDefending: false, debugProtection: false,
  }).getObfuscatedCode();
}

// ---------- หน้า PHP ----------
const PH = i => `__EPPH${i}X__`;              // ตัวแทนโค้ด PHP (เป็นชื่อตัวแปร JS ที่ถูกต้อง)
const PH_RE = /__EPPH(\d+)X__/g;
const phList = s => { const a = []; let m; PH_RE.lastIndex = 0; while ((m = PH_RE.exec(s))) a.push(m[1]); return a.join(','); };

async function minifyScriptBody(body) {
  if (!body.trim()) return body;
  const before = phList(body);
  try {
    const r = await minify(body, {
      ecma: 2020, module: false, toplevel: false,
      compress: { passes: 1, toplevel: false, reduce_vars: true, collapse_vars: true },
      mangle: { toplevel: false },
      format: { comments: false, ascii_only: false },
    });
    if (!r.code) return null;
    if (phList(r.code) !== before) return null;               // PHP ถูกย้าย/ซ้ำ/หาย => ไม่ย่อ
    if (!before && !parsesJs(r.code)) return null;
    return r.code;
  } catch (e) { return null; }
}

function stripHtmlText(s) {
  return s
    .replace(/<!--(?!\[if|<!|\s*#)[\s\S]*?-->/g, m => (/__EPPH\d+X__/.test(m) ? m : ''))   // คอมเมนต์ HTML (ไม่มี PHP ข้างใน)
    .replace(/\n[ \t]+/g, '\n')                                                                    // ย่อหน้า
    .replace(/\n{2,}/g, '\n');
}
function stripCss(css) {
  return css.replace(/\/\*[\s\S]*?\*\//g, m => (/__EPPH\d+X__/.test(m) ? m : '')).replace(/\n[ \t]+/g, '\n').replace(/\n{2,}/g, '\n');
}

async function processPhp(file, src, stat) {
  const segs = JSON.parse(execFileSync(PHP, [path.join(__dirname, 'php_split.php'), path.join(ROOT, file)], { encoding: 'utf8', maxBuffer: 64 << 20 }));
  const php = [];
  let tpl = '';
  for (const [t, s] of segs) { if (t === 'p') { tpl += PH(php.length); php.push(s); } else tpl += s; }
  if (!/<script|<html|<!--|<style|<div|<head/i.test(tpl)) return src;   // ไฟล์ PHP ล้วน (API) — ไม่ต้องแตะ

  // แยก <script>/<style>/<textarea>/<pre> ออกก่อน แล้วจัดการทีละส่วน
  const re = /(<script\b[^>]*>)([\s\S]*?)(<\/script\s*>)|(<style\b[^>]*>)([\s\S]*?)(<\/style\s*>)|<(textarea|pre)\b[\s\S]*?<\/\7\s*>/gi;
  let out = '', last = 0, m;
  while ((m = re.exec(tpl))) {
    out += stripHtmlText(tpl.slice(last, m.index));
    if (m[1]) {
      const open = m[1], body = m[2];
      const type = (open.match(/\btype\s*=\s*["']?([^"'\s>]+)/i) || [])[1] || '';
      const isJs = !type || /^(text|application)\/(javascript|ecmascript)$/i.test(type);
      let nb = null;
      if (isJs && !/\bsrc\s*=/i.test(open)) nb = await minifyScriptBody(body);
      if (nb === null) { if (isJs && body.trim()) stat.keptScripts++; out += m[0]; }
      else { stat.minScripts++; out += open + nb + m[3]; }
    } else if (m[4]) {
      out += m[4] + stripCss(m[5]) + m[6];
    } else out += m[0];
    last = re.lastIndex;
  }
  out += stripHtmlText(tpl.slice(last));

  if (GUARD && !/js\/guard\.js/.test(out)) {
    out = out.replace(/<head\b[^>]*>/i, h => h + '<script src="js/guard.js"></script>');
  }
  return out.replace(/__EPPH(\d+)X__/g, (_, i) => php[+i]);
}

function phpLintOk(file) {
  try { execFileSync(PHP, ['-l', file], { stdio: 'pipe' }); return true; } catch (e) { return false; }
}

(async () => {
  const files = listFiles();
  if (GUARD && !files.includes('js/guard.js') && fs.existsSync(path.join(ROOT, 'js/guard.js'))) files.push('js/guard.js');
  let inB = 0, outB = 0;
  const fallback = [], report = [], copied = [];
  for (const f of files) {
    const srcPath = path.join(ROOT, f), dst = path.join(OUT, f);
    // รูป/ไฟล์อื่นที่ไม่ใช่ .php/.js => คัดลอกตรงตัว (อ่านเป็นข้อความจะทำให้ไฟล์ไบนารีเสีย)
    if (!/\.(php|js)$/i.test(f)) {
      fs.mkdirSync(path.dirname(dst), { recursive: true });
      fs.copyFileSync(srcPath, dst);
      const n = fs.statSync(srcPath).size; inB += n; outB += n;
      copied.push(f);
      continue;
    }
    const src = fs.readFileSync(srcPath, 'utf8');
    let res = src, note = '';
    const stat = { minScripts: 0, keptScripts: 0 };
    try {
      if (/\.js$/i.test(f)) {
        res = obfuscateJs(src);
        if (!parsesJs(res)) throw new Error('JS ไม่ผ่านการตรวจ');
      } else {
        res = await processPhp(f, src, stat);
        if (stat.keptScripts) note = `script คงเดิม ${stat.keptScripts}`;
      }
    } catch (e) { res = src; fallback.push(`${f} (${e.message.split('\n')[0]})`); }
    fs.mkdirSync(path.dirname(dst), { recursive: true });
    fs.writeFileSync(dst, res);
    if (/\.php$/i.test(f) && res !== src && !phpLintOk(dst)) { fs.writeFileSync(dst, src); res = src; fallback.push(`${f} (php -l ไม่ผ่าน — ใช้ต้นฉบับ)`); }
    inB += Buffer.byteLength(src); outB += Buffer.byteLength(res);
    if (note) report.push(`  ${f}: ${note}`);
  }
  console.log(`build/ — ${files.length} ไฟล์ · ${(inB / 1024).toFixed(0)} KB -> ${(outB / 1024).toFixed(0)} KB` + (GUARD ? ' · ใส่ js/guard.js' : ''));
  if (report.length) console.log('มี PHP ปนใน <script> แบบย่อไม่ได้ (คงโค้ดเดิมเฉพาะ script นั้น):\n' + report.join('\n'));
  if (copied.length) console.log('คัดลอกตรงตัว (รูป/ไฟล์อื่น):' + "\n" + '  ' + copied.join("\n" + '  '));
  if (fallback.length) console.log('ใช้ไฟล์ต้นฉบับ:\n  ' + fallback.join('\n  '));
})();
