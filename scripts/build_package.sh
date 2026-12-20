#!/usr/bin/env bash
# 配布用の zip を作る（設定の見本・説明書つき。合言葉・データ・デモの設定と見本は入れない）
set -euo pipefail
cd "$(dirname "$0")/.."
out=outputs/kurage-zesei.zip; tmp=$(mktemp -d); d="$tmp/kurage-zesei"
mkdir -p "$d/docs"
cp public/kzesei.php public/kzesei_tools.php public/kzesei_calc.php public/kzesei_mcp.php public/kzesei_config.php.example public/kzesei-mascot.png public/.htaccess README.md LICENSE "$d/"
cp data/NOTICE.md "$d/NOTICE.md"
cp docs/01_setup.md docs/02_ai_mcp.md docs/03_hinshitsu.md "$d/docs/"
for f in kzesei.php kzesei_tools.php kzesei_calc.php kzesei_mcp.php; do php -l "$d/$f" >/dev/null; done
[ ! -e "$d/kzesei_config.php" ] && [ ! -e "$d/kzesei_data" ] && [ ! -e "$d/demo_seed" ] || { echo "設定かデータが混ざった。止める" >&2; exit 1; }
if grep -rqE 'sk-ant-[A-Za-z0-9_-]{20}|sk-[A-Za-z0-9]{20}|KZ_API_TOKEN'"'"', *'"'"'[0-9a-f]{16}' "$d"; then echo "鍵らしい文字がある。止める" >&2; exit 1; fi
rm -f "$out"; (cd "$tmp" && zip -qr - kurage-zesei) > "$out"; rm -rf "$tmp"
unzip -l "$out" | tail -3
