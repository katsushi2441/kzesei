<?php
// デモのトップ：Kurage 是正処置・なぜなぜ分析台帳 の説明。台帳の画面は kzesei.php
$url = 'https://proto.exbridge.jp/kzesei/';
$kapp = '';   // kappstore の商品ID（出品したら入れる）
$title = 'なぜなぜ分析と是正処置報告書の台帳システム｜特性要因図・FMEA・管理図・4M変更（Kurage 是正処置・なぜなぜ分析台帳）';
$desc = '製造業の品質保証・ISO 9001 の事務局のための台帳システムのデモです。不適合（顧客クレーム・工程内不良・監査指摘）の受付から、応急処置、なぜなぜ分析（5段・枝分かれ・根本原因の印）、是正処置と期限、効果の確認までを記録し、是正処置報告書（8D 形式も）を印刷。特性要因図（魚の骨）、工程 FMEA の RPN、X̄-R 管理図・p 管理図の異常判定、4M変更の記録まで。';
$share = '【Kurage 是正処置・なぜなぜ分析台帳】不適合の受付からなぜなぜ分析・是正処置・効果の確認までを1つの台帳に。特性要因図・FMEA・管理図・4M変更・是正処置報告書（8D 形式も）の印刷。';
$faq = array(
    array('なぜなぜ分析は何段まで書けますか？', '1つの不適合について「なぜ」を5段まで重ねられます。1つのなぜの下に、いくつも枝分かれさせられます。対策を打つ先のなぜに「根本原因」の印を付けると、根本原因までの道筋が是正処置報告書と特性要因図に出ます。'),
    array('是正処置報告書は ISO 9001 の記録に使えますか？', '報告書の項目は、ISO 9001:2015 の 10.2（不適合及び是正処置）が求める流れ（不適合への処置・原因の分析・類似の不適合の有無・処置・有効性のレビュー・リスク及び機会の更新・品質マネジメントシステムの変更）と、10.2.2 で残すことになっている記録（不適合の性質とその後にとった処置、是正処置の結果）に合わせています。記録として足りるかどうかは、自社の手順と審査で確かめてください。'),
    array('8D レポートの形でも出せますか？', '同じ記録から、D0（準備・緊急対応）〜D8（チームへの労い）の形の 8D レポートも印刷できます。チームや流出の原因（escape point）など、8D で使う欄もあります。'),
    array('管理図の異常判定はどのルールを使いますか？', 'JIS Z 9020-2（管理図－第2部：シューハート管理図）の附属書 B に載っている8つのルール（管理限界の外、連続する9点が片側、連続する6点が増加・減少、14点が交互、3点中2点が2シグマの外、5点中4点が1シグマの外、15点が1シグマの内、8点が1シグマの外）から、管理図ごとに選べます。規格では、量産で工程を維持する段階ではいくつも併用しないほうがよいとしているので、初めは管理限界の外と連・傾向の3つにしてあります。'),
    array('管理図の係数はどこから取っていますか？', 'X̄-R 管理図の係数 A2・D3・D4（群の大きさ 2〜10）は NIST/SEMATECH e-Handbook of Statistical Methods の表の値で、JIS Z 9020-2 の表 2 とも突き合わせています。p 管理図は群ごとの大きさで管理限界を計算し、下側が負になる群は示しません。'),
    array('FMEA の AP（処置優先度）は使えますか？', 'いまは RPN（S×O×D）と、S の大きさで目立たせる方法だけです。AP の判定表は確かめられる公開の資料が無いため入れていません。目立たせる RPN と S のしきい値は、社内の基準に合わせて設定で変えます。'),
    array('AI は何をしますか？', '設定したときだけ、不適合の説明から「なぜ」の候補と、現場での確かめ方を出します。採るかどうかは人が選び、選んだものにも「AI の候補から」の印が残ります。社内のローカル LLM（OpenAI 互換の API）と Claude API のどちらにもつなげます。AI を使わなくても、すべての機能が動きます。'),
    array('データはどこに置かれますか？', '自社のサーバーやレンタルサーバーに置いた PHP と SQLite のファイルに入ります。外部のクラウドサービスへは送りません（AI を社外のサービスにつないだときは、なぜの候補を出すために不適合の記録の一部が送られます）。'),
);
$ld = array('@context' => 'https://schema.org', '@graph' => array(
    array('@type' => 'WebPage', 'name' => $title, 'url' => $url, 'description' => $desc, 'inLanguage' => 'ja'),
    array('@type' => 'SoftwareApplication', 'name' => 'Kurage 是正処置・なぜなぜ分析台帳', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web（PHP）',
          'url' => $url, 'image' => $url . 'kzesei-ogp.png', 'description' => $desc, 'publisher' => array('@type' => 'Organization', 'name' => '株式会社エクスブリッジ', 'url' => 'https://exbridge.jp/')),
    array('@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => array('@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => array('@type' => 'Answer', 'text' => $q[1])), $faq)),
    array('@type' => 'BreadcrumbList', 'itemListElement' => array(
        array('@type' => 'ListItem', 'position' => 1, 'name' => 'デモ一覧', 'item' => 'https://proto.exbridge.jp/'),
        array('@type' => 'ListItem', 'position' => 2, 'name' => 'Kurage 是正処置・なぜなぜ分析台帳', 'item' => $url))),
));
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?><!doctype html>
<html lang="ja"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<link rel="canonical" href="<?= e($url) ?>">
<meta name="robots" content="index,follow,max-image-preview:large">
<meta name="color-scheme" content="light only">
<meta property="og:type" content="website"><meta property="og:site_name" content="株式会社エクスブリッジ">
<meta property="og:title" content="<?= e($title) ?>"><meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:url" content="<?= e($url) ?>"><meta property="og:image" content="<?= e($url) ?>kzesei-ogp.png"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:locale" content="ja_JP">
<meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="<?= e($url) ?>kzesei-ogp.png">
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<style>
:root{--b:#0f766e;--bd:#0b524c;--ink:#16201f;--mut:#5d6866;--line:#dde6e4;--paper:#f5f9f8}
*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}
body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",sans-serif;line-height:1.8}
img{max-width:100%;height:auto}a{color:var(--bd)}
.wrap{width:min(1060px,calc(100% - 32px));margin:0 auto}
header{background:#fff;border-bottom:1px solid var(--line)}
header .wrap{display:flex;align-items:center;gap:10px;padding:12px 0}
header a.brand{display:flex;align-items:center;gap:9px;color:var(--ink);text-decoration:none;font-weight:900}
.brand-mark{width:32px;height:32px;object-fit:contain}
.hero{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,.8fr);gap:28px;align-items:center;padding:36px 0 18px}
.hero>*{min-width:0}
.eyebrow{display:inline-block;background:#e3f3f0;color:var(--bd);border-radius:99px;padding:4px 12px;font-size:12.5px;font-weight:900}
h1{font-size:clamp(25px,5.4vw,40px);line-height:1.35;margin:12px 0}
.lead{color:var(--mut);font-size:16.5px;margin:0 0 14px}
.mascot{width:240px;height:auto;object-fit:contain;justify-self:center}
.btns{display:flex;gap:10px;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;gap:6px;background:var(--b);color:#fff;font-weight:900;text-decoration:none;padding:13px 24px;border-radius:999px;border:0;font-size:16px;font-family:inherit;cursor:pointer}
.btn.ghost{background:#fff;color:var(--bd);border:1.5px solid var(--b)}
.pshare{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0 0 18px}
.pshare .btn{padding:7px 15px;font-size:13.5px;background:#fff;color:var(--ink);border:1.5px solid #c5d1ce}
.pshare .btn.xb{background:#16201f;color:#fff;border-color:#16201f}.pshare .ok{font-size:13px;color:var(--bd);font-weight:800}
.hint{font-size:13px;color:var(--mut);margin-top:8px}
section{padding:22px 0}
h2{font-size:23px;margin:0 0 12px}
h3{font-size:17px;margin:0 0 6px}
.grid3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:18px 20px;box-shadow:0 1px 2px rgba(22,32,31,.04);min-width:0}
.card p{margin:0;font-size:15px;color:#2c3634}
.tag{display:inline-block;font-size:12px;font-weight:900;color:var(--bd);background:#e3f3f0;border-radius:99px;padding:2px 10px;margin-bottom:8px}
.rule{border-left:6px solid var(--b)}
.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch}
table{border-collapse:collapse;width:100%;font-size:14.5px;background:#fff}th,td{border:1px solid var(--line);padding:8px 10px;text-align:left;vertical-align:top}th{background:#eef5f3}
.steps{counter-reset:s;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.steps .card::before{counter-increment:s;content:counter(s);display:inline-flex;width:30px;height:30px;border-radius:50%;background:var(--b);color:#fff;font-weight:900;align-items:center;justify-content:center;margin-bottom:8px}
details{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px 16px;margin:0 0 10px}
summary{font-weight:800;cursor:pointer}details p{margin:8px 0 0;color:#2c3634}
footer{padding:26px 0 36px;text-align:center;font-size:13px;color:var(--mut)}footer a{color:var(--mut)}
[hidden]{display:none!important}
@media(max-width:760px){.hero,.grid3,.grid2,.steps{grid-template-columns:minmax(0,1fr)}.mascot{width:170px}}
</style><script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script></head><body>
<header><div class="wrap"><a class="brand" href="./"><img class="brand-mark" src="https://exbridge.jp/images/logo-mark-128.png" width="32" height="32" alt="株式会社エクスブリッジ">Kurage 是正処置・なぜなぜ分析台帳</a></div></header>
<main class="wrap">
<div class="hero">
  <div>
    <span class="eyebrow">製造業の品質保証・ISO 9001 の事務局に</span>
    <h1>なぜなぜ分析から是正処置報告書まで、不適合の記録をひとつの台帳で。</h1>
    <p class="lead">顧客クレーム・工程内不良・監査指摘を受け付けて、応急処置、なぜなぜ分析、是正処置の担当と期限、効果の確認までを順に記録します。是正処置報告書（8D 形式も）、特性要因図、工程 FMEA、管理図、4M変更の記録を同じ台帳で扱います。</p>
    <div class="pshare">
      <a class="btn xb" target="_blank" rel="noopener" href="https://x.com/intent/post?<?= e(http_build_query(array('text' => $share, 'url' => $url . '#ref=x-share-kzesei'))) ?>">𝕏 Xで共有</a>
      <button class="btn cp" type="button" data-copy="<?= e($share . "\n" . $url . '#ref=copy-kzesei') ?>">紹介文とURLをコピー</button>
      <span class="ok" hidden>コピーしました</span>
    </div>
    <div class="btns"><a class="btn" href="kzesei.php">デモを開く</a></div>
    <p class="hint">デモには、架空の樹脂成形の部品メーカーの見本（不適合5件・特性要因図・工程 FMEA・管理図2つ・4M変更3件）が入っています。不適合を足したり、なぜなぜ分析や管理図を試したりできます（あなた専用で、2日で消えます）。</p>
  </div>
  <img class="mascot" src="https://kurage.exbridge.jp/images/kurage-mascot-cutout.png" width="240" height="240" alt="Kurage のマスコット">
</div>

<section><h2>できること</h2><div class="grid3">
  <div class="card"><span class="tag">不適合の受付</span><h3>受付から終わりまで、かんばんで</h3><p>受付 → 応急処置 → 原因分析 → 是正処置 → 効果の確認 → 終わり。状態ごとのかんばんと、期限を過ぎた処置・効果の確認・回答期限の一覧で追います。</p></div>
  <div class="card"><span class="tag">なぜなぜ分析</span><h3>5段まで・枝分かれ・根本原因の印</h3><p>なぜを重ね、枝分かれさせ、4M（人・機械・材料・方法）と測定・環境で分類します。根本原因の印を付けたなぜまでの道筋が報告書に出ます。</p></div>
  <div class="card"><span class="tag">是正処置報告書</span><h3>ISO 9001 の 10.2 に合わせた項目・8D 形式</h3><p>不適合の内容、修正、原因、類似の不適合、是正処置、有効性のレビュー、水平展開、QMS の変更を1枚に。同じ記録から 8D レポートも印刷します。</p></div>
  <div class="card"><span class="tag">特性要因図</span><h3>魚の骨を画面で作って印刷</h3><p>人・機械・材料・方法・測定・環境の大骨に要因と小骨を書くと、SVG の図になります。なぜなぜ分析で分類したなぜを取り込めます。</p></div>
  <div class="card"><span class="tag">工程 FMEA・管理図</span><h3>RPN と、X̄-R・p 管理図の異常判定</h3><p>故障モード・影響・原因・管理と S・O・D から RPN を出し、高い行を目立たせます（CSV 入出力）。管理図は CSV の測定値から描き、管理限界の外と連・傾向に印を付けます。</p></div>
  <div class="card"><span class="tag">4M変更・AI</span><h3>変更の届出と初物確認、なぜの候補</h3><p>人・機械・材料・方法の変更の理由・承認・初物確認・顧客への連絡を記録します。AI（任意）は不適合の説明からなぜの候補を出し、採るかどうかは人が決めます。</p></div>
</div></section>

<section><h2>ISO 9001:2015 の 10.2 と、報告書の項目</h2>
<div class="scroll-x"><table><tr><th>10.2 が求める流れ（要旨）</th><th>この台帳の欄</th></tr>
<tr><td>不適合に処置する（管理し修正する・結果に対処する）</td><td>応急処置（修正）・結果への対処</td></tr>
<tr><td>原因を除く処置が要るかを評価する（レビューと分析・原因の明確化・類似の不適合の有無）</td><td>なぜなぜ分析・根本原因・流出の原因・類似の不適合</td></tr>
<tr><td>必要な処置をとる</td><td>是正処置（担当・期限・済んだ日）</td></tr>
<tr><td>とった是正処置の有効性をレビューする</td><td>効果の確認（日・人・結果）</td></tr>
<tr><td>必要なら、リスク及び機会を更新し、品質マネジメントシステムを変更する</td><td>リスク及び機会の更新・QMS の変更・水平展開</td></tr>
<tr><td>10.2.2：不適合の性質とその後の処置、是正処置の結果を記録として残す</td><td>是正処置報告書の印刷・CSV</td></tr>
</table></div>
<p class="hint">規格の本文ではなく、項目の要旨です。記録として足りるかどうかは、自社の手順と審査で確かめてください。</p>
</section>

<section><h2>使い方</h2><div class="steps">
  <div class="card"><h3>不適合を受け付ける</h3><p>現象と数量、応急処置を書きます。回答期限があれば入れておくと、期限の一覧に出ます。</p></div>
  <div class="card"><h3>なぜなぜ分析と是正処置</h3><p>なぜを重ねて根本原因に印を付け、是正処置に担当と期限を入れます。必要なら特性要因図や FMEA も見直します。</p></div>
  <div class="card"><h3>効果を確かめて報告書に</h3><p>確かめた期間・数と結果、水平展開を書いて終わりにし、是正処置報告書（8D 形式も）を印刷します。</p></div>
</div></section>

<section><h2>できないこと</h2><div class="grid2">
  <div class="card rule"><h3>原因を決めるのは人です</h3><p>根本原因や処置の良し悪しを、システムが判定することはありません。AI の候補も仮説で、現場・現物で確かめたものだけを残します。管理図の印は、原因を調べるきっかけです。</p></div>
  <div class="card rule"><h3>FMEA の AP と評価基準表は入れていません</h3><p>RPN と S のしきい値で目立たせます。S・O・D の付け方（評価基準表）は、会社や顧客の基準を使ってください。</p></div>
</div></section>

<section><h2>よくあるご質問</h2>
<?php foreach ($faq as $q): ?><details><summary><?= e($q[0]) ?></summary><p><?= e($q[1]) ?></p></details>
<?php endforeach; ?>
</section>

<section><div class="card" style="text-align:center"><h2 style="margin-bottom:6px">自社で使いたい方へ</h2>
<p>PHP が動く社内のサーバーやレンタルサーバーに置いて使うシステムです。いまの不適合の記録（Excel など）の取り込み、自社の報告書の書式に合わせた印刷、設置までご相談いただけます。</p>
<p class="btns" style="justify-content:center;margin-top:12px"><?php if ($kapp !== ''): ?><a class="btn" href="https://kappstore.exbridge.jp/app.php?id=<?= e($kapp) ?>#ref=kzesei-demo">導入版を見る</a><?php endif; ?><a class="btn ghost" href="https://exbridge.jp/contact.php?ref=kzesei-demo&amp;subject=<?= rawurlencode('「Kurage 是正処置・なぜなぜ分析台帳」の導入について') ?>#form">導入について相談する</a></p></div></section>
</main>
<footer><a href="https://proto.exbridge.jp/">デモ一覧</a>　｜　<a href="https://exbridge.jp/">株式会社エクスブリッジ</a>
<p style="margin:6px 0">これはデモです。デモの会社・顧客・製品・数値は架空の見本です。</p><script src="https://kurage.exbridge.jp/partner-bar.js" defer></script></footer>
<script>document.querySelectorAll("[data-copy]").forEach(function(b){b.onclick=function(){var t=b.dataset.copy,ok=b.parentNode.querySelector(".ok");function done(){if(ok){ok.hidden=false;setTimeout(function(){ok.hidden=true},2500)}}
if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t).then(done)}else{var a=document.createElement("textarea");a.value=t;document.body.appendChild(a);a.select();document.execCommand("copy");a.remove();done()}}});</script>
</body></html>
