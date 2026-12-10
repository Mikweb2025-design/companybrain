#!/usr/bin/env python3
"""End-to-end authorization tests for Company Brain against a disposable Nextcloud container.

    python3 tests/e2e/test_authz.py nc-brain35 8851

The container must have the app code mounted at /src/companybrain (read-only); the script copies it into custom_apps.
It creates users alice, bob, carol, dave, eve and a group "team", shares files in many ways and asserts that no view
(ask, who-knows, decisions, deadlines, checks, galaxy, handover, CLI) ever shows a user anything he cannot open.
"""
import sys, os, json, http.cookiejar, urllib.request, urllib.parse, re
sys.path.insert(0, os.path.dirname(__file__))
from nc import NC, dump

N = NC(sys.argv[1] if len(sys.argv) > 1 else 'nc-brain35', int(sys.argv[2]) if len(sys.argv) > 2 else 8851)
OK, BAD = [], []


def check(name, cond, detail=''):
    (OK if cond else BAD).append(name)
    print(('  ok   ' if cond else '  FAIL ') + name + ('' if cond else '   -> ' + str(detail)[:300]))


VIEWS = [('POST', '/api/ask'), ('GET', '/api/decisions'), ('GET', '/api/checks'), ('GET', '/api/galaxy'), ('GET', '/api/handover')]


def everything(user, queries):
    """All text any endpoint returns to $user (lower-cased JSON)."""
    out = []
    for q in queries:
        r = N.ask(user, q)[1]
        if isinstance(r, dict):
            r = {k: v for k, v in r.items() if k not in ('q', 'terms')}  # the question itself is echoed back
        out.append(dump(r))
    out.append(dump(N.api(user, 'GET', '/api/decisions')[1]))
    out.append(dump(N.api(user, 'GET', '/api/decisions?q=beschlossen')[1]))
    out.append(dump(N.api(user, 'GET', '/api/checks')[1]))
    out.append(dump(N.api(user, 'GET', '/api/galaxy')[1]))
    out.append(dump(N.api(user, 'GET', '/api/handover?lang=en')[1]))
    out.append(dump(N.api(user, 'GET', '/api/status')[1]))
    return '\n'.join(out)


def sees(user, token, queries=None):
    return token.lower() in everything(user, queries or [token])


# --------------------------------------------------------------------------- setup
print('== setup on', N.c)
N.sh('rm -rf /var/www/html/custom_apps/companybrain; cp -a /src/companybrain /var/www/html/custom_apps/companybrain; chown -R www-data:www-data /var/www/html/custom_apps/companybrain')
N.occ('app:enable', 'companybrain')
N.occ('config:system:set', 'ratelimit.protection.enabled', '--value=false', '--type=boolean')
for u in ('alice', 'bob', 'carol', 'dave', 'eve'):  # clean slate (the script is repeatable)
    N.occ('user:delete', u, check=False)
for t in ('cb_access', 'cb_docs', 'cb_terms', 'cb_text', 'cb_facts'):
    N.sql('delete from oc_' + t)
N.occ('config:app:delete', 'companybrain', 'users', check=False)
N.occ('group:delete', 'team', check=False)
for u in ('alice', 'bob', 'carol', 'dave', 'eve'):
    N.pw.pop(u, None)
    N.add_user(u)
N.occ('group:add', 'team', check=False)
N.occ('group:adduser', 'team', 'carol', check=False)
N.occ('group:adduser', 'team', 'eve', check=False)

DECIDE = 'Wir haben beschlossen, %s einzuführen. Der Vertrag läuft aus am 2027-03-01. '
N.put('alice', 'Projects/Rossi/contract.md', 'Der Listenpreis beträgt 1200 EUR. rossitoken. Wir haben beschlossen, den Vertrag mit Rossi zu verlängern. Kündigungsfrist: 3 Monate. Der Vertrag läuft aus am 2027-02-15. Ansprechpartner: Ben Keller.')
N.put('alice', 'Private/quokkadiary.md', 'quokkadiary ' + DECIDE % 'quokkadecision')
N.put('alice', 'Shared/zebraplan.md', 'zebraplan ' + DECIDE % 'zebrabeschluss' + 'Der Preis beträgt 900 EUR.')
N.put('alice', 'Shared/mooseMove.md', 'moosetoken ' + DECIDE % 'moosedecision')
N.put('alice', 'Shared/herondelete.md', 'herontoken ' + DECIDE % 'herondecision')
N.put('alice', 'Team/giraffenotes.md', 'giraffeteam ' + DECIDE % 'giraffedecision')
N.put('alice', 'Link/otterlinked.md', 'otterlink ' + DECIDE % 'otterdecision')
N.put('alice', 'NB/nobrainfile.md', 'nobrainword ' + DECIDE % 'nobraindecision')
N.put('alice', 'NB/.nobrain', '')
N.put('alice', 'Outer/.nobrain', '')
N.put('alice', 'Outer/Inner/deepfile.md', 'deepouter ' + DECIDE % 'deepdecision')
N.put('alice', 'Single/singlefile.md', 'singlefile ' + DECIDE % 'singledecision')
N.put('alice', 'NoDl/nodlfile.md', 'nodownloadtoken ' + DECIDE % 'nodldecision')
N.put('alice', 'Later/laterfile.md', 'latertoken ' + DECIDE % 'laterdecision')
N.put('bob', 'bobfile.md', 'bobtoken ' + DECIDE % 'bobdecision')
N.put('dave', 'davefile.md', 'davetoken ' + DECIDE % 'davedecision')

sh_shared = N.share('alice', 'Shared', 0, 'bob', 1)
sh_team = N.share('alice', 'Team', 1, 'team', 1)
sh_link = N.share('alice', 'Link', 3, None, 1)
sh_inner = N.share('alice', 'Outer/Inner', 0, 'bob', 1)
sh_single = N.share('alice', 'Single/singlefile.md', 0, 'carol', 1)
sh_nodl = N.share('alice', 'NoDl', 0, 'bob', 1, attrs=[{'scope': 'permissions', 'key': 'download', 'value': False}])
sh_later = N.share('alice', 'Later', 0, 'bob', 1)
sh_edit = N.share('alice', 'Shared', 0, 'eve', 15)  # edit share to eve (never opens the app until later)

# who opened the app: alice, bob, carol. dave and eve never do.
for u in ('alice', 'bob', 'carol'):
    N.index(u)
users_idx = json.loads(N.occ('config:app:get', 'companybrain', 'users'))
check('only users who opened the app are indexed', sorted(users_idx) == ['alice', 'bob', 'carol'], users_idx)
rows = N.sql("select distinct uid from oc_cb_access")
check('cb_access has no rows for dave/eve (never opened the app)', 'dave' not in rows and 'eve' not in rows, rows)
check('dave\'s private file is not in the index', 'davefile' not in N.sql("select name from oc_cb_docs"))

# --------------------------------------------------------------------------- baseline visibility
print('== baseline visibility')
Q = ['zebraplan', 'quokkadiary', 'rossitoken', 'giraffeteam', 'otterlink', 'nobrainword', 'deepouter', 'singlefile', 'nodownloadtoken', 'moosetoken', 'herontoken', 'latertoken', 'bobtoken', 'davetoken', 'Listenpreis Rossi', 'Ansprechpartner Ben Keller']
bob = everything('bob', Q)
check('bob sees the read-only shared folder', 'zebraplan' in bob)
check('bob sees his own file', 'bobtoken' in bob)
for t in ('quokkadiary', 'quokkadecision', 'rossitoken', 'giraffeteam', 'otterlink', 'otterdecision', 'nobrainword', 'nobraindecision', 'singlefile', 'davetoken', 'davedecision', 'ben keller'):
    check('bob does NOT see ' + t, t not in bob)
check('public link share does not index anything for strangers', 'otterlink' not in bob)
check('.nobrain folder is skipped', 'nobrainword' not in everything('alice', ['nobrainword']))
check('folder below a .nobrain parent, shared to bob, is skipped', 'deepouter' not in bob and 'deepdecision' not in bob, 'deepouter')
check('share with "download disabled" is not indexed/shown', 'nodownloadtoken' not in bob and 'nodldecision' not in bob)
carol = everything('carol', Q)
check('carol sees the group share', 'giraffeteam' in carol)
check('carol sees a directly shared single file', 'singlefile' in carol)
for t in ('zebraplan', 'quokkadiary', 'rossitoken', 'bobtoken', 'otterlink', 'davetoken'):
    check('carol does NOT see ' + t, t not in carol)
alice = everything('alice', Q)
check('alice sees her own private file', 'quokkadiary' in alice and 'rossitoken' in alice)
check('alice does not see bob/dave files', 'bobtoken' not in alice and 'davetoken' not in alice)
# the galaxy must not carry other users' folder/file names or terms
gb = dump(N.api('bob', 'GET', '/api/galaxy')[1])
for t in ('quokka', 'rossi', 'giraffe', 'otter', 'private', 'projects', 'nobrain'):
    check('bob galaxy has no "%s"' % t, t not in gb, gb[:200])
gc = dump(N.api('carol', 'GET', '/api/galaxy')[1])
for t in ('zebra', 'quokka', 'rossi', 'bobfile'):
    check('carol galaxy has no "%s"' % t, t not in gc)
# owner-of-a-parent-folder path tokens must not leak into terms of the recipient
check('parent folder names of a shared sub-folder do not leak (path tokens)', 'outer' not in gb and 'projects' not in gb)

# --------------------------------------------------------------------------- revocation WITHOUT re-index
print('== stale index after the access is revoked (no re-index in between)')
check('bob reads zebra before revoke', 'zebraplan' in everything('bob', ['zebraplan']))
N.unshare('alice', sh_shared['id'])
after = everything('bob', ['zebraplan', 'moosetoken', 'herontoken', 'Listenpreis', 'Preis'])
for t in ('zebraplan', 'zebrabeschluss', 'moosetoken', 'moosedecision', 'herontoken', 'zebra'):
    check('share revoked: bob no longer sees ' + t + ' (any view, stale index)', t not in after, t)
check('share revoked: handover of bob has no shared file names', 'zebraplan' not in dump(N.api('bob', 'GET', '/api/handover?lang=en')[1]))
cli = N.occ('companybrain:ask', 'bob', 'zebraplan')
check('share revoked: CLI ask shows nothing', 'zebraplan' not in cli, cli)

# file moved out of a (still shared) folder, deleted file, group membership removed, unshared single file, expired
sh_shared2 = N.share('alice', 'Shared', 0, 'bob', 1)
N.index('bob')
check('re-share: bob sees zebra again after re-index', 'zebraplan' in everything('bob', ['zebraplan']))
check('re-share: bob sees moose before move', 'moosetoken' in everything('bob', ['moosetoken']))
N.move('alice', 'Shared/mooseMove.md', 'Private/mooseMove.md')
check('file moved out of the shared folder disappears immediately', 'moosetoken' not in everything('bob', ['moosetoken']) and 'moosedecision' not in everything('bob', ['moosetoken']))
N.delete('alice', 'Shared/herondelete.md')
check('file deleted (trash) disappears immediately', 'herontoken' not in everything('bob', ['herontoken']) and 'herondecision' not in everything('bob', ['herontoken']))
check('deleted file text removed from index at once (NodeDeleted listener)', 'herondelete' not in N.sql("select name from oc_cb_docs"), N.sql("select name from oc_cb_docs"))
N.occ('group:removeuser', 'team', 'carol')
check('group membership removed: carol loses the group share at once', 'giraffeteam' not in everything('carol', ['giraffeteam']) and 'giraffedecision' not in everything('carol', ['giraffeteam']))
N.occ('group:adduser', 'team', 'carol')
N.unshare('alice', sh_single['id'])
check('single-file share removed: carol loses it at once', 'singlefile' not in everything('carol', ['singlefile']))

# .nobrain added AFTER indexing: purge on next index, and never shown meanwhile
N.index('bob')
check('bob sees "Later" before .nobrain', 'latertoken' in everything('bob', ['latertoken']))
N.put('alice', 'Later/.nobrain', '')
check('.nobrain added later: hidden at once for bob (stale index)', 'latertoken' not in everything('bob', ['latertoken']), 'latertoken')
N.index('alice'); N.index('bob')
check('.nobrain added later: purged from the index', 'laterfile' not in N.sql("select name from oc_cb_docs"), N.sql("select name from oc_cb_docs"))
check('.nobrain added later: facts purged', 'laterdecision' not in N.sql("select body from oc_cb_facts"))
check('.nobrain added later: text purged', 'latertoken' not in N.sql("select body from oc_cb_text"))
check('.nobrain added later: terms purged', 'latertoken' not in N.sql("select term from oc_cb_terms"))

# --------------------------------------------------------------------------- never-opened user opens the app later
print('== a user who opens the app later')
N.index('eve')
ev = everything('eve', ['zebraplan', 'giraffeteam', 'quokkadiary'])
check('eve (edit share, group) sees what she can open', 'zebraplan' in ev and 'giraffeteam' in ev)
check('eve does not see alice private', 'quokkadiary' not in ev)

# --------------------------------------------------------------------------- cross-user attempts on every endpoint
print('== cross-user attempts')
for extra in ('?uid=alice', '?user=alice&userId=alice&owner=alice'):
    r = dump(N.api('bob', 'GET', '/api/decisions' + extra)[1]); check('decisions' + extra + ' ignores uid', 'quokka' not in r and 'rossi' not in r)
    r = dump(N.api('bob', 'GET', '/api/galaxy' + extra)[1]); check('galaxy' + extra + ' ignores uid', 'quokka' not in r and 'rossi' not in r)
    r = dump(N.api('bob', 'GET', '/api/checks' + extra)[1]); check('checks' + extra + ' ignores uid', 'quokka' not in r)
    r = dump(N.api('bob', 'GET', '/api/handover' + extra)[1]); check('handover' + extra + ' ignores uid', 'quokka' not in r and 'rossi' not in r)
r = dump({k: v for k, v in N.api('bob', 'POST', '/api/ask', {'q': 'quokkadiary rossitoken', 'uid': 'alice', 'user': 'alice'})[1].items() if k not in ('q', 'terms')}); check('ask with uid=alice ignores uid', 'quokka' not in r and 'rossi' not in r)
r = dump(N.api('bob', 'GET', '/api/decisions?q=quokkadecision')[1]); check('decisions query for a foreign decision is empty', 'quokka' not in r)
st, r = N.api('bob', 'GET', '/api/ai/1'); check('foreign/unknown AI task id gives nothing', st == 200 and r.get('text', '') == '', r)
for path in ('/api/admin/settings', ):
    st, _ = N.api('bob', 'GET', path); check('admin GET %s forbidden for a normal user' % path, st == 403, st)
    st, _ = N.api('bob', 'POST', path, {'chat': False}); check('admin POST %s forbidden for a normal user' % path, st == 403, st)
st, _ = N.api('bob', 'POST', '/api/admin/reindex'); check('admin reindex forbidden for a normal user', st == 403, st)
st, r = N.api('admin', 'GET', '/api/admin/settings'); check('admin can read settings', st == 200 and 'settings' in r, st)
st, r = N.api('admin', 'POST', '/api/admin/settings', {'assistant_name': '<img src=x onerror=alert(1)>Bot', 'max_mb': 99999, 'interval_min': 1, 'exclude': "a\n" + 'x' * 200})
s = r.get('settings', {}) if isinstance(r, dict) else {}
check('admin settings are validated and clamped', st == 200 and '<' not in s.get('assistant_name', '<') and s.get('max_mb') == 500 and s.get('interval_min') == 5 and 'x' * 200 not in s.get('exclude', ''), s)
N.api('admin', 'POST', '/api/admin/settings', {'assistant_name': 'Neural Assist', 'max_mb': 0, 'interval_min': 20, 'exclude': ''})
st, _ = N.api('bob', 'POST', '/api/checks/dismiss', {'id': 'zz'}); check('dismiss validates the id', st == 400, st)
st, _ = N.api('bob', 'POST', '/api/ask', {'q': ''}); check('empty question is rejected', st == 400, st)
st, r = N.api('bob', 'POST', '/api/ask', {'q': 'x' * 100000}); check('very long question is cut, not crashed', st == 200, st)
st, _ = N.http('GET', '/index.php/apps/companybrain/api/galaxy', None); check('anonymous cannot call the API', st in (401, 302, 303, 403), st)
st, _ = N.http('GET', '/index.php/apps/companybrain/', None, raw=True); check('anonymous cannot open the page', st in (401, 302, 303, 403), st)

# handover writes only into the requester's own Files
before = N.sql("select count(*) from oc_filecache where path like 'files/Company Brain/%'")
st, r = N.api('bob', 'POST', '/api/handover', {'lang': 'it', 'to': 'x', 'note': 'y'})
check('handover save works', st == 200 and r.get('path', '').startswith('Company Brain/'), r)
owner = N.sh("ls /var/www/html/data/bob/files/'Company Brain'/ 2>/dev/null | head -3")
check('handover written into bob\'s own Files', 'Consegne' in owner, owner)
check('handover not written into alice\'s Files', 'Company Brain' not in N.sh('ls /var/www/html/data/alice/files/'))
md = N.sh("cat /var/www/html/data/bob/files/'Company Brain'/Consegne-*.md").lower()
check('handover book of bob has no foreign content', 'quokka' not in md and 'rossi' not in md and 'zebra' not in md and 'giraffe' not in md, md[:300])
# a "Company Brain" folder shared by someone else must not receive the handover
N.mkdir('carol', 'Company Brain'); N.share('carol', 'Company Brain', 0, 'bob', 31)
# bob already owns a folder of that name; remove it so the mount point wins
N.delete('bob', 'Company Brain')
st, r = N.api('bob', 'POST', '/api/handover', {'lang': 'en'})
check('handover never lands in a folder owned by somebody else', st == 200 and not N.sh("ls /var/www/html/data/carol/files/'Company Brain'/ 2>/dev/null"), N.sh("ls /var/www/html/data/carol/files/'Company Brain'/"))

# CSRF: a cookie session must send the request token
jar = http.cookiejar.CookieJar()
op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
html = op.open(N.base + '/login').read().decode()
tok = re.search(r'data-requesttoken="([^"]+)"', html).group(1)
op.open(urllib.request.Request(N.base + '/login', urllib.parse.urlencode({'user': 'bob', 'password': N.pw['bob'], 'requesttoken': tok, 'timezone': 'Europe/Rome', 'timezone_offset': '1'}).encode(), {'Origin': N.base, 'Referer': N.base + '/login'}))
html = op.open(N.base + '/index.php/apps/companybrain/').read().decode()
tok2 = re.search(r'data-requesttoken="([^"]+)"', html).group(1)
def sess(path, token, ocs=False):
    h = {'Content-Type': 'application/json', 'Accept': 'application/json'}
    if token: h['requesttoken'] = token
    if ocs: h['OCS-APIRequest'] = 'true'
    try:
        return op.open(urllib.request.Request(N.base + '/index.php/apps/companybrain' + path, json.dumps({'q': 'zebra'}).encode(), h)).status
    except urllib.error.HTTPError as e:
        return e.code
check('CSRF: POST /api/ask without token is refused (session)', sess('/api/ask', None) in (412, 401, 403), sess('/api/ask', None))
check('CSRF: POST /api/index without token is refused (session)', sess('/api/index', None) in (412, 401, 403))
check('CSRF: POST /api/handover without token is refused (session)', sess('/api/handover', None) in (412, 401, 403))
check('CSRF: POST /api/checks/dismiss without token is refused (session)', sess('/api/checks/dismiss', None) in (412, 401, 403))
check('CSRF: with the request token it works', sess('/api/ask', tok2) == 200, sess('/api/ask', tok2))

# --------------------------------------------------------------------------- deleted user
print('== deleted user')
print('   carol rows before:', N.sql("select count(*) from oc_cb_access where uid='carol'").strip())
N.occ('user:delete', 'carol')
check('deleted user: cb_access rows removed', N.sql("select count(*) from oc_cb_access where uid='carol'").strip() == '0')
check('deleted user: removed from indexed users', 'carol' not in N.occ('config:app:get', 'companybrain', 'users'))
orph = N.sql("select count(*) from oc_cb_docs where file_id not in (select file_id from oc_cb_access)").strip()
check('deleted user: no orphan documents left', orph == '0', orph)
orph = N.sql("select count(*) from oc_cb_text where file_id not in (select file_id from oc_cb_access)").strip()
check('deleted user: no orphan text left', orph == '0', orph)
N.occ('user:delete', 'alice')
check('deleted file owner: his private index content is gone', 'quokkadiary' not in N.sql("select name from oc_cb_docs") and 'quokka' not in N.sql("select body from oc_cb_text"))
check('after the owner is deleted bob sees none of his files', 'zebraplan' not in everything('bob', ['zebraplan', 'giraffeteam']))

print('\n%d passed, %d failed' % (len(OK), len(BAD)))
sys.exit(1 if BAD else 0)
