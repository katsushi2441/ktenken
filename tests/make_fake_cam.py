#!/usr/bin/env python3
"""画面テスト用の、カメラ映像の代わりの動画（設備のQRラベルを撮っている絵）を作る。
  /usr/bin/python3 tests/make_fake_cam.py  → tests/fake_cam_ok.y4m（見本の設備）・fake_cam_unknown.y4m（登録のないQR）"""
import os, subprocess, qrcode
from PIL import Image
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
for name, text in (('ok', 'https://proto.exbridge.jp/ktenken/ktenken.php?e=D2shokaki2&d=0123456789abcdef'), ('unknown', 'https://example.com/?e=ZZZZnotexist')):
    q = qrcode.QRCode(error_correction=qrcode.constants.ERROR_CORRECT_M, box_size=10, border=4); q.add_data(text); q.make(fit=True)
    qr = q.make_image().convert('RGB').resize((420, 420), Image.NEAREST).rotate(6, expand=True, fillcolor=(200, 196, 188))
    im = Image.new('RGB', (1280, 720), (200, 196, 188)); im.paste(qr, ((1280 - qr.width) // 2, (720 - qr.height) // 2))
    png = os.path.join(ROOT, 'outputs', f'fake_cam_{name}.png'); im.save(png)
    subprocess.run(['ffmpeg', '-y', '-loglevel', 'error', '-loop', '1', '-i', png, '-t', '1', '-r', '10', '-pix_fmt', 'yuv420p', os.path.join(ROOT, 'tests', f'fake_cam_{name}.y4m')], check=True)
    print(name, text)
