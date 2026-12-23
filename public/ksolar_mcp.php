<?php
/**
 * Kurage 太陽光見守り台帳 — MCP サーバー（手元の PC に置くブリッジ・1ファイル・依存ライブラリなし）。
 *
 * サーバーに置いた ksolar.php の AI の窓口（?api=mcp）を、HTTPS 越しに Claude Code / Claude Desktop / Codex などの AI につなぐ。
 * AI ができるのは、読むこと（概要・期限・お客様・設備・発電量・点検・制度の決まり）と、点検の記録の下書きを作ることだけ。
 * 下書きは人が台帳の画面で確かめて「確かめて記録にする」を押すまで記録にならない。登録・変更・削除はできない。
 *
 * サーバー側の準備: ksolar_config.php に合言葉を入れる（未定義・空なら窓口は閉じている）
 *   define('KSL_API_TOKEN', '（php -r "echo bin2hex(random_bytes(32));" で作った文字列）');
 *
 * 手元の PC での登録（Claude Code）:
 *   claude mcp add ksolar \
 *     -e KSOLAR_URL=https://example.co.jp/solar/ksolar.php \
 *     -e KSOLAR_TOKEN=（サーバーに入れた合言葉） \
 *     -- php /path/to/ksolar_mcp.php
 *
 * プロトコル: MCP stdio transport（JSON-RPC 2.0・1行1メッセージ）。
 * MIT License / (c) 株式会社エクスブリッジ
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$URL = getenv('KSOLAR_URL') ?: '';
$TOKEN = getenv('KSOLAR_TOKEN') ?: '';

if ($URL === '' || $TOKEN === '') {
    fwrite(STDERR, "KSOLAR_URL と KSOLAR_TOKEN を環境変数で渡してください。\n例: claude mcp add ksolar -e KSOLAR_URL=https://example.co.jp/solar/ksolar.php -e KSOLAR_TOKEN=xxxx -- php " . __FILE__ . "\n");
    exit(1);
}
if (stripos($URL, 'https://') !== 0 && stripos($URL, 'http://127.0.0.1') !== 0 && stripos($URL, 'http://localhost') !== 0) {
    fwrite(STDERR, "KSOLAR_URL は https:// で指定してください（合言葉と台帳の情報が平文で流れるため）。\n");
    exit(1);
}

function ksl_api(string $cmd, array $args): array
{
    $ch = curl_init($GLOBALS['URL'] . (strpos($GLOBALS['URL'], '?') === false ? '?' : '&') . 'api=mcp');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['cmd' => $cmd, 'args' => $args], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-KSOLAR-Token: ' . $GLOBALS['TOKEN']],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($body === false) { return [false, 'サーバーにつながりません: ' . $err]; }
    $j = json_decode((string)$body, true);
    if (!is_array($j)) { return [false, 'API の応答が JSON ではありません（HTTP ' . $code . '）。KSOLAR_URL が ksolar.php を指しているか確かめてください。']; }
    if (empty($j['ok'])) { return [false, (string)($j['error'] ?? 'エラー（HTTP ' . $code . '）')]; }
    return [true, json_encode($j['result'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)];
}

$S = fn(array $props, array $req = []) => ['type' => 'object', 'properties' => $props ?: new stdClass(), 'required' => $req];
$int = fn(string $d) => ['type' => 'integer', 'description' => $d];
$str = fn(string $d) => ['type' => 'string', 'description' => $d];
$TOOLS = [
    ['name' => 'ksl_summary', 'description' => '概要：お客様と設備の数、点検の予定を過ぎた・近い設備、発電の落ち込み（前年同月との比べ）、手続きを確かめたい設備、保証と調達期間の終わりが近いもの、AI の下書きの数。', 'inputSchema' => $S([])],
    ['name' => 'ksl_due', 'description' => '期限の一覧：点検の予定、直近3か月の発電の落ち込み、まだの手続き（基礎情報の届出・使用前自己確認・標識・柵）と区分の食い違い、保証の期限、調達期間の終わり。', 'inputSchema' => $S([])],
    ['name' => 'ksl_customers', 'description' => 'お客様の一覧と、それぞれの設備（id・名前・出力）。', 'inputSchema' => $S([])],
    ['name' => 'ksl_systems', 'description' => '設備：出力・区分（目安かどうか）・蓄電池・使用開始・認定と調達期間の終わり・次の点検・まだの手続き。system_id を渡すと機器・保証・手続きの全部。', 'inputSchema' => $S(['system_id' => $int('設備の id。省くと全部の一覧')])],
    ['name' => 'ksl_generation', 'description' => '設備の月ごとの発電量（kWh）と前年同月・増減（％）。', 'inputSchema' => $S(['system_id' => $int('設備の id'), 'months' => $int('直近何か月（既定 24）')], ['system_id'])],
    ['name' => 'ksl_inspections', 'description' => '点検の予定と記録（項目の悪かったもの・測った値・所見・処置・写真の数・AI の下書きかどうか）。', 'inputSchema' => $S(['system_id' => $int('設備の id（省くと全部）'), 'state' => ['type' => 'string', 'enum' => ['all', 'planned', 'done', 'draft'], 'description' => 'planned=予定・done=点検した記録・draft=AI の下書き']])],
    ['name' => 'ksl_draft_inspection', 'description' => '点検の記録の下書きを作る（例：発電の落ち込みを見て臨時点検の予定を下書きする）。人が台帳の画面で確かめて「確かめて記録にする」を押すまで、記録・報告書・期限の計算には入らない。', 'inputSchema' => $S(['system_id' => $int('設備の id'), 'planned_on' => $str('予定の日（2026-04-01）'), 'done_on' => $str('点検した日（今日まで）'), 'kind' => ['type' => 'string', 'enum' => ['teiki', 'rinji', 'jiko', 'irai', 'other']], 'result' => ['type' => 'string', 'enum' => ['ok', 'watch', 'repair', 'done_repair']], 'findings' => $str('所見'), 'actions' => $str('処置・お勧め'), 'customer_note' => $str('お客様へのひとこと'), 'measured' => $str('測った値'), 'next_on' => $str('次の点検の予定'), 'inspector' => $str('点検した人'), 'by' => $str('下書きを作った者の名前（例 Claude）')], ['system_id'])],
    ['name' => 'ksl_rules', 'description' => '制度の決まり：区分の境の出力（10kW・50kW）、小規模事業用電気工作物の届出（2023-03-20 から）、使用前自己確認（10kW以上2,000kW未満・記録5年）、FIT の標識（20kW未満・屋根は除く）と保守点検、確かめた法令の版と公表ページ。', 'inputSchema' => $S([])],
];
$MAP = ['ksl_summary' => 'summary', 'ksl_due' => 'due', 'ksl_customers' => 'customers', 'ksl_systems' => 'systems', 'ksl_generation' => 'generation', 'ksl_inspections' => 'inspections', 'ksl_draft_inspection' => 'draft_inspection', 'ksl_rules' => 'rules'];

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
                'serverInfo' => ['name' => 'ksolar', 'version' => '0.1.0'],
                'instructions' => 'Kurage 太陽光見守り台帳（電気工事会社が設置したお客様の太陽光発電・蓄電池の設備・発電量・点検・保証の台帳）の窓口です。発電が落ち込んだ設備を洗い出す、点検の予定や保証・調達期間の終わりを確かめる、まだの届出を確かめる、といったことに使えます。区分と手続きは条文の境の出力から出した目安で、最終判断は設置者と電気工事会社です。点検の記録は下書きだけ作れ、人が画面で確かめるまで記録になりません。']);
            break;
        case 'ping': reply($id, []); break;
        case 'tools/list': reply($id, ['tools' => $TOOLS]); break;
        case 'tools/call':
            $name = (string)($m['params']['name'] ?? '');
            $args = (array)($m['params']['arguments'] ?? []);
            if (!isset($MAP[$name])) {
                reply($id, ['content' => [['type' => 'text', 'text' => 'この機能は使えません: ' . $name]], 'isError' => true]); break;
            }
            [$ok, $text] = ksl_api($MAP[$name], $args);
            reply($id, ['content' => [['type' => 'text', 'text' => $text]], 'isError' => !$ok]);
            break;
        default: reply_err($id, -32601, 'Method not found: ' . $method);
    }
}
