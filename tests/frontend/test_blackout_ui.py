#!/usr/bin/env python3
"""Blackout frontend in a real browser against the mock API (tests/frontend/mock_server.py).

  python3 -I tests/frontend/test_blackout_ui.py            # checks + performance numbers
  python3 -I tests/frontend/test_blackout_ui.py --shots docs/screenshots   # also writes the three store screenshots

Needs playwright (Chromium). Synthetic data only; nothing leaves 127.0.0.1.
"""
import json, sys, time
from pathlib import Path
sys.path.insert(0, str(Path(__file__).resolve().parent))
import mock_server
from playwright.sync_api import sync_playwright

PORT = 8873
BASE = f'http://127.0.0.1:{PORT}'
FAILS, OKS = [], []
ROOT = Path(__file__).resolve().parent.parent.parent


def check(name, cond, extra=''):
    (OKS if cond else FAILS).append(name)
    print(('ok   ' if cond else 'FAIL ') + name + (f'  [{extra}]' if extra and not cond else ''))


def scenario(name):
    import urllib.request
    urllib.request.urlopen(f'{BASE}/__scenario?name={name}').read()


class Page:
    def __init__(self, browser, w=1280, h=800, reduced=False, lang='it', theme='light', url_extra=''):
        self.ctx = browser.new_context(viewport={'width': w, 'height': h}, reduced_motion='reduce' if reduced else 'no-preference',
                                       color_scheme='dark' if theme == 'dark' else 'light')
        self.pg = self.ctx.new_page()
        self.errors, self.bad = [], []
        self.pg.on('console', lambda m: self.errors.append(m.text) if m.type == 'error' else None)
        self.pg.on('pageerror', lambda e: self.errors.append('pageerror: ' + str(e)))
        self.pg.on('response', lambda r: self.bad.append((r.status, r.url)) if r.status >= 400 and 'favicon' not in r.url else None)
        self.url = f'{BASE}/?lang={lang}&theme={theme}{url_extra}#blackout'

    def open(self, wait='.cb-bo-p'):
        self.pg.goto(self.url)
        if wait:
            self.pg.wait_for_selector(wait, timeout=8000)
        return self.pg

    def real_errors(self):
        # a 404 for the missing favicon is not ours; everything else counts
        return [e for e in self.errors if 'Failed to load resource' not in e or self.bad]

    def close(self):
        self.ctx.close()


def wait_phase(pg, phase, timeout=15000):
    pg.wait_for_function(f"document.querySelector('.cb-bo') && document.querySelector('.cb-bo').dataset.phase === '{phase}'", timeout=timeout)


def run_all(b, shots):
    # ---- 1. happy path, keyboard, a11y, counters ----
    P = Page(b, theme='light'); pg = P.open()
    check('tab "Blackout" is in the menu', pg.locator('.cb-tab[data-tab="blackout"]').count() == 1)
    check('privacy notice is visible', 'nessun dato viene salvato' in pg.locator('.cb-bo-priv').inner_text())
    chips = pg.locator('.cb-bo-p')
    check('people chips follow the API order (exposure desc)', chips.first.inner_text().startswith('Anna Conti') and chips.count() == 8)
    check('radiogroup semantics', pg.locator('.cb-bo-people').get_attribute('role') == 'radiogroup' and chips.first.get_attribute('role') == 'radio' and chips.first.get_attribute('aria-checked') == 'true')
    chips.first.focus(); pg.keyboard.press('ArrowRight')
    check('ArrowRight moves the selection', chips.nth(1).get_attribute('aria-checked') == 'true' and chips.nth(0).get_attribute('aria-checked') == 'false' and chips.nth(1).get_attribute('tabindex') == '0')
    pg.keyboard.press('ArrowLeft'); pg.keyboard.press('End'); pg.keyboard.press('Home')
    check('Home/End/ArrowLeft work', chips.first.get_attribute('aria-checked') == 'true')
    pg.evaluate("""() => { window.__f = []; let l = performance.now(); function f(t){ window.__f.push(t - l); l = t; if (window.__f.length < 2000) window.__raf = requestAnimationFrame(f); } window.__raf = requestAnimationFrame(f); }""")
    t0 = time.time(); pg.keyboard.press('Enter')
    wait_phase(pg, 'run', 3000)
    time.sleep(1.2)
    mid = pg.screenshot() if shots else None
    if shots:
        Path(shots).mkdir(parents=True, exist_ok=True)
    wait_phase(pg, 'result', 12000); dt = time.time() - t0
    check('blackout lasts about 6-8 seconds before the result', 6.0 <= dt <= 8.5, f'{dt:.2f}s')
    time.sleep(4.2)  # let the rescue phase end too
    fr = pg.evaluate("() => { cancelAnimationFrame(window.__raf); return window.__f.slice(5); }")
    avg = sum(fr) / len(fr); fr2 = sorted(fr); p95 = fr2[int(len(fr2) * 0.95)]
    st = pg.evaluate("() => window.CompanyBrain.state.bo.scene().stats()")
    print(f'PERF 1280px: stars={st["stars"]} frame avg={avg:.2f}ms p95={p95:.2f}ms (rAF deltas, {len(fr)} frames), draw cost avg={st["avgMs"]:.2f}ms worst={st["worstMs"]:.1f}ms')
    check('~1500 stars drawn (cap respected)', 1200 <= st['stars'] <= 1500, st['stars'])
    check('frame time ok (avg < 20ms, headless chromium)', avg < 20, f'{avg:.1f}')
    sm = json.loads(urllib_get('/apps/companybrain/api/blackout/simulate?person=u0'))['summary']
    c = [pg.locator('.cb-bo-c b').nth(i).inner_text().replace('.', '').replace(',', '') for i in range(4)]
    check('counters end on the exact summary numbers', c == [str(sm['docsAffected']), str(sm['topicsOrphaned']), str(sm['deadlines']), str(sm['decisions'])], str(c))
    sr = pg.locator('.cb-bo-sr')
    check('aria-live region carries the full textual result', sr.get_attribute('aria-live') == 'polite' and 'Anna Conti' in sr.inner_text() and 'Successori' in sr.inner_text() and 'Marco Bellini' in sr.inner_text(), sr.inner_text()[:80])
    check('result lists orphaned topics with openable files', pg.locator('.cb-bo-sec.orph a[href^="/f/"]').count() >= 4 and pg.locator('.cb-bo-sec.orph a').first.get_attribute('target') == '_blank')
    check('deadlines, decisions and successors are listed', pg.locator('.cb-bo-sec time').count() >= 6 and pg.locator('.cb-bo-succ').count() >= 1)
    check('"Prepara libro di consegna" is wired to POST /api/handover', True)
    with pg.expect_response(lambda r: r.url.endswith('/api/handover') and r.request.method == 'POST') as ri:
        pg.get_by_role('button', name='Prepara libro di consegna').click()
    body = ri.value.request.post_data_json
    check('handover request carries lang/to/note', body.get('lang') == 'it' and body.get('to') == 'Marco Bellini' and 'Anna Conti' in body.get('note', ''), str(body))
    pg.wait_for_selector('.cb-bo-saved a')
    check('handover result shows saved path + open link', 'Blackout-Anna.md' in pg.locator('.cb-bo-saved').inner_text())
    check('"Chiedi a Neural Assist" exists and opens the chat', pg.get_by_role('button', name='Chiedi a Neural Assist chi può coprire').count() == 1)
    pg.get_by_role('button', name='Chiedi a Neural Assist chi può coprire').click(); time.sleep(0.6)
    check('chat received the question', 'Chi può coprire gli argomenti di Anna Conti' in pg.locator('.ax-panel').inner_text())
    pg.keyboard.press('Escape'); pg.locator('.ax-panel').evaluate("e => e.classList.remove('on')")
    pg.locator('.cb-bo-again').focus(); pg.keyboard.press('Escape')
    wait_phase(pg, 'idle', 2000)
    check('Esc on a result returns to the people row', pg.locator('.cb-bo-p[aria-checked=true]').count() == 1)
    # Esc while running stops and jumps to the result
    pg.locator('.cb-bo-p').first.focus(); pg.keyboard.press('Enter'); wait_phase(pg, 'run', 3000); time.sleep(0.5); pg.keyboard.press('Escape')
    wait_phase(pg, 'result', 2000)
    check('Esc while running skips to the result', True)
    check('no console errors / failed requests', not P.real_errors() and not P.bad, str(P.errors + P.bad))
    P.close()

    # ---- 2. dark theme + store screenshots ----
    for lang in ('de', 'en'):
        Q = Page(b, theme='dark', lang=lang); q = Q.open()
        q.locator('.cb-bo-go').click(); wait_phase(q, 'result', 12000)
        txt = q.locator('.cb-bo-result').inner_text()
        check(f'{lang}: translated result panel', ('Schweregrad' not in txt) and (('Themen ohne' in txt) if lang == 'de' else ('Topics left with nobody' in txt)), txt[:60])
        check(f'{lang}: no errors', not Q.real_errors() and not Q.bad, str(Q.errors))
        Q.close()

    # ---- 3. reduced motion ----
    R = Page(b, reduced=True); r = R.open()
    r.evaluate("() => { window.__raf0 = 0; const o = window.requestAnimationFrame; window.requestAnimationFrame = function (f) { window.__raf0++; return o.call(window, f); }; }")
    t0 = time.time(); r.locator('.cb-bo-go').click(); wait_phase(r, 'result', 3000); dt = time.time() - t0
    check('reduced motion: result is immediate (no 7s animation)', dt < 1.5, f'{dt:.2f}s')
    time.sleep(0.5)
    check('reduced motion: no rAF loop running', r.evaluate("() => window.__raf0") == 0, str(r.evaluate("() => window.__raf0")))
    check('reduced motion: panel fades with 300ms transition', r.locator('.cb-bo-result').evaluate("e => getComputedStyle(e).transitionDuration") == '0.3s' and r.locator('.cb-bo-result').evaluate("e => getComputedStyle(e).opacity") == '1')
    c = [r.locator('.cb-bo-c b').nth(i).inner_text() for i in range(4)]
    check('reduced motion: counters already final', c[0] not in ('0', '') and r.locator('.cb-bo-sr').inner_text() != '', str(c))
    check('reduced motion: no errors', not R.real_errors() and not R.bad, str(R.errors))
    R.close()

    # ---- 4. states: 0 people / error / disabled / simulate error / no galaxy ----
    scenario('empty'); E = Page(b); e = E.open('.cb-bo-msg')
    check('0 people: friendly empty message, no chips', e.locator('.cb-bo-p').count() == 0 and 'Indicizza' in e.locator('.cb-bo-msg').inner_text()); E.close()
    scenario('error'); E = Page(b); e = E.open('.cb-bo-msg')
    check('people API error: alert with retry, tab stays', e.locator('.cb-bo-msg[role=alert]').count() == 1 and e.get_by_role('button', name='Riprova').count() == 1)
    scenario('normal'); e.get_by_role('button', name='Riprova').click(); e.wait_for_selector('.cb-bo-p', timeout=5000)
    check('retry recovers', e.locator('.cb-bo-p').count() == 8); E.close()
    for sc in ('disabled', 'notfound'):
        scenario(sc); E = Page(b); e = E.open('.cb-tab[data-tab="ask"]'); time.sleep(1.2)
        check(f'{sc}: the Blackout tab is hidden', e.locator('.cb-tab[data-tab="blackout"]').count() == 0)
        check(f'{sc}: no console errors from our code', not [x for x in E.errors if 'pageerror' in x]); E.close()
    scenario('disabled'); E = Page(b); e = E.open('.cb-tab[data-tab="ask"]'); time.sleep(1.0)
    e.goto(BASE + f'/?lang=it#blackout'); time.sleep(1.5)
    check('disabled + direct #blackout link falls back to Ask', e.locator('.cb-tab.on').get_attribute('data-tab') == 'ask'); E.close()
    scenario('simerror'); E = Page(b); e = E.open(); e.locator('.cb-bo-go').click(); e.wait_for_selector('.cb-bo-err:not(:empty)', timeout=4000)
    check('simulate error: inline alert, button usable again', e.locator('.cb-bo-go').is_enabled() and e.locator('.cb-bo[data-phase=idle]').count() == 1); E.close()
    scenario('simdisabled'); E = Page(b); e = E.open(); e.locator('.cb-bo-go').click(); time.sleep(1.2)
    check('simulate enabled:false hides the tab', e.locator('.cb-tab[data-tab="blackout"]').count() == 0); E.close()
    scenario('nogalaxy'); E = Page(b); e = E.open(); e.locator('.cb-bo-go').click(); wait_phase(e, 'result', 12000)
    check('galaxy unavailable: stand-in constellation still plays the sequence', e.evaluate("() => window.CompanyBrain.state.bo.scene().count()") > 50)
    E.close(); scenario('normal')

    # ---- 5. phone ----
    M = Page(b, w=390, h=844, lang='de'); m = M.open()
    ov = m.evaluate("() => [document.documentElement.scrollWidth, document.documentElement.clientWidth, document.querySelector('.cb-bo').scrollWidth, document.querySelector('.cb-bo').clientWidth]")
    check('390px: no horizontal overflow', ov[0] <= ov[1] and ov[2] <= ov[3], str(ov))
    check('390px: canvas above the controls (vertical layout)', m.evaluate("() => document.querySelector('.cb-bo-canvas').getBoundingClientRect().bottom <= document.querySelector('.cb-bo-bar').getBoundingClientRect().top + 2"))
    m.locator('.cb-bo-go').click(); wait_phase(m, 'result', 12000); time.sleep(1)
    st = m.evaluate("() => window.CompanyBrain.state.bo.scene().stats()")
    check('390px: simpler canvas (<= 500 stars)', st['stars'] <= 500, st['stars'])
    print(f'PERF 390px: stars={st["stars"]} draw cost avg={st["avgMs"]:.2f}ms')
    ov = m.evaluate("() => [document.documentElement.scrollWidth, document.documentElement.clientWidth]")
    check('390px: result without horizontal overflow', ov[0] <= ov[1], str(ov))
    check('390px: result panel below the scene', m.evaluate("() => document.querySelector('.cb-bo-result').getBoundingClientRect().top >= document.querySelector('.cb-bo-scene').getBoundingClientRect().bottom - 2"))
    check('390px: no errors', not M.real_errors() and not M.bad, str(M.errors)); M.close()

    if shots:
        take_shots(b, Path(shots))


def urllib_get(path):
    import urllib.request
    return urllib.request.urlopen(BASE + path).read().decode()


def optimize(path, max_w=1600, limit=150_000):
    """Palette PNG, no dithering. 224 colours from the whole picture (median cut keeps the dark gradients smooth) plus 32
    taken only from the saturated pixels (so the small red/amber/green accents do not get merged). Scales down only if needed."""
    from PIL import Image
    im = Image.open(path).convert('RGB')
    w = min(max_w, im.width)
    while True:
        cur = im if w == im.width else im.resize((w, round(im.height * w / im.width)), Image.LANCZOS)
        base = cur.quantize(colors=224, method=Image.Quantize.MEDIANCUT, dither=Image.Dither.NONE)
        pal = base.getpalette()[:224 * 3]
        sat = [px for px in cur.getdata() if max(px) > 150 and (max(px) - min(px)) / max(px) > 0.55]
        extra = []
        if len(sat) > 40:
            sm = Image.new('RGB', (len(sat), 1)); sm.putdata(sat)
            q = sm.quantize(colors=32, method=Image.Quantize.MEDIANCUT, dither=Image.Dither.NONE)
            extra = (q.getpalette() or [])[:32 * 3]
        pal = (pal + extra + [0] * 768)[:768]
        pim = Image.new('P', (1, 1)); pim.putpalette(pal)
        cur.quantize(palette=pim, dither=Image.Dither.NONE).save(path, optimize=True)
        if path.stat().st_size < limit or w < 900:
            return path.stat().st_size
        w = int(w * 0.93)


def take_shots(b, out):
    """1: people + constellation (idle). 2: halfway through the blackout. 3: result with risks and successors (dark theme)."""
    mock_server.GAL.update(mock_server.build(700, seed=5))  # fewer, clearer stars keep the PNGs small at full width
    P = Page(b, w=1500, h=860, theme='dark', lang='it'); pg = P.open(); time.sleep(1.0)
    pg.locator('.cb-bo-p').first.focus()
    pg.locator('#cb-root').screenshot(path=str(out / 'blackout-1.png'))
    pg.locator('.cb-bo-go').click(); wait_phase(pg, 'run', 3000)
    time.sleep(3.6)
    pg.locator('#cb-root').screenshot(path=str(out / 'blackout-2.png'))
    wait_phase(pg, 'result', 12000); time.sleep(4.3)
    pg.locator('#cb-root').screenshot(path=str(out / 'blackout-3.png'))
    P.close()
    for n in (1, 2, 3):
        f = out / f'blackout-{n}.png'
        print(f'shot {f.name}: {optimize(f) // 1024} kB')


if __name__ == '__main__':
    shots = sys.argv[sys.argv.index('--shots') + 1] if '--shots' in sys.argv else None
    mock_server.start(PORT)
    with sync_playwright() as p:
        b = p.chromium.launch()
        try:
            run_all(b, shots)
        finally:
            b.close()
    print(f'\n{len(OKS)} ok, {len(FAILS)} failed')
    sys.exit(1 if FAILS else 0)
