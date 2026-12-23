/* SPDX-License-Identifier: AGPL-3.0-or-later
 * Ripple: change one value of a topic and watch which documents it reaches. Everything drawn comes from POST /api/ripple (documents the
 * user may open now); all document text goes into the page as text, never as HTML. No file is ever changed. */
(function (root) {
  'use strict';
  var NS = 'http://www.w3.org/2000/svg';
  var ORDER = ['change', 'stale', 'other', 'check', 'proposal', 'record', 'ok'];
  var RING = { change: 0, stale: 1, other: 1, check: 1, proposal: 1, record: 2, ok: 2 };
  var TODO = { change: 1, stale: 1, other: 1, check: 1 };

  function view(el, X) {
    var h = X.h, t = X.t, LANG = root.CBI.lang, alive = true, reqNo = 0, data = null, done = {};
    var input = h('input', { class: 'cb-in', type: 'search', maxlength: '120', placeholder: t('rp_ph') });
    var out = h('div', { class: 'cb-rp-out' });
    var chips = h('div', { class: 'cb-chips' });
    var form = h('form', { class: 'cb-card cb-form cb-rp-form', onsubmit: function (e) { e.preventDefault(); load(input.value, '', ''); } }, [
      h('label', {}, [h('span', { text: t('rp_topic') }), input]), h('button', { class: 'cb-btn', type: 'submit', text: t('rp_find') })]);
    el.appendChild(h('section', { class: 'cb-page cb-rp' }, [h('h2', { text: t('rp_title') }), h('p', { class: 'cb-soft cb-rp-sub', text: t('rp_sub') }), form, chips, out]));

    var fmtD = null;
    try { fmtD = new Intl.DateTimeFormat(LANG, { year: 'numeric', month: 'short', day: 'numeric', timeZone: 'UTC' }); } catch (e) { /* ignore */ }
    function day(iso) { var p = String(iso).split('-'); return fmtD ? fmtD.format(new Date(Date.UTC(+p[0], +p[1] - 1, +p[2]))) : iso; }
    function n(key, c) { return t(c === 1 ? key + '1' : key, { n: c }); }

    function suggest() {
      X.api('GET', '/api/storyline/topics').then(function (r) {
        if (!alive || data || !r.topics || !r.topics.length) return;
        X.clear(chips);
        chips.appendChild(h('span', { class: 'cb-soft', text: t('rp_try') }));
        r.topics.forEach(function (q) { chips.appendChild(h('button', { type: 'button', class: 'cb-ex', text: q, onclick: function () { input.value = q; load(q, '', ''); } })); });
      }).catch(function () { /* optional */ });
    }
    function empty() {
      return h('div', { class: 'cb-rp-intro' }, [art(), h('ol', {}, [1, 2, 3].map(function (i) { return h('li', {}, [h('b', { text: t('rp_how' + i + 't') }), h('span', { text: t('rp_how' + i + 'd') })]); }))]);
    }
    function art() {
      var g = svg('svg', { viewBox: '-110 -110 220 220', class: 'cb-rp-art', 'aria-hidden': 'true' }, [34, 62, 90].map(function (r, i) { return svg('circle', { r: r, class: 'cb-rp-ring r' + i }); }));
      g.appendChild(svg('circle', { r: 11, class: 'cb-rp-drop' }));
      [[34, -30], [62, 140], [62, 20], [90, 215], [90, -75]].forEach(function (p) { var a = p[1] * Math.PI / 180; g.appendChild(svg('circle', { cx: p[0] * Math.cos(a), cy: p[0] * Math.sin(a), r: 7, class: 'cb-rp-dot' })); });
      return g;
    }

    function load(q, pick, to) {
      q = (q || '').trim();
      if (!q) { input.focus(); return; }
      var no = ++reqNo, same = data && data.q === q && data.pick === pick;
      if (!same) done = {};
      X.S.topic = q;
      X.clear(chips); X.clear(out); out.appendChild(X.loader(t('rp_wait')));
      X.api('POST', '/api/ripple', { q: q, pick: pick || '', to: to || '', lang: LANG }).then(function (r) {
        if (!alive || no !== reqNo) return;
        data = r; render(); if (pick || to) show();
      }).catch(function () { if (alive && no === reqNo) { X.clear(out); out.appendChild(h('div', { class: 'cb-card cb-empty', text: t('err') })); } });
    }

    /* the wave is the point: bring the choice, the new value and the rings into view */
    function show() {
      var v = out.querySelector('.cb-rp-values');
      if (!v) return;
      var still = root.matchMedia && root.matchMedia('(prefers-reduced-motion: reduce)').matches;
      v.scrollIntoView({ behavior: still ? 'auto' : 'smooth', block: 'start' });
    }

    function render() {
      X.clear(out);
      var r = data;
      if (r.empty) {
        out.appendChild(h('div', { class: 'cb-card cb-empty' }, [h('p', { text: t('rp_none', { q: r.q }) }), h('p', { text: t('rp_none_h') })]));
        data = null; suggest(); return;
      }
      var x = r.ripple;
      out.appendChild(h('div', { class: 'cb-rp-values', role: 'group', 'aria-label': t('rp_values') }, r.choices.map(function (c) {
        return h('button', { type: 'button', class: 'cb-rp-v' + (c.id === r.pick ? ' on' : ''), 'aria-pressed': c.id === r.pick ? 'true' : 'false', onclick: function () { load(r.q, c.id, ''); } },
          [h('span', { text: c.label }), h('b', { text: c.current }), h('small', { text: n('rp_docs', c.docs) })]);
      })));

      var date = x.kind === 'date';
      var val = h('input', { class: 'cb-in cb-rp-new', type: date ? 'date' : 'text', inputmode: date ? null : 'decimal', maxlength: '40', value: x.targetRaw });
      if (!date && LANG !== 'en') val.value = x.targetRaw.replace('.', ',');
      var unit = date ? null : h('span', { class: 'cb-rp-unit', text: x.current.replace(/^[\d.,\s]+/, '') });
      out.appendChild(h('form', { class: 'cb-card cb-rp-what', onsubmit: function (e) { e.preventDefault(); load(r.q, r.pick, val.value); } }, [
        h('div', { class: 'cb-rp-now' }, [h('span', { text: t('rp_today', { l: x.label }) }), h('b', { text: x.current }),
          x.source ? h('small', {}, [t('rp_since', { d: day(x.source.day) }) + ' ', h('a', { class: 'cb-link', href: x.source.url, target: '_blank', rel: 'noopener', text: x.source.name })]) : null]),
        h('span', { class: 'cb-rp-arrow', 'aria-hidden': 'true', text: '→' }),
        h('label', { class: 'cb-rp-to' }, [h('span', { text: t('rp_new') }), h('span', { class: 'cb-rp-field' }, [val, unit])]),
        h('button', { class: 'cb-btn', type: 'submit', text: t('rp_go') }),
      ]));
      if (x.badValue) out.appendChild(h('p', { class: 'cb-sl-warn', role: 'alert', text: t('rp_bad') }));
      if (x.announced) out.appendChild(h('p', { class: 'cb-rp-note' }, [t('rp_announced', { v: x.announced.value, d: day(x.announced.from) })]));
      if (r.notes.truncated) out.appendChild(h('p', { class: 'cb-sl-warn', text: t('rp_trunc', { n: r.notes.total }) }));

      var todo = x.docs.filter(function (d) { return TODO[d.status]; });
      var stat = h('div', { class: 'cb-rp-side' });
      stat.appendChild(h('h3', { class: 'cb-rp-head', text: todo.length ? n(x.audit ? 'rp_h_audit' : 'rp_h', todo.length) : t('rp_h_none') }));
      stat.appendChild(h('p', { class: 'cb-soft', text: x.audit ? t('rp_audit', { v: x.target }) : t('rp_move', { a: x.current, b: x.target }) }));
      stat.appendChild(h('ul', { class: 'cb-rp-legend' }, ORDER.filter(function (s) { return x.counts[s]; }).map(function (s) {
        return h('li', { class: 's-' + s }, [h('i', { 'aria-hidden': 'true' }), h('span', { text: t('rp_s_' + s) }), h('b', { text: String(x.counts[s]) })]);
      })));
      out.appendChild(h('section', { class: 'cb-card cb-rp-stage' }, [wave(x), stat]));
      out.appendChild(listSection(x, todo));
    }

    function svg(tag, a, kids) {
      var e = document.createElementNS(NS, tag);
      Object.keys(a || {}).forEach(function (k) { if (a[k] != null) { if (k === 'text') e.textContent = a[k]; else e.setAttribute(k, a[k]); } });
      (kids || []).forEach(function (c) { if (c) e.appendChild(c); });
      return e;
    }
    function jump(i) {
      var c = out.querySelector('#cb-rp-' + i);
      if (!c) return;
      var still = root.matchMedia && root.matchMedia('(prefers-reduced-motion: reduce)').matches;
      c.scrollIntoView({ behavior: still ? 'auto' : 'smooth', block: 'center' });
      c.classList.remove('flash'); void c.offsetWidth; c.classList.add('flash');
      var f = c.querySelector('a'); if (f) f.focus({ preventScroll: true });
    }
    /* the new value in the middle, one dot per document: the nearer the ring, the more urgent */
    function wave(x) {
      var R = [132, 196, 260], CAP = [18, 28, 38];
      var g = svg('svg', { viewBox: '-290 -290 580 580', class: 'cb-rp-wave', role: 'group', 'aria-label': t('rp_chart', { n: x.docs.length, a: x.current, b: x.target }) });
      R.forEach(function (r, i) { g.appendChild(svg('circle', { r: r, class: 'cb-rp-ring r' + i })); });
      [0, 1, 2].forEach(function (i) { g.appendChild(svg('circle', { r: R[2], class: 'cb-rp-shock k' + i, 'aria-hidden': 'true' })); });
      var by = [[], [], []];
      x.docs.forEach(function (d, i) { by[RING[d.status]].push({ d: d, i: i }); });
      by.forEach(function (list, k) {
        var shown = list.length > CAP[k] ? list.slice(0, CAP[k] - 1) : list, more = list.length - shown.length, slots = shown.length + (more ? 1 : 0);
        shown.forEach(function (o, j) {
          var a = -Math.PI / 2 + 2 * Math.PI * j / slots + k * 0.5, px = R[k] * Math.cos(a), py = R[k] * Math.sin(a);
          var label = o.d.name + ': ' + t('rp_s_' + o.d.status);
          var node = svg('g', { class: 'cb-rp-node s-' + o.d.status, tabindex: '0', role: 'button', 'aria-label': (o.i + 1) + '. ' + label, style: '--d:' + (0.25 + k * 0.35 + j * 0.03).toFixed(2) + 's' },
            [svg('title', { text: label }), svg('circle', { cx: px, cy: py, r: 19 }), svg('text', { x: px, y: py, text: String(o.i + 1) })]);
          node.addEventListener('click', function () { jump(o.i); });
          node.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); jump(o.i); } });
          g.appendChild(node);
        });
        if (more) {
          var a = -Math.PI / 2 + 2 * Math.PI * shown.length / slots + k * 0.5;
          g.appendChild(svg('text', { x: R[k] * Math.cos(a), y: R[k] * Math.sin(a), class: 'cb-rp-more', text: '+' + more }));
        }
      });
      var long = Math.max(x.current.length, x.target.length), size = long > 12 ? 24 : long > 8 ? 32 : 42;
      g.appendChild(svg('circle', { r: 98, class: 'cb-rp-core' }));
      if (x.audit) {
        g.appendChild(svg('text', { x: 0, y: -34, class: 'cb-rp-cap', text: t('rp_current') }));
        g.appendChild(svg('text', { x: 0, y: 8, class: 'cb-rp-big', 'font-size': size, text: x.target }));
      } else {
        g.appendChild(svg('text', { x: 0, y: -46, class: 'cb-rp-old', 'font-size': Math.round(size * 0.62), text: x.current }));
        g.appendChild(svg('path', { d: 'M0 -36v14M-6 -29l6 7 6-7', class: 'cb-rp-down' }));
        g.appendChild(svg('text', { x: 0, y: 28, class: 'cb-rp-big', 'font-size': size, text: x.target }));
      }
      g.appendChild(svg('text', { x: 0, y: 58, class: 'cb-rp-cap', text: x.label.length > 24 ? x.label.slice(0, 23) + '…' : x.label }));
      return h('div', { class: 'cb-rp-chart' }, [g]);
    }

    function listSection(x, todo) {
      var bar = h('i'), count = h('span', { role: 'status' }), saved = h('div', { class: 'cb-saved', role: 'status' });
      function progress() {
        var k = todo.filter(function (d) { return done[d.id]; }).length;
        count.textContent = t('rp_prog', { k: k, n: todo.length });
        bar.style.width = (todo.length ? Math.round(100 * k / todo.length) : 100) + '%';
      }
      var sec = h('section', { class: 'cb-rp-list' });
      var save = h('button', { class: 'cb-btn', type: 'button', text: t('rp_save'), onclick: function () {
        save.disabled = true;
        X.api('POST', '/api/ripple/save', { q: data.q, pick: data.pick, to: x.targetRaw, lang: LANG, done: todo.filter(function (d) { return done[d.id]; }).map(function (d) { return d.id; }) }).then(function (s) {
          save.disabled = false; X.clear(saved); saved.appendChild(h('span', { class: 'cb-ok' }, [X.icon('check'), t('rp_saved', { p: s.path }) + ' ', h('a', { class: 'cb-link', href: s.url, target: '_blank', rel: 'noopener', text: t('open') })]));
        }).catch(function () { save.disabled = false; saved.textContent = t('err'); });
      } });
      sec.appendChild(h('header', { class: 'cb-rp-lh' }, [h('div', { class: 'cb-rp-prog' }, [h('h3', { text: t('rp_list') }), todo.length ? count : null, todo.length ? h('div', { class: 'cb-bar thin' }, [bar]) : null]), h('div', { class: 'cb-rp-save' }, [save, saved])]));
      var last = '';
      x.docs.forEach(function (d, i) {
        if (d.status !== last) {
          last = d.status;
          sec.appendChild(h('h4', { class: 'cb-rp-group s-' + d.status }, [h('i', { 'aria-hidden': 'true' }), h('span', { text: t('rp_s_' + d.status) })]));
          sec.appendChild(h('p', { class: 'cb-soft cb-rp-hint', text: t('rp_d_' + d.status) }));
        }
        var card = h('article', { class: 'cb-rp-doc s-' + d.status + (done[d.id] ? ' done' : ''), id: 'cb-rp-' + i });
        card.appendChild(h('span', { class: 'cb-rp-num', 'aria-hidden': 'true', text: String(i + 1) }));
        var body = h('div', { class: 'cb-rp-body' }, [h('a', { class: 'cb-file', href: d.url, target: '_blank', rel: 'noopener', text: d.name }), h('small', { text: day(d.day) + (d.ownerName ? ' · ' + d.ownerName : '') })]);
        d.hits.forEach(function (p) {
          var q = h('p', { class: 'cb-rp-q' }, [p.pre]);
          if (p.fig) {
            if (p.to) { q.appendChild(h('del', { text: p.fig })); q.appendChild(document.createTextNode(' ')); q.appendChild(h('ins', { text: p.to })); } else q.appendChild(h('mark', { text: p.fig }));
          }
          q.appendChild(document.createTextNode(p.post));
          body.appendChild(q);
        });
        card.appendChild(body);
        if (TODO[d.status]) {
          var box = h('input', { type: 'checkbox', checked: done[d.id] ? true : null, onchange: function () { done[d.id] = box.checked; card.classList.toggle('done', box.checked); progress(); } });
          card.appendChild(h('label', { class: 'cb-rp-tick' }, [box, h('span', { text: t('rp_done') })]));
        }
        sec.appendChild(card);
      });
      sec.appendChild(h('p', { class: 'cb-soft cb-rp-foot', text: t('rp_foot') }));
      progress();
      return sec;
    }

    out.appendChild(empty());
    if (X.S.carry) { input.value = X.S.carry; X.S.carry = null; X.clear(out); load(input.value, '', ''); } else suggest();
    return { destroy: function () { alive = false; } };
  }

  root.CBRipple = { view: view };
})(window);
