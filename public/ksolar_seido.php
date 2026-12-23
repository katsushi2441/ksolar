<?php
/**
 * Kurage 太陽光見守り台帳 — 制度の決まり（電気事業法の区分・届出・使用前自己確認、再エネ特措法の認定の基準）と、確かめた条文の版。
 * どの値も e-Gov 法令API の条文（下の ksl_laws() の版）と、経済産業省 産業保安監督部の公表ページで確かめたものだけを持つ。
 * 確かめていないもの（調達期間の年数・点検の頻度の目安・出力の数え方の細目）は持たない。調達期間の終わりの日は認定の通知を見て人が入れる。
 * MIT License / (c) 株式会社エクスブリッジ
 */

/** 太陽電池発電設備の出力の境（kW）。一般用電気工作物の出力の上限＝小規模事業用電気工作物の下限（規則 第48条第4項第1号）、小規模発電設備の上限（規則 第48条第2項第1号）。 */
const KSL_KW_IPPAN = 10;
const KSL_KW_SHOKIBO = 50;
/** 使用前自己確認の対象の太陽電池発電設備（規則 第74条・別表第六 第2号「出力十キロワット以上二千キロワット未満」）。 */
const KSL_KW_JIKO_MAX = 2000;
/** 使用前自己確認の結果の記録の保存（規則 第78条第2項「五年間保存」）。 */
const KSL_JIKO_KEEP_YEARS = 5;
/** 小規模事業用電気工作物の届出の制度が始まった日（九州産業保安監督部「基礎情報の届出」：2023年3月20日に新設）。 */
const KSL_SHOKIBO_START = '2023-03-20';
/** 再エネ特措法の認定の基準：標識を掲げなくてよい太陽光発電設備の出力（20kW 未満）。屋根に設けるものも除く（施行規則 第5条第1項第5号）。 */
const KSL_SIGN_KW = 20;
/** 電線路維持運用者による一般用電気工作物の調査の頻度（規則 第96条第2項第1号イ「四年に一回以上」・登録点検業務受託法人が受託するものはロ「五年に一回以上」）。 */
const KSL_IPPAN_CHOSA_YEARS = 4;

/** 電気事業法の区分。 */
function ksl_kubuns(): array
{
    return array(
        'ippan'   => array('name' => '一般用電気工作物', 'short' => '一般用', 'basis' => '法 第38条第1項・規則 第48条（太陽電池は出力10kW未満）'),
        'shokibo' => array('name' => '小規模事業用電気工作物', 'short' => '小規模事業用', 'basis' => '法 第38条第3項・規則 第48条（太陽電池は出力10kW以上50kW未満）'),
        'jika'    => array('name' => '自家用電気工作物（事業用）', 'short' => '自家用', 'basis' => '法 第38条第2項・第4項（一般用以外の事業用電気工作物。出力50kW以上や、高圧で受電する構内に置くものなど）'),
    );
}
/**
 * 出力（kW）からの区分の目安。$koatsu は「高圧で受電する構内にある・構外にわたる電線路がある（主任技術者の選任と保安規程が要る構内）」の印。
 * 規則 第48条第2項ただし書（同じ構内で電気的につながる設備の合計が50kW以上なら小規模発電設備でない）は、合計の出力を入れてもらう前提。
 */
function ksl_kubun_guess(?float $kw, bool $koatsu = false): string
{
    if ($kw === null || $kw <= 0) return '';
    if ($koatsu || $kw >= KSL_KW_SHOKIBO) return 'jika';
    return $kw < KSL_KW_IPPAN ? 'ippan' : 'shokibo';
}

/** 点検の種類。 */
function ksl_insp_kinds(): array { return array('teiki' => '定期点検', 'rinji' => '臨時点検（不具合・災害のあと）', 'jiko' => '使用前自己確認', 'irai' => 'お客様の依頼', 'other' => 'その他'); }
/** 点検の結果。 */
function ksl_insp_results(): array { return array('ok' => '異常なし', 'watch' => '経過を見る', 'repair' => '修理・交換が要る', 'done_repair' => 'その場で直した'); }
/** 点検の項目（会社ごとに足せる見本。法令で決まった項目ではない）。 */
function ksl_insp_items(): array
{
    return array(
        'panel'  => 'パネル（割れ・汚れ・影・ホットスポットの跡）',
        'mount'  => '架台・固定金具（さび・ゆるみ）',
        'wire'   => '配線・接続箱（被覆の傷み・端子のゆるみ）',
        'pcs'    => 'パワコン（表示・異音・におい・エラーの履歴）',
        'batt'   => '蓄電池（表示・残量の動き・エラーの履歴）',
        'insul'  => '絶縁抵抗の測定',
        'volt'   => '開放電圧・電流の測定',
        'ground' => '接地',
        'fence'  => '柵・塀・標識（野立てのとき）',
        'weed'   => '草・樹木の影',
    );
}
/** 認定の種類（再エネ特措法）。 */
function ksl_fit_kinds(): array { return array('' => '（選ぶ）', 'fit' => 'FIT（固定価格買取）', 'fip' => 'FIP（市場価格＋プレミアム）', 'end' => '調達期間が終わった（卒FIT）', 'none' => '認定なし（自家消費など）'); }
/** 保証の種類。 */
function ksl_warranty_kinds(): array { return array('panel_out' => 'パネルの出力保証', 'panel' => 'パネルの製品保証', 'pcs' => 'パワコンの保証', 'batt' => '蓄電池の保証', 'work' => '施工の保証（自社）', 'disaster' => '自然災害の補償', 'other' => 'その他'); }
function ksl_prefs(): array
{
    return array('北海道', '青森県', '岩手県', '宮城県', '秋田県', '山形県', '福島県', '茨城県', '栃木県', '群馬県', '埼玉県', '千葉県', '東京都', '神奈川県', '新潟県', '富山県', '石川県', '福井県', '山梨県', '長野県', '岐阜県', '静岡県', '愛知県', '三重県',
        '滋賀県', '京都府', '大阪府', '兵庫県', '奈良県', '和歌山県', '鳥取県', '島根県', '岡山県', '広島県', '山口県', '徳島県', '香川県', '愛媛県', '高知県', '福岡県', '佐賀県', '長崎県', '熊本県', '大分県', '宮崎県', '鹿児島県', '沖縄県');
}

/** 確かめた法令と版（e-Gov 法令API v2 の law_revision_id）。tests/verify_egov.py が現行の版と突き合わせる。 */
function ksl_laws(): array
{
    return array(
        'jigyo'   => array('id' => '339AC0000000170', 'name' => '電気事業法', 'ver' => '339AC0000000170_20261202_508AC0000000068'),
        'jigyo_r' => array('id' => '407M50000400077', 'name' => '電気事業法施行規則', 'ver' => '407M50000400077_20261202_508M60000400086'),
        'fit'     => array('id' => '423AC0000000108', 'name' => '再生可能エネルギー電気の利用の促進に関する特別措置法', 'ver' => '423AC0000000108_20261218_508AC0000000098'),
        'fit_r'   => array('id' => '424M60000400046', 'name' => '再生可能エネルギー電気の利用の促進に関する特別措置法施行規則', 'ver' => '424M60000400046_20261202_508M60000400086'),
    );
}
function ksl_law_url(string $k): string { return 'https://laws.e-gov.go.jp/law/' . ksl_laws()[$k]['id']; }
/** 公表ページ（法令以外で確かめたもの）。 */
function ksl_sources(): array
{
    return array(
        array('name' => '九州産業保安監督部「基礎情報の届出」', 'url' => 'https://www.safety-kyushu.meti.go.jp/denki/shinene_tetsuzuki/kisojyoho.html', 'what' => '2023年3月20日に基礎情報届出の制度が新設・対象（既設を含む10kW以上50kW未満の太陽電池）・届出が要らない場合（2023年3月20日より前に使用を始めた FIT 認定の設備など）・「使用開始前」の意味'),
        array('name' => '中国四国産業保安監督部「太陽電池発電設備」', 'url' => 'https://www.safety-chugoku.meti.go.jp/electric/solarPower.html', 'what' => '出力ごとの区分と手続き（技術基準適合・保安規程・工事計画・使用前自己確認・基礎情報）の整理表'),
        array('name' => '北海道産業保安監督部「小規模事業用電気工作物にかかる届出制度について」', 'url' => 'https://www.safety-hokkaido.meti.go.jp/denki_hoan/denki_kai221012/index.html', 'what' => '令和5年3月から、技術基準適合維持義務・基礎情報の届出・使用前自己確認の届出の3つの制度が始まる'),
    );
}
