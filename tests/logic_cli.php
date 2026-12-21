<?php
/**
 * 計算と台帳の論理の試験（画面を開かずに関数を呼ぶ）。答えは手計算した値。
 *   php tests/logic_cli.php
 * データは outputs/test_logic/（毎回作り直す）。
 */
declare(strict_types=1);
$root = dirname(__DIR__);
$dir = $root . '/outputs/test_logic';
if (is_dir($dir)) exec('rm -rf ' . escapeshellarg($dir));
mkdir($dir, 0700, true);
define('KZ_DATA_DIR', $dir);
define('KZ_PASS', 'x');
require $root . '/public/kzesei.php';

$n = 0; $bad = array();
function ok(string $what, $got, $want): void
{
    global $n, $bad; $n++;
    $g = $got === $want;
    echo ($g ? '  OK  ' : '  NG  ') . $what . ': ' . json_encode($got, JSON_UNESCAPED_UNICODE) . ($g ? '' : '（答え ' . json_encode($want, JSON_UNESCAPED_UNICODE) . '）') . "\n";
    if (!$g) $bad[] = $what;
}
function near(string $what, $got, float $want, float $eps = 1e-6): void { ok($what, $got !== null && abs((float)$got - $want) < $eps, true); if ($got === null || abs((float)$got - $want) >= $eps) echo "        値 " . var_export($got, true) . "・答え $want\n"; }
function throws(string $what, callable $f): void { try { $f(); ok($what . '（止める）', false, true); } catch (InvalidArgumentException $e) { ok($what . '（止める：' . mb_substr($e->getMessage(), 0, 30) . '…）', true, true); } }

echo "■ 係数表（NIST/SEMATECH e-Handbook 6.3.2.1 の表と同じ値）\n";
ok('n=2 の A2・D3・D4', KZ_XR_FACTORS[2], array('A2' => 1.880, 'D3' => 0.0, 'D4' => 3.267));
ok('n=5 の A2・D3・D4', KZ_XR_FACTORS[5], array('A2' => 0.577, 'D3' => 0.0, 'D4' => 2.115));
ok('n=7 の A2・D3・D4', KZ_XR_FACTORS[7], array('A2' => 0.419, 'D3' => 0.076, 'D4' => 1.924));
ok('n=10 の A2・D3・D4', KZ_XR_FACTORS[10], array('A2' => 0.308, 'D3' => 0.223, 'D4' => 1.777));
ok('係数表は n=2〜10 の 9 行', array_keys(KZ_XR_FACTORS), range(2, 10));
// JIS Z 9020-2 原案 附属書 A.1.1 の計算例（n=5・X̿=14.073 17・R̄=0.017 72 → UCL 14.083 4・LCL 14.062 9）と同じ係数になるか
near('JIS 原案の例：X̿ + A2・R̄ = 14.0834', round(14.07317 + KZ_XR_FACTORS[5]['A2'] * 0.01772, 4), 14.0834);
near('JIS 原案の例：X̿ − A2・R̄ = 14.0629', round(14.07317 - KZ_XR_FACTORS[5]['A2'] * 0.01772, 4), 14.0629);

echo "■ X̄-R 管理図（手計算）\n";
// 群 [1,3] [2,2] [4,6]：x̄ = 2, 2, 5 → X̿ = 3。R = 2, 0, 2 → R̄ = 4/3
$r = kz_xbar_r(array(array(1, 3), array(2, 2), array(4, 6)));
ok('x̄', $r['xbar'], array(2.0, 2.0, 5.0)); ok('R', $r['r'], array(2, 0, 2));
near('X̿ = 3', $r['xbb'], 3.0); near('R̄ = 1.333333', $r['rbar'], 4 / 3);
near('X̄ の UCL = 3 + 1.880 × 4/3 = 5.506667', $r['x_ucl'], 5.506667, 1e-5);
near('X̄ の LCL = 3 − 1.880 × 4/3 = 0.493333', $r['x_lcl'], 0.493333, 1e-5);
near('R の UCL = 3.267 × 4/3 = 4.356', $r['r_ucl'], 4.356, 1e-9);
ok('R の LCL は示さない（n=2）', $r['r_lcl'], null);
// n=7：[1..7] と [2..8]。x̄ = 4, 5 → X̿ = 4.5。R = 6, 6 → R̄ = 6
$r = kz_xbar_r(array(range(1, 7), range(2, 8)));
near('n=7 の X̄ の UCL = 4.5 + 0.419 × 6 = 7.014', $r['x_ucl'], 7.014, 1e-9);
near('n=7 の R の UCL = 1.924 × 6 = 11.544', $r['r_ucl'], 11.544, 1e-9);
near('n=7 の R の LCL = 0.076 × 6 = 0.456', $r['r_lcl'], 0.456, 1e-9);
// 初めの 2 群で限界を決める：x̄ = 2, 2 → X̿ = 2、R = 2, 0 → R̄ = 1
$r = kz_xbar_r(array(array(1, 3), array(2, 2), array(4, 6)), 2);
near('初めの2群で X̿ = 2', $r['xbb'], 2.0); near('初めの2群で UCL = 2 + 1.880 = 3.88', $r['x_ucl'], 3.88, 1e-9);
near('z（3群目）= (5 − 2) ÷ (1.880 × 1 ÷ 3) = 4.787234', $r['z'][2], 3 / (1.880 / 3), 1e-9);
throws('群の大きさがそろっていない', fn() => kz_xbar_r(array(array(1, 2), array(1, 2, 3))));
throws('群の大きさが 11', fn() => kz_xbar_r(array(range(1, 11), range(1, 11))));
throws('群の大きさが 1', fn() => kz_xbar_r(array(array(1), array(2))));

echo "■ p 管理図（手計算）\n";
// (n, 不適合品) = (100, 2) (200, 5) (100, 1) → p̄ = 8 / 400 = 0.02
$p = kz_p_chart(array(array(100, 2), array(200, 5), array(100, 1)));
near('p̄ = 0.02', $p['pbar'], 0.02); ok('p', $p['p'], array(0.02, 0.025, 0.01));
near('n=100 の UCL = 0.02 + 3√(0.02×0.98/100) = 0.062', $p['ucl'][0], 0.062, 1e-12);
near('n=200 の UCL = 0.02 + 3√(0.0196/200) = 0.049698', $p['ucl'][1], 0.02 + 3 * sqrt(0.0196 / 200), 1e-12);
near('n=200 の UCL（小数6桁）', round($p['ucl'][1], 6), 0.049698);
ok('LCL が負になる群は示さない', $p['lcl'], array(null, null, null));
$p = kz_p_chart(array(array(10000, 200), array(10000, 200)));
near('n=10000・p̄=0.02 の LCL = 0.02 − 3 × 0.0014 = 0.0158', $p['lcl'][0], 0.0158, 1e-12);
throws('不適合品が調べた数より多い', fn() => kz_p_chart(array(array(10, 11), array(10, 1))));

echo "■ 異常判定のルール（JIS Z 9020-2 原案 附属書 B）\n";
ok('ルール1：3シグマの外（上と下）', kz_rules(array(0, 0, 3.5, 0, -3.2), array(1)), array(2 => array(1), 4 => array(1)));
ok('ルール1：下側管理限界を示さない点は下を見ない', kz_rules(array(0, 0, 3.5, 0, -3.2), array(1), array(4 => true)), array(2 => array(1)));
ok('ルール1：ちょうど3は外ではない', kz_rules(array(3.0, -3.0), array(1)), array());
ok('ルール2：9点が片側', kz_rules(array_fill(0, 9, 0.5), array(2)), array(8 => array(2)));
ok('ルール2：8点では当たらない', kz_rules(array_fill(0, 8, 0.5), array(2)), array());
ok('ルール2：中心線上の点で切れる', kz_rules(array(0.5, 0.5, 0.5, 0.5, 0, 0.5, 0.5, 0.5, 0.5), array(2)), array());
ok('ルール3：6点が増加', kz_rules(array(0, 0.1, 0.2, 0.3, 0.4, 0.5), array(3)), array(5 => array(3)));
ok('ルール3：6点が減少', kz_rules(array(1, 0.8, 0.6, 0.4, 0.2, 0), array(3)), array(5 => array(3)));
ok('ルール3：5点では当たらない', kz_rules(array(0, 0.1, 0.2, 0.3, 0.4), array(3)), array());
ok('ルール3：同じ値で切れる', kz_rules(array(0, 0.1, 0.2, 0.2, 0.4, 0.5), array(3)), array());
$alt = array(); for ($i = 0; $i < 14; $i++) $alt[] = $i % 2 ? -0.5 : 0.5;
ok('ルール4：14点が交互', kz_rules($alt, array(4)), array(13 => array(4)));
ok('ルール4：13点では当たらない', kz_rules(array_slice($alt, 0, 13), array(4)), array());
ok('ルール5：3点のうち2点が2シグマの外（同じ側）', kz_rules(array(0, 2.5, 0.3, 2.1), array(5)), array(3 => array(5)));
ok('ルール5：反対の側どうしは当たらない', kz_rules(array(0, 2.5, -2.5), array(5)), array());
ok('ルール6：5点のうち4点が1シグマの外（同じ側）', kz_rules(array(1.5, 1.2, 0.2, 1.1, 1.3), array(6)), array(4 => array(6)));
ok('ルール6：3点だけでは当たらない', kz_rules(array(1.5, 0.2, 0.2, 1.1, 1.3), array(6)), array());
ok('ルール7：15点が1シグマの内', kz_rules(array_fill(0, 15, 0.5), array(7)), array(14 => array(7)));
ok('ルール7：14点では当たらない', kz_rules(array_fill(0, 14, 0.5), array(7)), array());
$b8 = array(); for ($i = 0; $i < 8; $i++) $b8[] = $i % 2 ? -1.5 : 1.5;
ok('ルール8：8点が1シグマの外（両側）', kz_rules($b8, array(8)), array(7 => array(8)));
ok('ルール8：1点が内にあれば当たらない', kz_rules(array(1.5, -1.5, 1.5, 0.5, 1.5, -1.5, 1.5, -1.5), array(8)), array());
ok('選んでいないルールは見ない', kz_rules(array(0, 0, 3.5), array(2, 3)), array());

echo "■ FMEA の RPN\n";
ok('RPN = 8 × 5 × 4 = 160', kz_rpn(8, 5, 4), 160);
ok('RPN = 10 × 10 × 10 = 1000', kz_rpn(10, 10, 10), 1000);
ok('RPN = 1 × 1 × 1 = 1', kz_rpn(1, 1, 1), 1);
ok('文字の "7" × 3 × 2 = 42', kz_rpn('7', 3, 2), 42);
ok('0 は付けられない', kz_rpn(0, 5, 4), null);
ok('11 は付けられない', kz_rpn(11, 5, 4), null);
ok('空は計算しない', kz_rpn(null, 5, 4), null);
ok('小数は付けられない', kz_rpn(7.5, 5, 4), null);

echo "■ 管理図の CSV\n";
$rows = kz_chart_csv("\xEF\xBB\xBFラベル,値1,値2\n4/1 8時,25.31,25.28\n,25.30,25.33\n\n４/２,２５．３０,25.29", 'xbar_r');
ok('見出しを飛ばして3群', count($rows), 3);
ok('ラベルと値', $rows[0], array('label' => '4/1 8時', 'vals' => array(25.31, 25.28)));
ok('全角の数も読む', $rows[2]['vals'], array(25.30, 25.29));
$rows = kz_chart_csv("日,数,不適合\n2026-04-01,480,6\n2026/04/02\t500\t4", 'p');
ok("p：日にちの数がラベル", kz_chart_csv("1,480,6", "p"), array(array("label" => "1", "n" => 480, "d" => 6)));
ok('p：日付のラベル・タブ区切り', $rows, array(array('label' => '2026-04-01', 'n' => 480, 'd' => 6), array('label' => '2026/04/02', 'n' => 500, 'd' => 4)));
throws('p：数が1つしかない', fn() => kz_chart_csv("4/1,480", 'p'));

echo "■ 台帳（データベース）\n";
kz_db();
$id = kz_exec('INSERT INTO ncr (no, kind, title, description, created_at, updated_at) VALUES (?,?,?,?,?,?)', array(kz_next_no('ncr', 'NC'), 'claim', '試験', '現象', kz_now(), kz_now()));
ok('最初の番号', kz_ncr($id)['no'], 'NC-' . date('Y') . '-001');
ok('次の番号', kz_next_no('ncr', 'NC'), 'NC-' . date('Y') . '-002');
$a = kz_exec('INSERT INTO whys (ncr_id, parent_id, level, text, is_root) VALUES (?,?,?,?,?)', array($id, null, 1, 'A', 0));
$b = kz_exec('INSERT INTO whys (ncr_id, parent_id, level, text, is_root) VALUES (?,?,?,?,?)', array($id, $a, 2, 'B', 1));
$c = kz_exec('INSERT INTO whys (ncr_id, parent_id, level, text, is_root) VALUES (?,?,?,?,?)', array($id, $a, 2, 'C', 0));
kz_exec('INSERT INTO whys (ncr_id, parent_id, level, text, is_root) VALUES (?,?,?,?,?)', array($id, $c, 3, 'D', 1));
ok('根本原因までの道筋（枝分かれ2本）', array_map(fn($ch) => implode('→', array_column($ch, 'text')), kz_root_chains(kz_whys($id))), array('A→B', 'A→C→D'));
kz_exec('DELETE FROM whys WHERE id = ?', array($c));
ok('親のなぜを消すと下も消える', array_column(kz_whys($id), 'text'), array('A', 'B'));
kz_exec('INSERT INTO actions (ncr_id, what, due, done_on) VALUES (?,?,?,?)', array($id, '過ぎた', date('Y-m-d', strtotime('-1 day')), ''));
kz_exec('INSERT INTO actions (ncr_id, what, due, done_on) VALUES (?,?,?,?)', array($id, '済んだ', date('Y-m-d', strtotime('-1 day')), kz_today()));
kz_exec('INSERT INTO actions (ncr_id, what, due, done_on) VALUES (?,?,?,?)', array($id, '近い', date('Y-m-d', strtotime('+3 day')), ''));
kz_exec('INSERT INTO actions (ncr_id, what, due, done_on) VALUES (?,?,?,?)', array($id, '遠い', date('Y-m-d', strtotime('+60 day')), ''));
ok('期限が過ぎた是正処置（済んだものは出さない）', array_column(kz_due_actions(true), 'what'), array('過ぎた'));
ok('期限が近い・過ぎた是正処置（14日以内）', array_column(kz_due_actions(), 'what'), array('過ぎた', '近い'));
$fm = kz_exec('INSERT INTO fmea (title, created_at, updated_at) VALUES (?,?,?)', array('試験', kz_now(), kz_now()));
$in = kz_fmea_csv_in("工程・機能,故障モード,故障の影響,S,故障の原因,O,検出の管理,D,RPN\n成形,ヒケ,外観,5,保圧,6,目視,5,150\n成形,バリ,けが,９,摩耗,2,目視,3,");
ok('FMEA の CSV（列の名前で読む・全角の数）', array(count($in), $in[1]['s'], $in[0]['detect']), array(2, 9, '目視'));
kz_fmea_save_rows($fm, $in);
ok('高い行（RPN≥100 または S≥9）', array_map(fn($r) => $r['mode'] . ':' . $r['rpn'], kz_fmea_high()), array('ヒケ:150', 'バリ:54'));
throws('FMEA の CSV：S が 11', fn() => kz_fmea_csv_in("故障モード,S\nヒケ,11"));
throws('FMEA の CSV：見出しが無い', fn() => kz_fmea_csv_in("ヒケ,5"));
$cid = kz_exec('INSERT INTO charts (title, kind, base_n, rules, created_at, updated_at) VALUES (?,?,?,?,?,?)', array('試験', 'xbar_r', 0, '1', kz_now(), kz_now()));
foreach (array('1,3', '2,2', '4,6') as $i => $v) kz_exec('INSERT INTO chart_rows (chart_id, seq, label, vals) VALUES (?,?,?,?)', array($cid, $i + 1, '', $v));
$cc = kz_chart_calc(kz_one('SELECT * FROM charts WHERE id = ?', array($cid)));
near('台帳の管理図：X̄ の UCL', $cc['limits']['x_ucl'], 5.506667, 1e-5);
ok('台帳の管理図：印なし（3群とも限界の内）', $cc['signals'], array());

echo "■ 使っている台帳に足りない列を足す（新しい版に入れ替えたとき）\n";
$old = new PDO('sqlite::memory:', null, null, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC));
$old->exec('PRAGMA foreign_keys=ON');
$old->exec("CREATE TABLE ncr (id INTEGER PRIMARY KEY AUTOINCREMENT, no TEXT NOT NULL, kind TEXT NOT NULL, title TEXT NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)");
$old->exec("INSERT INTO ncr (no, kind, title, created_at, updated_at) VALUES ('NC-2026-001', 'claim', '前の版の記録', '2026-01-01', '2026-01-01')");
$old->exec("CREATE TABLE whys (id INTEGER PRIMARY KEY AUTOINCREMENT, level INTEGER NOT NULL, text TEXT NOT NULL)");
// 今の版の CREATE 文（public/kzesei.php の kz_db の中のもの）をそのまま流す
preg_match_all("/kz_table\(\\\$db, '(CREATE TABLE IF NOT EXISTS (?:ncr|whys) .*?\))'\);/s", file_get_contents($root . '/public/kzesei.php'), $mm);
foreach ($mm[1] as $sql) kz_table($old, stripslashes($sql));
$cols = fn(string $t) => array_column($old->query("PRAGMA table_info($t)")->fetchAll(), 'name');
ok('CREATE 文を2つ（ncr・whys）読めた', count($mm[1]), 2);
ok('ncr に status・d8_note・approved_by が足された', count(array_intersect(array('status', 'd8_note', 'approved_by', 'verify_ok'), $cols('ncr'))), 4);
ok('前の版の記録は残り、status は既定の open', $old->query("SELECT title, status FROM ncr")->fetch(), array('title' => '前の版の記録', 'status' => 'open'));
ok('whys に参照の列 ncr_id・parent_id と is_root が足された', count(array_intersect(array('ncr_id', 'parent_id', 'is_root', 'sort'), $cols('whys'))), 4);
kz_table($old, stripslashes($mm[1][0]));
ok('2回流しても列は増えない', count($cols('ncr')), count(array_unique($cols('ncr'))));

echo "\n" . ($bad ? 'NG ' . count($bad) . ' / ' . $n . "\n  " . implode("\n  ", $bad) : 'すべて OK（' . $n . ' 件）') . "\n";
exit($bad ? 1 : 0);
