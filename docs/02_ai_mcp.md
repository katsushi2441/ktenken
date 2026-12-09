# AI（Claude など）から Kurage 点検を読む

Claude Code・Claude Desktop・Codex など、MCP に対応した AI から、設備と点検の記録を読めます。「点検を忘れている設備はどれ？」「今月、不良の付いた設備をまとめて」と聞くと、AI が Kurage 点検を調べて答えます。

AI ができるのは読むことだけです。設備の登録、点検の記録の追加・修正・削除はできません。

## サーバー側の準備

1. 合言葉を作ります。

   ```
   php -r "echo bin2hex(random_bytes(32));"
   ```

2. `ktenken_config.php` に入れます。空のままなら、窓口は閉じています。

   ```php
   define('KT_API_TOKEN', '（作った文字列）');
   ```

## 手元のパソコンの準備

`ktenken_mcp.php` を手元のパソコンに置きます（サーバーの公開フォルダには置きません）。PHP の curl が必要です。

Claude Code では次のように登録します。

```
claude mcp add ktenken \
  -e KTENKEN_URL=https://（置いた場所）/ktenken.php \
  -e KTENKEN_TOKEN=（サーバーに入れた合言葉） \
  -- php /path/to/ktenken_mcp.php
```

## AI が使える道具

| 道具 | 読めるもの |
|---|---|
| `kt_summary` | 設備の台数、状態ごとの台数、今月の点検の件数と不良ありの件数 |
| `kt_equipment` | 設備の一覧と状態（名前・種類・場所・状態で絞れる） |
| `kt_due` | 点検が要る設備（不良あり・期限切れ・未点検・まもなく期限） |
| `kt_records` | 月の点検の記録（設備・不良ありだけ、で絞れる） |

## 守られること

- 合言葉が違う呼び出しは受け付けません。同じ接続元から10分に10回間違うと、しばらく止まります。
- 点検の写真そのものは渡しません（写真があるかどうかだけ返します）。
- URL は `https://` で指定します。
