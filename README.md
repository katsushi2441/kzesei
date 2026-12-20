# Kurage 是正処置・なぜなぜ分析台帳（kzesei）

製造業の品質保証・ISO 9001 の事務局のための台帳。不適合（顧客クレーム・工程内不良・監査指摘）を受け付け、応急処置 → なぜなぜ分析 → 是正処置 → 効果の確認 → 終わり、を記録して、是正処置報告書（8D 形式も）を印刷する。特性要因図（魚の骨）・工程 FMEA・管理図（X̄-R・p）・4M変更の記録を同じ台帳で扱う。

原因を決め、処置を選ぶのは人。システムは記録・計算・印刷をし、AI の下書き（任意）はなぜの候補を出すだけ。

- MIT License / 株式会社エクスブリッジ
- デモ: https://proto.exbridge.jp/kzesei/
- 導入版（kappstore）: https://kappstore.exbridge.jp/app.php?id=ff4c2af55efb428a
- デモ: https://proto.exbridge.jp/kzesei/
- 置き方: [docs/01_setup.md](docs/01_setup.md)
- AI（なぜの候補・Claude などから読む MCP）: [docs/02_ai_mcp.md](docs/02_ai_mcp.md)
- 計算と書式の決まり: [docs/03_hinshitsu.md](docs/03_hinshitsu.md)（出どころ: [data/NOTICE.md](data/NOTICE.md)）

## できること

- 不適合の受付：区分・件名・発生日・発見した人・品番・工程・顧客・数量・現象・回答期限。番号は NC-年-連番
- 状態のかんばん（受付・応急処置・原因分析・是正処置・効果の確認・終わり）と、期限の一覧（是正処置・効果の確認・回答期限・4M変更）。印刷と CSV
- 応急処置（修正）と結果への対処
- なぜなぜ分析：なぜを5段まで、枝分かれ可。分類（人・機械・材料・方法・測定・環境）と根本原因の印。根本原因までの道筋を報告書に出す
- 是正処置：内容・担当・期限・済んだ日
- 効果の確認：予定日・確認した日と人・効果の有無・結果・水平展開・リスク及び機会の更新・QMS の変更
- 是正処置報告書の印刷：ISO 9001:2015 の 10.2 に合わせた項目の書式と、8D（D0〜D8）の書式
- 特性要因図：6つの大骨に要因と小骨を書き、SVG で描いて印刷。なぜなぜ分析から取り込む
- 工程 FMEA：故障モード・影響・原因・予防と検出の管理・S/O/D・RPN・処置・処置後の S/O/D。CSV の入出力（Shift_JIS も読む）・印刷（A4 横）
- 管理図：CSV の測定値から X̄-R 管理図（n = 2〜10）と p 管理図（群の大きさが違ってもよい）を SVG で描く。管理限界の外と、JIS Z 9020-2 の附属書 B の8つの異常判定ルールのうち選んだものに印
- 4M変更：分類・理由・内容・申請・承認・実施日・初物確認・顧客への連絡。予定を過ぎた・初物確認が無いものを一覧に。印刷
- AI の下書き（任意）：なぜの候補と確かめ方。社内のローカル LLM（OpenAI 互換）か Claude API。採るのは人
- AI（MCP）の窓口：不適合・期限・FMEA の高い行・管理図の印・4M変更を読む（読むだけ）

## できないこと

- 根本原因・処置の良し悪し・工程の異常を判定しない（管理図の印は調べるきっかけ）
- FMEA の AP（処置優先度）と S・O・D の評価基準表は入れていない（確かめられる公開の資料が無いため。data/NOTICE.md）
- 管理図は X̄-R（n = 2〜10）と p だけ（係数を確かめた範囲）
- 規格の本文は同梱していない。報告書の項目は要旨

## 置き方（要約）

必要: PHP 8.1 以上・PDO SQLite・mbstring（AI を使うときは curl）。データベースサーバーは不要。

1. `public/` の中身（`kzesei.php`・`kzesei_tools.php`・`kzesei_calc.php`・`kzesei-mascot.png`・`.htaccess`）をサーバーに置く
2. `kzesei_config.php.example` を `kzesei_config.php` という名前で同じ場所に置き、会社名と合言葉を書く
3. `kzesei.php` を開いて合言葉で入る

データは `kzesei_data/`（SQLite）に入る。初回に `.htaccess`（外から読めない設定）を自動で置く。

## 中身

| 場所 | 内容 |
|---|---|
| `public/kzesei.php` | 画面（不適合・なぜなぜ分析・報告書・期限・設定・CSV・AI の窓口） |
| `public/kzesei_tools.php` | 特性要因図・FMEA・管理図・4M変更の画面 |
| `public/kzesei_calc.php` | 計算（管理図の係数と限界・異常判定のルール・RPN・CSV の読み取り） |
| `public/kzesei_mcp.php` | 手元の PC に置く MCP のブリッジ |
| `demo/` | デモ（proto.exbridge.jp）の説明ページ・設定・架空の会社の見本 |
| `tests/` | 計算と台帳の試験（`logic_cli.php`）・手元で画面を開く（`serve_local.sh`）・通しの試験（`e2e.py`） |
| `scripts/` | 配布用の zip（`build_package.sh`） |
| `data/NOTICE.md` | 係数・規則・書式の出どころ |

## 試験

```sh
php tests/logic_cli.php                                  # 計算（手計算と照合）と台帳
tests/serve_local.sh 18402 demo &                        # ポートは ss -ltn で空きを確かめてから
tests/serve_local.sh 18403 &
/usr/bin/python3 tests/e2e.py http://127.0.0.1:18402/kzesei.php --plain http://127.0.0.1:18403/kzesei.php
```
