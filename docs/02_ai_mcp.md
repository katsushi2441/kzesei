# AI のつなぎ方

AI には2つの使い方がある。どちらも設定しなければ動かない（閉じている）。AI が無くても、台帳・なぜなぜ分析・報告書・特性要因図・FMEA・管理図・4M変更・印刷・CSV はすべて動く。

## 1. なぜの候補（なぜなぜ分析の画面のボタン）

なぜなぜ分析の画面で「AI になぜ1の候補を出させる」か、なぜの横の「AI の候補」を押すと、不適合の記録（区分・件名・品番・工程・数量・現象・応急処置）と、そこまでのなぜの道筋を AI に送り、次の段のなぜの候補を3〜6個と、それぞれの現場での確かめ方を出させる。
候補は保存されない。人が選んで「選んだものを足す」を押したものだけが、なぜとして入る（「AI の候補から」の印が残る）。

AI への指示（`kz_ai_whys()`）:
- 互いに違う方向の原因にする。人を責める言い方で終わらせず、仕組み・条件・手順の言葉で書く
- 記録に書いていない事実を事実として書かない。候補は仮説なので、確かめ方を添える
- 分類（人・機械・材料・方法・測定・環境）を付ける

### 社内のローカル LLM（記録を社外に出さない）

OpenAI 互換の chat/completions の URL を書く。

```php
define('KZ_AI_PROVIDER', 'local');
define('KZ_AI_URL', 'http://192.168.0.10:11434/v1/chat/completions');   // Ollama の例
define('KZ_AI_KEY', '');                                               // 要るときだけ
define('KZ_AI_MODEL', 'gemma3:12b');
```

モデル名が `gemma4` で始まるときは、考える途中の文で答えが切れないように `think: false` を付けて送る。

### Claude API

```php
define('KZ_AI_PROVIDER', 'claude');
define('KZ_AI_KEY', 'sk-ant-...');          // Anthropic の API キー
define('KZ_AI_MODEL', 'claude-opus-5-5');   // 空なら claude-opus-5-5
```

- `https://api.anthropic.com/v1/messages` に `anthropic-version: 2026-10-21` で送る（この版では `temperature` を送らない）。`output_config.effort` は `low`
- 安全のための判定で答えが返らなかったときに別のモデルで答え直す `fallbacks: "default"`（ベータ `server-side-fallback-2026-07-01`）を付けている。それでも `refusal` のときは画面にそう出す
- 不適合の記録の一部（上に書いた欄）が Anthropic に送られる。社外に出せない記録ではローカル LLM を使う

## 2. Claude などから台帳を読む（MCP）

サーバーの `kzesei.php?api=mcp` が AI の窓口。手元の PC に置く `kzesei_mcp.php`（MCP のブリッジ）が、Claude Code・Claude Desktop・Codex などをこの窓口につなぐ。
AI は読むだけで、不適合・処置・FMEA・管理図・4M変更の登録や変更はできない。

### サーバー側

`kzesei_config.php` に合言葉を入れる（空なら窓口は閉じている。デモでは常に閉じている）。

```php
define('KZ_API_TOKEN', '（php -r "echo bin2hex(random_bytes(32));" で作った文字列）');
```

合言葉の間違いが 10 分に 10 回続くと、その IP からはしばらく止める。

### 手元の PC（Claude Code の例）

```sh
claude mcp add kzesei \
  -e KZESEI_URL=https://example.co.jp/zesei/kzesei.php \
  -e KZESEI_TOKEN=（サーバーに入れた合言葉） \
  -- php /path/to/kzesei_mcp.php
```

URL は https にする（合言葉が平文で流れるため。手元の試験の 127.0.0.1 だけは http でよい）。

### 窓口

| 名前 | 中身 |
|---|---|
| `kz_ncrs` | 不適合の一覧（状態・語で絞れる） |
| `kz_ncr` | 不適合1件：現象・応急処置・なぜの木・根本原因までの道筋・是正処置・効果の確認・水平展開 |
| `kz_overdue` | 期限が過ぎた・近い是正処置、効果の確認、回答期限、4M変更で確かめること |
| `kz_fmea_high` | RPN か S がしきい値以上で、処置が済んでいない FMEA の行 |
| `kz_spc_signals` | 管理図ごとの管理限界と、印の付いた点 |
| `kz_changes` | 4M変更の届出と記録 |

### 窓口を直接呼ぶ

```sh
curl -s -X POST 'https://example.co.jp/zesei/kzesei.php?api=mcp' \
  -H 'Content-Type: application/json' -H 'X-KZESEI-Token: （合言葉）' \
  -d '{"cmd":"overdue","args":{}}'
```
