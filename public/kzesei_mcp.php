<?php
/**
 * Kurage 是正処置・なぜなぜ分析台帳 — MCP サーバー（手元の PC に置くブリッジ・1ファイル・依存ライブラリなし）。
 *
 * サーバーに置いた kzesei.php の AI の窓口（?api=mcp）を、HTTPS 越しに Claude Code / Claude Desktop / Codex などの AI につなぐ。
 * AI は読むだけ：不適合の一覧と中身（なぜなぜ分析・是正処置・効果の確認）、期限の一覧、FMEA の高い行、管理図の印、4M変更。
 * 不適合・処置・FMEA・管理図の登録や変更はできない（決めるのは人）。
 *
 * サーバー側の準備: kzesei_config.php に合言葉を入れる（未定義・空なら窓口は閉じている）
 *   define('KZ_API_TOKEN', '（php -r "echo bin2hex(random_bytes(32));" で作った文字列）');
 *
 * 手元の PC での登録（Claude Code）:
 *   claude mcp add kzesei \
 *     -e KZESEI_URL=https://example.co.jp/zesei/kzesei.php \
 *     -e KZESEI_TOKEN=（サーバーに入れた合言葉） \
 *     -- php /path/to/kzesei_mcp.php
 *
 * プロトコル: MCP stdio transport（JSON-RPC 2.0・1行1メッセージ）。
 * MIT License / (c) 株式会社エクスブリッジ
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$URL = getenv('KZESEI_URL') ?: '';
$TOKEN = getenv('KZESEI_TOKEN') ?: '';

if ($URL === '' || $TOKEN === '') {
    fwrite(STDERR, "KZESEI_URL と KZESEI_TOKEN を環境変数で渡してください。\n例: claude mcp add kzesei -e KZESEI_URL=https://example.co.jp/zesei/kzesei.php -e KZESEI_TOKEN=xxxx -- php " . __FILE__ . "\n");
    exit(1);
}
if (stripos($URL, 'https://') !== 0 && stripos($URL, 'http://127.0.0.1') !== 0 && stripos($URL, 'http://localhost') !== 0) {
    fwrite(STDERR, "KZESEI_URL は https:// で指定してください（合言葉が平文で流れるため）。\n");
    exit(1);
}

function kz_api(string $cmd, array $args): array
{
    $ch = curl_init($GLOBALS['URL'] . (strpos($GLOBALS['URL'], '?') === false ? '?' : '&') . 'api=mcp');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['cmd' => $cmd, 'args' => $args], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-KZESEI-Token: ' . $GLOBALS['TOKEN']],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($body === false) { return [false, 'サーバーにつながりません: ' . $err]; }
    $j = json_decode((string)$body, true);
    if (!is_array($j)) { return [false, 'API の応答が JSON ではありません（HTTP ' . $code . '）。KZESEI_URL が kzesei.php を指しているか確かめてください。']; }
    if (empty($j['ok'])) { return [false, (string)($j['error'] ?? 'エラー（HTTP ' . $code . '）')]; }
    return [true, json_encode($j['result'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)];
}

$S = fn(array $props, array $req = []) => ['type' => 'object', 'properties' => $props ?: new stdClass(), 'required' => $req];
$str = fn(string $d) => ['type' => 'string', 'description' => $d];
$int = fn(string $d) => ['type' => 'integer', 'description' => $d];
$TOOLS = [
    ['name' => 'kz_ncrs', 'description' => '不適合（顧客クレーム・工程内不良・監査指摘など）の一覧。番号・区分・状態（受付／応急処置／原因分析／是正処置／効果の確認／終わり）・件名・発生日・品番・顧客・回答期限・効果の確認の予定日。', 'inputSchema' => $S(['status' => $str('状態で絞る（受付・応急処置・原因分析・是正処置・効果の確認・終わり。省略ですべて）'), 'q' => $str('件名・番号・品番・顧客・現象の一部')])],
    ['name' => 'kz_ncr', 'description' => '不適合1件の中身：現象・応急処置・結果への対処・なぜなぜ分析（なぜの木・分類・根本原因の印・AI の候補から足したか）・根本原因までの道筋・流出の原因・類似の不適合・是正処置（担当・期限・済んだ日）・効果の確認・水平展開・QMS の変更。', 'inputSchema' => $S(['id' => $int('不適合の ID（kz_ncrs の id）'), 'no' => $str('または番号（NC-2026-001 など）')])],
    ['name' => 'kz_overdue', 'description' => '期限の一覧：期限が過ぎた・近い是正処置、効果の確認の予定日が過ぎた・近い不適合、回答期限が過ぎた・近い不適合、4M変更で確かめること（予定日を過ぎた・初物確認が無いなど）。', 'inputSchema' => $S([])],
    ['name' => 'kz_fmea_high', 'description' => '工程 FMEA で、RPN（S×O×D）か S（影響度）が利用者の決めたしきい値以上で、処置が済んでいない行（RPN の大きい順）。', 'inputSchema' => $S([])],
    ['name' => 'kz_spc_signals', 'description' => '管理図（X̄-R・p）ごとの管理限界と、管理限界の外・異常判定のルール（JIS Z 9020-2 の附属書 B の8つのうち選んだもの）に当てはまった点。', 'inputSchema' => $S([])],
    ['name' => 'kz_changes', 'description' => '4M変更（人・機械・材料・方法・測定・環境）の届出と記録：理由・内容・予定日・実施日・初物確認・承認。', 'inputSchema' => $S([])],
];
$MAP = ['kz_ncrs' => 'ncrs', 'kz_ncr' => 'ncr', 'kz_overdue' => 'overdue', 'kz_fmea_high' => 'fmea_high', 'kz_spc_signals' => 'spc_signals', 'kz_changes' => 'changes'];

function reply($id, array $result): void { fwrite(STDOUT, json_encode(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result], JSON_UNESCAPED_UNICODE) . "\n"); fflush(STDOUT); }
function reply_err($id, int $code, string $msg): void { fwrite(STDOUT, json_encode(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $msg]], JSON_UNESCAPED_UNICODE) . "\n"); fflush(STDOUT); }

while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') { continue; }
    $m = json_decode($line, true);
    if (!is_array($m)) { reply_err(null, -32700, 'Parse error'); continue; }
    $id = $m['id'] ?? null;
    $method = (string)($m['method'] ?? '');
    if ($id === null) { continue; }   // 通知（notifications/initialized など）には返事をしない
    switch ($method) {
        case 'initialize':
            reply($id, ['protocolVersion' => (string)($m['params']['protocolVersion'] ?? '2025-06-18'), 'capabilities' => ['tools' => new stdClass()],
                'serverInfo' => ['name' => 'kzesei', 'version' => '1.0.0'],
                'instructions' => 'Kurage 是正処置・なぜなぜ分析台帳（不適合の受付・応急処置・なぜなぜ分析・是正処置・効果の確認、特性要因図、工程 FMEA、管理図、4M変更）を読むだけの窓口です。期限が過ぎた是正処置や効果の確認の洗い出し、似た不適合の検索、FMEA の高い行と不適合の突き合わせ、管理図の印の確認に使います。根本原因や処置の良し悪しを断定せず、記録にあることと無いことを分けて答えてください。']);
            break;
        case 'ping': reply($id, []); break;
        case 'tools/list': reply($id, ['tools' => $TOOLS]); break;
        case 'tools/call':
            $name = (string)($m['params']['name'] ?? '');
            $args = (array)($m['params']['arguments'] ?? []);
            if (!isset($MAP[$name])) {
                reply($id, ['content' => [['type' => 'text', 'text' => 'この名前の窓口はありません: ' . $name]], 'isError' => true]); break;
            }
            [$ok, $text] = kz_api($MAP[$name], $args);
            reply($id, ['content' => [['type' => 'text', 'text' => $text]], 'isError' => !$ok]);
            break;
        default: reply_err($id, -32601, 'Method not found: ' . $method);
    }
}
