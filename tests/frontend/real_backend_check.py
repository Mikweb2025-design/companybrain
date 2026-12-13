#!/usr/bin/env python3
"""Drives the real Blackout UI against a disposable Nextcloud test container (never production). Synthetic users and files only.

  docker run -d --name nc-brain-fe35 -p 8863:80 --tmpfs /tmp:size=400m -e SQLITE_DATABASE=nc -e NEXTCLOUD_ADMIN_USER=admin \
     -e NEXTCLOUD_ADMIN_PASSWORD=Adm1n-Brain-pw -e NEXTCLOUD_TRUSTED_DOMAINS=localhost -v "$PWD":/src/companybrain:ro nextcloud:35
  python3 -I tests/frontend/real_backend_check.py nc-brain-fe35 8863 [outdir]
"""
import os, sys, time
sys.path.insert(0, os.path.join(os.path.dirname(__file__), '..', 'e2e'))
from nc import NC
from playwright.sync_api import sync_playwright

N = NC(sys.argv[1], int(sys.argv[2]))
OUT = sys.argv[3] if len(sys.argv) > 3 else '/tmp'
FAILS = []


def check(name, cond, extra=''):
    if not cond:
        FAILS.append(name)
    print(('ok   ' if cond else 'FAIL ') + name + (f'  [{extra}]' if extra and not cond else ''))


print('== setup')
N.sh('rm -rf /var/www/html/custom_apps/companybrain; cp -a /src/companybrain /var/www/html/custom_apps/companybrain; chown -R www-data:www-data /var/www/html/custom_apps/companybrain')
N.sh("grep -q 'Command.Blackout' /var/www/html/custom_apps/companybrain/appinfo/info.xml || sed -i 's#<command>OCA.CompanyBrain.Command.Purge</command>#&<command>OCA\\\\CompanyBrain\\\\Command\\\\Blackout</command>#' /var/www/html/custom_apps/companybrain/appinfo/info.xml")
N.occ('app:disable', 'companybrain', check=False)
N.occ('app:enable', 'companybrain')
N.occ('app:disable', 'firstrunwizard', check=False)
N.occ('config:system:set', 'ratelimit.protection.enabled', '--value=false', '--type=boolean')
N.occ('config:system:set', 'skeletondirectory', '--value=')
USERS = ('anna', 'ben', 'carla', 'dario', 'elena')
for u in USERS:
    N.occ('user:delete', u, check=False); N.pw.pop(u, None); N.add_user(u)
for t in ('cb_access', 'cb_docs', 'cb_terms', 'cb_text', 'cb_facts'):
    N.sql('delete from oc_' + t)
N.occ('config:app:delete', 'companybrain', 'users', check=False)
N.occ('config:app:delete', 'companybrain', 'blackout_enabled', check=False)

topics = {  # folder -> (owner, other contributor or None)
    'Vertrieb Rossi': ('anna', None), 'Projekt Alpha': ('anna', None), 'Lieferanten': ('anna', 'ben'), 'Budget': ('ben', 'carla'),
    'Logistik': ('carla', 'ben'), 'Personal': ('dario', None), 'IT Betrieb': ('elena', 'dario'),
}
n = 0
for folder, (own, oth) in topics.items():
    for i in range(14):
        who = own if (oth is None or i % 3) else oth
        FUT = '2027-0%d-1%d' % (1 + i % 8, i % 9)
        N.put(who, f'{folder}/{folder} Dokument {i + 1}.md',
              f'# {folder} Dokument {i + 1}\n\nAnsprechpartner: {own.capitalize()}. Wir haben beschlossen, den Vertrag {folder} {i} zu verlängern. Der Vertrag läuft aus am {FUT}. Frist bis {FUT}.\n')
        n += 1
N.share('anna', 'Lieferanten', 0, 'ben', 1); N.share('ben', 'Budget', 0, 'carla', 1); N.share('carla', 'Logistik', 0, 'ben', 1)
N.share('anna', 'Vertrieb Rossi', 0, 'ben', 1); N.share('anna', 'Projekt Alpha', 0, 'ben', 1)
N.share('dario', 'Personal', 0, 'ben', 1); N.share('elena', 'IT Betrieb', 0, 'ben', 1)
for u in USERS:
    N.occ('companybrain:index', u)
print('files created:', n)

st, pe = N.api('ben', 'GET', '/api/blackout/people')
check('API people answers for ben', st == 200 and pe.get('enabled') is True and len(pe.get('people', [])) >= 3, str((st, pe)[:2]))
print('people:', [(p['name'], p['exposure']) for p in pe.get('people', [])])

with sync_playwright() as p:
    b = p.chromium.launch()
    for theme, vp in (('light', {'width': 1280, 'height': 800}), ('dark', {'width': 390, 'height': 844})):
        ctx = b.new_context(viewport=vp, color_scheme=theme, locale='de-DE')
        pg = ctx.new_page(); errs = []
        pg.on('console', lambda m: errs.append(m.text) if m.type == 'error' else None)
        pg.on('pageerror', lambda e: errs.append('pageerror ' + str(e)))
        pg.goto(N.base + '/login'); pg.fill('input[name=user]', 'ben'); pg.fill('input[name=password]', N.pw['ben']); pg.click('button[type=submit]')
        pg.wait_for_url('**/apps/**', timeout=30000)
        pg.goto(N.base + '/apps/companybrain/#blackout')
        pg.wait_for_selector('.cb-bo-p', timeout=30000)
        check(f'{theme}/{vp["width"]}: Blackout tab + people chips render on real backend', pg.locator('.cb-tab[data-tab=blackout]').count() == 1 and pg.locator('.cb-bo-p').count() >= 3)
        first = pg.locator('.cb-bo-p').first.inner_text().split('\n')[0]
        pg.screenshot(path=f'{OUT}/real-{theme}-{vp["width"]}-idle.png')
        pg.locator('.cb-bo-go').click(); pg.wait_for_selector('.cb-bo[data-phase=result]', timeout=20000)
        time.sleep(4.3)
        res = pg.locator('.cb-bo-result').inner_text()
        check(f'{theme}/{vp["width"]}: result panel has content for {first}', first.split()[0] in res and len(res) > 200, res[:120])
        c = [pg.locator('.cb-bo-c b').nth(i).inner_text() for i in range(4)]
        print('counters', c, '| stars', pg.evaluate("() => window.CompanyBrain.state.bo.scene().stats()"))
        link = pg.locator('.cb-bo-result a[href*="/f/"]')
        if link.count():
            check('file links point to /f/<id> on the real server', '/f/' in link.first.get_attribute('href'))
        pg.screenshot(path=f'{OUT}/real-{theme}-{vp["width"]}-result.png')
        if vp['width'] > 600:
            pg.locator('.cb-bo-reset').click(); pg.get_by_role('radio', name='Ben').click(); pg.locator('.cb-bo-go').click()
            pg.wait_for_selector('.cb-bo[data-phase=result]', timeout=20000)
            hb = pg.get_by_role('button', name='Übergabebuch vorbereiten')
            check('handover button shown for the current user (handoverAvailable=true)', hb.count() == 1)
            if hb.count():
                hb.click(); pg.wait_for_selector('.cb-bo-saved a', timeout=15000); check('handover saved through the existing endpoint: ' + pg.locator('.cb-bo-saved').inner_text()[:60], True)
        check(f'{theme}/{vp["width"]}: no console errors', not errs, str(errs))
        ctx.close()
    # switch off by admin -> tab hidden
    N.occ('config:app:set', 'companybrain', 'blackout_enabled', '--value=0')
    ctx = b.new_context(viewport={'width': 1280, 'height': 800}); pg = ctx.new_page()
    pg.goto(N.base + '/login'); pg.fill('input[name=user]', 'ben'); pg.fill('input[name=password]', N.pw['ben']); pg.click('button[type=submit]'); pg.wait_for_url('**/apps/**', timeout=30000)
    pg.goto(N.base + '/apps/companybrain/#blackout'); pg.wait_for_selector('.cb-tab[data-tab=ask]', timeout=30000); time.sleep(1.5)
    check('admin switch off: Blackout tab is gone', pg.locator('.cb-tab[data-tab=blackout]').count() == 0)
    N.occ('config:app:delete', 'companybrain', 'blackout_enabled', check=False)
    ctx.close(); b.close()
print('\nfailures:', FAILS or 'none')
sys.exit(1 if FAILS else 0)
