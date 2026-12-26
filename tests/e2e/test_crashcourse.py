#!/usr/bin/env python3
"""Crash Course against a disposable Nextcloud container: the path, two users with different rights, stale index, saved plan, CSRF.
Run storyline_demo.py first.
    python3 tests/e2e/test_crashcourse.py nc-feat 8490"""
import json, os, sys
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
    print(('  ok   ' if cond else '  FAIL ') + name + ('' if cond else '   -> ' + str(detail)[:600]))


def course(u, q='Halden Steel', lang='en'):
    return N.api(u, 'POST', '/api/crashcourse', {'q': q, 'lang': lang})


st, r = course(ANNA)
check('course', st == 200 and not r['empty'] and r['steps'], (st, r))
names = {d['id']: d['name'] for d in r['docs']}
for s in r['steps']:
    print('       %-48s learn %d' % (names[s['id']], len(s['learn'])))
print('       docs %d, steps %d, skip %s' % (len(r['docs']), len(r['steps']), [names[x['id']] for x in r['skip']]))
check('fewer steps than documents', len(r['steps']) < len(r['docs']))
check('every item is covered once', sorted(i for s in r['steps'] for i in s['learn']) == list(range(len(r['items']))))
check('every learned point has its sentence', all(s['quotes'].get(str(i)) for s in r['steps'] for i in s['learn']))
check('current price applies', any(i['kind'] == 'value' and i['value'].startswith('48 ') and i['label'].lower() == 'price' for i in r['items']), r['items'])
check('reading all beats nothing', sum(x[1] for x in r['newest']) == r['weight'], (r['newest'], r['weight']))
check("Ben's private file leaves no trace for Anna", not any(w in json.dumps(r, ensure_ascii=False) for w in ('PRIVATE', 'quokka', 'Otto Wirth', '31 €')))
st, b = course(BEN)
check('Ben sees his own private figure', st == 200 and any(i['value'].startswith('31 ') for i in b['items']), (st, b))
check('unknown topic is empty', course(ANNA, 'zzzunknown')[1]['reason'] == 'docs')
check('blank topic is empty', course(ANNA, '  ')[1]['empty'] is True)

st, s = N.api(ANNA, 'POST', '/api/crashcourse/save', {'q': 'Halden Steel', 'lang': 'de', 'minutes': 0, 'done': [r['steps'][0]['id'], 99999999]})
check('plan saved', st == 200 and s.get('url'), (st, s))
path = s.get('path', '')
md = N.http('GET', '/remote.php/dav/files/%s/%s' % (ANNA, __import__('urllib.parse').parse.quote(path.strip('/'))), ANNA, raw=True)[1].decode()
check('saved file has ticks and no foreign data', md.count('- [x] ') == 1 and 'quokka' not in md and 'Schnelleinstieg' in md, md[:600])
N.occ('companybrain:index', ANNA)
check('saved plan is not a source', not any('Schnelleinstieg' in d['name'] for d in course(ANNA)[1]['docs']))
N.delete(ANNA, path)

st, _ = N.http('GET', '/index.php/apps/companybrain/api/crashcourse?q=Halden', ANNA)
check('never in a GET address', st in (404, 405), st)
st, _ = N.http('POST', '/index.php/apps/companybrain/api/crashcourse', None, {'q': 'Halden'})
check('needs a login', st in (401, 403, 412), st)
import base64, urllib.request, urllib.error, http.cookiejar
jar = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
jar.open(urllib.request.Request(N.base + '/index.php/apps/companybrain/', headers={'Authorization': 'Basic ' + base64.b64encode(('%s:%s' % (ANNA, N.pw[ANNA])).encode()).decode()}), timeout=60).read()
for p in ('/api/crashcourse', '/api/crashcourse/save'):
    try:
        code = jar.open(urllib.request.Request(N.base + '/index.php/apps/companybrain' + p, data=b'{"q":"Halden"}', method='POST', headers={'Content-Type': 'application/json'}), timeout=60).status
    except urllib.error.HTTPError as e:
        code = e.code
    check('cookie without CSRF token refused ' + p, code in (401, 412), code)

print('== stale index')
st, j = N.http('GET', '/ocs/v2.php/apps/files_sharing/api/v1/shares?format=json&path=/Halden%20Ben', BEN)
for x in j['ocs']['data']:
    N.unshare(BEN, x['id'])
r2 = course(ANNA)[1]
check('revoked share gone at once', 'Offer Halden Steel 2024' not in json.dumps(r2) and 'Frame contract' not in json.dumps(r2))
N.share(BEN, 'Halden Ben', 0, ANNA, 1)
print('FAILED: %s' % BAD if BAD else 'all passed')
sys.exit(1 if BAD else 0)
