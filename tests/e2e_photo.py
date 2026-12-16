#!/usr/bin/env python3
"""写真の試験（2026-12-17）。スマホの写真くらいの大きな JPEG（4000×3000・EXIF の向き=6）を点検表の写真の欄に入れて保存し、
ブラウザで縮めて送られ（サーバーの upload_max_filesize を超えない）、縦向きで保存されることを確かめる。
  /usr/bin/python3 tests/e2e_photo.py [URL]   （URL はデモの形で動いている ktenken/ の場所）
使い捨てのプロファイルの headless Chromium で開く（共有の chrome-profile は使わない）。"""
import io, os, re, sys, tempfile
from PIL import Image
from playwright.sync_api import sync_playwright
base = sys.argv[1] if len(sys.argv) > 1 else 'https://proto.exbridge.jp/ktenken/'
app = base + 'ktenken.php'
tmp = tempfile.mkdtemp(prefix='ktenken-photo-')
src = os.path.join(tmp, 'big.jpg')
im = Image.effect_noise((4000, 3000), 80).convert('RGB')          # 雑音で圧縮が効かない＝大きいファイル
ex = Image.Exif(); ex[0x0112] = 6                                 # 撮ったときの向き（右に90度）
im.save(src, quality=95, exif=ex)
print('元の写真:', os.path.getsize(src) // 1024, 'KB', im.size)
bad = []
with sync_playwright() as p:
    b = p.chromium.launch(); pg = b.new_page(viewport={'width': 390, 'height': 844})
    pg.goto(app); href = pg.eval_on_selector('a[href*="p=check"], a[href*="e="]', 'a => a.href') if pg.query_selector('a[href*="e="]') else None
    if not href:
        pg.goto(app + '?p=labels'); href = pg.eval_on_selector('.qrs [data-u]', 'e => e.dataset.u')
    pg.goto(href)
    pg.click('#allok'); pg.fill('#who', '写真 試験'); pg.set_input_files('#photo', src)
    pg.click('form button.btn.big'); pg.wait_for_selector('.res, .err', timeout=30000)
    msg = pg.inner_text('.res, .err'); print('保存の結果:', ' '.join(msg.split()))
    if not pg.query_selector('.res'): bad.append('保存できない')
    pg.goto(app + '?p=records'); pg.wait_for_load_state()
    pg.goto(href.replace('p=check', 'p=check')); pg.goto(app)
    eid = re.search(r'p=equip&(?:amp;)?id=(\d+)', pg.content())
    pg.goto(app + '?p=equip&id=' + (eid.group(1) if eid else '1'))
    srcs = [i.get_attribute('src') for i in pg.query_selector_all('img.photo')]
    if not srcs: bad.append('写真が残っていない')
    else:
        r = pg.request.get(base + srcs[0].split('/')[-1] if srcs[0].startswith('ktenken') else (srcs[0] if srcs[0].startswith('http') else base.rstrip('/').rsplit('/', 1)[0] + srcs[0]))
        got = Image.open(io.BytesIO(r.body())); print('保存された写真:', len(r.body()) // 1024, 'KB', got.size)
        if not got.size[1] > got.size[0]: bad.append('縦向きになっていない')
        if max(got.size) > 1600: bad.append('縮んでいない')
    b.close()
print('問題:', bad or 'なし'); sys.exit(1 if bad else 0)
