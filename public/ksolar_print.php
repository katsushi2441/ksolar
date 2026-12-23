<?php
/**
 * Kurage 太陽光見守り台帳 — 印刷（独自の書式）。点検報告書（お客様に渡す）・設備台帳・点検の予定表。
 * どれも法令の様式ではない（届出の様式は保安ネット・産業保安監督部のものを使う）。
 * MIT License / (c) 株式会社エクスブリッジ
 */
function ksl_print_head(string $title, string $size): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
    if (!KSL_DEMO) header('X-Robots-Tag: noindex');
    $land = str_contains($size, 'landscape');
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' . (!KSL_DEMO ? '<meta name="robots" content="noindex">' : '') . '<title>' . h($title) . '</title><style>'
       . '@page{size:' . $size . ';margin:10mm}*{box-sizing:border-box}body{margin:0;font-family:"Hiragino Sans","Noto Sans JP","Yu Gothic",sans-serif;color:#000;font-size:9.5pt;line-height:1.5;background:#efe9e0}'
       . '.sheet{background:#fff;max-width:' . ($land ? '277mm' : '190mm') . ';margin:12px auto;padding:9mm;box-shadow:0 1px 4px rgba(0,0,0,.15)}h1{font-size:15pt;text-align:center;margin:0 0 3mm;letter-spacing:.08em}h2{font-size:11pt;margin:4mm 0 2mm;border-left:4px solid #b45309;padding-left:2mm}'
       . 'table{border-collapse:collapse;width:100%;margin:0 0 3mm}th,td{border:1px solid #000;padding:1.2mm 1.6mm;vertical-align:top;text-align:left;word-break:break-word}th{background:#f3ede4;font-weight:700;font-size:8.5pt}td.n{text-align:right;white-space:nowrap}td.d{white-space:nowrap}'
       . '.meta{display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;font-size:9pt;margin:0 0 2mm}.foot{font-size:8pt;color:#333;margin-top:3mm}.bar{max-width:' . ($land ? '277mm' : '190mm') . ';margin:10px auto 0;display:flex;gap:8px;font-family:sans-serif}.bar button,.bar a{font-size:14px;padding:7px 14px;border-radius:8px;border:1px solid #b45309;background:#fff;color:#8a3c06;text-decoration:none;cursor:pointer}'
       . '.sign{display:flex;gap:4mm;justify-content:flex-end;margin-top:3mm}.sign div{border:1px solid #000;width:26mm;height:18mm;font-size:8pt;text-align:center;padding-top:1mm}'
       . '.ph{display:grid;grid-template-columns:repeat(3,1fr);gap:2mm}.ph figure{margin:0;border:1px solid #999;padding:1mm;break-inside:avoid}.ph img{width:100%;height:42mm;object-fit:cover;display:block}.ph figcaption{font-size:8pt;margin-top:1mm}'
       . '.to{font-size:12pt;border-bottom:1px solid #000;display:inline-block;padding:0 8mm 1mm 0;margin-bottom:2mm}.from{text-align:right;font-size:9.5pt}'
       . '@media print{body{background:#fff}.sheet{box-shadow:none;margin:0;padding:0;max-width:none}.bar{display:none}.pb{page-break-before:always}th{-webkit-print-color-adjust:exact;print-color-adjust:exact}}'
       . '@media(max-width:760px){.sheet{padding:4mm;margin:6px}.scroll{overflow-x:auto}.scroll table{min-width:640px}.ph{grid-template-columns:repeat(2,1fr)}}'
       . '</style></head><body><div class="bar"><button onclick="print()">印刷する</button><a href="' . h(ksl_u()) . '">台帳に戻る</a></div>';
}
function ksl_page_print(): void
{
    $f = (string)($_GET['f'] ?? ''); $id = (int)($_GET['id'] ?? 0);
    if ($f === 'report') { $i = ksl_get('inspections', $id); if (!$i || $i['status'] === 'draft' || $i['done_on'] === '') { ksl_404('点検した記録が見つかりません（予定・AI の下書きは報告書にできません）'); return; } ksl_print_report($i); return; }
    if ($f === 'systems') { ksl_print_systems((string)($_GET['kubun'] ?? '')); return; }
    if ($f === 'plan') { ksl_print_plan(); return; }
    ksl_404();
}
/** お客様に渡す点検報告書（A4 縦）。点検の項目・所見・処置・写真・直近12か月の発電量・保証の期限・次の点検。 */
function ksl_print_report(array $i): void
{
    $s = ksl_get('systems', (int)$i['system_id']); $c = ksl_get('customers', (int)$s['customer_id']) ?: array('name' => '');
    $ck = json_decode((string)$i['checks'], true) ?: array(); $g = ksl_gen((int)$s['id']);
    ksl_print_head('点検報告書｜' . $c['name'] . '｜' . KSL_NAME, 'A4');
    echo '<div class="sheet"><h1>太陽光発電設備 点検報告書</h1><div class="meta"><span class="to">' . h($c['name']) . '</span><span>報告日 ' . h(ksl_wareki(ksl_today())) . '</span></div>'
       . '<p class="from">' . h(KSL_ORG_NAME) . (KSL_ORG_TEL !== '' ? '<br>電話 ' . h(KSL_ORG_TEL) : '') . '</p>'
       . '<p>このたびは点検の機会をいただき、ありがとうございました。点検の結果を次のとおりご報告します。</p>'
       . '<table><tr><th style="width:22%">設備</th><td>' . h($s['name']) . '（' . h(trim($s['pref'] . ' ' . $s['address'])) . '）</td><th style="width:16%">点検日</th><td class="d">' . h(ksl_wareki((string)$i['done_on'])) . '</td></tr>'
       . '<tr><th>パネル</th><td>' . h(ksl_join(array(trim($s['panel_maker'] . ' ' . $s['panel_model']), $s['panel_count'] !== '' ? $s['panel_count'] . '枚' : '', $s['panel_kw'] !== '' ? $s['panel_kw'] . ' kW' : ''))) . '</td><th>点検の種類</th><td>' . h(ksl_insp_kinds()[$i['kind']] ?? '') . '</td></tr>'
       . '<tr><th>パワコン</th><td>' . h(ksl_join(array(trim($s['pcs_maker'] . ' ' . $s['pcs_model']), $s['pcs_count'] !== '' ? $s['pcs_count'] . '台' : '', $s['pcs_kw'] !== '' ? $s['pcs_kw'] . ' kW' : ''))) . '</td><th>点検した人</th><td>' . h($i['inspector']) . '</td></tr>'
       . ((float)$s['batt_kwh'] > 0 || $s['batt_maker'] !== '' ? '<tr><th>蓄電池</th><td>' . h(ksl_join(array(trim($s['batt_maker'] . ' ' . $s['batt_model']), $s['batt_kwh'] !== '' ? $s['batt_kwh'] . ' kWh' : ''))) . '</td><th>天気</th><td>' . h($i['weather']) . '</td></tr>' : '<tr><th>使用開始</th><td>' . h($s['start_on']) . '</td><th>天気</th><td>' . h($i['weather']) . '</td></tr>')
       . '<tr><th>結果</th><td colspan="3"><b>' . h(ksl_insp_results()[$i['result']] ?? '') . '</b></td></tr></table>';
    echo '<h2>点検の項目</h2><table><tr><th>項目</th><th style="width:22%">結果</th></tr>';
    $any = false; foreach (ksl_insp_items() as $k => $l) { if (!isset($ck[$k])) continue; $any = true; echo '<tr><td>' . h($l) . '</td><td>' . h(array('ok' => '良い', 'ng' => '悪い（下の所見）', 'na' => '見ていない・ない')[$ck[$k]]) . '</td></tr>'; }
    if (!$any) echo '<tr><td colspan="2">項目ごとの記録はありません。</td></tr>';
    echo '</table>' . ($i['insul'] !== '' ? '<h2>測った値</h2><p>' . nl2br(h($i['insul'])) . '</p>' : '')
       . '<h2>所見</h2><p>' . nl2br(h($i['findings'] ?: '特にありません。')) . '</p>'
       . ($i['actions'] !== '' ? '<h2>処置・お勧め</h2><p>' . nl2br(h($i['actions'])) . '</p>' : '')
       . ($i['customer_note'] !== '' ? '<h2>ひとこと</h2><p>' . nl2br(h($i['customer_note'])) . '</p>' : '');
    $ph = ksl_files('insp', (int)$i['id']);
    if ($ph) { echo '<h2>写真</h2><div class="ph">'; foreach ($ph as $p) echo '<figure><img src="' . h(ksl_u('file', array('id' => $p['id']))) . '" alt=""><figcaption>' . h($p['caption'] ?: $p['name']) . '</figcaption></figure>'; echo '</div>'; }
    $end = substr((string)$i['done_on'], 0, 7); $end = isset($g[$end]) ? $end : ksl_ym_add($end, -1);
    $rows = ''; $sum = 0.0; $sump = 0.0; $nm = 0; $np = 0; for ($k = 11; $k >= 0; $k--) { $ym = ksl_ym_add($end, -$k); if (!isset($g[$ym])) continue; $p = $g[ksl_ym_add($ym, -12)] ?? null; $y = ksl_yoy($g, $ym); $sum += $g[$ym]; $nm++; if ($p !== null) { $sump += $p; $np++; } $rows .= '<tr><td class="d">' . h($ym) . '</td><td class="n">' . h(ksl_fmt($g[$ym], 0)) . '</td><td class="n">' . h($p === null ? '' : ksl_fmt($p, 0)) . '</td><td class="n">' . h($y === null ? '' : ($y > 0 ? '+' : '') . ksl_fmt($y, 1) . '％') . '</td></tr>'; }
    if ($rows !== '') echo '<h2>発電量（直近12か月・kWh）</h2><table><tr><th>月</th><th>発電量</th><th>前年同月</th><th>増減</th></tr>' . $rows . '<tr><th>合計</th><td class="n"><b>' . h(ksl_fmt($sum, 0)) . '</b></td><td class="n">' . h($np === $nm && $sump > 0 ? ksl_fmt($sump, 0) : '') . '</td><td class="n">' . h($np === $nm && $sump > 0 ? (($sum - $sump) > 0 ? '+' : '') . ksl_fmt(($sum - $sump) / $sump * 100, 1) . '％' : '') . '</td></tr></table>'
       . ($np !== $nm && $np > 0 ? '<p class="mut" style="font-size:9pt">前年同月の記録がない月があるため、前年の合計は出していません。</p>' : '');
    $ws = ksl_all('SELECT * FROM warranties WHERE system_id = ? ORDER BY until', array((int)$s['id']));
    if ($ws) { echo '<h2>保証の期限</h2><table><tr><th>保証</th><th>会社</th><th>中身</th><th>終わり</th></tr>'; foreach ($ws as $w) echo '<tr><td>' . h(ksl_warranty_kinds()[$w['kind']] ?? '') . '</td><td>' . h($w['maker']) . '</td><td>' . h($w['cond']) . '</td><td class="d">' . h($w['until']) . '</td></tr>'; echo '</table>'; }
    $next = $i['next_on'] !== '' ? (string)$i['next_on'] : ((int)$s['inspect_months'] > 0 ? ksl_add_months((string)$i['done_on'], (int)$s['inspect_months']) : '');
    if ($next !== '') echo '<p><b>次の点検の目安：' . h(ksl_wareki($next)) . '</b>（近くなりましたらご連絡します）</p>';
    echo '<div class="sign"><div>点検者</div><div>確認</div></div><p class="foot">発電量は天気の年ごとの違いでも増減します。気になることがあれば、いつでもご連絡ください。</p></div></body></html>';
}
/** 設備台帳（A4 横）。 */
function ksl_print_systems(string $kb): void
{
    $ss = ksl_systems(); if ($kb !== '') $ss = array_values(array_filter($ss, fn($s) => ksl_kubun($s)[0] === $kb));
    ksl_print_head('設備台帳｜' . KSL_NAME, 'A4 landscape');
    echo '<div class="sheet"><h1>太陽光発電・蓄電池 設備台帳</h1><div class="meta"><span>' . h(KSL_ORG_NAME) . '</span><span>' . h($kb !== '' ? (ksl_kubuns()[$kb]['name'] ?? '') : 'すべての区分') . '・' . count($ss) . '件</span><span>印刷した日 ' . h(ksl_wareki(ksl_today())) . '</span></div>'
       . '<div class="scroll"><table><tr><th>お客様</th><th>設備・設置場所</th><th>出力（kW）</th><th>パネル・パワコン</th><th>蓄電池</th><th>使用開始</th><th>区分</th><th>基礎情報・自己確認</th><th>認定・調達期間の終わり</th><th>次の点検</th></tr>';
    foreach ($ss as $s) echo '<tr><td>' . h(ksl_cname((int)$s['customer_id'])) . '</td><td>' . h($s['name']) . '<br>' . h(trim($s['pref'] . ' ' . $s['address'])) . '</td><td class="n">' . h(ksl_fmt(ksl_kw($s), 2)) . '</td><td>' . h(trim($s['panel_maker'] . ' ' . $s['panel_model'])) . '<br>' . h(trim($s['pcs_maker'] . ' ' . $s['pcs_model'])) . '</td><td>' . h(trim($s['batt_maker'] . ' ' . ($s['batt_kwh'] !== '' ? $s['batt_kwh'] . 'kWh' : ''))) . '</td><td class="d">' . h($s['start_on']) . '</td><td>' . h(ksl_kubun_label($s)) . '</td><td class="d">' . h($s['kiso_on'] ? '届出 ' . $s['kiso_on'] : '') . ($s['jiko_todoke_on'] ? '<br>自己確認 ' . h($s['jiko_todoke_on']) : '') . '</td><td>' . h(ksl_fit_kinds()[$s['fit_kind']] ?? '') . ($s['fit_end'] !== '' ? '<br>' . h($s['fit_end']) : '') . '</td><td class="d">' . h(ksl_next_insp($s)['date']) . '</td></tr>';
    if (!$ss) echo '<tr><td colspan="10">設備がありません。</td></tr>';
    echo '</table></div><p class="foot">区分は入れた区分、無ければ出力からの目安です（電気事業法 第38条・施行規則 第48条）。最終判断は設置者と電気工事会社が行います。</p></div></body></html>';
}
/** 点検の予定表（A4 縦）：予定を入れた点検と、頻度から出した目安の日。 */
function ksl_print_plan(): void
{
    $rows = array();
    foreach (ksl_due_insp(true) as $x) $rows[] = array($x['next']['date'], $x['s'], $x['next']['how']);
    ksl_print_head('点検の予定表｜' . KSL_NAME, 'A4');
    echo '<div class="sheet"><h1>点検の予定表</h1><div class="meta"><span>' . h(KSL_ORG_NAME) . '</span><span>' . count($rows) . '件</span><span>印刷した日 ' . h(ksl_wareki(ksl_today())) . '</span></div><table><tr><th>予定・目安の日</th><th>お客様</th><th>設備・設置場所</th><th>電話</th><th>どこから出した日か</th><th>日取り</th></tr>';
    foreach ($rows as [$d, $s, $how]) { $c = ksl_get('customers', (int)$s['customer_id']) ?: array('name' => '', 'tel' => ''); echo '<tr><td class="d">' . h($d) . ($d < ksl_today() ? '<br><b>過ぎた</b>' : '') . '</td><td>' . h($c['name']) . '</td><td>' . h($s['name']) . '<br>' . h($s['address']) . '</td><td class="d">' . h($c['tel']) . '</td><td>' . h($how) . '</td><td style="width:22mm"></td></tr>'; }
    if (!$rows) echo '<tr><td colspan="6">予定がありません（設備に点検の頻度を入れると目安の日が出ます）。</td></tr>';
    echo '</table></div></body></html>';
}
