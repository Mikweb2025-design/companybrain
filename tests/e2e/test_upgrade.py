#!/usr/bin/env python3
"""Upgrade 0.4.1 -> current package, and clean removal.   python3 tests/e2e/test_upgrade.py nc-brain35 8851 old.tar.gz new.tar.gz
Destroys the app's data in the container (it removes and reinstalls the app)."""
import sys, os, subprocess
sys.path.insert(0, os.path.dirname(__file__))
from nc import NC, dump

N = NC(sys.argv[1], int(sys.argv[2]))
OLD, NEW = sys.argv[3], sys.argv[4]
OK, BAD = [], []


def check(name, cond, detail=''):
    (OK if cond else BAD).append(name)
    print(('  ok   ' if cond else '  FAIL ') + name + ('' if cond else '   -> ' + str(detail)[:300]))


def install(tar):
    subprocess.run(['docker', 'cp', tar, N.c + ':/var/www/html/app.tgz'], check=True)
    N.sh('rm -rf /var/www/html/custom_apps/companybrain; tar xzf /var/www/html/app.tgz -C /var/www/html/custom_apps/; chown -R www-data:www-data /var/www/html/custom_apps/companybrain; rm /var/www/html/app.tgz')


def tables():
    return N.sql("select name from sqlite_master where name like 'oc_cb_%'").split()


N.sh('echo "opcache.revalidate_freq=0" > /usr/local/etc/php/conf.d/zz-test.ini; apachectl -k graceful')  # code is replaced under a running server
N.occ('config:system:delete', 'memcache.local', check=False)  # APCu keeps class maps of the replaced code
N.occ('config:system:delete', 'memcache.distributed', check=False)
N.occ('app:disable', 'companybrain', check=False)
N.occ('app:remove', 'companybrain', check=False)
N.sh('rm -rf /var/www/html/custom_apps/companybrain')
check('removed app leaves no cb_ tables (or never had them)', tables() == [], tables())
install(OLD)
out = N.occ('app:enable', 'companybrain')
check('released 0.4.1 installs and enables', '0.4.1' in out, out)
check('0.4.1 creates the five tables', len(tables()) == 5, tables())
for u in ('up1', 'up2'):
    N.occ('user:delete', u, check=False); N.pw.pop(u, None); N.add_user(u)
N.put('up1', 'Docs/a.md', 'upgradetoken Wir haben beschlossen, upgradedecision zu tun. Frist bis zum 2027-07-01.')
N.occ('companybrain:index', 'up1')
before = N.sql("select count(*) from oc_cb_docs").strip()
check('0.4.1 indexed the files', int(before) >= 1 and 'upgradetoken' in dump(N.ask('up1', 'upgradetoken')[1]), before)
install(NEW)
out = N.occ('upgrade', check=False)
check('occ upgrade runs without error', 'rror' not in out.replace('0 errors', ''), out[-300:])
check('app version is now 0.5.0', '0.5.0' in N.occ('app:list'), N.occ('app:list')[:200])
check('index survives the upgrade (rows kept)', N.sql("select count(*) from oc_cb_docs").strip() == before)
check('search still works after the upgrade (stale-safe)', 'upgradetoken' in dump(N.ask('up1', 'upgradetoken')[1]))
r = N.occ('companybrain:index', 'up1')
check('every file is read again once after the update (new index version)', '(%s new)' % before in r, r)
check('second run reads nothing', '(0 new)' in N.occ('companybrain:index', 'up1'))
N.occ('config:app:set', 'companybrain', 'ai', '--value=1')
check('purge for one user', 'deleted' in N.occ('companybrain:purge', 'up1') and N.sql("select count(*) from oc_cb_access").strip() == '0' and N.sql("select count(*) from oc_cb_text").strip() == '0')
N.occ('companybrain:index', 'up1')
N.occ('companybrain:purge', '--all')
check('purge --all', N.sql("select count(*)||'/'||(select count(*) from oc_cb_docs) from oc_cb_access").strip() == '0/0')
N.occ('companybrain:index', 'up1')
N.occ('app:disable', 'companybrain')
N.occ('app:remove', 'companybrain', check=False)
check('app:remove drops the tables', tables() == [], tables())
check('app:remove drops the settings', N.occ('config:app:get', 'companybrain', 'users', check=False).strip() == '', N.occ('config:app:get', 'companybrain', 'users', check=False))
install(NEW)
N.occ('app:enable', 'companybrain')
print('\n%d passed, %d failed' % (len(OK), len(BAD)))
sys.exit(1 if BAD else 0)
