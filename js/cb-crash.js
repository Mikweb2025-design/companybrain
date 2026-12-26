/* SPDX-License-Identifier: AGPL-3.0-or-later
 * Crash Course: the shortest reading path into a topic. All documents lie on a time line and a route runs through the few that
 * matter. Everything drawn comes from POST /api/crashcourse; document text goes into the page as text, never as HTML.
 * The ticks stay in this browser (localStorage), nothing is stored on the server. */
(function (root) {
  'use strict';
  var NS = 'http://www.w3.org/2000/svg';
  var BUDGETS = ['core', 10, 20, 0]; // 'core' = the steps that reach 80 %

  function view(el, X) {
    var h = X.h, t = X.t, LANG = root.CBI.lang, alive = true, reqNo = 0, data = null, budget = 'core', done = {}, lastW = 0;
    var input = h('input', { class: 'cb-in', type: 'search', maxlength: '120', placeholder: t('cc_ph'), 'aria-label': t('cc_ph') });
    var chips = h('div', { class: 'cb-cc-chips' });
    var out = h('div', { class: 'cb-cc-out' });
    var form = h('form', { class: 'cb-cc-form', onsubmit: function (e) { e.preventDefault(); load(input.value); } }, [input, h('button', { class: 'cb-btn', type: 'submit', text: t('cc_go') })]);
    el.appendChild(h('section', { class: 'cb-page cb-cc' }, [h('h2', { text: t('cc_title') }), h('p', { class: 'cb-soft cb-cc-sub', text: t('cc_sub') }), form, chips, out]));

    var fmtD = null;
    try { fmtD = new Intl.DateTimeFormat(LANG, { year: 'numeric', month: 'short', day: 'numeric', timeZone: 'UTC' }); } catch (e) { /* ignore */ }
    function day(iso) { var p = String(iso).split('-'); return fmtD ? fmtD.format(new Date(Date.UTC(+p[0], +p[1] - 1, +p[2]))) : iso; }
    function n(key, c, more) { var o = { n: c }; Object.keys(more || {}).forEach(function (k) { o[k] = more[k]; }); return t(c === 1 ? key + '1' : key, o); }
    function s(tag, a, kids) {
      var e = document.createElementNS(NS, tag);
      Object.keys(a || {}).forEach(function (k) { e.setAttribute(k, a[k]); });
      (kids || []).forEach(function (c) { e.appendChild(c); });
      return e;
    }

    X.api('GET', '/api/storyline/topics').then(function (r) {
      if (!alive || !r.topics || !r.topics.length) return;
      chips.appendChild(h('span', { class: 'cb-soft', text: t('cc_try') }));
      r.topics.forEach(function (q) { chips.appendChild(h('button', { type: 'button', class: 'cb-cc-chip', text: q, onclick: function () { input.value = q; load(q); } })); });
    }).catch(function () { /* typing still works */ });

    function key() { return 'cb-cc:' + ((root.OC && root.OC.getCurrentUser && root.OC.getCurrentUser() && root.OC.getCurrentUser().uid) || '') + ':' + data.q.toLowerCase(); }
    function load(q) {
      q = String(q || '').trim();
      if (!q) { input.focus(); return; }
      var no = ++reqNo;
      X.clear(out); out.appendChild(X.loader(t('cc_wait')));
      X.api('POST', '/api/crashcourse', { q: q, lang: LANG }).then(function (r) {
        if (!alive || no !== reqNo) return;
        data = r; done = {};
        try { JSON.parse(localStorage.getItem(key()) || '[]').forEach(function (id) { done[id] = true; }); } catch (e) { /* ignore */ }
        render();
      }).catch(function () { if (alive && no === reqNo) { X.clear(out); out.appendChild(h('p', { class: 'cb-sl-warn', role: 'alert', text: t('err') })); } });
    }

    function docs() { var m = {}; data.docs.forEach(function (d) { m[d.id] = d; }); return m; }
    /* how many steps fit the budget (at least one), and their minutes; same rule as Domain/CrashCourse::fit */
    function fit(D) {
      var sum = 0, k = 0;
      if (budget === 'core') {
        while (k < data.steps.length && (!k || pct(covered(data.steps.slice(0, k), 'learn')) < 80)) sum += D[data.steps[k++].id].min;
        return { n: k, min: sum };
      }
      for (var i = 0; i < data.steps.length; i++) {
        var m = D[data.steps[i].id].min;
        if (budget > 0 && k > 0 && sum + m > budget) break;
        sum += m; k++;
      }
      return { n: k, min: sum };
    }
    function pct(w) { return data.weight ? Math.floor(100 * w / data.weight) : 0; }
    function covered(steps, field) {
      var seen = {}, w = 0;
      steps.forEach(function (st) { st[field].forEach(function (i) { if (!seen[i]) { seen[i] = 1; w += data.items[i].weight; } }); });
      return w;
    }
    function newestPct(minutes) {
      var sum = 0, w = 0;
      for (var i = 0; i < data.newest.length; i++) {
        if (i > 0 && sum + data.newest[i][0] > minutes) break;
        sum += data.newest[i][0]; w += data.newest[i][1];
      }
      return pct(w);
    }

    function render() {
      X.clear(out);
      if (data.empty) {
        out.appendChild(h('div', { class: 'cb-card cb-empty', role: 'status' }, [h('p', { text: t(data.reason === 'facts' ? 'cc_nofacts' : 'cc_nodocs', { n: data.notes.docs }) })]));
        return;
      }
      var D = docs(), f = fit(D), path = data.steps.slice(0, f.n);
      var p = pct(covered(path, 'learn')), base = newestPct(f.min);

      var seg = h('div', { class: 'cb-cc-seg', role: 'group', 'aria-label': t('cc_budget') }, BUDGETS.map(function (b) {
        return h('button', { type: 'button', class: b === budget ? 'on' : '', 'aria-pressed': b === budget ? 'true' : 'false', text: b === 'core' ? t('cc_core') : b ? t('cc_min', { n: b }) : t('cc_all'), 'data-b': String(b), onclick: function () {
          budget = b; render(); var again = out.querySelector('.cb-cc-seg [data-b="' + b + '"]'); if (again) again.focus();
        } });
      }));
      function bar(cls, label, v) { return h('div', { class: 'cb-cc-bar ' + cls }, [h('div', {}, [h('span', { text: label }), h('b', { text: v + '%' })]), h('i', { 'aria-hidden': 'true' }, [h('u', { style: 'width:' + v + '%' })])]); }
      var map = h('div', { class: 'cb-cc-map' });
      out.appendChild(h('div', { class: 'cb-cc-hero' }, [
        h('div', { class: 'cb-cc-say', role: 'status' }, [
          h('h3', {}, [h('span', { text: n('cc_read', f.n) }), ' ', h('em', { text: data.docs.length > f.n ? t('cc_not', { n: data.docs.length }) : t('cc_allof') })]),
          h('p', { text: t('cc_lead', { m: f.min, p: p, q: data.q }) }),
          seg,
        ]),
        h('div', { class: 'cb-cc-vs' }, [bar('path', t('cc_vs_path'), p), bar('new', t('cc_vs_new'), base), h('small', { text: t('cc_vs_note', { m: f.min }) })]),
        map,
        h('p', { class: 'cb-cc-legend', text: t('cc_axis') }),
      ]));
      if (data.notes.truncated) out.appendChild(h('p', { class: 'cb-sl-warn', text: t('cc_trunc') }));

      var know = h('b', {}), fill = h('u', {}), saved = h('span', { class: 'cb-saved', role: 'status' });
      var meter = h('div', { class: 'cb-cc-know' }, [h('div', {}, [h('span', { text: t('cc_know') }), know]), h('i', { 'aria-hidden': 'true' }, [fill])]);
      out.appendChild(h('div', { class: 'cb-card cb-cc-track' }, [meter, h('button', { type: 'button', class: 'cb-btn ghost', text: t('cc_save'), onclick: function () {
        var ids = data.steps.map(function (x) { return x.id; }).filter(function (id) { return done[id]; });
        X.api('POST', '/api/crashcourse/save', { q: data.q, lang: LANG, minutes: budget === 0 ? 0 : f.min, done: ids }).then(function (r) {
          X.clear(saved); saved.appendChild(h('a', { class: 'cb-link', href: r.url, target: '_blank', rel: 'noopener', text: t('cc_saved', { n: r.name || r.path }) }));
        }).catch(function () { saved.textContent = t('err'); });
      } }), saved]));
      function progress() {
        var v = pct(covered(data.steps.filter(function (x) { return done[x.id]; }), 'has'));
        know.textContent = v + '%'; fill.style.width = v + '%';
      }

      var list = h('ol', { class: 'cb-cc-steps' });
      path.forEach(function (st, k) {
        var d = D[st.id], w = 0;
        st.learn.forEach(function (i) { w += data.items[i].weight; });
        var box = h('input', { type: 'checkbox', checked: done[st.id] ? true : null, onchange: function () {
          if (box.checked) done[st.id] = true; else delete done[st.id];
          card.classList.toggle('done', box.checked);
          try { localStorage.setItem(key(), JSON.stringify(Object.keys(done).map(Number))); } catch (e) { /* ignore */ }
          progress();
        } });
        var shown = st.learn.slice(0, 4), rest = st.learn.slice(4);
        var card = h('li', { class: 'cb-cc-step' + (done[st.id] ? ' done' : ''), id: 'cb-cc-' + st.id, tabindex: '-1' }, [
          h('span', { class: 'cb-cc-n', 'aria-hidden': 'true', text: String(k + 1) }),
          h('div', { class: 'cb-cc-card' }, [
            h('header', {}, [h('div', {}, [h('a', { href: d.url, target: '_blank', rel: 'noopener', text: d.name }), h('small', { text: day(d.day) + (d.owner ? ' · ' + d.owner : '') + ' · ' + t('cc_min', { n: d.min }) })]),
              h('span', { class: 'cb-cc-gain', title: t('cc_gain_t'), text: '+' + pct(w) + '%' })]),
            h('p', { class: 'cb-cc-learn', text: t('cc_learn') }),
            h('ul', {}, shown.map(function (i) { return fact(i, st); })),
            rest.length ? h('details', {}, [h('summary', { text: n('cc_more', rest.length) }), h('ul', {}, rest.map(function (i) { return fact(i, st); }))]) : null,
            st.stale.length ? h('p', { class: 'cb-cc-careful' }, [h('b', { text: t('cc_careful') + ' ' }), h('span', { text: st.stale.map(stale).join(' · ') })]) : null,
            h('label', { class: 'cb-cc-read' }, [box, h('span', { text: t('cc_done') })]),
          ]),
        ]);
        list.appendChild(card);
      });
      out.appendChild(list);
      if (f.n < data.steps.length) out.appendChild(h('p', { class: 'cb-soft cb-cc-more', text: n('cc_later', data.steps.length - f.n, { p: 100 - p }) }));

      var side = [];
      if (data.skip.length) {
        side.push(h('section', { class: 'cb-card cb-cc-skip' }, [h('h3', { text: t('cc_skip') }), h('p', { class: 'cb-soft', text: t('cc_skip_s') }), h('ul', {}, data.skip.map(function (x) {
          var d = D[x.id];
          return h('li', {}, [h('a', { class: 'cb-link', href: d.url, target: '_blank', rel: 'noopener', text: d.name }), h('small', { text: x.stale.map(stale).join(' · ') })]);
        }))]));
      }
      if (data.people.length) {
        side.push(h('section', { class: 'cb-card cb-cc-who' }, [h('h3', { text: t('cc_who') }), h('ul', {}, data.people.map(function (x) {
          return h('li', {}, [h('b', { text: x.name }), h('small', { text: (x.role ? x.role + ' · ' : '') + n('cc_docs', x.docs) })]);
        }))]));
      }
      if (side.length) out.appendChild(h('div', { class: 'cb-cc-side' }, side));
      out.appendChild(h('p', { class: 'cb-soft cb-cc-foot', text: t('cc_foot') }));
      progress();
      draw(map, D, f.n);
    }

    function stale(x) { return t('cc_stale', { l: x.label, w: x.was, v: x.now }); }
    function fact(i, st) {
      var it = data.items[i], quote = st.quotes[i];
      var tag = it.kind === 'announced' ? t('cc_k_announced', { d: day(it.from) }) : t('cc_k_' + it.kind);
      return h('li', { class: 'k-' + it.kind }, [
        h('p', {}, [h('span', { class: 'cb-cc-tag', text: tag }), it.kind === 'decision' ? null : h('span', { text: ' ' + it.label + ' ' }), it.kind === 'decision' ? null : h('b', { text: it.value })]),
        h('blockquote', { text: quote }),
      ]);
    }

    /* every document of the topic as a dot on the time line; the chosen ones rise: the higher, the more they add */
    function draw(box, D, k) {
      var W = Math.max(280, Math.round(box.clientWidth || 800)), H = W < 500 ? 200 : 220, R = 13, base = H - 28;
      lastW = box.clientWidth;
      var all = data.docs.slice().sort(function (a, b) { return a.day < b.day ? -1 : a.day > b.day ? 1 : a.id - b.id; });
      var pos = {}, span = W - 2 * R - 8, order = {}, gain = {}, top = 1, taken = [];
      data.steps.slice(0, k).forEach(function (st, i) {
        order[st.id] = i + 1;
        gain[st.id] = st.learn.reduce(function (a, j) { return a + data.items[j].weight; }, 0);
        top = Math.max(top, gain[st.id]);
      });
      all.forEach(function (d, i) { pos[d.id] = { x: R + 4 + (all.length > 1 ? span * i / (all.length - 1) : span / 2), y: base - 9 }; });
      // numbered stops must not sit on each other: take the free height nearest to the wanted one
      Object.keys(order).sort(function (a, b) { return order[a] - order[b]; }).forEach(function (id) {
        var p = pos[id], want = base - 34 - Math.sqrt(gain[id] / top) * (base - 34 - R - 6), best = null;
        for (var y = R + 6; y <= base - 26; y += 7) {
          var free = taken.every(function (q) { return Math.hypot(q.x - p.x, q.y - y) >= 2 * R + 3; });
          if (free && (best === null || Math.abs(y - want) < Math.abs(best - want))) best = y;
        }
        p.y = best === null ? want : best;
        taken.push(p);
      });
      var svg = s('svg', { viewBox: '0 0 ' + W + ' ' + H, width: '100%', height: H, role: 'group', 'aria-label': t('cc_map', { n: k, m: all.length }) });
      svg.appendChild(s('line', { x1: 4, x2: W - 4, y1: base, y2: base, class: 'axis' }));
      data.steps.slice(0, k).forEach(function (st, i) {
        var p = pos[st.id];
        svg.appendChild(s('line', { x1: p.x, x2: p.x, y1: base, y2: p.y, class: 'stem', pathLength: '1', style: '--d:' + (0.1 + Math.min(i, 14) * 0.09).toFixed(2) + 's' }));
        svg.appendChild(s('circle', { cx: p.x, cy: base, r: 3, class: 'foot' }));
      });
      all.forEach(function (d) {
        if (order[d.id]) return;
        var c = s('circle', { cx: pos[d.id].x, cy: pos[d.id].y, r: all.length > 120 ? 2.5 : 4.5, class: 'dot' });
        var ti = s('title'); ti.textContent = d.name + ' · ' + day(d.day); c.appendChild(ti);
        svg.appendChild(c);
      });
      data.steps.slice(0, k).forEach(function (st, i) {
        var p = pos[st.id], d = D[st.id], txt = s('text', { x: p.x, y: p.y + 4, 'text-anchor': 'middle' }), ti = s('title');
        txt.textContent = String(i + 1); ti.textContent = d.name + ' · ' + day(d.day);
        var g = s('g', { class: 'stop' + (i === 0 ? ' first' : ''), tabindex: '0', role: 'button', 'aria-label': (i + 1) + '. ' + d.name, style: '--d:' + (0.15 + Math.min(i, 14) * 0.09).toFixed(2) + 's' }, [ti, s('circle', { cx: p.x, cy: p.y, r: R }), txt]);
        function go() {
          var c = out.querySelector('#cb-cc-' + st.id);
          if (!c) return;
          var calm = root.matchMedia && root.matchMedia('(prefers-reduced-motion: reduce)').matches;
          c.scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: 'center' }); c.focus({ preventScroll: true });
        }
        g.addEventListener('click', go);
        g.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); go(); } });
        svg.appendChild(g);
      });
      [[all[0].day, 4, 'start'], [all[all.length - 1].day, W - 4, 'end']].forEach(function (a, i) {
        if (i && a[0] === all[0].day) return;
        var tx = s('text', { x: a[1], y: H - 8, 'text-anchor': a[2], class: 'when' }); tx.textContent = day(a[0]); svg.appendChild(tx);
      });
      box.appendChild(svg);
    }

    function resize() {
      var box = out.querySelector('.cb-cc-map');
      if (box && data && !data.empty && Math.abs(box.clientWidth - lastW) > 20) { var D = docs(); X.clear(box); draw(box, D, fit(D).n); }
    }
    root.addEventListener('resize', resize);
    return { destroy: function () { alive = false; root.removeEventListener('resize', resize); } };
  }

  root.CBCrash = { view: view };
})(window);
