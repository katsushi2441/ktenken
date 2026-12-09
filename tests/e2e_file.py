#!/usr/bin/env python3
"""カメラの画面を直接出せない端末の通し試験。getUserMedia が使えないとき、写真入力（input capture）へ切り替わり、
撮った写真から設備の点検表が開くことを確かめる。画面を outputs/e2e_file_*.png に撮る。
  /usr/bin/python3 tests/e2e_file.py [URL]
カメラの無いヘッドレスの Chromium を iPhone の画面の大きさで開く（iPhone の Safari そのものではない）。"""
import asyncio, os, sys
from playwright.async_api import async_playwright
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
base = sys.argv[1] if len(sys.argv) > 1 else 'https://proto.exbridge.jp/ktenken/'
app = base + 'ktenken.php'
async def main():
    async with async_playwright() as p:
        b = await p.chromium.launch()
        ctx = await b.new_context(**p.devices['iPhone 14'])
        pg = await ctx.new_page()
        # QR の URL に付いている d=…（デモの置き場）に先に入る
        await pg.goto(app + '?e=D2shokaki2&d=0123456789abcdef'); await pg.goto(app + '?p=scan')
        await pg.wait_for_selector('#s-file:not([hidden])', timeout=20000)
        print('写真入力へ切り替え:', await pg.inner_text('#s-file h1'), '/ capture =', await pg.get_attribute('#file', 'capture'))
        await pg.screenshot(path=os.path.join(ROOT, 'outputs', 'e2e_file_1_fallback.png'))
        await pg.set_input_files('#file', os.path.join(ROOT, 'outputs', 'fake_cam_ok.png'))
        await pg.wait_for_selector('#allok', timeout=40000)
        print('開いた設備:', await pg.inner_text('h1'), '/', pg.url.split('?')[1][:30])
        print('はみ出し:', await pg.evaluate('document.documentElement.scrollWidth > window.innerWidth'))
        await pg.screenshot(path=os.path.join(ROOT, 'outputs', 'e2e_file_2_check.png'))
        await b.close()
asyncio.run(main())
