#!/usr/bin/env python3
"""Storyline against a disposable Nextcloud container: contents, permissions with a stale index, CSRF, anonymous access, saving.
Needs the app installed and the data of storyline_demo.py (run it first; this test changes that data).
    python3 tests/e2e/test_storyline.py nc-feat 8490"""
import json, os, sys, time, urllib.error, urllib.request
sys.path.insert(0, os.path.dirname(__file__))
from nc import NC
from storyline_demo import ANNA, BEN, MIA

N = NC(sys.argv[1], int(sys.argv[2]))
for u in (ANNA, BEN, MIA):
    N.pw[u] = 'Pw-%s-Brain-9x' % u
BAD = []


def check(name, cond, detail=''):
    if not cond:
        BAD.append(name)
    print(('  ok   ' if cond else '  FAIL ') + name + ('' if cond else '   -> ' + str(detail)[:400]))


def story(u, q='Halden Steel'):
    st, r = N.api(u, 'POST', '/api/storyline', {'q': q})
    assert st == 200, (st, r)
    return r


def thread(r, label):
    return next((t for t in r['threads'] + r['singles'] if t['label'] == label), None)


r = story(ANNA)
price = thread(r, 'Price')
firm = [p for p in price['points'] if 'tentative' not in p['flags']]
steps = []
for p in firm:
    if not steps or steps[-1] != p['shown']:
        steps.append(p['shown'])
check('price 40 -> 45 -> 48', steps == [40, 45, 48], steps)
check('the asked price of 52 is only a proposal', any(p['shown'] == 52 and 'tentative' in p['flags'] for p in price['points']))
deliv = thread(r, 'Delivery date')
check('delivery moved three times, one new order', [p['delta'] for p in deliv['points']] == [0, 21, 14, 0, 21] and sum(p['fresh'] for p in deliv['points']) == 1, deliv)
check('three people, two finished quiet stretches', len(r['people']) == 3 and len([q for q in r['quiet'] if not q['open']]) == 2, r['quiet'])
check('every point and decision has a listed source', {p['doc'] for t in r['threads'] + r['singles'] for p in t['points']} | {d['doc'] for d in r['decisions']} <= {d['id'] for d in r['docs']})
blob = json.dumps(r, ensure_ascii=False)
check("Ben's private file leaves no trace for Anna", not any(w in blob for w in ('PRIVATE', 'quokka', 'Otto Wirth')) and 31 not in [p['shown'] for p in price['points']])
check('... and is there for Ben', 'quokka' in json.dumps(story(BEN)))
check('unknown topic is empty', story(ANNA, 'zzzunknown')['empty'] is True)
check('HTML in the topic is plain data', story(ANNA, '<img src=x onerror=alert(1)>')['empty'] is True)

print('== HTTP rules')
st, _ = N.http('GET', '/index.php/apps/companybrain/api/storyline?q=Halden', ANNA)
check('the topic is never accepted in a GET address', st in (404, 405), st)
req = urllib.request.Request(N.base + '/index.php/apps/companybrain/api/storyline', data=b'{"q":"Halden"}', method='POST', headers={'Content-Type': 'application/json', 'Accept': 'application/json'})
try:
    st = urllib.request.urlopen(req).status
except urllib.error.HTTPError as e:
    st = e.code
check('anonymous without token is refused', st in (401, 412), st)

print('== saving')
st, s = N.api(ANNA, 'POST', '/api/storyline/save', {'q': 'Halden Steel', 'lang': 'de', 'day': '2025-03-20'})
check('saved', st == 200 and s.get('path'), (st, s))
st, body = N.http('GET', '/remote.php/dav/files/%s/%s' % (ANNA, urllib.request.quote(s['path'].strip('/'))), ANNA, raw=True)
text = body.decode()
check('file is in the own Files, with sources', st == 200 and 'Amendment 1 Halden Steel.md' in text and '](' in text, st)
check('state of 20.03.2025: nothing written later', '48' not in text and 'Amendment 2' not in text, text[:300])
check('no foreign content in the file', 'quokka' not in text and 'PRIVATE' not in text)

print('== stale index: no re-index between the change and the question')
N.dav('PUT', MIA, 'Halden Mia/.nobrain', '')
r2 = story(ANNA)
check('.nobrain by the owner hides her folder at once', 'Mia Brandt' not in [d['ownerName'] for d in r2['docs']] and 45 not in [p['shown'] for p in thread(r2, 'Price')['points']], [d['name'] for d in r2['docs']])
check('... for the owner too', 'Amendment 1 Halden Steel.md' not in json.dumps(story(MIA)))
N.delete(MIA, 'Halden Mia/.nobrain')
check('back after the marker is removed', 45 in [p['shown'] for p in thread(story(ANNA), 'Price')['points']])
st, j = N.http('GET', '/ocs/v2.php/apps/files_sharing/api/v1/shares?format=json&path=/Halden%20Ben', BEN)
for x in j['ocs']['data']:
    N.unshare(BEN, x['id'])
r3 = story(ANNA)
check('revoked share: documents, values and decisions gone at once', 'Offer Halden' not in json.dumps(r3) and 'preferred supplier' not in json.dumps(r3) and r3['docs'][0]['day'] >= '2025-01-01', r3['docs'][0])
N.share(BEN, 'Halden Ben', 0, ANNA, 1)
print('FAILED: %s' % BAD if BAD else 'all passed')
sys.exit(1 if BAD else 0)
