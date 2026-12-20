<?php
/**
 * デモの見本（訪問者ごとの置き場を作るときに1回だけ入れる）。
 * 架空の会社「くらげ樹脂工業（架空）」（樹脂の射出成形の部品メーカー）。顧客・品番・人名・数値はすべて見本で、実在の会社・製品のデータではない。
 * 日付は見本を開いた日から数える（期限が近い・過ぎた処置が、いつ開いても出るように）。
 */
function kz_demo_seed_run(PDO $db): void
{
    $now = kz_now(); $d = fn(string $rel) => date('Y-m-d', strtotime($rel)); $y = date('Y');
    $ncr = function (array $v) use ($now): int {
        $v += array('created_at' => $now, 'updated_at' => $now);
        return kz_exec('INSERT INTO ncr (' . implode(', ', array_keys($v)) . ') VALUES (' . implode(',', array_fill(0, count($v), '?')) . ')', array_values($v));
    };
    $why = function (int $nid, ?int $par, int $lv, string $t, ?string $cat, int $root = 0, int $sort = 0): int {
        return kz_exec('INSERT INTO whys (ncr_id, parent_id, level, text, cat, is_root, sort) VALUES (?,?,?,?,?,?,?)', array($nid, $par, $lv, $t, $cat, $root, $sort));
    };
    $act = fn(int $nid, string $what, string $owner, string $due, string $done, int $s) => kz_exec('INSERT INTO actions (ncr_id, what, owner, due, done_on, sort) VALUES (?,?,?,?,?,?)', array($nid, $what, $owner, $due, $done, $s));

    // 1. 顧客クレーム（終わり）：ショートショット
    $n1 = $ncr(array('no' => "NC-$y-001", 'kind' => 'claim', 'status' => 'closed', 'title' => 'カバー部品のショートショット（顧客の受入検査で発見）',
        'found_on' => $d('-75 days'), 'found_by' => '見本電機（架空）受入検査', 'place' => '第2成形機（350t）', 'product' => 'KC-1020 カバー（PP・黒）', 'customer' => '見本電機株式会社（架空）', 'qty' => '納入 2,400 個中 7 個',
        'description' => "納入ロット L0912 の受入検査で、リブの先端が欠けた品（ショートショット）が 7 個見つかった。\n欠けはいずれもゲートから最も遠いリブ。社内の出荷検査は抜き取り（1ロット 32 個）で、見つけられなかった。",
        'reply_due' => $d('-68 days'), 'team' => '品質保証 佐藤（リーダー）・成形 鈴木・金型 高橋・生産管理 田中',
        'containment' => "顧客の在庫・社内の在庫・出荷前の品 計 9,600 個を全数目視で選別（不良 11 個を除いた）。\n第2成形機の生産を止め、金型温度を確かめてから再開した。", 'contain_on' => $d('-74 days'), 'contain_by' => '品質保証 佐藤・成形 鈴木',
        'consequence' => '顧客へ選別の結果と代品 7 個を届けた。選別済みの品には識別のラベルを貼った。',
        'escape_cause' => '出荷検査が抜き取りで、ショートショットの起こりやすいリブ先端を見る項目が検査基準書に無かった。', 'root_cause' => '金型の温調回路（リブ側）のスケール詰まりで、リブ側の金型温度が設定より低くなり、末端が充填しきれなかった。温調回路の清掃が保全の計画に入っていなかった。',
        'similar' => '同じ温調機につながる KC-1030・KC-1040 の金型も同じ構造。第3成形機にも同型の温調機がある。',
        'verify_due' => $d('-20 days'), 'verify_on' => $d('-21 days'), 'verify_by' => '品質保証 佐藤', 'verify_ok' => 1,
        'verify_result' => '対策後 30 日・12 ロット・約 28,000 個で、ショートショットは 0 個。リブ側の金型温度の記録はすべて設定 ±3℃ の内。',
        'horizontal' => 'KC-1030・KC-1040 の金型の温調回路を清掃し、流量を測った。第3成形機の温調機にも流量計を付けた。', 'risk_update' => '工程 FMEA の「充填不足」の行の O を 6 → 3 に見直した。',
        'qms_change' => '金型保全計画に温調回路の清掃（3か月ごと）を足した。出荷検査基準書にリブ先端の確認を足した。', 'closed_on' => $d('-19 days'), 'approved_by' => '品質保証課長 山本', 'd8_note' => '金型・成形・品証の3部署で原因を詰められた。'));
    $a = $why($n1, null, 1, 'リブの先端まで樹脂が届く前に固まったから', 'machine', 0, 0);
    $b = $why($n1, $a, 2, 'リブ側の金型温度が設定より低かったから', 'machine', 0, 0);
    $c = $why($n1, $b, 3, '温調水の流量がリブ側の回路だけ少なかったから', 'machine', 0, 0);
    $e = $why($n1, $c, 4, '温調回路にスケール（水あか）が詰まっていたから', 'machine', 0, 0);
    $why($n1, $e, 5, '温調回路の清掃が金型保全の計画に入っていなかったから', 'method', 1, 0);
    $f = $why($n1, null, 1, '出荷検査で見つけられなかったから', 'measure', 0, 10);
    $g = $why($n1, $f, 2, '検査基準書にリブ先端を見る項目が無かったから', 'method', 1, 0);
    $act($n1, '温調回路を清掃し、流量計で回路ごとの流量を確かめる', '金型 高橋', $d('-70 days'), $d('-71 days'), 0);
    $act($n1, '金型保全計画に温調回路の清掃（3か月ごと）を足す', '金型 高橋', $d('-60 days'), $d('-62 days'), 10);
    $act($n1, '出荷検査基準書にリブ先端の確認を足し、検査員に教育する', '品質保証 佐藤', $d('-60 days'), $d('-58 days'), 20);

    // 2. 工程内不良（是正処置の途中・期限切れの処置あり）：ヒケ
    $n2 = $ncr(array('no' => "NC-$y-002", 'kind' => 'inprocess', 'status' => 'act', 'title' => 'ケース部品のボス周りのヒケ（工程内）',
        'found_on' => $d('-30 days'), 'found_by' => '成形 鈴木（巡回検査）', 'place' => '第1成形機（220t）', 'product' => 'KC-2210 ケース（ABS・白）', 'customer' => '', 'qty' => '1シフト 1,800 個中 64 個',
        'description' => '夜勤のシフトで、ボス（ねじ止めの柱）の裏の面にヒケが出た。外観の限度見本を超えるものを 64 個はねた。日勤では出ていない。',
        'containment' => 'その日の夜勤の品を全数選別。保圧時間を 0.5 秒延ばして生産を続けた（暫定）。', 'contain_on' => $d('-29 days'), 'contain_by' => '成形 鈴木',
        'consequence' => '社内で止めた（出荷していない）。', 'root_cause' => '夜勤の立ち上げで、材料の乾燥時間が足りないまま成形を始めていた。乾燥機の運転開始が人の段取りに頼っていた。',
        'similar' => 'ABS を使う KC-2220 も同じ乾燥機を使う。', 'verify_due' => $d('+20 days')));
    $a = $why($n2, null, 1, 'ボスの肉厚の部分が冷えて縮むときに、樹脂の補いが足りなかったから', 'method', 0, 0);
    $b = $why($n2, $a, 2, '保圧が効く前にゲートが固まっていたから', 'machine', 0, 0);
    $why($n2, $b, 3, '夜勤では金型温度が上がりきる前に生産を始めていたから', 'method', 0, 0);
    $c = $why($n2, $a, 2, '材料の水分が多く、計量がばらついていたから', 'material', 0, 10);
    $e = $why($n2, $c, 3, '乾燥機の運転開始が遅れ、乾燥時間（4時間）が足りなかったから', 'method', 0, 0);
    $why($n2, $e, 4, '乾燥機の運転開始が人の段取りに頼っていて、タイマーで決まっていなかったから', 'method', 1, 0);
    $act($n2, '乾燥機に週間タイマーを付け、夜勤の4時間前に運転を始める', '保全 伊藤', $d('-5 days'), '', 0);
    $act($n2, '立ち上げの確認表に「乾燥時間・金型温度」を足す', '成形 鈴木', $d('+7 days'), '', 10);

    // 3. 監査指摘（原因分析の途中）
    $n3 = $ncr(array('no' => "NC-$y-003", 'kind' => 'audit', 'status' => 'analyze', 'title' => '金型の日常点検の記録に抜けがある（内部監査）',
        'found_on' => $d('-12 days'), 'found_by' => '内部監査員 中村', 'place' => '成形課', 'product' => '', 'customer' => '', 'qty' => '点検表 6 冊中 2 冊で、計 9 日分の記入なし',
        'description' => '内部監査で、第1・第3成形機の金型の日常点検表に記入の無い日が計 9 日あった。点検をしたかどうかを確かめられない。', 'reply_due' => $d('+3 days'),
        'containment' => '記入の無い日に使った金型 4 型を点検し、異常の無いことを確かめた。', 'contain_on' => $d('-10 days'), 'contain_by' => '金型 高橋', 'verify_due' => $d('+40 days')));
    $a = $why($n3, null, 1, '段取り替えのある日に点検表を書いていなかったから', 'man', 0, 0);
    $why($n3, $a, 2, '点検表が金型の棚にあり、成形機のそばに無いから', 'env', 0, 0);

    // 4. 受付したばかり：バリ
    $ncr(array('no' => "NC-$y-004", 'kind' => 'claim', 'status' => 'open', 'title' => 'ブラケットのパーティングラインのバリ（顧客から連絡）',
        'found_on' => $d('-1 days'), 'found_by' => '見本精機（架空）購買', 'place' => '第3成形機（450t）', 'product' => 'KB-3300 ブラケット（PA66・GF30）', 'customer' => '見本精機株式会社（架空）', 'qty' => '確認中',
        'description' => '顧客の組立で、ブラケットのパーティングラインのバリが相手部品に当たると連絡があった。現品を取り寄せ中。', 'reply_due' => $d('+6 days')));

    // 5. 効果の確認の途中：シルバーストリーク
    $n5 = $ncr(array('no' => "NC-$y-005", 'kind' => 'supplier', 'status' => 'verify', 'title' => '受入材料（PC）のロットで成形品にシルバーストリーク',
        'found_on' => $d('-40 days'), 'found_by' => '受入検査 小林', 'place' => '受入・第1成形機', 'product' => 'KL-4100 レンズカバー（PC・透明）', 'customer' => '', 'qty' => '試し打ち 50 ショット中 18',
        'description' => '新しい材料ロットで試し打ちをしたところ、表面に銀色のすじ（シルバーストリーク）が出た。前のロットでは出ていない。',
        'containment' => '該当ロットの使用を止めて隔離し、前のロットで生産した。', 'contain_on' => $d('-40 days'), 'contain_by' => '受入検査 小林', 'consequence' => '仕入先に連絡し、材料の水分の測定結果を求めた。',
        'root_cause' => '仕入先の倉庫で袋が破れ、材料が吸湿していた。受入で材料の水分を測っていなかった。', 'similar' => '吸湿しやすい材料（PC・PA66）はほかに 2 銘柄ある。', 'verify_due' => $d('+2 days')));
    $a = $why($n5, null, 1, '成形のときに材料の水分が気化したから', 'material', 0, 0);
    $b = $why($n5, $a, 2, '材料が規定より多く水分を含んでいたから', 'material', 0, 0);
    $c = $why($n5, $b, 3, '仕入先の倉庫で袋が破れて吸湿していたから', 'material', 1, 0);
    $why($n5, $b, 3, '受入で水分を測らず、そのまま乾燥機に入れていたから', 'measure', 1, 10);
    $act($n5, '仕入先に保管と出荷前の袋の確認を求め、回答を得る', '購買 渡辺', $d('-25 days'), $d('-27 days'), 0);
    $act($n5, '吸湿しやすい材料は受入で水分計で測り、記録する', '受入検査 小林', $d('-15 days'), $d('-16 days'), 10);

    // 特性要因図（1件目）
    $fid = kz_exec('INSERT INTO fish (ncr_id, title, note, created_at, updated_at) VALUES (?,?,?,?,?)', array($n1, 'カバー部品 KC-1020 のショートショット', 'なぜなぜ分析の前に、チームで要因を書き出したもの（見本）。', $now, $now));
    $items = array('man' => array(array('段取り替え後の確認の手順を人によって変えていた', 0), array('新人の夜勤', 1)), 'machine' => array(array('温調回路のスケール詰まり', 0), array('リブ側の流量が少ない', 1), array('射出速度のばらつき', 0), array('ノズルヒーターの温度', 0)),
        'material' => array(array('材料のロットによる流れやすさの差', 0), array('再生材の混合比', 0)), 'method' => array(array('金型保全の計画に温調回路の清掃が無い', 0), array('成形条件の設定変更の記録が無い', 0)),
        'measure' => array(array('出荷検査が抜き取り', 0), array('検査基準書にリブ先端の項目が無い', 1), array('金型温度を測る点が1か所だけ', 0)), 'env' => array(array('冬の朝の工場内の温度', 0), array('冷却水の温度', 0)));
    foreach ($items as $cat => $its) foreach ($its as $i => $it) kz_exec('INSERT INTO fish_items (fish_id, cat, text, sub, sort) VALUES (?,?,?,?,?)', array($fid, $cat, $it[0], $it[1], $i * 10));

    // 工程 FMEA
    $fm = kz_exec('INSERT INTO fmea (title, process, team, made_on, rev, note, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?)', array('カバー部品 KC-1020 射出成形工程', '材料乾燥 → 成形 → ゲートカット → 外観検査 → 梱包', '品質保証・成形・金型・生産技術', $d('-90 days'), '第3版', '見本。S・O・D の付け方は社内の評価基準表による。', $now, $now));
    $rows = array(
        array('材料乾燥', '乾燥不足', 'シルバーストリーク・強度低下', 7, '乾燥時間が足りない', 5, '乾燥機の週間タイマー', '外観検査（目視）', 5, '受入で水分を測る', '受入検査 小林', $d('+10 days'), '', null, null, null),
        array('射出成形', '充填不足（ショートショット）', '組立できない・顧客クレーム', 8, '金型温度が低い（温調回路の詰まり）', 3, '温調回路の清掃（3か月ごと）', 'リブ先端の出荷検査', 4, '', '', '', '', null, null, null),
        array('射出成形', 'ヒケ', '外観不良', 5, '保圧不足・乾燥不足', 6, '標準の成形条件', '巡回検査（2時間ごと）', 5, '立ち上げの確認表を見直す', '成形 鈴木', $d('+7 days'), '', null, null, null),
        array('射出成形', 'バリ', '相手部品への干渉・けが', 8, '型締め力の不足・パーティング面の摩耗', 4, '金型の定期点検', '外観検査（目視）', 6, 'パーティング面の摩耗を測る', '金型 高橋', $d('-3 days'), '', null, null, null),
        array('射出成形', '寸法外れ（反り）', '組立できない', 7, '冷却時間の不足', 3, '標準の成形条件', '初物・終物の寸法測定', 3, '', '', '', '', null, null, null),
        array('ゲートカット', 'ゲート残り', '手を切る・外観不良', 9, 'カッターの刃の摩耗', 4, '刃の交換（月1回）', '外観検査（目視）', 5, '刃の交換をショット数で管理する', '生産技術 加藤', $d('-12 days'), $d('-14 days'), 9, 2, 5),
        array('外観検査', '異物の見逃し', '顧客クレーム', 6, '検査場の照度が低い', 4, '照度の点検（年1回）', '—', 7, '', '', '', '', null, null, null),
        array('梱包', '員数違い', '顧客の欠品', 5, '手で数えている', 3, '重量でのダブルチェック', '出荷前の重量確認', 2, '', '', '', '', null, null, null),
    );
    foreach ($rows as $i => $r) kz_exec('INSERT INTO fmea_rows (fmea_id, step, mode, effect, s, cause, o, prevent, detect, d, action, owner, due, done_on, s2, o2, d2, sort) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', array_merge(array($fm), $r, array($i * 10)));

    // 管理図（数値は見本。決まった種から作るので、開くたびに同じ）
    mt_srand(20261221);
    $norm = function (float $mu, float $sd): float { $u1 = max(1e-9, mt_rand() / mt_getrandmax()); $u2 = mt_rand() / mt_getrandmax(); return $mu + $sd * sqrt(-2 * log($u1)) * cos(2 * M_PI * $u2); };
    $c1 = kz_exec('INSERT INTO charts (title, kind, unit, base_n, rules, note, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?)', array('KC-1020 カバー 製品重量', 'xbar_r', 'g', 20, '1,2,3,5,6', '2時間ごとに連続5ショットの重量を電子天びんで測る（見本の値）。初めの20群で管理限界を決め、そのあとを見張る。', $now, $now));
    for ($i = 0; $i < 30; $i++) {
        $mu = $i >= 21 ? 48.418 : 48.40; $vals = array(); for ($j = 0; $j < 5; $j++) $vals[] = round($norm($mu, 0.025), 3);
        kz_exec('INSERT INTO chart_rows (chart_id, seq, label, vals) VALUES (?,?,?,?)', array($c1, $i + 1, date('n/j', strtotime('-' . (7 - (int)floor($i / 4)) . ' days')) . ' ' . (8 + 2 * ($i % 4)) . '時', implode(',', $vals)));
    }
    $c2 = kz_exec('INSERT INTO charts (title, kind, unit, base_n, rules, note, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?)', array('外観検査 不適合品率（全品番）', 'p', '', 0, '1,2', '日ごとの外観検査の数と、不適合品の数（見本の値）。', $now, $now));
    for ($i = 0; $i < 22; $i++) {
        $n = 380 + mt_rand(0, 220); $p = $i === 15 ? 0.045 : 0.014; $dd = 0; for ($k = 0; $k < $n; $k++) if (mt_rand() / mt_getrandmax() < $p) $dd++;
        kz_exec('INSERT INTO chart_rows (chart_id, seq, label, n, d) VALUES (?,?,?,?,?)', array($c2, $i + 1, date('n/j', strtotime('-' . (21 - $i) . ' days')), $n, $dd));
    }

    // 4M変更
    $ch = function (array $v) use ($now) { $v += array('created_at' => $now, 'updated_at' => $now); kz_exec('INSERT INTO changes (' . implode(', ', array_keys($v)) . ') VALUES (' . implode(',', array_fill(0, count($v), '?')) . ')', array_values($v)); };
    $ch(array('no' => "CH-$y-001", 'cat' => 'material', 'status' => 'closed', 'title' => 'PP 材料のグレード変更（同じメーカーの後継品）', 'product' => 'KC-1020 カバー', 'process' => '射出成形', 'reason' => 'メーカーから旧グレードの生産終了の連絡があったため。', 'content' => '旧グレード → 後継グレード（物性表の値は同等とメーカーの資料にある）',
        'requested_by' => '購買 渡辺', 'requested_on' => $d('-60 days'), 'planned_on' => $d('-40 days'), 'approved_by' => '品質保証課長 山本', 'approved_on' => $d('-45 days'), 'applied_on' => $d('-40 days'),
        'first_check' => '寸法（図面の全項目）・外観・重量・リブ先端の充填を確認。すべて規格内。', 'first_on' => $d('-40 days'), 'first_by' => '品質保証 佐藤', 'first_ok' => 1, 'customer_notice' => '見本電機（架空）へ変更申請を出し、承認を得た。'));
    $ch(array('no' => "CH-$y-002", 'cat' => 'machine', 'status' => 'applied', 'title' => 'KB-3300 ブラケット金型のパーティング面の修理', 'product' => 'KB-3300 ブラケット', 'process' => '射出成形', 'reason' => 'パーティング面の摩耗でバリが出やすくなったため。', 'content' => 'パーティング面を肉盛り溶接して仕上げ直す。',
        'requested_by' => '金型 高橋', 'requested_on' => $d('-8 days'), 'planned_on' => $d('-3 days'), 'approved_by' => '品質保証課長 山本', 'approved_on' => $d('-6 days'), 'applied_on' => $d('-2 days')));
    $ch(array('no' => "CH-$y-003", 'cat' => 'man', 'status' => 'request', 'title' => '第3成形機の夜勤の作業者の交代', 'product' => '第3成形機の全品番', 'process' => '射出成形', 'reason' => '人の配置の見直し。', 'content' => '夜勤の担当を 吉田 → 森 に替える（森は成形の教育を受けた記録あり）。',
        'requested_by' => '成形課長 斎藤', 'requested_on' => $d('-2 days'), 'planned_on' => $d('+10 days')));
}
