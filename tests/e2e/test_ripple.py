#!/usr/bin/env python3
"""Ripple against a disposable Nextcloud container: statuses, two users with different rights, stale index, saving.
Run storyline_demo.py first; this adds a few documents and changes shares.
    python3 tests/e2e/test_ripple.py nc-feat 8490"""
import calendar, json, os, sys, time, urllib.request
sys.path.insert(0, os.path.dirname(__file__))
from nc import NC
from storyline_demo import ANNA, BEN, MIA

N = NC(sys.argv[1], int(sys.argv[2]))
for u in (ANNA, BEN, MIA):
    N.pw[u] = 'Pw-%s-Brain-9x' % u
BAD = []
EXTRA = [(ANNA, '2025-09-02', 'Price list 2025.md', '# Price list 2025\n\n## Halden Steel\nThe price is 45 €/t.\nFor spot loads we charge 45 € per tonne.\n'),
         (ANNA, '2026-05-12', 'Quote template Halden Steel.md', '# Quote template Halden Steel\n\nThe price is 48 €/t. The notice period is 6 months.\n'),
         (MIA, '2026-01-15', 'Onboarding Halden Steel.md', '# Onboarding Halden Steel\n\nThe price is 45 €/t. The notice period is 6 months. Payment terms: 30 days net.\n')]


def check(name, cond, detail=''):
    if not cond:
        BAD.append(name)
    print(('  ok   ' if cond else '  FAIL ') + name + ('' if cond else '   -> ' + str(detail)[:400]))


def wave(u, pick='', to='', q='Halden Steel'):
    st, r = N.api(u, 'POST', '/api/ripple', {'q': q, 'pick': pick, 'to': to, 'lang': 'en'})
    assert st == 200, (st, r)
    return r


def status(r):
    return {d['name']: d['status'] for d in r['ripple']['docs']}


for u, d, name, text in EXTRA:
    ts = calendar.timegm(time.strptime(d + ' 10:00', '%Y-%m-%d %H:%M'))
    N.dav('PUT', u, 'Halden %s/%s' % ({ANNA: 'Anna', MIA: 'Mia'}[u], name), text, {'X-OC-Mtime': str(ts)})
for u in (ANNA, BEN, MIA):
    N.index(u)

r = wave(ANNA)
price = next(c for c in r['choices'] if c['label'] == 'Price')
r = wave(ANNA, price['id'], '52')
s = status(r)
check('current 48, typed 52', r['ripple']['current'].startswith('48') and r['ripple']['target'].startswith('52') and not r['ripple']['audit'], r['ripple'])
check('template with 48 has to change', s.get('Quote template Halden Steel.md') == 'change', s)
check('price list with 45 is an older figure', s.get('Price list 2025.md') == 'stale', s)
check('minutes are records', s.get('Minutes Halden Steel 2026-03-17.md') == 'record', s)
check('the sentence without the word price is found', any(h['fig'] == '45 €' and h['status'] == 'check' for d in r['ripple']['docs'] if d['name'] == 'Price list 2025.md' for h in d['hits']))
check("Ben's private file leaves no trace for Anna", not any(w in json.dumps(r, ensure_ascii=False) for w in ('PRIVATE', 'quokka', 'Otto Wirth', '31 €')))
rb = wave(BEN, '', '52')
check('Ben sees his private file', any('PRIVATE' in d['name'] for d in rb['ripple']['docs']) or '31' in json.dumps(rb['choices']), rb['choices'])
check('Ben does not see Anna\'s files', not any(n in status(rb) for n in ('Price list 2025.md', 'Quote template Halden Steel.md', 'Restart Halden Steel.md')), status(rb))
check('unknown topic is empty', wave(ANNA, q='zzzunknown')['empty'] is True)
check('foreign / nonsense choice falls back', wave(ANNA, 'ffffffffff')['pick'] != 'ffffffffff')

st, _ = N.http('GET', '/index.php/apps/companybrain/api/ripple?q=Halden', ANNA)
check('never in a GET address', st in (404, 405), st)
st, sv = N.api(ANNA, 'POST', '/api/ripple/save', {'q': 'Halden Steel', 'pick': price['id'], 'to': '52', 'lang': 'de', 'done': [r['ripple']['docs'][0]['id'], 999999]})
check('saved', st == 200 and sv.get('path'), (st, sv))
st, body = N.http('GET', '/remote.php/dav/files/%s/%s' % (ANNA, urllib.request.quote(sv['path'].strip('/'))), ANNA, raw=True)
text = body.decode()
check('checklist in own Files with one tick', st == 200 and text.count('- [x] ') == 1 and 'Dominoeffekt' in text and 'quokka' not in text, text[:300])
N.index(ANNA)
r2 = wave(ANNA, price['id'], '52')
check('the saved checklist is not a source', not any('Dominoeffekt' in n for n in status(r2)), status(r2))

print('== stale index')
N.dav('PUT', MIA, 'Halden Mia/.nobrain', '')
r3 = wave(ANNA, price['id'], '52')
check('.nobrain hides at once', 'Onboarding Halden Steel.md' not in status(r3), status(r3))
N.delete(MIA, 'Halden Mia/.nobrain')
st, j = N.http('GET', '/ocs/v2.php/apps/files_sharing/api/v1/shares?format=json&path=/Halden%20Ben', BEN)
for x in j['ocs']['data']:
    N.unshare(BEN, x['id'])
r4 = wave(ANNA, price['id'], '52')
check('revoked share gone at once', 'Offer Halden Steel 2024-03-05.md' not in status(r4), status(r4))
N.share(BEN, 'Halden Ben', 0, ANNA, 1)
for f in ('Company Brain',):
    N.delete(ANNA, f)
N.index(ANNA)
print('FAILED: %s' % BAD if BAD else 'all passed')
sys.exit(1 if BAD else 0)
