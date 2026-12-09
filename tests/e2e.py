#!/usr/bin/env python3
"""ブラウザの通し試験。スマホ幅の Chrome に、カメラ映像の代わりの動画（設備のQRラベル）を流して、
一覧 → QRを撮る → 点検表 → 保存 → 記録 までを操作し、画面を outputs/ に撮る。各画面で横のはみ出しも見る。
  /usr/bin/python3 tests/e2e.py ok|unknown [URL]
使い捨てのプロファイルで開く（共有の chrome-profile は使わない）。"""
import base64, json, os, shutil, subprocess, sys, tempfile, time, urllib.request
import websocket
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
kind = sys.argv[1] if len(sys.argv) > 1 else 'ok'
base = sys.argv[2] if len(sys.argv) > 2 else 'https://proto.exbridge.jp/ktenken/'
app = base + 'ktenken.php'
prof = tempfile.mkdtemp(prefix='ktenken-e2e-')
proc = subprocess.Popen(['google-chrome', '--headless=new', '--no-sandbox', '--hide-scrollbars', f'--user-data-dir={prof}', '--remote-debugging-port=0',
                         '--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream', f'--use-file-for-fake-video-capture={ROOT}/tests/fake_cam_{kind}.y4m',
                         'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
bad = []
try:
    for _ in range(100):
        f = os.path.join(prof, 'DevToolsActivePort')
        if os.path.exists(f): port = open(f).read().split()[0]; break
        time.sleep(0.1)
    tabs = json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
    ws = websocket.create_connection([t for t in tabs if t['type'] == 'page'][0]['webSocketDebuggerUrl'], timeout=60, suppress_origin=True)
    n = [0]
    def cmd(m, **p):
        n[0] += 1; ws.send(json.dumps({'id': n[0], 'method': m, 'params': p}))
        while True:
            r = json.loads(ws.recv())
            if r.get('id') == n[0]:
                if 'error' in r: raise SystemExit(f'CDP の命令が失敗: {m} / {r["error"]}')   # メソッド名の打ち間違いなどを黙って通さない
                return r.get('result', {})
    def js(e): return cmd('Runtime.evaluate', expression=e, returnByValue=True, awaitPromise=True).get('result', {}).get('value')
    def wait(expr, sec=40):
        t = time.time()
        while time.time() - t < sec:
            if js(expr): return True
            time.sleep(0.3)
        raise SystemExit(f'待ち切れ: {expr} / いまの画面: {js("location.href")} / {js("document.body.innerText.slice(0,300)")}')
    def go(u): cmd('Page.navigate', url=u); time.sleep(0.4); wait("document.readyState==='complete'")
    def shot(name, full=True):
        time.sleep(0.4)
        over = js('document.documentElement.scrollWidth > window.innerWidth')
        err = js("/Fatal error|Warning<\\/b>|Notice<\\/b>|Deprecated<\\/b>/.test(document.body.innerHTML)")
        if over or err: bad.append(name)
        d = cmd('Page.captureScreenshot', format='png', captureBeyondViewport=full); p = os.path.join(ROOT, 'outputs', f'e2e_{name}.png'); open(p, 'wb').write(base64.b64decode(d['data']))
        print(f'{name}: はみ出し={over} PHPエラー={err} 題名={js("document.title")}')
    cmd('Emulation.setDeviceMetricsOverride', width=390, height=844, deviceScaleFactor=2, mobile=True); cmd('Page.enable')
    go(base); shot('0_lp')
    print('  LP の robots:', js("document.querySelector('meta[name=robots]').content"), '/ 共有ボタン:', js("!!document.querySelector('.pshare [data-copy]')"))
    go(app); shot('1_home')
    before = js("Array.from(document.querySelectorAll('.nums a b')).map(function(b){return b.textContent}).join('/')"); print('  数（不良/期限切れ/まもなく/良好）:', before)
    go(app + '?p=scan'); wait("!document.getElementById('s-cam').hidden && document.getElementById('video').videoWidth>0"); time.sleep(1); shot('2_scan', False)
    js("document.getElementById('b-shot').click()")
    if kind != 'ok':
        wait("!document.getElementById('s-err').hidden"); print('  読み取りの結果:', js("document.getElementById('errmsg').textContent")); shot('3_scan_error', False)
    else:
        wait("location.search.indexOf('e=')>0 && document.readyState==='complete' && !!document.getElementById('allok')"); shot('3_check')
        print('  開いた設備:', js("document.querySelector('h1').textContent"))
        js("document.querySelector('form button.btn.big').click()"); wait("!!document.querySelector('.err')"); print('  未入力で保存:', js("document.querySelector('.err').textContent"))
        js("document.getElementById('allok').click(); document.getElementById('i2ng').checked=true; document.getElementById('who').value='試験 太郎'")
        js("document.querySelector('form button.btn.big').click()"); wait("!!document.querySelector('.err') && document.querySelector('.err').textContent.indexOf('メモ')>=0"); print('  不良でメモなし:', js("document.querySelector('.err').textContent"))
        print('  選んだ内容が残っている:', js("document.getElementById('i2ng').checked && document.getElementById('i0ok').checked"))
        js("document.getElementById('memo').value='本体の底にさびがある。交換を手配する。'; document.querySelector('form button.btn.big').click()")
        wait("!!document.querySelector('.res')"); print('  保存の結果:', js("document.querySelector('.res').innerText.replace(/\\n/g,' ')")); shot('4_saved')
        go(app); after = js("Array.from(document.querySelectorAll('.nums a b')).map(function(b){return b.textContent}).join('/')"); print('  数（保存のあと）:', after, '（前:', before, '）'); shot('5_home_after')
        go(app + '?p=records'); print('  記録の先頭行:', js("document.querySelectorAll('table tr')[1].innerText.replace(/\\s+/g,' ')")); shot('6_records')
        go(app + '?p=manage'); js("document.getElementById('name').value='コンプレッサー 工場 北側'; document.getElementById('kind').value='other'; document.getElementById('kind').onchange(); document.getElementById('place').value='工場'; document.querySelector('form button.btn').click()")
        time.sleep(0.5); wait("document.readyState==='complete' && !!document.querySelector('.ok-msg')"); print('  設備の登録:', js("document.querySelector('.ok-msg').textContent")); shot('7_manage')
        go(app + '?p=labels'); wait("document.querySelectorAll('.qrs svg').length>0"); print('  QRラベルの数:', js("document.querySelectorAll('.qrs svg').length"), '/ 1枚目のURL:', js("document.querySelector('.qrs [data-u]').dataset.u")); shot('8_labels')
        go(app + '?p=equip&id=2'); shot('9_equip')
    cmd('Emulation.setDeviceMetricsOverride', width=1280, height=900, deviceScaleFactor=1, mobile=False)
    go(app); shot('pc_home'); go(base); shot('pc_lp')
finally:
    proc.terminate(); time.sleep(0.5); shutil.rmtree(prof, ignore_errors=True)
print('問題のあった画面:', bad or 'なし')
sys.exit(1 if bad else 0)
