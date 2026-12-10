#!/usr/bin/env python3
"""Browser QA of every page: tour, ask, chat, galaxy, decisions, checks, handover, admin, light/dark, 390 px, console errors, XSS probe.
    python3 tests/e2e/qa_playwright.py http://localhost:8851 outdir [shots]
Needs: demo data (tests/e2e/demo_data.py), python3 playwright with chromium."""
import sys, os, json, time
sys.path.insert(0, os.path.dirname(__file__))
from playwright.sync_api import sync_playwright

BASE, OUT = sys.argv[1].rstrip('/'), sys.argv[2]
CONTAINER = sys.argv[3] if len(sys.argv) > 3 else None   # container name: lets the script plant hostile file names for the XSS probe
from nc import NC
os.makedirs(OUT, exist_ok=True)
errors, bad = [], []


def check(name, cond, detail=''):
    print(('  ok   ' if cond else '  FAIL ') + name + ('' if cond else '   -> ' + str(detail)[:200]))
    if not cond:
        bad.append(name)


def login(page, user, pw):
    page.goto(BASE + '/login')
    page.fill('input[name=user]', user)
    page.fill('input[name=password]', pw)
    page.click('button[type=submit]')
    page.wait_for_url('**/apps/**', timeout=30000)


def watch(page, tag):
    page.on('console', lambda m: errors.append((tag, m.type, m.text)) if m.type in ('error',) and 'user status' not in m.text and 'Failed to load resource' not in m.text else None)  # Nextcloud core noise (user_status); real 4xx/5xx are caught by the response hook
    page.on('pageerror', lambda e: errors.append((tag, 'pageerror', str(e))))
    page.on('response', lambda r: errors.append((tag, 'http%d' % r.status, r.url)) if r.status >= 400 and 'user_status' not in r.url else None)
    page.on('requestfailed', lambda r: errors.append((tag, 'requestfailed', r.url)) if 'companybrain' in r.url else None)


with sync_playwright() as p:
    b = p.chromium.launch()
    for scheme, vp, tag in (('light', {'width': 1280, 'height': 800}, 'desk-light'), ('dark', {'width': 1280, 'height': 800}, 'desk-dark'), ('light', {'width': 390, 'height': 844}, 'mobile')):
        ctx = b.new_context(viewport=vp, color_scheme=scheme, locale='en-US')
        page = ctx.new_page()
        watch(page, tag)
        login(page, 'luca', 'Pw-luca-Brain-9x')
        page.evaluate("localStorage.removeItem('cb-tour')")
        page.goto(BASE + '/index.php/apps/companybrain/')
        page.wait_for_selector('#cb-root .cb-tabs', timeout=30000)
        page.wait_for_timeout(1500)
        check(tag + ': tour starts on first visit', page.locator('.cb-tour').count() == 1)
        if tag == 'desk-light':
            page.screenshot(path=f'{OUT}/0-tour.png')
        n = 1
        while page.locator('.cb-tour').count() and n < 14:
            btn = page.locator('.cb-tour-card button:not(.cb-tskip):not(.try)').last
            btn.click(); page.wait_for_timeout(150); n += 1
        check(tag + ': tour can be completed', page.locator('.cb-tour').count() == 0, n)
        # ask
        page.fill('.cb-q', 'Stundensatz Preisliste')
        page.keyboard.press('Enter')
        page.wait_for_selector('.cb-ans, .cb-src', timeout=20000)
        page.wait_for_timeout(500)
        check(tag + ': ask shows sources', page.locator('[id^=cb-src-]').count() >= 1)
        # chat
        chat = page.locator('.ax-fab, .ax-launch, [class*=ax-fab]').first
        if chat.count():
            chat.click(); page.wait_for_timeout(500)
            inp = page.locator('.ax-form input').first
            if inp.count():
                inp.fill('Welche Fristen kommen?'); page.keyboard.press('Enter'); page.wait_for_timeout(2500)
                if tag == 'desk-light':
                    page.screenshot(path=f'{OUT}/1-chat.png')
                check(tag + ': chat answers', page.locator('.ax-msg.bot').count() >= 2)
        else:
            check(tag + ': chat launcher present', False)
        for key in ('galaxy', 'decisions', 'checks', 'handover'):
            if page.locator('.ax-panel.on').count():  # the assistant covers the whole screen on phones
                page.locator('.ax-panel.on .ax-ico', has_text='×').click(); page.wait_for_timeout(300)
            page.click(f'.cb-tab[data-tab={key}]')
            page.wait_for_timeout(2500 if key == 'galaxy' else 1200)
            check(tag + f': {key} renders', page.locator('#cb-root').inner_text().strip() != '')
            if tag == 'desk-light' and key in ('galaxy', 'checks'):
                page.screenshot(path=f'{OUT}/{2 if key == "galaxy" else 3}-{key}.png')
            if tag == 'mobile':
                page.screenshot(path=f'{OUT}/m-{key}.png')
            ov = page.evaluate("document.documentElement.scrollWidth > window.innerWidth + 2")
            check(tag + f': {key} has no horizontal overflow', not ov)
        ctx.close()
    # admin settings page
    ctx = b.new_context(viewport={'width': 1280, 'height': 800}, locale='en-US')
    page = ctx.new_page(); watch(page, 'admin')
    login(page, 'admin', 'Adm1n-Brain-pw')
    page.goto(BASE + '/index.php/settings/admin/companybrain')
    page.wait_for_selector('#cb-admin input, #cb-admin select', timeout=30000)
    check('admin settings page renders', page.locator('#cb-admin').inner_text().strip() != '')
    page.screenshot(path=f'{OUT}/admin.png')
    ctx.close()
    # XSS probe: hostile file name and text must show as text
    if CONTAINER:
        N = NC(CONTAINER, int(BASE.rsplit(':', 1)[1])); N.pw['luca'] = 'Pw-luca-Brain-9x'
        N.put('luca', 'Projekte/xssprobe.md', 'xssprobe Ansprechpartner: Evil Person. <img src=x onerror=window.__xss=1> <script>window.__xss=1</script> Wir haben beschlossen, <img src=x onerror=window.__xss=1> zu tun.')
        for nm in ('xssprobe"onmouseover="window.__xss=1.md', 'x-<img src=x onerror=window.__xss=1>.md'):
            N.put('luca', 'Projekte/' + nm, 'xssprobe name test Wir haben beschlossen, es zu tun.')
        N.occ('companybrain:index', 'luca')
    ctx = b.new_context(viewport={'width': 1280, 'height': 800}, locale='en-US')
    ctx.add_init_script("try{localStorage.setItem('cb-tour','1')}catch(e){}")
    page = ctx.new_page(); watch(page, 'xss')
    login(page, 'luca', 'Pw-luca-Brain-9x')
    page.goto(BASE + '/index.php/apps/companybrain/')
    page.wait_for_selector('#cb-root .cb-tabs')
    page.evaluate("window.__xss = 0")
    page.fill('.cb-q', 'xssprobe')
    page.keyboard.press('Enter')
    page.wait_for_timeout(2500)
    txt = page.locator('#cb-root').inner_text()
    check('XSS: the hostile files were found by the probe query (not vacuous)', (not CONTAINER) or 'x-<img' in txt or 'onerror' in txt, txt[:80])
    check('XSS: hostile file/sentence text is shown as text, no script ran', page.evaluate('window.__xss') == 0 and page.locator('#cb-root img[src="x"]').count() == 0, txt[:120])
    page.click('.cb-tab[data-tab=galaxy]'); page.wait_for_timeout(2500)
    check('XSS: galaxy', page.evaluate('window.__xss') == 0)
    ctx.close()
    b.close()

# CSP violations show up as console errors
csp = [e for e in errors if 'Content Security Policy' in e[2] or 'Refused' in e[2]]
check('no CSP violations', not csp, csp[:2])
check('no JS errors / failed requests / page errors', not errors, errors[:5])
print('\nQA: %d failed' % len(bad))
sys.exit(1 if bad else 0)
