#!/usr/bin/env python3
"""X-Ray against a disposable Nextcloud container: verdicts, two users with different rights, stale index, CSRF.
Run storyline_demo.py first.
    python3 tests/e2e/test_xray.py nc-feat 8490"""
import json, os, sys
sys.path.insert(0, os.path.dirname(__file__))
from nc import NC
from storyline_demo import ANNA, BEN, MIA

N = NC(sys.argv[1], int(sys.argv[2]))
for u in (ANNA, BEN, MIA):
    N.pw[u] = 'Pw-%s-Brain-9x' % u
BAD = []
DRAFT = """# Offer 2027 for Halden Steel

Dear Ms Berg,

thank you for the good year together. For 2027 we offer the following.

The price is 45 €/t. The discount is 3 % for orders above ten truckloads.
The notice period is 3 months. Payment terms: 30 days net.
The warranty is 24 months. The delivery date is 2026-09-04.

Kind regards
Anna Weber
"""


def check(name, cond, detail=''):
    if not cond:
        BAD.append(name)
    print(('  ok   ' if cond else '  FAIL ') + name + ('' if cond else '   -> ' + str(detail)[:500]))


def scan(u, text=DRAFT, file=0, topic='', lang='en'):
    st, r = N.api(u, 'POST', '/api/xray', {'text': text, 'file': file, 'topic': topic, 'lang': lang})
    return (st, r)


def by(r):
    return {f['label'].lower() + ' ' + f['fig']: f['status'] for f in r['findings']}


st, r = scan(ANNA)
check('scan', st == 200 and r['state'] == 'ok', (st, r))
check('topic found in the draft', r['topic'] == 'Halden Steel', r['topics'])
s = by(r)
print('      ', s)
check('old price', s.get('price 45 €') == 'old', s)
check('old notice period', s.get('notice period 3 months') == 'old', s)
check('old payment terms', s.get('payment terms 30 days') == 'old', s)
check('warranty confirmed', s.get('warranty 24 months') == 'ok', s)
check('discount confirmed', s.get('discount 3 %') == 'ok', s)
check('segments rebuild the draft', ''.join(x[0] for x in r['segments']).split() == DRAFT.split())
check("Ben's private file leaves no trace for Anna", not any(w in json.dumps(r, ensure_ascii=False) for w in ('PRIVATE', 'quokka', 'Otto Wirth', '31 €')))

st, f = N.api(ANNA, 'POST', '/api/xray/files', {'q': ''})
check('file list', st == 200 and f['files'] and not any('PRIVATE' in x['name'] for x in f['files']), (st, f))
st, fb = N.api(BEN, 'POST', '/api/xray/files', {'q': 'private'})
check('Ben finds his own', st == 200 and len(fb['files']) == 1, fb)
pid = fb['files'][0]['id']
st, x = scan(ANNA, '', pid)
check("Anna cannot scan Ben's file", st == 404 and 'quokka' not in json.dumps(x), (st, x))
st, x = scan(ANNA, '', 99999999)
check('nonexistent file: same answer', st == 404, st)
st, x = scan(BEN, '', pid)
check('Ben scans his file', st == 200 and x['file']['name'].startswith('PRIVATE'), (st, x))

st, _ = N.http('GET', '/index.php/apps/companybrain/api/xray?text=Halden', ANNA)
check('never in a GET address', st in (404, 405), st)
st, _ = N.http('POST', '/index.php/apps/companybrain/api/xray', None, {'text': DRAFT})
check('needs a login', st in (401, 403, 412), st)
# a browser session without the request token must be refused
import base64, urllib.request, http.cookiejar
jar = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
req = urllib.request.Request(N.base + '/index.php/apps/companybrain/', headers={'Authorization': 'Basic ' + base64.b64encode(('%s:%s' % (ANNA, N.pw[ANNA])).encode()).decode()})
jar.open(req, timeout=60).read()
try:
    code = jar.open(urllib.request.Request(N.base + '/index.php/apps/companybrain/api/xray', data=b'{"text":"x"}', method='POST', headers={'Content-Type': 'application/json'}), timeout=60).status
except urllib.error.HTTPError as e:
    code = e.code
check('cookie without CSRF token refused', code in (401, 412), code)
check('no figures', scan(ANNA, 'Hello Halden Steel')[1]['state'] == 'nofigures')
check('unknown customer', scan(ANNA, 'The price is 5 €.', topic='zzzunknown')[1]['state'] == 'notopic')

print('== stale index')
st, j = N.http('GET', '/ocs/v2.php/apps/files_sharing/api/v1/shares?format=json&path=/Halden%20Ben', BEN)
for x in j['ocs']['data']:
    N.unshare(BEN, x['id'])
r2 = scan(ANNA)[1]
check('revoked share gone at once', 'Offer Halden Steel 2024' not in json.dumps(r2) and 'Frame contract' not in json.dumps(r2), by(r2))
N.share(BEN, 'Halden Ben', 0, ANNA, 1)
print('FAILED: %s' % BAD if BAD else 'all passed')
sys.exit(1 if BAD else 0)
