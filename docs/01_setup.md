# Kurage 点検 の置き方

## 必要なもの

- PHP 8.1 以上（GD と PDO SQLite が入っていること。多くのレンタルサーバーでは最初から入っています）
- HTTPS で開けること（スマホのカメラを画面の中で使うために必要です）
- データベースサーバーはいりません

## 手順

1. このフォルダの `ktenken.php`・`lib/`・`ktenken-mascot.png`・`.htaccess` を、サーバーの公開フォルダ（例: `/tenken/`）に置きます。
2. `ktenken_config.php.example` を `ktenken_config.php` という名前で同じ場所に置き、次を書き換えます。
   - `KT_ORG_NAME`: 画面の上に出す会社・施設の名前
   - `KT_ADMIN_PASS`: 設備の登録と記録の一覧に入る合言葉（長いもの）
   - `KT_INSPECT_PIN`: 点検する人の暗証。決めると、一覧・設備の画面・撮影・点検表・写真は暗証を入れたあとに開きます（ブラウザを閉じるまで覚えます）。決めなければ、URL を知っている人は誰でも一覧・記録・写真を見て、記録できます
3. ブラウザで `https://（置いた場所）/ktenken.php?p=manage` を開き、合言葉で入ります。
4. 設備を登録します（名前・種類・場所・点検の間隔）。
5. 「QRラベルを印刷する」で印刷し、切って設備に貼ります。
6. スマホで QRコードを読むと、その設備の点検表が開きます。

## PHP のバージョンを .htaccess で選ぶサーバー

`.htaccess` の `AddHandler` の行の `#` を外し、サーバーの書式に合わせます。PHP がファイルを書けるハンドラを選んでください（データは `ktenken_data/` に書きます）。

## 外から読めないようにする場所

Apache では、同梱の `.htaccess`・`lib/zxing/.htaccess` と、自動で置く `ktenken_data/.htaccess`（置き場を先に作っておいた場合も置きます）で止まります。データを公開フォルダの外に置くときは、設定に `KT_DATA_DIR` を書きます。nginx など Apache 以外では、`ktenken_data/`・`lib/zxing/`・`ktenken_config.php` を設定で止めます。

置いたあと、`https://（置いた場所）/ktenken_data/ktenken.sqlite`・`ktenken_data/photos/`（写真を1枚保存したあと、その中のファイル）・`ktenken_config.php` をブラウザで開き、403 になることを確かめてください。

## 点検表を変える・足す

`ktenken_config.php` に `KT_KINDS` を書きます（見本は `ktenken_config.php.example` の下のほう）。`'記号' => array(名前, 点検の間隔（日）, array(項目…))` の形です。書いたものは標準の6種類に足され、標準と同じ記号（shokaki・aed・yudoto・forklift・car・other）を書くとその点検表が差し替わります。すでに記録のある種類の項目を並べ替えると、過去の記録の不良の項目名がずれるので、項目は後ろに足してください。

## バックアップ

`ktenken_data/` フォルダ（SQLite と写真）を丸ごと写します。

## AI に頼むとき

Claude Code などに、このフォルダと「自社の設備の一覧（Excel や CSV）」を渡して、「この一覧の設備を登録して」「コンプレッサーの点検表を足して」と頼めます。設備は SQLite の `equipment` 表、記録は `records` 表に入っています。
