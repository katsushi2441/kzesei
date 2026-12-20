<?php
/** デモ（https://proto.exbridge.jp/kzesei/）の設定。訪問者ごとに別の見本データを作り、2日で消す。 */
define('KZ_ORG_NAME', 'くらげ樹脂工業（デモ・架空）');
define('KZ_DEMO', true);
// デモの AI は gemma4（当社サーバーの共通の中継 :18343 経由）。
define('KZ_AI_PROVIDER', 'local');
define('KZ_AI_URL', 'http://exbridge.ddns.net:18343/v1/chat/completions');
define('KZ_AI_MODEL', 'gemma4:12b-it-qat');
