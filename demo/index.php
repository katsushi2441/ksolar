<?php
// デモのトップ：Kurage 太陽光見守り台帳 の説明。台帳の画面は ksolar.php
$base = is_file(__DIR__ . '/ksolar_seido.php') ? __DIR__ : dirname((string)$_SERVER['SCRIPT_FILENAME']);   // 手元の試験ではリンクで置くので、開いた場所の表を読む
require $base . '/ksolar_seido.php';
$url = 'https://proto.exbridge.jp/ksolar/';
$kapp = '51f488425be3698a';
$title = '太陽光発電の保守点検・O&M 管理システム｜点検報告書と発電量の監視・小規模事業用電気工作物の届出の確認（Kurage 太陽光見守り台帳）';
$desc = '太陽光発電・蓄電池を設置した電気工事会社のための保守点検の管理システムのデモです。お客様ごとの設備（出力・パネル・パワコン・蓄電池・FIT/FIP の認定と調達期間）、発電量の記録と前年同月との比べで落ち込みの検知、点検の予定と写真つきの記録、お客様に渡す点検報告書の印刷、機器の保証の期限、50kW 未満の小規模事業用電気工作物の基礎情報の届出と使用前自己確認の確認まで。';
$share = '【Kurage 太陽光見守り台帳】設置したお客様の太陽光・蓄電池を、発電量の落ち込み・点検の予定・保証と調達期間の終わり・小規模事業用電気工作物の届出まで1つの台帳で見守るシステムのデモ。';
$faq = array(
    array('50kW 未満の太陽光発電にも届出が要りますか？', '出力 10kW 以上 50kW 未満の太陽電池発電設備は「小規模事業用電気工作物」で、使用の開始前に基礎情報の届出（小規模事業用電気工作物設置届出書・様式第46の2）と、使用前自己確認の結果の届出（様式第53）が要ります（電気事業法 第46条・第51条の2、施行規則 第57条・第78条）。基礎情報の届出の制度は 2023年3月20日に始まり、既設のものも対象ですが、その日より前に使用を始めていた FIT 認定の設備は届出が要りません（届出の事項が変わったときは要ります）。台帳は出力と使用開始の日・認定から、まだの手続きを一覧にします。'),
    array('10kW 未満の住宅の太陽光は？', '出力 10kW 未満の太陽電池発電設備は一般用電気工作物で、設置者の届出は要りません。つながっている電線路を維持・運用する会社（電力会社など）が、設置のときと、その後4年に1回以上、技術基準に合っているかを調査します（電気事業法 第57条・施行規則 第96条）。電気工事会社としては、お客様との約束で点検の頻度を決めて台帳に入れれば、予定の日を出します。'),
    array('FIT の認定で求められる保守点検とは？', '再エネ特措法の認定の基準に、設備を適切に保守点検・維持管理するため、柵又は塀の設置その他の必要な体制を整備し実施すること（施行規則 第5条第1項第3号）、出力 20kW 以上で屋根に設けないものは外から見やすい標識を掲げること（同第5号）があります。台帳は点検の頻度・標識を掲げた日・柵の有無を設備ごとに入れ、まだのものを出します。'),
    array('発電量の落ち込みはどう見つけますか？', '月ごとの発電量（kWh）を手入力か CSV で入れると、前年同月と比べて、設定した割合（初めは20％）以上少ない月を直近3か月から一覧にします。遠隔モニタやパワコンから書き出した日ごとの CSV は、月ごとに足し合わせて取り込めます。天気でも動くので、同じ地域のほかの設備と見比べられるように並べます。'),
    array('お客様に渡す点検報告書は作れますか？', '点検の記録（項目ごとの良い・悪い、測った値、所見、処置、写真）から、お客様の名前・設備・直近12か月の発電量と前年同月・保証の期限・次の点検の目安を入れた A4 の点検報告書を印刷できます。PDF にしたいときは、印刷の画面で「PDF に保存」を選びます。'),
    array('調達期間の終わりや保証の期限も追えますか？', '設備ごとに調達期間・交付期間の終わりの日（認定の通知で確かめた日）と、パネル・パワコン・蓄電池・施工の保証の終わりの日を入れると、近いもの・過ぎたものを一覧にします。卒FIT のあとの蓄電池のご提案や、保証のうちの点検のご案内に使えます。'),
    array('AI から使えますか？', 'Claude などから台帳を読む MCP の窓口があります。概要・期限・設備・発電量・点検の記録を読めるほか、点検の記録の下書きを作れます。下書きは、人が画面で中身を確かめて「確かめて記録にする」を押すまで、記録・報告書・期限の計算に入りません。'),
);
$ld = array('@context' => 'https://schema.org', '@graph' => array(
    array('@type' => 'WebPage', 'name' => $title, 'url' => $url, 'description' => $desc, 'inLanguage' => 'ja'),
    array('@type' => 'SoftwareApplication', 'name' => 'Kurage 太陽光見守り台帳', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web（PHP）',
          'url' => $url, 'image' => $url . 'ksolar-ogp.png', 'description' => $desc, 'publisher' => array('@type' => 'Organization', 'name' => '株式会社エクスブリッジ', 'url' => 'https://exbridge.jp/')),
    array('@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => array('@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => array('@type' => 'Answer', 'text' => $q[1])), $faq)),
    array('@type' => 'BreadcrumbList', 'itemListElement' => array(
        array('@type' => 'ListItem', 'position' => 1, 'name' => 'デモ一覧', 'item' => 'https://proto.exbridge.jp/'),
        array('@type' => 'ListItem', 'position' => 2, 'name' => 'Kurage 太陽光見守り台帳', 'item' => $url))),
));
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?><!doctype html>
<html lang="ja"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<link rel="canonical" href="<?= e($url) ?>">
<meta name="robots" content="index,follow,max-image-preview:large">
<meta name="color-scheme" content="light only">
<meta property="og:type" content="website"><meta property="og:site_name" content="株式会社エクスブリッジ">
<meta property="og:title" content="<?= e($title) ?>"><meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:url" content="<?= e($url) ?>"><meta property="og:image" content="<?= e($url) ?>ksolar-ogp.png"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:locale" content="ja_JP">
<meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="<?= e($url) ?>ksolar-ogp.png">
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<style>
:root{--b:#b45309;--bd:#8a3c06;--ink:#231a12;--mut:#6b5d50;--line:#eadfce;--paper:#fbf8f3}
*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}
body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",sans-serif;line-height:1.8}
img{max-width:100%;height:auto}a{color:var(--bd)}
.wrap{width:min(1060px,calc(100% - 32px));margin:0 auto}
header{background:#fff;border-bottom:1px solid var(--line)}
header .wrap{display:flex;align-items:center;gap:10px;padding:12px 0}
header a.brand{display:flex;align-items:center;gap:9px;color:var(--ink);text-decoration:none;font-weight:900}
.brand-mark{width:32px;height:32px;object-fit:contain}
.hero{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,.8fr);gap:28px;align-items:center;padding:36px 0 18px}
.hero>*{min-width:0}
.eyebrow{display:inline-block;background:#fdf0dc;color:var(--bd);border-radius:99px;padding:4px 12px;font-size:12.5px;font-weight:900}
h1{font-size:clamp(25px,5.4vw,40px);line-height:1.35;margin:12px 0}
.lead{color:var(--mut);font-size:16.5px;margin:0 0 14px}
.mascot{width:240px;height:auto;object-fit:contain;justify-self:center}
.btns{display:flex;gap:10px;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;gap:6px;background:var(--b);color:#fff;font-weight:900;text-decoration:none;padding:13px 24px;border-radius:999px;border:0;font-size:16px;font-family:inherit;cursor:pointer}
.btn.ghost{background:#fff;color:var(--bd);border:1.5px solid var(--b)}
.pshare{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0 0 18px}
.pshare .btn{padding:7px 15px;font-size:13.5px;background:#fff;color:var(--ink);border:1.5px solid #d9cdbd}
.pshare .btn.xb{background:#231a12;color:#fff;border-color:#231a12}.pshare .ok{font-size:13px;color:var(--bd);font-weight:800}
.hint{font-size:13px;color:var(--mut);margin-top:8px}
section{padding:22px 0}
h2{font-size:23px;margin:0 0 12px}
h3{font-size:17px;margin:0 0 6px}
.grid3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:18px 20px;box-shadow:0 1px 2px rgba(35,26,18,.04);min-width:0}
.card p{margin:0;font-size:15px;color:#3a2f25}
.tag{display:inline-block;font-size:12px;font-weight:900;color:var(--bd);background:#fdf0dc;border-radius:99px;padding:2px 10px;margin-bottom:8px}
.rule{border-left:6px solid var(--b)}
.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch}
table{border-collapse:collapse;width:100%;font-size:14.5px;background:#fff}th,td{border:1px solid var(--line);padding:8px 10px;text-align:left;vertical-align:top}th{background:#f7efe3}
.steps{counter-reset:s;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.steps .card::before{counter-increment:s;content:counter(s);display:inline-flex;width:30px;height:30px;border-radius:50%;background:var(--b);color:#fff;font-weight:900;align-items:center;justify-content:center;margin-bottom:8px}
details{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px 16px;margin:0 0 10px}
summary{font-weight:800;cursor:pointer}details p{margin:8px 0 0;color:#3a2f25}
footer{padding:26px 0 36px;text-align:center;font-size:13px;color:var(--mut)}footer a{color:var(--mut)}
</style><script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script></head><body>
<header><div class="wrap"><a class="brand" href="./"><img class="brand-mark" src="https://exbridge.jp/images/logo-mark-128.png" width="32" height="32" alt="株式会社エクスブリッジ">Kurage 太陽光見守り台帳</a></div></header>
<main class="wrap">
<div class="hero">
  <div>
    <span class="eyebrow">太陽光発電・蓄電池を設置する電気工事会社の方へ</span>
    <h1>設置したお客様の太陽光と蓄電池を、発電量・点検・保証・届出まで1つの台帳で見守る。</h1>
    <p class="lead">お客様ごとの設備（出力・パネル・パワコン・蓄電池・FIT/FIP の認定と調達期間）を入れ、月ごとの発電量を CSV か手入力で記録すると、前年同月より落ち込んだ設備、点検の予定、保証と調達期間の終わり、50kW 未満の小規模事業用電気工作物の届出のまだのものが並びます。点検は写真と所見で記録し、お客様に渡す点検報告書を印刷できます。</p>
    <div class="pshare">
      <a class="btn xb" target="_blank" rel="noopener" href="https://x.com/intent/post?<?= e(http_build_query(array('text' => $share, 'url' => $url . '#ref=x-share-ksolar'))) ?>">𝕏 Xで共有</a>
      <button class="btn cp" type="button" data-copy="<?= e($share . "\n" . $url . '#ref=copy-ksolar') ?>">紹介文とURLをコピー</button>
      <span class="ok" hidden>コピーしました</span>
    </div>
    <div class="btns"><a class="btn" href="ksolar.php">デモを開く</a></div>
    <p class="hint">デモには、架空の電気工事会社のお客様8件と設備8件（住宅の屋根・工場の屋根・野立て・高圧の構内の自家消費）、2年分の発電量、点検の記録と AI の下書き、保証が入っています。あなた専用で、2日で消えます。</p>
  </div>
  <img class="mascot" src="https://kurage.exbridge.jp/images/kurage-mascot-cutout.png" width="240" height="240" alt="Kurage のマスコット">
</div>

<section><h2>できること</h2><div class="grid3">
  <div class="card"><span class="tag">設備台帳</span><h3>お客様ごとの設備</h3><p>設置場所・置き場所（住宅の屋根・工場・野立て）・パネルとパワコンのメーカーと型番と出力・蓄電池の容量・設置と使用開始の日・FIT/FIP の設備ID と調達期間・保安の担当を、お客様ごとに記録します。</p></div>
  <div class="card"><span class="tag">発電量</span><h3>前年同月との比べで落ち込みを知らせる</h3><p>月ごとの発電量を手入力か CSV（遠隔モニタ・パワコンの日ごとの値は月に足す）で入れ、前年同月より設定の割合以上少ない月を一覧にします。24か月の棒グラフで見比べられます。</p></div>
  <div class="card"><span class="tag">点検</span><h3>予定と写真つきの記録</h3><p>設備ごとの点検の頻度から次の予定の日を出し、点検の項目・測った値・所見・処置・写真を記録。次の予定の日を入れると予定も作ります。点検の予定表を印刷できます。</p></div>
  <div class="card"><span class="tag">点検報告書</span><h3>お客様に渡す A4 の報告書</h3><p>点検の記録から、項目ごとの結果・所見・写真・直近12か月の発電量と前年同月・保証の期限・次の点検の目安を1枚にまとめて印刷します。</p></div>
  <div class="card"><span class="tag">手続き</span><h3>区分と届出のまだのもの</h3><p>出力から電気事業法の区分（一般用・小規模事業用・自家用）の目安を出し、基礎情報の届出・使用前自己確認・FIT の標識と柵のまだのものを、条文と一緒に一覧にします。</p></div>
  <div class="card"><span class="tag">保証・調達期間・AI</span><h3>期限の一覧と AI の窓口</h3><p>パネル・パワコン・蓄電池・施工の保証と調達期間の終わりの近いものを一覧に。Claude などから読む MCP の窓口は、読むことと点検の記録の下書きだけで、人が確かめるまで記録になりません。</p></div>
</div></section>

<section><h2>太陽電池発電設備の区分と手続き（条文で確かめた境）</h2>
<div class="scroll-x"><table><tr><th>区分</th><th>出力</th><th>手続き（この台帳で追うもの）</th><th>根拠</th></tr>
<tr><td>一般用電気工作物</td><td><?= KSL_KW_IPPAN ?>kW 未満</td><td>設置者の届出は要らない。電線路を維持・運用する会社が<?= KSL_IPPAN_CHOSA_YEARS ?>年に1回以上調査する</td><td>電気事業法 第38条第1項・第57条、施行規則 第48条・第96条</td></tr>
<tr><td>小規模事業用電気工作物</td><td><?= KSL_KW_IPPAN ?>kW 以上 <?= KSL_KW_SHOKIBO ?>kW 未満</td><td>使用の開始前に基礎情報の届出（様式第46の2）と使用前自己確認の結果の届出（様式第53）。自己確認の記録は<?= KSL_JIKO_KEEP_YEARS ?>年保存</td><td>電気事業法 第38条第3項・第46条・第51条の2、施行規則 第57条・第74条・第78条</td></tr>
<tr><td>自家用電気工作物（事業用）</td><td><?= KSL_KW_SHOKIBO ?>kW 以上など</td><td>使用前自己確認（<?= KSL_KW_IPPAN ?>kW 以上 <?= number_format(KSL_KW_JIKO_MAX) ?>kW 未満）。主任技術者・保安規程は保安の委託先と</td><td>電気事業法 第38条第2項・第42条・第43条・第51条の2、施行規則 別表第六</td></tr>
</table></div>
<p class="hint">基礎情報の届出の制度は <?= e(KSL_SHOKIBO_START) ?> に始まり、既設のものも対象です。その日より前に使用を始めた FIT 認定の設備は届出が要りません（九州産業保安監督部の案内）。条文は e-Gov 法令API で電気事業法・同施行規則・再エネ特措法施行規則の現行の版を取り、試験で突き合わせています。台帳の表示は目安で、最終判断は設置者と電気工事会社が行います。</p>
</section>

<section><h2>FIT・FIP の認定の基準のうち、現地の点検にかかわるもの</h2>
<div class="scroll-x"><table><tr><th>こと</th><th>決まり（短くしたもの）</th><th>根拠</th></tr>
<tr><td>保守点検・維持管理</td><td>柵又は塀の設置その他の必要な体制を整備し、実施する</td><td>再エネ特措法施行規則 第5条第1項第3号</td></tr>
<tr><td>標識</td><td>外から見やすい標識を掲げる（出力 <?= KSL_SIGN_KW ?>kW 未満・屋根に設けるものは除く）</td><td>同 第5号</td></tr>
<tr><td>発電量と費用の情報</td><td>発電した電気の量や運転の費用などを経済産業大臣に提供する</td><td>同 第7号</td></tr>
</table></div></section>

<section><h2>使い方</h2><div class="steps">
  <div class="card"><h3>お客様と設備を入れる</h3><p>工事の記録・保証書・認定の通知を見て、お客様と設備、保証、点検の頻度を入れます。</p></div>
  <div class="card"><h3>発電量を取り込む</h3><p>遠隔モニタやパワコンの CSV を月に一度取り込むか、検針票の値を手で入れます。</p></div>
  <div class="card"><h3>見守って点検する</h3><p>期限の一覧で落ち込み・点検の予定・保証と調達期間の終わり・まだの手続きを見て、点検を記録し、報告書をお客様に渡します。</p></div>
</div></section>

<section><h2>できないこと</h2><div class="grid2">
  <div class="card rule"><h3>判断と届出の提出はしません</h3><p>区分・手続きの表示は、入れた出力と記録から出した目安です。届出は保安ネットか産業保安監督部へ、設置者（または委託を受けた会社）が出します。区分に使う出力の数え方は特設サイトの案内で確かめて入れてください。</p></div>
  <div class="card rule"><h3>機器とはつながりません</h3><p>遠隔モニタ・パワコン・蓄電池と直接つながず、書き出した CSV で受け渡しします。発電量の落ち込みは前年同月との比べで、天気でも動きます。</p></div>
</div></section>

<section><h2>よくあるご質問</h2>
<?php foreach ($faq as $q): ?><details><summary><?= e($q[0]) ?></summary><p><?= e($q[1]) ?></p></details>
<?php endforeach; ?>
</section>

<section><div class="card" style="text-align:center"><h2 style="margin-bottom:6px">自社のお客様の見守りに使いたい方へ</h2>
<p>PHP が動く社内のサーバーやレンタルサーバーに置くだけで動くシステムです。ソースコードごとお渡しするので、月額はかかりません。今お使いの顧客台帳（Excel など）の取り込みや、お使いの遠隔モニタの CSV に合わせた取り込み、設置までご相談いただけます。</p>
<p class="btns" style="justify-content:center;margin-top:12px"><?php if ($kapp !== ''): ?><a class="btn" href="https://kappstore.exbridge.jp/app.php?id=<?= e($kapp) ?>#ref=ksolar-demo">導入版を見る</a><?php endif; ?><a class="btn ghost" href="https://exbridge.jp/contact.php?ref=ksolar-demo&amp;subject=<?= rawurlencode('「Kurage 太陽光見守り台帳」の導入について') ?>#form">導入について相談する</a></p></div></section>
</main>
<footer><a href="https://proto.exbridge.jp/">デモ一覧</a>　｜　<a href="https://exbridge.jp/">株式会社エクスブリッジ</a>
<p style="margin:6px 0">これはデモです。デモの会社・お客様・設備ID・機器の型番・発電量は架空の見本です。</p><script src="https://kurage.exbridge.jp/partner-bar.js" defer></script></footer>
<script>document.querySelectorAll("[data-copy]").forEach(function(b){b.onclick=function(){var t=b.dataset.copy,ok=b.parentNode.querySelector(".ok");function done(){if(ok){ok.hidden=false;setTimeout(function(){ok.hidden=true},2500)}}
if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t).then(done)}else{var a=document.createElement("textarea");a.value=t;document.body.appendChild(a);a.select();document.execCommand("copy");a.remove();done()}}});</script>
</body></html>
