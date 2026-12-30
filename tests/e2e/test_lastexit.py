#!/usr/bin/env python3
"""Last Exit against a disposable Nextcloud container: synthetic contracts, two users with different rights, letter, CSRF, stale index.
    python3 tests/e2e/test_lastexit.py <container> <port> [admin-password-file]
Creates the users companybrain_lena and companybrain_tom."""
import datetime, json, os, sys, urllib.parse, urllib.request, urllib.error, base64
sys.path.insert(0, os.path.dirname(__file__))
from nc import NC

N = NC(sys.argv[1], int(sys.argv[2]))
LENA, TOM = 'companybrain_lena', 'companybrain_tom'
BAD = []
NOW = datetime.date.today()


def check(name, cond, detail=''):
    if not cond:
        BAD.append(name)
    print(('  ok   ' if cond else '  FAIL ') + name + ('' if cond else '   -> ' + str(detail)[:600]))


def d(days):
    return (NOW + datetime.timedelta(days=days)).strftime('%d.%m.%Y')


def end_of_month(months):
    y, m = divmod(NOW.year * 12 + NOW.month - 1 + months + 1, 12)
    return datetime.date(y, m + 1, 1) - datetime.timedelta(days=1)


# name -> text. Dates are relative so that the demo stays alive.
FILES = {
    'Contracts/Cloud-Hosting Nordwind.md': 'Vertrag Cloud-Hosting Nordwind\n\nLaufzeit bis %s. Der Vertrag verlängert sich um jeweils 12 Monate, wenn er nicht mit einer Frist von 3 Monaten gekündigt wird.\nDie Gebühr beträgt 1.450 € pro Monat.\n' % end_of_month(4).strftime('%d.%m.%Y'),
    'Contracts/Office lease Harbour Street.md': 'Office lease, Harbour Street\n\nThe lease is valid until %s and renews automatically for successive 12-month periods unless terminated with 6 months’ written notice. The rent is EUR 3,200 per month.\n' % end_of_month(9).isoformat(),
    'Contracts/Contratto pulizie Brillante.md': 'Contratto di pulizie Brillante\n\nDecorrenza dal %s, durata 24 mesi. Il contratto si rinnova tacitamente di anno in anno salvo disdetta con preavviso di 60 giorni. Canone: € 390 al mese.\n' % (NOW - datetime.timedelta(days=380)).strftime('%d/%m/%Y'),
    'Contracts/Leasing Lieferwagen.md': 'Leasingvertrag Lieferwagen\n\nDer Vertrag ist befristet bis %s. Er verlängert sich nicht automatisch. Kündigungsfrist: 1 Monat.\n' % end_of_month(16).strftime('%d.%m.%Y'),
    'Contracts/Telefon Rahmenvertrag.md': 'Telefonvertrag\n\nDer Vertrag ist unbefristet und kann mit einer Frist von 4 Wochen zum Quartalsende gekündigt werden. Der Preis beträgt 210 € pro Monat.\n',
    'Contracts/Software licence Plotter.md': 'Plotter software licence\n\nThe licence is subject to a notice period of 90 days.\n',
}
SHARED = 'Contracts'

for u in (LENA, TOM):
    N.add_user(u)
N.dav('MKCOL', LENA, 'Contracts')
for path, text in FILES.items():
    N.dav('PUT', LENA, path, text.encode())
N.dav('MKCOL', TOM, 'Private')
N.dav('PUT', TOM, 'Private/Tom coaching.md', ('Coaching contract quokka\n\nThe agreement is valid until %s. Notice period: 1 month.\n' % end_of_month(2).isoformat()).encode())
for u in (LENA, TOM):
    N.occ('companybrain:index', u)

st, r = N.api(LENA, 'GET', '/api/lastexit')
names = [c['name'] for c in r.get('contracts', [])]
check('five contracts', st == 200 and len(names) == 5, (st, names, r.get('notes')))
check('one without a date', [c['name'] for c in r.get('incomplete', [])] == ['Software licence Plotter.md'], r.get('incomplete'))
check('every date has its sentences', all(c['evidence'].get('notice') and (c['evidence'].get('end') or c['evidence'].get('start') or c['evidence'].get('period')) for c in r['contracts']))
check('sorted by the next door', [c['deadline'] for c in r['contracts']] == sorted(c['deadline'] for c in r['contracts']))
check('stake from the stated fee', any(c['stake'] == 17400 and c['currency'] == 'EUR' for c in r['contracts']), [c['stake'] for c in r['contracts']])
check("Tom's private contract is invisible to Lena", 'quokka' not in json.dumps(r).lower())
st, t = N.api(TOM, 'GET', '/api/lastexit')
check('Tom sees only his own', [c['name'] for c in t['contracts']] == ['Tom coaching.md'], t)

first = r['contracts'][0]
st, s = N.api(LENA, 'POST', '/api/lastexit/letter', {'file': first['id'], 'lang': 'it'})
check('draft saved', st == 200 and s.get('url'), (st, s))
md = N.http('GET', '/remote.php/dav/files/%s/%s' % (LENA, urllib.parse.quote(s.get('path', ''))), LENA, raw=True)[1].decode()
check('draft names the deadline and its basis', 'Bozza di disdetta' in md and '> ' in md, md[:400])
st, x = N.api(TOM, 'POST', '/api/lastexit/letter', {'file': first['id'], 'lang': 'en'})
check("no draft from another user's file", st == 404, (st, x))
N.occ('companybrain:index', LENA)
again = N.api(LENA, 'GET', '/api/lastexit')[1]
check('the saved draft is not a contract', len(again['contracts']) == 5 and len(again['incomplete']) == 1, [c['name'] for c in again['contracts']])
N.dav('DELETE', LENA, s.get('path', ''))

# a session cookie without the request token must not be able to write
req = urllib.request.Request(N.base + '/apps/companybrain/api/lastexit/letter', data=b'{"file":%d}' % first['id'], method='POST', headers={'Content-Type': 'application/json', 'Cookie': 'nc_session_id=x'})
try:
    code = urllib.request.urlopen(req, timeout=30).status
except urllib.error.HTTPError as e:
    code = e.code
check('POST without login/token is refused', code in (401, 412), code)

# a share, then taking it back: the index is stale, the live check must hide it at once
N.http('POST', '/ocs/v2.php/apps/files_sharing/api/v1/shares', LENA, {'path': '/Contracts/Leasing Lieferwagen.md', 'shareType': 0, 'shareWith': TOM})
N.occ('companybrain:index', TOM)
check('shared contract appears', len(N.api(TOM, 'GET', '/api/lastexit')[1]['contracts']) == 2)
st, sh = N.http('GET', '/ocs/v2.php/apps/files_sharing/api/v1/shares?format=json', LENA)
for x in sh['ocs']['data']:
    N.http('DELETE', '/ocs/v2.php/apps/files_sharing/api/v1/shares/%s' % x['id'], LENA)
check('revoked share disappears without re-indexing', len(N.api(TOM, 'GET', '/api/lastexit')[1]['contracts']) == 1)

print('FAILED: %s' % BAD if BAD else 'all good')
sys.exit(1 if BAD else 0)
