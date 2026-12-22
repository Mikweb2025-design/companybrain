/* SPDX-License-Identifier: AGPL-3.0-or-later
 * Storyline: the history of a topic as a river you can scrub. Everything drawn comes from POST /api/storyline (documents the user may open now);
 * all document text goes into the page as text, never as HTML. */
(function (root) {
  'use strict';
  var DAY = 86400000, NS = 'http://www.w3.org/2000/svg';

  // ---------- pure helpers ----------
  function num(iso) { var p = String(iso).split('-'); return Math.round(Date.UTC(+p[0], +p[1] - 1, +p[2]) / DAY); }
  function iso(n) { return new Date(n * DAY).toISOString().slice(0, 10); }
  function has(p, f) { return p.flags.indexOf(f) >= 0; }

  /** Known and valid on a day. Same rules as Domain/Storyline::asOf in PHP (shared fixture: tests/fixtures/storyline-asof.json). */
  function asOf(story, day) {
    var values = [], people = [], decisions = [], docs = [];
    story.threads.concat(story.singles).forEach(function (t) {
      var now = null, next = null, prop = null;
      t.points.forEach(function (p, i) {
        if (p.day > day) return;
        if (has(p, 'tentative')) prop = i; else if (p.at <= day) now = i; else if (next === null) next = i;
      });
      if (prop !== null) [now, next].forEach(function (i) { if (i !== null && prop !== null && t.points[i].day >= t.points[prop].day) prop = null; });
      if (now !== null || next !== null || prop !== null) values.push({ id: t.id, now: now, next: next, prop: prop });
    });
    story.people.forEach(function (p) { if (p.stretches.some(function (s) { return s.from <= day && day <= s.to; })) people.push(p.name); });
    story.decisions.forEach(function (d, i) { if (d.day <= day) decisions.push(i); });
    story.docs.forEach(function (d) { if (d.day <= day) docs.push(d.id); });
    return { values: values, decisions: decisions, people: people, docs: docs };
  }
  /** Smoothed number of documents around day n (gaussian window of w days). */
  function density(days, n, w) { var s = 0; days.forEach(function (d) { var z = (d - n) / w; if (z > -4 && z < 4) s += Math.exp(-z * z / 2); }); return s; }
  /** Every day on which something happens, ascending. */
  function events(story) {
    var set = {};
    story.docs.forEach(function (d) { set[d.day] = 1; });
    story.decisions.forEach(function (d) { set[d.day] = 1; });
    story.threads.concat(story.singles).forEach(function (t) { t.points.forEach(function (p) { set[p.at] = 1; }); });
    return Object.keys(set).sort().map(num);
  }

  // ---------- view ----------
  function view(el, X) {
    var h = X.h, t = X.t, LANG = root.CBI.lang, alive = true, story = null, ui = null, raf = 0, timer = 0, reqNo = 0;
    var calm = !!(root.matchMedia && root.matchMedia('(prefers-reduced-motion: reduce)').matches);
    var nf0 = new Intl.NumberFormat(LANG, { maximumFractionDigits: 2 }), nf2 = new Intl.NumberFormat(LANG, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    var df = new Intl.DateTimeFormat(LANG, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }), dl = new Intl.DateTimeFormat(LANG, { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });
    var dm = new Intl.DateTimeFormat(LANG, { month: 'short', timeZone: 'UTC' }), ds = new Intl.DateTimeFormat(LANG, { day: 'numeric', month: 'short', timeZone: 'UTC' });
    function dShort(s) { return df.format(new Date((typeof s === 'number' ? s : num(s)) * DAY)); }
    function dLong(s) { return dl.format(new Date((typeof s === 'number' ? s : num(s)) * DAY)); }
    function count(k, n) { return n === 1 ? t(k + '1') : t(k, { n: n }); }
    function span(days) { return days >= 60 ? t('sl_mon', { n: Math.round(days / 30.44) }) : t('sl_day_n', { n: days }); }
    function link(d, cls) { return h('a', { class: 'cb-link' + (cls ? ' ' + cls : ''), href: d.url, target: '_blank', rel: 'noopener', text: d.name }); }

    function amount(p, per) {
      if (p.kind === 'date') return dShort(p.value);
      var v = p.shown, n = Math.abs(v - Math.round(v)) < 0.005 ? nf0.format(v) : nf2.format(v);
      var u = { EUR: '€', USD: '$', GBP: '£', CHF: 'CHF', '%': '%' }[p.unit] || t('sl_u_' + p.unit + (v === 1 ? '1' : ''));
      return n + '\u00a0' + u + (per ? '/' + ({ h: 1, month: 1, day: 1, year: 1, pc: 1 }[per] ? t('sl_p_' + per) : per.replace('m2', 'm²').replace('m3', 'm³')) : '');
    }
    function deltaText(p) {
      if (p.fresh) return t('sl_fresh');
      if (!p.delta) return '';
      var s = p.delta > 0 ? '+' : '−', a = Math.abs(p.delta);
      if (p.kind === 'date') return s + nf0.format(a) + ' ' + t(a === 1 ? 'sl_u_day1' : 'sl_u_day');
      if (p.kind === 'pct') return s + t(a === 1 ? 'sl_pp1' : 'sl_pp', { n: nf0.format(a) });
      // a term in the same unit reads better as a difference; "28 days -> 3 months" as the former value
      if (p.kind === 'time') return p.prev && p.prev.unit === p.unit ? s + nf0.format(Math.abs(p.shown - p.prev.shown)) + '\u00a0' + t('sl_u_' + p.unit + (Math.abs(p.shown - p.prev.shown) === 1 ? '1' : '')) : p.prev ? t('sl_was', { v: amount(p.prev, '') }) : '';
      return p.pct != null ? s + nf0.format(Math.abs(p.pct)) + '\u00a0%' : '';
    }
    function flagNotes(p) { return p.flags.map(function (f) { return h('span', { class: 'cb-sl-flag', text: t('sl_f_' + f) }); }); }

    // form
    var input = h('input', { class: 'cb-q', type: 'search', placeholder: t('sl_ph'), 'aria-label': t('sl_ph'), maxlength: '120', autocomplete: 'off', value: X.S.topic || null });
    var out = h('div', { class: 'cb-sl-out' }), chips = h('div', { class: 'cb-chips cb-sl-chips' });
    var form = h('form', { class: 'cb-ask', onsubmit: function (e) { e.preventDefault(); load(input.value); } }, [X.icon('search'), input, h('button', { class: 'cb-go', type: 'submit', text: t('sl_make') })]);
    el.appendChild(h('section', { class: 'cb-page cb-sl' }, [h('h2', { text: t('sl_title') }), h('p', { class: 'cb-soft', text: t('sl_sub') }), form, chips, out]));

    function load(q) {
      q = String(q || '').trim(); if (!q) { input.focus(); return; }
      stop(); input.value = q; X.S.topic = q; ui = null; story = null;
      var no = ++reqNo;
      X.clear(chips); X.clear(out); out.appendChild(X.loader());
      X.api('POST', '/api/storyline', { q: q }).then(function (r) {
        if (!alive || no !== reqNo) return;
        story = r; story.threads.forEach(function (th) { var last = null; th.points.forEach(function (p) { p.prev = last; if (!has(p, 'tentative')) last = p; }); }); X.clear(out); render();
      }).catch(function () { if (alive && no === reqNo) { X.clear(out); out.appendChild(h('div', { class: 'cb-card cb-empty', text: t('err') })); } });
    }
    function suggest() {
      var no = reqNo;
      X.api('GET', '/api/storyline/topics').then(function (r) {
        if (!alive || no !== reqNo || !r.topics || !r.topics.length) return;
        chips.appendChild(h('span', { class: 'cb-sl-try', text: t('sl_try') }));
        r.topics.forEach(function (q) { chips.appendChild(h('button', { type: 'button', class: 'cb-ex', text: q, onclick: function () { load(q); } })); });
      }).catch(function () { /* optional */ });
    }

    function render() {
      if (story.empty) { out.appendChild(h('div', { class: 'cb-card cb-empty' }, [h('p', { text: t('sl_none', { q: story.q }) }), h('p', { text: t('sl_none_h') })])); suggest(); return; }
      var byId = {}; story.docs.forEach(function (d) { byId[d.id] = d; });
      var changed = story.threads.filter(function (x) { return x.changes > 0; }).length, lastQ = story.quiet[story.quiet.length - 1];
      var facts = [story.docs.length === 1 ? t('sl_s_doc1') : t('sl_s_docs', { n: story.docs.length }), count('sl_s_dec', story.decisions.length), changed ? count('sl_s_chg', changed) : null].filter(Boolean);
      out.appendChild(h('header', { class: 'cb-sl-head' }, [h('div', {}, [
        h('h3', { text: story.q }),
        h('p', { text: t('sl_s_first', { d: dLong(story.docs[0].day) }) + ' ' + facts.join(' · ') + '.' + (lastQ && lastQ.open ? ' ' + t('sl_s_quiet', { d: dLong(lastQ.from) }) : '') }),
      ]), saver()]));
      if (story.notes.truncated) out.appendChild(h('p', { class: 'cb-sl-warn cb-sl-top', text: t('sl_note_trunc', { n: story.notes.total }) }));
      if (story.docs.length < 3 && !story.threads.length) out.appendChild(h('p', { class: 'cb-sl-thin', text: t('sl_thin') }));
      else { ui = stage(byId); out.appendChild(ui.el); }
      out.appendChild(threadsSection(byId));
      out.appendChild(h('div', { class: 'cb-sl-two' }, [peopleSection(byId), docsSection()]));
      out.appendChild(notes());
      if (ui) { ui.draw(); ui.set(ui.max, true); }
    }

    var saveLabel = null;
    function saver() {
      var msg = h('div', { class: 'cb-saved', role: 'status' });
      saveLabel = h('span', { text: t('sl_save') });
      var btn = h('button', { class: 'cb-btn', type: 'button', onclick: function () {
        btn.disabled = true;
        X.api('POST', '/api/storyline/save', { q: story.q, lang: LANG, day: ui && ui.mode() === 'asof' ? iso(ui.at()) : '' }).then(function (s) {
          btn.disabled = false; X.clear(msg); msg.appendChild(h('span', { class: 'cb-ok' }, [X.icon('check'), t('sl_saved', { p: s.path }) + ' ', h('a', { class: 'cb-link', href: s.url, target: '_blank', rel: 'noopener', text: t('open') })]));
        }).catch(function () { btn.disabled = false; msg.textContent = t('err'); });
      } }, [saveLabel]);
      function to(tab, key) { return h('button', { type: 'button', class: 'cb-link', text: t(key), onclick: function () { X.S.topic = story.q; X.S.carry = story.q; X.go(tab); } }); }
      return h('div', { class: 'cb-sl-acts' }, [btn, msg, h('div', { class: 'cb-sl-links' }, [h('span', { text: t('sl_more') }), to('briefing', 'sl_l_briefing'), to('decisions', 'sl_l_decisions'), to('checks', 'sl_l_checks')])]);
    }

    // ---------- the river ----------
    function s(tag, a, kids) { var e = document.createElementNS(NS, tag); Object.keys(a || {}).forEach(function (k) { if (a[k] != null) { if (k === 'text') e.textContent = a[k]; else e.setAttribute(k, a[k]); } }); (kids || []).forEach(function (c) { if (c) e.appendChild(c); }); return e; }

    function stage(byId) {
      var ev = events(story), first = ev[0], today = num(story.today), max = Math.max(today, Math.min(ev[ev.length - 1], today + 366));
      var min = first - Math.max(6, Math.round((max - first) * 0.025)); if (max - min < 30) min = max - 30;
      var docDays = story.docs.map(function (d) { return num(d.day); }), cur = max, mode = 'film', panelKey = '', G = null, playing = false;
      var svgBox = h('div', { class: 'cb-sl-chart' }), panel = h('aside', { class: 'cb-sl-panel' });
      var playBtn = h('button', { type: 'button', class: 'cb-sl-play', 'aria-label': t('sl_play'), title: t('sl_play'), onclick: function () { if (playing) stop(); else play(); } });
      function glyph(on) { X.clear(playBtn); var g = s('svg', { viewBox: '0 0 24 24', width: 20, height: 20, 'aria-hidden': 'true' }, on ? [s('path', { d: 'M7 5h3.5v14H7zM13.5 5H17v14h-3.5z', fill: 'currentColor' })] : [s('path', { d: 'M8 4.8v14.4L19.5 12z', fill: 'currentColor' })]); playBtn.appendChild(g); var l = t(on ? 'sl_pause' : 'sl_play'); playBtn.setAttribute('aria-label', l); playBtn.title = l; }
      function stepBtn(dir, key, d) { return h('button', { type: 'button', class: 'cb-sl-step', 'aria-label': t(key), title: t(key), onclick: function () { stop(); hop(dir); } }, [s('svg', { viewBox: '0 0 24 24', width: 18, height: 18, fill: 'none', stroke: 'currentColor', 'stroke-width': 2, 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': 'true' }, [s('path', { d: d })])]); }
      var range = h('input', { type: 'range', class: 'cb-sl-range', min: String(min), max: String(max), step: '1', 'aria-label': t('sl_scrub'), oninput: function () { stop(); set(+range.value); } });
      var date = h('input', { type: 'date', class: 'cb-in cb-sl-date', min: iso(min), max: iso(max), 'aria-label': t('sl_date'), onchange: function () { var v = date.value; if (!/^\d{4}-\d{2}-\d{2}$/.test(v)) return; stop(); cur = Math.max(min, Math.min(max, num(v))); setMode('asof'); } });
      var seg = h('div', { class: 'cb-sl-seg', role: 'group', 'aria-label': t('sl_mode') }, ['film', 'asof'].map(function (m) { return h('button', { type: 'button', 'data-m': m, 'aria-pressed': m === mode ? 'true' : 'false', text: t('sl_' + m), onclick: function () { stop(); setMode(m); } }); }));
      var bar = h('div', { class: 'cb-sl-bar' }, [playBtn, stepBtn(-1, 'sl_prev', 'M15 6l-6 6 6 6'), stepBtn(1, 'sl_next', 'M9 6l6 6-6 6'), seg, date, range]);
      var legend = h('div', { class: 'cb-sl-legend' }, [
        lg('river', 'sl_lg_river'), story.decisions.length ? lg('stone', 'sl_lg_stone') : null,
        story.threads.some(function (x) { return x.points.some(function (p) { return has(p, 'tentative'); }); }) ? lg('prop', 'sl_lg_prop') : null,
        story.threads.length ? lg('dash', 'sl_lg_dash') : null]);
      function lg(c, k) { return h('span', {}, [h('i', { class: 'lg-' + c }), t(k)]); }
      var box = h('section', { class: 'cb-card cb-sl-stage' }, [h('div', { class: 'cb-sl-left' }, [bar, svgBox, legend]), panel]);
      glyph(false);

      function draw() {
        var W = Math.max(260, Math.floor(svgBox.clientWidth)); if (!W) return;
        var small = W < 480, L = 8, R = W - 12, Y0 = 30;
        function x(n) { return L + (R - L) * (n - min) / (max - min); }
        function inv(px) { return Math.round(min + (max - min) * Math.max(0, Math.min(1, (px - L) / (R - L)))); }
        var lanes = story.people.filter(function (p) { return p.stretches.some(function (z) { return num(z.to) >= min; }); }).slice(0, small ? 3 : 4);
        var bw = Math.max(9, (max - min) / 42), peak = 0, N = Math.max(60, Math.round(W / 5)), pts = [], i;
        for (i = 0; i <= N; i++) { var n = min + (max - min) * i / N, f = density(docDays, n, bw); peak = Math.max(peak, f); pts.push([x(n), f, n]); }
        var laneGap = 23, topH = lanes.length * laneGap + 12, HALF = small ? 32 : 42, cyBase = Y0 + topH + HALF + 12;
        function cy(n) { return cyBase + 8 * Math.sin((n - min) / (max - min) * 7.6 + 0.6); }
        function half(n) { return 2.5 + Math.pow(density(docDays, n, bw) / peak, 0.7) * HALF * (n > today ? 0.4 : 1); }
        var up = pts.map(function (p) { return [p[0], cy(p[2]) - half(p[2])]; }), lo = pts.map(function (p) { return [p[0], cy(p[2]) + half(p[2])]; }).reverse();
        function line(a) { return a.map(function (p, k) { return (k ? 'L' : 'M') + p[0].toFixed(1) + ' ' + p[1].toFixed(1); }).join(''); }
        var riverEnd = cyBase + HALF + 30, laneH = 88, threads = story.threads.slice(0, 6), H = riverEnd + threads.length * laneH + 30, axisY = H - 24;

        var svg = s('svg', { viewBox: '0 0 ' + W + ' ' + H, width: W, height: H, class: 'cb-sl-svg', role: 'img', 'aria-label': t('sl_chart', { q: story.q, a: dLong(first), b: dLong(max), n: story.docs.length, d: story.decisions.length, v: story.threads.length + story.singles.length }) });
        var defs = s('defs', {}, [s('clipPath', { id: 'cb-sl-clip' }, [s('path', { d: line(up) + line(lo).replace('M', 'L') + 'Z' })])]); svg.appendChild(defs);

        // time axis
        var steps = [1, 2, 3, 6, 12, 24, 60, 120], perMonth = (R - L) / ((max - min) / 30.44), st = steps[steps.length - 1];
        for (i = 0; i < steps.length; i++) if (perMonth * steps[i] >= 54) { st = steps[i]; break; }
        var d0 = new Date(min * DAY), y = d0.getUTCFullYear(), m = 0, grid = s('g', { class: 'grid' });
        for (;;) {
          var tick = Math.round(Date.UTC(y, m, 1) / DAY); if (tick > max) break;
          if (tick >= min) {
            var tx = x(tick), yr = m === 0;
            grid.appendChild(s('line', { x1: tx, x2: tx, y1: Y0, y2: axisY, class: yr ? 'yr' : '' }));
            if (tx < R - 14) grid.appendChild(s('text', { x: tx + 4, y: axisY + 15, class: yr ? 'yr' : '', text: yr ? String(y) : dm.format(new Date(tick * DAY)) }));
          }
          m += st; while (m > 11) { m -= 12; y++; }
        }
        grid.appendChild(s('line', { x1: L, x2: R, y1: axisY, y2: axisY, class: 'base' }));
        svg.appendChild(grid);

        // river
        svg.appendChild(s('path', { class: 'river', d: line(up) + line(lo).replace('M', 'L') + 'Z' }));
        var flow = s('g', { class: 'flow', 'clip-path': 'url(#cb-sl-clip)' });
        [-0.62, -0.25, 0.18, 0.55].forEach(function (k, j) { flow.appendChild(s('path', { class: 'f' + j, d: line(pts.map(function (p) { return [p[0], cy(p[2]) + k * half(p[2])]; })) })); });
        svg.appendChild(flow);
        var drops = s('g', { class: 'drops' });
        story.docs.forEach(function (d, k) { var n = num(d.day), j = ((k * 37) % 17) / 17 - 0.5; drops.appendChild(s('circle', { cx: x(n), cy: cy(n) + j * 1.1 * half(n), r: d.about ? 2.4 : 1.7 })); });
        svg.appendChild(drops);
        story.quiet.forEach(function (g) {
          var a = x(num(g.from)), b = x(num(g.to)), txt = t('sl_quiet', { n: span(g.days) }); if (b - a < txt.length * 6.2) return;
          var low = 0, mx = (a + b) / 2, tw = txt.length * 3.1; pts.forEach(function (p) { if (Math.abs(p[0] - mx) <= tw) low = Math.max(low, cy(p[2]) + half(p[2])); }); svg.appendChild(s('text', { class: 'quiet', x: (a + b) / 2, y: low + 15, 'text-anchor': 'middle', text: txt }));
        });

        // people along the upper bank (a calmer copy of it, so that lanes stay readable)
        function calmHalf(n) { var q = 0, c = 0; for (var z = -4; z <= 4; z++) { q = Math.max(q, half(n + z * bw * 0.45) * (1 - Math.abs(z) * 0.07)); c += half(n + z * bw * 0.45); } return q * 0.6 + c / 9 * 0.4; }
        var names = [];
        lanes.forEach(function (p, k) {
          function py(n) { return cy(n) - calmHalf(n) - 12 - k * laneGap; }
          function bank(a, b) { var q = [], c = Math.max(2, Math.ceil((x(b) - x(a)) / 5)); for (var z = 0; z <= c; z++) { var n = a + (b - a) * z / c; q.push([x(n), py(n)]); } return q; }
          var g = s('g', { class: 'person c' + k });
          p.stretches.forEach(function (z) { var a = num(z.from), b = num(z.to), pad = 5 * (max - min) / (R - L); if (x(b) - x(a) < 10) { a -= pad; b += pad; } a = Math.max(min, a); b = Math.min(max, b); g.appendChild(s('path', { d: line(bank(a, b)) })); });
          var need = p.name.length * 6.7 + 4, big = p.stretches.slice().sort(function (a, b) { return b.docs - a.docs || (a.from < b.from ? -1 : 1); })[0];
          var ax = Math.max(L, Math.min(x(num(big.from)) - 2, R - need)), perPx = (max - min) / (R - L), ty = 1e9;
          for (var z = 0; z <= need; z += 4) ty = Math.min(ty, py(Math.min(max, min + (ax - L + z) * perPx)));
          names.push(s('text', { class: 'pname', x: ax, y: ty - 7, text: p.name }));
          svg.appendChild(g);
        });

        names.forEach(function (e) { svg.appendChild(e); });

        // decisions as stones
        var placed = [], stones = s('g', { class: 'stones' });
        story.decisions.forEach(function (d, k) {
          var n = num(d.day); if (n < min) return;
          var px = x(n), off = 0, free = [0, -15, 15, -30, 30].some(function (o) { off = o; return !placed.some(function (q) { return Math.abs(q[0] - px) < 15 && Math.abs(q[1] - o) < 14; }); });
          if (!free) return; // no room left at this spot: the panel and the lists still have every decision
          placed.push([px, off]);
          var a = 6.2 + (k * 7 % 5) * 0.45, b = 5 + (k * 5 % 4) * 0.4, c = cy(n) + off;
          var e = s('path', { 'data-n': n, class: 'stone', d: 'M' + (px - a) + ' ' + c + 'c0 ' + (-b * 1.2) + ' ' + a * 0.7 + ' ' + (-b * 1.35) + ' ' + a * 1.15 + ' ' + (-b * 1.2) + 's' + a * 0.9 + ' ' + b * 0.6 + ' ' + a * 0.85 + ' ' + b * 1.35 + 's' + (-a * 0.5) + ' ' + b * 0.95 + ' ' + (-a * 1.1) + ' ' + b * 0.95 + 's' + (-a * 0.9) + ' ' + (-b * 0.4) + ' ' + (-a * 0.9) + ' ' + (-b * 1.1) + 'z' }, [s('title', { text: dShort(d.day) + ': ' + d.text })]);
          stones.appendChild(e);
        });
        svg.appendChild(stones);

        // value threads
        threads.forEach(function (th, k) {
          var top = riverEnd + k * laneH, a = top + 50, b = top + 74, firm = th.points.filter(function (p) { return !has(p, 'tentative'); }), all = th.points.map(function (p) { return p.y; });
          var lowV = Math.min.apply(null, all), hiV = Math.max.apply(null, all), g = s('g', { class: 'thread' });
          function vy(v) { return hiV === lowV ? (a + b) / 2 : b - (b - a) * (v - lowV) / (hiV - lowV); }
          g.appendChild(s('line', { class: 'rule', x1: L, x2: R, y1: top + 2, y2: top + 2 }));
          g.appendChild(s('text', { class: 'name', x: L, y: top + 19, text: th.label.length > (small ? 26 : 46) ? th.label.slice(0, small ? 25 : 45) + '…' : th.label }));
          var F = firm[0], E = firm[firm.length - 1];
          if (F && E && th.changes) { var sum = th.kind === 'date' ? firm.filter(function (p) { return p.delta || p.fresh; }).map(deltaText).slice(-3).join(', ') : amount(F, '') + ' → ' + amount(E, th.per); if ((sum.length + th.label.length) * 7 < W - 30) g.appendChild(s('text', { class: 'sum', x: R - 8, y: top + 19, 'text-anchor': 'end', text: sum })); }
          var dpath = '', px = 0, py = 0, marks = [], dots = [];
          firm.forEach(function (p, z) {
            var qx = Math.max(L, x(num(p.at))), qy = vy(p.y);
            if (!z) dpath += 'M' + qx + ' ' + qy; else if (p.fresh) dpath += 'M' + qx + ' ' + qy; else { dpath += 'H' + qx; if (qy !== py) { g.appendChild(s('line', { class: 'riser', x1: qx, x2: qx, y1: py, y2: qy })); dpath += 'M' + qx + ' ' + qy; } }
            px = qx; py = qy;
            if (!(p.delta || p.fresh || !z || p.flags.length) && p !== E && dots.length && qx - dots[dots.length - 1][0] < 9) return; // dense confirmations merge into the line
            dots.push([qx, qy]); marks.push(s('circle', { class: 'pt' + (p.delta || p.fresh || !z ? ' chg' : '') + (p.flags.length ? ' unsure' : ''), cx: qx, cy: qy, r: p.delta || p.fresh || !z ? 4.2 : 2.6 }, [s('title', { text: dShort(p.at) + ': ' + amount(p, th.per) + '. ' + p.text })]));
          });
          g.appendChild(s('path', { class: 'line', d: dpath }));
          if (E && x(max) - px > 6) g.appendChild(s('path', { class: 'last', d: 'M' + px + ' ' + py + 'H' + (R - 2) }));
          th.points.forEach(function (p) { if (!has(p, 'tentative')) return; var qx = x(num(p.at)), qy = vy(p.y); marks.push(s('path', { class: 'prop', d: 'M' + qx + ' ' + (qy - 5) + 'l5 5-5 5-5-5z' }, [s('title', { text: dShort(p.at) + ': ' + t('sl_prop', { v: amount(p, th.per) }) + '. ' + p.text })])); });
          marks.forEach(function (e) { g.appendChild(e); });
          // labels at every step, newest first so that the value in force is never the one that is dropped
          var used = [];
          th.points.filter(function (p) { return p === F || p.delta || p.fresh || has(p, 'tentative'); }).reverse().forEach(function (p) {
            var txt = p.kind === 'date' ? ds.format(new Date(p.value * DAY)) : amount(p, ''), w = txt.length * 6.4 + 6, qx = Math.max(L, x(num(p.at))), at = Math.min(qx - 3, R - w), qy = vy(p.y) - 9;
            if (used.some(function (u) { return at < u[1] && at + w > u[0]; }) || (p !== E && dots.some(function (o) { return o[0] > at && o[0] < at + w && Math.abs(o[1] - qy + 4) < 9; }))) return;
            used.push([at, at + w]); g.appendChild(s('text', { class: 'val' + (has(p, 'tentative') ? ' p' : ''), x: at, y: qy, text: txt }));
          });
          svg.appendChild(g);
        });

        // veil over what comes later, playhead
        var veil = s('rect', { class: 'veil', y: Y0 - 4, height: axisY - Y0 + 3 }); svg.appendChild(veil);
        if (max > today) { svg.appendChild(s('line', { class: 'today', x1: x(today), x2: x(today), y1: Y0, y2: axisY })); svg.appendChild(s('text', { class: 'todayt', x: x(today) - 5, y: axisY - 5, 'text-anchor': 'end', text: t('sl_today') })); }
        var head = s('g', { class: 'head' }, [s('line', { y1: 24, y2: axisY, x1: 0, x2: 0 }), s('circle', { cy: axisY, r: 4.5 })]);
        var pillBg = s('rect', { y: 2, height: 22, rx: 11 }), pillTx = s('text', { y: 17, 'text-anchor': 'middle' }), pill = s('g', { class: 'pill' }, [pillBg, pillTx]);
        svg.appendChild(head); svg.appendChild(pill);
        var drag = false;
        function at(e) { var r = svg.getBoundingClientRect(); return inv((e.clientX - r.left) * W / r.width); }
        svg.addEventListener('pointerdown', function (e) { if (e.button) return; drag = true; stop(); try { svg.setPointerCapture(e.pointerId); } catch (x1) { /* ignore */ } set(snap(at(e), 5 * (max - min) / (R - L))); });
        svg.addEventListener('pointermove', function (e) { if (drag) set(at(e)); });
        ['pointerup', 'pointercancel'].forEach(function (n) { svg.addEventListener(n, function () { drag = false; }); });
        X.clear(svgBox); svgBox.appendChild(svg);
        G = { W: W, x: x, veil: veil, head: head, pill: pill, bg: pillBg, tx: pillTx, R: R, svg: svg, stones: Array.prototype.slice.call(stones.children) };
        place();
      }
      function snap(n, tol) { var b = n, d = tol; ev.forEach(function (e) { if (Math.abs(e - n) <= d) { d = Math.abs(e - n); b = e; } }); return b; }
      function place() {
        if (!G) return;
        var px = G.x(cur), txt = dShort(Math.round(cur)), w = txt.length * 6.9 + 22, cx = Math.max(w / 2 + 1, Math.min(G.W - w / 2 - 1, px));
        G.head.setAttribute('transform', 'translate(' + px.toFixed(1) + ' 0)'); G.veil.setAttribute('x', px.toFixed(1)); G.veil.setAttribute('width', Math.max(0, G.W - px).toFixed(1));
        G.tx.textContent = txt; G.tx.setAttribute('x', cx.toFixed(1)); G.bg.setAttribute('x', (cx - w / 2).toFixed(1)); G.bg.setAttribute('width', w.toFixed(1));
        G.stones.forEach(function (e) { e.classList.toggle('on', +e.getAttribute('data-n') <= cur); });
      }
      function set(n, force) {
        cur = Math.max(min, Math.min(max, n)); var day = Math.round(cur);
        range.value = String(day); range.setAttribute('aria-valuetext', dLong(day)); range.style.setProperty('--p', (100 * (cur - min) / (max - min)) + '%'); date.value = iso(day);
        place(); paint(day, force);
        if (saveLabel) saveLabel.textContent = mode === 'asof' ? t('sl_save_asof', { d: dShort(day) }) : t('sl_save');
      }
      function setMode(m) {
        mode = m; Array.prototype.forEach.call(seg.children, function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-m') === m ? 'true' : 'false'); });
        box.classList.toggle('asof', m === 'asof'); set(cur, true);
      }
      function hop(dir) { var c = Math.round(cur), l = dir > 0 ? ev.filter(function (e) { return e > c && e <= max; }) : ev.filter(function (e) { return e < c; }).reverse(); if (l.length) set(l[0]); else set(dir > 0 ? max : min); }

      // panel: re-rendered only when its content changes
      function paint(day, force) {
        var d = iso(day), a = asOf(story, d), q = story.quiet.filter(function (g) { return g.from < d && (d < g.to || (g.open && d <= g.to)); })[0];
        var key = mode + JSON.stringify([a, q ? q.from : 0, mode === 'asof' ? d : 0]);
        if (!force && key === panelKey) { var hd = panel.querySelector('.cb-sl-day'); if (hd) hd.textContent = dLong(day); return; }
        panelKey = key; X.clear(panel);
        panel.setAttribute('aria-live', playing ? 'off' : 'polite');
        if (mode === 'asof') asofPanel(day, d, a); else filmPanel(day, d, a, q);
        panel.scrollTop = 0;
      }
      function filmPanel(day, d, a, q) {
        panel.appendChild(h('h4', { class: 'cb-sl-day', text: dLong(day) }));
        if (!a.docs.length) { panel.appendChild(h('p', { class: 'cb-soft', text: t('sl_before') })); return; }
        if (q) panel.appendChild(h('p', { class: 'cb-sl-hush', text: t('sl_quiet_now', { n: span(q.days) }) }));
        panel.appendChild(h('h5', { text: t('sl_recent') }));
        var list = story.docs.filter(function (x) { return x.day <= d; }).reverse(), top = list[0].day;
        list.slice(0, 5).forEach(function (x) {
          var dec = story.decisions.filter(function (z) { return z.doc === x.id && z.day <= d; }), ch = [];
          story.threads.forEach(function (th) { th.points.forEach(function (p) { if (p.doc === x.id && (p.delta || p.fresh || has(p, 'tentative'))) ch.push([th, p]); }); });
          panel.appendChild(h('article', { class: 'cb-sl-src' + (x.day === top ? ' new' : '') }, [
            h('div', { class: 'cb-sl-when', text: dShort(x.day) + (x.ownerName ? ' · ' + x.ownerName : '') }), link(x, 'cb-sl-file'),
          ].concat(ch.slice(0, 3).map(function (c) { return h('div', { class: 'cb-sl-chg' }, [h('b', { text: c[0].label + ': ' + amount(c[1], c[0].per) }), deltaText(c[1]) && !has(c[1], 'tentative') ? h('span', { class: 'cb-sl-delta', text: deltaText(c[1]) }) : null, has(c[1], 'tentative') ? h('span', { class: 'cb-sl-flag', text: t('sl_f_tentative') }) : null]); }),
            dec.slice(0, 2).map(function (z) { return h('p', { class: 'cb-sl-decided', text: z.text }); }), !dec.length && !ch.length && x.text ? [h('p', { class: 'cb-sl-ex', text: x.text.replace(/^#+\s*/, '') })] : [])));
        });
        if (list.length > 5) panel.appendChild(h('p', { class: 'cb-soft cb-sl-older', text: t('sl_older', { n: list.length - 5 }) }));
      }
      function asofPanel(day, d, a) {
        var all = {}; story.threads.concat(story.singles).forEach(function (x) { all[x.id] = x; });
        panel.appendChild(h('h4', { text: t('sl_known', { d: dLong(day) }) })); panel.appendChild(h('p', { class: 'cb-soft cb-sl-small', text: t('sl_known_h') }));
        var edited = story.docs.filter(function (x) { return x.day <= d && x.changed > d; }).length;
        if (edited) panel.appendChild(h('p', { class: 'cb-sl-warn', text: count('sl_edited', edited) }));
        panel.appendChild(h('h5', { text: t('sl_vals') }));
        if (!a.values.length) panel.appendChild(h('p', { class: 'cb-soft', text: t('sl_noval') }));
        a.values.forEach(function (v) {
          var th = all[v.id], n = v.now === null ? null : th.points[v.now], nx = v.next === null ? null : th.points[v.next], pr = v.prop === null ? null : th.points[v.prop], main = n || nx || pr;
          panel.appendChild(h('div', { class: 'cb-sl-fact' }, [h('span', { class: 'cb-sl-lab', text: th.label }), h('b', { text: n ? amount(n, th.per) : '–' }),
            nx ? h('div', { class: 'cb-sl-next', text: t('sl_ann', { v: amount(nx, th.per), d: dShort(nx.at) }) }) : null, pr ? h('div', { class: 'cb-sl-next', text: t('sl_prop', { v: amount(pr, th.per) }) }) : null,
            h('small', {}, [link(byId[main.doc]), ' · ' + dShort(main.day)])].concat(main.flags.filter(function (f) { return f !== 'tentative'; }).map(function (f) { return h('span', { class: 'cb-sl-flag', text: t('sl_f_' + f) }); }))));
        });
        panel.appendChild(h('h5', { text: t('sl_decs') }));
        if (!a.decisions.length) panel.appendChild(h('p', { class: 'cb-soft', text: t('sl_nodec') }));
        a.decisions.slice(-5).reverse().forEach(function (i) { var z = story.decisions[i]; panel.appendChild(h('div', { class: 'cb-sl-fact dec' }, [h('p', { text: z.text }), h('small', {}, [dShort(z.day) + ' · ', link(byId[z.doc]), z.rec > d ? ' · ' + t('sl_rec', { d: dShort(z.rec) }) : ''])])); });
        if (a.decisions.length > 5) panel.appendChild(h('p', { class: 'cb-soft cb-sl-older', text: t('sl_older', { n: a.decisions.length - 5 }) }));
        panel.appendChild(h('h5', { text: t('sl_who') })); panel.appendChild(h('p', { text: a.people.join(', ') || t('sl_nobody') }));
        if (a.docs.length > 1) panel.appendChild(h('p', { class: 'cb-soft cb-sl-small', text: t('sl_ndocs', { n: a.docs.length }) }));
      }

      function play() {
        if (cur >= max - 0.5) set(min);
        playing = true; glyph(true); box.classList.add('playing');
        if (calm) { (function go() { if (!playing || !alive) return; var b = Math.round(cur); hop(1); if (Math.round(cur) >= max || Math.round(cur) === b) { stop(); return; } timer = setTimeout(go, 1300); })(); return; }
        var last = 0, rate = (max - min) / 16000;
        raf = requestAnimationFrame(function f(ts) { if (!playing || !alive) return; if (last) set(cur + Math.min(60, ts - last) * rate); last = ts; if (cur >= max) { stop(); return; } raf = requestAnimationFrame(f); });
      }
      var ro = root.ResizeObserver ? new root.ResizeObserver(function () { if (alive && G && Math.abs(svgBox.clientWidth - G.W) > 1) draw(); }) : null; if (ro) ro.observe(svgBox);
      return { el: box, draw: draw, set: set, max: max, mode: function () { return mode; }, setMode: setMode, at: function () { return Math.round(cur); }, off: function () { if (ro) ro.disconnect(); },
        halt: function () { if (!playing) return; playing = false; glyph(false); box.classList.remove('playing'); set(Math.round(cur), true); } };
    }
    function stop() { cancelAnimationFrame(raf); clearTimeout(timer); if (ui) ui.halt(); }

    // ---------- lists under the film ----------
    function threadsSection(byId) {
      var sec = h('section', { class: 'cb-sl-sec' }, [h('h3', { text: t('sl_threads') }), h('p', { class: 'cb-soft', text: story.threads.length ? t('sl_threads_h') : t('sl_nothreads') })]);
      function row(p, th, cap) {
        var d = byId[p.doc];
        return h('li', { class: has(p, 'tentative') ? 'prop' : p.delta ? 'chg' : '' }, [h('time', { datetime: p.at, text: dShort(p.at) }), h('div', {}, [
          h('div', { class: 'cb-sl-v' }, [h('b', { text: amount(p, th.per) }), cap ? h('span', { class: 'cb-sl-delta', text: cap }) : null].concat(flagNotes(p))),
          h('blockquote', { text: p.text }), h('small', {}, [link(d), ' · ' + dShort(p.day) + ' (' + t('sl_src_' + p.src) + ')' + (p.valid ? ' · ' + t('sl_since', { d: dShort(p.valid) }) : '')])])]);
      }
      function conf(l) { return h('li', { class: 'conf' }, [h('span'), h('details', {}, [h('summary', { text: count('sl_conf', l.length) }), h('div', {}, l.map(function (p) { return h('small', {}, [link(byId[p.doc]), ' · ' + dShort(p.day)]); }))])]); }
      var grid = h('div', { class: 'cb-sl-threads' });
      story.threads.forEach(function (th) {
        var ul = h('ol', { class: 'cb-sl-steps' }), wait = [];
        th.points.forEach(function (p, i) {
          var plain = i > 0 && !p.delta && !p.fresh && !p.flags.length; if (plain) { wait.push(p); return; }
          if (wait.length) { ul.appendChild(conf(wait)); wait = []; }
          ul.appendChild(row(p, th, i === 0 ? t('sl_first') : has(p, 'tentative') ? '' : deltaText(p)));
        });
        if (wait.length) ul.appendChild(conf(wait));
        grid.appendChild(h('article', { class: 'cb-card cb-sl-thread' }, [h('h4', { text: th.label }), ul]));
      });
      if (story.threads.length) sec.appendChild(grid);
      if (story.singles.length) sec.appendChild(h('details', { class: 'cb-card cb-sl-fold' }, [h('summary', { text: t('sl_singles') + ' (' + story.singles.length + ')' }), h('ol', { class: 'cb-sl-steps' }, story.singles.map(function (th) { var r = row(th.points[th.points.length - 1], th, ''); r.querySelector('.cb-sl-v').insertBefore(h('span', { text: th.label + ':' }), r.querySelector('b')); return r; }))]));
      return sec;
    }
    function peopleSection(byId) {
      var sec = h('section', { class: 'cb-card' }, [h('h3', { class: 'cb-h', text: t('sl_people') }), h('p', { class: 'cb-soft cb-sl-small', text: t('sl_people_h') })]);
      story.people.forEach(function (p) {
        var when = p.stretches.map(function (z) { return dShort(z.from) + (z.to !== z.from ? ' – ' + dShort(z.to) : ''); }).join('; ');
        sec.appendChild(h('div', { class: 'cb-person' }, [X.avatar(p.name, p.uid), h('div', {}, [h('strong', { text: p.name }), p.role ? h('span', { class: 'cb-role', text: p.role }) : null, h('small', { text: when }), h('small', {}, [count('sl_pdocs', p.docs) + (p.docs > 2 ? ', ' + t('sl_incl') + ':' : ':')].concat(p.ids.slice(0, 2).map(function (i) { return byId[i] ? h('span', { class: 'cb-sl-pl' }, [link(byId[i])]) : null; })))])]));
      });
      return sec;
    }
    function docsSection() {
      var all = story.docs.slice().reverse(), sec = h('section', { class: 'cb-card' }, [h('h3', { class: 'cb-h', text: t('sl_docs') + ' (' + all.length + ')' })]), n = 0, more;
      function add() {
        all.slice(n, n + 12).forEach(function (d) { sec.insertBefore(h('div', { class: 'cb-sl-doc' }, [link(d), h('small', { text: dShort(d.day) + ' (' + t('sl_src_' + d.src) + ')' + (d.ownerName ? ' · ' + d.ownerName : '') + (d.about ? '' : ' · ' + t('sl_mention')) + (d.copies ? ' · ' + count('sl_copies', d.copies) : '') })]), more); });
        n += 12; if (n >= all.length) more.remove(); else more.textContent = t('sl_docs') + ' (+' + (all.length - n) + ')';
      }
      more = h('button', { type: 'button', class: 'cb-btn ghost small', onclick: add }); sec.appendChild(more); add();
      return sec;
    }
    function notes() {
      var N = story.notes;
      return h('div', { class: 'cb-sl-notes' }, [h('p', { text: t('sl_note_date') }), N.ambiguous ? h('p', { text: count('sl_note_amb', N.ambiguous) }) : null, h('p', { text: t('sl_note_auto') })]);
    }

    if (X.S.carry) { X.S.carry = null; load(X.S.topic); } else { suggest(); setTimeout(function () { if (alive) input.focus(); }, 50); }
    return { destroy: function () { alive = false; stop(); if (ui) ui.off(); }, _ui: function () { return ui; } };
  }

  root.CBStoryline = { view: view, _pure: { asOf: asOf, density: density, events: events, num: num, iso: iso } };
})(typeof window !== 'undefined' ? window : globalThis);
