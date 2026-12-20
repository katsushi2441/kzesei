#!/usr/bin/env bash
# 手元で画面を試す: tests/serve_local.sh ポート [demo]
# ポートは決める前に ss -ltn で空きを確かめる（18300番台→18400番台の空きの最若番号）。常駐させない（試験が終わったら止める）。
# AI の下書きを試すときは KZ_TEST_AI に設定の行を入れて起動する（例 KZ_TEST_AI="define('KZ_AI_PROVIDER','local');define('KZ_AI_URL','http://192.168.0.3:11434/v1/chat/completions');define('KZ_AI_MODEL','gemma4:12b-it-qat');"）。
# outputs/local/ に public の写し（シンボリックリンク）と試験用の設定を置いて php -S で開く。データは outputs/local/kzesei_data（demo のときは outputs/local_demo/）
set -euo pipefail
cd "$(dirname "$0")/.."
port=${1:?ポート}; d=outputs/local${2:+_$2}; mkdir -p "$d"
for f in kzesei.php kzesei_tools.php kzesei_calc.php kzesei-mascot.png; do ln -sf "$PWD/public/$f" "$d/$f"; done
ln -sfn "$PWD/demo/demo_seed" "$d/demo_seed"
ln -sf "$PWD/demo/index.php" "$d/index.php"
[ -f demo/kzesei-ogp.png ] && ln -sf "$PWD/demo/kzesei-ogp.png" "$d/kzesei-ogp.png"
if [ "${2:-}" = demo ]; then
  printf "<?php\ndefine('KZ_DEMO', true);\ndefine('KZ_ORG_NAME', 'くらげ樹脂工業（デモ・架空）');\n%s\n" "${KZ_TEST_AI:-}" > "$d/kzesei_config.php"
else
  printf "<?php\ndefine('KZ_API_TOKEN', 'testtoken123');\ndefine('KZ_PASS', 'localtest');\ndefine('KZ_ORG_NAME', '試験工業株式会社');\n%s\n" "${KZ_TEST_AI:-}" > "$d/kzesei_config.php"
fi
exec php -d upload_max_filesize=8M -d post_max_size=16M -S 127.0.0.1:$port -t "$d"
