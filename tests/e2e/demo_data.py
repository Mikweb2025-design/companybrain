#!/usr/bin/env python3
"""Creates a small realistic demo company (users anna, luca; folders, decisions, deadlines, a contradiction, a duplicate) for screenshots / QA.
    python3 tests/e2e/demo_data.py nc-brain35 8851"""
import sys, os
sys.path.insert(0, os.path.dirname(__file__))
from nc import NC

N = NC(sys.argv[1], int(sys.argv[2]))
for u in ('anna', 'luca'):
    N.occ('user:delete', u, check=False); N.pw.pop(u, None); N.add_user(u)
topics = {
    'Verkauf': ['Angebot Rossi', 'Rahmenvertrag Bianchi', 'Preisliste 2024', 'Preisliste 2026', 'Kundenmeeting Mai'],
    'Einkauf': ['Lieferant Keller', 'Bestellung Stahl', 'Rahmenvertrag Keller', 'Konditionen Verpackung'],
    'Projekte': ['Projekt Alpha Protokoll', 'Projekt Beta Planung', 'Projekt Gamma Review', 'Kickoff Alpha'],
    'Marketing': ['Kampagne Herbst', 'Messeplan 2027', 'Budget Marketing'],
    'Finanzen': ['Budget 2027', 'Zahlungsziele', 'Mietvertrag Lager'],
    'Personal': ['Urlaubsregelung', 'Onboarding Handbuch', 'Organigramma'],
    'Technik': ['Wartungsvertrag Server', 'Lizenzen Software'],
}
for u in ('anna', 'luca'):  # drop Nextcloud's skeleton files: they are noise in screenshots
    for d in ('Templates', 'Documents', 'Photos', 'Nextcloud.png', 'Nextcloud intro.mp4', 'Readme.md', 'Reasons to use Nextcloud.pdf', 'Templates credits.md', 'Nextcloud Manual.pdf'):
        N.delete(u, d)
n = 0
for folder, names in topics.items():
    for i, name in enumerate([x + suffix for suffix in ('', ' (rev B)', ' (rev C)') for x in names]):
        price = 95 + 15 * ('2026' in name)
        body = (f'# {name}\n\nAnsprechpartner: Ben Keller. ' + (f'Der Stundensatz beträgt {price} EUR. Die Kündigungsfrist beträgt {price // 30} Monate. ' if name.startswith('Preisliste') else '') +
                
                f'Wir haben beschlossen, den Vertrag zu verlängern und die Kündigungsfrist auf {3 + i % 3} Monate zu setzen. '
                f'Il referente è Maria Rossi. L\'accordo scade il 2027-0{1 + i % 8}-{10 + i}. Der Vertrag läuft aus am 2027-0{2 + i % 7}-{12 + i}. '
                f'Decision: the budget of {1000 + 250 * i} EUR was approved by the board.\n')
        N.put('anna' if n % 2 == 0 else 'luca', f'{folder}/{name}.md', body)
        n += 1
N.put('anna', 'Verkauf/Preisliste 2024 (Kopie).md', open('/dev/null').read() or '# Preisliste 2024\n\nAnsprechpartner: Ben Keller. Der Stundensatz beträgt 95 EUR. Wir haben beschlossen, den Vertrag zu verlängern und die Kündigungsfrist auf 3 Monate zu setzen.\n')
N.share('anna', 'Verkauf', 0, 'luca', 1)
for u in ('anna', 'luca'):
    N.occ('companybrain:index', u)
print('demo data ready:', n, 'files; users anna / luca, password Pw-<user>-Brain-9x')
