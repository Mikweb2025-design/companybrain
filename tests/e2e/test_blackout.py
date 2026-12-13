#!/usr/bin/env python3
"""End-to-end tests of the Blackout (knowledge-loss simulator) against a disposable Nextcloud container.

    python3 tests/e2e/test_blackout.py nc-brain-bo35 8861

Container with the app mounted read-only at /src/companybrain (see README.md). Synthetic users anna, ben, carla, dario, elena and invented files only.
The script copies the app into custom_apps and, when appinfo/info.xml does not list the Blackout command yet, adds it to the COPY (never to the source).
Checks: API contract, permissions (nobody sees people/files/topics that only another user sees), stale index after revocation / .nobrain / delete,
uniform 404, admin switch, CLI = API.
"""
import sys, os, json, re, http.cookiejar, urllib.request, urllib.parse, datetime
sys.path.insert(0, os.path.dirname(__file__))
from nc import NC, dump

N = NC(sys.argv[1] if len(sys.argv) > 1 else 'nc-brain-bo35', int(sys.argv[2]) if len(sys.argv) > 2 else 8861)
OK, BAD = [], []


def check(name, cond, detail=''):
    (OK if cond else BAD).append(name)
    print(('  ok   ' if cond else '  FAIL ') + name + ('' if cond else '   -> ' + str(detail)[:400]))


USERS = ('anna', 'ben', 'carla', 'dario', 'elena')
P = '/api/blackout/'
FUT = (datetime.date.today() + datetime.timedelta(days=60)).isoformat()
PAST = (datetime.date.today() - datetime.timedelta(days=400)).isoformat()


def people(u):
    st, r = N.api(u, 'GET', P + 'people')
    return r if st == 200 and isinstance(r, dict) else {'_status': st, '_raw': r}


def sim(u, pid):
    return N.api(u, 'GET', P + 'simulate?person=' + urllib.parse.quote(pid))


def ids(u):
    return [p['id'] for p in people(u).get('people', [])]


print('== setup on', N.c)
N.sh('rm -rf /var/www/html/custom_apps/companybrain; cp -a /src/companybrain /var/www/html/custom_apps/companybrain; chown -R www-data:www-data /var/www/html/custom_apps/companybrain')
N.sh("grep -q 'Command.Blackout' /var/www/html/custom_apps/companybrain/appinfo/info.xml || sed -i 's#<command>OCA.CompanyBrain.Command.Purge</command>#&<command>OCA\\\\CompanyBrain\\\\Command\\\\Blackout</command>#' /var/www/html/custom_apps/companybrain/appinfo/info.xml")
N.sh('apachectl -k graceful 2>&1; sleep 2')  # drop opcache (revalidates only every 60 s)
N.occ('app:disable', 'companybrain', check=False)
N.occ('app:enable', 'companybrain')
N.occ('config:system:set', 'ratelimit.protection.enabled', '--value=false', '--type=boolean')
N.occ('config:system:set', 'skeletondirectory', '--value=')  # no welcome files: the counts below are exact
for u in USERS:
    N.occ('user:delete', u, check=False)
for t in ('cb_access', 'cb_docs', 'cb_terms', 'cb_text', 'cb_facts'):
    N.sql('delete from oc_' + t)
N.occ('config:app:delete', 'companybrain', 'users', check=False)
N.occ('config:app:delete', 'companybrain', 'blackout_enabled', check=False)
for u in USERS:
    N.pw.pop(u, None)
    N.add_user(u)

N.put('anna', 'Projects/Rossi/rossi-vertrag.md', 'Rossi Vertrag. Wir haben beschlossen, den Vertrag mit Rossi zu verlängern. Der Vertrag läuft aus am %s. Kündigungsfrist 3 Monate. Ansprechpartner: Mia Brandt.' % FUT)
N.put('anna', 'Projects/Rossi/rossi-preis.md', 'Rossi Preis. Der Listenpreis wurde vereinbart. Frist: Preisanpassung bis %s.' % PAST)
N.put('anna', 'Projects/Rossi/rossi-lieferung.md', 'Rossi Lieferung. Lieferplan Hamburg.')
N.put('anna', 'Private/soloanna-notiz.md', 'soloannatoken Soloanna Notiz. Wir haben beschlossen, soloannadecision einzuführen.')
N.put('ben', 'Budget/budget-plan.md', 'Budget Plan 2027. budgetbentoken. Ansprechpartner: Carla Neri.')
N.put('ben', 'Budget/budget-liste.md', 'Budget Liste Kostenstellen.')
N.put('carla', 'Logistik/logistik-zoll.md', 'Logistik Zoll. logistiktoken')
N.put('carla', 'Logistik/logistik-plan.md', 'Logistik Plan Transport.')
N.put('dario', 'Dario/dario-geheim.md', 'dariosecret Dario Geheim. Wir haben beschlossen, dariodecision einzuführen. Ansprechpartner: Gustav Hellmann.')
N.put('elena', 'Elena/elena-intern.md', 'elenasecret Elena Intern.')
sh_rossi_ben = N.share('anna', 'Projects/Rossi', 0, 'ben', 1)
sh_rossi_carla = N.share('anna', 'Projects/Rossi', 0, 'carla', 1)
N.share('ben', 'Budget', 0, 'anna', 1)
N.share('carla', 'Logistik', 0, 'anna', 1)
N.share('carla', 'Logistik', 0, 'ben', 1)
N.share('elena', 'Elena', 0, 'ben', 1)
for u in USERS:
    N.index(u)

# ------------------------------------------------------------------ contract
print('== contract')
pa = people('anna')
check('people: enabled + keys', pa.get('enabled') is True and set(pa) == {'enabled', 'people', 'totals', 'truncated'}, pa)
check('people: totals keys and truncated bool', set(pa.get('totals', {})) == {'docs', 'people'} and pa['truncated'] is False, pa.get('totals'))
check('people: item keys', all(set(p) == {'id', 'name', 'docs', 'exclusive', 'exposure', 'topics'} for p in pa['people']), pa['people'])
check('people: exposure in 0..100, sorted desc', all(0 <= p['exposure'] <= 100 for p in pa['people']) and [p['exposure'] for p in pa['people']] == sorted((p['exposure'] for p in pa['people']), reverse=True))
check('people: max 60', len(pa['people']) <= 60)
check('anna sees anna, ben, carla (owners of what she can open)', {'anna', 'ben', 'carla'} <= set(ids('anna')), ids('anna'))
check('anna sees the contact person named in a file she owns', 'Mia Brandt' in [p['name'] for p in pa['people']], [p['name'] for p in pa['people']])
st, sa = sim('anna', 'anna')
check('simulate: 200 and top-level keys', st == 200 and list(sa) == ['enabled', 'person', 'summary', 'orphaned', 'thin', 'deadlines', 'decisions', 'successors', 'galaxy', 'handoverAvailable'], (st, list(sa) if isinstance(sa, dict) else sa))
sm = sa['summary']
check('summary keys/ranges', list(sm) == ['docsAffected', 'topicsOrphaned', 'topicsThin', 'deadlines', 'decisions', 'shareOfCompany', 'severity'] and 0 <= sm['shareOfCompany'] <= 1 and sm['severity'] in ('low', 'medium', 'high', 'critical'), sm)
check('anna owns 4 documents', sm['docsAffected'] == 4, sm)
check('solo topic is orphaned when anna leaves', any('soloanna' in t['topic'].lower() for t in sa['orphaned']), sa['orphaned'])
check('orphaned item shape', all(list(t) == ['topic', 'docs', 'lastTouched', 'files'] and re.match(r'^\d{4}-\d\d-\d\d$', t['lastTouched']) and len(t['files']) <= 5 and all(list(f) == ['id', 'name', 'path'] for f in t['files']) for t in sa['orphaned']), sa['orphaned'])
check('Rossi topic is thin (Mia Brandt remains)', any(t['others'] and t['others'][0]['name'] == 'Mia Brandt' for t in sa['thin']), sa['thin'])
check('upcoming deadline listed, past one dropped', [d['date'] for d in sa['deadlines']] == [FUT], sa['deadlines'])
check('decisions from her own files', len(sa['decisions']) == 3 and all(list(d) == ['text', 'date', 'file'] for d in sa['decisions']), sa['decisions'])
check('galaxy lost/weakened are file ids of the galaxy', set(sa['galaxy']) == {'lost', 'weakened'} and set(sa['galaxy']['lost']) | set(sa['galaxy']['weakened']) <= {n[0] for n in N.api('anna', 'GET', '/api/galaxy')[1]['nodes']}, sa['galaxy'])
check('handoverAvailable only for the own person', sa['handoverAvailable'] is True and sim('anna', 'ben')[1]['handoverAvailable'] is False)
check('successors: shape and not herself', all(list(s) == ['id', 'name', 'covers', 'share'] and s['id'] != 'anna' and 0 <= s['share'] <= 1 for s in sa['successors']), sa['successors'])
st, s = N.api('anna', 'GET', P + 'settings')
check('settings default on', st == 200 and s == {'enabled': True}, s)

# ------------------------------------------------------------------ permissions
print('== permissions')
everything = {u: dump([people(u)] + [sim(u, i)[1] for i in ids(u)]) for u in USERS}
check('anna never sees dario or elena (nobody shared with her)', 'dario' not in everything['anna'] and 'elena' not in everything['anna'] and 'gustav' not in everything['anna'], '')
check('anna never sees dario/elena file content', 'secret' not in everything['anna'] and 'dariodecision' not in everything['anna'])
check('carla sees neither ben nor ben\'s budget files', 'budget' not in everything['carla'] and 'ben' not in ids('carla'), ids('carla'))
check('carla does not see anna\'s private solo topic', 'soloanna' not in everything['carla'])
check('ben sees elena (shared) but not dario', 'elena' in ids('ben') and 'dario' not in everything['ben'])
check('ben does not see anna\'s private file or decision', 'soloanna' not in everything['ben'])
check('dario sees only himself', ids('dario') == ['dario'] or set(ids('dario')) <= {'dario', 'n:'} or all(i == 'dario' or i.startswith('n:') for i in ids('dario')), ids('dario'))
check('dario sees no foreign name/file', all(x not in everything['dario'] for x in ('anna', 'rossi', 'budget', 'logistik', 'elena')))
st, r = sim('ben', 'anna')
check('ben simulating anna sees only the shared Rossi files', st == 200 and r['summary']['docsAffected'] == 3 and 'soloanna' not in dump(r), r['summary'] if st == 200 else r)
for viewer, target in (('carla', 'ben'), ('carla', 'dario'), ('anna', 'dario'), ('anna', 'elena'), ('dario', 'anna'), ('ben', 'dario')):
    st, _ = sim(viewer, target)
    check('%s cannot simulate %s (404)' % (viewer, target), st == 404, st)
# the 404 body is the same for an unknown id, an invisible account and a broken id
bodies = {}
for target in ('dario', 'no-such-user-xyz', '', 'x' * 300, "anna' OR '1'='1"):
    st, raw = N.http('GET', '/index.php/apps/companybrain/api/blackout/simulate?person=' + urllib.parse.quote(target), 'ben' if target != 'dario' else 'anna', raw=True)
    bodies[target] = (st, raw)
check('invisible account, unknown id, empty, overlong and injection look identical', len(set(bodies.values())) == 1 and list(bodies.values())[0][0] == 404, bodies)
st, raw = N.http('GET', '/index.php/apps/companybrain/api/blackout/simulate', 'anna', raw=True)
check('missing person parameter: same 404', (st, raw) == list(bodies.values())[0], (st, raw))
for extra in ('&uid=dario', '&user=dario&userId=dario&owner=dario'):
    st, r = N.api('anna', 'GET', P + 'simulate?person=anna' + extra)
    check('simulate ignores uid parameters' + extra, st == 200 and 'dario' not in dump(r))
    check('people ignores uid parameters' + extra, 'dario' not in dump(N.api('anna', 'GET', P + 'people?uid=dario&user=dario')[1]))
st, _ = N.http('GET', '/index.php/apps/companybrain' + P + 'people', None, raw=True)
check('anonymous cannot call people', st in (401, 302, 303, 403), st)
st, _ = N.http('GET', '/index.php/apps/companybrain' + P + 'simulate?person=anna', None, raw=True)
check('anonymous cannot call simulate', st in (401, 302, 303, 403), st)

# ------------------------------------------------------------------ stale index: permissions change after indexing
print('== permissions removed after indexing (no re-index)')
check('before: ben sees anna', 'anna' in ids('ben'))
N.unshare('anna', sh_rossi_carla['id'])
check('share to carla revoked: anna disappears for carla at once', 'anna' not in ids('carla') and sim('carla', 'anna')[0] == 404 and 'rossi' not in dump(people('carla')), ids('carla'))
N.unshare('anna', sh_rossi_ben['id'])
check('share to ben revoked: anna and her files gone for ben at once', 'anna' not in ids('ben') and sim('ben', 'anna')[0] == 404 and 'rossi' not in dump(people('ben')), ids('ben'))
check('mia brandt (named only in the revoked file) is gone too', 'Mia Brandt' not in [p['name'] for p in people('ben').get('people', [])])
N.put('anna', 'Private/.nobrain', '')
sa2 = sim('anna', 'anna')[1]
check('.nobrain added after indexing: private topic gone at once', 'soloanna' not in dump(sa2) and sa2['summary']['docsAffected'] == 3, sa2['summary'])
N.delete('anna', 'Projects/Rossi/rossi-lieferung.md')
sa3 = sim('anna', 'anna')[1]
check('deleted file leaves the result at once', sa3['summary']['docsAffected'] == 2 and 'lieferung' not in dump(sa3), sa3['summary'])
N.delete('anna', 'Private/.nobrain')

# ------------------------------------------------------------------ admin switch
print('== admin switch')
st, r = N.api('ben', 'PUT', '/api/admin/blackout', {'enabled': False})
check('normal user cannot switch it off', st == 403, st)
st, r = N.api('admin', 'PUT', '/api/admin/blackout', {'enabled': False})
check('admin switches it off', st == 200 and r == {'enabled': False}, (st, r))
check('config value stored', N.occ('config:app:get', 'companybrain', 'blackout_enabled').strip() == '0')
for who in ('anna', 'ben'):
    check('off: people for %s = {enabled:false}' % who, N.api(who, 'GET', P + 'people')[1] == {'enabled': False})
    check('off: simulate for %s = {enabled:false}' % who, N.api(who, 'GET', P + 'simulate?person=' + who)[1] == {'enabled': False})
    check('off: settings for %s = {enabled:false}' % who, N.api(who, 'GET', P + 'settings')[1] == {'enabled': False})
check('off: CLI prints enabled:false', json.loads(N.occ('companybrain:blackout', 'anna', '--json')) == {'enabled': False})
check('off: admin settings view reports it', N.api('admin', 'GET', '/api/admin/settings')[1]['settings']['blackout_enabled'] is False)
st, r = N.http('PUT', '/index.php/apps/companybrain/admin/blackout', 'admin', {'enabled': True})
check('alias PUT /admin/blackout switches it on', st == 200 and r == {'enabled': True}, (st, r))
check('on again: data is back', people('anna').get('enabled') is True and len(people('anna')['people']) >= 3)
st, r = N.api('admin', 'POST', '/api/admin/settings', {'blackout_enabled': False})
check('POST admin/settings can also set it', st == 200 and r['settings']['blackout_enabled'] is False and N.api('anna', 'GET', P + 'people')[1] == {'enabled': False})
N.api('admin', 'PUT', '/api/admin/blackout', {'enabled': True})
check('PUT with a missing flag means off (never silently on)', N.api('admin', 'PUT', '/api/admin/blackout', {})[1] == {'enabled': False})
N.api('admin', 'PUT', '/api/admin/blackout', {'enabled': True})

# ------------------------------------------------------------------ CSRF on the admin toggle (session cookie)
jar = http.cookiejar.CookieJar()
op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
html = op.open(N.base + '/login').read().decode()
tok = re.search(r'data-requesttoken="([^"]+)"', html).group(1)
op.open(urllib.request.Request(N.base + '/login', urllib.parse.urlencode({'user': 'admin', 'password': N.pw['admin'], 'requesttoken': tok, 'timezone': 'Europe/Rome', 'timezone_offset': '1'}).encode(), {'Origin': N.base, 'Referer': N.base + '/login'}))
tok2 = re.search(r'data-requesttoken="([^"]+)"', op.open(N.base + '/index.php/apps/companybrain/').read().decode()).group(1)


def put(token):
    h = {'Content-Type': 'application/json', 'Accept': 'application/json'}
    if token:
        h['requesttoken'] = token
    try:
        return op.open(urllib.request.Request(N.base + '/index.php/apps/companybrain/api/admin/blackout', json.dumps({'enabled': False}).encode(), h, method='PUT')).status
    except urllib.error.HTTPError as e:
        return e.code


check('CSRF: PUT /api/admin/blackout without token is refused', put(None) in (412, 401, 403), put(None))
check('still on after the refused call', N.api('anna', 'GET', P + 'settings')[1] == {'enabled': True})

# ------------------------------------------------------------------ CLI
print('== CLI')
cli = json.loads(N.occ('companybrain:blackout', 'anna', '--json'))
api = people('anna')
check('CLI list = API list', cli['people'] == api['people'] and cli['totals'] == api['totals'], (cli['people'][:1], api['people'][:1]))
cli = json.loads(N.occ('companybrain:blackout', 'anna', '--person=anna', '--json'))
check('CLI simulation = API simulation', cli == sim('anna', 'anna')[1], '')
txt = N.occ('companybrain:blackout', 'anna', '--person=anna')
check('CLI text output', 'severity' in txt and 'ORPHANED' in txt, txt)
check('CLI as ben cannot see dario', 'not found' in N.occ('companybrain:blackout', 'ben', '--person=dario', check=False) and 'dario' not in N.occ('companybrain:blackout', 'ben', '--json'))
check('CLI unknown user fails', 'unknown user' in N.occ('companybrain:blackout', 'nobody-here', check=False))
check('nothing was stored: no table or app value mentions blackout results', 'blackout' not in N.sql("select name from sqlite_master where name like 'oc_cb_%'").lower() and N.occ('config:list', 'companybrain').lower().count('blackout') == 1)

print('\n%d passed, %d failed' % (len(OK), len(BAD)))
sys.exit(1 if BAD else 0)
