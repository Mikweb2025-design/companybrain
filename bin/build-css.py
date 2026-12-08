#!/usr/bin/env python3
"""css-src/companybrain.css -> css/companybrain.css, every selector scoped under #cb-root so the host theme's
generic button/input rules can never override the app (ID specificity)."""
import re, sys, pathlib
root = pathlib.Path(__file__).resolve().parent.parent
src = (root / 'css-src' / 'companybrain.css').read_text()
header = src[:src.index('*/') + 2] if src.lstrip().startswith('/*') else ''
src = re.sub(r'/\*.*?\*/', '', src, flags=re.S)

def scope(sel):
    out = []
    for s in sel.split(','):
        s = s.strip()
        if not s:
            continue
        out.append('#cb-root' + s if s.startswith('.cb-root') else '#cb-root ' + s)
    return ','.join(out)

def block_end(t, i):
    d = 0
    while i < len(t):
        if t[i] == '{': d += 1
        elif t[i] == '}':
            d -= 1
            if d == 0: return i
        i += 1
    raise SystemExit('unbalanced braces')

def walk(t):
    o, i = [], 0
    while i < len(t):
        j = t.find('{', i)
        if j < 0: break
        head = t[i:j].strip(); e = block_end(t, j); body = t[j + 1:e]
        if head.startswith('@keyframes'): o.append(head + '{' + body + '}')
        elif head.startswith('@media'): o.append(head + '{' + walk(body) + '}')
        else: o.append(scope(head) + '{' + body + '}')
        i = e + 1
    return '\n'.join(o)

(root / 'css').mkdir(exist_ok=True)
(root / 'css' / 'companybrain.css').write_text(header + '\n' + walk(src) + '\n')
print('css ok')
