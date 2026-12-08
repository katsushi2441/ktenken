<?php
// デモのトップ：Kurage 点検 の説明。点検の画面は ktenken.php
$url = 'https://proto.exbridge.jp/ktenken/';
$title = '設備点検アプリ｜QRコードを撮って点検表を記録（Kurage 点検）';
$desc = '設備に貼ったQRコードをスマホで撮ると、その設備の点検表が開く設備点検アプリのデモです。消火器・AED・フォークリフト・社用車の日常点検を良・不良と写真で記録し、期限切れや不良のある設備が一覧でひと目で分かります。';
$share = '【Kurage 点検】設備に貼ったQRコードをスマホで撮ると点検表が開く、設備点検アプリのデモ。消火器・AED・フォークリフト・社用車の日常点検を、紙の点検表の代わりに記録できます。';
$faq = array(
    array('点検する人のスマホに、アプリを入れる必要がありますか？', 'いりません。設備に貼ったQRコードをスマホの標準のカメラで読むと、ブラウザで点検表が開きます。画面の「QRを撮って点検する」から続けて撮ることもできます。'),
    array('どんな設備の点検に使えますか？', '消火器・AED・誘導灯と非常灯・フォークリフトの始業前点検・社用車の日常点検の点検表が最初から入っています。コンプレッサーや空調機など、ほかの設備の点検表は設定ファイルに項目を書いて足せます。'),
    array('消防署へ出す点検結果報告書は作れますか？', '作れません。Kurage 点検は、ふだんの見回りと日常点検を記録するためのシステムです。消火器などを自分で点検して消防署への報告書を作るには、総務省消防庁が公開している「消防用設備等点検アプリ」があります。'),
    array('点検を忘れている設備は分かりますか？', '分かります。設備ごとに点検の間隔（毎日・1か月ごと・6か月ごとなど）を決めておくと、次回の期限を自動で計算し、期限切れ・まもなく期限・不良ありの設備を一覧の上に数で出します。'),
    array('記録は紙に出せますか？', '月ごとの記録の一覧を印刷できます。CSVでも書き出せるので、Excelで月報にまとめられます。'),
    array('どこにデータが置かれますか？', '自社のサーバーやレンタルサーバーに置いたPHPとSQLiteのファイルに入ります。外部のクラウドサービスへは送りません。'),
);
$ld = array('@context' => 'https://schema.org', '@graph' => array(
    array('@type' => 'WebPage', 'name' => $title, 'url' => $url, 'description' => $desc, 'inLanguage' => 'ja'),
    array('@type' => 'SoftwareApplication', 'name' => 'Kurage 点検', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web（PHP）',
          'url' => $url, 'image' => $url . 'ktenken-ogp.png', 'description' => $desc, 'publisher' => array('@type' => 'Organization', 'name' => '株式会社エクスブリッジ', 'url' => 'https://exbridge.jp/')),
    array('@type' => 'VideoObject', 'name' => 'Kurage 点検 40秒PV', 'description' => $desc,
          'thumbnailUrl' => 'https://kurage.exbridge.jp/pv/ktenken-pv-poster.jpg', 'contentUrl' => 'https://kurage.exbridge.jp/pv/ktenken-pv-40s.mp4',
          'uploadDate' => '2026-12-08', 'duration' => 'PT41S'),
    array('@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => array('@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => array('@type' => 'Answer', 'text' => $q[1])), $faq)),
    array('@type' => 'BreadcrumbList', 'itemListElement' => array(
        array('@type' => 'ListItem', 'position' => 1, 'name' => 'デモ一覧', 'item' => 'https://proto.exbridge.jp/'),
        array('@type' => 'ListItem', 'position' => 2, 'name' => 'Kurage 点検', 'item' => $url))),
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
<meta property="og:url" content="<?= e($url) ?>"><meta property="og:image" content="<?= e($url) ?>ktenken-ogp.png"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:locale" content="ja_JP">
<meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="<?= e($url) ?>ktenken-ogp.png">
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<style>
:root{--b:#0a9a8f;--bd:#076f67;--ink:#12202f;--mut:#5d6b7a;--line:#dbe5e9;--paper:#f4f8f8}
*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}
body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",sans-serif;line-height:1.8}
img{max-width:100%;height:auto}
.wrap{width:min(1060px,calc(100% - 32px));margin:0 auto}
header{background:#fff;border-bottom:1px solid var(--line)}
header .wrap{display:flex;align-items:center;gap:10px;padding:12px 0}
header a.brand{display:flex;align-items:center;gap:9px;color:var(--ink);text-decoration:none;font-weight:900}
.brand-mark{width:32px;height:32px;object-fit:contain}
.hero{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,.8fr);gap:28px;align-items:center;padding:36px 0 18px}
.hero>*{min-width:0}
.eyebrow{display:inline-block;background:#e2f6f3;color:var(--bd);border-radius:99px;padding:4px 12px;font-size:12.5px;font-weight:900}
h1{font-size:clamp(25px,5.4vw,40px);line-height:1.35;margin:12px 0}
.lead{color:var(--mut);font-size:16.5px;margin:0 0 14px}
.mascot{width:240px;height:auto;object-fit:contain;justify-self:center}
.btns{display:flex;gap:10px;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;gap:6px;background:var(--b);color:#fff;font-weight:900;text-decoration:none;padding:13px 24px;border-radius:999px;border:0;font-size:16px;font-family:inherit;cursor:pointer}
.btn.ghost{background:#fff;color:var(--bd);border:1.5px solid var(--b)}
.pshare{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0 0 18px}
.pshare .btn{padding:7px 15px;font-size:13.5px;background:#fff;color:var(--ink);border:1.5px solid #b9c7d2}
.pshare .btn.xb{background:#12202f;color:#fff;border-color:#12202f}.pshare .ok{font-size:13px;color:var(--bd);font-weight:800}
.hint{font-size:13px;color:var(--mut);margin-top:8px}
section{padding:22px 0}
h2{font-size:23px;margin:0 0 12px}
.grid3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:18px 20px;box-shadow:0 1px 2px rgba(18,32,47,.04);min-width:0}
.card h3{margin:0 0 6px;font-size:17px}.card p{margin:0;font-size:15px;color:#33454f}
.tag{display:inline-block;font-size:12px;font-weight:900;color:var(--bd);background:#e2f6f3;border-radius:99px;padding:2px 10px;margin-bottom:8px}
.rule{border-left:6px solid var(--b)}
.steps{counter-reset:s;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.steps .card::before{counter-increment:s;content:counter(s);display:inline-flex;width:30px;height:30px;border-radius:50%;background:var(--b);color:#fff;font-weight:900;align-items:center;justify-content:center;margin-bottom:8px}
details{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px 16px;margin:0 0 10px}
summary{font-weight:800;cursor:pointer}details p{margin:8px 0 0;color:#33454f}
footer{padding:26px 0 36px;text-align:center;font-size:13px;color:var(--mut)}footer a{color:var(--mut)}
[hidden]{display:none!important}
@media(max-width:760px){.hero,.grid3,.grid2,.steps{grid-template-columns:minmax(0,1fr)}.mascot{width:170px}}
</style><script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script></head><body>
<header><div class="wrap"><a class="brand" href="./"><img class="brand-mark" src="https://exbridge.jp/images/logo-mark-128.png" width="32" height="32" alt="株式会社エクスブリッジ">Kurage 点検</a></div></header>
<main class="wrap">
<div class="hero">
  <div>
    <span class="eyebrow">消火器・AED・フォークリフト・社用車の日常点検に</span>
    <h1>設備のQRコードを撮ると、点検表が開く。</h1>
    <p class="lead">設備ごとのQRラベルを貼っておけば、点検する人はスマホで撮って、良・不良を選ぶだけ。紙の点検表を回収して転記する手間がなくなり、点検を忘れている設備と不良のある設備が、一覧の上に数で出ます。</p>
    <div class="pshare">
      <a class="btn xb" target="_blank" rel="noopener" href="https://x.com/intent/post?<?= e(http_build_query(array('text' => $share, 'url' => $url . '#ref=x-share-ktenken'))) ?>">𝕏 Xで共有</a>
      <button class="btn cp" type="button" data-copy="<?= e($share . "\n" . $url . '#ref=copy-ktenken') ?>">紹介文とURLをコピー</button>
      <span class="ok" hidden>コピーしました</span>
    </div>
    <div class="btns"><a class="btn" href="ktenken.php">デモを開く</a><a class="btn ghost" href="ktenken.php?p=labels">QRラベルを見る</a></div>
    <p class="hint">デモの会社は「くらげ製作所」です。見本の設備が11台入っています。パソコンでQRラベルを画面に出し、スマホで撮って試せます。</p>
  </div>
  <img class="mascot" src="https://kurage.exbridge.jp/images/kurage-mascot-cutout.png" width="240" height="240" alt="Kurage のマスコット">
</div>

<section><h2>40秒で分かる、Kurage 点検</h2>
<video controls preload="none" playsinline poster="https://kurage.exbridge.jp/pv/ktenken-pv-poster.jpg" style="width:100%;height:auto;border-radius:16px;background:#12202f;display:block">
<source src="https://kurage.exbridge.jp/pv/ktenken-pv-40s.mp4" type="video/mp4"></video>
<p class="hint">映像生成: MiniMax H3（セルフホスト）</p></section>

<section><h2>できること</h2><div class="grid3">
  <div class="card"><span class="tag">点検する人</span><h3>QRコードを撮るだけで、その設備の点検表</h3><p>スマホの標準のカメラで読んでも、画面の「QRを撮って点検する」で撮っても開きます。アプリのインストールはいりません。</p></div>
  <div class="card"><span class="tag">点検する人</span><h3>良・不良をタップ、写真も1枚</h3><p>項目ごとに良・不良・対象外を選びます。不良があるときは状況のメモが必須。保存したら、そのまま次の設備を撮れます。</p></div>
  <div class="card"><span class="tag">管理する人</span><h3>点検を忘れている設備が分かる</h3><p>設備ごとの間隔から次回の期限を自動で計算。期限切れ・まもなく期限・不良ありを、一覧の上に数で出します。</p></div>
  <div class="card"><span class="tag">管理する人</span><h3>QRラベルをまとめて印刷</h3><p>設備を登録すると、その設備だけのQRコードができます。まとめて印刷して、切って貼るだけです。</p></div>
  <div class="card"><span class="tag">記録</span><h3>月ごとの記録を、印刷とCSVで</h3><p>いつ・どの設備を・誰が点検し、何が不良だったか。月ごとの一覧を印刷でき、CSVでExcelにも渡せます。</p></div>
  <div class="card"><span class="tag">点検表</span><h3>6種類の点検表入り、自社の設備も足せる</h3><p>消火器・AED・誘導灯・フォークリフト・社用車・そのほか。コンプレッサーや空調機の項目は設定ファイルに書いて足せます。</p></div>
</div></section>

<section><h2>使い方</h2><div class="steps">
  <div class="card"><h3>設備を登録する</h3><p>名前・種類・場所・点検の間隔を入れます。「消火器 3階 休憩室」のように、置き場所が分かる名前にします。</p></div>
  <div class="card"><h3>QRラベルを貼る</h3><p>QRラベルを印刷して設備に貼ります。ラベルには設備の名前と場所も入るので、貼りまちがえません。</p></div>
  <div class="card"><h3>撮って、記録する</h3><p>見回りのときにQRコードを撮って、良・不良を選んで保存。記録はその場で一覧に反映されます。</p></div>
</div></section>

<section><h2>できないこと</h2><div class="grid2">
  <div class="card rule"><h3>消防署へ出す報告書の様式は作りません</h3><p>ふだんの見回りと日常点検を記録するためのシステムです。消火器などを自分で点検して報告書を作るには、総務省消防庁の「消防用設備等点検アプリ」があります。</p></div>
  <div class="card rule"><h3>資格のある人が行う点検の代わりにはなりません</h3><p>消防設備士や点検資格者による点検、フォークリフトの特定自主検査（年次）などは、これまでどおり必要です。</p></div>
</div></section>

<section><h2>よくあるご質問</h2>
<?php foreach ($faq as $q): ?><details><summary><?= e($q[0]) ?></summary><p><?= e($q[1]) ?></p></details>
<?php endforeach; ?>
</section>

<section><div class="card" style="text-align:center"><h2 style="margin-bottom:6px">自社の設備で使いたい方へ</h2>
<p>PHPが動くサーバーに置くだけで動くシステムです。ソースコードごとお渡しするので、月額はかかりません。自社の設備に合わせた点検表づくり、既存の設備台帳の取り込み、設置までご相談いただけます。</p>
<p class="btns" style="justify-content:center;margin-top:12px"><a class="btn" href="https://kappstore.exbridge.jp/app.php?id=5fa4d3eefd3be9c8#ref=ktenken-demo">導入版を見る（税込220,000円）</a><a class="btn ghost" href="https://exbridge.jp/contact.php?ref=ktenken-demo&amp;subject=<?= rawurlencode('「Kurage 点検」の導入について') ?>#form">導入について相談する</a></p></div></section>
</main>
<footer><a href="https://proto.exbridge.jp/">デモ一覧</a>　｜　<a href="https://exbridge.jp/">株式会社エクスブリッジ</a>
<p style="margin:6px 0">これはデモです。</p><script src="https://kurage.exbridge.jp/partner-bar.js" defer></script></footer>
<script>document.querySelectorAll("[data-copy]").forEach(function(b){b.onclick=function(){var t=b.dataset.copy,ok=b.parentNode.querySelector(".ok");function done(){if(ok){ok.hidden=false;setTimeout(function(){ok.hidden=true},2500)}}
if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t).then(done)}else{var a=document.createElement("textarea");a.value=t;document.body.appendChild(a);a.select();document.execCommand("copy");a.remove();done()}}});</script>
</body></html>
