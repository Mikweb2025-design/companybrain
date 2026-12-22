#!/usr/bin/env python3
"""Synthetic history of two invented customers for the Storyline (screenshots, QA, permission checks). Test containers only.
    python3 tests/e2e/storyline_demo.py nc-feat 8490"""
import calendar, sys, os, time
sys.path.insert(0, os.path.dirname(__file__))
from nc import NC

ANNA, BEN, MIA = 'companybrain_anna', 'companybrain_ben', 'companybrain_mia'
NAMES = {ANNA: 'Anna Weber', BEN: 'Ben Hofer', MIA: 'Mia Brandt'}
H = 'Halden Steel'
DOCS = [  # owner, day of the file, name, text
    (BEN, '2024-02-12', 'First contact Halden Steel.md', '# First contact Halden Steel\n\nMet at the trade fair. They make steel beams and need a partner for the south.\nContact: Ben Hofer\n'),
    (BEN, '2024-03-05', 'Offer Halden Steel 2024-03-05.md', '# Offer Halden Steel\n\nThe price is 40 €/t. The notice period is 3 months. Payment terms: 30 days net.\nContact: Ben Hofer\n'),
    (BEN, '2024-03-19', 'Meeting Halden Steel.md', '# Meeting Halden Steel, 19 March 2024\n\nWe agreed to start with a frame contract for one year.\nDecision: Halden Steel becomes preferred supplier for beams.\nContact: Ben Hofer\n'),
    (BEN, '2024-04-02', 'Frame contract Halden Steel.md', '# Frame contract Halden Steel\nDate: 2024-04-02\n\nThe agreed price is 40 €/t. The notice period is 3 months. The delivery date is 2024-06-14.\n'),
    (BEN, '2024-05-16', 'Call note Halden Steel.md', '# Call note Halden Steel\n\nThe line in Halden is late. The delivery date moved from 2024-06-14 to 2024-07-05.\nContact: Ben Hofer\n'),
    (BEN, '2024-06-20', 'Status Halden Steel June.md', '# Status Halden Steel\n\nThe delivery date moved from 2024-07-05 to 2024-07-19. We agreed on a free storage month as compensation.\n'),
    (BEN, '2024-07-22', 'Delivery check Halden Steel.md', '# Delivery check Halden Steel\n\nAll beams arrived. Quality approved by the workshop.\n'),
    (MIA, '2025-02-10', 'Handover Halden Steel to Mia.md', '# Handover Halden Steel\n\nContact: Mia Brandt\nBen moves to another team. The price is 40 €/t. The notice period is 3 months.\n'),
    (MIA, '2025-02-25', 'Price talk Halden Steel.md', '# Price talk Halden Steel\n\nThe price rises from 40 €/t to 45 €/t from 1 April 2025. We agreed in exchange on a longer contract.\nContact: Mia Brandt\n'),
    (MIA, '2025-03-14', 'Amendment 1 Halden Steel.md', '# Amendment 1 Halden Steel\nDate: 2025-03-14\n\nThe price is 45 €/t from 2025-04-01. The notice period is 6 months. Payment terms: 30 days net.\nDecision: the contract with Halden Steel is extended until the end of 2026.\n'),
    (MIA, '2025-05-08', 'Quarterly review Halden Steel.md', '# Quarterly review Halden Steel\n\nVolume is up. The discount is 2 % for orders above ten truckloads.\nContact: Mia Brandt\n'),
    (MIA, '2025-06-18', 'Supplier list.md', '# Supplier list\n\n## Halden Steel\nThe price is 45 €/t.\n\n## Orlo Metals\nThe price is 39 €/t.\n'),
    (MIA, '2025-07-30', 'Complaint Halden Steel.md', '# Complaint Halden Steel\n\nThree beams were bent. It was decided to accept a credit note.\nContact: Mia Brandt\n'),
    (ANNA, '2026-02-03', 'Restart Halden Steel.md', '# Restart Halden Steel\n\nContact: Anna Weber\nAfter a long silence we talk again about 2026 volumes.\n'),
    (ANNA, '2026-02-24', 'Price letter Halden Steel.md', '# Price letter Halden Steel\n\nHalden asks for a price of 52 €/t. We have not accepted this yet.\nContact: Anna Weber\n'),
    (ANNA, '2026-03-17', 'Minutes Halden Steel 2026-03-17.md', '# Minutes Halden Steel\n\nDecision: we accept a moderate increase. The price is 48 €/t from 2026-04-01. The discount is 3 % for orders above ten truckloads.\nContact: Anna Weber\n'),
    (ANNA, '2026-04-09', 'Amendment 2 Halden Steel.md', '# Amendment 2 Halden Steel\nDate: 2026-04-09\n\nThe agreed price is 48 €/t. The notice period is 6 months. Payment terms: 45 days net. The warranty is 24 months.\n'),
    (ANNA, '2026-06-11', 'Order plan Halden Steel.md', '# Order plan Halden Steel\n\nThe delivery date is 2026-09-04. It was agreed to split the order in two parts.\nContact: Anna Weber\n'),
    (ANNA, '2026-08-20', 'Delay Halden Steel.md', '# Delay Halden Steel\n\nThe delivery date moved from 2026-09-04 to 2026-09-25.\nContact: Anna Weber\n'),
    (ANNA, '2026-09-28', 'Goods receipt Halden Steel.md', '# Goods receipt Halden Steel\n\nEverything complete. Decision: we keep Halden Steel for 2027.\n'),
    (ANNA, '2026-11-26', 'Outlook 2027 Halden Steel.md', '# Outlook 2027 Halden Steel\n\nThe price is 48 €/t. The notice period is 6 months. Contact: Anna Weber\n'),
    # German, a second customer
    (ANNA, '2025-01-14', 'Angebot Lindner 2025-01-14.md', '# Angebot Lindner\n\nDer Stundensatz beträgt 95 €. Die Kündigungsfrist beträgt 4 Wochen.\nAnsprechpartnerin: Mia Brandt\n'),
    (ANNA, '2025-06-03', 'Protokoll Lindner.md', '# Protokoll Lindner 03.06.2025\n\nEs wurde beschlossen, dass der Stundensatz ab 1.7.2025 von 95 auf 105 € steigt.\n'),
    (ANNA, '2026-01-20', 'Vertrag Lindner.md', '# Vertrag Lindner\nStand: 20.01.2026\n\nDer Stundensatz beträgt 110 €. Kündigungsfrist: 3 Monate.\n'),
    # seen by Ben only
    (BEN, '2026-05-05', 'PRIVATE margin Halden Steel.md', '# Private margin Halden Steel\n\nThe price is 31 €/t internally. Decision: quokka secret.\nContact: Otto Wirth\n'),
]

if __name__ == '__main__':
    N = NC(sys.argv[1], int(sys.argv[2]))
    for u, n in NAMES.items():
        N.occ('user:delete', u, check=False)
        N.pw.pop(u, None)
        N.add_user(u)
        N.http('PUT', '/ocs/v2.php/cloud/users/%s?format=json' % u, u, {'key': 'displayname', 'value': n})
        for d in ('Templates', 'Documents', 'Photos', 'Nextcloud.png', 'Nextcloud intro.mp4', 'Readme.md', 'Reasons to use Nextcloud.pdf', 'Templates credits.md', 'Nextcloud Manual.pdf'):
            N.delete(u, d)
    for u in NAMES:
        N.mkdir(u, 'Halden %s' % NAMES[u].split()[0]); N.mkdir(u, 'Private')
    for u, day, name, text in DOCS:
        ts = calendar.timegm(time.strptime(day + ' 10:00', '%Y-%m-%d %H:%M'))
        folder = 'Private' if name.startswith('PRIVATE') else 'Halden %s' % NAMES[u].split()[0]
        N.dav('PUT', u, '%s/%s' % (folder, name), text, {'X-OC-Mtime': str(ts)})
    for u in (BEN, MIA):
        N.share(u, 'Halden %s' % NAMES[u].split()[0], 0, ANNA, 1)
    for u in NAMES:
        N.occ('companybrain:index', u)
    print('storyline demo ready: %d files, users %s' % (len(DOCS), ', '.join(NAMES)))
