#!/usr/bin/env python3
"""Server-side encryption: files encrypted at rest must never be written to the index in plain text. Changes the container's encryption
state (irreversible in practice): run it on a throw-away container only.

    python3 tests/e2e/test_encryption.py nc-brain32 8852
"""
import sys, os
sys.path.insert(0, os.path.dirname(__file__))
from nc import NC, dump

N = NC(sys.argv[1] if len(sys.argv) > 1 else 'nc-brain32', int(sys.argv[2]) if len(sys.argv) > 2 else 8852)
OK, BAD = [], []


def check(name, cond, detail=''):
    (OK if cond else BAD).append(name)
    print(('  ok   ' if cond else '  FAIL ') + name + ('' if cond else '   -> ' + str(detail)[:300]))


def everything(user, q):
    r = N.ask(user, q)[1]
    r = {k: v for k, v in r.items() if k not in ('q', 'terms')}
    return dump(r) + dump(N.api(user, 'GET', '/api/decisions')[1]) + dump(N.api(user, 'GET', '/api/galaxy')[1])


N.sh('rm -rf /var/www/html/custom_apps/companybrain; cp -a /src/companybrain /var/www/html/custom_apps/companybrain; chown -R www-data:www-data /var/www/html/custom_apps/companybrain')
N.occ('app:enable', 'companybrain')
N.occ('user:delete', 'enc1', check=False); N.pw.pop('enc1', None); N.add_user('enc1')
for t in ('cb_access', 'cb_docs', 'cb_terms', 'cb_text', 'cb_facts'):
    N.sql('delete from oc_' + t)
already = 'enabled: true' in N.occ('encryption:status', check=False)
N.put('enc1', 'before.md', 'plainbefore Wir haben beschlossen, plainbeforedecision zu tun.')
N.index('enc1')
if not already:  # only meaningful on a container that never had encryption
    check('before encryption the file is indexed and found', 'plainbefore' in everything('enc1', 'plainbefore'))
N.occ('app:enable', 'encryption')
N.occ('encryption:enable')
N.occ('encryption:enable-master-key', check=False)  # master key: no user login needed to create keys
N.put('enc1', 'before.md', 'plainbefore Wir haben beschlossen, plainbeforedecision zu tun.')  # rewritten now: stored encrypted
N.put('enc1', 'after.md', 'encryptedafter Wir haben beschlossen, encryptedafterdecision zu tun.')
enc = N.sql("select count(*) from oc_filecache where encrypted>0 and path like 'files/%.md'").strip()
print('   encrypted .md files in filecache:', enc)
check('server-side encryption is active (test precondition)', enc not in ('', '0'), enc)
check('after encryption the previously indexed file is hidden at once (live check)', 'plainbefore' not in everything('enc1', 'plainbefore'))
N.index('enc1')
check('encrypted files are not indexed (no plain text in the database)', 'after.md' not in N.sql("select name from oc_cb_docs") and 'encryptedafter' not in N.sql("select body from oc_cb_text") and 'plainbefore' not in N.sql("select body from oc_cb_text"), N.sql("select name from oc_cb_docs"))
check('encrypted file not found by asking', 'encryptedafter' not in everything('enc1', 'encryptedafter'))
print('\n%d passed, %d failed' % (len(OK), len(BAD)))
sys.exit(1 if BAD else 0)
