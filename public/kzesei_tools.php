<?php
/**
 * Kurage 是正処置・なぜなぜ分析台帳 — 特性要因図・FMEA・管理図・4M変更の画面（kzesei.php から読み込む）。
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);
if (!function_exists('kz_def')) { http_response_code(404); exit; }

/* ================= 特性要因図（魚の骨） ================= */
function kz_fish(int $id): ?array { return kz_one('SELECT f.*, n.no nno, n.title ntitle FROM fish f LEFT JOIN ncr n ON n.id = f.ncr_id WHERE f.id = ?', array($id)); }
function kz_fish_items(int $id): array { $o = array_fill_keys(array_keys(kz_cats()), array()); foreach (kz_all('SELECT * FROM fish_items WHERE fish_id = ? ORDER BY sort, id', array($id)) as $r) $o[$r['cat']][] = $r; return $o; }
/** 1行1つ。行の頭に空白か「-」「・」があれば、前の行の小骨（子の要因）。 */
function kz_fish_parse(string $text): array
{
    $out = array();
    foreach (preg_split('/\R/u', $text) as $line) {
        if (trim($line) === '') continue;
        $sub = (bool)preg_match('/^(\s|　|-|・|－)/u', $line) && $out;
        $t = mb_substr(trim(preg_replace('/^[\s　\-・－]+/u', '', $line)), 0, 120);
        if ($t !== '') $out[] = array('text' => $t, 'sub' => $sub ? 1 : 0);
    }
    return array_slice($out, 0, 40);
}
function kz_fish_text(array $items): string { return implode("\n", array_map(fn($r) => ((int)$r['sub'] ? '  ' : '') . $r['text'], $items)); }

/** 文字数で折り返す（SVG の text は自動で折り返さないため）。 */
function kz_wrap(string $s, int $w): array { $o = array(); while (mb_strlen($s) > $w) { $o[] = mb_substr($s, 0, $w); $s = mb_substr($s, $w); } $o[] = $s; return $o; }

/** 特性要因図を SVG で描く。上に人・機械・材料、下に方法・測定・環境。右の箱が特性（結果）。 */
function kz_fish_svg(string $effect, array $items): string
{
    $cats = kz_cats(); $top = array('man', 'machine', 'material'); $bot = array('method', 'measure', 'env');
    $lines = function (array $its): int { $n = 0; foreach ($its as $r) $n += count(kz_wrap($r['text'], (int)$r['sub'] ? 15 : 16)); return $n; };
    $maxTop = max(1, ...array_map(fn($c) => $lines($items[$c] ?? array()), $top)); $maxBot = max(1, ...array_map(fn($c) => $lines($items[$c] ?? array()), $bot));
    $lh = 17; $W = 1100; $hTop = max(150, 60 + $maxTop * $lh); $hBot = max(150, 60 + $maxBot * $lh); $H = $hTop + $hBot + 40; $sy = $hTop + 20;
    $sx0 = 30; $sx1 = 860; $f = 'font-family="Hiragino Sans,Noto Sans JP,Meiryo,sans-serif"';
    $o = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $W . ' ' . $H . '" width="' . $W . '" height="' . $H . '" role="img" aria-label="特性要因図：' . h($effect) . '" ' . $f . '>';
    $o .= '<rect x="0" y="0" width="' . $W . '" height="' . $H . '" fill="#fff"/>';
    $o .= '<line x1="' . $sx0 . '" y1="' . $sy . '" x2="' . $sx1 . '" y2="' . $sy . '" stroke="#0b524c" stroke-width="5"/><polygon points="' . $sx1 . ',' . ($sy - 12) . ' ' . ($sx1 + 22) . ',' . $sy . ' ' . $sx1 . ',' . ($sy + 12) . '" fill="#0b524c"/>';
    $bx = $sx1 + 26; $el = kz_wrap($effect, 11); $bh = max(70, 24 + count($el) * 20);
    $o .= '<rect x="' . $bx . '" y="' . ($sy - $bh / 2) . '" width="' . ($W - $bx - 10) . '" height="' . $bh . '" rx="10" fill="#fdeaea" stroke="#a11d1d" stroke-width="2"/>';
    foreach ($el as $i => $t) $o .= '<text x="' . ($bx + 10) . '" y="' . ($sy - $bh / 2 + 28 + $i * 20) . '" font-size="16" font-weight="700" fill="#5f1010">' . h($t) . '</text>';
    $slot = ($sx1 - $sx0 - 40) / 3;
    foreach (array($top, $bot) as $side => $cs) {
        foreach ($cs as $k => $c) {
            $xEnd = $sx0 + 40 + $slot * ($k + 1) - 20;  // 大骨が背骨に当たる点
            $len = $side === 0 ? $hTop - 40 : $hBot - 40; $dx = $len * 0.45;
            $yS = $side === 0 ? $sy - $len : $sy + $len; $xS = $xEnd - $dx;
            $o .= '<line x1="' . $xS . '" y1="' . $yS . '" x2="' . $xEnd . '" y2="' . $sy . '" stroke="#0f766e" stroke-width="3"/>';
            $ly = $side === 0 ? $yS - 8 : $yS + 22;
            $o .= '<rect x="' . ($xS - 34) . '" y="' . ($ly - 17) . '" width="68" height="24" rx="12" fill="#0f766e"/><text x="' . $xS . '" y="' . $ly . '" font-size="15" font-weight="800" fill="#fff" text-anchor="middle">' . h($cats[$c]) . '</text>';
            $its = $items[$c] ?? array(); $n = 0;
            foreach ($its as $r) foreach (kz_wrap($r['text'], (int)$r['sub'] ? 15 : 16) as $j => $t) {
                // 上も下も、背骨から遠い側→近い側ではなく「読む順（上から下）」に並べる。折り返しの2行目は必ず1行目の下。
                $n++; $frac = $n / ($lines($its) + 1);
                $yy = $side === 0 ? $yS + ($sy - $yS) * $frac : $sy + ($yS - $sy) * $frac;
                $xx = $xS + ($xEnd - $xS) * (($yy - $yS) / ($sy - $yS));
                $sub = (int)$r['sub']; $fs = $sub ? 11.5 : 12.5;
                $o .= '<line x1="' . ($xx - 5) . '" y1="' . ($yy + 3) . '" x2="' . ($xx - 5 - ($sub ? 186 : 204)) . '" y2="' . ($yy + 3) . '" stroke="' . ($sub ? '#9bb5b0' : '#5d6866') . '" stroke-width="1"/>';
                $o .= '<text x="' . ($xx - 8) . '" y="' . $yy . '" font-size="' . $fs . '" fill="#16201f" text-anchor="end">' . ($j === 0 && $sub ? '・' : '') . h($t) . '</text>';
            }
        }
    }
    return $o . '</svg>';
}

function kz_page_fish_list(): void
{
    $rows = kz_all('SELECT f.*, n.no nno, n.title ntitle, (SELECT COUNT(*) FROM fish_items i WHERE i.fish_id = f.id) cnt FROM fish f LEFT JOIN ncr n ON n.id = f.ncr_id ORDER BY f.updated_at DESC');
    kz_head('特性要因図｜Kurage 是正処置・なぜなぜ分析台帳'); kz_top('fish');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">特性要因図</h1><span style="flex:1"></span><a class="btn sm" href="' . h(kz_u('fish_edit')) . '">＋ 新しく作る</a></div>'
       . '<p class="mut" style="margin-top:6px">特性（結果）に効く要因を、人・機械・材料・方法（4M）と測定・環境の6つの大骨に分けて書き出します。不適合の画面から作ると、なぜなぜ分析で分類を付けたなぜを取り込めます。</p>'
       . '<div class="scroll-x"><table><tr><th>特性（結果）</th><th>不適合</th><th>要因の数</th><th>最後に直した日時</th></tr>';
    foreach ($rows as $r) echo '<tr><td><a href="' . h(kz_u('fish_view', array('id' => $r['id']))) . '">' . h($r['title']) . '</a></td><td>' . ($r['nno'] ? '<a href="' . h(kz_u('ncr', array('id' => $r['ncr_id']))) . '">' . h($r['nno']) . '</a>' : '') . '</td><td class="n">' . (int)$r['cnt'] . '</td><td>' . h($r['updated_at']) . '</td></tr>';
    if (!$rows) echo '<tr><td colspan="4" class="mut">まだありません。</td></tr>';
    echo '</table></div></div>';
    kz_foot();
}

function kz_page_fish_edit(int $id): void
{
    $f = $id ? kz_fish($id) : null; if ($id && !$f) { kz_404(); return; }
    $nid = $f ? (int)$f['ncr_id'] : (int)($_GET['ncr'] ?? 0); $n = $nid ? kz_ncr($nid) : null;
    $err = ''; $msg = '';
    $items = $f ? kz_fish_items($id) : array_fill_keys(array_keys(kz_cats()), array());
    $title = $f['title'] ?? ($n ? $n['title'] : ''); $note = $f['note'] ?? '';
    $texts = array(); foreach (kz_cats() as $c => $l) $texts[$c] = kz_fish_text($items[$c]);
    if (kz_post()) {
        $title = kz_post_s('title', 200); $note = kz_post_s('note', 2000);
        foreach (kz_cats() as $c => $l) $texts[$c] = (string)($_POST['c_' . $c] ?? '');
        if (!kz_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $f) { kz_exec('DELETE FROM fish WHERE id = ?', array($id)); kz_go(kz_u('fish')); return; }
        elseif (!empty($_POST['import']) && $n) {
            // なぜなぜ分析で分類を付けたなぜを、その分類の大骨へ（同じ文が無いときだけ）
            $c = 0;
            foreach (kz_whys((int)$n['id']) as $w) {
                if (!$w['cat'] || $w['text'] === '') continue;
                if (in_array($w['text'], array_column(kz_fish_parse($texts[$w['cat']]), 'text'), true)) continue;
                $texts[$w['cat']] = rtrim($texts[$w['cat']]) . ($texts[$w['cat']] !== '' ? "\n" : '') . ((int)$w['level'] > 2 ? '  ' : '') . $w['text']; $c++;
            }
            $msg = $c ? 'なぜなぜ分析から ' . $c . ' 個を入れました（まだ保存していません）。' : '取り込めるなぜ（分類を付けたもの）がありませんでした。';
        } elseif ($title === '') $err = '特性（結果）を入れてください。';
        else {
            $db = kz_db(); $db->beginTransaction();
            if ($f) kz_exec('UPDATE fish SET title = ?, note = ?, updated_at = ? WHERE id = ?', array($title, $note, kz_now(), $id));
            else $id = kz_exec('INSERT INTO fish (ncr_id, title, note, created_at, updated_at) VALUES (?,?,?,?,?)', array($n ? (int)$n['id'] : null, $title, $note, kz_now(), kz_now()));
            kz_exec('DELETE FROM fish_items WHERE fish_id = ?', array($id));
            foreach (kz_cats() as $c => $l) foreach (kz_fish_parse($texts[$c]) as $i => $r) kz_exec('INSERT INTO fish_items (fish_id, cat, text, sub, sort) VALUES (?,?,?,?,?)', array($id, $c, $r['text'], $r['sub'], $i * 10));
            $db->commit(); kz_flash('保存しました。'); kz_go(kz_u('fish_view', array('id' => $id))); return;
        }
    }
    kz_head('特性要因図を' . ($id ? '直す' : '作る') . '｜Kurage 是正処置・なぜなぜ分析台帳'); kz_top('fish');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h($id ? kz_u('fish_view', array('id' => $id)) : kz_u('fish')) . '">← 戻る</a></p>' . kz_msgs($msg, $err);
    echo '<form method="post" class="card">' . kz_csrf() . '<h1>特性要因図を' . ($id ? '直す' : '作る') . '</h1>' . ($n ? '<p class="mut">不適合：<a href="' . h(kz_u('ncr', array('id' => $n['id']))) . '">' . h($n['no'] . ' ' . $n['title']) . '</a></p>' : '')
       . kz_in_text('特性（結果）', 'title', $title, 'text', '例：カバー部品のショートショット')
       . '<p class="mut">1行に1つの要因を書きます。行の頭に空白（または「-」）を入れると、前の行の小骨になります。</p><div class="grid3">';
    foreach (kz_cats() as $c => $l) echo '<div><label class="f" for="c_' . $c . '">' . h($l) . '</label><textarea id="c_' . $c . '" name="c_' . $c . '" rows="6">' . h($texts[$c]) . '</textarea></div>';
    echo '</div>' . kz_in_area('メモ（任意）', 'note', $note, '', 2) . '<p class="bar" style="margin-top:12px"><button class="btn">保存して図を見る</button>' . ($n ? '<button class="btn ghost sm" name="import" value="1">なぜなぜ分析から取り込む</button>' : '') . '</p></form>';
    if ($id) echo '<form method="post" onsubmit="return confirm(\'この特性要因図を消します。よろしいですか？\')">' . kz_csrf() . '<input type="hidden" name="delete" value="1"><button class="btn gray sm">この特性要因図を消す</button></form>';
    kz_foot();
}

function kz_page_fish_view(int $id): void
{
    $f = kz_fish($id); if (!$f) { kz_404(); return; }
    $items = kz_fish_items($id); $fl = kz_flash();
    kz_head('特性要因図_' . $f['title']); kz_top('fish');
    echo '<p class="mut noprint" style="margin:4px 0"><a href="' . h(kz_u('fish')) . '">← 特性要因図の一覧</a></p>' . kz_msgs($fl, '');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">特性要因図：' . h($f['title']) . '</h1><span style="flex:1"></span><a class="btn gray sm noprint" href="' . h(kz_u('fish_edit', array('id' => $id))) . '">直す</a><button class="btn sm noprint" onclick="print()">印刷する</button></div>'
       . '<p class="mut">' . h(KZ_ORG_NAME) . ($f['nno'] ? '　不適合 ' . h($f['nno']) . ' ' . h($f['ntitle']) : '') . '　' . h(substr((string)$f['updated_at'], 0, 10)) . '</p>'
       . '<div class="svgbox">' . kz_fish_svg((string)$f['title'], $items) . '</div>' . ($f['note'] ? '<p style="margin-top:8px;white-space:pre-wrap">' . h($f['note']) . '</p>' : '') . '</div>';
    kz_foot();
}

/* ================= FMEA（工程 FMEA） ================= */
function kz_fmea_cols(): array
{
    return array('step' => '工程・機能', 'mode' => '故障モード', 'effect' => '故障の影響', 's' => 'S', 'cause' => '故障の原因', 'o' => 'O', 'prevent' => '予防の管理', 'detect' => '検出の管理', 'd' => 'D',
        'action' => '処置', 'owner' => '担当', 'due' => '期限', 'done_on' => '済んだ日', 's2' => '処置後S', 'o2' => '処置後O', 'd2' => '処置後D');
}
/** RPN か S がしきい値以上で、処置が済んでいない行。 */
function kz_fmea_high(): array
{
    $out = array();
    foreach (kz_all("SELECT r.*, f.title ftitle FROM fmea_rows r JOIN fmea f ON f.id = r.fmea_id WHERE (r.done_on IS NULL OR r.done_on = '') ORDER BY f.id, r.sort, r.id") as $r) {
        $rp = kz_rpn($r['s'], $r['o'], $r['d']); if ($rp === null) continue;
        if ($rp >= kz_rpn_high() || (int)$r['s'] >= kz_s_high()) { $r['rpn'] = $rp; $out[] = $r; }
    }
    usort($out, fn($a, $b) => $b['rpn'] <=> $a['rpn']);
    return $out;
}
function kz_fmea_csv_out($o, int $id): void
{
    fputcsv($o, array_merge(array_values(kz_fmea_cols()), array('RPN', '処置後RPN')));
    foreach (kz_all('SELECT * FROM fmea_rows WHERE fmea_id = ? ORDER BY sort, id', array($id)) as $r) {
        $line = array(); foreach (array_keys(kz_fmea_cols()) as $k) $line[] = $r[$k];
        $line[] = kz_rpn($r['s'], $r['o'], $r['d']); $line[] = kz_rpn($r['s2'], $r['o2'], $r['d2']);
        fputcsv($o, $line);
    }
}
/** FMEA の CSV を読む（見出しの行が要る。列の名前で合わせるので、並びは問わない）。 */
function kz_fmea_csv_in(string $text): array
{
    $text = preg_replace('/^\xEF\xBB\xBF/', '', $text); $fh = fopen('php://temp', 'r+'); fwrite($fh, trim($text)); rewind($fh);
    $head = null; $rows = array(); $line = 0; $names = array_flip(kz_fmea_cols());
    while (($c = fgetcsv($fh, 0, ',', '"', '')) !== false) {
        $line++; $c = array_map(fn($x) => trim((string)$x), $c);
        if (implode('', $c) === '') continue;
        if ($head === null) { $head = array_map(fn($x) => $names[$x] ?? null, $c); if (!in_array('mode', $head, true)) throw new InvalidArgumentException('1行目に見出し（「故障モード」など。CSV で出したときと同じ名前）が要ります。'); continue; }
        $r = array(); foreach ($head as $i => $k) if ($k) $r[$k] = mb_substr((string)($c[$i] ?? ''), 0, 1000);
        if (($r['mode'] ?? '') === '') continue;
        foreach (array('s', 'o', 'd', 's2', 'o2', 'd2') as $k) { $v = trim(mb_convert_kana((string)($r[$k] ?? ''), 'n', 'UTF-8')); if ($v !== '' && (!ctype_digit($v) || (int)$v < 1 || (int)$v > 10)) throw new InvalidArgumentException($line . '行目：' . kz_fmea_cols()[$k] . ' は 1〜10 の整数で入れてください（いまは「' . $v . '」）。'); $r[$k] = $v === '' ? null : (int)$v; }
        foreach (array('due', 'done_on') as $k) if (($r[$k] ?? '') !== '') { $d = kz_date((string)$r[$k]); if ($d === '') throw new InvalidArgumentException($line . '行目：' . kz_fmea_cols()[$k] . ' の日付が読めません。'); $r[$k] = $d; }
        $rows[] = $r;
    }
    fclose($fh);
    return $rows;
}
function kz_fmea_save_rows(int $id, array $rows, bool $append = false): void
{
    if (!$append) kz_exec('DELETE FROM fmea_rows WHERE fmea_id = ?', array($id));
    $base = $append ? (int)(kz_one('SELECT MAX(sort) m FROM fmea_rows WHERE fmea_id = ?', array($id))['m'] ?? 0) + 10 : 0;
    $cols = array_keys(kz_fmea_cols());
    foreach ($rows as $i => $r) { $v = array(); foreach ($cols as $k) $v[] = $r[$k] ?? null; kz_exec('INSERT INTO fmea_rows (fmea_id, ' . implode(', ', $cols) . ', sort) VALUES (?,' . implode(',', array_fill(0, count($cols), '?')) . ',?)', array_merge(array($id), $v, array($base + $i * 10))); }
}
function kz_rpn_badge(?int $rp, $s = null): string
{
    if ($rp === null) return '<span class="mut">—</span>';
    $hi = $rp >= kz_rpn_high() || ($s !== null && (int)$s >= kz_s_high());
    return '<span class="lv ' . ($hi ? 'over' : 'ok') . '">' . $rp . '</span>';
}

function kz_page_fmeas(): void
{
    $rows = kz_all('SELECT f.*, (SELECT COUNT(*) FROM fmea_rows r WHERE r.fmea_id = f.id) cnt FROM fmea f ORDER BY f.updated_at DESC');
    $high = kz_fmea_high();
    kz_head('FMEA｜Kurage 是正処置・なぜなぜ分析台帳'); kz_top('fmeas');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">FMEA（工程 FMEA）</h1><span style="flex:1"></span><a class="btn sm" href="' . h(kz_u('fmea')) . '">＋ 新しく作る</a></div>'
       . '<p class="mut" style="margin-top:6px">工程ごとに故障モード・影響・原因・管理を書き、S（影響度）・O（発生度）・D（検出度）を 1〜10 で付けると RPN（S×O×D）を出します。評価の基準表（何点をどう付けるか）は会社や顧客の基準を使ってください。RPN ' . kz_rpn_high() . ' 以上、または S ' . kz_s_high() . ' 以上で処置が済んでいない行を目立たせます（<a href="' . h(kz_u('settings')) . '">設定</a>で変えられます）。</p>'
       . '<div class="scroll-x"><table><tr><th>FMEA</th><th>工程</th><th>行の数</th><th>作った日・版</th></tr>';
    foreach ($rows as $r) echo '<tr><td><a href="' . h(kz_u('fmea', array('id' => $r['id']))) . '">' . h($r['title']) . '</a></td><td>' . h($r['process']) . '</td><td class="n">' . (int)$r['cnt'] . '</td><td>' . h($r['made_on']) . ' ' . h($r['rev']) . '</td></tr>';
    if (!$rows) echo '<tr><td colspan="4" class="mut">まだありません。</td></tr>';
    echo '</table></div></div>';
    if ($high) {
        echo '<div class="card"><h2>目立たせる行（処置が済んでいないもの）</h2><div class="scroll-x"><table><tr><th>RPN</th><th>S</th><th>FMEA</th><th>工程・故障モード</th><th>原因</th><th>処置・担当・期限</th></tr>';
        foreach ($high as $r) echo '<tr><td>' . kz_rpn_badge((int)$r['rpn'], $r['s']) . '</td><td class="n">' . (int)$r['s'] . '</td><td><a href="' . h(kz_u('fmea', array('id' => $r['fmea_id']))) . '">' . h($r['ftitle']) . '</a></td><td>' . h($r['step']) . '<br><b>' . h($r['mode']) . '</b></td><td>' . h($r['cause']) . '</td><td>' . h($r['action']) . ($r['owner'] ? '（' . h($r['owner']) . '）' : '') . ' ' . kz_due_badge((string)$r['due']) . '</td></tr>';
        echo '</table></div></div>';
    }
    kz_foot();
}

function kz_page_fmea(int $id): void
{
    $f = $id ? kz_one('SELECT * FROM fmea WHERE id = ?', array($id)) : null; if ($id && !$f) { kz_404(); return; }
    $err = ''; $msg = kz_flash(); $rows = $id ? kz_all('SELECT * FROM fmea_rows WHERE fmea_id = ? ORDER BY sort, id', array($id)) : array();
    if (kz_post()) {
        if (!kz_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $f) { kz_exec('DELETE FROM fmea WHERE id = ?', array($id)); kz_go(kz_u('fmeas')); return; }
        elseif (isset($_POST['csv_import']) && $f) {
            $text = !empty($_FILES['csv']['tmp_name']) && is_uploaded_file($_FILES['csv']['tmp_name']) ? (string)file_get_contents($_FILES['csv']['tmp_name']) : (string)($_POST['csv_text'] ?? '');
            if (!mb_check_encoding($text, 'UTF-8')) $text = mb_convert_encoding($text, 'UTF-8', 'SJIS-win');
            try { $in = kz_fmea_csv_in($text); if (!$in) throw new InvalidArgumentException('読める行がありませんでした。');
                $db = kz_db(); $db->beginTransaction(); kz_fmea_save_rows($id, $in, ($_POST['mode'] ?? '') === 'append'); kz_exec('UPDATE fmea SET updated_at = ? WHERE id = ?', array(kz_now(), $id)); $db->commit();
                kz_flash(count($in) . ' 行を取り込みました。'); kz_go(kz_u('fmea', array('id' => $id))); return;
            } catch (InvalidArgumentException $e) { $err = $e->getMessage(); }
        } else {
            $h = array('title' => kz_post_s('title', 200), 'process' => kz_post_s('process', 200), 'team' => kz_post_s('team', 300), 'made_on' => kz_date(kz_post_s('made_on')), 'rev' => kz_post_s('rev', 40), 'note' => kz_post_s('note', 2000));
            $in = array(); $post_rows = (array)($_POST['r'] ?? array());
            if (isset($_POST['rows_json'])) $post_rows = json_decode((string)$_POST['rows_json'], true);
            // PHP は1回に受け取る欄の数に上限（max_input_vars・初め 1000）があり、超えた分は黙って捨てられる。捨てられたまま保存すると行が消えるので、最後の欄が届いたかを見る
            if (!is_array($post_rows) || !isset($_POST['form_end'])) { $err = '行が多くて、画面の欄を全部は受け取れませんでした。保存していません（前の記録のままです）。「CSV」で書き出して直し、「CSV で取り込む」で入れてください。'; $post_rows = array(); }
            foreach ($post_rows as $r) {
                if (!is_array($r)) continue;
                $x = array(); foreach (array_keys(kz_fmea_cols()) as $k) $x[$k] = mb_substr(trim((string)($r[$k] ?? '')), 0, 1000);
                if ($x['mode'] === '') continue;
                foreach (array('s', 'o', 'd', 's2', 'o2', 'd2') as $k) { if ($x[$k] === '') { $x[$k] = null; continue; } $v = mb_convert_kana($x[$k], 'n', 'UTF-8'); if (!ctype_digit($v) || (int)$v < 1 || (int)$v > 10) { $err = '「' . $x['mode'] . '」の ' . kz_fmea_cols()[$k] . ' は 1〜10 の整数で入れてください。'; } $x[$k] = (int)$v; }
                foreach (array('due', 'done_on') as $k) if ($x[$k] !== '') { $d = kz_date($x[$k]); if ($d === '') $err = '日付が読めません：' . $x[$k]; $x[$k] = $d; }
                $in[] = $x;
            }
            if ($h['title'] === '') $err = 'FMEA の名前を入れてください。';
            if ($err === '') {
                $db = kz_db(); $db->beginTransaction();
                if ($f) kz_exec('UPDATE fmea SET title = ?, process = ?, team = ?, made_on = ?, rev = ?, note = ?, updated_at = ? WHERE id = ?', array_merge(array_values($h), array(kz_now(), $id)));
                else $id = kz_exec('INSERT INTO fmea (title, process, team, made_on, rev, note, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?)', array_merge(array_values($h), array(kz_now(), kz_now())));
                kz_fmea_save_rows($id, $in); $db->commit();
                kz_flash('保存しました。'); kz_go(kz_u('fmea', array('id' => $id))); return;
            }
            $f = $h + array('id' => $id); if ($in) $rows = $in;
        }
    }
    $f = $f ?? array('title' => '', 'process' => '', 'team' => '', 'made_on' => kz_today(), 'rev' => '', 'note' => '');
    kz_head(($id ? $f['title'] : 'FMEA を作る') . '｜FMEA'); kz_top('fmeas');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(kz_u('fmeas')) . '">← FMEA の一覧</a></p>' . kz_msgs($msg, $err);
    echo '<form method="post" id="fmea_form">' . kz_csrf() . '<div class="card"><div class="bar"><h1 style="margin:0">' . ($id ? h($f['title']) : 'FMEA を作る') . '</h1><span style="flex:1"></span>'
       . ($id ? '<a class="btn sm" href="' . h(kz_u('fmea_print', array('id' => $id))) . '" target="_blank">印刷する</a><a class="btn gray sm" href="' . h(kz_u('csv', array('t' => 'fmea', 'id' => $id))) . '">CSV</a>' : '') . '</div>'
       . '<div class="grid3">' . '<div>' . kz_in_text('FMEA の名前', 'title', $f['title'], 'text', '例：カバー部品 射出成形工程') . '</div><div>' . kz_in_text('工程', 'process', $f['process']) . '</div><div>' . kz_in_text('チーム', 'team', $f['team']) . '</div></div>'
       . '<div class="grid3"><div>' . kz_in_text('作った日', 'made_on', $f['made_on'], 'date') . '</div><div>' . kz_in_text('版', 'rev', $f['rev']) . '</div><div>' . kz_in_text('メモ', 'note', $f['note']) . '</div></div></div>';
    echo '<div class="card"><h2>行</h2><p class="mut">S・O・D は 1〜10 の整数。RPN は保存すると出ます。行を消すときは故障モードを空にします。</p><div class="scroll-x"><table class="inp"><tr>';
    foreach (kz_fmea_cols() as $k => $l) echo '<th>' . h($l) . '</th>' . ($k === 'd' || $k === 'd2' ? '<th>' . ($k === 'd' ? 'RPN' : '処置後RPN') . '</th>' : '');
    echo '</tr>';
    $rows = array_merge($rows, array_fill(0, 3, array()));
    foreach ($rows as $i => $r) {
        echo '<tr>';
        foreach (kz_fmea_cols() as $k => $l) {
            $v = (string)($r[$k] ?? '');
            if (in_array($k, array('s', 'o', 'd', 's2', 'o2', 'd2'), true)) echo '<td><input class="s" type="number" min="1" max="10" name="r[' . $i . '][' . $k . ']" value="' . h($v) . '" aria-label="' . h($l) . '"></td>';
            elseif (in_array($k, array('due', 'done_on'), true)) echo '<td><input type="date" name="r[' . $i . '][' . $k . ']" value="' . h($v) . '" aria-label="' . h($l) . '"></td>';
            elseif ($k === 'owner') echo '<td><input type="text" name="r[' . $i . '][' . $k . ']" value="' . h($v) . '" style="min-width:6em" aria-label="' . h($l) . '"></td>';
            else echo '<td><textarea name="r[' . $i . '][' . $k . ']" style="min-width:10em" aria-label="' . h($l) . '">' . h($v) . '</textarea></td>';
            if ($k === 'd') echo '<td>' . kz_rpn_badge(kz_rpn($r['s'] ?? null, $r['o'] ?? null, $r['d'] ?? null), $r['s'] ?? null) . '</td>';
            if ($k === 'd2') echo '<td>' . kz_rpn_badge(kz_rpn($r['s2'] ?? null, $r['o2'] ?? null, $r['d2'] ?? null), $r['s2'] ?? null) . '</td>';
        }
        echo '</tr>';
    }
    echo '</table></div><p style="margin-top:12px"><button class="btn">保存</button></p></div><input type="hidden" name="form_end" value="1"></form>';
    // 行の欄を1つの JSON にまとめて送る（欄の数の上限で行が捨てられないように）。JavaScript が動かないときは、そのまま欄ごとに送る
    echo '<script>document.getElementById("fmea_form").addEventListener("submit",function(e){var f=e.target,o={},x=[];f.querySelectorAll("[name^=\'r[\']").forEach(function(i){var m=/^r\[(\d+)\]\[(\w+)\]$/.exec(i.name);if(!m)return;(o[m[1]]=o[m[1]]||{})[m[2]]=i.value;x.push(i);});'
       . 'var h=f.querySelector("[name=rows_json]")||document.createElement("input");h.type="hidden";h.name="rows_json";h.value=JSON.stringify(Object.keys(o).map(function(k){return o[k];}));f.appendChild(h);x.forEach(function(i){i.disabled=true;});setTimeout(function(){x.forEach(function(i){i.disabled=false;});},0);});</script>';
    if ($id) {
        echo '<form method="post" enctype="multipart/form-data" class="card noprint">' . kz_csrf() . '<input type="hidden" name="csv_import" value="1"><h2>CSV で取り込む</h2><p class="mut">1行目は見出し（「CSV」で出したときと同じ列の名前）。並びは問いません。RPN の列は読み飛ばします（S・O・D から計算します）。Excel の Shift_JIS の CSV も読めます。</p>'
           . '<input type="file" name="csv" accept=".csv,text/csv"><label class="f" for="csv_text">または貼り付け</label><textarea id="csv_text" name="csv_text" rows="3"></textarea>'
           . '<p class="bar" style="margin-top:8px"><label class="c"><input type="radio" name="mode" value="replace" checked>いまの行と入れ替える</label><label class="c"><input type="radio" name="mode" value="append">後ろに足す</label><button class="btn ghost sm">取り込む</button></p></form>';
        echo '<form method="post" onsubmit="return confirm(\'この FMEA を消します。よろしいですか？\')">' . kz_csrf() . '<input type="hidden" name="delete" value="1"><button class="btn gray sm">この FMEA を消す</button></form>';
    }
    kz_foot();
}

function kz_page_fmea_print(int $id): void
{
    $f = kz_one('SELECT * FROM fmea WHERE id = ?', array($id)); if (!$f) { kz_404(); return; }
    $rows = kz_all('SELECT * FROM fmea_rows WHERE fmea_id = ? ORDER BY sort, id', array($id));
    kz_head('FMEA_' . $f['title']);
    echo '<style>@page{size:A4 landscape;margin:10mm}table.form th{width:auto}table.form td,table.form th{font-size:10.5px;padding:4px 5px}</style><div class="wrap"><p class="noprint"><button class="btn" onclick="print()">印刷する</button> <a class="btn gray" href="' . h(kz_u('fmea', array('id' => $id))) . '">戻る</a></p>';
    echo '<h1 style="text-align:center">工程 FMEA</h1><p>' . h(KZ_ORG_NAME) . '　<b>' . h($f['title']) . '</b>　工程：' . h($f['process']) . '　チーム：' . h($f['team']) . '　作った日：' . h($f['made_on']) . '　版：' . h($f['rev']) . '</p>';
    echo '<table class="form" style="width:100%"><tr>';
    foreach (kz_fmea_cols() as $k => $l) echo '<th>' . h($l) . '</th>' . ($k === 'd' ? '<th>RPN</th>' : '') . ($k === 'd2' ? '<th>処置後RPN</th>' : '');
    echo '</tr>';
    foreach ($rows as $r) {
        echo '<tr class="blk">';
        foreach (kz_fmea_cols() as $k => $l) {
            echo '<td' . (in_array($k, array('s', 'o', 'd', 's2', 'o2', 'd2'), true) ? ' style="text-align:center"' : '') . '>' . h($r[$k]) . '</td>';
            if ($k === 'd') { $rp = kz_rpn($r['s'], $r['o'], $r['d']); echo '<td style="text-align:center;font-weight:800' . ($rp !== null && ($rp >= kz_rpn_high() || (int)$r['s'] >= kz_s_high()) ? ';color:#a11d1d' : '') . '">' . h($rp) . '</td>'; }
            if ($k === 'd2') echo '<td style="text-align:center">' . h(kz_rpn($r['s2'], $r['o2'], $r['d2'])) . '</td>';
        }
        echo '</tr>';
    }
    echo '</table><p class="mut" style="margin-top:6px;font-size:9pt">RPN = S（影響度）× O（発生度）× D（検出度）。赤字は RPN ' . kz_rpn_high() . ' 以上か S ' . kz_s_high() . ' 以上（社内の設定）。評価の基準表は会社・顧客の基準による。印刷 ' . h(kz_now()) . '</p></div></body></html>';
}

/* ================= 管理図 ================= */
function kz_chart_rules(array $c): array { return array_values(array_filter(array_map('intval', explode(',', (string)$c['rules'])), fn($x) => isset(KZ_RULES[$x]))); }
/**
 * 管理図を計算する（画面・MCP・ホームで使う）。
 * 戻り値: count・calc（kz_xbar_r / kz_p_chart の結果）・signals（array(i, label, chart, rules)）・limits・error
 */
function kz_chart_calc(array $c): array
{
    $rows = kz_all('SELECT * FROM chart_rows WHERE chart_id = ? ORDER BY seq', array((int)$c['id']));
    $rules = kz_chart_rules($c); $out = array('count' => count($rows), 'rows' => $rows, 'rules' => $rules, 'calc' => null, 'signals' => array(), 'limits' => null, 'error' => '');
    try {
        if ($c['kind'] === 'p') {
            $r = kz_p_chart(array_map(fn($x) => array((int)$x['n'], (int)$x['d']), $rows), (int)$c['base_n']);
            $miss = array_map(fn($l) => $l === null, $r['lcl']);
            foreach (kz_rules($r['z'], $rules, $miss) as $i => $hs) $out['signals'][] = array('i' => $i, 'label' => $rows[$i]['label'], 'chart' => 'p', 'rules' => $hs);
            $out['limits'] = array('p_bar' => $r['pbar'], 'base_groups' => $r['base'], 'ucl_by_group' => $r['ucl'], 'lcl_by_group' => $r['lcl']);
        } else {
            $r = kz_xbar_r(array_map(fn($x) => array_map('floatval', explode(',', (string)$x['vals'])), $rows), (int)$c['base_n']);
            foreach (kz_rules($r['z'], $rules) as $i => $hs) $out['signals'][] = array('i' => $i, 'label' => $rows[$i]['label'], 'chart' => 'X̄', 'rules' => $hs);
            foreach ($r['r'] as $i => $v) if ($v > $r['r_ucl'] || ($r['r_lcl'] !== null && $v < $r['r_lcl'])) $out['signals'][] = array('i' => $i, 'label' => $rows[$i]['label'], 'chart' => 'R', 'rules' => array(1));
            usort($out['signals'], fn($a, $b) => $a['i'] <=> $b['i']);
            $out['limits'] = array('n' => $r['n'], 'base_groups' => $r['base'], 'x_double_bar' => $r['xbb'], 'r_bar' => $r['rbar'], 'x_ucl' => $r['x_ucl'], 'x_lcl' => $r['x_lcl'], 'r_ucl' => $r['r_ucl'], 'r_lcl' => $r['r_lcl'], 'A2' => $r['f']['A2'], 'D3' => $r['f']['D3'], 'D4' => $r['f']['D4']);
        }
        $out['calc'] = $r;
    } catch (InvalidArgumentException $e) { $out['error'] = $e->getMessage(); }
    return $out;
}
/** 直近の5点に印がある管理図。 */
function kz_chart_signals(): array
{
    $o = array();
    foreach (kz_all('SELECT * FROM charts ORDER BY id') as $c) { $r = kz_chart_calc($c); $last = array_filter($r['signals'], fn($s) => $s['i'] >= $r['count'] - 5); if ($last) $o[] = $c + array('sig' => $last); }
    return $o;
}

/** 管理図の SVG。$ucl・$lcl は数か群ごとの配列（null はその群の限界を示さない）。$hit: 点の番号 => ルールの配列。 */
function kz_chart_svg(string $name, array $vals, float $cl, $ucl, $lcl, array $hit, array $labels, int $dec, string $clname): string
{
    $n = count($vals); $W = 960; $H = 280; $l = 70; $r = 120; $t = 26; $b = 46;
    $u = is_array($ucl) ? $ucl : array_fill(0, $n, $ucl); $lo = is_array($lcl) ? $lcl : array_fill(0, $n, $lcl);
    $all = array_merge($vals, array_filter($u, fn($x) => $x !== null), array_filter($lo, fn($x) => $x !== null), array($cl));
    $mn = min($all); $mx = max($all); $pad = ($mx - $mn) * 0.08 ?: 1; $mn -= $pad; $mx += $pad;
    $X = fn(int $i) => $l + ($n > 1 ? ($W - $l - $r) * $i / ($n - 1) : 0); $Y = fn(float $v) => $t + ($H - $t - $b) * (1 - ($v - $mn) / ($mx - $mn));
    $f = 'font-family="Hiragino Sans,Noto Sans JP,Meiryo,sans-serif"';
    $o = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $W . ' ' . $H . '" width="' . $W . '" height="' . $H . '" role="img" aria-label="' . h($name) . '" ' . $f . '><rect width="' . $W . '" height="' . $H . '" fill="#fff"/>';
    $o .= '<text x="8" y="17" font-size="14" font-weight="800" fill="#16201f">' . h($name) . '</text>';
    $o .= '<line x1="' . $l . '" y1="' . $Y($cl) . '" x2="' . ($W - $r) . '" y2="' . $Y($cl) . '" stroke="#0f766e" stroke-width="1.6"/><text x="' . ($W - $r + 6) . '" y="' . ($Y($cl) + 4) . '" font-size="12" fill="#0b524c">' . h($clname) . ' ' . kz_fmt($cl, $dec) . '</text>';
    foreach (array(array($u, 'UCL'), array($lo, 'LCL')) as [$arr, $nm]) {
        $pts = ''; $last = null; $seg = array();
        for ($i = 0; $i < $n; $i++) {
            if ($arr[$i] === null) { if ($seg) { $o .= '<polyline points="' . implode(' ', $seg) . '" fill="none" stroke="#a11d1d" stroke-width="1.4" stroke-dasharray="6 4"/>'; $seg = array(); } continue; }
            $hx = ($n > 1 ? ($W - $l - $r) / ($n - 1) / 2 : 10);
            $seg[] = round($X($i) - ($i ? $hx : 0), 1) . ',' . round($Y($arr[$i]), 1); $seg[] = round($X($i) + ($i < $n - 1 ? $hx : 0), 1) . ',' . round($Y($arr[$i]), 1); $last = $arr[$i];
        }
        if ($seg) $o .= '<polyline points="' . implode(' ', $seg) . '" fill="none" stroke="#a11d1d" stroke-width="1.4" stroke-dasharray="6 4"/>';
        if ($last !== null) $o .= '<text x="' . ($W - $r + 6) . '" y="' . ($Y($last) + 4) . '" font-size="12" fill="#a11d1d">' . $nm . ' ' . kz_fmt($last, $dec) . '' . '</text>';
        elseif ($nm === 'LCL') $o .= '<text x="' . ($W - $r + 6) . '" y="' . ($H - $b + 4) . '" font-size="11" fill="#5d6866">LCL は示さない</text>';
    }
    foreach (array(0.0, 0.25, 0.5, 0.75, 1.0) as $k) { $v = $mn + ($mx - $mn) * $k; $o .= '<text x="' . ($l - 6) . '" y="' . ($Y($v) + 4) . '" font-size="10.5" fill="#5d6866" text-anchor="end">' . kz_fmt($v, $dec) . '</text>'; }
    $o .= '<line x1="' . $l . '" y1="' . $t . '" x2="' . $l . '" y2="' . ($H - $b) . '" stroke="#c5d1ce"/>';
    $pts = array(); for ($i = 0; $i < $n; $i++) $pts[] = round($X($i), 1) . ',' . round($Y($vals[$i]), 1);
    $o .= '<polyline points="' . implode(' ', $pts) . '" fill="none" stroke="#334155" stroke-width="1.4"/>';
    $step = max(1, (int)ceil($n / 25));
    for ($i = 0; $i < $n; $i++) {
        $hs = $hit[$i] ?? array();
        $o .= '<circle cx="' . round($X($i), 1) . '" cy="' . round($Y($vals[$i]), 1) . '" r="' . ($hs ? 5.5 : 3.4) . '" fill="' . ($hs ? '#dc2626' : '#334155') . '"' . ($hs ? ' stroke="#7f1d1d" stroke-width="1.5"' : '') . '><title>' . h(($labels[$i] ?? '') . ' ' . kz_fmt($vals[$i], $dec) . ($hs ? ' ルール' . implode('・', $hs) : '')) . '</title></circle>';
        if ($hs) $o .= '<text x="' . round($X($i), 1) . '" y="' . round($Y($vals[$i]) - 9, 1) . '" font-size="10.5" font-weight="800" fill="#b91c1c" text-anchor="middle">' . implode('・', $hs) . '</text>';
        if ($i % $step === 0) $o .= '<text x="' . round($X($i), 1) . '" y="' . ($H - $b + 16) . '" font-size="10.5" fill="#5d6866" text-anchor="middle">' . ($i + 1) . '</text>';
    }
    $o .= '<text x="' . (($W - $r + $l) / 2) . '" y="' . ($H - 8) . '" font-size="11" fill="#5d6866" text-anchor="middle">群の番号</text>';
    return $o . '</svg>';
}

function kz_page_charts(): void
{
    $rows = kz_all('SELECT * FROM charts ORDER BY updated_at DESC');
    kz_head('管理図｜Kurage 是正処置・なぜなぜ分析台帳'); kz_top('charts');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">管理図</h1><span style="flex:1"></span><a class="btn sm" href="' . h(kz_u('chart_edit')) . '">＋ 新しく作る</a></div>'
       . '<p class="mut" style="margin-top:6px">測定値を CSV で入れると、X̄-R 管理図（群の大きさ 2〜10）か p 管理図（不適合品率）を描き、管理限界の外の点と、選んだ異常判定のルールに当てはまる点に印を付けます。印は原因を調べるきっかけで、判断するのは人です。</p>'
       . '<div class="scroll-x"><table><tr><th>管理図</th><th>種類</th><th>群の数</th><th>印のある点</th><th>最後に直した日時</th></tr>';
    foreach ($rows as $c) { $r = kz_chart_calc($c); echo '<tr><td><a href="' . h(kz_u('chart', array('id' => $c['id']))) . '">' . h($c['title']) . '</a></td><td>' . ($c['kind'] === 'p' ? 'p 管理図' : 'X̄-R 管理図') . '</td><td class="n">' . $r['count'] . '</td><td>' . ($r['error'] ? '<span class="tag fu">計算できない</span>' : ($r['signals'] ? '<span class="tag ng">' . count($r['signals']) . ' 点</span>' : '<span class="tag ok">なし</span>')) . '</td><td>' . h($c['updated_at']) . '</td></tr>'; }
    if (!$rows) echo '<tr><td colspan="5" class="mut">まだありません。</td></tr>';
    echo '</table></div></div>';
    kz_foot();
}

function kz_page_chart_edit(int $id): void
{
    $c = $id ? kz_one('SELECT * FROM charts WHERE id = ?', array($id)) : null; if ($id && !$c) { kz_404(); return; }
    $err = '';
    $c = $c ?? array('title' => '', 'kind' => 'xbar_r', 'unit' => '', 'base_n' => 0, 'rules' => '1,2,3', 'note' => '');
    $data = '';
    if ($id) foreach (kz_all('SELECT * FROM chart_rows WHERE chart_id = ? ORDER BY seq', array($id)) as $r) $data .= ($r['label'] !== '' ? $r['label'] . ',' : ',') . ($c['kind'] === 'p' ? $r['n'] . ',' . $r['d'] : $r['vals']) . "\n";
    if (kz_post()) {
        if (!kz_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $id) { kz_exec('DELETE FROM charts WHERE id = ?', array($id)); kz_go(kz_u('charts')); return; }
        else {
            $rules = array_values(array_filter(array_map('intval', (array)($_POST['rules'] ?? array())), fn($x) => isset(KZ_RULES[$x])));
            $c = array('title' => kz_post_s('title', 200), 'kind' => ($_POST['kind'] ?? '') === 'p' ? 'p' : 'xbar_r', 'unit' => kz_post_s('unit', 40), 'base_n' => max(0, (int)kz_num(kz_post_s('base_n'))), 'rules' => implode(',', $rules), 'note' => kz_post_s('note', 2000));
            $data = !empty($_FILES['csv']['tmp_name']) && is_uploaded_file($_FILES['csv']['tmp_name']) ? (string)file_get_contents($_FILES['csv']['tmp_name']) : (string)($_POST['data'] ?? '');
            if (!mb_check_encoding($data, 'UTF-8')) $data = mb_convert_encoding($data, 'UTF-8', 'SJIS-win');
            try {
                if ($c['title'] === '') throw new InvalidArgumentException('管理図の名前を入れてください。');
                $rows = kz_chart_csv($data, $c['kind']);
                if (count($rows) > 2000) throw new InvalidArgumentException('群は 2000 までにしてください。');
                if ($rows) { if ($c['kind'] === 'p') kz_p_chart(array_map(fn($x) => array($x['n'], $x['d']), $rows)); elseif (count($rows) >= 2) kz_xbar_r(array_column($rows, 'vals')); }
                $db = kz_db(); $db->beginTransaction();
                if ($id) kz_exec('UPDATE charts SET title = ?, kind = ?, unit = ?, base_n = ?, rules = ?, note = ?, updated_at = ? WHERE id = ?', array_merge(array_values($c), array(kz_now(), $id)));
                else $id = kz_exec('INSERT INTO charts (title, kind, unit, base_n, rules, note, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?)', array_merge(array_values($c), array(kz_now(), kz_now())));
                kz_exec('DELETE FROM chart_rows WHERE chart_id = ?', array($id));
                foreach ($rows as $i => $r) kz_exec('INSERT INTO chart_rows (chart_id, seq, label, vals, n, d) VALUES (?,?,?,?,?,?)', array($id, $i + 1, mb_substr($r['label'], 0, 60), $c['kind'] === 'p' ? null : implode(',', array_map(fn($v) => kz_fmt($v, 6), $r['vals'])), $r['n'] ?? null, $r['d'] ?? null));
                $db->commit(); kz_flash('保存しました（' . count($rows) . ' 群）。'); kz_go(kz_u('chart', array('id' => $id))); return;
            } catch (InvalidArgumentException $e) { $err = $e->getMessage(); }
        }
    }
    $on = array_map('intval', explode(',', (string)$c['rules']));
    kz_head(($id ? '管理図を直す' : '管理図を作る') . '｜Kurage 是正処置・なぜなぜ分析台帳'); kz_top('charts');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h($id ? kz_u('chart', array('id' => $id)) : kz_u('charts')) . '">← 戻る</a></p>' . kz_msgs('', $err);
    echo '<form method="post" enctype="multipart/form-data" class="card">' . kz_csrf() . '<h1>' . ($id ? '管理図を直す' : '管理図を作る') . '</h1>'
       . '<div class="grid3"><div>' . kz_in_text('管理図の名前', 'title', $c['title'], 'text', '例：カバー部品 重量') . '</div><div><label class="f">種類</label><label class="c"><input type="radio" name="kind" value="xbar_r"' . ($c['kind'] !== 'p' ? ' checked' : '') . '>X̄-R 管理図</label><label class="c"><input type="radio" name="kind" value="p"' . ($c['kind'] === 'p' ? ' checked' : '') . '>p 管理図</label></div>'
       . '<div>' . kz_in_text('単位（任意）', 'unit', $c['unit'], 'text', '例：g') . '</div></div>'
       . kz_in_text('管理限界を決める群の数（0 なら全部の群。初めの何群かで限界を決め、そのあとの群を見張るときに入れる）', 'base_n', (string)$c['base_n'], 'number')
       . '<label class="f">印を付ける異常判定のルール（JIS Z 9020-2 の附属書 B に載っている8つ）</label>';
    foreach (KZ_RULES as $k => $v) echo '<label class="c" style="display:flex"><input type="checkbox" name="rules[]" value="' . $k . '"' . (in_array($k, $on, true) ? ' checked' : '') . '>' . h($v) . '</label>';
    echo '<p class="mut">規格の附属書 B では、ルールを同時にたくさん使うと、異常でないのに異常とみる誤りが増えるので、量産で工程を維持する段階ではいくつも併用しないほうがよいとしています（立ち上げの段階では探るために使ってよいとしています）。R 管理図には管理限界の外（ルール1）だけを当てます。</p>'
       . '<label class="f" for="data">測定値（CSV）</label><p class="mut">X̄-R：1行が1つの群で「ラベル, 値1, 値2, …」（例：<code>4/1 8時, 25.31, 25.28, 25.35, 25.30, 25.33</code>）。どの群も同じ個数。<br>p：1行が1つの群で「ラベル, 調べた数, 不適合品の数」（例：<code>4/1, 480, 6</code>）。ラベルは省いてもかまいません。X̄-R でラベルが数だけ（「1」など）のときは値とみなすので、「#1」「4/1」のように数でない文字を含めてください。</p>'
       . '<textarea id="data" name="data" rows="10" style="font-family:ui-monospace,Menlo,Consolas,monospace;font-size:14px">' . h($data) . '</textarea><label class="f">または CSV のファイル（選ぶと上の欄より優先）</label><input type="file" name="csv" accept=".csv,text/csv,text/plain">'
       . kz_in_area('メモ（測る物・測り方・計測器など）', 'note', $c['note'], '', 2) . '<p style="margin-top:12px"><button class="btn">保存して管理図を見る</button></p></form>';
    if ($id) echo '<form method="post" onsubmit="return confirm(\'この管理図とデータを消します。よろしいですか？\')">' . kz_csrf() . '<input type="hidden" name="delete" value="1"><button class="btn gray sm">この管理図を消す</button></form>';
    kz_foot();
}

function kz_page_chart(int $id): void
{
    $c = kz_one('SELECT * FROM charts WHERE id = ?', array($id)); if (!$c) { kz_404(); return; }
    $r = kz_chart_calc($c); $fl = kz_flash(); $u = $c['unit'] !== '' ? '（' . $c['unit'] . '）' : '';
    kz_head($c['title'] . '｜管理図'); kz_top('charts');
    echo '<p class="mut noprint" style="margin:4px 0"><a href="' . h(kz_u('charts')) . '">← 管理図の一覧</a></p>' . kz_msgs($fl, $r['error']);
    echo '<div class="card"><div class="bar"><h1 style="margin:0">' . h($c['title']) . '</h1><span class="tag">' . ($c['kind'] === 'p' ? 'p 管理図' : 'X̄-R 管理図') . '</span><span style="flex:1"></span><a class="btn gray sm noprint" href="' . h(kz_u('chart_edit', array('id' => $id))) . '">データ・設定を直す</a><a class="btn gray sm noprint" href="' . h(kz_u('csv', array('t' => 'chart', 'id' => $id))) . '">CSV</a><button class="btn sm noprint" onclick="print()">印刷する</button></div>'
       . '<p class="mut">' . h(KZ_ORG_NAME) . '　群の数 ' . $r['count'] . ($c['note'] ? '　' . h($c['note']) : '') . '</p>';
    if ($r['calc']) {
        $k = $r['calc']; $labels = array_column($r['rows'], 'label');
        if ($c['kind'] === 'p') {
            $hit = array(); foreach ($r['signals'] as $s) $hit[$s['i']] = $s['rules'];
            echo '<div class="svgbox">' . kz_chart_svg('p 管理図（不適合品率）', $k['p'], $k['pbar'], $k['ucl'], $k['lcl'], $hit, $labels, 4, 'p̄') . '</div>';
            echo '<dl class="meta" style="margin-top:8px"><dt>p̄（中心線）</dt><dd>' . kz_fmt($k['pbar'], 5) . '（不適合品の数の合計 ÷ 調べた数の合計。初めの ' . $k['base'] . ' 群から）</dd><dt>管理限界</dt><dd>p̄ ± 3√(p̄(1−p̄)/n)。群ごとの n で計算（図の右端の値は最後の群のもの）。下側が負になる群は示さない。</dd></dl>';
        } else {
            $hx = array(); $hr = array(); foreach ($r['signals'] as $s) { if ($s['chart'] === 'R') $hr[$s['i']] = $s['rules']; else $hx[$s['i']] = $s['rules']; }
            $dec = 4;
            echo '<div class="svgbox">' . kz_chart_svg('X̄ 管理図（平均値）' . $u, $k['xbar'], $k['xbb'], $k['x_ucl'], $k['x_lcl'], $hx, $labels, $dec, 'X̿') . '</div>';
            echo '<div class="svgbox" style="margin-top:8px">' . kz_chart_svg('R 管理図（範囲）' . $u, $k['r'], $k['rbar'], $k['r_ucl'], $k['r_lcl'], $hr, $labels, $dec, 'R̄') . '</div>';
            echo '<dl class="meta" style="margin-top:8px"><dt>群の大きさ n</dt><dd>' . $k['n'] . '（係数 A2 = ' . $k['f']['A2'] . '・D3 = ' . ($k['f']['D3'] ?: '—') . '・D4 = ' . $k['f']['D4'] . '）</dd>'
               . '<dt>X̿・R̄</dt><dd>' . kz_fmt($k['xbb'], 5) . '・' . kz_fmt($k['rbar'], 5) . '（初めの ' . $k['base'] . ' 群から）</dd>'
               . '<dt>X̄ 管理図</dt><dd>UCL = X̿ + A2・R̄ = ' . kz_fmt($k['x_ucl'], 5) . '　LCL = X̿ − A2・R̄ = ' . kz_fmt($k['x_lcl'], 5) . '</dd>'
               . '<dt>R 管理図</dt><dd>UCL = D4・R̄ = ' . kz_fmt($k['r_ucl'], 5) . '　LCL = ' . ($k['r_lcl'] === null ? '示さない（n が 6 以下）' : 'D3・R̄ = ' . kz_fmt($k['r_lcl'], 5)) . '</dd></dl>';
        }
        echo '<h2 style="margin-top:12px">印の付いた点</h2>';
        if ($r['signals']) { echo '<div class="scroll-x"><table><tr><th>群</th><th>ラベル</th><th>管理図</th><th>当てはまったルール</th></tr>'; foreach ($r['signals'] as $s) echo '<tr><td class="n">' . ($s['i'] + 1) . '</td><td>' . h($s['label']) . '</td><td>' . h($s['chart']) . '</td><td>' . implode('<br>', array_map(fn($x) => h(KZ_RULES[$x]), $s['rules'])) . '</td></tr>'; echo '</table></div>'; }
        else echo '<p>選んだルールに当てはまる点はありません。</p>';
        echo '<p class="mut" style="margin-top:6px">見たルール：' . h(implode('、', array_map(fn($x) => 'ルール' . $x, $r['rules'])) ?: 'なし') . '。印は原因を調べるきっかけです。原因が分かったら、不適合として受け付けてなぜなぜ分析に進めます。<a class="noprint" href="' . h(kz_u('ncr_edit')) . '">不適合を受け付ける</a></p>';
    } elseif (!$r['error']) echo '<p class="mut">データがまだありません。「データ・設定を直す」から測定値を入れてください。</p>';
    echo '</div>';
    kz_foot();
}

/* ================= 4M変更 ================= */
function kz_change_statuses(): array { return array('request' => '申請', 'approved' => '承認', 'applied' => '実施', 'checked' => '初物確認済み', 'closed' => '終わり', 'rejected' => '取り下げ・却下'); }
/** 4M変更で確かめること（予定日を過ぎても実施していない・実施したのに初物確認がない・承認なしで実施）。 */
function kz_change_pending(): array
{
    $o = array();
    foreach (kz_all("SELECT * FROM changes WHERE status NOT IN ('closed','rejected') ORDER BY id") as $c) {
        $why = array();
        if (($c['applied_on'] ?? '') === '' && ($c['planned_on'] ?? '') !== '' && $c['planned_on'] < kz_today()) $why[] = '予定日（' . $c['planned_on'] . '）を過ぎたが実施日が無い';
        if (($c['applied_on'] ?? '') !== '' && ($c['first_on'] ?? '') === '') $why[] = '実施したが初物確認の記録が無い';
        if (($c['applied_on'] ?? '') !== '' && ($c['approved_on'] ?? '') === '') $why[] = '承認の記録が無いまま実施した';
        if ($c['first_ok'] !== null && !(int)$c['first_ok']) $why[] = '初物確認が不合格';
        if ($why) $o[] = $c + array('why' => implode('・', $why));
    }
    return $o;
}
function kz_page_changes(): void
{
    $rows = kz_all('SELECT * FROM changes ORDER BY id DESC'); $pend = array(); foreach (kz_change_pending() as $c) $pend[(int)$c['id']] = $c['why'];
    kz_head('4M変更｜Kurage 是正処置・なぜなぜ分析台帳'); kz_top('changes');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">4M変更の届出・記録</h1><span style="flex:1"></span><a class="btn sm" href="' . h(kz_u('change_edit')) . '">＋ 届け出る</a><a class="btn gray sm" href="' . h(kz_u('csv', array('t' => 'changes'))) . '">CSV</a></div>'
       . '<p class="mut" style="margin-top:6px">人・機械・材料・方法（と測定・環境）を変えるときに、変更の内容・理由・承認・初物確認・顧客への連絡を記録します。顧客への届け出が要るかどうかは、顧客との取り決めによります。</p>'
       . '<div class="scroll-x"><table><tr><th>番号</th><th>件名</th><th>分類</th><th>予定日・実施日</th><th>状態</th><th>確かめること</th></tr>';
    foreach ($rows as $c) echo '<tr><td>' . h($c['no']) . '</td><td><a href="' . h(kz_u('change_edit', array('id' => $c['id']))) . '">' . h($c['title']) . '</a></td><td>' . h(kz_cats()[$c['cat']] ?? '') . '</td><td>' . h($c['planned_on']) . ($c['applied_on'] ? '<br>実施 ' . h($c['applied_on']) : '') . '</td><td><span class="tag' . ($c['status'] === 'closed' ? ' ok' : '') . '">' . h(kz_change_statuses()[$c['status']] ?? '') . '</span></td><td>' . (isset($pend[(int)$c['id']]) ? '<span class="warn" style="color:#a11d1d;font-size:12.5px;font-weight:700">' . h($pend[(int)$c['id']]) . '</span>' : '') . '</td></tr>';
    if (!$rows) echo '<tr><td colspan="6" class="mut">まだありません。</td></tr>';
    echo '</table></div></div>';
    kz_foot();
}
function kz_page_change_edit(int $id): void
{
    $c = $id ? kz_one('SELECT * FROM changes WHERE id = ?', array($id)) : null; if ($id && !$c) { kz_404(); return; }
    $err = ''; $msg = kz_flash();
    $f = array('cat', 'status', 'title', 'product', 'process', 'reason', 'content', 'requested_by', 'requested_on', 'planned_on', 'applied_on', 'first_check', 'first_on', 'first_by', 'customer_notice', 'approved_by', 'approved_on', 'note');
    $dates = array('requested_on', 'planned_on', 'applied_on', 'first_on', 'approved_on');
    if (kz_post()) {
        if (!kz_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $c) { kz_exec('DELETE FROM changes WHERE id = ?', array($id)); kz_go(kz_u('changes')); return; }
        else {
            $v = array(); foreach ($f as $k) $v[$k] = kz_post_s($k, in_array($k, array('reason', 'content', 'first_check', 'customer_notice', 'note'), true) ? 3000 : 200);
            foreach ($dates as $k) if ($v[$k] !== '') { $d = kz_date($v[$k]); if ($d === '') $err = '日付が読めません：' . $v[$k]; $v[$k] = $d; }
            if (!isset(kz_cats()[$v['cat']])) $v['cat'] = 'method';
            if (!isset(kz_change_statuses()[$v['status']])) $v['status'] = 'request';
            $fo = (string)($_POST['first_ok'] ?? ''); $v['first_ok'] = $fo === '1' ? 1 : ($fo === '0' ? 0 : null);
            if ($v['title'] === '') $err = '件名を入れてください。';
            if ($err === '') {
                if ($c) kz_exec('UPDATE changes SET ' . implode(', ', array_map(fn($k) => $k . ' = ?', array_keys($v))) . ', updated_at = ? WHERE id = ?', array_merge(array_values($v), array(kz_now(), $id)));
                else { $v['no'] = kz_next_no('changes', 'CH'); $id = kz_exec('INSERT INTO changes (' . implode(', ', array_keys($v)) . ', created_at, updated_at) VALUES (' . implode(',', array_fill(0, count($v) + 2, '?')) . ')', array_merge(array_values($v), array(kz_now(), kz_now()))); }
                kz_flash('保存しました。'); kz_go(kz_u('change_edit', array('id' => $id))); return;
            }
            $c = array_merge($c ?? array(), $v);
        }
    }
    $c = $c ?? array('cat' => 'material', 'status' => 'request', 'requested_on' => kz_today(), 'first_ok' => null);
    $g = fn($k) => (string)($c[$k] ?? ''); $fo = $c['first_ok'] === null || $c['first_ok'] === '' ? '' : (string)(int)$c['first_ok'];
    kz_head(($id ? $g('no') . ' ' . $g('title') : '4M変更を届け出る') . '｜4M変更'); kz_top('changes');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(kz_u('changes')) . '">← 4M変更の一覧</a></p>' . kz_msgs($msg, $err);
    echo '<form method="post" class="card">' . kz_csrf() . '<div class="bar"><h1 style="margin:0">' . ($id ? h($g('no')) . ' 4M変更' : '4M変更を届け出る') . '</h1><span style="flex:1"></span>' . ($id ? '<a class="btn sm" href="' . h(kz_u('change_print', array('id' => $id))) . '" target="_blank">印刷する</a>' : '') . '</div>'
       . '<div class="grid3"><div><label class="f">分類</label>' . kz_sel('cat', kz_cats(), $g('cat')) . '</div><div><label class="f">状態</label>' . kz_sel('status', kz_change_statuses(), $g('status')) . '</div><div>' . kz_in_text('予定日', 'planned_on', $g('planned_on'), 'date') . '</div></div>'
       . kz_in_text('件名', 'title', $g('title'), 'text', '例：PP 材料のメーカーロット切り替え')
       . '<div class="grid2"><div>' . kz_in_text('品番・品名', 'product', $g('product')) . '</div><div>' . kz_in_text('工程', 'process', $g('process')) . '</div></div>'
       . kz_in_area('変更の理由', 'reason', $g('reason')) . kz_in_area('変更の内容（変更前 → 変更後）', 'content', $g('content'))
       . '<div class="grid2"><div>' . kz_in_text('申請した人', 'requested_by', $g('requested_by')) . '</div><div>' . kz_in_text('申請日', 'requested_on', $g('requested_on'), 'date') . '</div></div>'
       . '<div class="grid2"><div>' . kz_in_text('承認した人', 'approved_by', $g('approved_by')) . '</div><div>' . kz_in_text('承認日', 'approved_on', $g('approved_on'), 'date') . '</div></div>'
       . kz_in_text('実施日（変更後の最初の生産）', 'applied_on', $g('applied_on'), 'date')
       . '<h2 style="margin-top:14px">初物確認</h2>' . kz_in_area('確かめた項目と結果（寸法・外観・重量・機能など）', 'first_check', $g('first_check'))
       . '<div class="grid3"><div>' . kz_in_text('確認した日', 'first_on', $g('first_on'), 'date') . '</div><div>' . kz_in_text('確認した人', 'first_by', $g('first_by')) . '</div><div><label class="f">判定</label><label class="c"><input type="radio" name="first_ok" value=""' . ($fo === '' ? ' checked' : '') . '>まだ</label><label class="c"><input type="radio" name="first_ok" value="1"' . ($fo === '1' ? ' checked' : '') . '>合格</label><label class="c"><input type="radio" name="first_ok" value="0"' . ($fo === '0' ? ' checked' : '') . '>不合格</label></div></div>'
       . kz_in_area('顧客への連絡（届け出・承認の要否と結果）', 'customer_notice', $g('customer_notice'), '', 2) . kz_in_area('メモ', 'note', $g('note'), '', 2)
       . '<p style="margin-top:12px"><button class="btn">保存</button></p></form>';
    if ($id) echo '<form method="post" onsubmit="return confirm(\'この4M変更の記録を消します。よろしいですか？\')">' . kz_csrf() . '<input type="hidden" name="delete" value="1"><button class="btn gray sm">この記録を消す</button></form>';
    kz_foot();
}
function kz_page_change_print(int $id): void
{
    $c = kz_one('SELECT * FROM changes WHERE id = ?', array($id)); if (!$c) { kz_404(); return; }
    kz_head('4M変更_' . $c['no']);
    $tr = fn(string $th, $td) => '<tr class="blk"><th>' . h($th) . '</th><td>' . h($td) . '</td></tr>';
    echo '<div class="wrap"><p class="noprint"><button class="btn" onclick="print()">印刷する</button> <a class="btn gray" href="' . h(kz_u('change_edit', array('id' => $id))) . '">戻る</a></p>'
       . '<h1 style="text-align:center">4M変更 届出・記録</h1><p style="text-align:right">' . h(KZ_ORG_NAME) . '　' . h($c['no']) . '</p><table class="form" style="width:100%">'
       . $tr('件名', $c['title']) . $tr('分類', kz_cats()[$c['cat']] ?? '') . $tr('品番・品名', $c['product']) . $tr('工程', $c['process']) . $tr('変更の理由', $c['reason']) . $tr('変更の内容', $c['content'])
       . $tr('申請', $c['requested_on'] . '　' . $c['requested_by']) . $tr('予定日', $c['planned_on']) . $tr('承認', $c['approved_on'] . '　' . $c['approved_by']) . $tr('実施日', $c['applied_on'])
       . $tr('初物確認', $c['first_check']) . $tr('初物確認の日・人', $c['first_on'] . '　' . $c['first_by']) . $tr('判定', $c['first_ok'] === null ? '' : ((int)$c['first_ok'] ? '合格' : '不合格'))
       . $tr('顧客への連絡', $c['customer_notice']) . $tr('状態', kz_change_statuses()[$c['status']] ?? '') . $tr('メモ', $c['note']) . '</table>'
       . '<table class="form" style="margin-top:10px;width:auto;margin-left:auto"><tr><th style="width:5em">申請</th><td style="width:9em;height:3.2em"></td><th style="width:5em">承認</th><td style="width:9em"></td><th style="width:6em">品質保証</th><td style="width:9em"></td></tr></table>'
       . '<p class="mut" style="margin-top:8px;font-size:9pt">Kurage 是正処置・なぜなぜ分析台帳の書式。印刷 ' . h(kz_now()) . '</p></div></body></html>';
}
