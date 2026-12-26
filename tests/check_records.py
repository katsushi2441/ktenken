#!/usr/bin/env python3
"""暗証が切れたときの入力の残り・「対象外」の表示・31件目より前の記録の試験。使い方: python3 tests/check_records.py
public の写しを一時のフォルダに作り、架空の設備で動かす（本物の設定とデータには触らない）。"""
import json, re, shutil, sqlite3, subprocess, sys, time, requests
from pathlib import Path
import socket, tempfile
T = tempfile.TemporaryDirectory(); D = Path(T.name) / 'public'
shutil.copytree(Path(__file__).resolve().parent.parent / 'public', D, ignore=shutil.ignore_patterns('ktenken_data', 'ktenken_config.php'))
with socket.socket() as _s: _s.bind(('127.0.0.1', 0)); P = _s.getsockname()[1]
(D / 'ktenken_config.php').write_text("<?php\ndefine('KT_ADMIN_PASS','lab-admin'); define('KT_INSPECT_PIN','2468'); define('KT_API_TOKEN','lab-token');\n")
U = f'http://127.0.0.1:{P}/ktenken.php'; ng = 0
def ok(n, c):
    global ng; ng += not c; print('OK' if c else 'NG', n)
sv = subprocess.Popen(['php', '-S', f'127.0.0.1:{P}', '-t', str(D)], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
try:
    time.sleep(1); csrf = lambda t: re.search(r'name="csrf" value="(\w+)"', t).group(1)
    a = requests.Session(); a.post(U + '?p=manage', data={'pass': 'lab-admin'})
    a.post(U + '?p=manage', data={'csrf': csrf(a.get(U + '?p=manage').text), 'act': 'add', 'name': '試験機', 'kind': 'other', 'days': 1, 'place': 'x'})
    db = sqlite3.connect(D / 'ktenken_data/ktenken.sqlite'); i, tok = db.execute('select id,token from equipment').fetchone(); C = U + '?p=check&e=' + tok
    n = lambda: db.execute('select count(*) from records').fetchone()[0]
    s = requests.Session(); r = s.post(C, data={'csrf': 'x', 'i[0]': 'ok', 'i[1]': 'ng', 'i[2]': 'na', 'memo': '音がする<b>', 'who': '田中'})
    ok('印が消えたあとの保存は「暗証が違います」と言わない', '暗証が違います' not in r.text and n() == 0)
    m = re.search(r'name="keep" value="([^"]*)"', r.text); import html
    k = html.unescape(m.group(1)) if m else ''
    r = s.post(C, data={'pin': '0000', 'keep': k}); ok('違う暗証では入れない・内容は残る', '暗証が違います' in r.text and 'name="keep"' in r.text)
    r = s.post(C, data={'pin': '2468', 'keep': k})
    ok('暗証のあと選んだ内容が戻る', all(x in r.text for x in ('value="ng" checked', 'value="na" checked', '音がする&lt;b&gt;', 'value="田中"')) and n() == 0)
    r = s.post(C, data={'csrf': csrf(r.text), 'i[0]': 'ok', 'i[1]': 'ng', 'i[2]': 'na', 'memo': '音がする', 'who': '田中'}); ok('保存できる', '不良あり' in r.text and n() == 1)
    ok('暗証なしの人は一覧を見られない', '点検する人の暗証' in requests.get(U).text)
    NA = '周り：物が置かれていない'
    ok('対象外が月の一覧に出る', '対象外: ' + NA in a.get(U + '?p=records').text)
    ok('対象外が設備の画面に出る', '対象外: ' + NA in a.get(U + f'?p=equip&id={i}').text)
    ok('対象外が CSV の最後の列に出る', a.get(U + '?p=csv').text.strip().splitlines()[1].endswith(NA))
    j = requests.post(U + '?api=mcp', json={'cmd': 'records'}, headers={'X-KTENKEN-Token': 'lab-token'}).json(); ok('対象外が AI の窓口に出る', j['result'][0].get('na_items') == [NA])
    for d in range(1, 41): db.execute("insert into records(equipment_id,at,inspector,result,items,memo) values(?,?,'佐藤','ok','[\"ok\",\"ok\",\"ok\"]',?)", (i, time.strftime('%Y-%m-%d 08:00:00', time.localtime(time.time() - 86400 * d)), f'm{d:02d}'))
    db.commit(); p0 = a.get(U + f'?p=equip&id={i}').text; p1 = a.get(U + f'?p=equip&id={i}&pg=1').text
    ok('30件より前の記録が次の画面で見られる', 'm29' in p0 and 'm30' not in p0 and '前の30件' in p0 and 'm30' in p1 and 'm40' in p1 and '前の30件' not in p1)
finally:
    sv.terminate(); sv.wait()
print('すべて OK' if not ng else f'NG {ng}'); sys.exit(bool(ng))
