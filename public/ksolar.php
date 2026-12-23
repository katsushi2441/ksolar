<?php
/**
 * Kurage 太陽光見守り台帳（ksolar）
 *
 * 太陽光発電・蓄電池を設置した電気工事会社が、お客様ごとの設備（設置場所・出力・パネル・パワコン・蓄電池・設置日・FIT/FIP の認定と調達期間・電気事業法の区分）を台帳にし、
 * 発電量の記録（CSV の取り込み・手入力・前年同月との比較で落ち込みを知らせる）、点検の予定と記録（写真・所見）、お客様に渡す点検報告書（印刷）、機器の保証の期限を一つにまとめる。
 * 区分と手続き（基礎情報の届出・使用前自己確認・標識）の表示は、条文と産業保安監督部の公表ページで確かめた境の出力から出した目安で、最終判断は設置者（お客様）と電気工事会社が行う。
 *
 *   ?p=            ホーム          ?p=customers お客様        ?p=customer&id=  お客様（設備）
 *   ?p=systems     設備の一覧      ?p=system&id= 設備（機器・認定・手続き・発電量・点検・保証）
 *   ?p=gen         発電量（手入力） ?p=gen_csv   発電量の CSV の取り込み
 *   ?p=inspections 点検の予定と記録 ?p=insp_edit&id= 点検の記録（写真）  ?p=due 期限の一覧   ?p=rules 決まりと出どころ
 *
 * 置くもの: ksolar.php / ksolar_seido.php / ksolar_print.php / ksolar-mascot.png / ksolar_config.php
 * データ : ksolar_data/（SQLite と写真。初回に .htaccess で外から読めないようにする）
 * 必要  : PHP 8.1 以上・PDO SQLite・mbstring
 *
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Tokyo');
require __DIR__ . '/ksolar_seido.php';
require __DIR__ . '/ksolar_print.php';
define('KSL_HOME', PHP_SAPI === 'cli' && !getenv('KSL_WEB_TEST') ? __DIR__ : dirname((string)($_SERVER['SCRIPT_FILENAME'] ?? __FILE__)));
if (is_file(KSL_HOME . '/ksolar_config.php')) require KSL_HOME . '/ksolar_config.php';
function ksl_def(string $k, $v): void { if (!defined($k)) define($k, $v); }
ksl_def('KSL_ORG_NAME', '株式会社サンプル電設');   // 画面と印刷に出す会社の名前（点検報告書の差出人）
ksl_def('KSL_ORG_TEL', '');                         // 点検報告書に出す電話番号
ksl_def('KSL_PASS', '');                            // 入る合言葉（空のままでは入れない。デモを除く）
ksl_def('KSL_DATA_DIR', KSL_HOME . '/ksolar_data');
ksl_def('KSL_DEMO', false);                         // デモ（訪問者ごとに別のデータを作り、2日で消す）
ksl_def('KSL_API_TOKEN', '');                       // AI（MCP）の窓口の合言葉（空なら窓口は閉じている）
ksl_def('KSL_PHOTO_MAX_MB', 8);                     // 点検の写真の大きさの上限
ksl_def('KSL_BRAND_COLOR', '#b45309');
const KSL_NAME = 'Kurage 太陽光見守り台帳';

/* ================= 共通 ================= */
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function ksl_self(): string { return strtok((string)($_SERVER['REQUEST_URI'] ?? '/ksolar.php'), '?'); }
function ksl_u(string $p = '', array $q = array()): string { $q = ($p !== '' ? array('p' => $p) : array()) + $q; return ksl_self() . ($q ? '?' . http_build_query($q) : ''); }
function ksl_https(): bool { return isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'; }
function ksl_now(): string { return date('Y-m-d H:i:s'); }
function ksl_today(): string { return defined('KSL_TODAY') ? KSL_TODAY : date('Y-m-d'); }
/** 日付の入力を Y-m-d にする（2026-04-01・2026/4/1・2026年4月1日・令和8年4月1日・20260401。時刻は捨てる）。読めなければ ''。 */
function ksl_date(string $s): string
{
    $s = trim(mb_convert_kana($s, 'as', 'UTF-8'));
    if ($s === '') return '';
    $era = array('令和' => 2018, 'R' => 2018, '平成' => 1988, 'H' => 1988);
    if (preg_match('/^(令和|平成|R|H)\s*(\d{1,2}|元)\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})/u', $s, $m)) { $y = ($m[2] === '元' ? 1 : (int)$m[2]) + $era[$m[1]]; $mo = (int)$m[3]; $d = (int)$m[4]; }
    elseif (preg_match('/^(\d{4})\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})/u', $s, $m)) { $y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3]; }
    elseif (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $s, $m)) { $y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3]; }
    else return '';
    return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : '';
}
/** 年月の入力を Y-m にする（2026-04・2026/4・2026年4月・202604・2026-04-15 の日は捨てる）。読めなければ ''。 */
function ksl_ym(string $s): string
{
    $s = trim(mb_convert_kana($s, 'as', 'UTF-8'));
    if (preg_match('/^(\d{4})\s*[年.\/-]\s*(\d{1,2})(?:\s*月)?(?:\s*[.\/-]\s*\d{1,2}.*|\s*\d{1,2}\s*日.*)?$/u', $s, $m) || preg_match('/^(\d{4})(\d{2})(?:\d{2})?$/', $s, $m)) { $mo = (int)$m[2]; return $mo >= 1 && $mo <= 12 ? sprintf('%04d-%02d', (int)$m[1], $mo) : ''; }
    $d = ksl_date($s); return $d !== '' ? substr($d, 0, 7) : '';
}
function ksl_wareki(string $ymd): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m)) return $ymd;
    $y = (int)$m[1]; $md = (int)$m[2] . '月' . (int)$m[3] . '日';
    if ($ymd >= '2019-05-01') return '令和' . ($y - 2018 === 1 ? '元' : $y - 2018) . '年' . $md;
    return '平成' . ($y - 1988 === 1 ? '元' : $y - 1988) . '年' . $md;
}
function ksl_days(string $from, string $to): int { return (int)round((strtotime($to . ' 12:00') - strtotime($from . ' 12:00')) / 86400); }
function ksl_add_days(string $ymd, int $n): string { return $ymd === '' ? '' : date('Y-m-d', strtotime($ymd . ' 12:00 ' . ($n >= 0 ? '+' : '') . $n . ' days')); }
/** 月を足す。足した先の月に同じ日が無ければ、その月の最後の日にする。 */
function ksl_add_months(string $ymd, int $months): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m)) return '';
    $t = (int)$m[2] - 1 + $months; $y = (int)$m[1] + intdiv($t, 12); $t %= 12; if ($t < 0) { $t += 12; $y--; }
    $mo = $t + 1; $d = min((int)$m[3], (int)date('t', mktime(0, 0, 0, $mo, 1, $y)));
    return sprintf('%04d-%02d-%02d', $y, $mo, $d);
}
function ksl_ym_add(string $ym, int $months): string { return substr(ksl_add_months($ym . '-01', $months), 0, 7); }
function ksl_num(string $s): ?float { $s = str_replace(array(',', ' ', 'kWh', 'kwh', 'KWH', 'kW', 'kw'), '', mb_convert_kana(trim($s), 'as', 'UTF-8')); return is_numeric($s) ? (float)$s : null; }
function ksl_fmt(?float $n, int $dec = 1): string { if ($n === null) return ''; $s = number_format($n, $dec, '.', ','); return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s; }
/** 空でないものだけを「・」でつなぐ。 */
function ksl_join(array $a): string { return implode('・', array_values(array_filter(array_map('trim', array_map('strval', $a)), fn($x) => $x !== ''))); }

/* ================= 入力欄の決まり ================= */
/** k=列 l=見出し t=text|date|select|textarea|check|customer|num o=選ぶ欄 ph=例 w=幅（1=全幅・2=半分・3=3分の1） req=必須 help=説明 g=見出し（その欄の前に区切りを入れる） */
function ksl_spec(string $t): array
{
    $pref = array('' => '（選ぶ）'); foreach (ksl_prefs() as $p) $pref[$p] = $p;
    $kb = array('' => '（出力から目安を出す）'); foreach (ksl_kubuns() as $k => $v) $kb[$k] = $v['name'];
    $S = array(
        'customer' => array(
            array('k' => 'name', 'l' => 'お客様の名前', 'req' => 1, 'ph' => '例：山田 太郎 様／株式会社〇〇', 'w' => 2), array('k' => 'kana', 'l' => 'ふりがな', 'w' => 3), array('k' => 'tel', 'l' => '電話番号', 'w' => 3),
            array('k' => 'email', 'l' => 'メール', 'w' => 3), array('k' => 'pref', 'l' => '都道府県', 't' => 'select', 'o' => $pref, 'w' => 3), array('k' => 'address', 'l' => '住所（連絡先）', 'w' => 3),
            array('k' => 'contact', 'l' => '連絡の方法・担当', 'ph' => '例：平日の夕方に電話・ご主人', 'w' => 2), array('k' => 'note', 'l' => 'メモ', 'w' => 2),
        ),
        'system' => array(
            array('k' => 'customer_id', 'l' => 'お客様', 't' => 'customer', 'req' => 1, 'w' => 3), array('k' => 'name', 'l' => '設備の名前', 'req' => 1, 'ph' => '例：自宅屋根・第2倉庫の屋根', 'w' => 3), array('k' => 'place_kind', 'l' => '置き場所の種類', 't' => 'select', 'o' => array('' => '（選ぶ）', 'house' => '住宅の屋根', 'factory' => '工場・倉庫・店舗の屋根', 'ground' => '野立て（地面）', 'carport' => 'カーポート', 'other' => 'その他'), 'w' => 3),
            array('k' => 'pref', 'l' => '設置場所の都道府県', 't' => 'select', 'o' => $pref, 'w' => 3), array('k' => 'address', 'l' => '設置場所', 'w' => 3), array('k' => 'roof', 'l' => '屋根に設けている', 't' => 'check', 'w' => 3),
            array('g' => 'パネルとパワコン', 'k' => 'panel_maker', 'l' => 'パネルのメーカー', 'w' => 3), array('k' => 'panel_model', 'l' => 'パネルの型番', 'w' => 3), array('k' => 'panel_count', 'l' => '枚数', 't' => 'num', 'w' => 3),
            array('k' => 'panel_kw', 'l' => 'パネルの合計出力（kW）', 't' => 'num', 'ph' => '例：5.4', 'w' => 3), array('k' => 'pcs_maker', 'l' => 'パワコンのメーカー', 'w' => 3), array('k' => 'pcs_model', 'l' => 'パワコンの型番', 'w' => 3),
            array('k' => 'pcs_count', 'l' => 'パワコンの台数', 't' => 'num', 'w' => 3), array('k' => 'pcs_kw', 'l' => 'パワコンの合計出力（kW）', 't' => 'num', 'w' => 3), array('k' => 'monitor', 'l' => '発電量の見方', 'ph' => '例：遠隔モニタ・検針票・パワコンの表示', 'w' => 3),
            array('g' => '蓄電池', 'k' => 'batt_maker', 'l' => '蓄電池のメーカー', 'w' => 3), array('k' => 'batt_model', 'l' => '蓄電池の型番', 'w' => 3), array('k' => 'batt_kwh', 'l' => '蓄電池の容量（kWh）', 't' => 'num', 'w' => 3),
            array('k' => 'batt_on', 'l' => '蓄電池を設置した日', 't' => 'date', 'w' => 3),
            array('g' => '設置と電気事業法の区分', 'k' => 'installed_on', 'l' => '設置工事を終えた日', 't' => 'date', 'w' => 3), array('k' => 'start_on', 'l' => '使用を始めた日（発電の電気を使い始めた日）', 't' => 'date', 'w' => 3),
            array('k' => 'legal_kw', 'l' => '電気事業法の区分に使う出力（kW）', 't' => 'num', 'w' => 3, 'help' => '同じ構内で電気的につながる太陽電池発電設備の合計です（規則 第48条）。パネルとパワコンのどちらで数えるかは、産業保安監督部・特設サイトの案内で確かめて入れてください'),
            array('k' => 'koatsu', 'l' => '高圧で受電する構内にある・構外にわたる電線路がある（主任技術者の選任と保安規程が要る構内）', 't' => 'check', 'w' => 2), array('k' => 'kubun', 'l' => '電気事業法の区分', 't' => 'select', 'o' => $kb, 'w' => 2, 'help' => '空なら出力から目安を出します。確かめた区分があれば選んでください'),
            array('k' => 'hoan_tantou', 'l' => '保安の監督の担当（委託先）', 'ph' => '例：自社（電気工事士 〇〇）', 'w' => 2), array('k' => 'inspect_months', 'l' => '点検の頻度（何か月ごと）', 't' => 'num', 'ph' => '例：12', 'w' => 3, 'help' => '基礎情報の届出の「点検の頻度」（規則 第57条）やお客様との約束に合わせて入れます。空なら予定を出しません'),
            array('k' => 'kiso_on', 'l' => '基礎情報の届出をした日', 't' => 'date', 'w' => 3), array('k' => 'kiso_no', 'l' => '届出の受付番号', 'w' => 3), array('k' => 'jiko_on', 'l' => '使用前自己確認を行った日', 't' => 'date', 'w' => 3),
            array('k' => 'jiko_todoke_on', 'l' => '使用前自己確認の結果の届出をした日', 't' => 'date', 'w' => 3),
            array('g' => '再エネ特措法の認定（FIT・FIP）', 'k' => 'fit_kind', 'l' => '認定', 't' => 'select', 'o' => ksl_fit_kinds(), 'w' => 3), array('k' => 'fit_id', 'l' => '設備ID（認定の番号）', 'w' => 3), array('k' => 'fit_kw', 'l' => '認定の出力（kW）', 't' => 'num', 'w' => 3),
            array('k' => 'fit_start', 'l' => '調達期間・交付期間の始め', 't' => 'date', 'w' => 3), array('k' => 'fit_end', 'l' => '調達期間・交付期間の終わり', 't' => 'date', 'w' => 3, 'help' => '認定の通知や電子申請のマイページで確かめて入れます'), array('k' => 'fit_price', 'l' => '調達価格・基準価格（メモ）', 'ph' => '例：1kWh あたり〇円（税別）', 'w' => 3),
            array('k' => 'sign_on', 'l' => '標識を掲げた日', 't' => 'date', 'w' => 3), array('k' => 'fence', 'l' => '柵・塀がある（関係者以外が立ち入れない場所を含む）', 't' => 'check', 'w' => 2),
            array('k' => 'note', 'l' => 'メモ', 't' => 'textarea', 'w' => 1),
        ),
        'insp' => array(
            array('k' => 'kind', 'l' => '点検の種類', 't' => 'select', 'o' => ksl_insp_kinds(), 'w' => 3), array('k' => 'planned_on', 'l' => '予定の日', 't' => 'date', 'w' => 3), array('k' => 'done_on', 'l' => '点検した日', 't' => 'date', 'w' => 3),
            array('k' => 'inspector', 'l' => '点検した人', 'w' => 3), array('k' => 'weather', 'l' => '天気', 'ph' => '例：晴れ', 'w' => 3), array('k' => 'result', 'l' => '結果', 't' => 'select', 'o' => array('' => '（選ぶ）') + ksl_insp_results(), 'w' => 3),
            array('k' => 'insul', 'l' => '測った値（絶縁抵抗・開放電圧など）', 't' => 'textarea', 'w' => 2), array('k' => 'findings', 'l' => '所見', 't' => 'textarea', 'w' => 2),
            array('k' => 'actions', 'l' => '処置・お勧め', 't' => 'textarea', 'w' => 2), array('k' => 'customer_note', 'l' => 'お客様へのひとこと（報告書に載る）', 't' => 'textarea', 'w' => 2),
            array('k' => 'next_on', 'l' => '次の点検の予定（決まっていれば）', 't' => 'date', 'w' => 3),
        ),
        'warranty' => array(
            array('k' => 'kind', 'l' => '保証の種類', 't' => 'select', 'o' => array('' => '（選ぶ）') + ksl_warranty_kinds(), 'req' => 1, 'w' => 3), array('k' => 'maker', 'l' => '保証する会社', 'w' => 3), array('k' => 'until', 'l' => '保証の終わり', 't' => 'date', 'req' => 1, 'w' => 3),
            array('k' => 'cert_no', 'l' => '保証書の番号', 'w' => 3), array('k' => 'cond', 'l' => '中身（出力の何％まで・何年など）', 'w' => 3), array('k' => 'note', 'l' => 'メモ', 'w' => 3),
        ),
    );
    return $S[$t];
}

/* ================= データの置き場 ================= */
function ksl_sandbox(): string
{
    static $id = null;
    if ($id !== null) return $id;
    $id = '';
    if (!KSL_DEMO) return $id;
    $c = (string)($_COOKIE['ksl_d'] ?? '');
    if (preg_match('/^[a-f0-9]{16}$/', $c) && is_dir(KSL_DATA_DIR . '/demo/' . $c)) $id = $c;
    elseif (preg_match('/bot|crawl|spider|slurp|preview|fetch|curl|python|http|monitor/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'bot'))) return $id = '0000000000000000';
    else $id = bin2hex(random_bytes(8));
    if ($id !== $c && PHP_SAPI !== 'cli') setcookie('ksl_d', $id, array('expires' => time() + 86400 * 2, 'path' => rtrim(str_replace('\\', '/', dirname(ksl_self())), '/') . '/', 'secure' => ksl_https(), 'httponly' => true, 'samesite' => 'Lax'));
    return $id;
}
function ksl_dir(): string
{
    $d = KSL_DATA_DIR . (KSL_DEMO ? '/demo/' . ksl_sandbox() : '');
    if (!is_dir($d)) {
        mkdir($d, 0700, true);
        if (KSL_DEMO) ksl_demo_sweep();
    }
    if (!is_file(KSL_DATA_DIR . '/.htaccess')) @file_put_contents(KSL_DATA_DIR . '/.htaccess', "Require all denied\n");
    return $d;
}
function ksl_rmtree(string $d): void
{
    foreach (glob($d . '/{,.}[!.,!..]*', GLOB_BRACE) ?: array() as $f) is_dir($f) ? ksl_rmtree($f) : @unlink($f);
    @rmdir($d);
}
function ksl_demo_sweep(): void { foreach (glob(KSL_DATA_DIR . '/demo/*', GLOB_ONLYDIR) ?: array() as $d) if (filemtime($d) < time() - 86400 * 2) ksl_rmtree($d); }
/** 欄の決まりから列を作る（足りない列は足す）。 */
function ksl_ensure_table(PDO $db, string $table, array $spec, string $extra): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS ' . $table . ' (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at TEXT, updated_at TEXT' . ($extra !== '' ? ', ' . $extra : '') . ')');
    $have = array_column($db->query('PRAGMA table_info(' . $table . ')')->fetchAll(), 'name');
    foreach ($spec as $f) {
        if (in_array($f['k'], $have, true)) continue;
        $t = $f['t'] ?? 'text';
        $db->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $f['k'] . ' ' . (in_array($t, array('check', 'customer'), true) ? 'INTEGER' : "TEXT NOT NULL DEFAULT ''"));
    }
}
function ksl_db(): PDO
{
    static $db = null;
    if ($db) return $db;
    $path = ksl_dir() . '/ksolar.sqlite'; $new = !is_file($path);
    $db = new PDO('sqlite:' . $path, null, null, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC));
    $db->exec('PRAGMA journal_mode=' . (KSL_DEMO ? 'DELETE' : 'WAL') . '; PRAGMA busy_timeout=5000; PRAGMA foreign_keys=ON;');
    $db->exec('CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT)');
    ksl_ensure_table($db, 'customers', ksl_spec('customer'), '');
    ksl_ensure_table($db, 'systems', ksl_spec('system'), '');
    ksl_ensure_table($db, 'inspections', ksl_spec('insp'), "system_id INTEGER NOT NULL REFERENCES systems(id) ON DELETE CASCADE, checks TEXT NOT NULL DEFAULT '{}', status TEXT NOT NULL DEFAULT '', draft_by TEXT NOT NULL DEFAULT ''");
    ksl_ensure_table($db, 'warranties', ksl_spec('warranty'), 'system_id INTEGER NOT NULL REFERENCES systems(id) ON DELETE CASCADE');
    $db->exec("CREATE TABLE IF NOT EXISTS gen (id INTEGER PRIMARY KEY AUTOINCREMENT, system_id INTEGER NOT NULL REFERENCES systems(id) ON DELETE CASCADE, ym TEXT NOT NULL, kwh REAL NOT NULL, source TEXT NOT NULL DEFAULT '', created_at TEXT, updated_at TEXT, UNIQUE(system_id, ym))");
    $db->exec("CREATE TABLE IF NOT EXISTS files (id INTEGER PRIMARY KEY AUTOINCREMENT, owner TEXT NOT NULL, owner_id INTEGER NOT NULL, name TEXT NOT NULL, path TEXT NOT NULL, mime TEXT NOT NULL DEFAULT '', size INTEGER NOT NULL DEFAULT 0, caption TEXT NOT NULL DEFAULT '', created_at TEXT, updated_at TEXT)");
    $db->exec('CREATE INDEX IF NOT EXISTS s_c ON systems(customer_id); CREATE INDEX IF NOT EXISTS i_s ON inspections(system_id); CREATE INDEX IF NOT EXISTS w_s ON warranties(system_id); CREATE INDEX IF NOT EXISTS f_o ON files(owner, owner_id)');
    if ($new && KSL_DEMO) ksl_demo_seed($db);
    if (KSL_DEMO) @touch(ksl_dir());
    return $db;
}
function ksl_one(string $sql, array $a = array()): ?array { $s = ksl_db()->prepare($sql); $s->execute($a); return $s->fetch() ?: null; }
function ksl_all(string $sql, array $a = array()): array { $s = ksl_db()->prepare($sql); $s->execute($a); return $s->fetchAll(); }
function ksl_exec(string $sql, array $a = array()): void { ksl_db()->prepare($sql)->execute($a); }
function ksl_set(string $k, ?string $v = null): string
{
    if ($v !== null) { ksl_exec('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v', array($k, $v)); return $v; }
    return (string)(ksl_one('SELECT v FROM settings WHERE k = ?', array($k))['v'] ?? '');
}
/** 「近い」とみる日数と、発電の落ち込みとみる割合（会社で決める値。法令の値ではない）。 */
function ksl_soon(string $what): int { $d = array('insp' => 30, 'warr' => 90, 'fit' => 365, 'drop' => 20); $v = (int)ksl_set('soon_' . $what); return $v > 0 ? $v : $d[$what]; }
function ksl_insert(string $table, array $v): int
{
    $v += array('created_at' => ksl_now(), 'updated_at' => ksl_now());
    ksl_exec('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($v)) . ') VALUES (' . implode(', ', array_fill(0, count($v), '?')) . ')', array_values($v));
    return (int)ksl_db()->lastInsertId();
}
function ksl_update(string $table, int $id, array $v): void
{
    $v['updated_at'] = ksl_now();
    ksl_exec('UPDATE ' . $table . ' SET ' . implode(', ', array_map(fn($k) => $k . ' = ?', array_keys($v))) . ' WHERE id = ?', array_merge(array_values($v), array($id)));
}
function ksl_get(string $table, int $id): ?array { return $id ? ksl_one('SELECT * FROM ' . $table . ' WHERE id = ?', array($id)) : null; }
function ksl_cname(?int $id): string { static $c = array(); if (!$id) return ''; if (!isset($c[$id])) $c[$id] = (string)(ksl_get('customers', $id)['name'] ?? ''); return $c[$id]; }
function ksl_sname(array $s): string { return ksl_cname((int)$s['customer_id']) . '・' . $s['name']; }

/* ================= 区分・手続き・期限の目安 ================= */
function ksl_kw(array $s): ?float { return ksl_num((string)$s['legal_kw']) ?? ksl_num((string)$s['panel_kw']); }
/** 設備の区分（入れた区分、無ければ出力からの目安）。戻り値 [key, 目安か]。 */
function ksl_kubun(array $s): array
{
    if ($s['kubun'] !== '' && isset(ksl_kubuns()[$s['kubun']])) return array((string)$s['kubun'], false);
    return array(ksl_kubun_guess(ksl_kw($s), (bool)(int)$s['koatsu']), true);
}
function ksl_kubun_label(array $s): string { [$k, $g] = ksl_kubun($s); return $k === '' ? '出力が未記入' : ksl_kubuns()[$k]['short'] . ($g ? '（出力からの目安）' : ''); }
/** 入れた区分と出力からの目安が食い違うか。 */
function ksl_kubun_mismatch(array $s): bool { $g = ksl_kubun_guess(ksl_kw($s), (bool)(int)$s['koatsu']); return $s['kubun'] !== '' && $g !== '' && $g !== $s['kubun']; }
/**
 * 設備ごとの手続きの目安。戻り値は [['key','label','state'=>todo|ok|na|info,'basis','date','why'], ...]。
 *  小規模事業用：基礎情報の届出（使用開始前・2023-03-20 より前に使用を始めた FIT 認定の設備は要らない）、使用前自己確認と結果の届出（使用開始前・2023-03-20 以後に使用を始めたもの）、自己確認の記録の保存（5年）。
 *  自家用：使用前自己確認（10kW以上2,000kW未満）。主任技術者・保安規程はこの台帳では扱わない（案内だけ）。
 *  一般用：電線路維持運用者（電力会社など）が4年に1回以上調査する（案内だけ）。
 *  FIT・FIP：保守点検・維持管理の体制（点検の頻度）、標識（20kW以上で屋根でないもの）、柵・塀（野立て）。
 */
function ksl_tasks(array $s): array
{
    [$kb] = ksl_kubun($s); $out = array(); $kw = ksl_kw($s); $start = (string)$s['start_on'];
    $fitk = (string)$s['fit_kind']; $fit = in_array($fitk, array('fit', 'fip'), true);
    if ($kb === 'shokibo') {
        $exempt = $start !== '' && $start < KSL_SHOKIBO_START && in_array($fitk, array('fit', 'fip', 'end'), true);
        $out[] = array('key' => 'kiso', 'label' => '基礎情報の届出（小規模事業用電気工作物設置届出書・様式第46の2）', 'basis' => '法 第46条第1項・規則 第57条',
            'state' => $s['kiso_on'] !== '' ? 'ok' : ($exempt ? 'na' : 'todo'), 'date' => (string)$s['kiso_on'],
            'why' => $s['kiso_on'] !== '' ? '届出をした日 ' . $s['kiso_on'] : ($exempt ? KSL_SHOKIBO_START . ' より前に使用を始めた FIT 認定の設備は届出が要りません（届出の事項が変わったときは要ります）' : '使用の開始前に届け出ます。既設のもの（2023年3月20日より前に使用を始めた FIT 認定のものを除く）も対象です'));
        $need = $start === '' || $start >= KSL_SHOKIBO_START;
        $out[] = array('key' => 'jiko', 'label' => '使用前自己確認と結果の届出（使用前自己確認結果届出書・様式第53）', 'basis' => '法 第51条の2第1項・第3項・規則 第74条・第78条・別表第六',
            'state' => !$need ? 'na' : ($s['jiko_todoke_on'] !== '' ? 'ok' : 'todo'), 'date' => (string)$s['jiko_todoke_on'],
            'why' => !$need ? '制度が始まる前（' . KSL_SHOKIBO_START . ' より前）に使用を始めた設備です' : ($s['jiko_todoke_on'] !== '' ? '届出をした日 ' . $s['jiko_todoke_on'] : '使用の開始前に技術基準への適合を自ら確かめ、結果を届け出ます'));
    } elseif ($kb === 'jika') {
        $in = $kw !== null && $kw >= KSL_KW_IPPAN && $kw < KSL_KW_JIKO_MAX;
        $out[] = array('key' => 'jiko', 'label' => '使用前自己確認と結果の届出（様式第53）', 'basis' => '法 第51条の2・規則 第74条・別表第六（太陽電池 10kW以上2,000kW未満）',
            'state' => !$in ? 'info' : ($s['jiko_todoke_on'] !== '' ? 'ok' : 'todo'), 'date' => (string)$s['jiko_todoke_on'], 'why' => !$in ? '出力が 10kW以上2,000kW未満の範囲にないか、出力が未記入です' : ($s['jiko_todoke_on'] !== '' ? '届出をした日 ' . $s['jiko_todoke_on'] : '使用の開始前に行います'));
        $out[] = array('key' => 'shunin', 'label' => '電気主任技術者の選任・保安規程の届出', 'basis' => '法 第42条・第43条', 'state' => 'info', 'date' => '', 'why' => 'この台帳では扱いません。保安の委託先（電気保安法人など）と確かめてください');
    } elseif ($kb === 'ippan') {
        $out[] = array('key' => 'chosa', 'label' => '電線路維持運用者（電力会社など）による調査', 'basis' => '法 第57条・規則 第96条（4年に1回以上）', 'state' => 'info', 'date' => '', 'why' => '一般用電気工作物は、つながっている電線路を維持・運用する会社が調査します。設置者の届出は要りません');
    }
    if ($kb !== '' && $s['jiko_on'] !== '') $out[] = array('key' => 'jiko_keep', 'label' => '使用前自己確認の結果の記録の保存', 'basis' => '規則 第78条第2項（5年間）', 'state' => 'info', 'date' => ksl_add_months((string)$s['jiko_on'], KSL_JIKO_KEEP_YEARS * 12), 'why' => '自己確認を行った日から5年（' . ksl_add_months((string)$s['jiko_on'], KSL_JIKO_KEEP_YEARS * 12) . ' まで）。この台帳の点検の記録と写真も残せます');
    if ($fit) {
        $out[] = array('key' => 'hoshu', 'label' => '保守点検・維持管理の体制（点検の頻度を決めて行う）', 'basis' => '再エネ特措法施行規則 第5条第1項第3号', 'state' => (int)$s['inspect_months'] > 0 ? 'ok' : 'todo', 'date' => '', 'why' => (int)$s['inspect_months'] > 0 ? (int)$s['inspect_months'] . 'か月ごとに点検の予定を出しています' : '点検の頻度が未記入です');
        $fkw = ksl_num((string)$s['fit_kw']) ?? $kw;
        if ($fkw !== null && $fkw >= KSL_SIGN_KW && !(int)$s['roof']) $out[] = array('key' => 'sign', 'label' => '標識を掲げる（外から見やすいように）', 'basis' => '再エネ特措法施行規則 第5条第1項第5号（20kW未満・屋根に設けるものは除く）', 'state' => $s['sign_on'] !== '' ? 'ok' : 'todo', 'date' => (string)$s['sign_on'], 'why' => $s['sign_on'] !== '' ? '掲げた日 ' . $s['sign_on'] : '認定の出力が20kW以上で、屋根に設けていません');
        if ($s['place_kind'] === 'ground') $out[] = array('key' => 'fence', 'label' => '柵・塀を設ける', 'basis' => '再エネ特措法施行規則 第5条第1項第3号（関係者以外が立ち入れない場所を除く）', 'state' => (int)$s['fence'] ? 'ok' : 'todo', 'date' => '', 'why' => (int)$s['fence'] ? '柵・塀あり' : '野立ての設備です');
    }
    return $out;
}
function ksl_tasks_todo(array $s): array { return array_values(array_filter(ksl_tasks($s), fn($t) => $t['state'] === 'todo')); }
/** 次の点検の日の目安：確定した記録のうち予定だけ入ったもの（いちばん早い日）、無ければ最後に点検した日（無ければ使用開始・設置の日）＋頻度。 */
function ksl_next_insp(array $s): array
{
    $p = ksl_one("SELECT * FROM inspections WHERE system_id = ? AND status = '' AND done_on = '' AND planned_on <> '' ORDER BY planned_on LIMIT 1", array((int)$s['id']));
    if ($p) return array('date' => (string)$p['planned_on'], 'how' => '予定', 'insp' => $p);
    $m = (int)$s['inspect_months']; if ($m <= 0) return array('date' => '', 'how' => '', 'insp' => null);
    $last = ksl_one("SELECT * FROM inspections WHERE system_id = ? AND status = '' AND done_on <> '' ORDER BY done_on DESC LIMIT 1", array((int)$s['id']));
    if ($last && $last['next_on'] !== '') return array('date' => (string)$last['next_on'], 'how' => '前回の記録の次の予定', 'insp' => null);
    $base = $last ? (string)$last['done_on'] : ((string)$s['start_on'] ?: (string)$s['installed_on']);
    if ($base === '') return array('date' => '', 'how' => '', 'insp' => null);
    return array('date' => ksl_add_months($base, $m), 'how' => ($last ? '前回の点検' : '使用開始') . 'から' . $m . 'か月', 'insp' => null);
}
function ksl_level(string $date, int $soon): string { if ($date === '') return ''; $n = ksl_days(ksl_today(), $date); return $n < 0 ? 'over' : ($n <= $soon ? 'near' : 'ok'); }
function ksl_systems(): array { return ksl_all('SELECT * FROM systems ORDER BY customer_id, id'); }
function ksl_due_insp(bool $all = false): array
{
    $out = array();
    foreach (ksl_systems() as $s) { $n = ksl_next_insp($s); $lv = ksl_level($n['date'], ksl_soon('insp')); if ($n['date'] !== '' && ($all || $lv !== 'ok')) $out[] = array('s' => $s, 'next' => $n, 'lv' => $lv); }
    usort($out, fn($a, $b) => strcmp($a['next']['date'], $b['next']['date']));
    return $out;
}
function ksl_due_warranties(bool $all = false): array
{
    $out = array();
    foreach (ksl_all('SELECT w.*, s.customer_id, s.name sname FROM warranties w JOIN systems s ON s.id = w.system_id ORDER BY w.until') as $w) {
        $lv = ksl_level((string)$w['until'], ksl_soon('warr'));
        if ($all || $lv === 'near' || ($lv === 'over' && ksl_days((string)$w['until'], ksl_today()) <= 365)) $out[] = array('w' => $w, 'lv' => $lv);
    }
    return $out;
}
function ksl_due_fit(bool $all = false): array
{
    $out = array();
    foreach (ksl_all("SELECT * FROM systems WHERE fit_kind IN ('fit','fip') AND fit_end <> '' ORDER BY fit_end") as $s) { $lv = ksl_level((string)$s['fit_end'], ksl_soon('fit')); if ($all || $lv !== 'ok') $out[] = array('s' => $s, 'lv' => $lv); }
    return $out;
}
function ksl_due_tasks(): array { $out = array(); foreach (ksl_systems() as $s) { $t = ksl_tasks_todo($s); if ($t || ksl_kubun_mismatch($s)) $out[] = array('s' => $s, 'todo' => $t, 'mismatch' => ksl_kubun_mismatch($s)); } return $out; }
/** 月ごとの発電量（ym => kWh）。 */
function ksl_gen(int $sid): array { $o = array(); foreach (ksl_all('SELECT ym, kwh FROM gen WHERE system_id = ? ORDER BY ym', array($sid)) as $r) $o[$r['ym']] = (float)$r['kwh']; return $o; }
/** 前年同月との比べ（％の増減。前年が無い・0 なら null）。 */
function ksl_yoy(array $g, string $ym): ?float { $p = $g[ksl_ym_add($ym, -12)] ?? null; $c = $g[$ym] ?? null; return ($p === null || $c === null || $p <= 0) ? null : round(($c - $p) / $p * 100, 1); }
/** 発電の落ち込み：直近3か月（今月を除く）のうち、前年同月より設定の割合以上少ない月。 */
function ksl_drops(): array
{
    $out = array(); $th = ksl_soon('drop'); $cur = substr(ksl_today(), 0, 7);
    foreach (ksl_systems() as $s) {
        $g = ksl_gen((int)$s['id']);
        for ($i = 1; $i <= 3; $i++) { $ym = ksl_ym_add($cur, -$i); $y = ksl_yoy($g, $ym); if ($y !== null && $y <= -$th) $out[] = array('s' => $s, 'ym' => $ym, 'kwh' => $g[$ym], 'prev' => $g[ksl_ym_add($ym, -12)], 'pct' => $y); }
    }
    usort($out, fn($a, $b) => $a['pct'] <=> $b['pct']);
    return $out;
}
function ksl_drafts(): array { return ksl_all("SELECT * FROM inspections WHERE status = 'draft' ORDER BY id DESC"); }

/* ================= 画面の共通部品 ================= */
function ksl_head(string $title): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin');
    $robots = !KSL_DEMO;   // 社内に置く前提なので、デモ以外は検索に出さない
    if ($robots) header('X-Robots-Tag: noindex');
    $c = h(KSL_BRAND_COLOR);
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
       . ($robots ? '<meta name="robots" content="noindex">' : '') . '<meta name="color-scheme" content="light only"><meta name="theme-color" content="' . $c . '"><title>' . h($title) . '</title><style>'
       . ':root{--b:' . $c . ';--bd:#8a3c06;--ink:#231a12;--mut:#6b5d50;--line:#eadfce;--paper:#fbf8f3;--soft:#fdf0dc}'
       . '*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}'
       . 'body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",Meiryo,sans-serif;line-height:1.7;-webkit-text-size-adjust:100%}'
       . 'img{max-width:100%}.wrap{max-width:1140px;margin:0 auto;padding:14px}a{color:var(--bd)}'
       . 'header.top{background:#fff;border-bottom:3px solid var(--b)}header.top .wrap{display:flex;align-items:center;gap:10px;padding:9px 14px;flex-wrap:wrap}'
       . 'a.brand{display:flex;align-items:center;gap:8px;color:var(--ink);text-decoration:none;font-weight:900;font-size:16.5px;min-width:0}a.brand img{width:32px;height:36px;object-fit:contain;flex:0 0 auto}a.brand small{display:block;font-size:11px;font-weight:400;color:var(--mut);line-height:1.2}'
       . 'nav.tabs{display:flex;gap:6px;flex-wrap:wrap;margin-left:auto;align-items:center}nav.tabs a{font-size:13px;padding:5px 11px;border:1px solid var(--line);border-radius:99px;text-decoration:none;color:var(--mut);background:#fff;white-space:nowrap}nav.tabs a.on{border-color:var(--b);color:var(--bd);font-weight:800}'
       . '.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:16px;margin:12px 0;min-width:0}'
       . 'h1{font-size:21px;margin:2px 0 8px;line-height:1.4;word-break:break-word}h2{font-size:16.5px;margin:0 0 8px}h3{font-size:15px;margin:12px 0 6px}p{margin:0 0 8px}.mut{color:var(--mut);font-size:13.5px}'
       . '.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;background:var(--b);color:#fff;border:0;border-radius:12px;padding:11px 18px;font-size:15px;font-weight:800;cursor:pointer;text-decoration:none;font-family:inherit;-webkit-appearance:none}'
       . '.btn.ghost{background:#fff;color:var(--bd);border:2px solid var(--b)}.btn.gray{background:#fff;color:var(--mut);border:2px solid #d9cdbd}.btn.sm{font-size:13px;padding:6px 12px;border-radius:9px}'
       . '.lv{display:inline-block;border-radius:7px;padding:1px 9px;font-size:12.5px;font-weight:900;white-space:nowrap}.lv.over,.lv.ng,.lv.todo,.lv.repair{background:#fdeaea;color:#a11d1d;border:1px solid #eab6b6}.lv.near,.lv.q,.lv.watch,.lv.draft{background:#fff4d6;color:#7a5200;border:1px solid #ecd08a}.lv.ok,.lv.done,.lv.done_repair{background:#e7f5ea;color:#1c5e2c;border:1px solid #addcb7}.lv.gray,.lv.na,.lv.info{background:#eef0f2;color:#4b5563;border:1px solid #d1d5db}'
       . 'input[type=text],input[type=password],input[type=search],input[type=file],select,textarea{width:100%;font-size:16px;font-family:inherit;border:2px solid var(--line);border-radius:11px;padding:9px 12px;background:#fff;color:var(--ink)}textarea{min-height:80px;line-height:1.7}'
       . 'label.f{display:block;font-size:13px;font-weight:800;margin:10px 0 4px}label.c{display:inline-flex;gap:6px;align-items:flex-start;margin:10px 12px 2px 0;font-size:14.5px;font-weight:700}label.c input{margin-top:6px}.req{color:#b42318}'
       . '.fg{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:0 12px}.fg>*{min-width:0}.w1{grid-column:span 6}.w2{grid-column:span 3}.w3{grid-column:span 2}.fg h3.g{grid-column:span 6;border-top:1px dashed var(--line);padding-top:10px;margin:14px 0 0;color:var(--bd)}'
       . '.grid2{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px}.grid2>*{min-width:0}.grid4{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.grid4>*{min-width:0}'
       . '.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%}table{border-collapse:collapse;width:100%;font-size:13.5px}th,td{border-bottom:1px solid var(--line);padding:7px 9px;text-align:left;vertical-align:top;word-break:break-word}th{background:#f7efe3;white-space:nowrap;font-size:12.5px}td.n,th.n{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}td.d{white-space:nowrap}'
       . 'td input[type=text]{font-size:14px;padding:5px 8px;min-width:90px}'
       . 'dl.meta{display:grid;grid-template-columns:max-content minmax(0,1fr);gap:3px 14px;margin:0;font-size:13.5px}dl.meta dt{color:var(--mut)}dl.meta dd{margin:0;word-break:break-word}'
       . '.stat{background:#fff;border:1px solid var(--line);border-radius:14px;padding:12px 14px;min-width:0;display:block}.stat b{display:block;font-size:24px;line-height:1.2}.stat span{font-size:12.5px;color:var(--mut)}a.stat{text-decoration:none;color:var(--ink)}.stat b.ng{color:#a11d1d}'
       . '.note{background:#fff8e6;border:1px solid #e9c46a;color:#5e4500;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.info{background:#fdf3e4;border:1px solid #efd3a8;color:#5a3608;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}'
       . '.demo{background:#fff8e6;border:1px solid #e3b440;color:#6b4d00;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.err{background:#fdeaea;border:1px solid #eab6b6;color:#8a2f2f;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}.ok-msg{background:#e7f5ea;border:1px solid #addcb7;color:#1c5e2c;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}'
       . '.bar{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.bar select{width:auto;max-width:100%}.bar input[type=search]{max-width:320px}li{overflow-wrap:anywhere}ul.chk{margin:4px 0;padding-left:0;list-style:none}ul.chk li{margin:2px 0}'
       . '.photos{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:10px}.photos figure{margin:0;background:#faf6f0;border:1px solid var(--line);border-radius:10px;padding:6px}.photos img{width:100%;height:130px;object-fit:cover;border-radius:6px;display:block}.photos figcaption{font-size:12.5px;color:var(--mut);margin-top:4px}'
       . 'svg.chart{width:100%;height:auto;max-height:240px;display:block}'
       . 'details.box{background:#fdf9f3;border:1px solid var(--line);border-radius:12px;padding:10px 14px;margin:8px 0}'
       . '[hidden]{display:none!important}footer{text-align:center;font-size:12px;color:var(--mut);padding:14px 0 calc(26px + env(safe-area-inset-bottom))}footer a{color:var(--mut)}'
       . '@media(max-width:760px){.grid2{grid-template-columns:minmax(0,1fr)}.grid4{grid-template-columns:repeat(2,minmax(0,1fr))}.w2,.w3{grid-column:span 6}nav.tabs{margin-left:0;width:100%}.scroll-x>table{min-width:680px}}'
       . '@media print{header.top,.noprint,footer,.demo{display:none!important}body{background:#fff;font-size:10.5pt}.card{border:0;padding:0;margin:0 0 10px}.wrap{max-width:none;padding:0}th{background:#eee!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}.scroll-x{overflow:visible}}'
       . '</style></head><body>';
}
function ksl_top(string $on = ''): void
{
    $tabs = array('' => 'ホーム', 'customers' => 'お客様', 'systems' => '設備', 'gen' => '発電量', 'inspections' => '点検', 'due' => '期限の一覧');
    echo '<header class="top"><div class="wrap"><a class="brand" href="' . h(ksl_u()) . '"><img src="ksolar-mascot.png" width="32" height="36" alt="Kurage"><span>' . KSL_NAME . '<small>' . h(KSL_ORG_NAME) . '</small></span></a>';
    if ($on !== 'login') { echo '<nav class="tabs">'; foreach ($tabs as $p => $t) echo '<a class="' . ($p === $on ? 'on' : '') . '" href="' . h(ksl_u($p)) . '">' . h($t) . '</a>'; echo '</nav>'; }
    echo '</div></header><div class="wrap">';
    if (KSL_DEMO) echo '<div class="demo">これはデモです。入っているのは架空の電気工事会社とお客様の見本のデータで、あなた専用です（ほかの人には見えません）。2日たつと消えます。点検を記録して報告書を印刷したり、発電量の CSV を取り込んだりして試せます。</div>';
}
function ksl_foot(): void
{
    echo '<p class="mut noprint" style="margin-top:16px">電気事業法の区分・手続き・標識の表示は、入れた記録と、条文・産業保安監督部の公表ページで確かめた境の出力から出した<b>目安</b>です。最終判断は設置者と電気工事会社が行います。出どころは <a href="' . h(ksl_u('rules')) . '">決まりと出どころ</a> に載せています。</p>';
    echo '</div><footer>' . KSL_NAME . '　<a href="' . h(ksl_u('rules')) . '">決まりと出どころ</a>';
    if (!KSL_DEMO && ksl_in()) echo '　<a href="' . h(ksl_u('settings')) . '">設定</a>　<a href="' . h(ksl_u('logout')) . '">ログアウト</a>';
    if (KSL_DEMO) echo '　<a href="' . h(ksl_u('settings')) . '">設定</a><p style="margin:6px 0">これはデモです。<a href="./#ref=ksolar-demo-foot">製品の説明を見る</a></p><script src="https://kurage.exbridge.jp/partner-bar.js" defer></script>';
    echo '</footer></body></html>';
}
function ksl_csrf(): string { if (empty($_SESSION['ksl_csrf'])) $_SESSION['ksl_csrf'] = bin2hex(random_bytes(16)); return '<input type="hidden" name="csrf" value="' . h($_SESSION['ksl_csrf']) . '">'; }
function ksl_csrf_ok(): bool { return isset($_SESSION['ksl_csrf'], $_POST['csrf']) && hash_equals((string)$_SESSION['ksl_csrf'], (string)$_POST['csrf']); }
// ログインの印は、置いたフォルダと合言葉から作る（同じホストに複数置いても混ざらない・合言葉を変えると入り直し）
function ksl_fp(): string { return hash('sha256', __DIR__ . "\0" . (string)KSL_PASS); }
function ksl_in(): bool { return KSL_DEMO || (isset($_SESSION['ksl_in']) && hash_equals(ksl_fp(), (string)$_SESSION['ksl_in'])); }
function ksl_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function ksl_go(string $url): void { header('Location: ' . $url); }
function ksl_404(string $why = '見つかりません'): void { http_response_code(404); ksl_head($why . '｜' . KSL_NAME); ksl_top(''); echo '<div class="card"><h1>' . h($why) . '</h1><a class="btn" href="' . h(ksl_u()) . '">はじめの画面へ</a></div>'; ksl_foot(); }
function ksl_msgs(string $msg, string $err): string { return ($msg !== '' ? '<div class="ok-msg">' . h($msg) . '</div>' : '') . ($err !== '' ? '<div class="err">' . h($err) . '</div>' : ''); }
function ksl_lv(string $lv, string $date): string
{
    if ($date === '') return '<span class="mut">—</span>';
    $n = ksl_days(ksl_today(), $date);
    return '<b>' . h($date) . '</b><br>' . ($n < 0 ? '<span class="lv over">' . (-$n) . '日過ぎた</span>' : '<span class="lv ' . ($lv === 'near' ? 'near' : 'ok') . '">あと' . $n . '日</span>');
}
function ksl_tag(string $cls, string $text): string { return '<span class="lv ' . h($cls) . '">' . h($text) . '</span>'; }
function ksl_task_tag(array $t): string { return ksl_tag($t['state'], array('todo' => 'まだ', 'ok' => '済み', 'na' => '要らない', 'info' => '案内')[$t['state']]); }

/* ----- 欄を描く・読む ----- */
function ksl_fields(array $spec, array $v): string
{
    $o = '<div class="fg">';
    foreach ($spec as $f) {
        if (!empty($f['g'])) $o .= '<h3 class="g">' . h($f['g']) . '</h3>';
        $k = $f['k']; $t = $f['t'] ?? 'text'; $val = (string)($v[$k] ?? ''); $w = 'w' . ($f['w'] ?? 2);
        $lab = h($f['l']) . (!empty($f['req']) ? ' <span class="req">*</span>' : '');
        if ($t === 'check') { $o .= '<div class="' . $w . '"><label class="c"><input type="checkbox" id="f_' . h($k) . '" name="' . h($k) . '" value="1"' . ((int)$val ? ' checked' : '') . '> <span>' . $lab . '</span></label>' . (!empty($f['help']) ? '<p class="mut" style="margin:0 0 0 24px">' . h($f['help']) . '</p>' : '') . '</div>'; continue; }
        $o .= '<div class="' . $w . '"><label class="f" for="f_' . h($k) . '">' . $lab . '</label>';
        if (in_array($t, array('select', 'customer'), true)) {
            $opts = $f['o'] ?? array();
            if ($t === 'customer') { $opts = array('' => '（選ぶ）'); foreach (ksl_all('SELECT id, name FROM customers ORDER BY kana, name') as $x) $opts[(string)$x['id']] = $x['name']; }
            $o .= '<select id="f_' . h($k) . '" name="' . h($k) . '">'; foreach ($opts as $ok => $ot) $o .= '<option value="' . h($ok) . '"' . ((string)$ok === $val ? ' selected' : '') . '>' . h($ot) . '</option>'; $o .= '</select>';
        } elseif ($t === 'textarea') $o .= '<textarea id="f_' . h($k) . '" name="' . h($k) . '">' . h($val) . '</textarea>';
        else $o .= '<input type="text" id="f_' . h($k) . '" name="' . h($k) . '" value="' . h($val) . '"' . (!empty($f['ph']) ? ' placeholder="' . h($f['ph']) . '"' : ($t === 'date' ? ' placeholder="2026-04-01"' : '')) . ($t === 'num' ? ' inputmode="decimal"' : '') . ($t === 'date' ? ' autocomplete="off"' : '') . '>';
        if (!empty($f['help'])) $o .= '<p class="mut" style="margin:2px 0 0">' . h($f['help']) . '</p>';
        $o .= '</div>';
    }
    return $o . '</div>';
}
/** 送られた値を欄の決まりで読む。日付は Y-m-d に、数は半角にそろえる。戻り値は [値, エラー]。 */
function ksl_read(array $spec, array $src): array
{
    $v = array(); $err = '';
    foreach ($spec as $f) {
        $k = $f['k']; $t = $f['t'] ?? 'text';
        if ($t === 'check') { $v[$k] = !empty($src[$k]) ? 1 : 0; continue; }
        $raw = trim((string)($src[$k] ?? ''));
        if ($t === 'customer') { $v[$k] = (int)$raw ?: null; if (!empty($f['req']) && !$v[$k] && !$err) $err = $f['l'] . 'を選んでください。'; continue; }
        if ($t === 'date' && $raw !== '') { $d = ksl_date($raw); if ($d === '' && !$err) $err = $f['l'] . 'は 2026-04-01 のように入れてください。'; $raw = $d ?: $raw; }
        if ($t === 'num' && $raw !== '') { $n = ksl_num($raw); if ($n === null && !$err) $err = $f['l'] . 'は数で入れてください。'; $raw = $n === null ? $raw : ksl_fmt($n, 3); }
        if ($t === 'select' && !array_key_exists($raw, $f['o'])) $raw = '';
        if (!empty($f['req']) && $raw === '' && !$err) $err = $f['l'] . ($t === 'select' ? 'を選んでください。' : 'を入れてください。');
        $v[$k] = mb_substr($raw, 0, $t === 'textarea' ? 4000 : 300);
    }
    return array($v, $err);
}

/* ----- 写真（点検の記録） ----- */
function ksl_files(string $owner, int $id): array { return ksl_all('SELECT * FROM files WHERE owner = ? AND owner_id = ? ORDER BY id', array($owner, $id)); }
/** アップロードされた写真（JPEG・PNG）を置く。戻り値はエラーの言葉（'' なら置けた・送られていない）。 */
function ksl_save_photo(string $owner, int $id, array $f, string $caption = ''): string
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return '';
    if ($f['error'] !== UPLOAD_ERR_OK) return '写真を受け取れませんでした（大きすぎる可能性があります）。';
    $max = (KSL_DEMO ? 2 : (int)KSL_PHOTO_MAX_MB) * 1024 * 1024;
    if ($f['size'] > $max) return '写真は ' . ($max / 1048576) . 'MB までです。';
    $head = (string)file_get_contents($f['tmp_name'], false, null, 0, 8);
    if (str_starts_with($head, "\xFF\xD8\xFF")) { $mime = 'image/jpeg'; $ext = 'jpg'; }
    elseif ($head === "\x89PNG\r\n\x1A\n") { $mime = 'image/png'; $ext = 'png'; }
    else return '写真は JPEG か PNG を選んでください。';
    $dir = ksl_dir() . '/files'; if (!is_dir($dir)) mkdir($dir, 0700, true);
    $name = bin2hex(random_bytes(12)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name) && !(PHP_SAPI === 'cli' && rename($f['tmp_name'], $dir . '/' . $name))) return '写真を置けませんでした。';
    ksl_insert('files', array('owner' => $owner, 'owner_id' => $id, 'name' => mb_substr(basename((string)$f['name']), 0, 120), 'path' => $name, 'mime' => $mime, 'size' => (int)$f['size'], 'caption' => mb_substr(trim($caption), 0, 120)));
    return '';
}
/** 複数の写真（name="photo[]"）をまとめて置く。 */
function ksl_save_photos(string $owner, int $id, array $files, array $caps): string
{
    if (!isset($files['name']) || !is_array($files['name'])) return ksl_save_photo($owner, $id, $files, (string)($caps[0] ?? ''));
    $errs = array();
    foreach (array_keys($files['name']) as $i) { $e = ksl_save_photo($owner, $id, array('name' => $files['name'][$i], 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]), (string)($caps[$i] ?? '')); if ($e !== '') $errs[] = $e; }
    return implode(' ', array_unique($errs));
}
function ksl_delete_files(string $owner, int $id): void { foreach (ksl_files($owner, $id) as $f) @unlink(ksl_dir() . '/files/' . $f['path']); ksl_exec('DELETE FROM files WHERE owner = ? AND owner_id = ?', array($owner, $id)); }
function ksl_photos_block(int $insp_id, bool $del = true): string
{
    $o = '';
    foreach (ksl_files('insp', $insp_id) as $f) $o .= '<figure><a href="' . h(ksl_u('file', array('id' => $f['id']))) . '" target="_blank"><img src="' . h(ksl_u('file', array('id' => $f['id']))) . '" alt="' . h($f['caption'] ?: $f['name']) . '" loading="lazy"></a><figcaption>' . h($f['caption'] ?: $f['name']) . '</figcaption>'
        . ($del ? '<form method="post" action="' . h(ksl_u('file_del', array('id' => $f['id']))) . '" onsubmit="return confirm(\'この写真を消しますか？\')">' . ksl_csrf() . '<button class="btn gray sm">消す</button></form>' : '') . '</figure>';
    return $o ? '<div class="photos">' . $o . '</div>' : '<p class="mut">写真はまだありません。</p>';
}

/* ================= 入口 ================= */
if (PHP_SAPI !== 'cli' || getenv('KSL_WEB_TEST')) {
    session_name('ksolar_' . substr(hash('sha256', __DIR__), 0, 12)); session_start();
    $p = (string)($_GET['p'] ?? '');
    if (($_GET['api'] ?? '') === 'mcp') { ksl_api_mcp(); exit; }
    if ($p === 'login' || !ksl_in()) { ksl_page_login(); exit; }
    $id = (int)($_GET['id'] ?? 0);
    switch ($p) {
        case 'settings': ksl_page_settings(); break;
        case 'rules': ksl_page_rules(); break;
        case 'customers': ksl_page_customers(); break;
        case 'customer': ksl_page_customer($id); break;
        case 'customer_edit': ksl_page_customer_edit($id); break;
        case 'systems': ksl_page_systems(); break;
        case 'system': ksl_page_system($id); break;
        case 'system_edit': ksl_page_system_edit($id); break;
        case 'warranty_edit': ksl_page_warranty_edit($id); break;
        case 'gen': ksl_page_gen(); break;
        case 'gen_csv': ksl_page_gen_csv(); break;
        case 'inspections': ksl_page_inspections(); break;
        case 'insp_edit': ksl_page_insp_edit($id); break;
        case 'due': ksl_page_due(); break;
        case 'print': ksl_page_print(); break;
        case 'csv': ksl_page_csv(); break;
        case 'file': ksl_page_file($id); break;
        case 'file_del': ksl_page_file_del($id); break;
        case 'logout': $_SESSION = array(); ksl_go(ksl_u()); break;
        default: ksl_page_home();
    }
}

/* ================= 画面 ================= */
function ksl_page_login(): void
{
    $err = '';
    if (ksl_post()) {
        if (KSL_PASS !== '' && hash_equals((string)KSL_PASS, (string)($_POST['pass'] ?? ''))) { session_regenerate_id(true); $_SESSION['ksl_in'] = ksl_fp(); ksl_go(ksl_u()); return; }
        $err = KSL_PASS === '' ? '合言葉（KSL_PASS）が設定されていません。ksolar_config.php に書いてください。' : '合言葉が違います。';
        usleep(600000);
    }
    ksl_head('ログイン｜' . KSL_NAME); ksl_top('login');
    echo '<div class="card" style="max-width:420px;margin:30px auto"><h1>ログイン</h1>' . ($err ? '<div class="err">' . h($err) . '</div>' : '')
       . '<form method="post"><label class="f">合言葉</label><input type="password" name="pass" autocomplete="current-password" autofocus><p style="margin-top:12px"><button class="btn">入る</button></p></form>'
       . '<p class="mut">お客様の名前・住所・設備と点検の記録が入っています。合言葉は担当の人だけに伝えてください。</p></div>';
    ksl_foot();
}

function ksl_page_home(): void
{
    $di = ksl_due_insp(); $dw = ksl_due_warranties(); $df = ksl_due_fit(); $dt = ksl_due_tasks(); $dr = ksl_drops(); $drafts = ksl_drafts();
    ksl_head('ホーム｜' . KSL_NAME); ksl_top('');
    echo '<div class="card"><h1>太陽光発電・蓄電池の見守りと点検の台帳</h1><p class="mut">設置したお客様の設備・発電量・点検・保証を一つにまとめ、点検の予定、発電の落ち込み、保証と調達期間の終わり、まだの手続きを一覧にします。</p>';
    if (!ksl_one('SELECT id FROM systems LIMIT 1')) echo '<div class="note">はじめに「お客様」でお客様を足し、その画面から設備を足してください。そのあと発電量（手入力か CSV）と点検の記録を入れます。</div>';
    $st = fn(string $href, int $n, string $label, bool $bad = true) => '<a class="stat" href="' . h($href) . '"><b' . ($n && $bad ? ' class="ng"' : '') . '>' . $n . '</b><span>' . $label . '</span></a>';
    echo '<div class="grid4" style="margin-top:8px">'
       . $st(ksl_u('due') . '#insp', count(array_filter($di, fn($x) => $x['lv'] === 'over')), '点検の予定を過ぎた設備')
       . $st(ksl_u('due') . '#insp', count(array_filter($di, fn($x) => $x['lv'] === 'near')), '点検が ' . ksl_soon('insp') . '日以内の設備')
       . $st(ksl_u('due') . '#drop', count($dr), '発電が前年同月より ' . ksl_soon('drop') . '％以上少ない月（直近3か月）')
       . $st(ksl_u('due') . '#task', count($dt), '手続き・区分を確かめたい設備')
       . $st(ksl_u('due') . '#warr', count($dw), '保証の終わりが過ぎた・' . ksl_soon('warr') . '日以内')
       . $st(ksl_u('due') . '#fit', count($df), '調達期間の終わりが ' . ksl_soon('fit') . '日以内')
       . $st(ksl_u('inspections', array('st' => 'draft')), count($drafts), 'AI の下書き（確かめ待ち）')
       . $st(ksl_u('systems'), (int)ksl_one('SELECT COUNT(*) n FROM systems')['n'], '設備（お客様 ' . (int)ksl_one('SELECT COUNT(*) n FROM customers')['n'] . '件）', false)
       . '</div></div>';
    if ($dr) {
        echo '<div class="card"><div class="bar"><h2 style="margin:0">発電の落ち込み（前年同月との比べ）</h2><span style="flex:1"></span><a class="btn gray sm" href="' . h(ksl_u('due') . '#drop') . '">すべて</a></div><div class="scroll-x" style="margin-top:8px"><table><tr><th>設備</th><th>月</th><th class="n">発電量</th><th class="n">前年同月</th><th class="n">増減</th></tr>';
        foreach (array_slice($dr, 0, 8) as $x) echo ksl_drop_row($x);
        echo '</table></div><p class="mut">天気の違いでも動きます。同じ地域の他の設備も同じように減っていれば天気、1台だけなら設備を疑う、という見方ができます。</p></div>';
    }
    if ($di) {
        echo '<div class="card"><div class="bar"><h2 style="margin:0">点検の予定（過ぎた・近い）</h2><span style="flex:1"></span><a class="btn gray sm" href="' . h(ksl_u('due') . '#insp') . '">すべて</a></div><div class="scroll-x" style="margin-top:8px"><table><tr><th>予定</th><th>お客様・設備</th><th>どこから出した日か</th><th></th></tr>';
        foreach (array_slice($di, 0, 8) as $x) echo ksl_insp_due_row($x);
        echo '</table></div></div>';
    }
    ksl_foot();
}
function ksl_drop_row(array $x): string
{
    return '<tr><td><a href="' . h(ksl_u('system', array('id' => $x['s']['id']))) . '">' . h(ksl_sname($x['s'])) . '</a></td><td class="d">' . h($x['ym']) . '</td><td class="n">' . h(ksl_fmt($x['kwh'], 0)) . ' kWh</td><td class="n">' . h(ksl_fmt($x['prev'], 0)) . ' kWh</td><td class="n">' . ksl_tag('over', ksl_fmt($x['pct'], 1) . '％') . '</td></tr>';
}
function ksl_insp_due_row(array $x): string
{
    return '<tr><td class="d">' . ksl_lv($x['lv'], $x['next']['date']) . '</td><td><a href="' . h(ksl_u('system', array('id' => $x['s']['id']))) . '">' . h(ksl_sname($x['s'])) . '</a><br><span class="mut">' . h($x['s']['address']) . '</span></td><td>' . h($x['next']['how']) . '</td><td class="noprint">'
        . ($x['next']['insp'] ? '<a class="btn gray sm" href="' . h(ksl_u('insp_edit', array('id' => $x['next']['insp']['id']))) . '">記録する</a>' : '<a class="btn gray sm" href="' . h(ksl_u('insp_edit', array('system' => $x['s']['id'], 'planned' => $x['next']['date']))) . '">記録する</a>') . '</td></tr>';
}

function ksl_page_settings(): void
{
    $msg = '';
    $err = '';
    if (ksl_post() && ksl_csrf_ok()) { $bad = array(); foreach (array('insp' => 400, 'warr' => 800, 'fit' => 2000, 'drop' => 100) as $k => $mx) { $n = (int)($_POST['soon_' . $k] ?? 0); if ($n > 0 && $n < $mx) ksl_set('soon_' . $k, (string)$n); else $bad[] = '1〜' . ($mx - 1) . ' の範囲にない値（' . h((string)($_POST['soon_' . $k] ?? '')) . '）'; } $msg = $bad ? '' : '保存しました。'; if ($bad) $err = '保存しなかった値があります：' . implode('・', $bad) . '。ほかの値は保存しました。'; }
    ksl_head('設定｜' . KSL_NAME); ksl_top('');
    echo '<div class="card" style="max-width:720px"><h1>設定</h1>' . ksl_msgs($msg, $err) . '<form method="post">' . ksl_csrf()
       . '<label class="f">点検の予定が「近い」とみる日数</label><input type="text" name="soon_insp" value="' . ksl_soon('insp') . '" inputmode="numeric"><p class="mut">初めは30日です。お客様に日取りを伺う時間を見て決めてください。</p>'
       . '<label class="f">発電の落ち込みとみる割合（前年同月より何％以上少ないか）</label><input type="text" name="soon_drop" value="' . ksl_soon('drop') . '" inputmode="numeric"><p class="mut">初めは20％です。天気の年ごとの違いで動くので、会社の経験で決めてください（法令の値ではありません）。</p>'
       . '<label class="f">保証の終わりが「近い」とみる日数</label><input type="text" name="soon_warr" value="' . ksl_soon('warr') . '" inputmode="numeric"><p class="mut">初めは90日です。保証のうちに点検して、直すものを見つけるための日数です。</p>'
       . '<label class="f">調達期間の終わりが「近い」とみる日数</label><input type="text" name="soon_fit" value="' . ksl_soon('fit') . '" inputmode="numeric"><p class="mut">初めは365日です。終わったあとの売り先や、蓄電池で自家消費を増やすご提案の準備に使います。</p>'
       . '<p style="margin-top:12px"><button class="btn">保存</button></p></form>'
       . '<h2 style="margin-top:18px">会社の名前・電話番号・合言葉・AI の窓口</h2><p class="mut">ksolar_config.php に書きます（KSL_ORG_NAME・KSL_ORG_TEL・KSL_PASS・KSL_API_TOKEN・KSL_PHOTO_MAX_MB）。</p></div>';
    ksl_foot();
}

function ksl_page_rules(): void
{
    ksl_head('決まりと出どころ｜' . KSL_NAME); ksl_top('');
    echo '<div class="card"><h1>決まりと出どころ</h1><p class="mut">e-Gov 法令API の条文と、経済産業省 産業保安監督部の公表ページで確かめたことを短くしたものです。目安で、最終判断は設置者と電気工事会社が行います。手続きの細かいところ（出力の数え方・様式の版・電子申請の方法）は、産業保安監督部と経済産業省の特設サイトで確かめてください。</p>';
    echo '<h2>電気事業法の区分（太陽電池発電設備）</h2><div class="scroll-x"><table><tr><th>区分</th><th>出力</th><th>この台帳で出す手続き</th><th>根拠</th></tr>'
       . '<tr><td>一般用電気工作物</td><td>' . KSL_KW_IPPAN . 'kW 未満</td><td>設置者の届出は要りません。つながっている電線路を維持・運用する会社（電力会社など）が、設置のときと、その後' . KSL_IPPAN_CHOSA_YEARS . '年に1回以上、技術基準に合っているかを調査します（登録点検業務受託法人が点検を受託しているものは5年に1回以上）</td><td>法 第38条第1項・第57条・規則 第48条・第96条</td></tr>'
       . '<tr><td>小規模事業用電気工作物</td><td>' . KSL_KW_IPPAN . 'kW 以上 ' . KSL_KW_SHOKIBO . 'kW 未満</td><td>技術基準に適合するように維持する。使用の開始前に基礎情報の届出（様式第46の2。設置者・設置の場所・出力・保安の監督の担当・点検の頻度など）。使用の開始前に使用前自己確認をして結果を届け出る（様式第53）。自己確認の記録は5年保存。届出の事項が変わったとき・小規模事業用でなくなったときは遅滞なく届け出る</td><td>法 第38条第3項・第39条・第46条・第51条の2・規則 第48条・第57条・第58条・第74条・第78条</td></tr>'
       . '<tr><td>自家用電気工作物（事業用）</td><td>' . KSL_KW_SHOKIBO . 'kW 以上など</td><td>使用前自己確認（太陽電池は ' . KSL_KW_IPPAN . 'kW 以上 ' . number_format(KSL_KW_JIKO_MAX) . 'kW 未満）。電気主任技術者の選任・保安規程の届出はこの台帳では扱いません</td><td>法 第38条第2項・第4項・第42条・第43条・第51条の2・規則 別表第六</td></tr>'
       . '</table></div><p class="mut">小規模発電設備は、600V 以下の電気に係る太陽電池発電設備で出力 50kW 未満のものです。同じ構内で電気的につながる設備の出力の合計が 50kW 以上になるものは除きます（規則 第48条第1項・第2項）。高圧で受電する構内にあるもの・構外にわたる電線路でつながっているもの（主任技術者の選任と保安規程が要るもの）は、一般用・小規模事業用になりません（法 第38条第1項・第3項）。</p>';
    echo '<h2 style="margin-top:14px">小規模事業用電気工作物の届出の始まりと、届出が要らない場合</h2><ul class="mut">'
       . '<li>基礎情報の届出の制度は ' . h(KSL_SHOKIBO_START) . '（2023年3月20日）に始まりました。対象は既設のものを含む 10kW 以上 50kW 未満の太陽電池発電設備です。</li>'
       . '<li>2023年3月20日より前に設置して使用を始めていた設備のうち、再エネ特措法の認定（FIT 認定）を受けているものは届出が要りません。ただし、その日以後に届出の事項が変わったときは届出が要ります。</li>'
       . '<li>「使用開始前」は、送配電事業者との連系の前ではなく、発電した電気を売る・自分で使うのを始める前のことです。</li>'
       . '<li>届出は保安ネット（電子申請・GビズID が要る）か、管轄の産業保安監督部への送付で出します。</li>'
       . '</ul><p class="mut">出どころ：九州産業保安監督部「基礎情報の届出」、北海道産業保安監督部「小規模事業用電気工作物にかかる届出制度について」、中国四国産業保安監督部「太陽電池発電設備」（下の一覧）。</p>';
    echo '<h2 style="margin-top:14px">再エネ特措法の認定（FIT・FIP）の基準のうち、点検と現地にかかわるもの</h2><div class="scroll-x"><table><tr><th>こと</th><th>決まり（短くしたもの）</th><th>根拠</th></tr>'
       . '<tr><td>保守点検・維持管理</td><td>設備を適切に保守点検・維持管理するため、柵又は塀の設置（関係者以外が立ち入れない場所に設置する場合を除く）その他の必要な体制を整備し、実施する</td><td>施行規則 第5条第1項第3号</td></tr>'
       . '<tr><td>標識</td><td>外から見やすいように、事業を行う者の氏名又は名称などを書いた標識を掲げる。太陽光発電設備で出力 ' . KSL_SIGN_KW . 'kW 未満のもの・屋根に設けるものは除く</td><td>施行規則 第5条第1項第5号</td></tr>'
       . '<tr><td>発電量と費用の情報</td><td>発電した電気の量や運転に要する費用などの情報を経済産業大臣に提供する</td><td>施行規則 第5条第1項第7号</td></tr>'
       . '<tr><td>廃棄の計画</td><td>設備の廃棄など、事業をやめるときの設備の扱いの計画が適切である</td><td>施行規則 第5条第1項第8号</td></tr>'
       . '</table></div><p class="mut">調達期間・交付期間の年数は、この台帳では持っていません。認定の通知や電子申請のマイページで確かめた終わりの日を、設備ごとに入れてください。</p>';
    echo '<h2 style="margin-top:14px">確かめていないこと（未確認）</h2><ul class="mut">'
       . '<li>区分に使う出力を、パネルの合計とパワコンの合計のどちらで数えるか（特設サイトの Q&A で確かめて「電気事業法の区分に使う出力」に入れてください）。</li>'
       . '<li>点検の頻度・点検の項目の目安（業界団体のガイドラインなど）。この台帳の点検の項目は会社ごとに使う見本で、法令で決まった項目ではありません。</li>'
       . '<li>調達期間・交付期間の年数と、卒FIT 後の扱い。</li>'
       . '<li>蓄電池だけの設備（蓄電所など）の区分と手続き。</li>'
       . '<li>都道府県・市町村の条例（設置の届出・景観など）。</li>'
       . '</ul>';
    echo '<h2 style="margin-top:14px">確かめた法令と版</h2><ul class="mut">';
    foreach (ksl_laws() as $k => $l) echo '<li><a href="' . h(ksl_law_url($k)) . '" target="_blank" rel="noopener">' . h($l['name']) . '</a>（' . h($l['ver']) . '）</li>';
    echo '</ul><h2 style="margin-top:14px">確かめた公表ページ</h2><ul class="mut">';
    foreach (ksl_sources() as $s) echo '<li><a href="' . h($s['url']) . '" target="_blank" rel="noopener">' . h($s['name']) . '</a>：' . h($s['what']) . '</li>';
    echo '</ul></div>';
    ksl_foot();
}

/* ----- お客様 ----- */
function ksl_page_customers(): void
{
    $q = trim((string)($_GET['q'] ?? ''));
    $cs = $q === '' ? ksl_all('SELECT * FROM customers ORDER BY kana, name') : ksl_all('SELECT * FROM customers WHERE name LIKE ? OR kana LIKE ? OR address LIKE ? OR tel LIKE ? ORDER BY kana, name', array_fill(0, 4, '%' . $q . '%'));
    ksl_head('お客様｜' . KSL_NAME); ksl_top('customers');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">お客様</h1><span style="flex:1"></span><a class="btn sm" href="' . h(ksl_u('customer_edit')) . '">＋ お客様を足す</a><a class="btn gray sm" href="' . h(ksl_u('csv', array('t' => 'customers'))) . '">CSV</a></div>'
       . '<form class="bar" style="margin-top:8px"><input type="hidden" name="p" value="customers"><input type="search" name="q" value="' . h($q) . '" placeholder="名前・住所・電話で探す"><button class="btn gray sm">探す</button></form>';
    echo '<div class="scroll-x" style="margin-top:8px"><table><tr><th>お客様</th><th>住所</th><th>電話</th><th>設備</th></tr>';
    foreach ($cs as $c) {
        $ss = ksl_all('SELECT * FROM systems WHERE customer_id = ? ORDER BY id', array((int)$c['id']));
        echo '<tr><td><a href="' . h(ksl_u('customer', array('id' => $c['id']))) . '"><b>' . h($c['name']) . '</b></a>' . ($c['kana'] ? '<br><span class="mut">' . h($c['kana']) . '</span>' : '') . '</td><td>' . h($c['pref'] . ' ' . $c['address']) . '</td><td class="d">' . h($c['tel']) . '</td><td>' . implode('<br>', array_map(fn($s) => '<a href="' . h(ksl_u('system', array('id' => $s['id']))) . '">' . h($s['name']) . '</a> <span class="mut">' . h(ksl_fmt(ksl_kw($s), 2)) . 'kW' . ((float)$s['batt_kwh'] > 0 ? '・蓄電池' : '') . '</span>', $ss)) . '</td></tr>';
    }
    echo '</table></div>' . (!$cs ? '<p class="mut">' . ($q !== '' ? '見つかりません。' : 'お客様がまだありません。') . '</p>' : '') . '</div>';
    ksl_foot();
}
function ksl_page_customer_edit(int $id): void
{
    $c = ksl_get('customers', $id); if ($id && !$c) { ksl_404(); return; }
    $err = ''; $v = $c ?: array();
    if (ksl_post()) {
        [$v, $err] = ksl_read(ksl_spec('customer'), $_POST);
        if (!ksl_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $c) {
            if (ksl_one('SELECT id FROM systems WHERE customer_id = ?', array($id))) $err = '設備が結び付いているので消せません。先に設備を消してください（点検の記録も消えます）。';
            else { ksl_exec('DELETE FROM customers WHERE id = ?', array($id)); ksl_go(ksl_u('customers')); return; }
        }
        if (!$err) { if ($c) ksl_update('customers', $id, $v); else $id = ksl_insert('customers', $v); ksl_go(ksl_u('customer', array('id' => $id))); return; }
    }
    ksl_head(($c ? 'お客様を直す' : 'お客様を足す') . '｜' . KSL_NAME); ksl_top('customers');
    echo '<div class="card"><h1>' . ($c ? 'お客様を直す' : 'お客様を足す') . '</h1>' . ksl_msgs('', $err) . '<form method="post">' . ksl_csrf() . ksl_fields(ksl_spec('customer'), $v)
       . '<p class="mut">設備は、お客様を保存したあとの画面で足します（自宅と工場など、1人のお客様に設備をいくつでも入れられます）。</p>'
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h($c ? ksl_u('customer', array('id' => $id)) : ksl_u('customers')) . '">戻る</a>'
       . ($c ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'このお客様を消します。消しますか？\')">消す</button>' : '') . '</p></form></div>';
    ksl_foot();
}
function ksl_page_customer(int $id): void
{
    $c = ksl_get('customers', $id); if (!$c) { ksl_404(); return; }
    ksl_head($c['name'] . '｜' . KSL_NAME); ksl_top('customers');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(ksl_u('customers')) . '">← お客様</a></p><div class="card"><div class="bar"><h1 style="margin:0">' . h($c['name']) . '</h1><span style="flex:1"></span><a class="btn gray sm" href="' . h(ksl_u('customer_edit', array('id' => $id))) . '">直す</a></div>'
       . '<dl class="meta" style="margin-top:8px"><dt>ふりがな</dt><dd>' . h($c['kana']) . '</dd><dt>住所</dt><dd>' . h($c['pref'] . ' ' . $c['address']) . '</dd><dt>電話</dt><dd>' . h($c['tel']) . '</dd><dt>メール</dt><dd>' . h($c['email']) . '</dd><dt>連絡の方法</dt><dd>' . h($c['contact']) . '</dd>' . ($c['note'] ? '<dt>メモ</dt><dd>' . h($c['note']) . '</dd>' : '') . '</dl></div>';
    $ss = ksl_all('SELECT * FROM systems WHERE customer_id = ? ORDER BY id', array($id));
    echo '<div class="card"><div class="bar"><h2 style="margin:0">設備</h2><span style="flex:1"></span><a class="btn sm" href="' . h(ksl_u('system_edit', array('customer' => $id))) . '">＋ 設備を足す</a></div>';
    echo ksl_systems_table($ss) . (!$ss ? '<p class="mut">設備はまだありません。</p>' : '') . '</div>';
    ksl_foot();
}

/* ----- 設備 ----- */
function ksl_systems_table(array $ss): string
{
    if (!$ss) return '';
    $o = '<div class="scroll-x" style="margin-top:8px"><table><tr><th>お客様・設備</th><th>出力・機器</th><th>区分</th><th>次の点検</th><th>手続き</th><th>調達期間の終わり</th></tr>';
    foreach ($ss as $s) {
        $n = ksl_next_insp($s); $todo = ksl_tasks_todo($s);
        $o .= '<tr><td><a href="' . h(ksl_u('system', array('id' => $s['id']))) . '"><b>' . h($s['name']) . '</b></a><br><span class="mut">' . h(ksl_cname((int)$s['customer_id'])) . '・' . h($s['address']) . '</span></td>'
            . '<td>' . h(ksl_fmt(ksl_kw($s), 2)) . ' kW<br><span class="mut">' . h(trim($s['panel_maker'] . ' ' . $s['pcs_maker'])) . ((float)$s['batt_kwh'] > 0 ? '・蓄電池 ' . h(ksl_fmt((float)$s['batt_kwh'], 1)) . 'kWh' : '') . '</span></td>'
            . '<td>' . h(ksl_kubun_label($s)) . (ksl_kubun_mismatch($s) ? ' ' . ksl_tag('q', '出力と食い違い') : '') . '</td>'
            . '<td class="d">' . ksl_lv(ksl_level($n['date'], ksl_soon('insp')), $n['date']) . '</td>'
            . '<td>' . ($todo ? ksl_tag('todo', 'まだ ' . count($todo) . '件') : ksl_tag('ok', 'なし')) . '</td>'
            . '<td class="d">' . (in_array($s['fit_kind'], array('fit', 'fip'), true) && $s['fit_end'] !== '' ? ksl_lv(ksl_level((string)$s['fit_end'], ksl_soon('fit')), (string)$s['fit_end']) : '<span class="mut">' . h(ksl_fit_kinds()[$s['fit_kind']] ?? '') . '</span>') . '</td></tr>';
    }
    return $o . '</table></div>';
}
function ksl_page_systems(): void
{
    $kb = (string)($_GET['kubun'] ?? ''); $ss = ksl_systems();
    if ($kb !== '') $ss = array_values(array_filter($ss, fn($s) => ksl_kubun($s)[0] === $kb));
    ksl_head('設備｜' . KSL_NAME); ksl_top('systems');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">設備</h1><span style="flex:1"></span><a class="btn gray sm" target="_blank" href="' . h(ksl_u('print', array('f' => 'systems', 'kubun' => $kb))) . '">設備台帳を印刷</a><a class="btn gray sm" href="' . h(ksl_u('csv', array('t' => 'systems'))) . '">CSV</a></div>'
       . '<form class="bar" style="margin-top:8px"><input type="hidden" name="p" value="systems"><select name="kubun" onchange="this.form.submit()"><option value="">すべての区分</option>';
    foreach (ksl_kubuns() as $k => $v) echo '<option value="' . h($k) . '"' . ($k === $kb ? ' selected' : '') . '>' . h($v['name']) . '</option>';
    echo '</select><span class="mut">' . count($ss) . '件</span></form>' . ksl_systems_table($ss) . (!$ss ? '<p class="mut">設備がありません。お客様の画面から足します。</p>' : '') . '</div>';
    ksl_foot();
}
function ksl_page_system_edit(int $id): void
{
    $s = ksl_get('systems', $id); if ($id && !$s) { ksl_404(); return; }
    $err = ''; $v = $s ?: array('customer_id' => (int)($_GET['customer'] ?? 0), 'inspect_months' => '12');
    if (ksl_post()) {
        [$v, $err] = ksl_read(ksl_spec('system'), $_POST);
        if (!ksl_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $s) {
            foreach (ksl_all('SELECT id FROM inspections WHERE system_id = ?', array($id)) as $i) ksl_delete_files('insp', (int)$i['id']);
            ksl_exec('DELETE FROM systems WHERE id = ?', array($id)); ksl_go(ksl_u('customer', array('id' => $s['customer_id']))); return;
        }
        if (!$err && $v['customer_id'] && !ksl_get('customers', (int)$v['customer_id'])) $err = 'お客様を選んでください。';
        if (!$err && $v['fit_start'] !== '' && $v['fit_end'] !== '' && $v['fit_end'] < $v['fit_start']) $err = '調達期間の終わりが始めより前になっています。';
        if (!$err) { if ($s) ksl_update('systems', $id, $v); else $id = ksl_insert('systems', $v); ksl_go(ksl_u('system', array('id' => $id))); return; }
    }
    ksl_head(($s ? '設備を直す' : '設備を足す') . '｜' . KSL_NAME); ksl_top('systems');
    echo '<div class="card"><h1>' . ($s ? '設備を直す' : '設備を足す') . '</h1>' . ksl_msgs('', $err)
       . '<div class="info">工事の記録・機器の保証書・認定の通知を見て入れてください。電気事業法の区分は、太陽電池の出力が 10kW 未満なら一般用、10kW 以上 50kW 未満なら小規模事業用、それ以上や高圧で受電する構内にあるものは自家用（事業用）が目安です（規則 第48条）。</div>'
       . '<form method="post">' . ksl_csrf() . ksl_fields(ksl_spec('system'), $v)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h($s ? ksl_u('system', array('id' => $id)) : ksl_u('systems')) . '">戻る</a>'
       . ($s ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この設備と、発電量・点検の記録・写真・保証をすべて消します。消しますか？\')">消す</button>' : '') . '</p></form></div>';
    ksl_foot();
}
/** 24か月の発電量の棒（今年度の色と前年の色）。SVG。 */
function ksl_chart(array $g, string $endYm, int $n = 24): string
{
    $yms = array(); for ($i = $n - 1; $i >= 0; $i--) $yms[] = ksl_ym_add($endYm, -$i);
    $max = 0.0; foreach ($yms as $ym) $max = max($max, (float)($g[$ym] ?? 0)); if ($max <= 0) return '<p class="mut">発電量の記録がまだありません。</p>';
    $W = 720; $H = 200; $bw = $W / $n; $o = '<svg class="chart" viewBox="0 0 ' . $W . ' ' . ($H + 34) . '" role="img" aria-label="月ごとの発電量">';
    foreach ($yms as $i => $ym) {
        $v = $g[$ym] ?? null; $x = $i * $bw + 3;
        if ($v !== null) { $hh = round($v / $max * $H); $y = ksl_yoy($g, $ym); $col = $y !== null && $y <= -ksl_soon('drop') ? '#c2410c' : ($i >= $n - 12 ? '#f59e0b' : '#d6c7ae'); $o .= '<rect x="' . round($x, 1) . '" y="' . ($H - $hh) . '" width="' . round($bw - 6, 1) . '" height="' . $hh . '" fill="' . $col . '" rx="2"><title>' . h($ym . ' ' . ksl_fmt($v, 0) . 'kWh' . ($y !== null ? '（前年同月 ' . ($y > 0 ? '+' : '') . ksl_fmt($y, 1) . '％）' : '')) . '</title></rect>'; }
        if ((int)substr($ym, 5) % 3 === 1) $o .= '<text x="' . round($x, 1) . '" y="' . ($H + 16) . '" font-size="11" fill="#6b5d50">' . h(substr($ym, 2, 2) . '/' . (int)substr($ym, 5)) . '</text>';
    }
    return $o . '<text x="0" y="' . ($H + 32) . '" font-size="11" fill="#6b5d50">直近12か月は濃い色、前年同月より ' . ksl_soon('drop') . '％以上少ない月は赤。最大 ' . h(ksl_fmt($max, 0)) . ' kWh</text></svg>';
}
function ksl_page_system(int $id): void
{
    $s = ksl_get('systems', $id); if (!$s) { ksl_404(); return; }
    $c = ksl_get('customers', (int)$s['customer_id']) ?: array('id' => 0, 'name' => '', 'tel' => '');
    ksl_head($s['name'] . '｜' . KSL_NAME); ksl_top('systems');
    $n = ksl_next_insp($s); $g = ksl_gen($id); $fk = (string)$s['fit_kind'];
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(ksl_u('customer', array('id' => $c['id']))) . '">← ' . h($c['name']) . '</a></p><div class="card"><div class="bar"><h1 style="margin:0">' . h($s['name']) . '</h1><span style="flex:1"></span><a class="btn gray sm" href="' . h(ksl_u('system_edit', array('id' => $id))) . '">直す</a><a class="btn sm" href="' . h(ksl_u('insp_edit', array('system' => $id))) . '">＋ 点検を記録</a></div>'
       . '<div class="grid2" style="margin-top:8px"><dl class="meta"><dt>お客様</dt><dd>' . h($c['name']) . '（' . h($c['tel']) . '）</dd><dt>設置場所</dt><dd>' . h($s['pref'] . ' ' . $s['address']) . '</dd><dt>パネル</dt><dd>' . h(ksl_join(array(trim($s['panel_maker'] . ' ' . $s['panel_model']), $s['panel_count'] !== '' ? $s['panel_count'] . '枚' : '', $s['panel_kw'] !== '' ? $s['panel_kw'] . ' kW' : ''))) . '</dd><dt>パワコン</dt><dd>' . h(ksl_join(array(trim($s['pcs_maker'] . ' ' . $s['pcs_model']), $s['pcs_count'] !== '' ? $s['pcs_count'] . '台' : '', $s['pcs_kw'] !== '' ? $s['pcs_kw'] . ' kW' : ''))) . '</dd>'
       . ((float)$s['batt_kwh'] > 0 || $s['batt_maker'] !== '' ? '<dt>蓄電池</dt><dd>' . h(ksl_join(array(trim($s['batt_maker'] . ' ' . $s['batt_model']), $s['batt_kwh'] !== '' ? $s['batt_kwh'] . ' kWh' : '', $s['batt_on'] !== '' ? $s['batt_on'] . ' 設置' : ''))) . '</dd>' : '') . '<dt>発電量の見方</dt><dd>' . h($s['monitor']) . '</dd></dl>'
       . '<dl class="meta"><dt>設置工事</dt><dd>' . h($s['installed_on']) . '</dd><dt>使用開始</dt><dd>' . h($s['start_on']) . '</dd><dt>区分</dt><dd>' . h(ksl_kubun_label($s)) . '・' . h(ksl_fmt(ksl_kw($s), 2)) . ' kW' . ((int)$s['koatsu'] ? '・高圧の構内' : '') . '</dd><dt>保安の担当</dt><dd>' . h($s['hoan_tantou']) . '</dd><dt>認定</dt><dd>' . h(ksl_fit_kinds()[$fk] ?? '') . ($s['fit_id'] !== '' ? '・' . h($s['fit_id']) : '') . ($s['fit_end'] !== '' ? '<br>調達期間 ' . h($s['fit_start']) . '〜' . h($s['fit_end']) : '') . '</dd><dt>次の点検</dt><dd>' . ($n['date'] !== '' ? ksl_lv(ksl_level($n['date'], ksl_soon('insp')), $n['date']) . ' <span class="mut">' . h($n['how']) . '</span>' : '<span class="mut">点検の頻度が未記入</span>') . '</dd></dl></div>'
       . (ksl_kubun_mismatch($s) ? '<div class="note">入れた区分（' . h(ksl_kubuns()[$s['kubun']]['name']) . '）と、出力からの目安（' . h(ksl_kubuns()[ksl_kubun_guess(ksl_kw($s), (bool)(int)$s['koatsu'])]['name']) . '）が食い違っています。出力と区分を確かめてください。</div>' : '')
       . ($s['note'] !== '' ? '<p class="mut" style="margin-top:8px">' . nl2br(h($s['note'])) . '</p>' : '') . '</div>';
    $ts = ksl_tasks($s);
    echo '<div class="card"><h2>手続きの目安</h2>' . ($ts ? '<div class="scroll-x"><table><tr><th>こと</th><th>状態</th><th>説明</th><th>根拠</th></tr>' . implode('', array_map(fn($t) => '<tr><td>' . h($t['label']) . '</td><td>' . ksl_task_tag($t) . '</td><td>' . h($t['why']) . '</td><td class="d">' . h($t['basis']) . '</td></tr>', $ts)) . '</table></div>' : '<p class="mut">出力と区分を入れると、手続きの目安が出ます。</p>') . '</div>';
    echo '<div class="card"><div class="bar"><h2 style="margin:0">発電量</h2><span style="flex:1"></span><a class="btn gray sm" href="' . h(ksl_u('gen', array('system' => $id))) . '">入れる・直す</a><a class="btn gray sm" href="' . h(ksl_u('gen_csv', array('system' => $id))) . '">CSV を取り込む</a></div><div style="margin-top:8px">' . ksl_chart($g, ksl_ym_add(substr(ksl_today(), 0, 7), -1)) . '</div>';
    if ($g) { $last = array_key_last($g); $y = ksl_yoy($g, $last); echo '<p class="mut">最後の記録 ' . h($last) . '：' . h(ksl_fmt($g[$last], 0)) . ' kWh' . ($y !== null ? '（前年同月より ' . ($y > 0 ? '+' : '') . h(ksl_fmt($y, 1)) . '％）' : '') . '・直近12か月の合計 ' . h(ksl_fmt(array_sum(array_filter($g, fn($k) => $k > ksl_ym_add($last, -12), ARRAY_FILTER_USE_KEY)), 0)) . ' kWh</p>'; }
    echo '</div>';
    $is = ksl_all('SELECT * FROM inspections WHERE system_id = ? ORDER BY (done_on = \'\') DESC, COALESCE(NULLIF(done_on, \'\'), planned_on) DESC', array($id));
    echo '<div class="card"><div class="bar"><h2 style="margin:0">点検の予定と記録</h2><span style="flex:1"></span><a class="btn sm" href="' . h(ksl_u('insp_edit', array('system' => $id))) . '">＋ 点検を記録</a></div>' . ksl_insp_table($is, false) . (!$is ? '<p class="mut" style="margin-top:8px">点検の記録はまだありません。</p>' : '') . '</div>';
    $ws = ksl_all('SELECT * FROM warranties WHERE system_id = ? ORDER BY until', array($id));
    echo '<div class="card"><div class="bar"><h2 style="margin:0">機器の保証</h2><span style="flex:1"></span><a class="btn sm" href="' . h(ksl_u('warranty_edit', array('system' => $id))) . '">＋ 保証を足す</a></div>';
    if ($ws) { echo '<div class="scroll-x" style="margin-top:8px"><table><tr><th>保証</th><th>会社・番号</th><th>中身</th><th>終わり</th></tr>'; foreach ($ws as $w) echo '<tr><td><a href="' . h(ksl_u('warranty_edit', array('id' => $w['id']))) . '">' . h(ksl_warranty_kinds()[$w['kind']] ?? $w['kind']) . '</a></td><td>' . h($w['maker']) . '<br><span class="mut">' . h($w['cert_no']) . '</span></td><td>' . h($w['cond']) . '</td><td class="d">' . ksl_lv(ksl_level((string)$w['until'], ksl_soon('warr')), (string)$w['until']) . '</td></tr>'; echo '</table></div>'; }
    else echo '<p class="mut" style="margin-top:8px">保証はまだありません。保証書を見て入れてください。</p>';
    echo '</div>';
    ksl_foot();
}
function ksl_insp_table(array $is, bool $withSystem): string
{
    if (!$is) return '';
    $o = '<div class="scroll-x" style="margin-top:8px"><table><tr><th>日</th>' . ($withSystem ? '<th>お客様・設備</th>' : '') . '<th>種類</th><th>結果</th><th>所見</th><th class="noprint"></th></tr>';
    foreach ($is as $i) {
        $s = $withSystem ? ksl_get('systems', (int)$i['system_id']) : null;
        $date = $i['done_on'] !== '' ? h($i['done_on']) : '予定 ' . ksl_lv(ksl_level((string)$i['planned_on'], ksl_soon('insp')), (string)$i['planned_on']);
        $np = count(ksl_files('insp', (int)$i['id']));
        $o .= '<tr><td class="d">' . $date . ($i['status'] === 'draft' ? '<br>' . ksl_tag('draft', 'AI の下書き') : '') . '</td>' . ($withSystem ? '<td>' . ($s ? '<a href="' . h(ksl_u('system', array('id' => $s['id']))) . '">' . h(ksl_sname($s)) . '</a>' : '') . '</td>' : '')
            . '<td>' . h(ksl_insp_kinds()[$i['kind']] ?? '') . '<br><span class="mut">' . h($i['inspector']) . '</span></td><td>' . ($i['result'] !== '' ? ksl_tag($i['result'], ksl_insp_results()[$i['result']] ?? '') : '') . '</td><td>' . h(mb_strimwidth((string)$i['findings'], 0, 90, '…')) . ($np ? '<br><span class="mut">写真 ' . $np . '枚</span>' : '') . '</td>'
            . '<td class="noprint" style="white-space:nowrap"><a class="btn gray sm" href="' . h(ksl_u('insp_edit', array('id' => $i['id']))) . '">' . ($i['done_on'] !== '' ? '開く' : '記録する') . '</a>' . ($i['done_on'] !== '' && $i['status'] === '' ? ' <a class="btn gray sm" target="_blank" href="' . h(ksl_u('print', array('f' => 'report', 'id' => $i['id']))) . '">報告書</a>' : '') . '</td></tr>';
    }
    return $o . '</table></div>';
}
function ksl_page_warranty_edit(int $id): void
{
    $w = ksl_get('warranties', $id); if ($id && !$w) { ksl_404(); return; }
    $sid = $w ? (int)$w['system_id'] : (int)($_GET['system'] ?? 0); $s = ksl_get('systems', $sid); if (!$s) { ksl_404(); return; }
    $err = ''; $v = $w ?: array();
    if (ksl_post()) {
        [$v, $err] = ksl_read(ksl_spec('warranty'), $_POST);
        if (!ksl_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $w) { ksl_exec('DELETE FROM warranties WHERE id = ?', array($id)); ksl_go(ksl_u('system', array('id' => $sid))); return; }
        if (!$err) { if ($w) ksl_update('warranties', $id, $v); else ksl_insert('warranties', $v + array('system_id' => $sid)); ksl_go(ksl_u('system', array('id' => $sid))); return; }
    }
    ksl_head(($w ? '保証を直す' : '保証を足す') . '｜' . KSL_NAME); ksl_top('systems');
    echo '<div class="card"><h1>' . ($w ? '保証を直す' : '保証を足す') . '</h1><p class="mut">' . h(ksl_sname($s)) . '</p>' . ksl_msgs('', $err) . '<form method="post"' . ($w ? ' action="' . h(ksl_u('warranty_edit', array('id' => $id))) . '"' : '') . '>' . ksl_csrf() . ksl_fields(ksl_spec('warranty'), $v)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(ksl_u('system', array('id' => $sid))) . '">戻る</a>'
       . ($w ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この保証を消しますか？\')">消す</button>' : '') . '</p></form></div>';
    ksl_foot();
}

/* ----- 発電量 ----- */
/** 発電量を入れる（同じ設備・同じ月は上書き）。kWh が null なら消す。 */
function ksl_gen_put(int $sid, string $ym, ?float $kwh, string $src): void
{
    if ($kwh === null) { ksl_exec('DELETE FROM gen WHERE system_id = ? AND ym = ?', array($sid, $ym)); return; }
    ksl_exec('INSERT INTO gen (system_id, ym, kwh, source, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?) ON CONFLICT(system_id, ym) DO UPDATE SET kwh = excluded.kwh, source = excluded.source, updated_at = excluded.updated_at', array($sid, $ym, $kwh, $src, ksl_now(), ksl_now()));
}
function ksl_system_select(int $sel, string $name = 'system', bool $submit = true): string
{
    $o = '<select name="' . h($name) . '"' . ($submit ? ' onchange="this.form.submit()"' : '') . '><option value="">（設備を選ぶ）</option>';
    foreach (ksl_systems() as $s) $o .= '<option value="' . (int)$s['id'] . '"' . ((int)$s['id'] === $sel ? ' selected' : '') . '>' . h(ksl_sname($s)) . '</option>';
    return $o . '</select>';
}
function ksl_page_gen(): void
{
    $sid = (int)($_GET['system'] ?? 0); $s = ksl_get('systems', $sid); $msg = ''; $err = '';
    $end = ksl_ym((string)($_GET['end'] ?? '')) ?: ksl_ym_add(substr(ksl_today(), 0, 7), -1);
    if ($s && ksl_post()) {
        if (!ksl_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        else {
            $n = 0; $bad = array();
            foreach ((array)($_POST['kwh'] ?? array()) as $ym => $raw) {
                $ym = ksl_ym((string)$ym); if ($ym === '') continue; $raw = trim((string)$raw);
                $old = ksl_gen($sid)[$ym] ?? null; $v = $raw === '' ? null : ksl_num($raw);
                if ($raw !== '' && ($v === null || $v < 0)) { $bad[] = $ym; continue; }
                if ($v !== $old) { ksl_gen_put($sid, $ym, $v, '手入力'); $n++; }
            }
            $msg = $n . 'か月分を保存しました。'; if ($bad) $err = '数として読めなかった月：' . implode('・', $bad);
        }
    }
    ksl_head('発電量｜' . KSL_NAME); ksl_top('gen');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">発電量</h1><span style="flex:1"></span><a class="btn gray sm" href="' . h(ksl_u('gen_csv', array('system' => $sid))) . '">CSV を取り込む</a><a class="btn gray sm" href="' . h(ksl_u('csv', array('t' => 'gen'))) . '">CSV に書き出す</a></div>'
       . '<form class="bar" style="margin-top:8px"><input type="hidden" name="p" value="gen">' . ksl_system_select($sid) . '</form>' . ksl_msgs($msg, $err);
    if (!$s) {
        echo '<p class="mut" style="margin-top:8px">設備を選ぶと、月ごとの発電量（kWh）を前年同月と並べて入れられます。遠隔モニタやパワコンから書き出した CSV は「CSV を取り込む」から入れられます。</p>';
        $rows = array(); foreach (ksl_systems() as $x) { $g = ksl_gen((int)$x['id']); $last = $g ? array_key_last($g) : ''; $rows[] = '<tr><td><a href="' . h(ksl_u('gen', array('system' => $x['id']))) . '">' . h(ksl_sname($x)) . '</a></td><td class="d">' . h($last ?: '—') . '</td><td class="n">' . ($last ? h(ksl_fmt($g[$last], 0)) . ' kWh' : '') . '</td><td class="n">' . ($last && ($y = ksl_yoy($g, $last)) !== null ? ksl_tag($y <= -ksl_soon('drop') ? 'over' : 'ok', ($y > 0 ? '+' : '') . ksl_fmt($y, 1) . '％') : '') . '</td></tr>'; }
        if ($rows) echo '<div class="scroll-x"><table><tr><th>設備</th><th>最後の記録</th><th class="n">発電量</th><th class="n">前年同月</th></tr>' . implode('', $rows) . '</table></div>';
        echo '</div>'; ksl_foot(); return;
    }
    $g = ksl_gen($sid);
    echo '<div style="margin-top:8px">' . ksl_chart($g, $end) . '</div><form method="post" action="' . h(ksl_u('gen', array('system' => $sid, 'end' => $end))) . '">' . ksl_csrf()
       . '<div class="scroll-x"><table><tr><th>月</th><th class="n">発電量（kWh）</th><th class="n">前年同月</th><th class="n">増減</th><th>入れ方</th></tr>';
    for ($i = 0; $i < 24; $i++) {
        $ym = ksl_ym_add($end, -$i); $y = ksl_yoy($g, $ym); $src = (string)(ksl_one('SELECT source FROM gen WHERE system_id = ? AND ym = ?', array($sid, $ym))['source'] ?? '');
        echo '<tr><td class="d">' . h($ym) . '</td><td class="n"><input type="text" name="kwh[' . h($ym) . ']" value="' . h(isset($g[$ym]) ? ksl_fmt($g[$ym], 1) : '') . '" inputmode="decimal" style="max-width:130px;text-align:right"></td><td class="n">' . h(isset($g[ksl_ym_add($ym, -12)]) ? ksl_fmt($g[ksl_ym_add($ym, -12)], 0) : '') . '</td><td class="n">' . ($y !== null ? ksl_tag($y <= -ksl_soon('drop') ? 'over' : 'ok', ($y > 0 ? '+' : '') . ksl_fmt($y, 1) . '％') : '') . '</td><td class="mut">' . h($src) . '</td></tr>';
    }
    echo '</table></div><p style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(ksl_u('gen', array('system' => $sid, 'end' => ksl_ym_add($end, -24)))) . '">それより前の24か月</a><a class="btn gray" href="' . h(ksl_u('system', array('id' => $sid))) . '">設備に戻る</a></p><p class="mut">空にして保存すると、その月の記録を消します。</p></form></div>';
    ksl_foot();
}
function ksl_csv_rows(string $text): array
{
    if (!mb_check_encoding($text, 'UTF-8')) $text = mb_convert_encoding($text, 'UTF-8', 'SJIS-win');
    $text = (string)preg_replace('/^\xEF\xBB\xBF/', '', $text);
    $sep = substr_count(strtok($text, "\n") ?: '', "\t") > substr_count(strtok($text, "\n") ?: '', ',') ? "\t" : ',';
    $f = fopen('php://memory', 'r+'); fwrite($f, $text); rewind($f); $rows = array();
    while (($r = fgetcsv($f, null, $sep, '"', '\\')) !== false) { if ($r === array(null) || implode('', array_map('trim', array_map('strval', $r))) === '') continue; $rows[] = array_map(fn($x) => trim((string)$x), $r); }
    fclose($f); return $rows;
}
function ksl_norm_head(string $s): string { return str_replace(array(' ', '　', "\t", '（', '）', '(', ')', '[', ']'), '', mb_convert_kana($s, 'as', 'UTF-8')); }
/**
 * 発電量の CSV を読み込む。見出しで列を合わせる：設備ID・設備（「お客様・設備」の名前か設備の名前）・年月 または 日付（日ごとの値は月に足し合わせる）・発電量（kWh）。
 * $sid を渡すと、設備の列が無い CSV をその設備のものとして読む（遠隔モニタ・パワコンから書き出した1台分）。$manual は列の番号の指定（見出しが違うとき）。
 * 同じ設備・同じ月は上書き（日ごとの CSV は、その CSV に入っている日の合計で上書き）。
 */
function ksl_import_gen(string $text, int $sid = 0, array $manual = array(), bool $dry = false): array
{
    $rows = ksl_csv_rows($text); if (count($rows) < 2) return array('error' => '2行以上の CSV（1行目は見出し）を入れてください。');
    $head = array_shift($rows); $nh = array_map('ksl_norm_head', $head); $ix = array();
    $want = array('sid' => array('設備ID', 'ID', 'id'), 'sname' => array('設備', '設備名', 'お客様・設備', '発電所', '発電所名'), 'ym' => array('年月', '月'), 'date' => array('日付', '年月日', '日時', 'date', 'Date'), 'kwh' => array('発電量kWh', '発電量', '発電電力量', '発電電力量kWh', 'kWh', '発電kWh'));
    foreach ($want as $k => $names) foreach ($nh as $i => $hn) if (!isset($ix[$k]) && in_array($hn, array_map('ksl_norm_head', $names), true)) $ix[$k] = $i;
    if (!isset($ix['kwh'])) foreach ($nh as $i => $hn) if (str_contains($hn, '発電') && !in_array($i, $ix, true)) { $ix['kwh'] = $i; break; }
    foreach ($manual as $k => $i) if ($i !== '' && isset($want[$k]) && isset($head[(int)$i])) $ix[$k] = (int)$i;
    $res = array('head' => $head, 'ix' => $ix);
    if (!isset($ix['kwh']) || (!isset($ix['ym']) && !isset($ix['date']))) return $res + array('error' => '「年月」か「日付」の列と「発電量」の列が見つかりません。下の「列を選ぶ」で選んでください。');
    if (!$sid && !isset($ix['sid']) && !isset($ix['sname'])) return $res + array('error' => '「設備ID」か「設備」の列が無い CSV は、上で取り込む設備を選んでください。');
    $byName = array(); foreach (ksl_systems() as $s) { $byName[ksl_norm_head(ksl_sname($s))] = (int)$s['id']; $byName[ksl_norm_head((string)$s['name'])] = $byName[ksl_norm_head((string)$s['name'])] ?? (int)$s['id']; }
    $sum = array(); $notes = array(); $skipped = 0;
    foreach ($rows as $n => $r) {
        $line = $n + 2; $tid = $sid;
        if (isset($ix['sid']) && ($r[$ix['sid']] ?? '') !== '') $tid = (int)$r[$ix['sid']];
        elseif (isset($ix['sname']) && ($r[$ix['sname']] ?? '') !== '') $tid = $byName[ksl_norm_head($r[$ix['sname']])] ?? 0;
        if (!$tid || !ksl_get('systems', $tid)) { $skipped++; $notes[] = $line . '行目：設備が台帳に見つかりません'; continue; }
        $ym = isset($ix['ym']) ? ksl_ym((string)($r[$ix['ym']] ?? '')) : ''; if ($ym === '' && isset($ix['date'])) $ym = ksl_ym((string)($r[$ix['date']] ?? ''));
        $v = ksl_num((string)($r[$ix['kwh']] ?? ''));
        if ($ym === '' || $v === null || $v < 0) { $skipped++; $notes[] = $line . '行目：年月か発電量が読めません'; continue; }
        $sum[$tid][$ym] = ($sum[$tid][$ym] ?? 0) + $v;
    }
    $months = 0;
    if (!$dry) foreach ($sum as $tid => $ms) foreach ($ms as $ym => $v) { ksl_gen_put($tid, $ym, round($v, 3), 'CSV'); $months++; }
    else foreach ($sum as $ms) $months += count($ms);
    return $res + array('months' => $months, 'systems' => count($sum), 'skipped' => $skipped, 'notes' => $notes, 'sum' => $sum);
}
function ksl_page_gen_csv(): void
{
    $sid = (int)($_GET['system'] ?? $_POST['system'] ?? 0); $msg = ''; $err = ''; $res = null; $text = '';
    if (ksl_post()) {
        $sid = (int)($_POST['system'] ?? 0);
        $text = (string)($_POST['csv_text'] ?? ''); $f = $_FILES['csv'] ?? null;
        if ($f && ($f['error'] ?? 1) === UPLOAD_ERR_OK) $text = (string)file_get_contents($f['tmp_name']);
        if (!ksl_csrf_ok()) $err = '画面を開き直してから、もう一度やってください。';
        elseif (trim($text) === '') $err = 'CSV を選ぶか、貼ってください。';
        else { $res = ksl_import_gen($text, $sid, (array)($_POST['col'] ?? array())); if (isset($res['error'])) $err = $res['error']; else $msg = $res['systems'] . '台の設備の ' . $res['months'] . 'か月分を入れました（読めずに飛ばした行 ' . $res['skipped'] . '件）。'; }
    }
    ksl_head('発電量の CSV を取り込む｜' . KSL_NAME); ksl_top('gen');
    echo '<div class="card"><h1>発電量の CSV を取り込む</h1>' . ksl_msgs($msg, $err);
    if ($res && !empty($res['notes'])) echo '<div class="note">' . implode('<br>', array_map('h', array_slice($res['notes'], 0, 30))) . '</div>';
    echo '<p>遠隔モニタ・パワコン・お客様の検針票の記録を、CSV で取り込みます。列は1行目の見出しの名前で合わせます：<b>設備ID</b> または <b>設備</b>（「お客様・設備」の名前か設備の名前）、<b>年月</b> または <b>日付</b>、<b>発電量</b>（kWh）。日ごとの CSV は月ごとに足し合わせます。同じ設備・同じ月は上書きします。Shift_JIS でも UTF-8 でも、タブ区切りでも読めます。</p>'
       . '<form method="post" enctype="multipart/form-data">' . ksl_csrf() . '<label class="f">設備の列が無い CSV（1台分）のときは、取り込む設備</label>' . ksl_system_select($sid, 'system', false)
       . '<div class="grid2" style="margin-top:6px"><div><label class="f">CSV ファイル</label><input type="file" name="csv" accept=".csv,.txt,text/csv"></div><div><label class="f">または貼る</label><textarea name="csv_text" placeholder="設備ID,年月,発電量&#10;1,2026-04,612.5">' . h($res && isset($res['error']) ? $text : '') . '</textarea></div></div>';
    if ($res && isset($res['head'])) {
        echo '<details class="box"' . (isset($res['error']) ? ' open' : '') . '><summary><b>列を選ぶ</b>（見出しの名前が違う CSV のとき）</summary><div class="fg" style="margin-top:6px">';
        foreach (array('sid' => '設備ID', 'sname' => '設備の名前', 'ym' => '年月', 'date' => '日付', 'kwh' => '発電量（kWh）') as $k => $l) { echo '<div class="w3"><label class="f">' . h($l) . '</label><select name="col[' . h($k) . ']"><option value="">（なし）</option>'; foreach ($res['head'] as $i => $hn) echo '<option value="' . $i . '"' . (isset($res['ix'][$k]) && $res['ix'][$k] === $i ? ' selected' : '') . '>' . h(($i + 1) . '：' . $hn) . '</option>'; echo '</select></div>'; }
        echo '</div></details>';
    }
    echo '<p style="margin-top:10px"><button class="btn">取り込む</button></p></form>'
       . '<details class="box"><summary>見本の CSV</summary><pre style="white-space:pre-wrap;font-size:13px">設備ID,年月,発電量' . "\n" . '1,2026-04,612.5' . "\n" . '1,2026-05,688' . "\n\n" . '（1台分・日ごと）' . "\n" . '日付,発電量(kWh)' . "\n" . '2026/11/01,14.2' . "\n" . '2026/11/02,9.8</pre><p class="mut">設備ID は設備の画面のアドレスの id= の数です。設備の一覧の CSV にも入っています。</p></details></div>';
    ksl_foot();
}

/* ----- 点検 ----- */
function ksl_page_inspections(): void
{
    $st = (string)($_GET['st'] ?? 'plan'); $sid = (int)($_GET['system'] ?? 0);
    $where = array('plan' => "status = '' AND done_on = ''", 'done' => "status = '' AND done_on <> ''", 'draft' => "status = 'draft'", 'all' => '1=1')[$st] ?? "status = '' AND done_on = ''";
    $is = ksl_all('SELECT * FROM inspections WHERE ' . $where . ($sid ? ' AND system_id = ' . $sid : '') . ' ORDER BY COALESCE(NULLIF(done_on, \'\'), planned_on) ' . ($st === 'plan' ? 'ASC' : 'DESC') . ' LIMIT 500');
    ksl_head('点検の予定と記録｜' . KSL_NAME); ksl_top('inspections');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">点検の予定と記録</h1><span style="flex:1"></span><a class="btn gray sm" target="_blank" href="' . h(ksl_u('print', array('f' => 'plan'))) . '">点検の予定表を印刷</a><a class="btn gray sm" href="' . h(ksl_u('csv', array('t' => 'inspections'))) . '">CSV</a></div><form class="bar" style="margin-top:8px"><input type="hidden" name="p" value="inspections"><select name="st" onchange="this.form.submit()">';
    foreach (array('plan' => '予定（まだ点検していない）', 'done' => '点検した記録', 'draft' => 'AI の下書き（確かめ待ち）', 'all' => 'すべて') as $k => $l) echo '<option value="' . $k . '"' . ($k === $st ? ' selected' : '') . '>' . h($l) . '</option>';
    echo '</select>' . ksl_system_select($sid) . '</form>';
    if ($st === 'plan') { $di = ksl_due_insp(true); $di = array_values(array_filter($di, fn($x) => $x['next']['insp'] === null && (!$sid || (int)$x['s']['id'] === $sid))); if ($di) { echo '<h2 style="margin-top:12px">頻度から出した次の点検（予定の記録がまだない設備）</h2><div class="scroll-x"><table><tr><th>目安の日</th><th>お客様・設備</th><th>どこから出した日か</th><th></th></tr>'; foreach ($di as $x) echo ksl_insp_due_row($x); echo '</table></div><h2 style="margin-top:12px">予定を入れた点検</h2>'; } }
    echo ksl_insp_table($is, true) . (!$is ? '<p class="mut">ありません。</p>' : '') . '</div>';
    ksl_foot();
}
function ksl_page_insp_edit(int $id): void
{
    $i = ksl_get('inspections', $id); if ($id && !$i) { ksl_404(); return; }
    $sid = $i ? (int)$i['system_id'] : (int)($_GET['system'] ?? 0); $s = ksl_get('systems', $sid); if (!$s) { ksl_404('設備を選んでから点検を記録してください'); return; }
    $err = ''; $msg = ''; $v = $i ?: array('kind' => 'teiki', 'planned_on' => ksl_date((string)($_GET['planned'] ?? '')));
    $checks = json_decode((string)($i['checks'] ?? '{}'), true) ?: array();
    if (ksl_post()) {
        [$v, $err] = ksl_read(ksl_spec('insp'), $_POST);
        $checks = array(); foreach (ksl_insp_items() as $k => $l) { $c = (string)($_POST['chk'][$k] ?? ''); if (in_array($c, array('ok', 'ng', 'na'), true)) $checks[$k] = $c; }
        if (!ksl_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $i) { ksl_delete_files('insp', $id); ksl_exec('DELETE FROM inspections WHERE id = ?', array($id)); ksl_go(ksl_u('system', array('id' => $sid))); return; }
        if (!$err && $v['planned_on'] === '' && $v['done_on'] === '') $err = '予定の日か、点検した日を入れてください。';
        if (!$err && $v['done_on'] !== '' && $v['done_on'] > ksl_today()) $err = '点検した日が今日より後になっています。予定なら「予定の日」に入れてください。';
        if (!$err) {
            $v['checks'] = json_encode($checks, JSON_UNESCAPED_UNICODE);
            if (!empty($_POST['confirm_draft'])) $v['status'] = '';
            if ($i) ksl_update('inspections', $id, $v); else $id = ksl_insert('inspections', $v + array('system_id' => $sid));
            $e = ksl_save_photos('insp', $id, $_FILES['photo'] ?? array(), (array)($_POST['caption'] ?? array()));
            // 点検を記録して次の予定の日を入れたら、その日の予定を1件作る（同じ日の予定がまだ無いとき）
            $isdraft = $i && $i['status'] === 'draft' && empty($_POST['confirm_draft']);
            if (!$isdraft && $v['done_on'] !== '' && $v['next_on'] !== '' && !ksl_one("SELECT id FROM inspections WHERE system_id = ? AND planned_on = ? AND done_on = ''", array($sid, $v['next_on']))) ksl_insert('inspections', array('system_id' => $sid, 'kind' => 'teiki', 'planned_on' => $v['next_on']));
            if ($e === '' && empty($_POST['stay'])) { ksl_go(ksl_u('system', array('id' => $sid))); return; }
            $i = ksl_get('inspections', $id); $msg = '保存しました。'; $err = $e;
        }
    }
    ksl_head(($i ? '点検の記録' : '点検を記録する') . '｜' . KSL_NAME); ksl_top('inspections');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(ksl_u('system', array('id' => $sid))) . '">← ' . h(ksl_sname($s)) . '</a></p><div class="card"><div class="bar"><h1 style="margin:0">' . ($i ? '点検の記録' : '点検を記録する') . '</h1><span style="flex:1"></span>' . ($i && $i['done_on'] !== '' && $i['status'] === '' ? '<a class="btn gray sm" target="_blank" href="' . h(ksl_u('print', array('f' => 'report', 'id' => $id))) . '">点検報告書を印刷</a>' : '') . '</div>'
       . '<p class="mut">' . h(ksl_sname($s)) . '・' . h($s['address']) . '・' . h(ksl_fmt(ksl_kw($s), 2)) . ' kW</p>' . ksl_msgs($msg, $err);
    if ($i && $i['status'] === 'draft') echo '<div class="note"><b>AI の下書きです</b>（' . h($i['draft_by'] ?: 'AI の窓口') . '・' . h($i['created_at']) . '）。中身を確かめ、直してから「確かめて記録にする」を押すと記録になります。それまでは点検の記録・報告書・期限の計算に入りません。</div>';
    echo '<form method="post" enctype="multipart/form-data"' . ($i ? ' action="' . h(ksl_u('insp_edit', array('id' => $id))) . '"' : ' action="' . h(ksl_u('insp_edit', array('system' => $sid))) . '"') . '>' . ksl_csrf() . ksl_fields(ksl_spec('insp'), $v);
    echo '<h3>点検の項目</h3><p class="mut">会社ごとに使う見本の項目です（法令で決まった項目ではありません）。</p><div class="scroll-x"><table><tr><th>項目</th><th>良い</th><th>悪い</th><th>見ていない・ない</th></tr>';
    foreach (ksl_insp_items() as $k => $l) { $c = $checks[$k] ?? ''; echo '<tr><td>' . h($l) . '</td>'; foreach (array('ok', 'ng', 'na') as $o) echo '<td><input type="radio" name="chk[' . h($k) . ']" value="' . $o . '"' . ($c === $o ? ' checked' : '') . ' aria-label="' . h($l . ' ' . $o) . '"></td>'; echo '</tr>'; }
    echo '</table></div><h3>写真（JPEG・PNG・' . (KSL_DEMO ? 2 : (int)KSL_PHOTO_MAX_MB) . 'MB まで・いくつでも）</h3>' . ($i ? ksl_photos_block($id) : '')
       . '<div class="grid2" style="margin-top:8px"><div><input type="file" name="photo[]" accept="image/jpeg,image/png" multiple></div><div><input type="text" name="caption[]" placeholder="写真の説明（例：南面のパネルの割れ）"></div></div>'
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap">' . ($i && $i['status'] === 'draft' ? '<button class="btn" name="confirm_draft" value="1">確かめて記録にする</button><button class="btn gray" name="stay" value="1">下書きのまま保存</button>' : '<button class="btn">保存</button><button class="btn gray" name="stay" value="1">保存して続ける（写真を足す）</button>')
       . '<a class="btn gray" href="' . h(ksl_u('system', array('id' => $sid))) . '">戻る</a>' . ($i ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この点検の記録と写真を消します。消しますか？\')">消す</button>' : '') . '</p></form></div>';
    ksl_foot();
}
function ksl_page_file(int $id): void
{
    $f = ksl_get('files', $id); $path = $f ? ksl_dir() . '/files/' . basename((string)$f['path']) : '';
    if (!$f || !is_file($path)) { ksl_404('ファイルが見つかりません'); return; }
    header('Content-Type: ' . ($f['mime'] === 'image/png' ? 'image/png' : 'image/jpeg')); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, max-age=600');
    header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode((string)$f['name']));
    readfile($path);
}
function ksl_page_file_del(int $id): void
{
    $f = ksl_get('files', $id);
    if (!$f || !ksl_post() || !ksl_csrf_ok()) { ksl_404(); return; }
    @unlink(ksl_dir() . '/files/' . basename((string)$f['path'])); ksl_exec('DELETE FROM files WHERE id = ?', array($id));
    ksl_go(ksl_u('insp_edit', array('id' => $f['owner_id'])));
}

/* ----- 期限の一覧 ----- */
function ksl_page_due(): void
{
    $di = ksl_due_insp(); $dr = ksl_drops(); $dt = ksl_due_tasks(); $dw = ksl_due_warranties(); $df = ksl_due_fit();
    ksl_head('期限の一覧｜' . KSL_NAME); ksl_top('due');
    $csv = fn(string $t) => '<a class="btn gray sm noprint" href="' . h(ksl_u('csv', array('t' => $t))) . '">CSV</a>';
    $hd = fn(string $id, string $t, int $n, string $c) => '<div class="card" id="' . $id . '"><div class="bar"><h2 style="margin:0">' . h($t) . '（' . $n . '）</h2><span style="flex:1"></span>' . $c . '</div>';
    echo '<div class="card"><div class="bar"><h1 style="margin:0">期限の一覧</h1><span style="flex:1"></span><button class="btn gray sm noprint" onclick="print()">印刷</button><a class="btn gray sm noprint" href="' . h(ksl_u('csv', array('t' => 'due'))) . '">まとめて CSV</a></div><p class="mut" style="margin-top:6px">' . h(KSL_ORG_NAME) . '・' . h(ksl_today()) . ' 現在。「近い」は点検 ' . ksl_soon('insp') . '日・保証 ' . ksl_soon('warr') . '日・調達期間 ' . ksl_soon('fit') . '日以内、落ち込みは前年同月より ' . ksl_soon('drop') . '％以上少ない月（設定）。</p></div>';
    echo $hd('insp', '点検の予定が過ぎた・近い', count($di), $csv('due_insp'));
    echo $di ? '<div class="scroll-x"><table><tr><th>予定</th><th>お客様・設備</th><th>どこから出した日か</th><th></th></tr>' . implode('', array_map('ksl_insp_due_row', $di)) . '</table></div>' : '<p class="mut">ありません。</p>';
    echo '</div>' . $hd('drop', '発電の落ち込み（直近3か月・前年同月との比べ）', count($dr), $csv('due_drop'));
    echo $dr ? '<div class="scroll-x"><table><tr><th>設備</th><th>月</th><th class="n">発電量</th><th class="n">前年同月</th><th class="n">増減</th></tr>' . implode('', array_map('ksl_drop_row', $dr)) . '</table></div><p class="mut" style="margin-top:6px">天気の年ごとの違いでも動きます。同じ地域の設備が同じように減っていれば天気、1台だけならパネルの汚れ・影・パワコンの停止などを疑う、という見方ができます。</p>' : '<p class="mut">ありません。</p>';
    echo '</div>' . $hd('task', '手続き・区分を確かめたい設備', count($dt), $csv('due_task'));
    if ($dt) { echo '<div class="scroll-x"><table><tr><th>お客様・設備</th><th>区分</th><th>まだのこと</th></tr>'; foreach ($dt as $x) echo '<tr><td><a href="' . h(ksl_u('system', array('id' => $x['s']['id']))) . '">' . h(ksl_sname($x['s'])) . '</a></td><td>' . h(ksl_kubun_label($x['s'])) . ($x['mismatch'] ? '<br>' . ksl_tag('q', '入れた区分と出力が食い違い') : '') . '</td><td>' . implode('<br>', array_map(fn($t) => h($t['label']) . ' <span class="mut">（' . h($t['basis']) . '）</span>', $x['todo'])) . '</td></tr>'; echo '</table></div>'; } else echo '<p class="mut">ありません。</p>';
    echo '</div>' . $hd('warr', '保証の終わりが過ぎた（1年以内）・近い', count($dw), $csv('due_warr'));
    if ($dw) { echo '<div class="scroll-x"><table><tr><th>終わり</th><th>お客様・設備</th><th>保証</th></tr>'; foreach ($dw as $x) echo '<tr><td class="d">' . ksl_lv($x['lv'], (string)$x['w']['until']) . '</td><td><a href="' . h(ksl_u('system', array('id' => $x['w']['system_id']))) . '">' . h(ksl_cname((int)$x['w']['customer_id']) . '・' . $x['w']['sname']) . '</a></td><td>' . h(ksl_warranty_kinds()[$x['w']['kind']] ?? '') . '<br><span class="mut">' . h($x['w']['maker'] . ' ' . $x['w']['cond']) . '</span></td></tr>'; echo '</table></div><p class="mut" style="margin-top:6px">保証が切れる前に点検して、直すものを保証のうちに直すご提案ができます。</p>'; } else echo '<p class="mut">ありません。</p>';
    echo '</div>' . $hd('fit', '調達期間・交付期間の終わりが近い', count($df), $csv('due_fit'));
    if ($df) { echo '<div class="scroll-x"><table><tr><th>終わり</th><th>お客様・設備</th><th>認定</th><th>蓄電池</th></tr>'; foreach ($df as $x) echo '<tr><td class="d">' . ksl_lv($x['lv'], (string)$x['s']['fit_end']) . '</td><td><a href="' . h(ksl_u('system', array('id' => $x['s']['id']))) . '">' . h(ksl_sname($x['s'])) . '</a></td><td>' . h(ksl_fit_kinds()[$x['s']['fit_kind']] ?? '') . '<br><span class="mut">' . h($x['s']['fit_id']) . '</span></td><td>' . ((float)$x['s']['batt_kwh'] > 0 ? h(ksl_fmt((float)$x['s']['batt_kwh'], 1)) . ' kWh' : 'なし') . '</td></tr>'; echo '</table></div>'; } else echo '<p class="mut">ありません。</p>';
    echo '</div>';
    ksl_foot();
}

/* ----- CSV ----- */
function ksl_csv_out(string $name)
{
    header('Content-Type: text/csv; charset=utf-8'); header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($name . '_' . date('Ymd') . '.csv'));
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); return $o;
}
function ksl_put($o, array $row): void { fputcsv($o, array_map('strval', $row), ',', '"', '\\'); }
function ksl_page_csv(): void
{
    $t = (string)($_GET['t'] ?? '');
    $map = array('customers' => 'お客様', 'systems' => '設備', 'gen' => '発電量', 'inspections' => '点検', 'due' => '期限の一覧', 'due_insp' => '点検の予定', 'due_drop' => '発電の落ち込み', 'due_task' => '手続き', 'due_warr' => '保証の期限', 'due_fit' => '調達期間の終わり');
    if (!isset($map[$t])) { ksl_404(); return; }
    $o = ksl_csv_out($map[$t]);
    if ($t === 'customers') {
        ksl_put($o, array('お客様ID', '名前', 'ふりがな', '電話', 'メール', '都道府県', '住所', '連絡の方法', '設備の数', 'メモ'));
        foreach (ksl_all('SELECT * FROM customers ORDER BY kana, name') as $c) ksl_put($o, array($c['id'], $c['name'], $c['kana'], $c['tel'], $c['email'], $c['pref'], $c['address'], $c['contact'], ksl_one('SELECT COUNT(*) n FROM systems WHERE customer_id = ?', array((int)$c['id']))['n'], $c['note']));
    } elseif ($t === 'systems') {
        $cols = array_values(array_filter(ksl_spec('system'), fn($f) => $f['k'] !== 'customer_id'));
        ksl_put($o, array_merge(array('設備ID', 'お客様'), array_map(fn($f) => $f['l'], $cols), array('区分（目安を含む）', '次の点検', 'まだの手続き')));
        foreach (ksl_systems() as $s) { $row = array($s['id'], ksl_cname((int)$s['customer_id'])); foreach ($cols as $f) { $val = (string)$s[$f['k']]; if (($f['t'] ?? '') === 'select') $val = $f['o'][$val] ?? $val; if (($f['t'] ?? '') === 'check') $val = (int)$val ? 'はい' : ''; $row[] = $val; } $row[] = ksl_kubun_label($s); $row[] = ksl_next_insp($s)['date']; $row[] = implode('／', array_map(fn($x) => $x['label'], ksl_tasks_todo($s))); ksl_put($o, $row); }
    } elseif ($t === 'gen') {
        ksl_put($o, array('設備ID', '設備', '年月', '発電量', '前年同月', '増減（％）', '入れ方'));
        foreach (ksl_systems() as $s) { $g = ksl_gen((int)$s['id']); foreach ($g as $ym => $v) { $y = ksl_yoy($g, $ym); ksl_put($o, array($s['id'], ksl_sname($s), $ym, round($v, 3), isset($g[ksl_ym_add($ym, -12)]) ? round($g[ksl_ym_add($ym, -12)], 3) : '', $y === null ? '' : ksl_fmt($y, 1), (string)(ksl_one('SELECT source FROM gen WHERE system_id = ? AND ym = ?', array((int)$s['id'], $ym))['source'] ?? ''))); } }
    } elseif ($t === 'inspections') {
        ksl_put($o, array('点検ID', '設備ID', '設備', '種類', '予定の日', '点検した日', '点検した人', '結果', '悪かった項目', '測った値', '所見', '処置・お勧め', '次の予定', '写真の数', '状態'));
        foreach (ksl_all('SELECT * FROM inspections ORDER BY COALESCE(NULLIF(done_on, \'\'), planned_on) DESC') as $i) { $s = ksl_get('systems', (int)$i['system_id']); $ck = json_decode((string)$i['checks'], true) ?: array(); $ng = array(); foreach ($ck as $k => $c) if ($c === 'ng') $ng[] = ksl_insp_items()[$k] ?? $k;
            ksl_put($o, array($i['id'], $i['system_id'], $s ? ksl_sname($s) : '', ksl_insp_kinds()[$i['kind']] ?? '', $i['planned_on'], $i['done_on'], $i['inspector'], ksl_insp_results()[$i['result']] ?? '', implode('／', $ng), $i['insul'], $i['findings'], $i['actions'], $i['next_on'], count(ksl_files('insp', (int)$i['id'])), $i['status'] === 'draft' ? 'AI の下書き' : '')); }
    } else {
        ksl_put($o, array('区分', '期限・月', '残りの日数・増減', 'お客様・設備', '中身'));
        $all = $t === 'due'; $dl = fn(string $d) => $d !== '' ? (string)ksl_days(ksl_today(), $d) : '';
        if ($all || $t === 'due_insp') foreach (ksl_due_insp() as $x) ksl_put($o, array('点検', $x['next']['date'], $dl($x['next']['date']), ksl_sname($x['s']), $x['next']['how']));
        if ($all || $t === 'due_drop') foreach (ksl_drops() as $x) ksl_put($o, array('発電の落ち込み', $x['ym'], ksl_fmt($x['pct'], 1) . '％', ksl_sname($x['s']), ksl_fmt($x['kwh'], 0) . 'kWh（前年同月 ' . ksl_fmt($x['prev'], 0) . 'kWh）'));
        if ($all || $t === 'due_task') foreach (ksl_due_tasks() as $x) ksl_put($o, array('手続き', '', '', ksl_sname($x['s']), ksl_kubun_label($x['s']) . '：' . implode('／', array_map(fn($y) => $y['label'], $x['todo'])) . ($x['mismatch'] ? '／入れた区分と出力が食い違い' : '')));
        if ($all || $t === 'due_warr') foreach (ksl_due_warranties() as $x) ksl_put($o, array('保証', $x['w']['until'], $dl((string)$x['w']['until']), ksl_cname((int)$x['w']['customer_id']) . '・' . $x['w']['sname'], (ksl_warranty_kinds()[$x['w']['kind']] ?? '') . '・' . $x['w']['maker']));
        if ($all || $t === 'due_fit') foreach (ksl_due_fit() as $x) ksl_put($o, array('調達期間', $x['s']['fit_end'], $dl((string)$x['s']['fit_end']), ksl_sname($x['s']), (ksl_fit_kinds()[$x['s']['fit_kind']] ?? '') . '・' . $x['s']['fit_id']));
    }
    fclose($o);
}

/* ================= AI（MCP）の窓口 ================= */
function ksl_api_mcp(): void
{
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    $out = function (int $c, array $a): void { http_response_code($c); echo json_encode($a, JSON_UNESCAPED_UNICODE); };
    $tok = (string)KSL_API_TOKEN;
    if ($tok === '' || KSL_DEMO) { $out(404, array('ok' => false, 'error' => 'AI の窓口は閉じています（KSL_API_TOKEN が空）')); return; }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { $out(405, array('ok' => false, 'error' => 'POST で呼んでください')); return; }
    $ff = ksl_dir() . '/mcp_fail.json'; $now = time(); $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $fails = is_file($ff) ? (json_decode((string)file_get_contents($ff), true) ?: array()) : array();
    $mine = array_values(array_filter($fails[$ip] ?? array(), fn($t) => $t > $now - 600));
    if (count($mine) >= 10) { $out(429, array('ok' => false, 'error' => '合言葉の間違いが続いたため、しばらく止めています')); return; }
    $sent = (string)($_SERVER['HTTP_X_KSOLAR_TOKEN'] ?? '');
    if ($sent === '' || !hash_equals($tok, $sent)) { $mine[] = $now; $fails[$ip] = $mine; @file_put_contents($ff, json_encode($fails), LOCK_EX); usleep(300000); $out(401, array('ok' => false, 'error' => '合言葉（トークン）が違います')); return; }
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in)) { $out(400, array('ok' => false, 'error' => '本文は JSON で送ってください')); return; }
    $res = ksl_mcp_cmd((string)($in['cmd'] ?? ''), is_array($in['args'] ?? null) ? $in['args'] : array());
    if (isset($res['_error'])) { $out($res['_code'], array('ok' => false, 'error' => $res['_error'])); return; }
    $out(200, array('ok' => true, 'result' => $res));
}
function ksl_mcp_system(array $s, bool $full = false): array
{
    $n = ksl_next_insp($s); [$kb, $guess] = ksl_kubun($s);
    $o = array('id' => (int)$s['id'], 'customer' => ksl_cname((int)$s['customer_id']), 'name' => $s['name'], 'address' => trim($s['pref'] . ' ' . $s['address']), 'kw' => ksl_kw($s), 'kubun' => $kb !== '' ? ksl_kubuns()[$kb]['name'] : null, 'kubun_is_guess' => $guess,
        'battery_kwh' => ksl_num((string)$s['batt_kwh']), 'start_on' => $s['start_on'] ?: null, 'certification' => ksl_fit_kinds()[$s['fit_kind']] ?? null, 'fit_end' => $s['fit_end'] ?: null, 'next_inspection' => $n['date'] ?: null, 'next_inspection_from' => $n['how'] ?: null,
        'tasks_todo' => array_map(fn($t) => $t['label'] . '（' . $t['basis'] . '）', ksl_tasks_todo($s)));
    if ($full) $o += array('panel' => trim($s['panel_maker'] . ' ' . $s['panel_model']), 'panel_kw' => ksl_num((string)$s['panel_kw']), 'pcs' => trim($s['pcs_maker'] . ' ' . $s['pcs_model']), 'pcs_kw' => ksl_num((string)$s['pcs_kw']), 'battery' => trim($s['batt_maker'] . ' ' . $s['batt_model']), 'installed_on' => $s['installed_on'] ?: null,
        'inspect_months' => (int)$s['inspect_months'] ?: null, 'tasks' => ksl_tasks($s), 'warranties' => array_map(fn($w) => array('kind' => ksl_warranty_kinds()[$w['kind']] ?? '', 'maker' => $w['maker'], 'until' => $w['until'], 'cond' => $w['cond']), ksl_all('SELECT * FROM warranties WHERE system_id = ? ORDER BY until', array((int)$s['id']))), 'note' => $s['note']);
    return $o;
}
function ksl_mcp_insp(array $i): array
{
    $ck = json_decode((string)$i['checks'], true) ?: array(); $ng = array(); foreach ($ck as $k => $c) if ($c === 'ng') $ng[] = ksl_insp_items()[$k] ?? $k;
    return array('id' => (int)$i['id'], 'system_id' => (int)$i['system_id'], 'kind' => ksl_insp_kinds()[$i['kind']] ?? '', 'planned_on' => $i['planned_on'] ?: null, 'done_on' => $i['done_on'] ?: null, 'inspector' => $i['inspector'], 'result' => ksl_insp_results()[$i['result']] ?? null,
        'bad_items' => $ng, 'measured' => $i['insul'], 'findings' => $i['findings'], 'actions' => $i['actions'], 'next_on' => $i['next_on'] ?: null, 'photos' => count(ksl_files('insp', (int)$i['id'])), 'is_ai_draft' => $i['status'] === 'draft');
}
/** MCP の命令（試験から直接呼べるように分けてある）。読むだけ＋点検の記録の下書き（人が画面で確かめるまで記録にならない）。 */
function ksl_mcp_cmd(string $cmd, array $a): array
{
    $note = '区分・手続き・標識の表示は、入れた記録と、条文・産業保安監督部の公表ページで確かめた境の出力から出した目安。最終判断は設置者と電気工事会社。発電の落ち込みは前年同月との比べで、天気でも動く。';
    if ($cmd === 'summary') {
        $di = ksl_due_insp();
        return array('today' => ksl_today(), 'org' => KSL_ORG_NAME, 'customers' => (int)ksl_one('SELECT COUNT(*) n FROM customers')['n'], 'systems' => (int)ksl_one('SELECT COUNT(*) n FROM systems')['n'],
            'inspections_overdue' => count(array_filter($di, fn($x) => $x['lv'] === 'over')), 'inspections_soon' => count(array_filter($di, fn($x) => $x['lv'] === 'near')), 'generation_drops' => count(ksl_drops()), 'systems_with_tasks' => count(ksl_due_tasks()),
            'warranties_due' => count(ksl_due_warranties()), 'fit_ending_soon' => count(ksl_due_fit()), 'ai_drafts_waiting' => count(ksl_drafts()), 'settings' => array('inspection_soon_days' => ksl_soon('insp'), 'drop_percent' => ksl_soon('drop'), 'warranty_soon_days' => ksl_soon('warr'), 'fit_soon_days' => ksl_soon('fit')), 'note' => $note);
    }
    if ($cmd === 'due') return array('today' => ksl_today(),
        'inspections' => array_map(fn($x) => array('system_id' => (int)$x['s']['id'], 'system' => ksl_sname($x['s']), 'date' => $x['next']['date'], 'from' => $x['next']['how'], 'state' => $x['lv']), ksl_due_insp()),
        'generation_drops' => array_map(fn($x) => array('system_id' => (int)$x['s']['id'], 'system' => ksl_sname($x['s']), 'month' => $x['ym'], 'kwh' => $x['kwh'], 'last_year_kwh' => $x['prev'], 'change_percent' => $x['pct']), ksl_drops()),
        'tasks' => array_map(fn($x) => array('system_id' => (int)$x['s']['id'], 'system' => ksl_sname($x['s']), 'kubun' => ksl_kubun_label($x['s']), 'todo' => array_map(fn($t) => $t['label'] . '（' . $t['basis'] . '）', $x['todo']), 'kubun_mismatch' => $x['mismatch']), ksl_due_tasks()),
        'warranties' => array_map(fn($x) => array('system_id' => (int)$x['w']['system_id'], 'system' => ksl_cname((int)$x['w']['customer_id']) . '・' . $x['w']['sname'], 'kind' => ksl_warranty_kinds()[$x['w']['kind']] ?? '', 'until' => $x['w']['until'], 'state' => $x['lv']), ksl_due_warranties()),
        'fit_ending' => array_map(fn($x) => array('system_id' => (int)$x['s']['id'], 'system' => ksl_sname($x['s']), 'fit_end' => $x['s']['fit_end'], 'battery_kwh' => ksl_num((string)$x['s']['batt_kwh'])), ksl_due_fit()), 'note' => $note);
    if ($cmd === 'customers') return array('customers' => array_map(fn($c) => array('id' => (int)$c['id'], 'name' => $c['name'], 'address' => trim($c['pref'] . ' ' . $c['address']), 'tel' => $c['tel'], 'systems' => array_map(fn($s) => array('id' => (int)$s['id'], 'name' => $s['name'], 'kw' => ksl_kw($s)), ksl_all('SELECT * FROM systems WHERE customer_id = ?', array((int)$c['id'])))), ksl_all('SELECT * FROM customers ORDER BY kana, name')), 'note' => $note);
    if ($cmd === 'systems') {
        if (!empty($a['system_id'])) { $s = ksl_get('systems', (int)$a['system_id']); if (!$s) return array('_error' => '設備が見つかりません: ' . (int)$a['system_id'], '_code' => 404); return array('system' => ksl_mcp_system($s, true), 'note' => $note); }
        return array('systems' => array_map(fn($s) => ksl_mcp_system($s), ksl_systems()), 'note' => $note);
    }
    if ($cmd === 'generation') {
        $s = ksl_get('systems', (int)($a['system_id'] ?? 0)); if (!$s) return array('_error' => 'system_id を指定してください', '_code' => 400);
        $g = ksl_gen((int)$s['id']); $mo = max(1, min(120, (int)($a['months'] ?? 24))); $g = array_slice($g, -$mo, null, true);
        $all = ksl_gen((int)$s['id']);
        return array('system' => ksl_sname($s), 'months' => array_map(fn($ym, $v) => array('month' => $ym, 'kwh' => $v, 'last_year_kwh' => $all[ksl_ym_add($ym, -12)] ?? null, 'change_percent' => ksl_yoy($all, $ym)), array_keys($g), array_values($g)), 'note' => $note);
    }
    if ($cmd === 'inspections') {
        $sql = 'SELECT * FROM inspections WHERE 1=1'; $p = array();
        if (!empty($a['system_id'])) { $sql .= ' AND system_id = ?'; $p[] = (int)$a['system_id']; }
        $st = (string)($a['state'] ?? 'all'); if ($st === 'planned') $sql .= " AND status = '' AND done_on = ''"; elseif ($st === 'done') $sql .= " AND status = '' AND done_on <> ''"; elseif ($st === 'draft') $sql .= " AND status = 'draft'";
        return array('inspections' => array_map('ksl_mcp_insp', ksl_all($sql . " ORDER BY COALESCE(NULLIF(done_on, ''), planned_on) DESC LIMIT 300", $p)), 'note' => $note);
    }
    if ($cmd === 'draft_inspection') {
        $s = ksl_get('systems', (int)($a['system_id'] ?? 0)); if (!$s) return array('_error' => 'system_id の設備が見つかりません', '_code' => 400);
        $v = array('system_id' => (int)$s['id'], 'status' => 'draft', 'draft_by' => mb_substr(trim((string)($a['by'] ?? 'AI の窓口')), 0, 60), 'kind' => isset(ksl_insp_kinds()[(string)($a['kind'] ?? '')]) ? (string)$a['kind'] : 'teiki',
            'planned_on' => ksl_date((string)($a['planned_on'] ?? '')), 'done_on' => ksl_date((string)($a['done_on'] ?? '')), 'inspector' => mb_substr((string)($a['inspector'] ?? ''), 0, 100), 'result' => isset(ksl_insp_results()[(string)($a['result'] ?? '')]) ? (string)$a['result'] : '',
            'findings' => mb_substr((string)($a['findings'] ?? ''), 0, 4000), 'actions' => mb_substr((string)($a['actions'] ?? ''), 0, 4000), 'customer_note' => mb_substr((string)($a['customer_note'] ?? ''), 0, 4000), 'insul' => mb_substr((string)($a['measured'] ?? ''), 0, 4000), 'next_on' => ksl_date((string)($a['next_on'] ?? '')));
        if ($v['planned_on'] === '' && $v['done_on'] === '') return array('_error' => 'planned_on か done_on（2026-04-01 の形）を入れてください', '_code' => 400);
        if ($v['done_on'] !== '' && $v['done_on'] > ksl_today()) return array('_error' => 'done_on が今日より後です。予定なら planned_on に入れてください', '_code' => 400);
        $id = ksl_insert('inspections', $v);
        return array('draft_id' => $id, 'system' => ksl_sname($s), 'review' => '台帳の「点検」の「AI の下書き」で、人が中身を確かめて「確かめて記録にする」を押すまで、点検の記録・報告書・期限の計算には入りません。', 'path' => '?p=insp_edit&id=' . $id);
    }
    if ($cmd === 'rules') return array('kubun_kw' => array('ippan_under' => KSL_KW_IPPAN, 'shokibo_under' => KSL_KW_SHOKIBO, 'basis' => '電気事業法 第38条・施行規則 第48条'), 'shokibo_since' => KSL_SHOKIBO_START,
        'self_check' => array('range_kw' => array(KSL_KW_IPPAN, KSL_KW_JIKO_MAX), 'keep_years' => KSL_JIKO_KEEP_YEARS, 'basis' => '法 第51条の2・規則 第74条・第78条・別表第六'), 'basic_info_notice' => array('basis' => '法 第46条・規則 第57条（様式第46の2。点検の頻度も届出の事項）'),
        'fit_sign' => array('exempt_under_kw' => KSL_SIGN_KW, 'roof_exempt' => true, 'basis' => '再エネ特措法施行規則 第5条第1項第5号'), 'fit_maintenance' => '再エネ特措法施行規則 第5条第1項第3号（保守点検・維持管理の体制、柵又は塀）',
        'ippan_survey' => array('years' => KSL_IPPAN_CHOSA_YEARS, 'basis' => '法 第57条・規則 第96条（電線路維持運用者が調査）'), 'laws' => array_values(array_map(fn($l) => $l['name'] . '（' . $l['ver'] . '）', ksl_laws())), 'sources' => ksl_sources(),
        'not_held' => '調達期間の年数・点検の頻度の目安・出力の数え方の細目は持っていない。', 'note' => $note);
    return array('_error' => '知らない cmd です: ' . $cmd, '_code' => 400);
}

/* ================= デモの見本 ================= */
function ksl_demo_seed(PDO $db): void
{
    $f = KSL_HOME . '/demo_seed/seed.php';
    if (is_file($f)) { require $f; ksl_demo_seed_run($db); }
}
