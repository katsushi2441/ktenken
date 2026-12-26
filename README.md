# Kurage 点検（ktenken）

設備に貼った QRコードをスマホで撮ると、その設備の点検表が開く。良・不良を選んで保存すると、点検の記録が残る。
消火器・AED・誘導灯・フォークリフト・社用車などの日常点検と見回りを、紙の点検表の代わりに記録するシステム。

- デモ: https://proto.exbridge.jp/ktenken/
- 導入版（説明書つき・導入の相談）: https://kappstore.exbridge.jp/app.php?id=5fa4d3eefd3be9c8
- 置き方: [docs/01_setup.md](docs/01_setup.md)
- AI（Claude など）から読む: [docs/02_ai_mcp.md](docs/02_ai_mcp.md)
- MIT License / 株式会社エクスブリッジ

## できること

- 設備ごとの QRラベルの印刷（QR の中身はその設備の点検表の URL。スマホの標準のカメラでも開く）
- 画面の「QRを撮って点検する」で撮影 → サーバーで QR を読んで点検表へ（保存したら続けて次の設備へ）
- 項目ごとの 良・不良・対象外、メモ（不良があるときは必須）、写真1枚、点検した人の名前
- 設備ごとの点検の間隔から次回の期限を計算。不良あり・期限切れ・まもなく期限・良好を一覧の上に数で表示
- 月ごとの記録の一覧・印刷・CSV（最後の列は「対象外の項目」。2026-12-26 の版で足した）
- 設備ごとの記録と写真を30件ずつさかのぼって見る
- 点検表は6種類入り（消火器・AED・誘導灯と非常灯・フォークリフト始業前・社用車の日常点検・そのほか）。設定ファイルで差し替え・追加
- AI（MCP）の窓口。Claude などから、設備と状態・点検が要る設備・点検の記録を読める（読むだけ。合言葉を設定したときだけ開く）

## できないこと

- 消防署へ出す点検結果報告書の様式は作らない（自主点検と報告書の作成には総務省消防庁の「消防用設備等点検アプリ」がある）
- 資格者が行う点検（消防設備士・点検資格者、フォークリフトの特定自主検査など）の代わりにはならない
- 期限のメール通知はない（一覧で見る）

## 法定点検の予定と報告は Kurage 法定点検台帳で

建築基準法第12条の定期調査・検査、受水槽、消防用設備等、自家用電気工作物、フォークリフトの特定自主検査のような、法令で周期が決まった点検の予定・記録・報告の期限は、[Kurage 法定点検台帳（建物・設備）](https://proto.exbridge.jp/khoutei/)（[kappstore](https://kappstore.exbridge.jp/app.php?id=72da437104c8ba49)）で管理できます。日常の見回りはこの Kurage 点検、法定点検はその台帳、という分け方です。

## 置き方

必要: PHP 8.1 以上・GD・PDO SQLite。データベースサーバーは不要。

1. `public/` の中身（`ktenken.php`・`lib/`・`ktenken-mascot.png`・`.htaccess`）をサーバーに置く
2. `ktenken_config.php.example` を `ktenken_config.php` という名前で同じ場所に置き、会社名と管理の合言葉を書く
3. `ktenken.php?p=manage` で設備を登録し、QRラベルを印刷して貼る

データは `ktenken_data/`（SQLite と写真）に入る。初回に `.htaccess`（外から読めない設定）を自動で置く。Apache 以外のサーバーでは `ktenken_data/`・`lib/zxing/`・`ktenken_config.php` を外から読めないようにする。

## 中身

| 場所 | 内容 |
|---|---|
| `public/ktenken.php` | 製品の本体（1ファイル） |
| `public/lib/zxing/` | QR の読み取り（khanamiryan/php-qrcode-detector-decoder・MIT / Apache-2.0） |
| `public/lib/qrcode.min.js` | QR の作成（qrcode-generator 1.4.4・MIT。表示は `lib/NOTICE.txt`） |
| `public/ktenken_mcp.php` | AI（MCP）のブリッジ。手元の PC で動かす（サーバーに置いても、ブラウザから開くと 404）。[docs/02_ai_mcp.md](docs/02_ai_mcp.md) |
| `tests/check_records.py` | 暗証が切れたときの入力の残り・「対象外」の表示・古い記録の表示の試験 |
| `demo/` | デモ（proto.exbridge.jp/ktenken/）の説明ページと設定 |
| `docs/01_setup.md` | 置き方の説明書 |
| `scripts/build_package.sh` | 配布用の zip を作る |
| `tests/make_fake_cam.py`・`tests/e2e.py`・`tests/e2e_file.py`・`tests/e2e_photo.py` | カメラ映像の代わりの動画を流す通し試験（`e2e.py ok` / `e2e.py unknown`）、カメラの映像が使えない端末の写真の入力の試験、大きな写真が縮んで正しい向きで残るかの試験 |

## デモの作り

`KT_DEMO` を true にすると、訪問者ごとに別の SQLite（見本の設備11台）を作り、2日で消す。QRラベルの URL に置き場の記号（`d=`）が付くので、パソコンで出したラベルをスマホで撮っても同じデータに入る。巡回ロボットは共通の置き場に入れる（訪問のたびにファイルを増やさない）。

## 確かめたこと・まだのこと（2026-12-08）

- 公開 URL で、スマホ幅の Chrome にカメラ映像の代わりの動画を流して、一覧 → QR を撮る → 点検表 → 保存 → 記録 → 設備の登録 → QRラベル まで通した。QR の読み取りは約0.4秒
- 別の端末（クッキーなし）でラベルの URL を開いて写真つきで保存し、元の端末の記録に出ることを確かめた
- まだ: 実物のスマホ（iPhone・Android）のカメラ、紙に印刷した QRラベル、暗い場所・汚れたラベル
