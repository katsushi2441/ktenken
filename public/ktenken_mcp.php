<?php
/**
 * Kurage 点検 — MCP サーバー（手元の PC に置くブリッジ・1ファイル・依存ライブラリなし・2026-12-09）。
 *
 * サーバーに置いた ktenken.php の AI の窓口（?api=mcp）を、HTTPS 越しに Claude Code / Claude Desktop / Codex などの AI につなぐ。
 * AI は読むだけ：設備の一覧と状態・点検が要る設備（不良あり・期限切れ・まもなく期限・未点検）・点検の記録。
 * 設備の登録、点検の記録の追加・修正・削除はできない（記録は現場で点検した人だけが付ける）。
 *
 * サーバー側の準備: ktenken_config.php に合言葉を入れる（未定義・空なら窓口は閉じている）
 *   define('KT_API_TOKEN', '（php -r "echo bin2hex(random_bytes(32));" で作った文字列）');
 *
 * 手元の PC での登録（Claude Code）:
 *   claude mcp add ktenken \
 *     -e KTENKEN_URL=https://example.co.jp/tenken/ktenken.php \
 *     -e KTENKEN_TOKEN=（サーバーに入れた合言葉） \
 *     -- php /path/to/ktenken_mcp.php
 *
 * プロトコル: MCP stdio transport（JSON-RPC 2.0・1行1メッセージ）。
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$URL = getenv('KTENKEN_URL') ?: '';
$TOKEN = getenv('KTENKEN_TOKEN') ?: '';
$AGENT = getenv('KTENKEN_AGENT') ?: 'AI';

if ($URL === '' || $TOKEN === '') {
    fwrite(STDERR, "KTENKEN_URL と KTENKEN_TOKEN を環境変数で渡してください。\n例: claude mcp add ktenken -e KTENKEN_URL=https://example.co.jp/tenken/ktenken.php -e KTENKEN_TOKEN=xxxx -- php " . __FILE__ . "\n");
    exit(1);
}
if (stripos($URL, 'https://') !== 0 && stripos($URL, 'http://127.0.0.1') !== 0 && stripos($URL, 'http://localhost') !== 0) {
    fwrite(STDERR, "KTENKEN_URL は https:// で指定してください（合言葉が平文で流れるため）。\n");
    exit(1);
}

function kt_api(string $cmd, array $args): array
{
    $ch = curl_init($GLOBALS['URL'] . (strpos($GLOBALS['URL'], '?') === false ? '?' : '&') . 'api=mcp');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['cmd' => $cmd, 'args' => $args, 'agent' => $GLOBALS['AGENT']], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-KTENKEN-Token: ' . $GLOBALS['TOKEN']],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($body === false) { return [false, 'サーバーにつながりません: ' . $err]; }
    $j = json_decode((string)$body, true);
    if (!is_array($j)) { return [false, 'API の応答が JSON ではありません（HTTP ' . $code . '）。KTENKEN_URL が ktenken.php を指しているか確かめてください。']; }
    if (empty($j['ok'])) { return [false, (string)($j['error'] ?? 'エラー（HTTP ' . $code . '）')]; }
    return [true, json_encode($j['result'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)];
}

$S = fn(array $props, array $req = []) => ['type' => 'object', 'properties' => $props ?: new stdClass(), 'required' => $req];
$str = fn(string $d) => ['type' => 'string', 'description' => $d];
$TOOLS = [
    ['name' => 'kt_summary', 'description' => '全体の数（設備の台数・状態ごとの台数・今月の点検の件数と不良ありの件数）。最初にこれを読む。', 'inputSchema' => $S([])],
    ['name' => 'kt_equipment', 'description' => '設備の一覧（ID・名前・種類・場所・点検の間隔・状態・最後に点検した日時・次の期限）。q で名前・種類・場所・状態を絞れる。', 'inputSchema' => $S(['q' => $str('絞り込む言葉（例: 消火器、2階、期限切れ）。省くと全部')])],
    ['name' => 'kt_due', 'description' => '点検が要る設備（不良あり・期限切れ・未点検・今日が期限・まもなく期限）。良好な設備は入らない。', 'inputSchema' => $S([])],
    ['name' => 'kt_records', 'description' => '月の点検の記録（日時・設備・結果・不良の項目・対象外の項目・メモ・点検した人・写真の有無）を新しい順に。', 'inputSchema' => $S(['month' => $str('YYYY-MM（省くと今月）'), 'equipment_id' => ['type' => 'integer', 'description' => '設備の ID で絞る'], 'only_ng' => ['type' => 'boolean', 'description' => 'true なら不良ありの記録だけ']])],
];
$MAP = ['kt_summary' => 'summary', 'kt_equipment' => 'equipment', 'kt_due' => 'due', 'kt_records' => 'records'];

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
                'serverInfo' => ['name' => 'ktenken', 'version' => '1.0.0'],
                'instructions' => 'Kurage 点検（設備の QRコードを撮って点検を記録するシステム）の設備と記録を読むだけの窓口です。点検を忘れている設備や不良の付いた設備を探して人に知らせる、月の点検の報告をまとめる、といった使い方をします。設備の登録や記録の追加・修正はできません。']);
            break;
        case 'ping': reply($id, []); break;
        case 'tools/list': reply($id, ['tools' => $TOOLS]); break;
        case 'tools/call':
            $name = (string)($m['params']['name'] ?? '');
            $args = (array)($m['params']['arguments'] ?? []);
            if (!isset($MAP[$name]) || (false)) {
                reply($id, ['content' => [['type' => 'text', 'text' => 'この道具は使えません: ' . $name]], 'isError' => true]); break;
            }
            [$ok, $text] = kt_api($MAP[$name], $args);
            reply($id, ['content' => [['type' => 'text', 'text' => $text]], 'isError' => !$ok]);
            break;
        default: reply_err($id, -32601, 'Method not found: ' . $method);
    }
}
