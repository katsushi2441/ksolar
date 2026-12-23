<?php
/**
 * 論理の試験（画面を開かずに関数を呼ぶ）。  php tests/logic_cli.php
 * データは outputs/test_logic/（毎回作り直す）。今日を 2026-12-21 に固定して、区分の境（10kW・50kW・高圧の構内）、手続きの目安（基礎情報の届出・使用前自己確認・標識・柵）、
 * 次の点検の日、前年同月との比べと落ち込み、発電量の CSV の取り込み（複数台・1台の日ごと・Shift_JIS）、保証と調達期間の期限、MCP（読むだけ＋下書き）を確かめる。
 * 「php tests/logic_cli.php demo」は、デモの見本が思ったとおりに出るかを、本当の今日で確かめる。
 */
declare(strict_types=1);
error_reporting(E_ALL);
set_error_handler(function (int $no, string $msg, string $file, int $line) { if (str_starts_with($msg, 'Cannot modify header') || str_contains($msg, 'headers already sent')) return true; throw new ErrorException($msg . ' (' . basename($file) . ':' . $line . ')', 0, $no, $file, $line); });
$root = dirname(__DIR__);
$demo = ($argv[1] ?? '') === 'demo';
$dir = $root . '/outputs/test_logic' . ($demo ? '_demo' : '');
if (is_dir($dir)) exec('rm -rf ' . escapeshellarg($dir));
mkdir($dir, 0700, true);
define('KSL_DATA_DIR', $dir);
define('KSL_PASS', 'x');
define('KSL_ORG_NAME', '試験電設');
if (!$demo) define('KSL_TODAY', '2026-12-21');
require $root . '/public/ksolar.php';

$n = 0; $bad = array();
function ok(string $what, $got, $want): void
{
    global $n, $bad; $n++;
    $g = $got === $want;
    echo ($g ? '  OK  ' : '  NG  ') . $what . ': ' . json_encode($got, JSON_UNESCAPED_UNICODE) . ($g ? '' : '（答え ' . json_encode($want, JSON_UNESCAPED_UNICODE) . '）') . "\n";
    if (!$g) $bad[] = $what;
}
function fin(): void { global $n, $bad; echo "\n確かめた数: {$n}  違い: " . ($bad ? implode('・', $bad) : 'なし') . "\n"; exit($bad ? 1 : 0); }
$state = fn(array $s, string $key) => (array_values(array_filter(ksl_tasks($s), fn($t) => $t['key'] === $key))[0]['state'] ?? 'none');

if ($demo) {
    echo "■ デモの見本（今日 " . ksl_today() . "）\n";
    require $root . '/demo/demo_seed/seed.php';
    ksl_demo_seed_run(ksl_db());
    ok('お客様', count(ksl_all('SELECT id FROM customers')), 8);
    ok('設備', count(ksl_all('SELECT id FROM systems')), 8);
    $by = array(); foreach (ksl_systems() as $s) $by[ksl_cname((int)$s['customer_id'])] = $s;
    ok('海月様は一般用（目安）', ksl_kubun($by['海月 一郎 様（見本）']), array('ippan', true));
    ok('くらげ精工は小規模事業用', ksl_kubun($by['くらげ精工株式会社（架空）'])[0], 'shokibo');
    ok('くらげ精工は使用前自己確認の届出がまだ', $state($by['くらげ精工株式会社（架空）'], 'jiko'), 'todo');
    ok('くらげ精工は基礎情報の届出が済み', $state($by['くらげ精工株式会社（架空）'], 'kiso'), 'ok');
    ok('見本ファーム（2019年の FIT）は基礎情報の届出が要らない', $state($by['見本ファーム合同会社（架空）'], 'kiso'), 'na');
    ok('見本ファームは標識が要り、掲げてある', $state($by['見本ファーム合同会社（架空）'], 'sign'), 'ok');
    ok('見本ファームは柵がまだ', $state($by['見本ファーム合同会社（架空）'], 'fence'), 'todo');
    ok('海月物流は高圧の構内で自家用', ksl_kubun($by['海月物流株式会社（架空）'])[0], 'jika');
    ok('見本三郎様は区分の食い違い', ksl_kubun_mismatch($by['見本 三郎 様（見本）']), true);
    $dr = array(); foreach (ksl_drops() as $x) $dr[ksl_cname((int)$x['s']['customer_id'])][] = $x['ym'];
    ok('見本花子様は直近2か月が落ち込み', count($dr['見本 花子 様（見本）'] ?? array()), 2);
    ok('見本ファームは先月が落ち込み', count($dr['見本ファーム合同会社（架空）'] ?? array()), 1);
    ok('ほかの設備は落ち込みなし', count($dr), 2);
    $fit = array_map(fn($x) => ksl_cname((int)$x['s']['customer_id']), ksl_due_fit());
    ok('海月様の調達期間の終わりが近い', in_array('海月 一郎 様（見本）', $fit, true), true);
    ok('見本三郎様の調達期間はまだ先', in_array('見本 三郎 様（見本）', $fit, true), false);
    $wl = array(); foreach (ksl_due_warranties() as $x) $wl[] = $x['w']['kind'] . ':' . $x['lv'];
    ok('保証：自社の施工が近い・見本ファームのパワコンが過ぎた', array_values(array_intersect($wl, array('work:near', 'pcs:over'))), array('pcs:over', 'work:near'));
    $di = array(); foreach (ksl_due_insp(true) as $x) $di[ksl_cname((int)$x['s']['customer_id'])] = $x['lv'];
    ok('くらげ書店（6か月ごと・230日前）は点検が過ぎた', $di['くらげ書店（架空）'], 'over');
    ok('見本ファームは臨時点検の予定が近い', $di['見本ファーム合同会社（架空）'], 'near');
    ok('AI の下書きが1件', count(ksl_drafts()), 1);
    ok('下書きは見本花子様の次の点検に入らない', ksl_next_insp($by['見本 花子 様（見本）'])['how'] !== '予定', true);
    fin();
}

echo "■ 日付と年月\n";
ok('2026/4/1', ksl_date('2026/4/1'), '2026-04-01');
ok('令和8年4月1日', ksl_date('令和8年4月1日'), '2026-04-01');
ok('20260230 は無い日', ksl_date('20260230'), '');
ok('年月 2026/4', ksl_ym('2026/4'), '2026-04');
ok('年月 2026年4月', ksl_ym('2026年4月'), '2026-04');
ok('年月 202604', ksl_ym('202604'), '2026-04');
ok('年月 2026-04-15 は月にする', ksl_ym('2026-04-15'), '2026-04');
ok('年月 2026/11/02 は月にする', ksl_ym('2026/11/02'), '2026-11');
ok('月を足す（1月31日＋1か月）', ksl_add_months('2026-01-31', 1), '2026-02-28');
ok('前の年月', ksl_ym_add('2026-01', -12), '2025-01');

echo "■ 区分の境（規則 第48条）\n";
ok('9.99kW は一般用', ksl_kubun_guess(9.99), 'ippan');
ok('10kW は小規模事業用', ksl_kubun_guess(10.0), 'shokibo');
ok('49.99kW は小規模事業用', ksl_kubun_guess(49.99), 'shokibo');
ok('50kW は自家用', ksl_kubun_guess(50.0), 'jika');
ok('5kW でも高圧の構内なら自家用', ksl_kubun_guess(5.0, true), 'jika');
ok('出力が無ければ空', ksl_kubun_guess(null), '');

echo "■ 手続きの目安\n";
$c = ksl_insert('customers', array('name' => '試験 太郎'));
$mk = function (array $x) use ($c) { $d = array('customer_id' => $c, 'name' => '試験', 'kubun' => '', 'koatsu' => 0, 'roof' => 1, 'place_kind' => 'house', 'fit_kind' => '', 'start_on' => '', 'kiso_on' => '', 'jiko_on' => '', 'jiko_todoke_on' => '', 'sign_on' => '', 'fence' => 0, 'inspect_months' => '', 'legal_kw' => '', 'panel_kw' => '', 'fit_kw' => '', 'installed_on' => ''); return ksl_get('systems', ksl_insert('systems', $x + $d)); };
$a = $mk(array('legal_kw' => '30', 'start_on' => '2023-03-19', 'fit_kind' => 'fit'));
ok('小規模・2023-03-19 開始・FIT → 基礎情報は要らない', $state($a, 'kiso'), 'na');
ok('小規模・2023-03-19 開始 → 使用前自己確認は要らない', $state($a, 'jiko'), 'na');
$b = $mk(array('legal_kw' => '30', 'start_on' => '2023-03-20', 'fit_kind' => 'fit'));
ok('小規模・2023-03-20 開始 → 基礎情報がまだ', $state($b, 'kiso'), 'todo');
ok('小規模・2023-03-20 開始 → 使用前自己確認がまだ', $state($b, 'jiko'), 'todo');
$b2 = $mk(array('legal_kw' => '30', 'start_on' => '2020-01-01', 'fit_kind' => 'none'));
ok('小規模・2020年開始・認定なし → 基礎情報がまだ（既設も対象）', $state($b2, 'kiso'), 'todo');
$b3 = $mk(array('legal_kw' => '30', 'start_on' => '2024-01-01', 'kiso_on' => '2023-12-20', 'jiko_on' => '2023-12-21', 'jiko_todoke_on' => '2023-12-22', 'fit_kind' => 'fip', 'inspect_months' => '12'));
ok('届出が済めば済み', array($state($b3, 'kiso'), $state($b3, 'jiko'), $state($b3, 'hoshu')), array('ok', 'ok', 'ok'));
ok('自己確認の記録の保存の目安は5年', array_values(array_filter(ksl_tasks($b3), fn($t) => $t['key'] === 'jiko_keep'))[0]['date'], '2028-12-21');
ok('屋根の FIP は標識が要らない', $state($b3, 'sign'), 'none');
$g1 = $mk(array('legal_kw' => '19.9', 'roof' => 0, 'place_kind' => 'ground', 'fit_kind' => 'fit'));
ok('野立て 19.9kW は標識が要らない', $state($g1, 'sign'), 'none');
ok('野立ては柵がまだ', $state($g1, 'fence'), 'todo');
ok('点検の頻度が無いと保守点検の体制がまだ', $state($g1, 'hoshu'), 'todo');
$g2 = $mk(array('legal_kw' => '20', 'roof' => 0, 'place_kind' => 'ground', 'fit_kind' => 'fit', 'fence' => 1));
ok('野立て 20kW は標識がまだ', $state($g2, 'sign'), 'todo');
ok('柵ありは済み', $state($g2, 'fence'), 'ok');
$j = $mk(array('legal_kw' => '120', 'koatsu' => 1));
ok('自家用 120kW は使用前自己確認がまだ', $state($j, 'jiko'), 'todo');
ok('自家用は主任技術者の案内', $state($j, 'shunin'), 'info');
$j2 = $mk(array('legal_kw' => '2000'));
ok('自家用 2,000kW は自己確認の範囲の外（案内）', $state($j2, 'jiko'), 'info');
$i1 = $mk(array('legal_kw' => '5.5'));
ok('一般用は電力会社の調査の案内だけ', array_map(fn($t) => $t['key'] . ':' . $t['state'], ksl_tasks($i1)), array('chosa:info'));
$mm = $mk(array('legal_kw' => '3.5', 'kubun' => 'shokibo'));
ok('入れた区分と出力の食い違い', ksl_kubun_mismatch($mm), true);
ok('入れた区分が先', ksl_kubun($mm), array('shokibo', false));
$pk = $mk(array('panel_kw' => '12.0'));
ok('区分の出力が無ければパネルの合計で目安', ksl_kubun($pk), array('shokibo', true));

echo "■ 次の点検\n";
$s = $mk(array('legal_kw' => '5', 'inspect_months' => '12', 'start_on' => '2026-03-01'));
ok('記録が無ければ使用開始＋頻度', ksl_next_insp($s)['date'], '2027-03-01');
ksl_insert('inspections', array('system_id' => $s['id'], 'kind' => 'teiki', 'done_on' => '2026-06-10'));
ok('点検したら、その日＋頻度', ksl_next_insp($s)['date'], '2027-06-10');
ksl_insert('inspections', array('system_id' => $s['id'], 'kind' => 'rinji', 'planned_on' => '2027-01-05', 'status' => 'draft'));
ok('AI の下書きの予定は入らない', ksl_next_insp($s)['date'], '2027-06-10');
ksl_insert('inspections', array('system_id' => $s['id'], 'kind' => 'rinji', 'planned_on' => '2027-01-05'));
ok('予定を入れたら予定の日', ksl_next_insp($s)['date'], '2027-01-05');
ok('予定まで15日は近い（30日）', ksl_level('2027-01-05', ksl_soon('insp')), 'near');
$s2 = $mk(array('legal_kw' => '5', 'inspect_months' => '12', 'start_on' => '2026-01-01'));
ksl_insert('inspections', array('system_id' => $s2['id'], 'kind' => 'teiki', 'done_on' => '2026-05-01', 'next_on' => '2026-11-01'));
ok('前回の記録の次の予定が先', ksl_next_insp($s2), array('date' => '2026-11-01', 'how' => '前回の記録の次の予定', 'insp' => null));
ok('過ぎた', ksl_level('2026-11-01', 30), 'over');

echo "■ 発電量と落ち込み\n";
$p = $mk(array('legal_kw' => '5', 'name' => '発電の試験'));
ksl_gen_put((int)$p['id'], '2025-11', 400.0, '試験'); ksl_gen_put((int)$p['id'], '2026-11', 300.0, '試験');
ksl_gen_put((int)$p['id'], '2025-10', 500.0, '試験'); ksl_gen_put((int)$p['id'], '2026-10', 410.0, '試験');
ksl_gen_put((int)$p['id'], '2025-12', 300.0, '試験'); ksl_gen_put((int)$p['id'], '2026-12', 100.0, '試験');
$g = ksl_gen((int)$p['id']);
ok('前年同月 -25％', ksl_yoy($g, '2026-11'), -25.0);
ok('前年同月 -18％', ksl_yoy($g, '2026-10'), -18.0);
$d = array_values(array_filter(ksl_drops(), fn($x) => (int)$x['s']['id'] === (int)$p['id']));
ok('20％以上の落ち込みは 11月だけ（今月の12月は数えない）', array_map(fn($x) => $x['ym'], $d), array('2026-11'));
ksl_set('soon_drop', '15');
ok('設定を15％にすると10月も', count(array_filter(ksl_drops(), fn($x) => (int)$x['s']['id'] === (int)$p['id'])), 2);
ksl_set('soon_drop', '20');
ksl_gen_put((int)$p['id'], '2026-12', null, '');
ok('null で消す', isset(ksl_gen((int)$p['id'])['2026-12']), false);

echo "■ 発電量の CSV\n";
$q = $mk(array('legal_kw' => '4', 'name' => 'CSVの屋根'));
$r = ksl_import_gen("設備ID,年月,発電量\n" . $q['id'] . ",2026-04,612.5\n" . $q['id'] . ",2026/5,688\n999,2026-04,1\n");
ok('複数台の CSV：2か月を入れ、知らない設備は飛ばす', array($r['months'], $r['skipped']), array(2, 1));
ok('値', ksl_gen((int)$q['id']), array('2026-04' => 612.5, '2026-05' => 688.0));
$r = ksl_import_gen("日付,発電量(kWh)\n2026/11/01,14.2\n2026/11/02,9.8\n2026/12/01,3\n", (int)$q['id']);
ok('1台の日ごとの CSV は月に足す', array($r['months'], ksl_gen((int)$q['id'])['2026-11'], ksl_gen((int)$q['id'])['2026-12']), array(2, 24.0, 3.0));
$sj = mb_convert_encoding("設備,年月,発電電力量\n試験 太郎・CSVの屋根,2026-06,700\n", 'SJIS-win', 'UTF-8');
$r = ksl_import_gen($sj);
ok('Shift_JIS・「お客様・設備」の名前で合わせる', array($r['months'] ?? null, ksl_gen((int)$q['id'])['2026-06'] ?? null), array(1, 700.0));
$r = ksl_import_gen("年月,kWh\n2026-07,1\n");
ok('設備の列が無く、設備も選ばないとエラー', isset($r['error']), true);
$r = ksl_import_gen("月日,量\n2026-07,1\n", (int)$q['id']);
ok('見出しが違うとエラーと見出しを返す', array(isset($r['error']), $r['head']), array(true, array('月日', '量')));
$r = ksl_import_gen("月日,量\n2026-07,1\n", (int)$q['id'], array('ym' => '0', 'kwh' => '1'));
ok('列を選べば読める', array($r['months'] ?? null, ksl_gen((int)$q['id'])['2026-07'] ?? null), array(1, 1.0));
$r = ksl_import_gen("設備ID\t年月\t発電量\n" . $q['id'] . "\t2026-08\t55\n");
ok('タブ区切り', ksl_gen((int)$q['id'])['2026-08'] ?? null, 55.0);

echo "■ 保証と調達期間\n";
$w = $mk(array('legal_kw' => '5', 'fit_kind' => 'fit', 'fit_end' => '2027-06-30'));
ksl_insert('warranties', array('system_id' => $w['id'], 'kind' => 'pcs', 'until' => '2027-02-01'));
ksl_insert('warranties', array('system_id' => $w['id'], 'kind' => 'panel', 'until' => '2030-01-01'));
ksl_insert('warranties', array('system_id' => $w['id'], 'kind' => 'batt', 'until' => '2025-01-01'));
$wl = array_map(fn($x) => $x['w']['kind'] . ':' . $x['lv'], array_values(array_filter(ksl_due_warranties(), fn($x) => (int)$x['w']['system_id'] === (int)$w['id'])));
ok('42日後は近い・1年より前に切れたものは出さない', $wl, array('pcs:near'));
ok('調達期間の終わりが191日後は近い（365日）', count(array_filter(ksl_due_fit(), fn($x) => (int)$x['s']['id'] === (int)$w['id'])), 1);

echo "■ MCP\n";
$sum = ksl_mcp_cmd('summary', array());
ok('概要に設備の数', $sum['systems'], count(ksl_systems()));
ok('知らない命令は 400', ksl_mcp_cmd('delete', array())['_code'], 400);
$one = ksl_mcp_cmd('systems', array('system_id' => (int)$b['id']));
ok('設備の詳しい中身に手続き（基礎情報・自己確認・保守点検）', count($one['system']['tasks_todo']), 3);
$gg = ksl_mcp_cmd('generation', array('system_id' => (int)$p['id'], 'months' => 2));
ok('発電量（直近2か月）', array_map(fn($x) => $x['month'] . ':' . $x['change_percent'], $gg['months']), array('2026-10:-18', '2026-11:-25'));
$dr = ksl_mcp_cmd('draft_inspection', array('system_id' => (int)$p['id'], 'planned_on' => '2027-01-10', 'findings' => '11月の発電が前年より25％少ない'));
ok('下書きを作れる', isset($dr['draft_id']), true);
ok('下書きは status=draft', ksl_get('inspections', (int)$dr['draft_id'])['status'], 'draft');
ok('下書きは次の点検に入らない', ksl_next_insp(ksl_get('systems', (int)$p['id']))['date'], '');
ok('点検した日が今日より後の下書きは断る', ksl_mcp_cmd('draft_inspection', array('system_id' => (int)$p['id'], 'done_on' => '2027-01-01'))['_code'], 400);
ok('日付の無い下書きは断る', ksl_mcp_cmd('draft_inspection', array('system_id' => (int)$p['id']))['_code'], 400);
ok('下書きの一覧', count(ksl_mcp_cmd('inspections', array('state' => 'draft'))['inspections']), 2);
$ru = ksl_mcp_cmd('rules', array());
ok('決まり：境の出力', array($ru['kubun_kw']['ippan_under'], $ru['kubun_kw']['shokibo_under'], $ru['fit_sign']['exempt_under_kw']), array(10, 50, 20));
fin();
