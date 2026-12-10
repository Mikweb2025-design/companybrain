#!/usr/bin/env python3
"""Mount-type edge cases against a disposable Nextcloud: team folders with ACL (advanced permissions), external local storage, trash restore.

    python3 tests/e2e/test_extras.py nc-brain35 8851        (needs the groupfolders app: occ app:install groupfolders)
"""
import sys, os, json
sys.path.insert(0, os.path.dirname(__file__))
from nc import NC, dump

N = NC(sys.argv[1] if len(sys.argv) > 1 else 'nc-brain35', int(sys.argv[2]) if len(sys.argv) > 2 else 8851)
OK, BAD = [], []


def check(name, cond, detail=''):
    (OK if cond else BAD).append(name)
    print(('  ok   ' if cond else '  FAIL ') + name + ('' if cond else '   -> ' + str(detail)[:300]))


def everything(user, queries):
    out = []
    for q in queries:
        r = N.ask(user, q)[1]
        if isinstance(r, dict):
            r = {k: v for k, v in r.items() if k not in ('q', 'terms')}
        out.append(dump(r))
    for p in ('/api/decisions', '/api/checks', '/api/galaxy', '/api/handover?lang=en'):
        out.append(dump(N.api(user, 'GET', p)[1]))
    return '\n'.join(out)


N.sh('rm -rf /var/www/html/custom_apps/companybrain; cp -a /src/companybrain /var/www/html/custom_apps/companybrain; chown -R www-data:www-data /var/www/html/custom_apps/companybrain')
N.occ('app:enable', 'companybrain')
for u in ('gfa', 'gfb', 'gfc'):
    N.occ('user:delete', u, check=False)
    N.pw.pop(u, None)
    N.add_user(u)
for t in ('cb_access', 'cb_docs', 'cb_terms', 'cb_text', 'cb_facts'):
    N.sql('delete from oc_' + t)
N.occ('config:app:delete', 'companybrain', 'users', check=False)
N.occ('group:add', 'gfteam', check=False)
N.occ('group:adduser', 'gfteam', 'gfa'); N.occ('group:adduser', 'gfteam', 'gfb')

print('== team folder with advanced permissions (ACL)')
for g in json.loads(N.occ('groupfolders:list', '--output=json') or '[]'):  # repeatable: remove what an earlier run left
    if g.get('mountPoint') == 'TeamDocs':
        N.occ('groupfolders:delete', str(g['id']), '--force', check=False)
for m in json.loads(N.occ('files_external:list', '--output=json') or '[]'):
    if m.get('mount_point') in ('/ExtPub', 'ExtPub'):
        N.occ('files_external:delete', '--yes', str(m['mount_id']), check=False)
out = N.occ('groupfolders:create', 'TeamDocs')
fid = out.strip().splitlines()[-1].strip()
N.occ('groupfolders:group', fid, 'gfteam', 'write', 'share', 'delete')
N.occ('groupfolders:permissions', fid, '--enable')
N.put('gfa', 'TeamDocs/open.md', 'gfopen Wir haben beschlossen, gfopendecision einzuführen. Frist bis zum 2027-04-01.')
N.put('gfa', 'TeamDocs/secret/hr.md', 'gfsecret Wir haben beschlossen, gfsecretdecision durchzuführen. Frist bis zum 2027-05-01.')
N.occ('groupfolders:permissions', fid, '/secret', '-g', 'gfteam', '--', '-read', '-write', '-delete', '-share')  # deny the whole team ...
N.occ('groupfolders:permissions', fid, '/secret', '-u', 'gfa', '--', '+read', '+write', '+delete', '+share')      # ... except gfa
for u in ('gfa', 'gfb', 'gfc'):
    N.index(u)
Q = ['gfopen', 'gfsecret']
a, b, c = everything('gfa', Q), everything('gfb', Q), everything('gfc', Q)
check('ACL: gfa (allowed) sees the secret sub-folder', 'gfsecret' in a and 'gfopen' in a)
check('ACL: gfb sees the open file', 'gfopen' in b)
check('ACL: gfb (denied by ACL) never sees the secret file', 'gfsecret' not in b and 'gfsecretdecision' not in b, b[:200])
check('ACL: gfc (not in the group) sees nothing of the team folder', 'gfopen' not in c and 'gfsecret' not in c)
check('ACL: denied user has no cb_access row for the secret file', 'hr.md' not in N.sql("select d.name from oc_cb_access a join oc_cb_docs d on d.file_id=a.file_id where a.uid='gfb'"), N.sql("select d.name from oc_cb_access a join oc_cb_docs d on d.file_id=a.file_id where a.uid='gfb'"))
# ACL tightened AFTER indexing: gfb could read open.md, now cannot
N.occ('groupfolders:permissions', fid, '/open.md', '-u', 'gfb', '--', '-read')
b2 = everything('gfb', Q)
check('ACL tightened after indexing: hidden at once (stale index)', 'gfopen' not in b2 and 'gfopendecision' not in b2, b2[:200])
N.occ('groupfolders:permissions', fid, '/open.md', '-u', 'gfb', 'clear')

print('== external local storage')
N.sh('mkdir -p /var/www/html/extdata/pub /var/www/html/extdata/priv; echo "extpub Wir haben beschlossen, extpubdecision zu tun." > /var/www/html/extdata/pub/note.txt; echo "extpriv geheim" > /var/www/html/extdata/priv/hidden.txt; chown -R www-data:www-data /var/www/html/extdata')
N.occ('config:system:set', 'files_external_allow_create_new_local', '--value=true', '--type=boolean')
out = N.occ('files_external:create', 'ExtPub', 'local', 'null::null', '-c', 'datadir=/var/www/html/extdata/pub')
mid = [x for x in out.split() if x.isdigit()][-1]
N.occ('files_external:applicable', mid, '--add-user=gfb')
N.occ('files_external:scan', mid, check=False)
N.index('gfb'); N.index('gfc')
eb, ec = everything('gfb', ['extpub', 'extpriv']), everything('gfc', ['extpub', 'extpriv'])
check('external storage: applicable user sees the mounted file', 'extpub' in eb)
check('external storage: other users do not', 'extpub' not in ec and 'extpriv' not in ec and 'extpriv' not in eb)

print('== trash and restore')
N.put('gfb', 'trashme.md', 'trashtoken Wir haben beschlossen, trashdecision zu tun.')
N.index('gfb')
check('before delete: visible', 'trashtoken' in everything('gfb', ['trashtoken']))
N.delete('gfb', 'trashme.md')
check('in the trash bin: not visible and not in the index', 'trashtoken' not in everything('gfb', ['trashtoken']) and 'trashme' not in N.sql("select name from oc_cb_docs"))
st = N.http('GET', '/remote.php/dav/trashbin/gfb/trash', 'gfb', raw=True)[0]
# restore through WebDAV MOVE of the trash item
import re, urllib.parse
st, body = N.http('PROPFIND', '/remote.php/dav/trashbin/gfb/trash', 'gfb', raw=True, headers={'Depth': '1'})
m = re.findall(r'<d:href>([^<]*trashme\.md[^<]*)</d:href>', body.decode())
if m:
    N.http('MOVE', m[0], 'gfb', raw=True, headers={'Destination': N.base + '/remote.php/dav/trashbin/gfb/restore/' + urllib.parse.quote('trashme.md')})
N.index('gfb')
check('after restore from the trash and a new index run: visible again', 'trashtoken' in everything('gfb', ['trashtoken']), m)

print('== hostile files do not hurt the indexer')
import zipfile, io, time
buf = io.BytesIO()
with zipfile.ZipFile(buf, 'w', zipfile.ZIP_DEFLATED) as z:
    z.writestr('word/document.xml', '<w:p>bombtoken ' + 'A' * (150 * 1024 * 1024) + '</w:p>')   # ~150 KB zipped, 150 MB inflated
N.put('gfb', 'bomb.docx', buf.getvalue())
N.put('gfb', 'huge.txt', ('word ' * 700000) + ' hugetoken')
N.put('gfb', 'tags.html', '<script>' * 200000)
t0 = time.time()
N.index('gfb')
el = time.time() - t0
check('zip bomb / 3 MB text / script soup are indexed in bounded time (%.1fs)' % el, el < 90, el)
check('indexer survived and the normal files are still found', 'trashtoken' in everything('gfb', ['trashtoken']))
check('text of a huge file is capped in the database', int(N.sql("select max(length(body)) from oc_cb_text").strip() or 0) <= 130000)

print('== rate limits')
N.occ('config:system:set', 'memcache.local', '--value=\\OC\\Memcache\\APCu')
N.occ('config:system:set', 'memcache.distributed', '--value=\\OC\\Memcache\\APCu')
N.occ('config:system:set', 'ratelimit.protection.enabled', '--value=true', '--type=boolean')
codes = [N.api('gfb', 'POST', '/api/ai', {'q': 'zebra'})[0] for _ in range(14)]
check('AI endpoint is rate limited (429 after 10 calls/min)', 429 in codes and codes.count(200) + codes.count(400) <= 10, codes)
N.occ('config:system:set', 'ratelimit.protection.enabled', '--value=false', '--type=boolean')
N.occ('config:system:delete', 'memcache.local')  # APCu would keep a stale class map when the app code is replaced
N.occ('config:system:delete', 'memcache.distributed')

print('\n%d passed, %d failed' % (len(OK), len(BAD)))
sys.exit(1 if BAD else 0)
