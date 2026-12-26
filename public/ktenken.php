<?php
/**
 * Kurage 点検（ktenken）
 *
 * 設備に貼った QRコードをスマホで撮ると、その設備の点検表が開く。項目に答えて写真を撮れば、点検の記録が残る。
 *   点検する人: QR を撮る（標準のカメラでも、この画面の「QRを撮る」でも）→ 良・不良を選ぶ → 保存 → 続けて次へ
 *   管理する人: ?p=manage で設備の登録・QRラベルの印刷。?p=records で記録の一覧・印刷・CSV
 *
 * 置くもの: ktenken.php / ktenken_config.php（任意）/ lib/（QR の読み取りと作成）/ ktenken-mascot.png
 * データ : ktenken_data/（SQLite と写真。.htaccess で外から読めないようにする）
 * 必要  : PHP 8.1 以上・GD・PDO SQLite
 *
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Tokyo');
if (is_file(__DIR__ . '/ktenken_config.php')) require __DIR__ . '/ktenken_config.php';
function kt_def(string $k, $v): void { if (!defined($k)) define($k, $v); }
kt_def('KT_ORG_NAME', 'サンプル株式会社');          // 画面の上に出す会社・施設の名前
kt_def('KT_ADMIN_PASS', '');                        // 管理画面の合言葉（空のままでは管理画面に入れない）
kt_def('KT_INSPECT_PIN', '');                       // 点検する人の暗証（空なら暗証なしで記録できる）
kt_def('KT_DATA_DIR', __DIR__ . '/ktenken_data');
kt_def('KT_DEMO', false);                           // デモ（訪問者ごとに別のデータを作り、2日で消す）
kt_def('KT_SOON_DAYS', 14);                         // 期限の何日前から「まもなく」にするか
kt_def('KT_API_TOKEN', '');                         // AI（MCP）の窓口の合言葉（空なら窓口は閉じている）
kt_def('KT_BRAND_COLOR', '#0a9a8f');

/** 設備の種類ごとの点検表（標準の6種類）。'記号' => [名前, 点検の間隔（日）, [項目…]]。
 * ktenken_config.php の KT_KINDS に書いたものが足される（同じ記号なら差し替え）。 */
const KT_KINDS_STD = array(
    'shokaki' => array('消火器', 180, array(
        '設置場所：通路や避難の邪魔にならず、すぐ持ち出せる', '標識：「消火器」の標識が見える', '本体：変形・腐食・さびがない', '安全栓：付いていて、封が切れていない',
        'レバー：変形・損傷がない', 'キャップ：ゆるみがない', 'ホース・ノズル：ひび割れ・詰まりがない', '圧力計：針が緑の範囲にある', '期限：使用期限・製造年が範囲内')),
    'aed' => array('AED', 30, array(
        '設置場所：すぐ取り出せて、表示が見える', '状態表示：使用可能の表示になっている', '電極パッド：使用期限内', 'バッテリー：使用期限内・残量あり', '付属品：はさみ・タオルなどがそろっている')),
    'yudoto' => array('誘導灯・非常灯', 180, array(
        '点灯：ランプが点いている', '表示面：汚れ・破損がない', '見え方：物でふさがれていない', '非常点灯：点検スイッチで点灯する')),
    'forklift' => array('フォークリフト（始業前）', 1, array(
        'ブレーキ：効きに異常がない', 'ハンドル：遊び・がたつきがない', 'タイヤ：亀裂・摩耗がない', 'フォーク・チェーン：曲がり・伸びがない', '警報・灯火：鳴る・点く', '油漏れ：床に跡がない')),
    'car' => array('社用車（日常点検）', 1, array(
        'タイヤ：空気圧・亀裂・溝', 'ランプ：ヘッドライト・ブレーキ・ウインカー', 'ブレーキ：踏みしろ・液の量', 'エンジンオイル：量', 'ウォッシャー液：量', '異常：異音・異臭がない')),
    'other' => array('そのほかの設備', 30, array('外観：破損・汚れがない', '動作：ふだんどおり動く', '周り：物が置かれていない')),
);
kt_def('KT_KINDS', array());

/* ================= 共通 ================= */
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function kt_self(): string { return strtok((string)($_SERVER['REQUEST_URI'] ?? '/ktenken.php'), '?'); }
function kt_base(): string { return ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . kt_self(); }
function kt_u(string $p = '', array $q = array()): string { $q = ($p !== '' ? array('p' => $p) : array()) + $q; return kt_self() . ($q ? '?' . http_build_query($q) : ''); }
function kt_cookie_path(): string { return rtrim(str_replace('\\', '/', dirname(kt_self())), '/') . '/'; }   // 一番上に置いても「//」にしない
function kt_https(): bool { return isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'; }
function kt_today(): string { return date('Y-m-d'); }
function kt_kinds(): array { return array_merge(KT_KINDS_STD, is_array(KT_KINDS) ? KT_KINDS : array()); }
function kt_kind(string $k): array { $a = kt_kinds(); return $a[$k] ?? $a['other']; }

/** デモのときの、訪問者ごとの置き場の記号。QR の URL に d=… が付いていれば、同じ置き場に入る（パソコンとスマホで同じデータを見るため）。 */
function kt_sandbox(): string
{
    static $id = null;
    if ($id !== null) return $id;
    $id = '';
    if (!KT_DEMO) return $id;
    $g = (string)($_GET['d'] ?? ''); $c = (string)($_COOKIE['kt_d'] ?? '');
    if (preg_match('/^[a-f0-9]{16}$/', $g) && is_dir(KT_DATA_DIR . '/demo/' . $g)) $id = $g;
    elseif (preg_match('/^[a-f0-9]{16}$/', $c) && is_dir(KT_DATA_DIR . '/demo/' . $c)) $id = $c;
    elseif (preg_match('/bot|crawl|spider|slurp|preview|fetch|curl|python|http|monitor/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'bot'))) return $id = '0000000000000000';   // 巡回ロボットは共通の置き場（訪問ごとに増やさない）
    else $id = bin2hex(random_bytes(8));
    if ($id !== $c) setcookie('kt_d', $id, array('expires' => time() + 86400 * 2, 'path' => kt_cookie_path(), 'secure' => kt_https(), 'httponly' => true, 'samesite' => 'Lax'));
    return $id;
}
function kt_dir(): string
{
    $d = KT_DATA_DIR . (KT_DEMO ? '/demo/' . kt_sandbox() : '');
    if (!is_dir($d)) {
        mkdir($d, 0700, true);
        if (KT_DEMO) kt_demo_sweep();
    }
    // 置き場を人が先に作っていても、外から読めない設定を必ず置く（写真も守る）
    if (!is_file(KT_DATA_DIR . '/.htaccess')) @file_put_contents(KT_DATA_DIR . '/.htaccess', "Require all denied\n");
    return $d;
}
/** デモの置き場のうち、2日たったものを消す。 */
function kt_demo_sweep(): void
{
    foreach (glob(KT_DATA_DIR . '/demo/*', GLOB_ONLYDIR) ?: array() as $d) {
        if (filemtime($d) > time() - 86400 * 2) continue;
        foreach (glob($d . '/{*,photos/*}', GLOB_BRACE) ?: array() as $f) if (is_file($f)) @unlink($f);
        @rmdir($d . '/photos'); @rmdir($d);
    }
}
function kt_db(): PDO
{
    static $db = null;
    if ($db) return $db;
    $path = kt_dir() . '/ktenken.sqlite'; $new = !is_file($path);
    $db = new PDO('sqlite:' . $path, null, null, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC));
    $db->exec('PRAGMA journal_mode=' . (KT_DEMO ? 'DELETE' : 'WAL') . '; PRAGMA busy_timeout=5000;');   // デモは置き場ごとのファイルを1つにする
    $db->exec('CREATE TABLE IF NOT EXISTS equipment (id INTEGER PRIMARY KEY AUTOINCREMENT, token TEXT UNIQUE NOT NULL, name TEXT NOT NULL, kind TEXT NOT NULL, place TEXT, cycle_days INTEGER NOT NULL, note TEXT, last_at TEXT, last_result TEXT, next_due TEXT, active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS records (id INTEGER PRIMARY KEY AUTOINCREMENT, equipment_id INTEGER NOT NULL, at TEXT NOT NULL, inspector TEXT, result TEXT NOT NULL, items TEXT NOT NULL, memo TEXT, photo TEXT)');
    $db->exec('CREATE INDEX IF NOT EXISTS records_eq ON records(equipment_id, at)');
    if ($new && KT_DEMO) kt_demo_seed($db);
    if (KT_DEMO) @touch(kt_dir());
    return $db;
}
function kt_token(): string { return substr(strtr(base64_encode(random_bytes(9)), '+/', 'ab'), 0, 10); }

/** 設備の状態。[記号, 表示, 並び順] */
function kt_status(array $e): array
{
    if ($e['last_result'] === 'ng') return array('ng', '不良あり', 0);
    if (!$e['last_at']) return array('none', '未点検', 1);
    if ($e['next_due'] < kt_today()) return array('over', '期限切れ', 1);
    if ($e['next_due'] === kt_today()) return array('soon', '今日が期限', 2);
    if ($e['next_due'] <= date('Y-m-d', strtotime('+' . (int)min(KT_SOON_DAYS, max(0, $e['cycle_days'] - 1)) . ' days'))) return array('soon', 'まもなく期限', 2);
    return array('ok', '良好', 3);
}
function kt_days_label(int $d): string { return $d === 1 ? '毎日' : ($d % 365 === 0 ? ($d / 365) . '年ごと' : ($d % 30 === 0 ? ($d / 30) . 'か月ごと' : $d . '日ごと')); }

/* ================= QR の読み取り（サーバー側） ================= */
function kt_qr_read(string $file): ?string
{
    spl_autoload_register(function (string $c): void {
        if (strncmp($c, 'Zxing\\', 6) !== 0) return;
        $f = __DIR__ . '/lib/zxing/' . str_replace('\\', '/', substr($c, 6)) . '.php';
        if (is_file($f)) require $f;
    });
    require_once __DIR__ . '/lib/zxing/Common/customFunctions.php';
    $im = @imagecreatefromstring((string)file_get_contents($file));
    if (!$im) return null;
    foreach (array(800, 1200, 500) as $long) {
        $w = imagesx($im); $ht = imagesy($im); $k = $long / max($w, $ht);
        $s = $k >= 1 ? $im : imagescale($im, max(1, (int)round($w * $k)), max(1, (int)round($ht * $k)), IMG_BICUBIC);
        foreach (array(false, true) as $contrast) {
            $t = $s;
            if ($contrast) { $t = imagecreatetruecolor(imagesx($s), imagesy($s)); imagecopy($t, $s, 0, 0, 0, 0, imagesx($s), imagesy($s)); imagefilter($t, IMG_FILTER_GRAYSCALE); imagefilter($t, IMG_FILTER_CONTRAST, -40); }
            try { $r = (new Zxing\QrReader($t, Zxing\QrReader::SOURCE_TYPE_RESOURCE, false))->text(); if (is_string($r) && $r !== '') return $r; } catch (Throwable $e) {}
        }
    }
    return null;
}
/** QR の中身（URL か記号）から、設備の記号を取り出す。 */
function kt_token_from(string $text): string
{
    $q = array(); parse_str((string)parse_url($text, PHP_URL_QUERY), $q);
    $t = isset($q['e']) && is_string($q['e']) ? $q['e'] : trim($text);
    return preg_match('/^[A-Za-z0-9]{6,16}$/', $t) ? $t : '';
}
/** 写真を長辺1000pxの JPEG にして保存する。保存した名前を返す。 */
function kt_save_photo(array $f): ?string
{
    if (($f['error'] ?? 4) !== UPLOAD_ERR_OK || $f['size'] > 12 * 1024 * 1024 || !function_exists('imagecreatefromstring')) return null;
    $im = @imagecreatefromstring((string)file_get_contents($f['tmp_name']));
    if (!$im) return null;
    if (function_exists('exif_read_data')) { $ex = @exif_read_data($f['tmp_name']); $deg = array(3 => 180, 6 => -90, 8 => 90)[(int)($ex['Orientation'] ?? 1)] ?? 0; if ($deg) $im = imagerotate($im, $deg, 0) ?: $im; }
    $w = imagesx($im); $ht = imagesy($im); $k = 1000 / max($w, $ht);
    if ($k < 1) $im = imagescale($im, (int)round($w * $k), (int)round($ht * $k), IMG_BICUBIC);
    $dir = kt_dir() . '/photos'; if (!is_dir($dir)) mkdir($dir, 0700, true);
    $name = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.jpg';
    return imagejpeg($im, $dir . '/' . $name, 80) ? $name : null;
}

/* ================= デモの見本データ ================= */
function kt_demo_seed(PDO $db): void
{
    $rows = array( // 記号, 名前, 種類, 場所, 最後の点検（何日前・null は未点検）, 結果
        array('D1shokaki1', '消火器 1階 事務所入口', 'shokaki', '本社 1階', 30, 'ok'),
        array('D2shokaki2', '消火器 1階 倉庫東', 'shokaki', '本社 1階', 172, 'ok'),
        array('D3shokaki3', '消火器 2階 給湯室前', 'shokaki', '本社 2階', 200, 'ok'),
        array('D4shokaki4', '消火器 2階 会議室', 'shokaki', '本社 2階', 12, 'ng'),
        array('D5shokaki5', '消火器 工場 第1ライン', 'shokaki', '工場', null, null),
        array('D6aed0001', 'AED 1階 受付', 'aed', '本社 1階', 20, 'ok'),
        array('D7yudoto01', '誘導灯 2階 階段', 'yudoto', '本社 2階', 95, 'ok'),
        array('D8forklft1', 'フォークリフト 1号車', 'forklift', '工場', 1, 'ok'),
        array('D9forklft2', 'フォークリフト 2号車', 'forklift', '工場', 0, 'ok'),
        array('D10car0001', '社用車 ハイエース 名古屋 400 あ 12-34', 'car', '駐車場', 3, 'ok'),
        array('D11kuchou1', '空調機 屋上 室外機A', 'other', '本社 屋上', 25, 'ok'),
    );
    $ie = $db->prepare('INSERT INTO equipment (token,name,kind,place,cycle_days,last_at,last_result,next_due,created_at) VALUES (?,?,?,?,?,?,?,?,?)');
    $ir = $db->prepare('INSERT INTO records (equipment_id,at,inspector,result,items,memo) VALUES (?,?,?,?,?,?)');
    foreach ($rows as $r) {
        list($tok, $name, $kind, $place, $ago, $res) = $r; $k = kt_kind($kind);
        $last = $ago === null ? null : date('Y-m-d H:i:s', min(time(), strtotime("-$ago days 09:" . str_pad((string)(10 + strlen($name) % 40), 2, '0', STR_PAD_LEFT))));
        $due = $last ? date('Y-m-d', strtotime(substr($last, 0, 10) . ' +' . $k[1] . ' days')) : null;
        $ie->execute(array($tok, $name, $kind, $place, $k[1], $last, $res, $due, date('Y-m-d H:i:s', strtotime('-400 days'))));
        if (!$last) continue;
        $items = array_fill(0, count($k[2]), 'ok'); $memo = '';
        if ($res === 'ng') { $items[3] = 'ng'; $memo = '安全栓の封が切れている。交換を手配する。'; }
        $ir->execute(array($db->lastInsertId(), $last, $res === 'ng' ? '鈴木' : '田中', $res, json_encode($items), $memo));
    }
}

/* ================= 画面の共通部品 ================= */
function kt_head(string $title): void
{
    header('Content-Type: text/html; charset=utf-8'); header('X-Robots-Tag: noindex'); header('Cache-Control: no-store');
    $c = h(KT_BRAND_COLOR);
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
       . '<meta name="robots" content="noindex"><meta name="color-scheme" content="light only"><meta name="theme-color" content="' . $c . '"><title>' . h($title) . '</title><style>'
       . ':root{--b:' . $c . ';--bd:#076f67;--ink:#12202f;--mut:#5d6b7a;--line:#dbe5e9;--paper:#f4f8f8;--ng:#c62828;--warn:#b26a00;--ok:#0a8f5b}'
       . '*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}'
       . 'body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",Meiryo,sans-serif;line-height:1.7;-webkit-text-size-adjust:100%}'
       . 'img{max-width:100%}.wrap{max-width:860px;margin:0 auto;padding:14px}'
       . 'header.top{background:#fff;border-bottom:3px solid var(--b)}header.top .wrap{display:flex;align-items:center;gap:10px;padding:9px 14px;flex-wrap:wrap}'
       . 'a.brand{display:flex;align-items:center;gap:8px;color:var(--ink);text-decoration:none;font-weight:900;font-size:17px;min-width:0}a.brand img{width:32px;height:36px;object-fit:contain;flex:0 0 auto}a.brand small{display:block;font-size:11px;font-weight:400;color:var(--mut);line-height:1.2}'
       . 'nav.tabs{display:flex;gap:6px;flex-wrap:wrap;margin-left:auto}nav.tabs a{font-size:13px;padding:5px 11px;border:1px solid var(--line);border-radius:99px;text-decoration:none;color:var(--mut);background:#fff;white-space:nowrap}nav.tabs a.on{border-color:var(--b);color:var(--bd);font-weight:800}'
       . '.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:16px;margin:12px 0;min-width:0}'
       . 'h1{font-size:20px;margin:2px 0 8px;line-height:1.4}h2{font-size:16.5px;margin:0 0 8px}p{margin:0 0 8px}.mut{color:var(--mut);font-size:13.5px}'
       . '.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;background:var(--b);color:#fff;border:0;border-radius:14px;padding:13px 20px;font-size:16px;font-weight:800;cursor:pointer;text-decoration:none;font-family:inherit;-webkit-appearance:none}'
       . '.btn.big{width:100%;font-size:19px;padding:18px 12px}.btn.ghost{background:#fff;color:var(--bd);border:2px solid var(--b)}.btn.gray{background:#fff;color:var(--mut);border:2px solid #b9c7d2}.btn.sm{font-size:13.5px;padding:7px 13px;border-radius:10px}.btn[disabled]{opacity:.5}'
       . '.nums{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px}.nums a{display:block;border:1px solid var(--line);border-radius:12px;padding:9px 4px;text-align:center;font-size:12px;color:var(--mut);text-decoration:none;background:#fff;min-width:0}.nums b{display:block;font-size:24px;line-height:1.3;color:var(--ink)}'
       . '.nums a.ng b{color:var(--ng)}.nums a.over b{color:var(--ng)}.nums a.soon b{color:var(--warn)}.nums a.ok b{color:var(--ok)}.nums a.on{border-color:var(--b);box-shadow:0 0 0 2px var(--b) inset}'
       . '.tag{display:inline-block;border-radius:99px;padding:1px 10px;font-size:12px;font-weight:800;color:#fff;white-space:nowrap}.tag.ng,.tag.over{background:var(--ng)}.tag.soon{background:var(--warn)}.tag.ok{background:var(--ok)}.tag.none{background:#7b8a95}'
       . '.eq{display:flex;gap:10px;align-items:center;padding:11px 2px;border-bottom:1px solid var(--line);text-decoration:none;color:var(--ink)}.eq:last-child{border-bottom:0}.eq>div{flex:1;min-width:0}.eq b{display:block;font-size:15px;word-break:break-word}.eq span.s{font-size:12.5px;color:var(--mut)}'
       . '.place{font-size:13px;font-weight:800;color:var(--bd);margin:14px 0 2px}'
       . '.item{border-bottom:1px solid var(--line);padding:11px 0}.item:last-of-type{border-bottom:0}.item p{margin:0 0 7px;font-size:15px;font-weight:700}'
       . '.ch{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:7px}.ch input{position:absolute;opacity:0;pointer-events:none}.ch label{display:block;text-align:center;border:2px solid var(--line);border-radius:12px;padding:10px 2px;font-size:15px;font-weight:800;cursor:pointer;background:#fff;color:var(--mut)}'
       . '.ch input:checked+label.g{border-color:var(--ok);background:var(--ok);color:#fff}.ch input:checked+label.n{border-color:var(--ng);background:var(--ng);color:#fff}.ch input:checked+label.x{border-color:#7b8a95;background:#7b8a95;color:#fff}'
       . 'input[type=text],input[type=password],input[type=number],select,textarea{width:100%;font-size:16px;font-family:inherit;border:2px solid var(--line);border-radius:11px;padding:10px 12px;background:#fff;color:var(--ink)}textarea{min-height:74px}'
       . 'label.f{display:block;font-size:13.5px;font-weight:800;margin:10px 0 4px}'
       . '.res{text-align:center;border-radius:18px;padding:22px 12px;color:#fff;margin:12px 0}.res b{display:block;font-size:34px;line-height:1.3}.res.ok{background:var(--ok)}.res.ng{background:var(--ng)}'
       . '.cam{position:relative;border-radius:16px;overflow:hidden;background:#0d1a24;aspect-ratio:3/4;margin:0 0 12px}.cam video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}'
       . '.cam .guide{position:absolute;left:14%;right:14%;top:50%;aspect-ratio:1/1;transform:translateY(-50%);border:3px solid rgba(255,255,255,.9);border-radius:14px;box-shadow:0 0 0 2000px rgba(0,0,0,.28)}.cam .hint{position:absolute;left:0;right:0;bottom:10px;text-align:center;color:#fff;font-size:14px;font-weight:700;text-shadow:0 1px 3px #000}'
       . '.row{display:grid;gap:10px;margin-top:12px}.two{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:10px}.two>*{min-width:0}'
       . '.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%}table{border-collapse:collapse;width:100%;font-size:13.5px}th,td{border-bottom:1px solid var(--line);padding:8px 9px;text-align:left;vertical-align:top;word-break:break-word}th{background:#f1f6f6;white-space:nowrap}.scroll-x table td{min-width:70px}'
       . '.demo{background:#fff8e6;border:1px solid #e3b440;color:#6b4d00;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.err{background:#fdeaea;border:1px solid #eab6b6;color:#8a2f2f;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}.ok-msg{background:#e7f6ee;border:1px solid #9ed3b6;color:#0a5c3b;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}'
       . '.qrs{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px}.qrs>div{background:#fff;border:1.5px solid #333;border-radius:10px;padding:12px;text-align:center;min-width:0}.qrs svg{width:150px;height:150px}.qrs b{display:block;font-size:14px;line-height:1.4;word-break:break-word}.qrs small{display:block;font-size:11px;color:var(--mut)}'
       . '.photo{display:block;max-width:240px;border-radius:10px;border:1px solid var(--line);margin-top:6px}[hidden]{display:none!important}'
       . 'footer{text-align:center;font-size:12px;color:var(--mut);padding:14px 0 calc(26px + env(safe-area-inset-bottom))}footer a{color:var(--mut)}'
       . '@media(max-width:520px){nav.tabs{margin-left:0;width:100%}.nums b{font-size:21px}}'
       . '@media screen and (max-width:600px){table.stack,table.stack tbody,table.stack tr,table.stack td{display:block;width:100%}table.stack tr:first-child{display:none}table.stack tr{border-bottom:1px solid var(--line);padding:9px 0}table.stack td{border:0;padding:1px 0;min-width:0!important;white-space:normal!important}table.stack td:empty{display:none}table.stack td[data-l]:before{content:attr(data-l)"：";color:var(--mut);font-size:12px}table.stack td.main{font-weight:800;font-size:15px}}'
       . '@media print{header.top,.noprint,footer,.demo{display:none!important}body{background:#fff}.card{border:0;padding:0}.qrs>div{break-inside:avoid}}'
       . '</style></head><body>';
}
function kt_top(string $on = ''): void
{
    $tabs = array('' => '点検する', 'records' => '記録', 'manage' => '設備・QR');
    echo '<header class="top"><div class="wrap"><a class="brand" href="' . h(kt_u()) . '"><img src="ktenken-mascot.png" width="32" height="36" alt="Kurage"><span>Kurage 点検<small>' . h(KT_ORG_NAME) . '</small></span></a><nav class="tabs">';
    foreach ($tabs as $p => $t) echo '<a class="' . ($p === $on ? 'on' : '') . '" href="' . h(kt_u($p)) . '">' . h($t) . '</a>';
    echo '</nav></div></header><div class="wrap">';
    if (KT_DEMO) echo '<div class="demo">これはデモです。見本のデータはあなた専用で、ほかの人には見えません。2日たつと消えます。</div>';
}
function kt_foot(): void
{
    echo '</div><footer>Kurage 点検';
    if (KT_DEMO) echo '<p style="margin:6px 0">これはデモです。<a href="./#ref=ktenken-demo-foot">製品の説明を見る</a></p><script src="https://kurage.exbridge.jp/partner-bar.js" defer></script>';
    echo '</footer></body></html>';
}
function kt_csrf(): string { if (empty($_SESSION['kt_csrf'])) $_SESSION['kt_csrf'] = bin2hex(random_bytes(16)); return '<input type="hidden" name="csrf" value="' . h($_SESSION['kt_csrf']) . '">'; }
function kt_csrf_ok(): bool { return isset($_SESSION['kt_csrf'], $_POST['csrf']) && hash_equals((string)$_SESSION['kt_csrf'], (string)$_POST['csrf']); }
/* 入った印は、置いた場所と合言葉・暗証に結び付ける（同じドメインに2つ置いても、片方の印でもう片方に入れない。変えると前の印は使えない） */
function kt_sess_key(string $what, string $secret): string { return hash('sha256', $what . "\0" . __DIR__ . "\0" . $secret); }
function kt_is_admin(): bool { return KT_DEMO || (KT_ADMIN_PASS !== '' && hash_equals(kt_sess_key('admin', (string)KT_ADMIN_PASS), (string)($_SESSION['kt_admin'] ?? ''))); }
function kt_can_inspect(): bool { return KT_INSPECT_PIN === '' || hash_equals(kt_sess_key('pin', (string)KT_INSPECT_PIN), (string)($_SESSION['kt_pin'] ?? '')) || kt_is_admin() && !KT_DEMO; }
function kt_eq_by_token(string $t): ?array { $s = kt_db()->prepare('SELECT * FROM equipment WHERE token = ? AND active = 1'); $s->execute(array($t)); return $s->fetch() ?: null; }

/* ================= 入口 ================= */
session_set_cookie_params(array('lifetime' => 0, 'path' => rtrim(str_replace('\\', '/', dirname(kt_self())), '/') . '/', 'secure' => kt_https(), 'httponly' => true, 'samesite' => 'Lax'));
session_name('ktenken'); session_start();
$p = (string)($_GET['p'] ?? '');
if (isset($_GET['e']) && $p === '') $p = 'check';

/* ---- AI（MCP）からの窓口（2026-12-09）。合言葉は KT_API_TOKEN（空なら閉じている＝404）。デモでは開かない。
 * AI は読むだけ：設備と状態・点検が要る設備・点検の記録。設備の登録や記録の追加・修正はできない。
 * 手元の PC の ktenken_mcp.php（MCP のブリッジ）が呼ぶ。 */
if (($_GET['api'] ?? '') === 'mcp') { kt_api_mcp(); exit; }
if ($p === 'scan_api') { kt_api_scan(); exit; }
if ($p === 'photo') { kt_page_photo(); exit; }
if ($p === 'pin' || (!kt_can_inspect() && in_array($p, array('', 'check', 'scan', 'equip'), true))) { kt_page_pin($p); exit; }
if (in_array($p, array('manage', 'labels', 'records', 'csv'), true) && !kt_is_admin()) { kt_page_login($p); exit; }
switch ($p) {
    case 'scan': kt_page_scan(); break;
    case 'check': kt_page_check(); break;
    case 'equip': kt_page_equip(); break;
    case 'records': kt_page_records(); break;
    case 'csv': kt_page_csv(); break;
    case 'manage': kt_page_manage(); break;
    case 'labels': kt_page_labels(); break;
    case 'logout': $_SESSION = array(); header('Location: ' . kt_u()); break;
    default: kt_page_home();
}

/* ================= 画面 ================= */
function kt_page_home(): void
{
    $f = (string)($_GET['f'] ?? '');
    $all = kt_db()->query('SELECT * FROM equipment WHERE active = 1 ORDER BY place, name')->fetchAll();
    $n = array('ng' => 0, 'over' => 0, 'soon' => 0, 'ok' => 0);
    foreach ($all as &$e) { $e['st'] = kt_status($e); $k = $e['st'][0] === 'none' ? 'over' : $e['st'][0]; $n[$k]++; } unset($e);
    kt_head('Kurage 点検｜' . KT_ORG_NAME); kt_top('');
    echo '<div class="card"><h1>設備の QRコードを撮って、点検を記録します</h1>'
       . '<a class="btn big" href="' . h(kt_u('scan')) . '">QRを撮って点検する</a>'
       . '<p class="mut" style="margin-top:10px">スマホの標準のカメラで QRコードを読んでも、同じ点検表が開きます。</p></div>';
    if (KT_DEMO) echo kt_share();
    echo '<div class="nums">';
    foreach (array('ng' => '不良あり', 'over' => '期限切れ・未点検', 'soon' => 'まもなく期限', 'ok' => '良好') as $k => $t)
        echo '<a class="' . $k . ($f === $k ? ' on' : '') . '" href="' . h(kt_u('', $f === $k ? array() : array('f' => $k))) . '"><b>' . $n[$k] . '</b>' . h($t) . '</a>';
    echo '</div><div class="card"><h2>' . ($f ? '絞り込み中（' . count(array_filter($all, fn($e) => ($e['st'][0] === 'none' ? 'over' : $e['st'][0]) === $f)) . '台）　<a href="' . h(kt_u()) . '" style="font-size:13px">すべて見る</a>' : '設備の一覧（' . count($all) . '台）') . '</h2>';
    if (!$all) echo '<p class="mut">まだ設備が登録されていません。「設備・QR」から登録してください。</p>';
    $place = null;
    foreach ($all as $e) {
        if ($f && ($e['st'][0] === 'none' ? 'over' : $e['st'][0]) !== $f) continue;
        if ($e['place'] !== $place) { $place = $e['place']; echo '<p class="place">' . h($place ?: '場所の登録なし') . '</p>'; }
        echo '<a class="eq" href="' . h(kt_u('equip', array('id' => $e['id']))) . '"><div><b>' . h($e['name']) . '</b><span class="s">' . h(kt_kind($e['kind'])[0]) . '・'
           . ($e['last_at'] ? '前回 ' . h(substr($e['last_at'], 0, 10)) . '・次回 ' . h($e['next_due']) : 'まだ点検していません') . '</span></div><span class="tag ' . $e['st'][0] . '">' . h($e['st'][1]) . '</span></a>';
    }
    echo '</div>';
    if (KT_DEMO) {
        $u = kt_base() . '?d=' . kt_sandbox();
        echo '<div class="card noprint"><h2>このデモをスマホで開く</h2><p class="mut">下の QRコードをスマホで読むと、いま見ているのと同じ見本データがスマホで開きます。設備の QRコードは「設備・QR」→「QRラベルを印刷する」にあります。パソコンの画面に出して、スマホで撮ってください。</p>'
           . '<div id="selfqr" data-u="' . h($u) . '" style="width:170px"></div></div>' . kt_qr_js();
    }
    kt_foot();
}
/** デモの紹介文と URL を配るボタン。 */
function kt_share(): string
{
    $u = dirname(kt_base()) . '/'; $t = '【Kurage 点検】設備に貼ったQRコードをスマホで撮ると点検表が開く、設備点検アプリのデモ。消火器・AED・フォークリフト・社用車の日常点検を、紙の点検表の代わりに記録できます。';
    return '<p class="noprint" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0 0 12px"><a class="btn sm" style="background:#12202f" target="_blank" rel="noopener" href="https://x.com/intent/post?' . h(http_build_query(array('text' => $t, 'url' => $u . '#ref=x-share-ktenken'))) . '">𝕏 Xで共有</a>'
         . '<button class="btn sm gray" type="button" id="kt-cp" data-copy="' . h($t . "\n" . $u . '#ref=copy-ktenken') . '">紹介文とURLをコピー</button><span id="kt-cpok" class="mut" hidden>コピーしました</span></p>'
         . '<script>document.getElementById("kt-cp").onclick=function(){var t=this.dataset.copy,ok=document.getElementById("kt-cpok");function d(){ok.hidden=false;setTimeout(function(){ok.hidden=true},2500)}if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t).then(d)}else{var a=document.createElement("textarea");a.value=t;document.body.appendChild(a);a.select();document.execCommand("copy");a.remove();d()}};</script>';
}
function kt_qr_js(): string
{
    return '<script src="lib/qrcode.min.js"></script><script>document.querySelectorAll("[data-u]").forEach(function(el){var q=qrcode(0,"M");q.addData(el.dataset.u);q.make();el.innerHTML=q.createSvgTag({cellSize:5,margin:3});var s=el.querySelector("svg");if(s){s.removeAttribute("width");s.removeAttribute("height");s.style.width="100%";s.style.height="auto"}});</script>';
}

function kt_page_scan(): void
{
    kt_head('QRを撮る｜Kurage 点検'); kt_top('');
    echo '<div id="s-cam"><div class="cam"><video id="video" playsinline muted autoplay></video><div class="guide"></div><div class="hint">枠の中に設備の QRコードを入れてください</div></div>'
       . '<div class="row"><button class="btn big" id="b-shot">撮影する</button><a class="btn gray" href="' . h(kt_u()) . '">やめる</a></div></div>'
       . '<div id="s-file" class="card" hidden><h1>設備の QRコードを撮影してください</h1><p class="mut" id="file-why">この端末ではカメラの画面を直接表示できないため、端末のカメラを起動して撮影します。</p>'
       . '<input type="file" id="file" accept="image/*" capture="environment" hidden><div class="row"><button class="btn big" id="b-file">カメラを起動する</button><a class="btn gray" href="' . h(kt_u()) . '">やめる</a></div></div>'
       . '<div id="s-wait" class="card" hidden><p style="text-align:center;font-weight:800;padding:26px 0;margin:0">QRコードを読み取っています…</p></div>'
       . '<div id="s-err" class="card" hidden><div class="err" id="errmsg"></div><div class="row"><button class="btn big" id="b-retry">もう一度撮る</button><a class="btn gray" href="' . h(kt_u()) . '">一覧から選ぶ</a></div></div><canvas id="cv" hidden></canvas>';
    echo '<script>(function(){var $=function(i){return document.getElementById(i)},ids=["s-cam","s-file","s-wait","s-err"],st=null,mode="cam";'
       . 'function show(i){ids.forEach(function(x){$(x).hidden=x!==i})}function stop(){if(st){st.getTracks().forEach(function(t){t.stop()});st=null}}'
       . 'function open(){if(mode==="file"||!navigator.mediaDevices||!navigator.mediaDevices.getUserMedia){mode="file";show("s-file");return}'
       . 'navigator.mediaDevices.getUserMedia({audio:false,video:{facingMode:{ideal:"environment"},width:{ideal:1920},height:{ideal:1080}}}).then(function(s){st=s;$("video").srcObject=s;show("s-cam");return $("video").play()}).catch(function(e){mode="file";if(e&&e.name==="NotAllowedError")$("file-why").textContent="カメラの使用が許可されなかったため、写真を撮って送る方法に切り替えました。許可するには、ブラウザのサイトの設定でカメラを許可してください。";show("s-file")})}'
       . 'function send(src,w,h){var k=Math.min(1,1600/Math.max(w,h)),c=$("cv");c.width=Math.round(w*k);c.height=Math.round(h*k);c.getContext("2d").drawImage(src,0,0,c.width,c.height);stop();show("s-wait");'
       . 'c.toBlob(function(b){var fd=new FormData();fd.append("image",b,"qr.jpg");fetch(' . json_encode(kt_u('scan_api')) . ',{method:"POST",body:fd}).then(function(r){return r.json()}).then(function(j){if(j.ok&&j.url){location.href=j.url}else{$("errmsg").textContent=j.error||"読み取れませんでした";show("s-err")}}).catch(function(){$("errmsg").textContent="通信できませんでした。電波の状態を確かめてください。";show("s-err")})},"image/jpeg",0.9)}'
       . '$("b-shot").onclick=function(){var v=$("video");if(v.videoWidth)send(v,v.videoWidth,v.videoHeight)};$("b-file").onclick=function(){$("file").value="";$("file").click()};'
       . '$("file").onchange=function(){var f=this.files&&this.files[0];if(!f)return;var im=new Image();im.onload=function(){send(im,im.naturalWidth,im.naturalHeight)};im.src=URL.createObjectURL(f)};$("b-retry").onclick=open;open()})();</script>';
    kt_foot();
}
function kt_api_scan(): void
{
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    $out = function (int $c, array $a) { http_response_code($c); echo json_encode($a, JSON_UNESCAPED_UNICODE); };
    if (!kt_can_inspect()) { $out(403, array('ok' => false, 'error' => '暗証の入力が必要です')); return; }
    $f = $_FILES['image'] ?? null;
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !$f || $f['error'] !== UPLOAD_ERR_OK) { $out(400, array('ok' => false, 'error' => '画像が届いていません')); return; }
    if ($f['size'] > 12 * 1024 * 1024 || !@getimagesize($f['tmp_name'])) { $out(415, array('ok' => false, 'error' => '画像を読めませんでした')); return; }
    if (!function_exists('imagecreatefromstring')) { $out(500, array('ok' => false, 'error' => 'サーバーに PHP の GD が入っていないため、QRコードを読めません。一覧から設備を選んでください。')); return; }
    $text = kt_qr_read($f['tmp_name']);
    if ($text === null) { $out(200, array('ok' => false, 'error' => 'QRコードを読み取れませんでした。QRコードを枠いっぱいに、明るい場所で撮影してください。')); return; }
    $e = kt_eq_by_token(kt_token_from($text));
    if (!$e) { $out(200, array('ok' => false, 'error' => 'この QRコードは、登録されている設備のものではありません。')); return; }
    $out(200, array('ok' => true, 'url' => kt_u('check', array('e' => $e['token']))));
}

/** AI の窓口。POST の JSON {cmd, args} を受けて、読むだけの結果を JSON で返す。 */
function kt_api_mcp(): void
{
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    $out = function (int $c, array $a): void { http_response_code($c); echo json_encode($a, JSON_UNESCAPED_UNICODE); };
    $tok = (string)KT_API_TOKEN;
    if ($tok === '' || KT_DEMO) { $out(404, array('ok' => false, 'error' => 'AI の窓口は閉じています（KT_API_TOKEN が空）')); return; }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { $out(405, array('ok' => false, 'error' => 'POST で呼んでください')); return; }
    // 合言葉の間違いが10分に10回を超えた接続元は、しばらく止める
    $ff = kt_dir() . '/mcp_fail.json'; $now = time(); $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $fails = is_file($ff) ? (json_decode((string)file_get_contents($ff), true) ?: array()) : array();
    $mine = array_values(array_filter($fails[$ip] ?? array(), function ($t) use ($now) { return $t > $now - 600; }));
    if (count($mine) >= 10) { $out(429, array('ok' => false, 'error' => '合言葉の間違いが続いたため、しばらく止めています')); return; }
    $sent = (string)($_SERVER['HTTP_X_KTENKEN_TOKEN'] ?? '');
    if ($sent === '' || !hash_equals($tok, $sent)) {
        $mine[] = $now; $fails[$ip] = $mine; @file_put_contents($ff, json_encode($fails), LOCK_EX);
        $out(401, array('ok' => false, 'error' => '合言葉（トークン）が違います')); return;
    }
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in)) { $out(400, array('ok' => false, 'error' => '本文は JSON で送ってください')); return; }
    $cmd = (string)($in['cmd'] ?? ''); $a = is_array($in['args'] ?? null) ? $in['args'] : array();
    $db = kt_db();
    $eq = function (array $e): array {
        $st = kt_status($e); $k = kt_kind($e['kind']);
        return array('id' => (int)$e['id'], 'name' => $e['name'], 'kind' => $k[0], 'place' => (string)$e['place'], 'cycle' => kt_days_label((int)$e['cycle_days']),
            'status' => $st[1], 'last_at' => $e['last_at'], 'next_due' => $e['next_due'], 'note' => (string)$e['note']);
    };
    $all = array_map($eq, $db->query('SELECT * FROM equipment WHERE active = 1 ORDER BY place, name')->fetchAll());
    try {
        if ($cmd === 'summary') {
            $n = array(); foreach ($all as $e) $n[$e['status']] = ($n[$e['status']] ?? 0) + 1;
            $m = $db->prepare("SELECT COUNT(*) c, SUM(result = 'ng') ng FROM records WHERE substr(at,1,7) = ?"); $m->execute(array(date('Y-m'))); $r = $m->fetch();
            $res = array('today' => kt_today(), 'equipment' => count($all), 'by_status' => $n, 'records_this_month' => (int)$r['c'], 'ng_records_this_month' => (int)$r['ng']);
        } elseif ($cmd === 'equipment') {
            $q = trim((string)($a['q'] ?? ''));
            $res = array_values(array_filter($all, function ($e) use ($q) { return $q === '' || mb_stripos($e['name'] . ' ' . $e['kind'] . ' ' . $e['place'] . ' ' . $e['status'], $q) !== false; }));
        } elseif ($cmd === 'due') {
            $res = array_values(array_filter($all, function ($e) { return $e['status'] !== '良好'; }));
        } elseif ($cmd === 'records') {
            $ym = (string)($a['month'] ?? date('Y-m'));
            if (!preg_match('/^\d{4}-\d{2}$/', $ym)) throw new InvalidArgumentException('month は YYYY-MM');
            $id = (int)($a['equipment_id'] ?? 0); $only_ng = !empty($a['only_ng']); $res = array();
            foreach (kt_records($ym) as $x) {
                if ($id && (int)$x['equipment_id'] !== $id) continue;
                if ($only_ng && $x['result'] !== 'ng') continue;
                $res[] = array('at' => $x['at'], 'equipment_id' => (int)$x['equipment_id'], 'equipment' => $x['name'], 'kind' => $x['kind_name'], 'place' => (string)$x['place'],
                    'result' => $x['result'] === 'ng' ? '不良あり' : '良好', 'ng_items' => $x['ng'], 'na_items' => $x['na'], 'memo' => (string)$x['memo'], 'inspector' => (string)$x['inspector'], 'has_photo' => !empty($x['photo']));
            }
        } else { $out(400, array('ok' => false, 'error' => '知らない cmd です: ' . $cmd)); return; }
    } catch (InvalidArgumentException $e) { $out(400, array('ok' => false, 'error' => $e->getMessage())); return; }
    $out(200, array('ok' => true, 'result' => $res));
}

function kt_page_check(): void
{
    $e = kt_eq_by_token(kt_token_from((string)($_GET['e'] ?? '')));
    if (!$e) { http_response_code(404); kt_head('設備が見つかりません｜Kurage 点検'); kt_top(''); echo '<div class="card"><h1>この QRコードの設備が見つかりません</h1><p class="mut">設備が削除されたか、QRコードが古い可能性があります。</p><a class="btn" href="' . h(kt_u()) . '">一覧へ</a></div>'; kt_foot(); return; }
    $k = kt_kind($e['kind']); $err = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!kt_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        else {
            $items = array(); $ng = array();
            foreach ($k[2] as $i => $label) { $v = (string)($_POST['i'][$i] ?? ''); if (!in_array($v, array('ok', 'ng', 'na'), true)) { $err = 'すべての項目を選んでください。'; break; } $items[] = $v; if ($v === 'ng') $ng[] = $label; }
            $memo = trim(mb_substr((string)($_POST['memo'] ?? ''), 0, 500)); $who = trim(mb_substr((string)($_POST['who'] ?? ''), 0, 30));
            if (!$err && $who === '') $err = '点検した人の名前を入れてください。';
            if (!$err && $ng && $memo === '') $err = '不良の項目があるときは、状況をメモに書いてください。';
            $photo = null;
            if (!$err && isset($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
                $photo = kt_save_photo($_FILES['photo']);
                if ($photo === null) $err = '写真を保存できませんでした。12MB までの写真を選び直すか、写真なしで保存してください。';
            }
            if (!$err) {
                $res = $ng ? 'ng' : 'ok'; $now = date('Y-m-d H:i:s'); $db = kt_db();
                $db->prepare('INSERT INTO records (equipment_id,at,inspector,result,items,memo,photo) VALUES (?,?,?,?,?,?,?)')->execute(array($e['id'], $now, $who, $res, json_encode($items), $memo, $photo));
                $rid = (int)$db->lastInsertId();
                $db->prepare('UPDATE equipment SET last_at=?, last_result=?, next_due=? WHERE id=?')->execute(array($now, $res, date('Y-m-d', strtotime('+' . (int)$e['cycle_days'] . ' days')), $e['id']));
                setcookie('kt_who', $who, array('expires' => time() + 86400 * 365, 'path' => kt_cookie_path(), 'secure' => kt_https(), 'samesite' => 'Lax'));
                kt_head('保存しました｜Kurage 点検'); kt_top('');
                echo '<div class="res ' . $res . '"><b>' . ($res === 'ok' ? '良好' : '不良あり') . '</b>' . h($e['name']) . ' の点検を記録しました</div>';
                if ($ng) echo '<div class="card"><h2>不良の項目</h2><ul style="margin:0;padding-left:20px">' . implode('', array_map(fn($x) => '<li>' . h($x) . '</li>', $ng)) . '</ul><p style="margin-top:8px">' . nl2br(h($memo)) . '</p></div>';
                echo '<p class="mut" style="text-align:center">次回の期限: ' . h(date('Y-m-d', strtotime('+' . (int)$e['cycle_days'] . ' days'))) . '</p>'
                   . '<div class="row"><a class="btn big" href="' . h(kt_u('scan')) . '">続けて次の設備を撮る</a><a class="btn gray" href="' . h(kt_u()) . '">終了して一覧へ</a></div>';
                kt_foot(); return;
            }
        }
    }
    // 暗証の確認が切れて入れ直したときは、選んだ内容を戻す（保存はまだ）
    if (($_SESSION['kt_keep']['e'] ?? '') === $e['token']) {
        $kv = $_SESSION['kt_keep']['v']; unset($_SESSION['kt_keep']);
        $_POST += array('i' => is_array($kv['i'] ?? null) ? $kv['i'] : array(), 'memo' => is_string($kv['memo'] ?? null) ? $kv['memo'] : '', 'who' => is_string($kv['who'] ?? null) ? $kv['who'] : '');
        $err = $err ?: '選んだ内容を戻しました。まだ保存していません。確かめてから「点検を保存する」を押してください。';
    }
    $st = kt_status($e); $who = (string)($_POST['who'] ?? ($_COOKIE['kt_who'] ?? ''));
    kt_head($e['name'] . '｜Kurage 点検'); kt_top('');
    echo '<div class="card"><p class="mut" style="margin:0">' . h($k[0]) . '・' . h($e['place']) . '</p><h1>' . h($e['name']) . '</h1><p style="margin:0"><span class="tag ' . $st[0] . '">' . h($st[1]) . '</span> <span class="mut">'
       . ($e['last_at'] ? '前回 ' . h(substr($e['last_at'], 0, 10)) . '・次回の期限 ' . h($e['next_due']) : 'まだ点検していません') . '（' . h(kt_days_label((int)$e['cycle_days'])) . '）</span></p>'
       . ($e['note'] ? '<p class="mut" style="margin-top:6px">' . h($e['note']) . '</p>' : '') . '</div>';
    if ($err) echo '<div class="err">' . h($err) . '</div>';
    echo '<form method="post" enctype="multipart/form-data" action="' . h(kt_u('check', array('e' => $e['token']))) . '">' . kt_csrf() . '<div class="card"><h2>点検の項目</h2>'
       . '<p class="noprint" style="margin-bottom:4px"><button type="button" class="btn sm ghost" id="allok">すべて「良」にする</button></p>';
    foreach ($k[2] as $i => $label) {
        $v = (string)($_POST['i'][$i] ?? '');
        echo '<div class="item"><p>' . ($i + 1) . '. ' . h($label) . '</p><div class="ch">';
        foreach (array('ok' => array('良', 'g'), 'ng' => array('不良', 'n'), 'na' => array('対象外', 'x')) as $val => $x)
            echo '<span><input type="radio" name="i[' . $i . ']" id="i' . $i . $val . '" value="' . $val . '"' . ($v === $val ? ' checked' : '') . '><label class="' . $x[1] . '" for="i' . $i . $val . '">' . $x[0] . '</label></span>';
        echo '</div></div>';
    }
    echo '</div><div class="card"><label class="f" for="memo" style="margin-top:0">メモ（不良があるときは必ず）</label><textarea id="memo" name="memo" placeholder="例: 安全栓の封が切れている。交換を手配する。">' . h($_POST['memo'] ?? '') . '</textarea>'
       . '<label class="f" for="photo">写真（任意）</label><input type="file" id="photo" name="photo" accept="image/*" capture="environment" style="font-size:15px;max-width:100%">'
       . '<label class="f" for="who">点検した人</label><input type="text" id="who" name="who" value="' . h($who) . '" maxlength="30" autocomplete="name" placeholder="例: 田中"></div>'
       . '<div class="row"><button class="btn big">点検を保存する</button><a class="btn gray" href="' . h(kt_u()) . '">保存せずに戻る</a></div></form>'
       . '<script>document.getElementById("allok").onclick=function(){document.querySelectorAll(\'input[type=radio][value=ok]\').forEach(function(r){r.checked=true})};'
       // 写真は長い辺1600まで縮めてから送る（サーバーの upload_max_filesize を超えないように）。うまくいかなければふつうに送る
       . '(function(){var f=document.getElementById("photo").form,busy=false;f.addEventListener("submit",function(ev){var inp=document.getElementById("photo"),file=inp.files&&inp.files[0];if(busy||!file||!window.fetch||!window.FormData||!/^image\//.test(file.type))return;ev.preventDefault();busy=true;var img=new Image(),u=URL.createObjectURL(file),plain=function(){HTMLFormElement.prototype.submit.call(f)};img.onerror=plain;img.onload=function(){var k=Math.min(1,1600/Math.max(img.naturalWidth,img.naturalHeight)),c=document.createElement("canvas");c.width=Math.round(img.naturalWidth*k);c.height=Math.round(img.naturalHeight*k);c.getContext("2d").drawImage(img,0,0,c.width,c.height);URL.revokeObjectURL(u);c.toBlob(function(b){if(!b){plain();return}var fd=new FormData(f);fd.set("photo",b,"photo.jpg");fetch(f.action,{method:"POST",body:fd,credentials:"same-origin"}).then(function(r){return r.text()}).then(function(h){document.open();document.write(h);document.close()}).catch(plain)},"image/jpeg",0.85)};img.src=u})})();</script>';
    kt_foot();
}

function kt_page_equip(): void
{
    $s = kt_db()->prepare('SELECT * FROM equipment WHERE id = ?'); $s->execute(array((int)($_GET['id'] ?? 0))); $e = $s->fetch();
    if (!$e) { header('Location: ' . kt_u()); return; }
    $k = kt_kind($e['kind']); $st = kt_status($e);
    kt_head($e['name'] . '｜Kurage 点検'); kt_top('');
    echo '<div class="card"><p class="mut" style="margin:0">' . h($k[0]) . '・' . h($e['place']) . '・' . h(kt_days_label((int)$e['cycle_days'])) . '</p><h1>' . h($e['name']) . '</h1><p><span class="tag ' . $st[0] . '">' . h($st[1]) . '</span> <span class="mut">'
       . ($e['last_at'] ? '前回 ' . h(substr($e['last_at'], 0, 10)) . '・次回の期限 ' . h($e['next_due']) : 'まだ点検していません') . '</span></p>'
       . '<div class="row"><a class="btn big" href="' . h(kt_u('check', array('e' => $e['token']))) . '">この設備を点検する</a></div></div><div class="card"><h2>点検の記録</h2>';
    $pg = max(0, min(100000, (int)($_GET['pg'] ?? 0)));   // 30件ずつ。古い記録と写真も画面から見られるように
    $r = kt_db()->prepare('SELECT * FROM records WHERE equipment_id = ? ORDER BY at DESC, id DESC LIMIT 31 OFFSET ' . ($pg * 30)); $r->execute(array($e['id'])); $rows = $r->fetchAll();
    $more = count($rows) > 30; $rows = array_slice($rows, 0, 30);
    if (!$rows) echo '<p class="mut">まだ記録がありません。</p>';
    foreach ($rows as $x) {
        $items = json_decode($x['items'], true) ?: array(); $ng = $na = array();
        foreach ($items as $i => $v) if (isset($k[2][$i])) { if ($v === 'ng') $ng[] = $k[2][$i]; elseif ($v === 'na') $na[] = $k[2][$i]; }
        echo '<div class="item"><p style="font-weight:400"><b>' . h(substr($x['at'], 0, 16)) . '</b>　' . h($x['inspector']) . '　<span class="tag ' . h($x['result']) . '">' . ($x['result'] === 'ok' ? '良好' : '不良あり') . '</span></p>';
        if ($ng) echo '<p class="mut" style="margin:0">不良: ' . h(implode(' ／ ', $ng)) . '</p>';
        if ($na) echo '<p class="mut" style="margin:0">対象外: ' . h(implode(' ／ ', $na)) . '</p>';
        if ($x['memo'] !== null && $x['memo'] !== '') echo '<p style="margin:4px 0 0;font-weight:400;font-size:14px">' . nl2br(h($x['memo'])) . '</p>';
        if ($x['photo']) echo '<img class="photo" src="' . h(kt_u('photo', array('f' => $x['photo']))) . '" alt="点検の写真" loading="lazy">';
        echo '</div>';
    }
    if ($pg || $more) echo '<p class="noprint" style="display:flex;gap:8px;margin-top:12px">' . ($pg ? '<a class="btn sm ghost" href="' . h(kt_u('equip', array('id' => $e['id'], 'pg' => $pg - 1))) . '">新しい30件</a>' : '') . ($more ? '<a class="btn sm ghost" href="' . h(kt_u('equip', array('id' => $e['id'], 'pg' => $pg + 1))) . '">前の30件</a>' : '') . '</p>';
    echo '</div>';
    kt_foot();
}
function kt_page_photo(): void
{
    $f = basename((string)($_GET['f'] ?? '')); $path = kt_dir() . '/photos/' . $f;
    if (!preg_match('/^[0-9_a-f]+\.jpg$/', $f) || !is_file($path) || (!kt_is_admin() && !kt_can_inspect())) { http_response_code(404); return; }
    header('Content-Type: image/jpeg'); header('Cache-Control: private, max-age=3600'); readfile($path);
}

function kt_records(string $ym): array
{
    $s = kt_db()->prepare('SELECT r.*, e.name, e.kind, e.place FROM records r JOIN equipment e ON e.id = r.equipment_id WHERE substr(r.at,1,7) = ? ORDER BY r.at DESC');
    $s->execute(array($ym)); $rows = $s->fetchAll();
    foreach ($rows as &$x) { $k = kt_kind($x['kind']); $ng = $na = array(); foreach (json_decode($x['items'], true) ?: array() as $i => $v) if (isset($k[2][$i])) { if ($v === 'ng') $ng[] = $k[2][$i]; elseif ($v === 'na') $na[] = $k[2][$i]; } $x['ng'] = $ng; $x['na'] = $na; $x['kind_name'] = $k[0]; } unset($x);
    return $rows;
}
function kt_page_records(): void
{
    $ym = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['ym'] ?? '')) ? $_GET['ym'] : date('Y-m'); $rows = kt_records($ym);
    kt_head('点検の記録 ' . $ym . '｜Kurage 点検'); kt_top('records');
    echo '<div class="card"><h1>点検の記録（' . h(str_replace('-', '年', $ym)) . '月）</h1><p class="mut">' . h(KT_ORG_NAME) . '　' . count($rows) . '件・うち不良あり ' . count(array_filter($rows, fn($x) => $x['result'] === 'ng')) . '件</p>'
       . '<form method="get" class="noprint" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:10px"><input type="hidden" name="p" value="records"><input type="month" name="ym" value="' . h($ym) . '" style="font-size:16px;padding:8px;border:2px solid var(--line);border-radius:10px"><button class="btn sm">表示する</button>'
       . '<button type="button" class="btn sm ghost" onclick="print()">印刷する</button><a class="btn sm ghost" href="' . h(kt_u('csv', array('ym' => $ym))) . '">CSVで書き出す</a></form>'
       . '<div class="scroll-x"><table class="stack"><tr><th>日時</th><th>設備</th><th>場所</th><th>結果</th><th>不良の項目・メモ</th><th>点検した人</th></tr>';
    foreach ($rows as $x) echo '<tr><td style="white-space:nowrap">' . h(substr($x['at'], 5, 11)) . '</td><td class="main" style="min-width:150px">' . h($x['name']) . '</td><td data-l="場所">' . h($x['place']) . '</td><td><span class="tag ' . h($x['result']) . '">' . ($x['result'] === 'ok' ? '良好' : '不良あり') . '</span></td><td style="min-width:180px">' . h(implode(' ／ ', $x['ng'])) . ($x['memo'] ? ($x['ng'] ? '<br>' : '') . h($x['memo']) : '') . ($x['na'] ? '<div class="mut">対象外: ' . h(implode(' ／ ', $x['na'])) . '</div>' : '') . '</td><td data-l="点検した人">' . h($x['inspector']) . '</td></tr>';
    if (!$rows) echo '<tr><td colspan="6" class="mut">この月の記録はありません。</td></tr>';
    echo '</table></div></div>';
    kt_foot();
}
function kt_page_csv(): void
{
    $ym = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['ym'] ?? '')) ? $_GET['ym'] : date('Y-m');
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="ktenken_' . $ym . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, array('日時', '設備', '種類', '場所', '結果', '不良の項目', 'メモ', '点検した人', '対象外の項目'));
    foreach (kt_records($ym) as $x) fputcsv($o, array($x['at'], $x['name'], $x['kind_name'], $x['place'], $x['result'] === 'ok' ? '良好' : '不良あり', implode(' / ', $x['ng']), $x['memo'], $x['inspector'], implode(' / ', $x['na'])));
}

function kt_page_manage(): void
{
    $db = kt_db(); $msg = ''; $err = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && kt_csrf_ok()) {
        $act = (string)($_POST['act'] ?? '');
        if ($act === 'add') {
            $name = trim(mb_substr((string)($_POST['name'] ?? ''), 0, 60)); $kind = (string)($_POST['kind'] ?? 'other'); $kinds = kt_kinds();
            if ($name === '' || !isset($kinds[$kind])) $err = '設備の名前と種類を入れてください。';
            elseif (KT_DEMO && (int)$db->query('SELECT COUNT(*) FROM equipment')->fetchColumn() >= 40) $err = 'デモでは40台まで登録できます。';
            else {
                $days = (int)($_POST['days'] ?? 0); if ($days < 1 || $days > 3650) $days = (int)$kinds[$kind][1];
                $db->prepare('INSERT INTO equipment (token,name,kind,place,cycle_days,note,created_at) VALUES (?,?,?,?,?,?,?)')->execute(array(kt_token(), $name, $kind, trim(mb_substr((string)($_POST['place'] ?? ''), 0, 40)), $days, trim(mb_substr((string)($_POST['note'] ?? ''), 0, 200)), date('Y-m-d H:i:s')));
                $msg = '登録しました: ' . $name . '。QRラベルを印刷して、設備に貼ってください。';
            }
        } elseif ($act === 'retire') {
            $db->prepare('UPDATE equipment SET active = 0 WHERE id = ?')->execute(array((int)($_POST['id'] ?? 0))); $msg = '一覧から外しました（これまでの記録は残ります）。';
        }
    }
    $all = $db->query('SELECT * FROM equipment WHERE active = 1 ORDER BY place, name')->fetchAll();
    kt_head('設備・QR｜Kurage 点検'); kt_top('manage');
    if ($msg) echo '<div class="ok-msg">' . h($msg) . '</div>'; if ($err) echo '<div class="err">' . h($err) . '</div>';
    echo '<div class="card"><h1>設備と QRラベル</h1><p class="mut">設備を登録すると、その設備だけの QRコードができます。印刷して設備に貼ると、撮るだけで点検表が開きます。</p>'
       . '<a class="btn" href="' . h(kt_u('labels')) . '">QRラベルを印刷する（' . count($all) . '台）</a></div>';
    echo '<div class="card"><h2>設備を登録する</h2><form method="post">' . kt_csrf() . '<input type="hidden" name="act" value="add">'
       . '<label class="f" for="name">設備の名前</label><input type="text" id="name" name="name" maxlength="60" placeholder="例: 消火器 3階 休憩室" required>'
       . '<div class="two"><div><label class="f" for="kind">種類（点検表）</label><select id="kind" name="kind">';
    foreach (kt_kinds() as $key => $k) echo '<option value="' . h($key) . '" data-d="' . (int)$k[1] . '">' . h($k[0]) . '（' . h(kt_days_label((int)$k[1])) . '）</option>';
    echo '</select></div><div><label class="f" for="days">点検の間隔（日）</label><input type="number" id="days" name="days" min="1" max="3650" value="180"></div></div>'
       . '<label class="f" for="place">場所</label><input type="text" id="place" name="place" maxlength="40" placeholder="例: 本社 3階">'
       . '<label class="f" for="note">メモ（任意）</label><input type="text" id="note" name="note" maxlength="200" placeholder="例: 2024年製・ABC粉末10型">'
       . '<div class="row"><button class="btn">登録する</button></div></form>'
       . '<script>var k=document.getElementById("kind");k.onchange=function(){document.getElementById("days").value=k.options[k.selectedIndex].dataset.d};k.onchange();</script></div>';
    echo '<div class="card"><h2>登録済みの設備（' . count($all) . '台）</h2><div class="scroll-x"><table class="stack"><tr><th>設備</th><th>種類</th><th>場所</th><th>間隔</th><th></th></tr>';
    foreach ($all as $e) echo '<tr><td class="main" style="min-width:160px"><a href="' . h(kt_u('equip', array('id' => $e['id']))) . '">' . h($e['name']) . '</a></td><td data-l="種類">' . h(kt_kind($e['kind'])[0]) . '</td><td data-l="場所">' . h($e['place']) . '</td><td data-l="間隔" style="white-space:nowrap">' . h(kt_days_label((int)$e['cycle_days'])) . '</td>'
        . '<td><form method="post" onsubmit="return confirm(\'この設備を一覧から外しますか？（記録は残ります）\')">' . kt_csrf() . '<input type="hidden" name="act" value="retire"><input type="hidden" name="id" value="' . (int)$e['id'] . '"><button class="btn sm gray">外す</button></form></td></tr>';
    echo '</table></div></div>';
    if (!KT_DEMO) echo '<p class="mut" style="text-align:center"><a href="' . h(kt_u('logout')) . '">ログアウト</a></p>';
    kt_foot();
}
function kt_page_labels(): void
{
    $all = kt_db()->query('SELECT * FROM equipment WHERE active = 1 ORDER BY place, name')->fetchAll();
    kt_head('QRラベル｜Kurage 点検'); kt_top('manage');
    echo '<div class="card noprint"><h1>QRラベル</h1><p class="mut">印刷して切り取り、設備に貼ってください。スマホの標準のカメラで読んでも、「QRを撮って点検する」で撮っても、その設備の点検表が開きます。</p><button class="btn" onclick="print()">印刷する</button></div><div class="qrs">';
    foreach ($all as $e) {
        $u = kt_base() . '?e=' . $e['token'] . (KT_DEMO ? '&d=' . kt_sandbox() : '');
        echo '<div><div data-u="' . h($u) . '" style="width:150px;margin:0 auto 6px"></div><b>' . h($e['name']) . '</b><small>' . h(kt_kind($e['kind'])[0]) . '・' . h($e['place']) . '</small><small>Kurage 点検</small></div>';
    }
    echo '</div>' . kt_qr_js();
    kt_foot();
}

function kt_page_login(string $back): void
{
    $err = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (KT_ADMIN_PASS !== '' && hash_equals((string)KT_ADMIN_PASS, (string)($_POST['pass'] ?? ''))) { session_regenerate_id(true); $_SESSION['kt_admin'] = kt_sess_key('admin', (string)KT_ADMIN_PASS); header('Location: ' . kt_u($back === 'csv' ? 'records' : $back)); return; }
        $err = '合言葉が違います。'; usleep(600000);
    }
    kt_head('管理画面｜Kurage 点検'); kt_top('');
    echo '<div class="card"><h1>管理する人の合言葉</h1>' . ($err ? '<div class="err">' . h($err) . '</div>' : '')
       . (KT_ADMIN_PASS === '' ? '<div class="err">管理画面の合言葉がまだ決まっていません。ktenken_config.php に KT_ADMIN_PASS を書いてください。</div>' : '<form method="post"><input type="password" name="pass" autocomplete="current-password" required><div class="row"><button class="btn">入る</button></div></form>') . '</div>';
    kt_foot();
}
function kt_page_pin(string $back): void
{
    $err = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $keep = json_decode((string)($_POST['keep'] ?? ''), true);
        if (!isset($_POST['pin'])) { $keep = array('i' => $_POST['i'] ?? array(), 'memo' => $_POST['memo'] ?? '', 'who' => $_POST['who'] ?? ''); $err = '時間がたったため、暗証の確認が切れました。まだ保存していません。暗証を入れると、選んだ内容を残したまま点検表に戻ります（写真は選び直してください）。'; }
        elseif (hash_equals((string)KT_INSPECT_PIN, (string)$_POST['pin'])) { if (is_array($keep) && isset($_GET['e'])) $_SESSION['kt_keep'] = array('e' => (string)$_GET['e'], 'v' => $keep); $_SESSION['kt_pin'] = kt_sess_key('pin', (string)KT_INSPECT_PIN); header('Location: ' . (isset($_GET['e']) ? kt_u('check', array('e' => (string)$_GET['e'])) : kt_u($back === 'pin' ? '' : $back))); return; }
        if (isset($_POST['pin'])) { $err = '暗証が違います。'; usleep(600000); }
    }
    kt_head('暗証｜Kurage 点検'); kt_top('');
    echo '<div class="card"><h1>点検する人の暗証</h1><p class="mut">点検の画面を開くには、暗証を入れてください。このブラウザを閉じるまでは、もう聞きません。</p>' . ($err ? '<div class="err">' . h($err) . '</div>' : '')
       . '<form method="post">' . (!empty($keep) && is_array($keep) ? '<input type="hidden" name="keep" value="' . h(json_encode($keep, JSON_UNESCAPED_UNICODE)) . '">' : '') . '<input type="password" name="pin" inputmode="numeric" autocomplete="off" required><div class="row"><button class="btn">次へ</button></div></form></div>';
    kt_foot();
}
