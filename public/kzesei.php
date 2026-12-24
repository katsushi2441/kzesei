<?php
/**
 * Kurage 是正処置・なぜなぜ分析台帳（kzesei）
 *
 * 製造業の品質保証・ISO 9001 の事務局のための台帳。不適合（顧客クレーム・工程内不良・監査指摘）を受け付け、
 * 応急処置 → なぜなぜ分析（なぜを5段まで・枝分かれ・根本原因に印）→ 是正処置（担当・期限・済んだ日）→ 効果の確認 → 終わり、を記録する。
 * 特性要因図（魚の骨）・是正処置報告書（8D 形式も）・工程 FMEA・管理図（X̄-R・p）・4M 変更の記録・期限の一覧・CSV・AI（MCP）の窓口。
 * 判断するのは人。AI の下書き（任意）は「なぜ」の候補を出すだけで、採るかどうかは人が決める。
 *
 *   ?p=            ホーム            ?p=ncrs     不適合（かんばん・一覧）  ?p=ncr&id=   不適合1件
 *   ?p=ncr_edit    受付・処置の記録   ?p=why&id=  なぜなぜ分析              ?p=report&id=&style=std|8d  報告書の印刷
 *   ?p=due         期限の一覧         ?p=fish     特性要因図   ?p=fmeas  FMEA   ?p=charts  管理図   ?p=changes  4M変更
 *
 * 置くもの: kzesei.php / kzesei_tools.php / kzesei_calc.php / kzesei-mascot.png / kzesei_config.php
 * データ : kzesei_data/（SQLite。.htaccess で外から読めないようにする）
 * 必要  : PHP 8.1 以上・PDO SQLite・mbstring（AI を使うときは curl）
 *
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Tokyo');
require __DIR__ . '/kzesei_calc.php';
define('KZ_HOME', PHP_SAPI === 'cli' && !getenv('KZ_WEB_TEST') ? __DIR__ : dirname((string)($_SERVER['SCRIPT_FILENAME'] ?? __FILE__)));
if (is_file(KZ_HOME . '/kzesei_config.php')) require KZ_HOME . '/kzesei_config.php';
function kz_def(string $k, $v): void { if (!defined($k)) define($k, $v); }
kz_def('KZ_ORG_NAME', 'サンプル工業株式会社');   // 画面と印刷に出す会社の名前
kz_def('KZ_PASS', '');                            // 入る合言葉（空のままでは入れない。デモを除く）
kz_def('KZ_DATA_DIR', KZ_HOME . '/kzesei_data');
kz_def('KZ_DEMO', false);                         // デモ（訪問者ごとに別のデータを作り、2日で消す）
kz_def('KZ_AI_PROVIDER', '');                     // '' なら AI のボタンを出さない / 'local'（OpenAI 互換の chat/completions）/ 'claude'（Claude API）
kz_def('KZ_AI_URL', '');                          // local のときの URL（例 http://192.168.0.10:11434/v1/chat/completions）。claude のときは空でよい
kz_def('KZ_AI_KEY', '');                          // local の鍵（要るときだけ）・claude の API キー
kz_def('KZ_AI_MODEL', '');                        // local のモデル名。claude で空なら claude-opus-5-5
kz_def('KZ_API_TOKEN', '');                       // AI（MCP）の窓口の合言葉（空なら窓口は閉じている）
kz_def('KZ_BRAND_COLOR', '#0f766e');
require __DIR__ . '/kzesei_tools.php';

/* ================= 共通 ================= */
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function kz_self(): string { return strtok((string)($_SERVER['REQUEST_URI'] ?? '/kzesei.php'), '?'); }
function kz_u(string $p = '', array $q = array()): string { $q = ($p !== '' ? array('p' => $p) : array()) + $q; return kz_self() . ($q ? '?' . http_build_query($q) : ''); }
function kz_https(): bool { return isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'; }
function kz_now(): string { return date('Y-m-d H:i:s'); }
function kz_today(): string { return date('Y-m-d'); }
function kz_days(string $from, string $to): int { return (int)round((strtotime($to) - strtotime($from)) / 86400); }
function kz_num($s): ?float
{
    $s = trim(mb_convert_kana((string)$s, 'as', 'UTF-8')); $s = str_replace(array(',', '−', '－', '‐'), array('', '-', '-', '-'), $s);
    return $s === '' || !is_numeric($s) ? null : (float)$s;
}
/** 日付の入力を Y-m-d にする（2026-04-01・2026/4/1・2026年4月1日・令和8年4月1日）。読めなければ ''。 */
function kz_date(string $s): string
{
    $s = trim(mb_convert_kana($s, 'as', 'UTF-8'));
    if ($s === '') return '';
    if (preg_match('/^(?:令和|R)\s*(\d{1,2}|元)\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})/u', $s, $m)) { $y = ($m[1] === '元' ? 1 : (int)$m[1]) + 2018; $mo = (int)$m[2]; $d = (int)$m[3]; }
    elseif (preg_match('/^(\d{4})\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})/u', $s, $m)) { $y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3]; }
    else return '';
    return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : '';
}
function kz_fmt(?float $v, int $dec = 4): string { if ($v === null) return '—'; $s = number_format($v, $dec, '.', ''); return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s; }
function kz_post_s(string $k, int $max = 2000): string { return mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max); }

/** 4M（人・機械・材料・方法）に測定・環境を足した6つ（特性要因図の大骨・なぜの分類）。 */
function kz_cats(): array { return array('man' => '人', 'machine' => '機械', 'material' => '材料', 'method' => '方法', 'measure' => '測定', 'env' => '環境'); }
function kz_kinds(): array { return array('claim' => '顧客クレーム', 'inprocess' => '工程内不良', 'audit' => '監査指摘', 'supplier' => '受入（仕入先）', 'other' => 'その他'); }
function kz_statuses(): array { return array('open' => '受付', 'contain' => '応急処置', 'analyze' => '原因分析', 'act' => '是正処置', 'verify' => '効果の確認', 'closed' => '終わり'); }

/* ================= データの置き場 ================= */
function kz_sandbox(): string
{
    static $id = null;
    if ($id !== null) return $id;
    $id = '';
    if (!KZ_DEMO) return $id;
    $c = (string)($_COOKIE['kz_d'] ?? '');
    if (preg_match('/^[a-f0-9]{16}$/', $c) && is_dir(KZ_DATA_DIR . '/demo/' . $c)) $id = $c;
    elseif (preg_match('/bot|crawl|spider|slurp|preview|fetch|curl|python|http|monitor/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'bot'))) return $id = '0000000000000000';
    else $id = bin2hex(random_bytes(8));
    if ($id !== $c && PHP_SAPI !== 'cli') setcookie('kz_d', $id, array('expires' => time() + 86400 * 2, 'path' => rtrim(str_replace('\\', '/', dirname(kz_self())), '/') . '/', 'secure' => kz_https(), 'httponly' => true, 'samesite' => 'Lax'));
    return $id;
}
function kz_dir(): string
{
    $d = KZ_DATA_DIR . (KZ_DEMO ? '/demo/' . kz_sandbox() : '');
    if (!is_dir($d)) {
        mkdir($d, 0700, true);
        if (KZ_DEMO) kz_demo_sweep();
    }
    if (!is_file(KZ_DATA_DIR . '/.htaccess')) file_put_contents(KZ_DATA_DIR . '/.htaccess', "Require all denied\n");
    return $d;
}
function kz_rmtree(string $d): void
{
    foreach (glob($d . '/{,.}[!.,!..]*', GLOB_BRACE) ?: array() as $f) is_dir($f) ? kz_rmtree($f) : @unlink($f);
    @rmdir($d);
}
function kz_demo_sweep(): void
{
    foreach (glob(KZ_DATA_DIR . '/demo/*', GLOB_ONLYDIR) ?: array() as $d) if (filemtime($d) < time() - 86400 * 2) kz_rmtree($d);
}
/** CREATE TABLE を流し、使っている台帳に足りない列があれば ALTER TABLE … ADD COLUMN で足す（新しい版で項目を足したとき、入れ替えるだけで使えるように。ほかの Kurage の台帳と同じ考え方） */
function kz_table(PDO $db, string $sql): void
{
    $db->exec($sql);
    if (!preg_match('/CREATE TABLE IF NOT EXISTS (\w+) \((.*)\)\s*$/s', $sql, $m)) return;
    $have = array_column($db->query('PRAGMA table_info(' . $m[1] . ')')->fetchAll(), 'name');
    $parts = array(); $depth = 0; $cur = '';
    foreach (str_split($m[2]) as $ch) { if ($ch === '(') $depth++; if ($ch === ')') $depth--; if ($ch === ',' && $depth === 0) { $parts[] = $cur; $cur = ''; continue; } $cur .= $ch; }
    $parts[] = $cur;
    foreach ($parts as $def) {
        $def = trim(preg_replace('/\s+/', ' ', $def));
        if (!preg_match('/^(\w+) (\w+)(.*)$/', $def, $c) || in_array($c[1], $have, true) || stripos($def, 'PRIMARY KEY') !== false) continue;
        $rest = $c[3];
        if (stripos($rest, 'REFERENCES') !== false) $rest = preg_replace('/NOT NULL/i', '', $rest);            // 参照の列は既定が NULL でないと足せない
        elseif (stripos($rest, 'NOT NULL') !== false && stripos($rest, 'DEFAULT') === false) $rest .= strtoupper($c[2]) === 'INTEGER' ? ' DEFAULT 0' : " DEFAULT ''";
        $db->exec('ALTER TABLE ' . $m[1] . ' ADD COLUMN ' . $c[1] . ' ' . $c[2] . ' ' . trim($rest));
    }
}
function kz_db(): PDO
{
    static $db = null;
    if ($db) return $db;
    $path = kz_dir() . '/kzesei.sqlite'; $new = !is_file($path);
    $db = new PDO('sqlite:' . $path, null, null, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC));
    $db->exec('PRAGMA journal_mode=' . (KZ_DEMO ? 'DELETE' : 'WAL') . '; PRAGMA busy_timeout=5000; PRAGMA foreign_keys=ON;');
    kz_table($db, 'CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT)');
    kz_table($db, 'CREATE TABLE IF NOT EXISTS ncr (id INTEGER PRIMARY KEY AUTOINCREMENT, no TEXT NOT NULL, kind TEXT NOT NULL, status TEXT NOT NULL DEFAULT \'open\', title TEXT NOT NULL,
        found_on TEXT, found_by TEXT, place TEXT, product TEXT, customer TEXT, qty TEXT, description TEXT, reply_due TEXT, team TEXT,
        containment TEXT, contain_on TEXT, contain_by TEXT, consequence TEXT, escape_cause TEXT, root_cause TEXT, similar TEXT,
        verify_due TEXT, verify_on TEXT, verify_by TEXT, verify_result TEXT, verify_ok INTEGER, horizontal TEXT, risk_update TEXT, qms_change TEXT,
        closed_on TEXT, approved_by TEXT, d8_note TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
    kz_table($db, 'CREATE TABLE IF NOT EXISTS whys (id INTEGER PRIMARY KEY AUTOINCREMENT, ncr_id INTEGER NOT NULL REFERENCES ncr(id) ON DELETE CASCADE, parent_id INTEGER REFERENCES whys(id) ON DELETE CASCADE, level INTEGER NOT NULL, text TEXT NOT NULL, cat TEXT, is_root INTEGER NOT NULL DEFAULT 0, from_ai INTEGER NOT NULL DEFAULT 0, sort INTEGER NOT NULL DEFAULT 0)');
    kz_table($db, 'CREATE TABLE IF NOT EXISTS actions (id INTEGER PRIMARY KEY AUTOINCREMENT, ncr_id INTEGER NOT NULL REFERENCES ncr(id) ON DELETE CASCADE, what TEXT NOT NULL, owner TEXT, due TEXT, done_on TEXT, sort INTEGER NOT NULL DEFAULT 0)');
    kz_table($db, 'CREATE TABLE IF NOT EXISTS fish (id INTEGER PRIMARY KEY AUTOINCREMENT, ncr_id INTEGER REFERENCES ncr(id) ON DELETE SET NULL, title TEXT NOT NULL, note TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
    kz_table($db, 'CREATE TABLE IF NOT EXISTS fish_items (id INTEGER PRIMARY KEY AUTOINCREMENT, fish_id INTEGER NOT NULL REFERENCES fish(id) ON DELETE CASCADE, cat TEXT NOT NULL, text TEXT NOT NULL, sub INTEGER NOT NULL DEFAULT 0, sort INTEGER NOT NULL DEFAULT 0)');
    kz_table($db, 'CREATE TABLE IF NOT EXISTS fmea (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, process TEXT, team TEXT, made_on TEXT, rev TEXT, note TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
    kz_table($db, 'CREATE TABLE IF NOT EXISTS fmea_rows (id INTEGER PRIMARY KEY AUTOINCREMENT, fmea_id INTEGER NOT NULL REFERENCES fmea(id) ON DELETE CASCADE, step TEXT, mode TEXT NOT NULL, effect TEXT, s INTEGER, cause TEXT, o INTEGER, prevent TEXT, detect TEXT, d INTEGER,
        action TEXT, owner TEXT, due TEXT, done_on TEXT, s2 INTEGER, o2 INTEGER, d2 INTEGER, sort INTEGER NOT NULL DEFAULT 0)');
    kz_table($db, 'CREATE TABLE IF NOT EXISTS charts (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, kind TEXT NOT NULL, unit TEXT, base_n INTEGER NOT NULL DEFAULT 0, rules TEXT NOT NULL DEFAULT \'1,2,3\', note TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
    kz_table($db, 'CREATE TABLE IF NOT EXISTS chart_rows (id INTEGER PRIMARY KEY AUTOINCREMENT, chart_id INTEGER NOT NULL REFERENCES charts(id) ON DELETE CASCADE, seq INTEGER NOT NULL, label TEXT, vals TEXT, n INTEGER, d INTEGER)');
    kz_table($db, 'CREATE TABLE IF NOT EXISTS changes (id INTEGER PRIMARY KEY AUTOINCREMENT, no TEXT NOT NULL, cat TEXT NOT NULL, status TEXT NOT NULL DEFAULT \'request\', title TEXT NOT NULL, product TEXT, process TEXT, reason TEXT, content TEXT,
        requested_by TEXT, requested_on TEXT, planned_on TEXT, applied_on TEXT, first_check TEXT, first_on TEXT, first_by TEXT, first_ok INTEGER, customer_notice TEXT, approved_by TEXT, approved_on TEXT, note TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
    $db->exec('CREATE INDEX IF NOT EXISTS w_ncr ON whys(ncr_id); CREATE INDEX IF NOT EXISTS a_ncr ON actions(ncr_id); CREATE INDEX IF NOT EXISTS fi_f ON fish_items(fish_id); CREATE INDEX IF NOT EXISTS fr_f ON fmea_rows(fmea_id); CREATE INDEX IF NOT EXISTS cr_c ON chart_rows(chart_id)');
    if ($new && KZ_DEMO) kz_demo_seed($db);
    if (KZ_DEMO) @touch(kz_dir());
    return $db;
}
function kz_one(string $sql, array $a = array()): ?array { $s = kz_db()->prepare($sql); $s->execute($a); return $s->fetch() ?: null; }
function kz_all(string $sql, array $a = array()): array { $s = kz_db()->prepare($sql); $s->execute($a); return $s->fetchAll(); }
function kz_exec(string $sql, array $a = array()): int { $s = kz_db()->prepare($sql); $s->execute($a); return (int)kz_db()->lastInsertId(); }
function kz_set(string $k, ?string $v = null): string
{
    if ($v !== null) { kz_exec('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v', array($k, $v)); return $v; }
    return (string)(kz_one('SELECT v FROM settings WHERE k = ?', array($k))['v'] ?? '');
}
function kz_soon_days(): int { $v = (int)kz_set('soon_days'); return $v > 0 ? $v : 14; }
function kz_rpn_high(): int { $v = (int)kz_set('rpn_high'); return $v > 0 ? $v : 100; }
function kz_s_high(): int { $v = (int)kz_set('s_high'); return $v > 0 ? $v : 9; }
/** 次の番号（NC-2026-001 など。年ごとに数え直す）。 */
function kz_next_no(string $table, string $prefix): string
{
    $y = date('Y'); $max = 0;
    foreach (kz_all('SELECT no FROM ' . $table . ' WHERE no LIKE ?', array($prefix . '-' . $y . '-%')) as $r) $max = max($max, (int)substr((string)$r['no'], strlen($prefix . '-' . $y . '-')));
    return sprintf('%s-%s-%03d', $prefix, $y, $max + 1);
}

/* ================= 不適合の読み出し ================= */
function kz_ncr(int $id): ?array { return kz_one('SELECT * FROM ncr WHERE id = ?', array($id)); }
function kz_whys(int $nid): array { return kz_all('SELECT * FROM whys WHERE ncr_id = ? ORDER BY level, sort, id', array($nid)); }
function kz_actions(int $nid): array { return kz_all('SELECT * FROM actions WHERE ncr_id = ? ORDER BY sort, id', array($nid)); }
/** なぜの木（親ごとの子の一覧）。 */
function kz_why_tree(array $ws): array { $t = array(); foreach ($ws as $w) $t[(int)$w['parent_id']][] = $w; return $t; }
/** 根本原因に印を付けた「なぜ」と、そこまでの道筋（なぜ1 → … → 根本原因）。 */
function kz_root_chains(array $ws): array
{
    $by = array(); foreach ($ws as $w) $by[(int)$w['id']] = $w;
    $out = array();
    foreach ($ws as $w) {
        if (!(int)$w['is_root']) continue;
        $c = array(); $x = $w; $guard = 0;
        while ($x && $guard++ < 10) { array_unshift($c, $x); $x = $by[(int)$x['parent_id']] ?? null; }
        $out[] = $c;
    }
    return $out;
}
/** 期限が過ぎた・近い是正処置（済んでいないもの）。 */
function kz_due_actions(bool $over_only = false): array
{
    $lim = $over_only ? kz_today() : date('Y-m-d', strtotime('+' . kz_soon_days() . ' days'));
    return kz_all("SELECT a.*, n.no, n.title, n.id nid FROM actions a JOIN ncr n ON n.id = a.ncr_id WHERE (a.done_on IS NULL OR a.done_on = '') AND a.due IS NOT NULL AND a.due <> '' AND a.due " . ($over_only ? '<' : '<=') . " ? ORDER BY a.due", array($lim));
}
/** 効果の確認の予定日が過ぎた・近い不適合（まだ確認していないもの）。 */
function kz_due_verify(): array
{
    return kz_all("SELECT * FROM ncr WHERE status <> 'closed' AND (verify_on IS NULL OR verify_on = '') AND verify_due IS NOT NULL AND verify_due <> '' AND verify_due <= ? ORDER BY verify_due", array(date('Y-m-d', strtotime('+' . kz_soon_days() . ' days'))));
}
/** 回答期限（顧客への回答など）が過ぎた・近い不適合（終わっていないもの）。 */
function kz_due_reply(): array
{
    return kz_all("SELECT * FROM ncr WHERE status <> 'closed' AND reply_due IS NOT NULL AND reply_due <> '' AND reply_due <= ? ORDER BY reply_due", array(date('Y-m-d', strtotime('+' . kz_soon_days() . ' days'))));
}

/* ================= AI の下書き（任意）：なぜの候補 ================= */
function kz_ai_on(): bool { return in_array(KZ_AI_PROVIDER, array('local', 'claude'), true) && (KZ_AI_PROVIDER === 'claude' ? KZ_AI_KEY !== '' : KZ_AI_URL !== ''); }
/**
 * 不適合の説明と、いまのなぜの道筋から、次の「なぜ」の候補を出させる。採るかどうかは人が決める（ここでは保存しない）。
 * 戻り値: array(array('why' => 文, 'cat' => man|machine|…, 'check' => 確かめ方), …)
 */
function kz_ai_whys(array $n, array $chain): array
{
    if (!kz_ai_on()) throw new RuntimeException('AI の設定（KZ_AI_PROVIDER など）がありません。');
    if (!function_exists('curl_init')) throw new RuntimeException('このサーバーでは curl が使えないので AI を呼べません。');
    $sys = "あなたは製造業の品質保証の担当者が行う「なぜなぜ分析」の手伝いをします。渡された不適合の記録だけを手がかりに、次の段の「なぜ」の候補を出します。\n"
         . "決まり:\n- 候補は3〜6個。互いに違う方向の原因にする。人を責める言い方（不注意・うっかり）で終わらせず、仕組み・条件・手順の言葉で書く。\n"
         . "- 記録に書いていない事実を、事実として書かない。候補はどれも仮説なので、それぞれに現場で確かめる方法（check）を短く添える。\n"
         . "- cat は man（人）・machine（機械）・material（材料）・method（方法）・measure（測定）・env（環境）のどれか。\n"
         . "- why は「〜だったから」「〜していなかったから」のような40字以内の日本語の文。\n"
         . '- 出力は次の形の JSON だけ: {"candidates":[{"why":"…","cat":"machine","check":"…"}]}';
    $rec = "不適合の記録\n区分：" . (kz_kinds()[$n['kind']] ?? '') . "\n件名：" . $n['title'] . "\n品番・品名：" . $n['product'] . "\n工程・場所：" . $n['place'] . "\n数量：" . $n['qty']
         . "\n現象：" . mb_substr((string)$n['description'], 0, 3000) . "\n応急処置：" . mb_substr((string)$n['containment'], 0, 1000) . "\n";
    if ($chain) { $rec .= "\nここまでのなぜ（上から順に深くなる）\n"; foreach ($chain as $i => $w) $rec .= 'なぜ' . ($i + 1) . '：' . $w['text'] . "\n"; $rec .= "\n上の最後のなぜの、さらに一段深い「なぜ」の候補を出してください。"; }
    else $rec .= "\n現象に対する最初の「なぜ」（なぜ1）の候補を出してください。";
    if (KZ_AI_PROVIDER === 'claude') {
        // Claude API（Messages API）。temperature は送らない（API 版 2026-10-21 では送ると 400）。
        $url = KZ_AI_URL !== '' ? KZ_AI_URL : 'https://api.anthropic.com/v1/messages';
        $body = array('model' => KZ_AI_MODEL !== '' ? KZ_AI_MODEL : 'claude-opus-5-5', 'max_tokens' => 4000, 'system' => $sys,
            'messages' => array(array('role' => 'user', 'content' => $rec)), 'output_config' => array('effort' => 'low'), 'fallbacks' => 'default');
        $hd = array('Content-Type: application/json', 'x-api-key: ' . KZ_AI_KEY, 'anthropic-version: 2026-10-21', 'anthropic-beta: server-side-fallback-2026-07-01');
    } else {
        $body = array('model' => KZ_AI_MODEL, 'temperature' => 0.2, 'max_tokens' => 1500, 'messages' => array(array('role' => 'system', 'content' => $sys), array('role' => 'user', 'content' => $rec)));
        if (str_starts_with((string)KZ_AI_MODEL, 'gemma4')) $body['think'] = false;
        $url = KZ_AI_URL; $hd = array_values(array_filter(array('Content-Type: application/json', KZ_AI_KEY !== '' ? 'Authorization: Bearer ' . KZ_AI_KEY : '')));
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, array(CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 150, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_HTTPHEADER => $hd));
    $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    if ($res === false) throw new RuntimeException('AI につながりません：' . $err);
    $j = json_decode((string)$res, true) ?: array();
    if (KZ_AI_PROVIDER === 'claude') {
        if (($j['stop_reason'] ?? '') === 'refusal') throw new RuntimeException('AI が答えませんでした（refusal）。説明の書き方を変えるか、手で入れてください。');
        $txt = ''; foreach ((array)($j['content'] ?? array()) as $b) if (($b['type'] ?? '') === 'text') $txt .= (string)$b['text'];
    } else $txt = (string)($j['choices'][0]['message']['content'] ?? '');
    $txt = trim($txt);
    if ($code >= 400 || $txt === '') throw new RuntimeException('AI から候補が返りませんでした（HTTP ' . $code . (isset($j['error']['message']) ? '：' . mb_substr((string)$j['error']['message'], 0, 120) : '') . '）。');
    if (!preg_match('/\{.*\}/su', $txt, $m) || !is_array($jj = json_decode($m[0], true))) throw new RuntimeException('AI の答えを読めませんでした。もう一度押すか、手で入れてください。');
    $out = array();
    foreach ((array)($jj['candidates'] ?? array()) as $c) {
        if (!is_array($c) || trim((string)($c['why'] ?? '')) === '') continue;
        $cat = (string)($c['cat'] ?? ''); if (!isset(kz_cats()[$cat])) $cat = '';
        $out[] = array('why' => mb_substr(trim((string)$c['why']), 0, 200), 'cat' => $cat, 'check' => mb_substr(trim((string)($c['check'] ?? '')), 0, 200));
        if (count($out) >= 8) break;
    }
    if (!$out) throw new RuntimeException('AI の答えに候補がありませんでした。');
    return $out;
}

/* ================= 画面の共通部品 ================= */
function kz_head(string $title): void
{
    header('Content-Type: text/html; charset=utf-8'); header('X-Robots-Tag: noindex'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin');
    $c = h(KZ_BRAND_COLOR);
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
       . '<meta name="robots" content="noindex"><meta name="color-scheme" content="light only"><meta name="theme-color" content="' . $c . '"><title>' . h($title) . '</title><style>'
       . ':root{--b:' . $c . ';--bd:#0b524c;--ink:#16201f;--mut:#5d6866;--line:#dde6e4;--paper:#f5f9f8;--ng:#c62828;--ok:#0a7a4e;--soft:#e3f3f0}'
       . '*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}'
       . 'body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",Meiryo,sans-serif;line-height:1.7;-webkit-text-size-adjust:100%}'
       . 'img{max-width:100%}.wrap{max-width:1180px;margin:0 auto;padding:14px}a{color:var(--bd)}'
       . 'header.top{background:#fff;border-bottom:3px solid var(--b)}header.top .wrap{display:flex;align-items:center;gap:10px;padding:9px 14px;flex-wrap:wrap}'
       . 'a.brand{display:flex;align-items:center;gap:8px;color:var(--ink);text-decoration:none;font-weight:900;font-size:17px;min-width:0}a.brand img{width:32px;height:36px;object-fit:contain;flex:0 0 auto}a.brand small{display:block;font-size:11px;font-weight:400;color:var(--mut);line-height:1.2}'
       . 'nav.tabs{display:flex;gap:6px;flex-wrap:wrap;margin-left:auto;align-items:center}nav.tabs a{font-size:13px;padding:5px 11px;border:1px solid var(--line);border-radius:99px;text-decoration:none;color:var(--mut);background:#fff;white-space:nowrap}nav.tabs a.on{border-color:var(--b);color:var(--bd);font-weight:800}'
       . '.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:16px;margin:12px 0;min-width:0}'
       . 'h1{font-size:21px;margin:2px 0 8px;line-height:1.4;word-break:break-word}h2{font-size:16.5px;margin:0 0 8px}h3{font-size:15px;margin:12px 0 6px}p{margin:0 0 8px}.mut{color:var(--mut);font-size:13.5px}'
       . '.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;background:var(--b);color:#fff;border:0;border-radius:12px;padding:11px 18px;font-size:15px;font-weight:800;cursor:pointer;text-decoration:none;font-family:inherit;-webkit-appearance:none}'
       . '.btn.ghost{background:#fff;color:var(--bd);border:2px solid var(--b)}.btn.gray{background:#fff;color:var(--mut);border:2px solid #c5d1ce}.btn.sm{font-size:13px;padding:6px 12px;border-radius:9px}.btn.xs{font-size:12px;padding:3px 9px;border-radius:8px}.btn[disabled]{opacity:.5}'
       . '.tag{display:inline-block;border-radius:99px;padding:0 9px;font-size:11.5px;font-weight:800;white-space:nowrap;background:#eef0f2;color:#4b5563;border:1px solid #d1d5db}.tag.ng{background:#fdeaea;color:#8f1d1d;border-color:#eab6b6}.tag.fu{background:#fff4d6;color:#7a5200;border-color:#ecd08a}.tag.ok{background:#e7f6ee;color:#0a5c3b;border-color:#a9d9bf}.tag.ai{background:#eef2ff;color:#3730a3;border-color:#c7d2fe}'
       . '.lv{display:inline-block;border-radius:7px;padding:1px 9px;font-size:12.5px;font-weight:900;white-space:nowrap}.lv.over{background:#fdeaea;color:#a11d1d;border:1px solid #eab6b6}.lv.near{background:#fff4d6;color:#7a5200;border:1px solid #ecd08a}.lv.ok{background:#e7f6ee;color:#0a5c3b;border:1px solid #a9d9bf}'
       . 'input[type=text],input[type=password],input[type=date],input[type=search],input[type=number],input[type=url],select,textarea{width:100%;font-size:16px;font-family:inherit;border:2px solid var(--line);border-radius:11px;padding:9px 12px;background:#fff;color:var(--ink)}textarea{min-height:80px;line-height:1.7}'
       . 'label.f{display:block;font-size:13.5px;font-weight:800;margin:10px 0 4px}label.c{display:inline-flex;gap:5px;align-items:center;margin:2px 12px 2px 0;font-size:14px}'
       . '.grid2{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px}.grid2>*{min-width:0}.grid3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}.grid3>*{min-width:0}.grid4{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.grid4>*{min-width:0}'
       . '.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%}table{border-collapse:collapse;width:100%;font-size:13.5px}th,td{border-bottom:1px solid var(--line);padding:7px 9px;text-align:left;vertical-align:top;word-break:break-word}th{background:#eef5f3;white-space:nowrap;font-size:12.5px}td.n,th.n{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}'
       . 'table.inp td{padding:3px}table.inp input,table.inp select,table.inp textarea{padding:5px 7px;font-size:14px;border-radius:8px}table.inp textarea{min-height:44px}table.inp input.s{width:4.2em;text-align:center}'
       . 'dl.meta{display:grid;grid-template-columns:max-content minmax(0,1fr);gap:3px 14px;margin:0;font-size:13.5px}dl.meta dt{color:var(--mut)}dl.meta dd{margin:0;word-break:break-word;white-space:pre-wrap}'
       . '.stat{background:#fff;border:1px solid var(--line);border-radius:14px;padding:12px 14px;min-width:0}.stat b{display:block;font-size:24px;line-height:1.2}.stat span{font-size:12.5px;color:var(--mut)}a.stat{text-decoration:none;color:var(--ink)}'
       . '.note{background:#fff8e6;border:1px solid #e9c46a;color:#5e4500;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.info{background:#eef7f5;border:1px solid #b9ddd6;color:#0b4a44;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}'
       . '.demo{background:#fff8e6;border:1px solid #e3b440;color:#6b4d00;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.err{background:#fdeaea;border:1px solid #eab6b6;color:#8a2f2f;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}.ok-msg{background:#e7f6ee;border:1px solid #9ed3b6;color:#0a5c3b;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}'
       . '.bar{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.bar select{width:auto}.bar input[type=search]{max-width:340px}'
       . 'details.box{background:#f6faf9;border:1px solid var(--line);border-radius:12px;padding:10px 14px;margin:8px 0}'
       . '.kanban{display:grid;grid-template-columns:repeat(6,minmax(170px,1fr));gap:10px;overflow-x:auto;padding-bottom:6px}.kcol{background:#eef5f3;border-radius:14px;padding:8px;min-width:170px}.kcol h3{margin:2px 4px 8px;font-size:13.5px;display:flex;justify-content:space-between}'
       . '.kcard{display:block;background:#fff;border:1px solid var(--line);border-radius:11px;padding:8px 10px;margin:0 0 8px;text-decoration:none;color:var(--ink);font-size:13px;line-height:1.5}.kcard b{display:block;font-size:13.5px}.kcard.over{border-left:5px solid var(--ng)}'
       . 'ul.tree,ul.tree ul{list-style:none;margin:0;padding-left:0}ul.tree ul{padding-left:22px;border-left:2px dashed #c9d8d4;margin-left:10px}ul.tree li{margin:6px 0}'
       . '.wnode{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:6px;align-items:center;background:#fff;border:1px solid var(--line);border-radius:10px;padding:6px 8px}.wnode.root{border:2px solid var(--ng);background:#fff7f7}.wnode .lvl{font-size:12px;font-weight:900;color:var(--bd);white-space:nowrap}.wnode .ops{display:flex;gap:6px;align-items:center;flex-wrap:wrap;font-size:12.5px}.wnode .ops select{width:auto;padding:4px 6px;font-size:13px}'
       . '.wview{background:#fff;border:1px solid var(--line);border-radius:10px;padding:5px 9px;display:inline-block}.wview.root{border:2px solid var(--ng);background:#fff7f7;font-weight:800}'
       . 'svg{max-width:100%;height:auto}.svgbox{background:#fff;border:1px solid var(--line);border-radius:12px;padding:6px;overflow-x:auto}'
       . '[hidden]{display:none!important}footer{text-align:center;font-size:12px;color:var(--mut);padding:14px 0 calc(26px + env(safe-area-inset-bottom))}footer a{color:var(--mut)}'
       . '@media(max-width:700px){.grid2,.grid3{grid-template-columns:minmax(0,1fr)}.grid4{grid-template-columns:repeat(2,minmax(0,1fr))}nav.tabs{margin-left:0;width:100%}.wnode{grid-template-columns:minmax(0,1fr)}.gstat{grid-template-columns:repeat(2,minmax(0,1fr))}}'
       . '@media print{header.top,.noprint,footer,.demo{display:none!important}body{background:#fff;font-size:10.5pt}.card{border:0;padding:0;margin:0 0 10px}.wrap{max-width:none;padding:0}.blk{break-inside:avoid}th{background:#eee!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}.scroll-x,.svgbox{overflow:visible;border:0}.kanban{display:block}}'
       . 'table.form{border:1.5px solid #333}table.form th,table.form td{border:1px solid #555;padding:6px 8px;font-size:12.5px}table.form th{background:#f1f1f1;white-space:normal;width:12em}table.form td{white-space:pre-wrap}'
       . '</style></head><body>';
}
function kz_top(string $on = ''): void
{
    $tabs = array('' => 'ホーム', 'ncrs' => '不適合', 'due' => '期限', 'fish' => '特性要因図', 'fmeas' => 'FMEA', 'charts' => '管理図', 'changes' => '4M変更');
    echo '<header class="top"><div class="wrap"><a class="brand" href="' . h(kz_u()) . '"><img src="kzesei-mascot.png" width="32" height="36" alt="Kurage"><span>Kurage 是正処置・なぜなぜ分析台帳<small>' . h(KZ_ORG_NAME) . '</small></span></a><nav class="tabs">';
    foreach ($tabs as $p => $t) echo '<a class="' . ($p === $on ? 'on' : '') . '" href="' . h(kz_u($p)) . '">' . h($t) . '</a>';
    echo '</nav></div></header><div class="wrap">';
    if (KZ_DEMO) echo '<div class="demo">これはデモです。入っているのは架空の樹脂成形の会社の見本のデータで、あなた専用です（ほかの人には見えません）。2日たつと消えます。不適合を足したり、なぜなぜ分析や管理図を試したりできます。</div>';
}
function kz_foot(): void
{
    echo '</div><footer>Kurage 是正処置・なぜなぜ分析台帳';
    if (!KZ_DEMO && kz_in()) echo '　<a href="' . h(kz_u('settings')) . '">設定</a>　<a href="' . h(kz_u('logout')) . '">ログアウト</a>';
    if (KZ_DEMO) echo '<p style="margin:6px 0">これはデモです。<a href="./#ref=kzesei-demo-foot">製品の説明を見る</a>　<a href="' . h(kz_u('settings')) . '">設定</a></p><script src="https://kurage.exbridge.jp/partner-bar.js" defer></script>';
    echo '</footer></body></html>';
}
function kz_csrf(): string { if (empty($_SESSION['kz_csrf'])) $_SESSION['kz_csrf'] = bin2hex(random_bytes(16)); return '<input type="hidden" name="csrf" value="' . h($_SESSION['kz_csrf']) . '">'; }
function kz_csrf_ok(): bool { return isset($_SESSION['kz_csrf'], $_POST['csrf']) && hash_equals((string)$_SESSION['kz_csrf'], (string)$_POST['csrf']); }
function kz_in(): bool { return KZ_DEMO || ($_SESSION['kz_in'] ?? '') === KZ_HOME; }   // どの置き場の台帳に入ったかも見る
function kz_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function kz_go(string $url): void { header('Location: ' . $url, true, 303); }
function kz_404(): void { http_response_code(404); kz_head('見つかりません｜Kurage 是正処置・なぜなぜ分析台帳'); kz_top(''); echo '<div class="card"><h1>見つかりません</h1><a class="btn" href="' . h(kz_u()) . '">ホームへ</a></div>'; kz_foot(); }
function kz_msgs(string $msg, string $err): string { return ($msg !== '' ? '<div class="ok-msg">' . h($msg) . '</div>' : '') . ($err !== '' ? '<div class="err">' . h($err) . '</div>' : ''); }
function kz_flash(?string $m = null): string { if ($m !== null) { $_SESSION['kz_flash'] = $m; return ''; } $m = (string)($_SESSION['kz_flash'] ?? ''); unset($_SESSION['kz_flash']); return $m; }
function kz_sel(string $name, array $opts, $cur, string $blank = ''): string
{
    $o = '<select name="' . h($name) . '">' . ($blank !== '' ? '<option value="">' . h($blank) . '</option>' : '');
    foreach ($opts as $k => $v) $o .= '<option value="' . h($k) . '"' . ((string)$cur === (string)$k ? ' selected' : '') . '>' . h($v) . '</option>';
    return $o . '</select>';
}
function kz_in_text(string $label, string $name, $val, string $type = 'text', string $ph = ''): string
{
    return '<label class="f" for="f_' . h($name) . '">' . h($label) . '</label><input type="' . h($type) . '" id="f_' . h($name) . '" name="' . h($name) . '" value="' . h($val) . '"' . ($ph !== '' ? ' placeholder="' . h($ph) . '"' : '') . '>';
}
function kz_in_area(string $label, string $name, $val, string $ph = '', int $rows = 3): string
{
    return '<label class="f" for="f_' . h($name) . '">' . h($label) . '</label><textarea id="f_' . h($name) . '" name="' . h($name) . '" rows="' . $rows . '"' . ($ph !== '' ? ' placeholder="' . h($ph) . '"' : '') . '>' . h($val) . '</textarea>';
}
function kz_due_badge(string $d, string $done = ''): string
{
    if ($d === '') return '';
    if ($done !== '') return h($d) . ' <span class="lv ok">済み ' . h($done) . '</span>';
    $n = kz_days(kz_today(), $d);
    return h($d) . ' ' . ($n < 0 ? '<span class="lv over">' . (-$n) . '日過ぎた</span>' : ($n <= kz_soon_days() ? '<span class="lv near">あと' . $n . '日</span>' : ''));
}
function kz_status_tag(string $s): string { $c = array('open' => 'ng', 'contain' => 'fu', 'analyze' => 'fu', 'act' => 'fu', 'verify' => 'fu', 'closed' => 'ok')[$s] ?? ''; return '<span class="tag ' . $c . '">' . h(kz_statuses()[$s] ?? $s) . '</span>'; }

/* ================= 入口 ================= */
if (PHP_SAPI !== 'cli' || getenv('KZ_WEB_TEST')) {
    // 同じドメインに台帳をいくつも置いたとき（会社ごとの置き場など）に、ログインが別の台帳へ通らないよう、Cookie の名前と path を置き場ごとに分ける
    session_name('kzesei_' . substr(hash('sha256', KZ_HOME), 0, 12));
    session_set_cookie_params(array('lifetime' => 0, 'path' => rtrim(str_replace('\\', '/', dirname(kz_self())), '/') . '/', 'secure' => kz_https(), 'httponly' => true, 'samesite' => 'Lax'));
    session_start();
    $p = (string)($_GET['p'] ?? '');
    if (($_GET['api'] ?? '') === 'mcp') { kz_api_mcp(); exit; }
    if ($p === 'login' || !kz_in()) { kz_page_login(); exit; }
    $id = (int)($_GET['id'] ?? 0);
    switch ($p) {
        case 'settings': kz_page_settings(); break;
        case 'ncrs': kz_page_ncrs(); break;
        case 'ncr': kz_page_ncr($id); break;
        case 'ncr_edit': kz_page_ncr_edit($id); break;
        case 'why': kz_page_why($id); break;
        case 'report': kz_page_report($id); break;
        case 'due': kz_page_due(); break;
        case 'fish': kz_page_fish_list(); break;
        case 'fish_edit': kz_page_fish_edit($id); break;
        case 'fish_view': kz_page_fish_view($id); break;
        case 'fmeas': kz_page_fmeas(); break;
        case 'fmea': kz_page_fmea($id); break;
        case 'fmea_print': kz_page_fmea_print($id); break;
        case 'charts': kz_page_charts(); break;
        case 'chart': kz_page_chart($id); break;
        case 'chart_edit': kz_page_chart_edit($id); break;
        case 'changes': kz_page_changes(); break;
        case 'change_edit': kz_page_change_edit($id); break;
        case 'change_print': kz_page_change_print($id); break;
        case 'csv': kz_page_csv(); break;
        case 'logout': $_SESSION = array(); kz_go(kz_u()); break;
        default: kz_page_home();
    }
}

/* ================= 画面：入る・ホーム・設定 ================= */
function kz_page_login(): void
{
    $err = '';
    if (kz_post()) {
        if (KZ_PASS !== '' && hash_equals((string)KZ_PASS, (string)($_POST['pass'] ?? ''))) { session_regenerate_id(true); $_SESSION['kz_in'] = KZ_HOME; kz_go(kz_u()); return; }
        $err = KZ_PASS === '' ? '合言葉（KZ_PASS）が設定されていません。kzesei_config.php に書いてください。' : '合言葉が違います。';
        usleep(600000);
    }
    kz_head('ログイン｜Kurage 是正処置・なぜなぜ分析台帳'); kz_top('login');
    echo '<div class="card" style="max-width:420px;margin:30px auto"><h1>ログイン</h1>' . ($err ? '<div class="err">' . h($err) . '</div>' : '')
       . '<form method="post"><label class="f" for="pass">合言葉</label><input type="password" id="pass" name="pass" autocomplete="current-password" autofocus><p style="margin-top:12px"><button class="btn">入る</button></p></form></div>';
    kz_foot();
}

function kz_page_home(): void
{
    $cnt = array_fill_keys(array_keys(kz_statuses()), 0);
    foreach (kz_all('SELECT status, COUNT(*) n FROM ncr GROUP BY status') as $r) $cnt[$r['status']] = (int)$r['n'];
    $open = array_sum($cnt) - $cnt['closed'];
    $over = kz_due_actions(true); $ver = kz_due_verify(); $rep = kz_due_reply();
    $high = kz_fmea_high(); $sig = kz_chart_signals(); $chg = kz_change_pending();
    kz_head('ホーム｜Kurage 是正処置・なぜなぜ分析台帳'); kz_top('');
    echo '<div class="card"><h1>是正処置・なぜなぜ分析の台帳</h1><p class="mut">不適合（顧客クレーム・工程内不良・監査指摘）を受け付けて、応急処置・なぜなぜ分析・是正処置・効果の確認までを記録し、是正処置報告書を印刷します。</p>'
       . '<div class="grid3 gstat" style="margin-top:8px">'
       . '<a class="stat" href="' . h(kz_u('ncrs')) . '"><b>' . $open . '</b><span>終わっていない不適合（全部で ' . array_sum($cnt) . ' 件）</span></a>'
       . '<a class="stat" href="' . h(kz_u('due') . '#act') . '"><b' . ($over ? ' style="color:#a11d1d"' : '') . '>' . count($over) . '</b><span>期限が過ぎた是正処置</span></a>'
       . '<a class="stat" href="' . h(kz_u('due') . '#verify') . '"><b' . ($ver ? ' style="color:#a11d1d"' : '') . '>' . count($ver) . '</b><span>効果の確認の予定が' . kz_soon_days() . '日以内・過ぎた不適合</span></a>'
       . '<a class="stat" href="' . h(kz_u('due') . '#reply') . '"><b' . ($rep ? ' style="color:#a11d1d"' : '') . '>' . count($rep) . '</b><span>回答期限が' . kz_soon_days() . '日以内・過ぎた不適合</span></a>'
       . '<a class="stat" href="' . h(kz_u('fmeas')) . '"><b' . ($high ? ' style="color:#a11d1d"' : '') . '>' . count($high) . '</b><span>FMEA で RPN が ' . kz_rpn_high() . ' 以上か S が ' . kz_s_high() . ' 以上で、処置が済んでいない行</span></a>'
       . '<a class="stat" href="' . h(kz_u('charts')) . '"><b' . ($sig ? ' style="color:#a11d1d"' : '') . '>' . count($sig) . '</b><span>直近の5点に異常判定の印がある管理図</span></a>'
       . '</div></div>';
    echo '<div class="card"><div class="bar"><h2 style="margin:0">いまの状態</h2><span style="flex:1"></span><a class="btn sm" href="' . h(kz_u('ncr_edit')) . '">＋ 不適合を受け付ける</a></div><div class="grid3 gstat" style="margin-top:10px">';
    foreach (kz_statuses() as $k => $v) echo '<a class="stat" href="' . h(kz_u('ncrs', array('status' => $k))) . '"><b>' . $cnt[$k] . '</b><span>' . h($v) . '</span></a>';
    echo '</div></div>';
    if ($over || $ver || $rep) {
        echo '<div class="card"><h2>近い期限</h2><div class="scroll-x"><table><tr><th>期限</th><th>内容</th><th>不適合</th></tr>';
        foreach ($rep as $n) echo '<tr><td>' . kz_due_badge((string)$n['reply_due']) . '</td><td>回答期限</td><td><a href="' . h(kz_u('ncr', array('id' => $n['id']))) . '">' . h($n['no'] . ' ' . $n['title']) . '</a></td></tr>';
        foreach ($over as $a) echo '<tr><td>' . kz_due_badge((string)$a['due']) . '</td><td>是正処置：' . h($a['what']) . '（' . h($a['owner']) . '）</td><td><a href="' . h(kz_u('ncr', array('id' => $a['nid']))) . '">' . h($a['no'] . ' ' . $a['title']) . '</a></td></tr>';
        foreach ($ver as $n) echo '<tr><td>' . kz_due_badge((string)$n['verify_due']) . '</td><td>効果の確認</td><td><a href="' . h(kz_u('ncr', array('id' => $n['id']))) . '">' . h($n['no'] . ' ' . $n['title']) . '</a></td></tr>';
        echo '</table></div></div>';
    }
    if ($chg) {
        echo '<div class="card"><h2>4M変更で確かめること</h2><ul>';
        foreach ($chg as $c) echo '<li><a href="' . h(kz_u('change_edit', array('id' => $c['id']))) . '">' . h($c['no'] . ' ' . $c['title']) . '</a>：' . h($c['why']) . '</li>';
        echo '</ul></div>';
    }
    kz_foot();
}

function kz_page_settings(): void
{
    $msg = ''; $err = '';
    if (kz_post()) {
        if (!kz_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        else {
            $d = (int)kz_num(kz_post_s('soon_days')); $r = (int)kz_num(kz_post_s('rpn_high')); $s = (int)kz_num(kz_post_s('s_high'));
            if ($d < 1 || $d > 365 || $r < 1 || $r > 1000 || $s < 1 || $s > 10) $err = '日数は 1〜365、RPN は 1〜1000、S は 1〜10 で入れてください。';
            else { kz_set('soon_days', (string)$d); kz_set('rpn_high', (string)$r); kz_set('s_high', (string)$s); $msg = '保存しました。'; }
        }
    }
    kz_head('設定｜Kurage 是正処置・なぜなぜ分析台帳'); kz_top('');
    echo '<div class="card" style="max-width:760px"><h1>設定</h1>' . kz_msgs($msg, $err) . '<form method="post">' . kz_csrf()
       . '<label class="f" for="soon_days">期限が近いとみる日数</label><input type="number" id="soon_days" name="soon_days" min="1" max="365" value="' . kz_soon_days() . '" style="max-width:140px">'
       . '<label class="f" for="rpn_high">FMEA で目立たせる RPN（この値以上）</label><input type="number" id="rpn_high" name="rpn_high" min="1" max="1000" value="' . kz_rpn_high() . '" style="max-width:140px">'
       . '<label class="f" for="s_high">FMEA で目立たせる S（影響度。この値以上は RPN にかかわらず目立たせる）</label><input type="number" id="s_high" name="s_high" min="1" max="10" value="' . kz_s_high() . '" style="max-width:140px">'
       . '<p class="mut">RPN と S の初めの値（100・9）は仮の値で、規格や公的な基準から取ったものではありません。社内や顧客の基準に合わせて変えてください。</p>'
       . '<p style="margin-top:14px"><button class="btn">保存</button> <a class="btn gray" href="' . h(kz_u()) . '">戻る</a></p></form>'
       . '<p class="mut" style="margin-top:10px">会社の名前・合言葉・AI の設定は、サーバーの kzesei_config.php に書きます（docs/01_setup.md）。</p></div>';
    kz_foot();
}

/* ================= 画面：不適合 ================= */
function kz_page_ncrs(): void
{
    $st = (string)($_GET['status'] ?? ''); $kind = (string)($_GET['kind'] ?? ''); $q = trim((string)($_GET['q'] ?? ''));
    $w = array(); $a = array();
    if (isset(kz_kinds()[$kind])) { $w[] = 'kind = ?'; $a[] = $kind; }
    if ($q !== '') { $w[] = '(title LIKE ? OR no LIKE ? OR product LIKE ? OR customer LIKE ? OR description LIKE ?)'; $l = '%' . $q . '%'; array_push($a, $l, $l, $l, $l, $l); }
    $rows = kz_all('SELECT * FROM ncr' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY found_on DESC, id DESC', $a);
    $over = array(); foreach (kz_due_actions(true) as $x) $over[(int)$x['nid']] = true;
    kz_head('不適合｜Kurage 是正処置・なぜなぜ分析台帳'); kz_top('ncrs');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">不適合</h1><span style="flex:1"></span><a class="btn sm" href="' . h(kz_u('ncr_edit')) . '">＋ 受け付ける</a><a class="btn gray sm" href="' . h(kz_u('csv', array('t' => 'ncr'))) . '">CSV</a></div>'
       . '<form class="bar noprint" style="margin-top:10px" method="get"><input type="hidden" name="p" value="ncrs">' . kz_sel('kind', kz_kinds(), $kind, '区分：すべて') . kz_sel('status', kz_statuses(), $st, '状態：すべて')
       . '<input type="search" name="q" value="' . h($q) . '" placeholder="件名・番号・品番・顧客"><button class="btn sm ghost">絞る</button></form></div>';
    if ($st === '') {
        echo '<div class="kanban">';
        foreach (kz_statuses() as $k => $v) {
            $col = array_filter($rows, fn($r) => $r['status'] === $k);
            echo '<div class="kcol"><h3><span>' . h($v) . '</span><span>' . count($col) . '</span></h3>';
            foreach (array_slice($col, 0, $k === 'closed' ? 8 : 50) as $r) echo '<a class="kcard' . (isset($over[(int)$r['id']]) ? ' over' : '') . '" href="' . h(kz_u('ncr', array('id' => $r['id']))) . '"><b>' . h($r['title']) . '</b>' . h($r['no']) . '・' . h(kz_kinds()[$r['kind']] ?? '') . '<br><span class="mut">' . h($r['found_on']) . ($r['product'] ? '・' . h($r['product']) : '') . '</span>' . (isset($over[(int)$r['id']]) ? '<br><span class="lv over">期限切れの処置あり</span>' : '') . '</a>';
            if ($k === 'closed' && count($col) > 8) echo '<a class="mut" href="' . h(kz_u('ncrs', array('status' => 'closed'))) . '">ほか ' . (count($col) - 8) . ' 件</a>';
            echo '</div>';
        }
        echo '</div>';
    }
    if ($st !== '') $rows = array_filter($rows, fn($r) => $r['status'] === $st);
    echo '<div class="card"><h2>一覧' . ($st !== '' ? '（' . h(kz_statuses()[$st] ?? '') . '）' : '') . '</h2><div class="scroll-x"><table><tr><th>番号</th><th>件名</th><th>区分</th><th>発生・発見日</th><th>品番・品名</th><th>状態</th></tr>';
    foreach ($rows as $r) echo '<tr><td>' . h($r['no']) . '</td><td><a href="' . h(kz_u('ncr', array('id' => $r['id']))) . '">' . h($r['title']) . '</a></td><td>' . h(kz_kinds()[$r['kind']] ?? '') . '</td><td>' . h($r['found_on']) . '</td><td>' . h($r['product']) . '</td><td>' . kz_status_tag((string)$r['status']) . '</td></tr>';
    if (!$rows) echo '<tr><td colspan="6" class="mut">まだありません。</td></tr>';
    echo '</table></div></div>';
    kz_foot();
}

/** なぜの木を読むだけの形で出す。 */
function kz_why_view(array $tree, int $parent = 0, int $lv = 1): string
{
    if (empty($tree[$parent])) return '';
    $o = '<ul class="tree">';
    foreach ($tree[$parent] as $w) {
        $o .= '<li><span class="wview' . ((int)$w['is_root'] ? ' root' : '') . '"><b class="mut">なぜ' . $lv . '</b> ' . h($w['text'])
            . ($w['cat'] ? ' <span class="tag">' . h(kz_cats()[$w['cat']] ?? '') . '</span>' : '') . ((int)$w['is_root'] ? ' <span class="tag ng">根本原因</span>' : '') . ((int)$w['from_ai'] ? ' <span class="tag ai">AI の候補から</span>' : '') . '</span>'
            . kz_why_view($tree, (int)$w['id'], $lv + 1) . '</li>';
    }
    return $o . '</ul>';
}

function kz_page_ncr(int $id): void
{
    $n = kz_ncr($id); if (!$n) { kz_404(); return; }
    $ws = kz_whys($id); $acts = kz_actions($id); $fl = kz_flash();
    $fish = kz_all('SELECT * FROM fish WHERE ncr_id = ? ORDER BY id', array($id));
    kz_head($n['no'] . ' ' . $n['title'] . '｜不適合'); kz_top('ncrs');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(kz_u('ncrs')) . '">← 不適合の一覧</a></p>' . kz_msgs($fl, '');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">' . h($n['title']) . '</h1>' . kz_status_tag((string)$n['status']) . '<span style="flex:1"></span>'
       . '<a class="btn gray sm" href="' . h(kz_u('ncr_edit', array('id' => $id))) . '">記録を直す</a><a class="btn ghost sm" href="' . h(kz_u('why', array('id' => $id))) . '">なぜなぜ分析</a>'
       . '<a class="btn sm" href="' . h(kz_u('report', array('id' => $id, 'style' => 'std'))) . '" target="_blank">報告書を印刷</a><a class="btn gray sm" href="' . h(kz_u('report', array('id' => $id, 'style' => '8d'))) . '" target="_blank">8D 形式で印刷</a></div>';
    echo '<form method="post" action="' . h(kz_u('ncr_edit', array('id' => $id))) . '" class="bar noprint" style="margin-top:10px">' . kz_csrf() . '<input type="hidden" name="only_status" value="1"><span class="mut">状態：</span>' . kz_sel('status', kz_statuses(), $n['status']) . '<button class="btn xs ghost">状態を変える</button></form>';
    echo '<dl class="meta" style="margin-top:10px"><dt>番号</dt><dd>' . h($n['no']) . '</dd><dt>区分</dt><dd>' . h(kz_kinds()[$n['kind']] ?? '') . '</dd><dt>発生・発見日</dt><dd>' . h($n['found_on']) . '　' . h($n['found_by']) . '</dd>'
       . '<dt>品番・品名</dt><dd>' . h($n['product']) . '</dd><dt>工程・場所</dt><dd>' . h($n['place']) . '</dd><dt>顧客・相手</dt><dd>' . h($n['customer']) . '</dd><dt>数量</dt><dd>' . h($n['qty']) . '</dd>'
       . '<dt>回答期限</dt><dd>' . kz_due_badge((string)$n['reply_due'], $n['status'] === 'closed' ? (string)$n['closed_on'] : '') . '</dd><dt>現象</dt><dd>' . h($n['description']) . '</dd></dl></div>';
    echo '<div class="card"><h2>1. 応急処置（修正）と流出品への対処</h2><dl class="meta"><dt>応急処置</dt><dd>' . h($n['containment']) . '</dd><dt>した日・した人</dt><dd>' . h($n['contain_on']) . '　' . h($n['contain_by']) . '</dd><dt>結果への対処</dt><dd>' . h($n['consequence']) . '</dd></dl></div>';
    echo '<div class="card"><div class="bar"><h2 style="margin:0">2. なぜなぜ分析</h2><span style="flex:1"></span><a class="btn ghost sm noprint" href="' . h(kz_u('why', array('id' => $id))) . '">なぜを足す・直す</a></div>';
    echo $ws ? '<div style="margin-top:8px">' . kz_why_view(kz_why_tree($ws)) . '</div>' : '<p class="mut" style="margin-top:8px">まだありません。</p>';
    echo '<dl class="meta" style="margin-top:8px"><dt>根本原因のまとめ</dt><dd>' . h($n['root_cause']) . '</dd><dt>流出の原因</dt><dd>' . h($n['escape_cause']) . '</dd><dt>類似の不適合</dt><dd>' . h($n['similar']) . '</dd></dl>';
    echo '<p class="noprint" style="margin-top:8px">' . ($fish ? implode(' ', array_map(fn($f) => '<a class="btn gray xs" href="' . h(kz_u('fish_view', array('id' => $f['id']))) . '">特性要因図：' . h($f['title']) . '</a>', $fish)) . ' ' : '')
       . '<a class="btn ghost xs" href="' . h(kz_u('fish_edit', array('ncr' => $id))) . '">＋ この不適合の特性要因図</a></p></div>';
    echo '<div class="card"><h2>3. 是正処置</h2><div class="scroll-x"><table><tr><th>処置の内容</th><th>担当</th><th>期限</th></tr>';
    foreach ($acts as $a) echo '<tr><td>' . h($a['what']) . '</td><td>' . h($a['owner']) . '</td><td>' . kz_due_badge((string)$a['due'], (string)$a['done_on']) . '</td></tr>';
    if (!$acts) echo '<tr><td colspan="3" class="mut">まだありません（「記録を直す」で入れます）。</td></tr>';
    echo '</table></div></div>';
    echo '<div class="card"><h2>4. 効果の確認</h2><dl class="meta"><dt>確認の予定日</dt><dd>' . kz_due_badge((string)$n['verify_due'], (string)$n['verify_on']) . '</dd><dt>確認した日・人</dt><dd>' . h($n['verify_on']) . '　' . h($n['verify_by']) . '</dd>'
       . '<dt>結果</dt><dd>' . ($n['verify_ok'] === null ? '' : ((int)$n['verify_ok'] ? '<span class="tag ok">効果あり</span> ' : '<span class="tag ng">効果が足りない</span> ')) . h($n['verify_result']) . '</dd><dt>水平展開</dt><dd>' . h($n['horizontal']) . '</dd>'
       . '<dt>リスク及び機会の更新</dt><dd>' . h($n['risk_update']) . '</dd><dt>仕組み（QMS）の変更</dt><dd>' . h($n['qms_change']) . '</dd></dl></div>';
    echo '<div class="card"><h2>5. 終わり</h2><dl class="meta"><dt>終わった日</dt><dd>' . h($n['closed_on']) . '</dd><dt>承認</dt><dd>' . h($n['approved_by']) . '</dd><dt>チーム</dt><dd>' . h($n['team']) . '</dd></dl>'
       . '<p class="mut" style="margin-top:8px">受付 ' . h($n['created_at']) . '・最後に直した日時 ' . h($n['updated_at']) . '</p></div>';
    kz_foot();
}

function kz_page_ncr_edit(int $id): void
{
    $n = $id ? kz_ncr($id) : null; if ($id && !$n) { kz_404(); return; }
    $err = '';
    $f = array('kind', 'title', 'found_on', 'found_by', 'place', 'product', 'customer', 'qty', 'description', 'reply_due', 'team', 'containment', 'contain_on', 'contain_by', 'consequence', 'escape_cause', 'root_cause', 'similar',
        'verify_due', 'verify_on', 'verify_by', 'verify_result', 'horizontal', 'risk_update', 'qms_change', 'closed_on', 'approved_by', 'd8_note');
    $dates = array('found_on', 'reply_due', 'contain_on', 'verify_due', 'verify_on', 'closed_on');
    if (kz_post()) {
        if (!kz_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['only_status']) && $n) {
            $s = (string)($_POST['status'] ?? '');
            if (isset(kz_statuses()[$s])) { kz_exec('UPDATE ncr SET status = ?, closed_on = CASE WHEN ? = \'closed\' AND (closed_on IS NULL OR closed_on = \'\') THEN ? ELSE closed_on END, updated_at = ? WHERE id = ?', array($s, $s, kz_today(), kz_now(), $id)); kz_flash('状態を「' . kz_statuses()[$s] . '」にしました。'); }
            kz_go(kz_u('ncr', array('id' => $id))); return;
        } elseif (!empty($_POST['delete']) && $n) {
            kz_exec('DELETE FROM ncr WHERE id = ?', array($id)); kz_go(kz_u('ncrs')); return;
        } else {
            $v = array();
            foreach ($f as $k) $v[$k] = kz_post_s($k, in_array($k, array('description', 'containment', 'consequence', 'verify_result', 'horizontal', 'risk_update', 'qms_change', 'root_cause', 'similar', 'escape_cause'), true) ? 4000 : 300);
            foreach ($dates as $k) if ($v[$k] !== '') { $d = kz_date($v[$k]); if ($d === '') $err = '日付が読めません：' . $v[$k]; $v[$k] = $d; }
            if (!isset(kz_kinds()[$v['kind']])) $v['kind'] = 'other';
            $vo = (string)($_POST['verify_ok'] ?? ''); $v['verify_ok'] = $vo === '1' ? 1 : ($vo === '0' ? 0 : null);
            $s = (string)($_POST['status'] ?? 'open'); $v['status'] = isset(kz_statuses()[$s]) ? $s : 'open';
            if ($v['status'] === 'closed' && $v['closed_on'] === '') $v['closed_on'] = kz_today();
            if ($v['title'] === '') $err = '件名を入れてください。';
            $rows = array();
            foreach ((array)($_POST['act'] ?? array()) as $a) {
                $what = mb_substr(trim((string)($a['what'] ?? '')), 0, 1000); if ($what === '') continue;
                $due = kz_date((string)($a['due'] ?? '')); $done = kz_date((string)($a['done_on'] ?? ''));
                if ((trim((string)($a['due'] ?? '')) !== '' && $due === '') || (trim((string)($a['done_on'] ?? '')) !== '' && $done === '')) $err = '是正処置の日付が読めません。';
                $rows[] = array($what, mb_substr(trim((string)($a['owner'] ?? '')), 0, 100), $due, $done);
            }
            if ($err === '') {
                $db = kz_db(); $db->beginTransaction();
                if ($n) {
                    $set = implode(', ', array_map(fn($k) => $k . ' = ?', array_keys($v)));
                    kz_exec('UPDATE ncr SET ' . $set . ', updated_at = ? WHERE id = ?', array_merge(array_values($v), array(kz_now(), $id)));
                } else {
                    $v['no'] = kz_next_no('ncr', 'NC');
                    $id = kz_exec('INSERT INTO ncr (' . implode(', ', array_keys($v)) . ', created_at, updated_at) VALUES (' . implode(',', array_fill(0, count($v) + 2, '?')) . ')', array_merge(array_values($v), array(kz_now(), kz_now())));
                }
                kz_exec('DELETE FROM actions WHERE ncr_id = ?', array($id));
                foreach ($rows as $i => $r) kz_exec('INSERT INTO actions (ncr_id, what, owner, due, done_on, sort) VALUES (?,?,?,?,?,?)', array($id, $r[0], $r[1], $r[2], $r[3], $i * 10));
                $db->commit();
                kz_flash('保存しました。'); kz_go(kz_u('ncr', array('id' => $id))); return;
            }
            $n = array_merge($n ?? array(), $v, array('id' => $id));
            $acts = array_map(fn($r) => array('what' => $r[0], 'owner' => $r[1], 'due' => $r[2], 'done_on' => $r[3]), $rows);
        }
    }
    $n = $n ?? array('kind' => 'claim', 'status' => 'open', 'found_on' => kz_today(), 'verify_ok' => null);
    $acts = $acts ?? ($id ? kz_actions($id) : array());
    $g = fn($k) => (string)($n[$k] ?? '');
    kz_head(($id ? '記録を直す' : '不適合を受け付ける') . '｜Kurage 是正処置・なぜなぜ分析台帳'); kz_top('ncrs');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h($id ? kz_u('ncr', array('id' => $id)) : kz_u('ncrs')) . '">← 戻る</a></p>' . kz_msgs('', $err) . '<form method="post">' . kz_csrf();
    echo '<div class="card"><h1>' . ($id ? h($g('no')) . ' の記録を直す' : '不適合を受け付ける') . '</h1><div class="grid3"><div><label class="f">区分</label>' . kz_sel('kind', kz_kinds(), $g('kind')) . '</div><div><label class="f">状態</label>' . kz_sel('status', kz_statuses(), $g('status')) . '</div>'
       . '<div>' . kz_in_text('回答期限（顧客への回答など・任意）', 'reply_due', $g('reply_due'), 'date') . '</div></div>'
       . kz_in_text('件名', 'title', $g('title'), 'text', '例：カバー部品のショートショット（顧客クレーム）')
       . '<div class="grid3"><div>' . kz_in_text('発生・発見日', 'found_on', $g('found_on'), 'date') . '</div><div>' . kz_in_text('発見した人・部署', 'found_by', $g('found_by')) . '</div><div>' . kz_in_text('数量', 'qty', $g('qty'), 'text', '例：120個中 8個') . '</div></div>'
       . '<div class="grid3"><div>' . kz_in_text('品番・品名', 'product', $g('product')) . '</div><div>' . kz_in_text('工程・場所', 'place', $g('place')) . '</div><div>' . kz_in_text('顧客・相手', 'customer', $g('customer')) . '</div></div>'
       . kz_in_area('現象（いつ・どこで・何が・どれだけ。分かっている事実だけ）', 'description', $g('description'), '', 4) . kz_in_text('チーム（8D の D1・任意）', 'team', $g('team')) . '</div>';
    echo '<div class="card"><h2>1. 応急処置（修正）と流出品への対処</h2>' . kz_in_area('応急処置', 'containment', $g('containment'), '例：在庫と出荷前の品を全数選別。金型の温度を上げて生産を再開') . '<div class="grid2"><div>' . kz_in_text('した日', 'contain_on', $g('contain_on'), 'date') . '</div><div>' . kz_in_text('した人', 'contain_by', $g('contain_by')) . '</div></div>'
       . kz_in_area('結果への対処（流出した品・顧客への連絡など）', 'consequence', $g('consequence')) . '</div>';
    echo '<div class="card"><h2>2. 原因</h2><p class="mut">なぜなぜ分析は保存のあとに「なぜなぜ分析」の画面で入れます。ここには、その結果のまとめを書きます。</p>' . kz_in_area('根本原因のまとめ', 'root_cause', $g('root_cause'))
       . kz_in_area('流出の原因（なぜ見逃したか・8D の D4 の escape point）', 'escape_cause', $g('escape_cause')) . kz_in_area('類似の不適合があるか、起こりうるか', 'similar', $g('similar')) . '</div>';
    echo '<div class="card"><h2>3. 是正処置</h2><div class="scroll-x"><table class="inp"><tr><th>処置の内容</th><th>担当</th><th>期限</th><th>済んだ日</th></tr>';
    $acts = array_merge($acts, array_fill(0, 3, array()));
    foreach ($acts as $i => $a) echo '<tr><td><input type="text" name="act[' . $i . '][what]" value="' . h($a['what'] ?? '') . '" style="min-width:16em"></td><td><input type="text" name="act[' . $i . '][owner]" value="' . h($a['owner'] ?? '') . '" style="min-width:7em"></td><td><input type="date" name="act[' . $i . '][due]" value="' . h($a['due'] ?? '') . '"></td><td><input type="date" name="act[' . $i . '][done_on]" value="' . h($a['done_on'] ?? '') . '"></td></tr>';
    echo '</table></div><p class="mut">行を消すときは、処置の内容を空にして保存します。</p></div>';
    $vo = $n['verify_ok'] === null || $n['verify_ok'] === '' ? '' : (string)(int)$n['verify_ok'];
    echo '<div class="card"><h2>4. 効果の確認</h2><div class="grid3"><div>' . kz_in_text('確認の予定日', 'verify_due', $g('verify_due'), 'date') . '</div><div>' . kz_in_text('確認した日', 'verify_on', $g('verify_on'), 'date') . '</div><div>' . kz_in_text('確認した人', 'verify_by', $g('verify_by')) . '</div></div>'
       . '<label class="f">結果</label><label class="c"><input type="radio" name="verify_ok" value=""' . ($vo === '' ? ' checked' : '') . '>まだ</label><label class="c"><input type="radio" name="verify_ok" value="1"' . ($vo === '1' ? ' checked' : '') . '>効果あり</label><label class="c"><input type="radio" name="verify_ok" value="0"' . ($vo === '0' ? ' checked' : '') . '>効果が足りない</label>'
       . kz_in_area('確かめた内容と結果（何を・どれだけの期間・数で見たか）', 'verify_result', $g('verify_result')) . kz_in_area('水平展開（ほかの製品・工程・設備への展開）', 'horizontal', $g('horizontal'))
       . kz_in_area('リスク及び機会の更新（必要なとき）', 'risk_update', $g('risk_update')) . kz_in_area('仕組み（QMS）の変更（手順書・標準・FMEA・QC工程表など。必要なとき）', 'qms_change', $g('qms_change')) . '</div>';
    echo '<div class="card"><h2>5. 終わり</h2><div class="grid3"><div>' . kz_in_text('終わった日', 'closed_on', $g('closed_on'), 'date') . '</div><div>' . kz_in_text('承認した人', 'approved_by', $g('approved_by')) . '</div><div>' . kz_in_text('チームへの労い（8D の D8・任意）', 'd8_note', $g('d8_note')) . '</div></div>'
       . '<p style="margin-top:14px"><button class="btn">保存</button> <a class="btn gray" href="' . h($id ? kz_u('ncr', array('id' => $id)) : kz_u('ncrs')) . '">やめる</a></p></div></form>';
    if ($id) echo '<form method="post" class="noprint" onsubmit="return confirm(\'この不適合と、なぜなぜ分析・是正処置の記録を消します。よろしいですか？\')">' . kz_csrf() . '<input type="hidden" name="delete" value="1"><button class="btn gray sm">この不適合を消す</button></form>';
    kz_foot();
}

/* ----- なぜなぜ分析 ----- */
function kz_why_edit_nodes(array $tree, int $parent = 0, int $lv = 1): string
{
    if (empty($tree[$parent])) return '';
    $o = '<ul class="tree">';
    foreach ($tree[$parent] as $w) {
        $i = (int)$w['id'];
        $o .= '<li><div class="wnode' . ((int)$w['is_root'] ? ' root' : '') . '"><span class="lvl">なぜ' . $lv . '</span><input type="text" name="w[' . $i . '][text]" value="' . h($w['text']) . '" aria-label="なぜ' . $lv . '">'
            . '<span class="ops">' . kz_sel('w[' . $i . '][cat]', kz_cats(), $w['cat'], '分類') . '<label class="c"><input type="checkbox" name="w[' . $i . '][root]" value="1"' . ((int)$w['is_root'] ? ' checked' : '') . '>根本原因</label>'
            . '<label class="c"><input type="checkbox" name="w[' . $i . '][del]" value="1">消す</label>'
            . ($lv < 5 ? '<button class="btn xs ghost" name="add" value="' . $i . '">＋ この下のなぜ</button>' : '<span class="mut">5段目</span>')
            . (kz_ai_on() && $lv < 5 ? '<button class="btn xs gray" name="ai" value="' . $i . '" title="この下のなぜの候補を AI に出させる">AI の候補</button>' : '') . '</span></div>'
            . kz_why_edit_nodes($tree, $i, $lv + 1) . '</li>';
    }
    return $o . '</ul>';
}

function kz_page_why(int $id): void
{
    $n = kz_ncr($id); if (!$n) { kz_404(); return; }
    $err = ''; $msg = kz_flash(); $cands = null; $cand_parent = 0;
    if (kz_post()) {
        if (!kz_csrf_ok()) $err = '画面を開き直してから、もう一度押してください。';
        elseif (isset($_POST['take'])) {
            // AI の候補のうち、人が選んだものだけを足す
            $par = (int)($_POST['cand_parent'] ?? 0); $plv = $par ? (int)(kz_one('SELECT level FROM whys WHERE id = ? AND ncr_id = ?', array($par, $id))['level'] ?? 0) : 0;
            if ($par && !$plv) $err = '足す先のなぜが見つかりません。';
            else {
                $c = 0;
                foreach ((array)($_POST['cand'] ?? array()) as $x) {
                    if (empty($x['on'])) continue;
                    $t = mb_substr(trim((string)($x['why'] ?? '')), 0, 300); if ($t === '') continue;
                    $cat = isset(kz_cats()[(string)($x['cat'] ?? '')]) ? (string)$x['cat'] : null;
                    kz_exec('INSERT INTO whys (ncr_id, parent_id, level, text, cat, from_ai, sort) VALUES (?,?,?,?,?,1,?)', array($id, $par ?: null, $plv + 1, $t, $cat, 900 + $c)); $c++;
                }
                kz_exec('UPDATE ncr SET updated_at = ? WHERE id = ?', array(kz_now(), $id));
                kz_flash($c ? '選んだ ' . $c . ' 個のなぜを足しました。確かめた結果に合わせて直してください。' : '選んだ候補がありませんでした。'); kz_go(kz_u('why', array('id' => $id))); return;
            }
        } else {
            $db = kz_db(); $db->beginTransaction();
            $mine = array(); foreach (kz_whys($id) as $w) $mine[(int)$w['id']] = $w;
            foreach ((array)($_POST['w'] ?? array()) as $wid => $x) {
                $wid = (int)$wid; if (!isset($mine[$wid])) continue;
                if (!empty($x['del'])) { kz_exec('DELETE FROM whys WHERE id = ?', array($wid)); continue; }
                $t = mb_substr(trim((string)($x['text'] ?? '')), 0, 300);
                $cat = isset(kz_cats()[(string)($x['cat'] ?? '')]) ? (string)$x['cat'] : null;
                if ($t === '' && !isset($_POST['add'])) { kz_exec('DELETE FROM whys WHERE id = ?', array($wid)); continue; }
                kz_exec('UPDATE whys SET text = ?, cat = ?, is_root = ? WHERE id = ?', array($t, $cat, empty($x['root']) ? 0 : 1, $wid));
            }
            $nt = mb_substr(trim((string)($_POST['new_text'] ?? '')), 0, 300);
            if ($nt !== '') kz_exec('INSERT INTO whys (ncr_id, parent_id, level, text, cat, sort) VALUES (?,NULL,1,?,?,?)', array($id, $nt, isset(kz_cats()[(string)($_POST['new_cat'] ?? '')]) ? (string)$_POST['new_cat'] : null, 500));
            $focus = '';
            if (isset($_POST['add'])) {
                $par = (int)$_POST['add']; $plv = $par ? (int)(kz_one('SELECT level FROM whys WHERE id = ? AND ncr_id = ?', array($par, $id))['level'] ?? 0) : 0;
                if (($par === 0 || $plv) && $plv < 5) { $nid = kz_exec('INSERT INTO whys (ncr_id, parent_id, level, text, sort) VALUES (?,?,?,?,?)', array($id, $par ?: null, $plv + 1, '', 999)); $focus = '#w' . $nid; }
            }
            kz_exec('UPDATE ncr SET updated_at = ? WHERE id = ?', array(kz_now(), $id));
            $db->commit();
            if (isset($_POST['ai'])) {
                $cand_parent = (int)$_POST['ai']; $chain = array();
                if ($cand_parent) { $by = array(); foreach (kz_whys($id) as $w) $by[(int)$w['id']] = $w; $x = $by[$cand_parent] ?? null; $g = 0; while ($x && $g++ < 10) { array_unshift($chain, $x); $x = $by[(int)$x['parent_id']] ?? null; } }
                try { $cands = kz_ai_whys($n, $chain); } catch (Throwable $e) { $err = $e->getMessage(); }
            } else { kz_flash('保存しました。'); kz_go(kz_u('why', array('id' => $id)) . $focus); return; }
        }
    }
    $ws = kz_whys($id); $tree = kz_why_tree($ws);
    kz_head('なぜなぜ分析｜' . $n['no'] . ' ' . $n['title']); kz_top('ncrs');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(kz_u('ncr', array('id' => $id))) . '">← ' . h($n['no'] . ' ' . $n['title']) . '</a></p>' . kz_msgs($msg, $err);
    echo '<div class="card"><h1>なぜなぜ分析</h1><p><b>現象：</b>' . nl2br(h($n['description'])) . '</p>'
       . '<p class="mut">「なぜ」を5段まで重ねます。1つのなぜの下に、いくつも枝分かれさせてかまいません。対策を打つ先の「なぜ」に「根本原因」の印を付けると、報告書と特性要因図に出ます。現場・現物で確かめられたことを書き、確かめていない推測は確かめてから残します。</p></div>';
    if ($cands !== null) {
        echo '<div class="card" style="border:2px solid #c7d2fe"><h2>AI の候補（まだ保存していません）</h2><p class="mut">AI が出した仮説です。現場で確かめる値打ちのあるものだけ選んで「選んだものを足す」を押してください。足したあとで言葉を直せます。</p><form method="post">' . kz_csrf() . '<input type="hidden" name="cand_parent" value="' . $cand_parent . '"><input type="hidden" name="take" value="1">';
        foreach ($cands as $i => $c) echo '<div class="wnode" style="margin:6px 0"><label class="c"><input type="checkbox" name="cand[' . $i . '][on]" value="1"></label><div><b>' . h($c['why']) . '</b>' . ($c['cat'] ? ' <span class="tag">' . h(kz_cats()[$c['cat']]) . '</span>' : '') . ($c['check'] ? '<br><span class="mut">確かめ方：' . h($c['check']) . '</span>' : '')
            . '<input type="hidden" name="cand[' . $i . '][why]" value="' . h($c['why']) . '"><input type="hidden" name="cand[' . $i . '][cat]" value="' . h($c['cat']) . '"></div><span></span></div>';
        echo '<p><button class="btn sm">選んだものを足す</button> <a class="btn gray sm" href="' . h(kz_u('why', array('id' => $id))) . '">どれも足さない</a></p></form></div>';
    }
    echo '<form method="post" class="card">' . kz_csrf();
    echo $ws ? kz_why_edit_nodes($tree) : '<p class="mut">まだなぜがありません。下の「なぜ1を足す」から始めます。</p>';
    echo '<div class="wnode" style="margin-top:12px"><span class="lvl">なぜ1</span><input type="text" name="new_text" placeholder="現象に対する最初のなぜ（例：ゲート付近の樹脂が冷えて固まり、末端まで充填しなかったから）" aria-label="新しいなぜ1"><span class="ops">' . kz_sel('new_cat', kz_cats(), '', '分類') . '</span></div>';
    echo '<p style="margin-top:12px" class="bar"><button class="btn">保存</button><button class="btn ghost sm" name="add" value="0">＋ なぜ1を足す</button>' . (kz_ai_on() ? '<button class="btn gray sm" name="ai" value="0">AI になぜ1の候補を出させる</button>' : '<span class="mut">AI の下書きは設定で使えるようになります（任意）。</span>') . '</p></form>';
    $chains = kz_root_chains($ws);
    if ($chains) {
        echo '<div class="card"><h2>根本原因までの道筋</h2><ol>';
        foreach ($chains as $c) echo '<li>' . implode(' → ', array_map(fn($w) => h($w['text']), $c)) . '</li>';
        echo '</ol><p class="mut">まとめは「記録を直す」の「根本原因のまとめ」に書きます。</p></div>';
    }
    kz_foot();
}

/* ----- 報告書 ----- */
function kz_page_report(int $id): void
{
    $n = kz_ncr($id); if (!$n) { kz_404(); return; }
    $style = ($_GET['style'] ?? 'std') === '8d' ? '8d' : 'std';
    $ws = kz_whys($id); $acts = kz_actions($id); $chains = kz_root_chains($ws);
    $whyhtml = $ws ? kz_why_view(kz_why_tree($ws)) : '';
    $roots = $chains ? '<ol style="margin:4px 0 0;padding-left:1.4em">' . implode('', array_map(fn($c) => '<li>' . implode(' → ', array_map(fn($w) => h($w['text']), $c)) . '</li>', $chains)) . '</ol>' : '';
    $acttab = $acts ? '<table style="width:100%"><tr><th>処置の内容</th><th>担当</th><th>期限</th><th>済んだ日</th></tr>' . implode('', array_map(fn($a) => '<tr><td>' . h($a['what']) . '</td><td>' . h($a['owner']) . '</td><td>' . h($a['due']) . '</td><td>' . h($a['done_on']) . '</td></tr>', $acts)) . '</table>' : '';
    $ver = h($n['verify_on']) . '　' . h($n['verify_by']) . ($n['verify_ok'] === null ? '' : ((int)$n['verify_ok'] ? '　【効果あり】' : '　【効果が足りない】')) . "\n" . h($n['verify_result']);
    $head = '<dl class="meta"><dt>番号</dt><dd>' . h($n['no']) . '</dd><dt>区分</dt><dd>' . h(kz_kinds()[$n['kind']] ?? '') . '</dd><dt>件名</dt><dd><b>' . h($n['title']) . '</b></dd><dt>品番・品名</dt><dd>' . h($n['product']) . '</dd><dt>顧客・相手</dt><dd>' . h($n['customer']) . '</dd></dl>';
    kz_head(($style === '8d' ? '8Dレポート_' : '是正処置報告書_') . $n['no']);
    echo '<div class="wrap"><p class="noprint"><button class="btn" onclick="print()">印刷する</button> <a class="btn gray" href="' . h(kz_u('ncr', array('id' => $id))) . '">戻る</a> <a class="btn ghost sm" href="' . h(kz_u('report', array('id' => $id, 'style' => $style === '8d' ? 'std' : '8d'))) . '">' . ($style === '8d' ? '是正処置報告書の形にする' : '8D 形式にする') . '</a></p>';
    echo '<h1 style="text-align:center">' . ($style === '8d' ? '8D レポート（問題解決報告書）' : '不適合・是正処置報告書') . '</h1><p style="text-align:right">' . h(KZ_ORG_NAME) . '　作成 ' . h(kz_today()) . '</p>' . $head;
    $tr = fn(string $th, string $td, bool $raw = false) => '<tr class="blk"><th>' . h($th) . '</th><td>' . ($raw ? $td : h($td)) . '</td></tr>';
    echo '<table class="form" style="margin-top:8px;width:100%">';
    if ($style === '8d') {
        echo $tr('D0 準備・緊急対応', "発見：" . $n['found_on'] . '　' . $n['found_by'] . "\n" . ($n['contain_on'] ? '最初の対応：' . $n['contain_on'] . '　' . $n['contain_by'] : ''))
           . $tr('D1 チーム', (string)$n['team'])
           . $tr('D2 問題の記述', "工程・場所：" . $n['place'] . "\n数量：" . $n['qty'] . "\n" . $n['description'])
           . $tr('D3 暫定処置（封じ込め）', $n['containment'] . ($n['consequence'] ? "\n\n流出品・顧客への対処：" . $n['consequence'] : ''))
           . $tr('D4 根本原因と流出の原因', '<b>なぜなぜ分析</b>' . $whyhtml . ($roots ? '<b>根本原因</b>' . $roots : '') . ($n['root_cause'] ? '<p style="margin:6px 0 0">' . nl2br(h($n['root_cause'])) . '</p>' : '') . ($n['escape_cause'] ? '<p style="margin:6px 0 0"><b>流出の原因：</b>' . nl2br(h($n['escape_cause'])) . '</p>' : ''), true)
           . $tr('D5 恒久対策の選定', $acttab, true)
           . $tr('D6 恒久対策の実施と効果の確認', $ver, true)
           . $tr('D7 再発防止（水平展開・仕組みの変更）', trim(($n['horizontal'] ? '水平展開：' . $n['horizontal'] : '') . "\n" . ($n['qms_change'] ? '仕組みの変更：' . $n['qms_change'] : '') . "\n" . ($n['risk_update'] ? 'リスク及び機会の更新：' . $n['risk_update'] : '')))
           . $tr('D8 チームへの労い・完了', trim($n['d8_note'] . "\n終わった日：" . $n['closed_on'] . '　承認：' . $n['approved_by']));
    } else {
        echo $tr('不適合の内容', "発生・発見日：" . $n['found_on'] . '　' . $n['found_by'] . "\n工程・場所：" . $n['place'] . "\n数量：" . $n['qty'] . "\n" . $n['description'])
           . $tr('修正（応急処置）', $n['containment'] . ($n['contain_on'] ? "\n" . $n['contain_on'] . '　' . $n['contain_by'] : ''))
           . $tr('結果への対処', (string)$n['consequence'])
           . $tr('不適合の分析と原因', '<b>なぜなぜ分析</b>' . $whyhtml . ($roots ? '<b>根本原因</b>' . $roots : '') . ($n['root_cause'] ? '<p style="margin:6px 0 0">' . nl2br(h($n['root_cause'])) . '</p>' : '') . ($n['escape_cause'] ? '<p style="margin:6px 0 0"><b>流出の原因：</b>' . nl2br(h($n['escape_cause'])) . '</p>' : ''), true)
           . $tr('類似の不適合の有無', (string)$n['similar'])
           . $tr('是正処置', $acttab, true)
           . $tr('是正処置の有効性のレビュー', $ver, true)
           . $tr('水平展開', (string)$n['horizontal'])
           . $tr('リスク及び機会の更新', (string)$n['risk_update'])
           . $tr('品質マネジメントシステムの変更', (string)$n['qms_change']);
    }
    echo '</table>';
    echo '<table class="form" style="margin-top:10px;width:auto;margin-left:auto"><tr><th style="width:5em">作成</th><td style="width:9em;height:3.2em"></td><th style="width:5em">確認</th><td style="width:9em"></td><th style="width:5em">承認</th><td style="width:9em">' . h($n['approved_by']) . '</td></tr></table>';
    echo '<p class="mut" style="margin-top:8px;font-size:9pt">' . ($style === '8d' ? '8D（Eight Disciplines）は、Ford Motor Company の Team Oriented Problem Solving（1987 年）に始まる問題解決の手順です。D0〜D8 の見出しは Kurage 是正処置・なぜなぜ分析台帳の書式です。' : 'この書式の項目は、ISO 9001:2015 の 10.2（不適合及び是正処置）が求める処置の流れと、10.2.2 で残すことになっている記録（不適合の性質とその後にとった処置・是正処置の結果）に合わせた Kurage 是正処置・なぜなぜ分析台帳の書式です。規格の本文ではありません。')
       . '　印刷 ' . h(kz_now()) . '</p></div></body></html>';
}

/* ================= 期限の一覧 ================= */
function kz_page_due(): void
{
    $acts = kz_due_actions(); $ver = kz_due_verify(); $rep = kz_due_reply(); $chg = kz_change_pending();
    kz_head('期限の一覧｜Kurage 是正処置・なぜなぜ分析台帳'); kz_top('due');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">期限の一覧</h1><span style="flex:1"></span><button class="btn gray sm noprint" onclick="print()">印刷</button></div><p class="mut">期限を過ぎたものと、' . kz_soon_days() . '日以内のもの（日数は設定で変えられます）。今日 ' . h(kz_today()) . '</p></div>';
    echo '<div class="card" id="act"><div class="bar"><h2 style="margin:0">是正処置</h2><span style="flex:1"></span><a class="btn gray xs noprint" href="' . h(kz_u('csv', array('t' => 'due_act'))) . '">CSV</a></div><div class="scroll-x"><table><tr><th>期限</th><th>処置の内容</th><th>担当</th><th>不適合</th></tr>';
    foreach ($acts as $a) echo '<tr><td>' . kz_due_badge((string)$a['due']) . '</td><td>' . h($a['what']) . '</td><td>' . h($a['owner']) . '</td><td><a href="' . h(kz_u('ncr', array('id' => $a['nid']))) . '">' . h($a['no'] . ' ' . $a['title']) . '</a></td></tr>';
    if (!$acts) echo '<tr><td colspan="4" class="mut">ありません。</td></tr>';
    echo '</table></div></div>';
    echo '<div class="card" id="verify"><h2>効果の確認</h2><div class="scroll-x"><table><tr><th>確認の予定日</th><th>不適合</th><th>状態</th></tr>';
    foreach ($ver as $n) echo '<tr><td>' . kz_due_badge((string)$n['verify_due']) . '</td><td><a href="' . h(kz_u('ncr', array('id' => $n['id']))) . '">' . h($n['no'] . ' ' . $n['title']) . '</a></td><td>' . kz_status_tag((string)$n['status']) . '</td></tr>';
    if (!$ver) echo '<tr><td colspan="3" class="mut">ありません。</td></tr>';
    echo '</table></div></div>';
    echo '<div class="card" id="reply"><h2>回答期限</h2><div class="scroll-x"><table><tr><th>回答期限</th><th>不適合</th><th>顧客・相手</th><th>状態</th></tr>';
    foreach ($rep as $n) echo '<tr><td>' . kz_due_badge((string)$n['reply_due']) . '</td><td><a href="' . h(kz_u('ncr', array('id' => $n['id']))) . '">' . h($n['no'] . ' ' . $n['title']) . '</a></td><td>' . h($n['customer']) . '</td><td>' . kz_status_tag((string)$n['status']) . '</td></tr>';
    if (!$rep) echo '<tr><td colspan="4" class="mut">ありません。</td></tr>';
    echo '</table></div></div>';
    echo '<div class="card" id="change"><h2>4M変更</h2><div class="scroll-x"><table><tr><th>変更</th><th>確かめること</th></tr>';
    foreach ($chg as $c) echo '<tr><td><a href="' . h(kz_u('change_edit', array('id' => $c['id']))) . '">' . h($c['no'] . ' ' . $c['title']) . '</a></td><td>' . h($c['why']) . '</td></tr>';
    if (!$chg) echo '<tr><td colspan="2" class="mut">ありません。</td></tr>';
    echo '</table></div></div>';
    kz_foot();
}

/* ================= CSV ================= */
function kz_page_csv(): void
{
    $t = (string)($_GET['t'] ?? '');
    $names = array('ncr' => '不適合', 'due_act' => '期限が近い是正処置', 'fmea' => 'FMEA', 'chart' => '管理図のデータ', 'changes' => '4M変更');
    if (!isset($names[$t])) { kz_404(); return; }
    $id = (int)($_GET['id'] ?? 0);
    if ($t === 'fmea') { $f = kz_one('SELECT * FROM fmea WHERE id = ?', array($id)); if (!$f) { kz_404(); return; } $names[$t] = 'FMEA_' . $f['title']; }
    if ($t === 'chart') { $c = kz_one('SELECT * FROM charts WHERE id = ?', array($id)); if (!$c) { kz_404(); return; } $names[$t] = '管理図_' . $c['title']; }
    header('Content-Type: text/csv; charset=utf-8'); header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($names[$t] . '_' . date('Ymd') . '.csv'));
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    if ($t === 'ncr') {
        fputcsv($o, array('番号', '区分', '状態', '件名', '発生・発見日', '発見した人', '品番・品名', '工程・場所', '顧客・相手', '数量', '現象', '回答期限', '応急処置', '応急処置の日', '結果への対処', '根本原因（印を付けたなぜ）', '根本原因のまとめ', '流出の原因', '類似の不適合', '是正処置（内容／担当／期限／済んだ日）', '効果の確認の予定日', '確認した日', '確認した人', '効果', '確認の結果', '水平展開', 'リスク及び機会の更新', 'QMSの変更', '終わった日', '承認'));
        foreach (kz_all('SELECT * FROM ncr ORDER BY found_on, id') as $n) {
            $roots = implode("\n", array_map(fn($c) => implode(' → ', array_column($c, 'text')), kz_root_chains(kz_whys((int)$n['id']))));
            $acts = implode("\n", array_map(fn($a) => $a['what'] . '／' . $a['owner'] . '／' . $a['due'] . '／' . $a['done_on'], kz_actions((int)$n['id'])));
            fputcsv($o, array($n['no'], kz_kinds()[$n['kind']] ?? '', kz_statuses()[$n['status']] ?? '', $n['title'], $n['found_on'], $n['found_by'], $n['product'], $n['place'], $n['customer'], $n['qty'], $n['description'], $n['reply_due'], $n['containment'], $n['contain_on'], $n['consequence'],
                $roots, $n['root_cause'], $n['escape_cause'], $n['similar'], $acts, $n['verify_due'], $n['verify_on'], $n['verify_by'], $n['verify_ok'] === null ? '' : ((int)$n['verify_ok'] ? '効果あり' : '効果が足りない'), $n['verify_result'], $n['horizontal'], $n['risk_update'], $n['qms_change'], $n['closed_on'], $n['approved_by']));
        }
    } elseif ($t === 'due_act') {
        fputcsv($o, array('期限', '残りの日数', '処置の内容', '担当', '不適合の番号', '件名'));
        foreach (kz_due_actions() as $a) fputcsv($o, array($a['due'], kz_days(kz_today(), (string)$a['due']), $a['what'], $a['owner'], $a['no'], $a['title']));
    } elseif ($t === 'fmea') {
        kz_fmea_csv_out($o, $id);
    } elseif ($t === 'chart') {
        $c = kz_one('SELECT * FROM charts WHERE id = ?', array($id));
        fputcsv($o, $c['kind'] === 'p' ? array('ラベル', '調べた数', '不適合品の数') : array('ラベル', '測定値…'));
        foreach (kz_all('SELECT * FROM chart_rows WHERE chart_id = ? ORDER BY seq', array($id)) as $r) fputcsv($o, $c['kind'] === 'p' ? array($r['label'], $r['n'], $r['d']) : array_merge(array($r['label']), explode(',', (string)$r['vals'])));
    } else {
        fputcsv($o, array('番号', '分類', '状態', '件名', '品番・品名', '工程', '理由', '変更の内容', '申請した人', '申請日', '予定日', '実施日', '初物確認', '初物確認の日', '確認した人', '初物の判定', '顧客への連絡', '承認した人', '承認日'));
        foreach (kz_all('SELECT * FROM changes ORDER BY id') as $c) fputcsv($o, array($c['no'], kz_cats()[$c['cat']] ?? '', kz_change_statuses()[$c['status']] ?? '', $c['title'], $c['product'], $c['process'], $c['reason'], $c['content'], $c['requested_by'], $c['requested_on'], $c['planned_on'], $c['applied_on'], $c['first_check'], $c['first_on'], $c['first_by'], $c['first_ok'] === null ? '' : ((int)$c['first_ok'] ? '合格' : '不合格'), $c['customer_notice'], $c['approved_by'], $c['approved_on']));
    }
    fclose($o);
}

/* ================= AI（MCP）の窓口：読むだけ ================= */
function kz_api_mcp(): void
{
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    $out = function (int $c, array $a): void { http_response_code($c); echo json_encode($a, JSON_UNESCAPED_UNICODE); };
    $tok = (string)KZ_API_TOKEN;
    if ($tok === '' || KZ_DEMO) { $out(404, array('ok' => false, 'error' => 'AI の窓口は閉じています（KZ_API_TOKEN が空）')); return; }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { $out(405, array('ok' => false, 'error' => 'POST で呼んでください')); return; }
    $ff = kz_dir() . '/mcp_fail.json'; $now = time(); $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $fails = is_file($ff) ? (json_decode((string)file_get_contents($ff), true) ?: array()) : array();
    $mine = array_values(array_filter($fails[$ip] ?? array(), fn($t) => $t > $now - 600));
    if (count($mine) >= 10) { $out(429, array('ok' => false, 'error' => '合言葉の間違いが続いたため、しばらく止めています')); return; }
    $sent = (string)($_SERVER['HTTP_X_KZESEI_TOKEN'] ?? '');
    if ($sent === '' || !hash_equals($tok, $sent)) { $mine[] = $now; $fails[$ip] = $mine; @file_put_contents($ff, json_encode($fails), LOCK_EX); $out(401, array('ok' => false, 'error' => '合言葉（トークン）が違います')); return; }
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in)) { $out(400, array('ok' => false, 'error' => '本文は JSON で送ってください')); return; }
    $cmd = (string)($in['cmd'] ?? ''); $a = is_array($in['args'] ?? null) ? $in['args'] : array();
    $nj = fn(array $n) => array('id' => (int)$n['id'], 'no' => $n['no'], 'kind' => kz_kinds()[$n['kind']] ?? $n['kind'], 'status' => kz_statuses()[$n['status']] ?? $n['status'], 'title' => $n['title'], 'found_on' => $n['found_on'] ?: null, 'product' => $n['product'] ?: null, 'customer' => $n['customer'] ?: null, 'reply_due' => $n['reply_due'] ?: null, 'verify_due' => $n['verify_due'] ?: null);
    if ($cmd === 'ncrs') {
        $st = (string)($a['status'] ?? ''); $q = '%' . trim((string)($a['q'] ?? '')) . '%';
        $code = array_search($st, kz_statuses(), true) ?: (isset(kz_statuses()[$st]) ? $st : '');
        $res = array_map($nj, kz_all('SELECT * FROM ncr WHERE (title LIKE ? OR no LIKE ? OR product LIKE ? OR customer LIKE ? OR description LIKE ?)' . ($code !== '' ? ' AND status = ?' : '') . ' ORDER BY found_on DESC, id DESC LIMIT 300', array_merge(array($q, $q, $q, $q, $q), $code !== '' ? array($code) : array())));
    } elseif ($cmd === 'ncr') {
        $n = kz_ncr((int)($a['id'] ?? 0));
        if (!$n && !empty($a['no'])) $n = kz_one('SELECT * FROM ncr WHERE no = ?', array((string)$a['no']));
        if (!$n) { $out(404, array('ok' => false, 'error' => '不適合が見つかりません')); return; }
        $ws = kz_whys((int)$n['id']);
        $res = $nj($n) + array('found_by' => $n['found_by'], 'place' => $n['place'], 'qty' => $n['qty'], 'description' => $n['description'], 'containment' => $n['containment'], 'contain_on' => $n['contain_on'] ?: null, 'consequence' => $n['consequence'],
            'whys' => array_map(fn($w) => array('id' => (int)$w['id'], 'parent_id' => $w['parent_id'] ? (int)$w['parent_id'] : null, 'level' => (int)$w['level'], 'text' => $w['text'], 'category' => kz_cats()[$w['cat']] ?? null, 'root_cause' => (bool)$w['is_root'], 'from_ai_candidate' => (bool)$w['from_ai']), $ws),
            'root_cause_chains' => array_map(fn($c) => array_column($c, 'text'), kz_root_chains($ws)), 'root_cause_summary' => $n['root_cause'], 'escape_cause' => $n['escape_cause'], 'similar' => $n['similar'],
            'actions' => array_map(fn($x) => array('what' => $x['what'], 'owner' => $x['owner'], 'due' => $x['due'] ?: null, 'done_on' => $x['done_on'] ?: null), kz_actions((int)$n['id'])),
            'verification' => array('due' => $n['verify_due'] ?: null, 'on' => $n['verify_on'] ?: null, 'by' => $n['verify_by'] ?: null, 'effective' => $n['verify_ok'] === null ? null : (bool)$n['verify_ok'], 'result' => $n['verify_result']),
            'horizontal' => $n['horizontal'], 'risk_update' => $n['risk_update'], 'qms_change' => $n['qms_change'], 'closed_on' => $n['closed_on'] ?: null, 'approved_by' => $n['approved_by'] ?: null);
    } elseif ($cmd === 'overdue') {
        $res = array('today' => kz_today(), 'soon_days' => kz_soon_days(),
            'actions' => array_map(fn($x) => array('ncr_no' => $x['no'], 'ncr_title' => $x['title'], 'what' => $x['what'], 'owner' => $x['owner'], 'due' => $x['due'], 'days_left' => kz_days(kz_today(), (string)$x['due'])), kz_due_actions()),
            'verifications' => array_map(fn($n) => array('ncr_no' => $n['no'], 'title' => $n['title'], 'verify_due' => $n['verify_due'], 'days_left' => kz_days(kz_today(), (string)$n['verify_due'])), kz_due_verify()),
            'replies' => array_map(fn($n) => array('ncr_no' => $n['no'], 'title' => $n['title'], 'customer' => $n['customer'], 'reply_due' => $n['reply_due'], 'days_left' => kz_days(kz_today(), (string)$n['reply_due'])), kz_due_reply()),
            'changes_4m' => array_map(fn($c) => array('no' => $c['no'], 'title' => $c['title'], 'todo' => $c['why']), kz_change_pending()));
    } elseif ($cmd === 'fmea_high') {
        $res = array('rpn_threshold' => kz_rpn_high(), 's_threshold' => kz_s_high(), 'note' => 'しきい値は利用者の設定（規格の値ではない）。RPN = S×O×D。',
            'rows' => array_map(fn($r) => array('fmea' => $r['ftitle'], 'step' => $r['step'], 'failure_mode' => $r['mode'], 'effect' => $r['effect'], 'cause' => $r['cause'], 's' => (int)$r['s'], 'o' => (int)$r['o'], 'd' => (int)$r['d'], 'rpn' => (int)$r['rpn'], 'action' => $r['action'] ?: null, 'owner' => $r['owner'] ?: null, 'due' => $r['due'] ?: null), kz_fmea_high()));
    } elseif ($cmd === 'spc_signals') {
        $res = array();
        foreach (kz_all('SELECT * FROM charts ORDER BY id') as $c) {
            $r = kz_chart_calc($c);
            $res[] = array('chart_id' => (int)$c['id'], 'title' => $c['title'], 'kind' => $c['kind'] === 'p' ? 'p管理図' : 'X̄-R管理図', 'groups' => $r['count'], 'error' => $r['error'] ?: null, 'limits' => $r['limits'], 'rules_on' => array_map(fn($x) => KZ_RULES[$x] ?? '', $r['rules']),
                'signals' => array_map(fn($s) => array('group' => $s['i'] + 1, 'label' => $s['label'], 'chart' => $s['chart'], 'rules' => array_map(fn($x) => KZ_RULES[$x] ?? (string)$x, $s['rules'])), $r['signals']));
        }
        $res = array('charts' => $res, 'note' => '異常判定のルールは JIS Z 9020-2 の原案 附属書 B の8つのうち、管理図ごとに選んだもの。判定は目安で、原因を調べるのは人。');
    } elseif ($cmd === 'changes') {
        $res = array_map(fn($c) => array('no' => $c['no'], 'category' => kz_cats()[$c['cat']] ?? $c['cat'], 'status' => kz_change_statuses()[$c['status']] ?? $c['status'], 'title' => $c['title'], 'product' => $c['product'], 'process' => $c['process'], 'reason' => $c['reason'], 'content' => $c['content'], 'planned_on' => $c['planned_on'] ?: null, 'applied_on' => $c['applied_on'] ?: null, 'first_check' => $c['first_check'] ?: null, 'first_ok' => $c['first_ok'] === null ? null : (bool)$c['first_ok'], 'approved_by' => $c['approved_by'] ?: null), kz_all('SELECT * FROM changes ORDER BY id DESC LIMIT 300'));
    } else { $out(400, array('ok' => false, 'error' => '知らない cmd です: ' . $cmd)); return; }
    $out(200, array('ok' => true, 'result' => $res));
}

/* ================= デモの見本 ================= */
function kz_demo_seed(PDO $db): void
{
    $f = KZ_HOME . '/demo_seed/seed.php';
    if (is_file($f)) { require_once $f; kz_demo_seed_run($db); }
}
