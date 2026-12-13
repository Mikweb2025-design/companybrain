#!/usr/bin/env python3
"""Mock Nextcloud for the Blackout frontend: serves the real js/ and css/ of the app plus fake /apps/companybrain/api/*
that follows the Blackout API contract. Synthetic data only (invented people and files).

  python3 -I tests/frontend/mock_server.py [port]      # http://127.0.0.1:8870/?lang=it&theme=dark&tab=blackout
Scenarios (GET /__scenario?name=...): normal | empty | error | disabled | simerror | simdisabled | nogalaxy | slow | notfound
"""
import base64, json, math, random, sys, threading, time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from urllib.parse import urlparse, parse_qs

ROOT = Path(__file__).resolve().parent.parent.parent
STATE = {'scenario': 'normal'}

OWNERS = ['Anna Conti', 'Marco Bellini', 'Giulia Ferri', 'Luca Moretti', 'Sara Greco', 'Paolo Riva', 'Elena Costa', 'Davide Fontana']
CLUSTERS = ['Vendite', 'Contratti Rossi', 'Progetto Alpha', 'Fornitori', 'Personale', 'Finanza', 'Qualità', 'Produzione', 'Magazzino', 'Marketing', 'IT', 'Legale']
# primary owner and (optional) secondary owner per cluster; Anna carries three clusters alone
PRIMARY = [0, 0, 0, 1, 2, 3, 4, 1, 5, 6, 7, 3]
SECOND = [1, None, None, 2, None, 4, 5, 5, 1, 2, None, 6]


def build(n=1500, seed=11):
    r = random.Random(seed)
    nodes, edges = [], []
    weights = [14, 11, 9, 12, 8, 10, 7, 10, 6, 5, 4, 4]
    now = int(time.time())
    for i in range(n):
        c = r.choices(range(len(CLUSTERS)), weights)[0]
        sec = SECOND[c]
        o = PRIMARY[c] if (sec is None or r.random() < 0.78) else sec
        nodes.append([1000 + i, f'{CLUSTERS[c].replace(" ", "_")}_{i:04d}.docx', c, now - r.randint(0, 800) * 86400, r.randint(2000, 90000), o, [], 'docx'])
    sizes = [sum(1 for x in nodes if x[2] == c) for c in range(len(CLUSTERS))]
    cl = [{'name': CLUSTERS[c], 'n': sizes[c]} for c in range(len(CLUSTERS))]
    return {'nodes': nodes, 'edges': edges, 'clusters': cl, 'owners': OWNERS, 'now': now}


GAL = build()


def stats():
    out = []
    total = len(GAL['nodes'])
    for oi, name in enumerate(OWNERS):
        mine = [n for n in GAL['nodes'] if n[5] == oi]
        excl = 0
        for c in range(len(CLUSTERS)):
            tot = [n for n in GAL['nodes'] if n[2] == c]
            m = [n for n in tot if n[5] == oi]
            if tot and len(m) / len(tot) >= 0.9:
                excl += len(m)
        out.append({'id': f'u{oi}', 'name': name, 'docs': len(mine), 'exclusive': excl, 'topics': len({n[2] for n in mine}), '_oi': oi})
    mx = max(p['docs'] for p in out)
    for p in out:
        p['exposure'] = min(100, round(100 * (0.4 * p['docs'] / mx + 0.6 * (p['exclusive'] / max(1, p['docs'])))))
    out.sort(key=lambda p: -p['exposure'])
    return out, total


def simulate(uid):
    people, total = stats()
    p = next((x for x in people if x['id'] == uid), None)
    if not p:
        return None
    oi = p['_oi']
    lost = [n for n in GAL['nodes'] if n[5] == oi]
    lost_ids = {n[0] for n in lost}
    orphaned, thin, weak = [], [], []
    for c in range(len(CLUSTERS)):
        tot = [n for n in GAL['nodes'] if n[2] == c]
        mine = [n for n in tot if n[5] == oi]
        if not mine:
            continue
        rest = [n for n in tot if n[5] != oi]
        if len(mine) / len(tot) >= 0.9:
            orphaned.append({'topic': CLUSTERS[c], 'docs': len(mine), 'lastTouched': max(n[3] for n in mine),
                             'files': [{'id': n[0], 'name': n[1], 'path': f'/Documenti/{CLUSTERS[c]}/{n[1]}'} for n in mine[:6]]})
        elif rest:
            others = sorted({n[5] for n in rest})
            if len(others) == 1:
                thin.append({'topic': CLUSTERS[c], 'docs': len(mine), 'others': [{'id': f'u{o}', 'name': OWNERS[o]} for o in others]})
                weak += [n[0] for n in rest]
    share = len(lost) / total
    sev = 'critical' if share >= 0.3 else 'high' if share >= 0.15 else 'medium' if share >= 0.05 else 'low'
    cover = {}
    for o in orphaned + thin:
        pass
    for n in GAL['nodes']:
        if n[5] != oi and any(n2[2] == n[2] for n2 in lost[:1]):
            pass
    co = {}
    lost_clusters = {n[2] for n in lost}
    for n in GAL['nodes']:
        if n[5] != oi and n[2] in lost_clusters:
            co[n[5]] = co.get(n[5], 0) + 1
    succ_raw = sorted(co.items(), key=lambda kv: -kv[1])[:3]
    tot_co = sum(v for _, v in succ_raw) or 1
    successors = [{'id': f'u{o}', 'name': OWNERS[o], 'covers': len({n[2] for n in GAL['nodes'] if n[5] == o and n[2] in lost_clusters}), 'share': round(min(0.9, share * 0 + 0.55 * v / tot_co + 0.1), 2)} for o, v in succ_raw]
    some = lost[:3] or [GAL['nodes'][0]]
    today = time.strftime('%Y-%m-%d', time.gmtime())
    return {
        'enabled': True, 'person': {'id': uid, 'name': p['name']},
        'summary': {'docsAffected': len(lost), 'topicsOrphaned': len(orphaned), 'topicsThin': len(thin), 'deadlines': 3, 'decisions': 4, 'shareOfCompany': round(share, 3), 'severity': sev},
        'orphaned': orphaned, 'thin': thin,
        'deadlines': [{'title': t, 'date': d, 'file': {'id': s[0], 'name': s[1], 'path': f'/Documenti/{s[1]}'}} for t, d, s in
                      zip(['Rinnovo contratto fornitore', 'Consegna lotto Alpha', 'Scadenza polizza'], ['2027-01-15', '2027-02-03', '2027-02-28'], some * 3)],
        'decisions': [{'text': t, 'date': d, 'file': {'id': s[0], 'name': s[1], 'path': f'/Documenti/{s[1]}'}} for t, d, s in
                      zip(['Abbiamo deciso di mantenere il listino 2026 fino a marzo.', 'Approvato il fornitore alternativo per il lotto Alpha.', 'Il preavviso di disdetta resta di 60 giorni.', 'Si passa al nuovo gestionale dal 1° febbraio.'],
                          ['2026-10-02', '2026-09-18', '2026-08-30', '2026-11-12'], (some * 4)[:4])],
        'successors': successors,
        'galaxy': {'lost': sorted(lost_ids), 'weakened': sorted(set(weak))},
        'handoverAvailable': True,
    }


PNG_AVATAR = b'<svg xmlns="http://www.w3.org/2000/svg" width="48" height="48"><rect width="48" height="48" fill="#4a5568"/><circle cx="24" cy="19" r="8" fill="#cbd5e0"/><ellipse cx="24" cy="44" rx="16" ry="14" fill="#cbd5e0"/></svg>'

PAGE = '''<!doctype html><html lang="{lang}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Company Brain (mock)</title>
<style>:root{{--color-main-text:#222;--color-main-background:#fff}}body.dark{{--color-main-text:#f2f2f2;--color-main-background:#171717}}
body{{margin:0;font-family:system-ui,-apple-system,"Segoe UI",sans-serif;background:var(--color-main-background);color:var(--color-main-text)}}
#hdr{{height:50px;background:#00679e;color:#fff;display:flex;align-items:center;padding:0 16px}}#content{{display:flex;height:calc(100vh - 50px)}}</style>
<link rel="stylesheet" href="/css/companybrain.css"><link rel="stylesheet" href="/css/cb-blackout.css"></head>
<body class="{theme}"><div id="hdr">Nextcloud (mock)</div><div id="content"><div id="cb-root" class="cb-root"></div></div>
<input type="hidden" id="initial-state-companybrain-config" value="{cfg}">
<script>window.OC={{generateUrl:function(p){{return p}},requestToken:'t',getLanguage:function(){{return '{lang}'}}}};{prefs}</script>
{scripts}</body></html>'''
SCRIPTS = ['cb-i18n', 'cb-i18n-060', 'cb-galaxy', 'cb-avatar', 'cb-chat', 'cb-blackout', 'cb-app']


class H(BaseHTTPRequestHandler):
    def log_message(self, *a):
        pass

    def send(self, code, body, ctype='application/json'):
        if isinstance(body, (dict, list)):
            body = json.dumps(body).encode()
        elif isinstance(body, str):
            body = body.encode()
        self.send_response(code)
        self.send_header('Content-Type', ctype)
        self.send_header('Content-Length', str(len(body)))
        self.send_header('Cache-Control', 'no-store')
        self.end_headers()
        self.wfile.write(body)

    def do_POST(self):
        n = int(self.headers.get('Content-Length') or 0)
        self.rfile.read(n)
        u = urlparse(self.path)
        if u.path.endswith('/api/handover'):
            return self.send(200, {'path': '/Handover/Blackout-Anna.md', 'url': '/f/9001'})
        self.send(200, {'answer': [], 'sources': []})

    def do_GET(self):
        u = urlparse(self.path)
        q = {k: v[0] for k, v in parse_qs(u.query).items()}
        sc = STATE['scenario']
        p = u.path
        if p == '/__scenario':
            STATE['scenario'] = q.get('name', 'normal')
            return self.send(200, {'ok': True})
        if p == '/':
            lang = q.get('lang', 'it')
            cfg = base64.b64encode(json.dumps({'assistant_name': 'Neural Assist', 'assistant_look': 'nora', 'chat': True, 'ai': False}).encode()).decode()
            prefs = ''
            if q.get('reduced') == '1':
                prefs = ''
            scripts = ''.join(f'<script src="/js/{s}.js"></script>' for s in SCRIPTS if q.get('skip') != s)
            return self.send(200, PAGE.format(lang=lang, theme=q.get('theme', 'light'), cfg=cfg, prefs=prefs, scripts=scripts), 'text/html; charset=utf-8')
        if p.startswith('/js/') or p.startswith('/css/'):
            f = (ROOT / p.lstrip('/')).resolve()
            if ROOT in f.parents and f.is_file():
                return self.send(200, f.read_bytes(), 'application/javascript' if p.endswith('.js') else 'text/css')
            return self.send(404, 'nf', 'text/plain')
        if p.startswith('/avatar/') or p.startswith('/img/'):
            return self.send(200, PNG_AVATAR, 'image/svg+xml')
        if p.startswith('/f/'):
            return self.send(200, 'file', 'text/plain')
        if p.startswith('/apps/companybrain/api/'):
            a = p[len('/apps/companybrain/api/'):]
            if sc == 'slow':
                time.sleep(0.4)
            if a == 'status':
                return self.send(200, {'indexed': len(GAL['nodes']), 'known': len(GAL['nodes']), 'last': int(time.time()), 'ai': False})
            if a == 'galaxy':
                return self.send(500, {'error': 'x'}) if sc == 'nogalaxy' else self.send(200, GAL)
            if a == 'blackout/people':
                if sc == 'disabled':
                    return self.send(200, {'enabled': False})
                if sc == 'error':
                    return self.send(500, {'error': 'boom'})
                if sc == 'notfound':
                    return self.send(404, {'error': 'nf'})
                people, total = stats()
                if sc == 'empty':
                    people = []
                return self.send(200, {'enabled': True, 'people': [{k: v for k, v in x.items() if k != '_oi'} for x in people], 'totals': {'docs': total, 'people': len(people)}, 'truncated': False})
            if a == 'blackout/simulate':
                if sc == 'simerror':
                    return self.send(500, {'error': 'boom'})
                if sc == 'simdisabled':
                    return self.send(200, {'enabled': False})
                r = simulate(q.get('person', ''))
                return self.send(200, r) if r else self.send(404, {'error': 'unknown'})
            if a in ('decisions',):
                return self.send(200, {'decisions': [], 'deadlines': []})
            if a == 'handover':
                return self.send(200, {})
            return self.send(200, {})
        self.send(404, 'nf', 'text/plain')


def start(port=8870):
    srv = ThreadingHTTPServer(('127.0.0.1', port), H)
    threading.Thread(target=srv.serve_forever, daemon=True).start()
    return srv


if __name__ == '__main__':
    port = int(sys.argv[1]) if len(sys.argv) > 1 else 8870
    s = ThreadingHTTPServer(('127.0.0.1', port), H)
    print(f'mock on http://127.0.0.1:{port}/?lang=it&theme=dark#blackout')
    s.serve_forever()
