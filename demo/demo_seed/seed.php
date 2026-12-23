<?php
/**
 * デモの見本（訪問者ごとの置き場を作るときに1回だけ入れる）。
 * 電気工事会社・お客様・住所・設備ID・機器の型番はすべて架空。発電量も計算で作った見本で、実在の設備の値ではない。
 * 日付は見本を開いた日から数える（点検の予定が近い・過ぎた、発電の落ち込み、保証と調達期間の終わりが、いつ開いても出るように）。
 */
function ksl_demo_seed_run(PDO $db): void
{
    $D = fn(int $daysAgo) => ksl_add_days(ksl_today(), -$daysAgo);
    $M = fn(int $months) => ksl_add_months(ksl_today(), $months);
    $db->beginTransaction();
    $cust = fn(string $name, string $kana, string $addr) => ksl_insert('customers', array('name' => $name, 'kana' => $kana, 'tel' => '000-0000-0000', 'email' => '', 'pref' => '愛知県', 'address' => $addr, 'contact' => '見本の連絡先', 'note' => '見本のお客様（架空）'));
    $c1 = $cust('海月 一郎 様（見本）', 'くらげ いちろう', '見本市くらげ町1丁目（架空）');
    $c2 = $cust('見本 花子 様（見本）', 'みほん はなこ', '見本市南町2丁目（架空）');
    $c3 = $cust('くらげ精工株式会社（架空）', 'くらげせいこう', '見本市工業団地3番（架空）');
    $c4 = $cust('見本ファーム合同会社（架空）', 'みほんふぁーむ', '見本郡山辺町4番地（架空）');
    $c5 = $cust('海月物流株式会社（架空）', 'くらげぶつりゅう', '見本市港町5番（架空）');
    $c6 = $cust('日向 次郎 様（見本）', 'ひなた じろう', '見本市北町6丁目（架空）');
    $c7 = $cust('見本 三郎 様（見本）', 'みほん さぶろう', '見本市西町7丁目（架空）');
    $c8 = $cust('くらげ書店（架空）', 'くらげしょてん', '見本市中央8丁目（架空）');

    $base = array('pref' => '愛知県', 'roof' => 1, 'place_kind' => 'house', 'panel_maker' => '見本ソーラー（架空）', 'panel_model' => 'MS-400（見本）', 'pcs_maker' => '見本電機（架空）', 'pcs_model' => 'PC-55（見本）', 'pcs_count' => '1', 'monitor' => '遠隔モニタ（見本）',
        'batt_maker' => '', 'batt_model' => '', 'batt_kwh' => '', 'batt_on' => '', 'koatsu' => 0, 'kubun' => '', 'hoan_tantou' => '自社（第二種電気工事士 見本）', 'inspect_months' => '48', 'kiso_on' => '', 'kiso_no' => '', 'jiko_on' => '', 'jiko_todoke_on' => '',
        'fit_kind' => 'fit', 'fit_id' => '', 'fit_kw' => '', 'fit_start' => '', 'fit_end' => '', 'fit_price' => '', 'sign_on' => '', 'fence' => 0, 'note' => '');
    $sys = fn(int $c, array $x) => ksl_insert('systems', $x + array('customer_id' => $c) + $base);
    $start1 = $M(-114);
    $s1 = $sys($c1, array('name' => '自宅の屋根', 'address' => '見本市くらげ町1丁目（架空）', 'panel_count' => '14', 'panel_kw' => '5.6', 'pcs_kw' => '5.5', 'legal_kw' => '5.5', 'installed_on' => ksl_add_days($start1, -10), 'start_on' => $start1,
        'batt_maker' => '見本蓄電（架空）', 'batt_model' => 'BT-98（見本）', 'batt_kwh' => '9.8', 'batt_on' => $M(-30), 'fit_id' => 'F000000001（見本）', 'fit_start' => $start1, 'fit_end' => ksl_add_days(ksl_add_months($start1, 120), -1), 'fit_price' => '見本の単価', 'note' => '調達期間の終わりが近いので、蓄電池での自家消費のご相談をしている（見本）'));
    $start2 = $M(-40);
    $s2 = $sys($c2, array('name' => '自宅の屋根', 'address' => '見本市南町2丁目（架空）', 'panel_count' => '11', 'panel_kw' => '4.4', 'pcs_kw' => '4.0', 'legal_kw' => '4.0', 'installed_on' => ksl_add_days($start2, -7), 'start_on' => $start2, 'fit_id' => 'F000000002（見本）', 'fit_start' => $start2, 'fit_end' => ksl_add_days(ksl_add_months($start2, 120), -1)));
    $start3 = '2024-05-20';
    $s3 = $sys($c3, array('name' => '第1工場の屋根', 'place_kind' => 'factory', 'address' => '見本市工業団地3番（架空）', 'panel_count' => '110', 'panel_kw' => '49.5', 'pcs_count' => '9', 'pcs_kw' => '49.5', 'legal_kw' => '49.5', 'installed_on' => '2024-05-10', 'start_on' => $start3, 'inspect_months' => '12',
        'kiso_on' => '2024-05-15', 'kiso_no' => '見本-0001', 'jiko_on' => '2024-05-16', 'fit_id' => 'F000000003（見本）', 'fit_kw' => '49.5', 'fit_start' => $start3, 'fit_end' => ksl_add_days(ksl_add_months($start3, 240), -1), 'note' => '使用前自己確認の結果の届出の控えを探している（見本）'));
    $s4 = $sys($c4, array('name' => '山辺町の野立て', 'place_kind' => 'ground', 'roof' => 0, 'address' => '見本郡山辺町4番地（架空）', 'panel_count' => '120', 'panel_kw' => '48.0', 'pcs_count' => '9', 'pcs_kw' => '45.0', 'legal_kw' => '45.0', 'installed_on' => '2019-08-01', 'start_on' => '2019-08-20', 'inspect_months' => '12',
        'fit_id' => 'F000000004（見本）', 'fit_kw' => '45.0', 'fit_start' => '2019-08-20', 'fit_end' => '2039-08-19', 'sign_on' => '2019-08-20', 'fence' => 0, 'note' => '北側の柵が倒れたまま（見本）'));
    $s5 = $sys($c5, array('name' => '物流センターの屋根', 'place_kind' => 'factory', 'address' => '見本市港町5番（架空）', 'panel_count' => '300', 'panel_kw' => '126.0', 'pcs_count' => '3', 'pcs_kw' => '120.0', 'legal_kw' => '120.0', 'koatsu' => 1, 'installed_on' => '2023-09-01', 'start_on' => '2023-10-02', 'inspect_months' => '12',
        'jiko_on' => '2023-09-25', 'jiko_todoke_on' => '2023-09-28', 'hoan_tantou' => '見本電気保安協会（架空）', 'fit_kind' => 'none', 'note' => '自家消費（見本）。主任技術者は保安の委託先'));
    $start6 = $M(-128);
    $s6 = $sys($c6, array('name' => '自宅の屋根', 'address' => '見本市北町6丁目（架空）', 'panel_count' => '15', 'panel_kw' => '6.0', 'pcs_kw' => '5.9', 'legal_kw' => '5.9', 'installed_on' => ksl_add_days($start6, -5), 'start_on' => $start6, 'fit_kind' => 'end', 'fit_id' => 'F000000006（見本）', 'fit_start' => $start6, 'fit_end' => ksl_add_days(ksl_add_months($start6, 120), -1),
        'batt_maker' => '見本蓄電（架空）', 'batt_model' => 'BT-65（見本）', 'batt_kwh' => '6.5', 'batt_on' => $M(-6), 'note' => '卒FIT のあと蓄電池を足した（見本）'));
    $s7 = $sys($c7, array('name' => '自宅の屋根', 'address' => '見本市西町7丁目（架空）', 'panel_count' => '9', 'panel_kw' => '3.6', 'pcs_kw' => '3.5', 'legal_kw' => '3.5', 'kubun' => 'shokibo', 'installed_on' => $M(-20), 'start_on' => $M(-20), 'fit_id' => 'F000000007（見本）', 'fit_start' => $M(-20), 'fit_end' => ksl_add_days($M(100), -1), 'note' => '区分の入れ間違い（見本）'));
    $s8 = $sys($c8, array('name' => '店舗の屋根', 'place_kind' => 'factory', 'address' => '見本市中央8丁目（架空）', 'panel_count' => '38', 'panel_kw' => '15.2', 'pcs_count' => '3', 'pcs_kw' => '14.9', 'legal_kw' => '14.9', 'installed_on' => '2025-02-03', 'start_on' => '2025-02-10', 'inspect_months' => '6',
        'kiso_on' => '2025-02-05', 'kiso_no' => '見本-0002', 'jiko_on' => '2025-02-06', 'jiko_todoke_on' => '2025-02-07', 'fit_kind' => 'fip', 'fit_id' => 'F000000008（見本）', 'fit_kw' => '14.9', 'fit_start' => '2025-02-10', 'fit_end' => '2045-02-09'));

    // 発電量（月ごと・kW あたりの見本の値に、設備ごとに少しずつ違う揺らぎを掛ける）
    $perKw = array(1 => 78, 2 => 88, 3 => 112, 4 => 126, 5 => 136, 6 => 112, 7 => 126, 8 => 132, 9 => 106, 10 => 96, 11 => 78, 12 => 70);
    $last = ksl_ym_add(substr(ksl_today(), 0, 7), -1);
    $gen = function (int $sid, float $kw, string $from, array $cut = array()) use ($perKw, $last, $db) {
        $st = $db->prepare('INSERT INTO gen (system_id, ym, kwh, source, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)');
        for ($i = 26; $i >= 1; $i--) { $ym = ksl_ym_add($last, -$i + 1); if ($ym < substr($from, 0, 7)) continue;
            $wob = 1 + ((crc32($sid . $ym) % 900) - 450) / 10000;   // ±4.5％
            $v = $perKw[(int)substr($ym, 5)] * $kw * $wob * ($cut[$ym] ?? 1.0);
            $st->execute(array($sid, $ym, round($v, 1), '見本', ksl_now(), ksl_now())); }
    };
    $gen($s1, 5.5, '2000-01-01'); $gen($s2, 4.0, '2000-01-01', array($last => 0.55, ksl_ym_add($last, -1) => 0.62)); $gen($s3, 49.5, $start3); $gen($s4, 45.0, '2000-01-01', array($last => 0.74));
    $gen($s5, 120.0, '2000-01-01'); $gen($s6, 5.9, '2000-01-01'); $gen($s7, 3.5, '2000-01-01'); $gen($s8, 14.9, '2025-02-10');

    $insp = fn(int $sid, array $x) => ksl_insert('inspections', $x + array('system_id' => $sid, 'kind' => 'teiki', 'planned_on' => '', 'done_on' => '', 'inspector' => '見本 電工（架空）', 'weather' => '晴れ', 'result' => '', 'insul' => '', 'findings' => '', 'actions' => '', 'customer_note' => '', 'next_on' => '', 'checks' => '{}', 'status' => '', 'draft_by' => ''));
    $ok = fn(array $ng = array(), array $na = array()) => json_encode(array_merge(array_fill_keys(array_keys(ksl_insp_items()), 'ok'), array_fill_keys($na, 'na'), array_fill_keys($ng, 'ng')));
    $insp($s1, array('done_on' => $M(-47), 'result' => 'ok', 'checks' => $ok(array(), array('fence', 'weed')), 'insul' => '絶縁抵抗 各回路 100MΩ 以上（見本）', 'findings' => 'パネル・架台・パワコンとも異常は見当たりませんでした。', 'customer_note' => '次は4年後の目安です。'));
    $insp($s2, array('done_on' => $M(-16), 'result' => 'ok', 'checks' => $ok(array(), array('batt', 'fence', 'weed')), 'findings' => '南面の一部に鳥のふんの汚れ。発電への影響は小さいと見ています。'));
    $insp($s3, array('done_on' => $D(380), 'result' => 'watch', 'checks' => $ok(array('panel'), array('batt', 'fence', 'weed')), 'insul' => '絶縁抵抗 全回路 50MΩ 以上（見本）', 'findings' => '東側の2枚の表面に細かいひび（見本）。発電量に今のところ違いは見えません。', 'actions' => '次の点検で写真を比べます。広がっていればメーカーの保証で交換をご提案します。'));
    $insp($s4, array('done_on' => $D(200), 'result' => 'repair', 'checks' => $ok(array('fence', 'weed'), array('batt')), 'findings' => '北側の柵が台風で倒れている。南側の草がパネルの下端にかかっている。', 'actions' => '柵の直しのお見積りをお出ししました。草刈りは年2回をお勧めします。'));
    $insp($s4, array('planned_on' => $D(-12), 'kind' => 'rinji', 'findings' => '先月の発電が少ないので、パワコンの履歴を見に行く（見本）'));
    $insp($s5, array('done_on' => $D(330), 'result' => 'ok', 'checks' => $ok(array(), array('batt', 'fence', 'weed')), 'inspector' => '見本電気保安協会（架空）', 'findings' => '年次の点検。異常なし。'));
    $insp($s6, array('done_on' => $M(-6), 'result' => 'ok', 'checks' => $ok(array(), array('fence', 'weed')), 'findings' => '蓄電池を足す工事のときに、パネルとパワコンも点検。異常なし。', 'customer_note' => '卒FIT のあとは、昼の電気を蓄電池にためて夜に使う形になりました。'));
    $insp($s8, array('done_on' => $D(230), 'result' => 'done_repair', 'checks' => $ok(array('wire'), array('batt', 'fence', 'weed')), 'findings' => '接続箱の端子に少しゆるみ。', 'actions' => 'その場で締め直しました。'));
    $insp($s2, array('planned_on' => $D(-5), 'done_on' => '', 'kind' => 'rinji', 'status' => 'draft', 'draft_by' => 'AI の窓口（見本）', 'findings' => '直近2か月の発電量が前年同月より4割ほど少ない。パワコンの停止か、パネルの影・汚れを疑う。', 'actions' => 'お客様に連絡して、臨時点検の日取りを決める。'));

    $war = fn(int $sid, array $x) => ksl_insert('warranties', $x + array('system_id' => $sid, 'maker' => '見本ソーラー（架空）', 'cert_no' => '見本', 'cond' => '', 'note' => '見本の保証'));
    $war($s1, array('kind' => 'pcs', 'maker' => '見本電機（架空）', 'until' => ksl_add_months($start1, 120), 'cond' => '10年'));
    $war($s1, array('kind' => 'panel_out', 'until' => ksl_add_months($start1, 300), 'cond' => '25年で出力の80％'));
    $war($s1, array('kind' => 'batt', 'maker' => '見本蓄電（架空）', 'until' => $M(150), 'cond' => '15年・容量の60％'));
    $war($s2, array('kind' => 'work', 'maker' => '自社', 'until' => ksl_add_days(ksl_today(), 50), 'cond' => '施工から約4年'));
    $war($s2, array('kind' => 'pcs', 'maker' => '見本電機（架空）', 'until' => ksl_add_months($start2, 120), 'cond' => '10年'));
    $war($s3, array('kind' => 'panel', 'until' => '2036-05-19', 'cond' => '12年'));
    $war($s4, array('kind' => 'pcs', 'maker' => '見本電機（架空）', 'until' => $D(40), 'cond' => '延長保証なし'));
    $war($s6, array('kind' => 'batt', 'maker' => '見本蓄電（架空）', 'until' => $M(174), 'cond' => '15年'));
    $db->commit();
}
