<?php
/**
 * Kurage 是正処置・なぜなぜ分析台帳 — 計算の部品（画面とデータベースに依存しない）。
 *
 * - 管理図（X̄-R 管理図・p 管理図）の中心線と管理限界、異常判定のルール
 * - FMEA の RPN（S×O×D）
 *
 * 係数と式の出どころは data/NOTICE.md。ここに無い数字（係数・ルール）は使わない。
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);

/**
 * X̄-R 管理図の係数（群の大きさ n = 2〜10）。
 * NIST/SEMATECH e-Handbook of Statistical Methods 6.3.2.1 の表（A2・D3・D4）。
 * JIS Z 9020-2 の原案の表 2 とも突き合わせた（n=5 の D4 は原案では 2.114、NIST では 2.115。ここは NIST の値）。
 * D3 = 0 は「R 管理図の下側管理限界は示さない」（JIS Z 9020-2 原案の表 2 では “－”）。
 */
const KZ_XR_FACTORS = array(
    2 => array('A2' => 1.880, 'D3' => 0.0, 'D4' => 3.267),
    3 => array('A2' => 1.023, 'D3' => 0.0, 'D4' => 2.575),
    4 => array('A2' => 0.729, 'D3' => 0.0, 'D4' => 2.282),
    5 => array('A2' => 0.577, 'D3' => 0.0, 'D4' => 2.115),
    6 => array('A2' => 0.483, 'D3' => 0.0, 'D4' => 2.004),
    7 => array('A2' => 0.419, 'D3' => 0.076, 'D4' => 1.924),
    8 => array('A2' => 0.373, 'D3' => 0.136, 'D4' => 1.864),
    9 => array('A2' => 0.337, 'D3' => 0.184, 'D4' => 1.816),
    10 => array('A2' => 0.308, 'D3' => 0.223, 'D4' => 1.777),
);

/**
 * 異常判定のルール（JIS Z 9020-2 原案 附属書 B 図 B.1。ウェスタン・エレクトリック社のルールとして載っている8つ）。
 * ゾーンは中心線から 1 シグマごとに C・B・A（同 8.2.6）。
 */
const KZ_RULES = array(
    1 => 'ルール1：ゾーンAを超えた点（管理限界の外）',
    2 => 'ルール2：連続する9点が中心線の片側',
    3 => 'ルール3：連続する6点が増加又は減少',
    4 => 'ルール4：連続する14点が交互に上下',
    5 => 'ルール5：連続する3点のうち2点が片側のゾーンA（2シグマの外）',
    6 => 'ルール6：連続する5点のうち4点が片側のゾーンB又はその外（1シグマの外）',
    7 => 'ルール7：連続する15点がゾーンC（1シグマの内）',
    8 => 'ルール8：連続する8点がゾーンCに無い（1シグマの外）',
);

/** 数の並びの平均。 */
function kz_mean(array $a): float { return $a ? array_sum($a) / count($a) : 0.0; }

/**
 * X̄-R 管理図を計算する。
 * $groups: 群ごとの測定値の配列（どの群も同じ大きさ 2〜10）。$base: 管理限界を決めるのに使う群の数（0 なら全部）。
 * 戻り値: n・群ごとの x̄ と R・X̿・R̄・各限界・X̄ の z（ゾーンの判定に使う）。
 */
function kz_xbar_r(array $groups, int $base = 0): array
{
    if (count($groups) < 2) throw new InvalidArgumentException('群が2つ以上要ります。');
    $n = count($groups[0]);
    foreach ($groups as $i => $g) if (count($g) !== $n) throw new InvalidArgumentException('群の大きさがそろっていません（' . ($i + 1) . '番目の群は ' . count($g) . ' 個、最初の群は ' . $n . ' 個）。X̄-R 管理図は群の大きさをそろえます。');
    if (!isset(KZ_XR_FACTORS[$n])) throw new InvalidArgumentException('群の大きさは 2〜10 にしてください（いまは ' . $n . '）。係数表はこの範囲だけ持っています。');
    $f = KZ_XR_FACTORS[$n];
    $xb = array_map(fn($g) => kz_mean($g), $groups);
    $r = array_map(fn($g) => max($g) - min($g), $groups);
    $k = $base > 0 ? min($base, count($groups)) : count($groups);
    $xbb = kz_mean(array_slice($xb, 0, $k)); $rb = kz_mean(array_slice($r, 0, $k));
    $sig = $f['A2'] * $rb / 3;   // X̄ の 1 シグマ（A2・R̄ が 3 シグマ）
    $z = array_map(fn($v) => $sig > 0 ? ($v - $xbb) / $sig : 0.0, $xb);
    return array('n' => $n, 'base' => $k, 'f' => $f, 'xbar' => $xb, 'r' => $r, 'xbb' => $xbb, 'rbar' => $rb,
        'x_ucl' => $xbb + $f['A2'] * $rb, 'x_lcl' => $xbb - $f['A2'] * $rb, 'r_ucl' => $f['D4'] * $rb, 'r_lcl' => $f['D3'] > 0 ? $f['D3'] * $rb : null, 'sigma' => $sig, 'z' => $z);
}

/**
 * p 管理図を計算する。$rows: array(array(n, 不適合品の数), …)。群の大きさが違えば群ごとに限界を出す（JIS Z 9020-2 原案 10.3.2）。
 * p̄ = 不適合品の数の合計 ÷ 調べた数の合計（NIST 6.3.3.2）。下側管理限界が負になる群は示さない（null）。
 */
function kz_p_chart(array $rows, int $base = 0): array
{
    if (count($rows) < 2) throw new InvalidArgumentException('群が2つ以上要ります。');
    foreach ($rows as $i => $x) {
        if ($x[0] <= 0) throw new InvalidArgumentException(($i + 1) . '番目の群の調べた数が 0 以下です。');
        if ($x[1] < 0 || $x[1] > $x[0]) throw new InvalidArgumentException(($i + 1) . '番目の群の不適合品の数が、0〜調べた数の範囲にありません。');
    }
    $k = $base > 0 ? min($base, count($rows)) : count($rows);
    $b = array_slice($rows, 0, $k);
    $pb = array_sum(array_column($b, 1)) / array_sum(array_column($b, 0));
    $p = array(); $ucl = array(); $lcl = array(); $z = array();
    foreach ($rows as $x) {
        $pi = $x[1] / $x[0]; $s = sqrt($pb * (1 - $pb) / $x[0]);
        $p[] = $pi; $ucl[] = $pb + 3 * $s; $l = $pb - 3 * $s; $lcl[] = $l > 0 ? $l : null;
        $z[] = $s > 0 ? ($pi - $pb) / $s : 0.0;
    }
    return array('base' => $k, 'pbar' => $pb, 'p' => $p, 'ucl' => $ucl, 'lcl' => $lcl, 'z' => $z);
}

/**
 * 異常判定のルールを z（中心線からのずれをシグマで割った値）の並びに当てる。
 * 戻り値: 点の番号（0 から）=> 当てはまったルールの番号の配列。並びを作り終えた点（最後の点）に印を付ける。
 * $lower_ok: 下側管理限界が無い点（null）では、下へのルール1を見ない。
 */
function kz_rules(array $z, array $on = array(1, 2, 3), array $lcl_missing = array()): array
{
    $hit = array(); $n = count($z);
    $mark = function (int $i, int $rule) use (&$hit): void { if (!in_array($rule, $hit[$i] ?? array(), true)) $hit[$i][] = $rule; };
    $side = fn(float $v) => $v > 0 ? 1 : ($v < 0 ? -1 : 0);
    for ($i = 0; $i < $n; $i++) {
        if (in_array(1, $on, true) && ($z[$i] > 3 || ($z[$i] < -3 && empty($lcl_missing[$i])))) $mark($i, 1);
        if (in_array(2, $on, true) && $i >= 8) {
            $s = $side($z[$i]); $ok = $s !== 0;
            for ($j = $i - 8; $ok && $j <= $i; $j++) if ($side($z[$j]) !== $s) $ok = false;
            if ($ok) $mark($i, 2);
        }
        if (in_array(3, $on, true) && $i >= 5) {
            $up = true; $dn = true;
            for ($j = $i - 4; $j <= $i; $j++) { if (!($z[$j] > $z[$j - 1])) $up = false; if (!($z[$j] < $z[$j - 1])) $dn = false; }
            if ($up || $dn) $mark($i, 3);
        }
        if (in_array(4, $on, true) && $i >= 13) {
            $ok = true;
            for ($j = $i - 12; $ok && $j <= $i; $j++) {
                $a = $z[$j] - $z[$j - 1]; $b = $j - 1 > $i - 13 ? $z[$j - 1] - $z[$j - 2] : null;
                if ($a == 0 || ($b !== null && $side($a) === $side($b))) $ok = false;
            }
            if ($ok) $mark($i, 4);
        }
        foreach (array(5 => array(3, 2, 2.0), 6 => array(5, 4, 1.0)) as $rule => [$w, $need, $lim]) {
            if (!in_array($rule, $on, true) || $i < $w - 1) continue;
            $s = $side($z[$i]); if ($s === 0 || abs($z[$i]) <= $lim) continue;   // 並びを作り終えた点自身が外にある
            $c = 0; for ($j = $i - $w + 1; $j <= $i; $j++) if ($side($z[$j]) === $s && abs($z[$j]) > $lim) $c++;
            if ($c >= $need) $mark($i, $rule);
        }
        if (in_array(7, $on, true) && $i >= 14) {
            $ok = true; for ($j = $i - 14; $ok && $j <= $i; $j++) if (abs($z[$j]) >= 1) $ok = false;
            if ($ok) $mark($i, 7);
        }
        if (in_array(8, $on, true) && $i >= 7) {
            $ok = true; for ($j = $i - 7; $ok && $j <= $i; $j++) if (abs($z[$j]) <= 1) $ok = false;
            if ($ok) $mark($i, 8);
        }
    }
    ksort($hit);
    return $hit;
}

/** FMEA の RPN（危険優先数）= S × O × D。どれかが 1〜10 の整数でなければ null。 */
function kz_rpn($s, $o, $d): ?int
{
    foreach (array($s, $o, $d) as $v) if (!is_numeric($v) || (int)$v != $v || (int)$v < 1 || (int)$v > 10) return null;
    return (int)$s * (int)$o * (int)$d;
}

/**
 * 管理図の CSV を読む。
 * X̄-R: 1行が1つの群。「ラベル, 値1, 値2, …」（ラベルは日付やロット。数でない最初の欄をラベルとみる）。
 * p   : 1行が1つの群。「ラベル, 調べた数, 不適合品の数」。
 * 見出しの行（数が1つも無い行）は飛ばす。
 */
function kz_chart_csv(string $text, string $kind): array
{
    $text = preg_replace('/^\xEF\xBB\xBF/', '', $text); $out = array(); $line = 0;
    $fh = fopen('php://temp', 'r+'); fwrite($fh, str_replace("\t", ',', trim($text))); rewind($fh);
    while (($c = fgetcsv($fh, 0, ',', '"', '')) !== false) {
        $line++;
        $c = array_map(fn($x) => trim(mb_convert_kana((string)$x, 'as', 'UTF-8')), $c);
        if (implode('', $c) === '') continue;
        $label = ''; $nums = array();
        foreach ($c as $i => $v) {
            if ($v === '') continue;
            $v2 = str_replace(',', '', $v);
            if (is_numeric($v2) && !($i === 0 && preg_match('/^\d{4}[-\/]/', $v))) $nums[] = (float)$v2;
            elseif ($i === 0) $label = $v;
        }
        if (!$nums) continue;
        if ($kind === 'p') {
            // 欄が3つ以上なら、1つ目は数でもラベル（日にちの「1」など）
            $cells = array_values(array_filter($c, fn($v) => $v !== ''));
            if ($label === '' && count($cells) >= 3 && count($nums) >= 3) { $label = $cells[0]; array_shift($nums); }
            if (count($nums) < 2) throw new InvalidArgumentException($line . '行目：「ラベル, 調べた数, 不適合品の数」の形で入れてください。');
            if ((int)$nums[0] != $nums[0] || (int)$nums[1] != $nums[1]) throw new InvalidArgumentException($line . '行目：調べた数と不適合品の数は整数で入れてください。');
            $out[] = array('label' => $label, 'n' => (int)$nums[0], 'd' => (int)$nums[1]);
        } else $out[] = array('label' => $label, 'vals' => $nums);
    }
    fclose($fh);
    return $out;
}
