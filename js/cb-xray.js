/* SPDX-License-Identifier: AGPL-3.0-or-later
 * X-Ray: a draft lies on the light table and every figure in it is judged against the documents. Everything drawn comes from
 * POST /api/xray; draft and document text go into the page as text, never as HTML. No file is ever changed. */
(function (root) {
  'use strict';
  var ORDER = ['old', 'wrong', 'early', 'disputed', 'past', 'look', 'proposed', 'unknown', 'ok'];
  var BAD = { old: 1, wrong: 1, early: 1, disputed: 1, past: 1 };

  function view(el, X) {
    var h = X.h, t = X.t, LANG = root.CBI.lang, alive = true, reqNo = 0, timer = null;
    var last = null, data = null, fix = {};
    var out = h('div', { class: 'cb-xr-out' });
    var page = h('section', { class: 'cb-page cb-xr' }, [h('h2', { text: t('xr_title') }), h('p', { class: 'cb-soft cb-xr-sub', text: t('xr_sub') }), out]);
    el.appendChild(page);

    var fmtD = null;
    try { fmtD = new Intl.DateTimeFormat(LANG, { year: 'numeric', month: 'short', day: 'numeric', timeZone: 'UTC' }); } catch (e) { /* ignore */ }
    function day(iso) { var p = String(iso).split('-'); return fmtD ? fmtD.format(new Date(Date.UTC(+p[0], +p[1] - 1, +p[2]))) : iso; }
    function n(key, c) { return t(c === 1 ? key + '1' : key, { n: c }); }
    function still() { return root.matchMedia && root.matchMedia('(prefers-reduced-motion: reduce)').matches; }

    /* ---------- start: paste or pick ---------- */
    function start(draft) {
      data = null; X.clear(out);
      var area = h('textarea', { class: 'cb-in cb-xr-area', rows: '12', maxlength: '20000', placeholder: t('xr_ph') });
      area.value = draft || '';
      var go = h('button', { class: 'cb-btn', type: 'submit', text: t('xr_go') });
      var form = h('form', { class: 'cb-card cb-xr-paste', onsubmit: function (e) { e.preventDefault(); if (area.value.trim()) scan({ text: area.value, file: 0, topic: '' }); else area.focus(); } },
        [h('label', {}, [h('span', { text: t('xr_paste') }), area]), h('div', {}, [go])]);
      var list = h('ul', { class: 'cb-xr-files' });
      var find = h('input', { class: 'cb-in', type: 'search', maxlength: '80', placeholder: t('xr_find'), 'aria-label': t('xr_find'), oninput: function () { clearTimeout(timer); timer = setTimeout(function () { files(find.value, list); }, 300); } });
      out.appendChild(h('div', { class: 'cb-xr-start' }, [form, h('div', { class: 'cb-card cb-xr-pick' }, [h('h3', { text: t('xr_or') }), find, list])]));
      files('', list);
    }
    function files(q, list) {
      var no = ++reqNo;
      X.api('POST', '/api/xray/files', { q: q }).then(function (r) {
        if (!alive || no !== reqNo) return;
        X.clear(list);
        if (!r.files.length) list.appendChild(h('li', { class: 'cb-soft', text: t('xr_nofiles') }));
        r.files.forEach(function (f) {
          list.appendChild(h('li', {}, [h('button', { type: 'button', onclick: function () { scan({ text: '', file: f.id, topic: '' }); } }, [X.icon('doc'), h('span', { text: f.name }), h('small', { text: day(f.day) })])]));
        });
      }).catch(function () { /* pasting still works */ });
    }

    function scan(q) {
      var no = ++reqNo;
      last = q; X.clear(out); out.appendChild(X.loader(t('xr_wait')));
      X.api('POST', '/api/xray', { text: q.text, file: q.file, topic: q.topic, lang: LANG }).then(function (r) {
        if (!alive || no !== reqNo) return;
        data = r; fix = {};
        render();
      }).catch(function () { if (alive && no === reqNo) { start(q.text); out.insertBefore(h('p', { class: 'cb-sl-warn', role: 'alert', text: t('err') }), out.firstChild); } });
    }

    /* ---------- result ---------- */
    function topicBar(r) {
      var other = h('input', { class: 'cb-in', type: 'search', maxlength: '80', placeholder: t('xr_other_ph'), 'aria-label': t('xr_other') });
      var chips = r.topics.slice();
      if (r.topic && chips.indexOf(r.topic) < 0) chips.unshift(r.topic);
      return h('div', { class: 'cb-xr-top' }, [
        h('button', { type: 'button', class: 'cb-btn ghost', text: t('xr_again'), onclick: function () { start(last && last.text); } }),
        chips.length ? h('div', { class: 'cb-xr-topics', role: 'group', 'aria-label': t('xr_about') }, [h('span', { class: 'cb-soft', text: t('xr_about') })].concat(chips.map(function (c) {
          return h('button', { type: 'button', class: 'cb-xr-t' + (c === r.topic ? ' on' : ''), 'aria-pressed': c === r.topic ? 'true' : 'false', text: c, onclick: function () { scan({ text: last.text, file: last.file, topic: c }); } });
        }))) : null,
        h('form', { class: 'cb-xr-other', onsubmit: function (e) { e.preventDefault(); if (other.value.trim()) scan({ text: last.text, file: last.file, topic: other.value }); } }, [other, h('button', { type: 'submit', class: 'cb-btn ghost', text: t('xr_use') })]),
      ]);
    }

    function render() {
      X.clear(out);
      var r = data;
      out.appendChild(topicBar(r));
      if (r.state !== 'ok') {
        out.appendChild(h('div', { class: 'cb-card cb-empty', role: 'status' }, [h('p', { text: t(r.state === 'nofigures' ? 'xr_nofigures' : 'xr_notopic') })]));
        return;
      }
      var bad = r.findings.filter(function (f) { return BAD[f.status]; }).length;
      var doubt = (r.counts.look || 0) + (r.counts.proposed || 0);
      var head = bad ? n('xr_h_bad', bad) : doubt ? t('xr_h_check') : r.counts.ok ? t('xr_h_good') : t('xr_h_blind');
      var tone = bad ? 'bad' : doubt ? 'warn' : r.counts.ok ? 'good' : 'none';
      var shown = ORDER.filter(function (s) { return r.counts[s]; });
      out.appendChild(h('div', { class: 'cb-card cb-xr-verdict t-' + tone, role: 'status' }, [
        h('div', {}, [h('h3', { text: head }), h('p', { class: 'cb-soft', text: n('xr_based', r.notes.docs) + (r.notes.unchecked ? ' · ' + n('xr_unchecked', r.notes.unchecked) : '') })]),
        r.findings.length ? h('div', { class: 'cb-xr-meter' }, [h('div', { class: 'cb-xr-bar', 'aria-hidden': 'true' }, shown.map(function (s) { return h('i', { class: 's-' + s, style: 'flex:' + r.counts[s] }); })),
          h('ul', {}, shown.map(function (s) { return h('li', { class: 's-' + s }, [h('i', { 'aria-hidden': 'true' }), h('span', { text: t('xr_s_' + s) }), h('b', { text: String(r.counts[s]) })]); }))]) : null,
      ]));
      if (r.notes.cut) out.appendChild(h('p', { class: 'cb-sl-warn', text: t('xr_cut') }));
      if (r.notes.truncated) out.appendChild(h('p', { class: 'cb-sl-warn', text: t('xr_trunc') }));
      out.appendChild(h('div', { class: 'cb-xr-stage' }, [film(r), report(r)]));
      out.appendChild(h('p', { class: 'cb-soft cb-xr-foot', text: t('xr_foot') }));
    }

    /* the draft on the light table; a beam runs over it once and the figures light up as it passes */
    function film(r) {
      var total = r.segments.reduce(function (a, s) { return a + s[0].length; }, 0) || 1, seen = 0;
      var text = h('div', { class: 'cb-xr-text' });
      r.segments.forEach(function (s) {
        var i = s[1];
        if (i < 0) text.appendChild(document.createTextNode(s[0]));
        else {
          var f = r.findings[i], num = h('sup', { 'aria-hidden': 'true', text: String(i + 1) });
          var val = h('span', { class: 'cb-xr-val', text: fix[i] ? f.fix : s[0] });
          text.appendChild(h('button', { type: 'button', class: 'cb-xr-hit s-' + f.status + (fix[i] ? ' fixed' : ''), 'data-i': String(i), style: '--d:' + (0.15 + 1.5 * seen / total).toFixed(2) + 's',
            'aria-label': (i + 1) + '. ' + (fix[i] ? f.fix : s[0]) + ': ' + t('xr_s_' + f.status), onclick: function () { jump(i); } }, [val, num]));
        }
        seen += s[0].length;
      });
      var box = h('div', { class: 'cb-xr-film', role: 'region', 'aria-label': t('xr_film') }, [h('i', { class: 'cb-xr-beam', 'aria-hidden': 'true' }),
        r.file ? h('a', { class: 'cb-xr-name', href: r.file.url, target: '_blank', rel: 'noopener', text: r.file.name }) : null, text]);
      var acts = h('div', { class: 'cb-xr-acts' });
      var note = h('span', { class: 'cb-saved', role: 'status' });
      if (outdated().length) acts.appendChild(h('button', { type: 'button', class: 'cb-btn cb-xr-all', text: t('xr_all'), onclick: function () {
        var on = !outdated().every(function (i) { return fix[i]; });
        outdated().forEach(function (i) { setFix(i, on); });
      } }));
      acts.appendChild(h('button', { type: 'button', class: 'cb-btn ghost cb-xr-copy', text: t('xr_copy0'), onclick: function () { copyOut(note, acts); } }));
      acts.appendChild(note);
      return h('div', { class: 'cb-xr-left' }, [box, acts]);
    }

    function setFix(i, on) {
      var f = data.findings[i];
      if (on) fix[i] = true; else delete fix[i];
      var m = out.querySelector('.cb-xr-hit[data-i="' + i + '"]');
      if (m) {
        m.classList.toggle('fixed', on); m.firstChild.textContent = on ? f.fix : f.fig;
        m.setAttribute('aria-label', (i + 1) + '. ' + m.firstChild.textContent + ': ' + t('xr_s_' + f.status));
        if (on) { m.classList.remove('ping'); void m.offsetWidth; m.classList.add('ping'); }
      }
      var box = out.querySelector('#cb-xr-' + i + ' .cb-xr-fix input'); if (box) box.checked = on;
      labels();
    }
    function outdated() { return data.findings.map(function (f, i) { return f.fix && f.status === 'old' ? i : -1; }).filter(function (i) { return i >= 0; }); }
    function labels() {
      var copy = out.querySelector('.cb-xr-copy'), all = out.querySelector('.cb-xr-all'), note = out.querySelector('.cb-xr-acts .cb-saved');
      if (copy) copy.textContent = t(Object.keys(fix).length ? 'xr_copy' : 'xr_copy0');
      if (all) all.textContent = t(outdated().every(function (i) { return fix[i]; }) ? 'xr_undo' : 'xr_all');
      if (note) note.textContent = '';
    }
    function corrected() {
      return data.segments.map(function (s) { return s[1] >= 0 && fix[s[1]] ? data.findings[s[1]].fix : s[0]; }).join('');
    }
    function copyOut(note, acts) {
      var text = corrected(), k = Object.keys(fix).filter(function (i) { return fix[i]; }).length;
      function ok() { note.textContent = k ? n('xr_copied', k) : ''; if (!k) note.appendChild(X.icon('check')); }
      function fail() {
        note.textContent = t('xr_copyfail');
        var ta = acts.querySelector('textarea') || acts.appendChild(h('textarea', { class: 'cb-in', rows: '6', readonly: true, 'aria-label': t('xr_copy') }));
        ta.value = text; ta.focus(); ta.select();
      }
      if (root.navigator.clipboard && root.navigator.clipboard.writeText) root.navigator.clipboard.writeText(text).then(ok, fail); else fail();
    }

    function jump(i) {
      var c = out.querySelector('#cb-xr-' + i);
      if (!c) return;
      c.scrollIntoView({ behavior: still() ? 'auto' : 'smooth', block: 'center' });
      c.classList.remove('flash'); void c.offsetWidth; c.classList.add('flash');
      c.focus({ preventScroll: true });
    }
    function show(i) {
      var m = out.querySelector('.cb-xr-hit[data-i="' + i + '"]');
      if (!m) return;
      m.scrollIntoView({ behavior: still() ? 'auto' : 'smooth', block: 'center' });
      m.classList.remove('ping'); void m.offsetWidth; m.classList.add('ping');
      m.focus({ preventScroll: true });
    }

    function source(label, s) {
      return h('figure', { class: 'cb-xr-src' }, [h('figcaption', {}, [h('span', { text: label + ': ' }), h('b', { text: s.value })]), h('blockquote', { text: s.text }),
        h('small', {}, [h('a', { class: 'cb-link', href: s.url, target: '_blank', rel: 'noopener', text: s.name }), ' · ' + day(s.day)])]);
    }
    function report(r) {
      var box = h('div', { class: 'cb-xr-report' }, [h('h3', { class: 'cb-h', text: t('xr_list') })]);
      if (!r.findings.length) { box.appendChild(h('p', { class: 'cb-soft', text: t('xr_none') })); return box; }
      r.findings.map(function (f, i) { return i; }).sort(function (a, b) { return ORDER.indexOf(r.findings[a].status) - ORDER.indexOf(r.findings[b].status) || a - b; }).forEach(function (i) {
        var f = r.findings[i], v = f.status === 'early' && f.next ? f.next : f.truth;
        var why = f.status === 'ok' ? n('xr_d_ok', f.agree) : t('xr_d_' + f.status, { f: f.fig, v: f.truth ? f.truth.value : '', d: v ? day(v.day) : '', l: f.label });
        var card = h('article', { class: 'cb-xr-card s-' + f.status, id: 'cb-xr-' + i, tabindex: '-1' }, [
          h('header', {}, [h('button', { type: 'button', class: 'cb-xr-num', 'aria-label': (i + 1) + '. ' + f.sentence, title: f.sentence, text: String(i + 1), onclick: function () { show(i); } }),
            h('div', {}, [h('b', { text: f.label }), h('span', { class: 'cb-xr-tag', text: t('xr_s_' + f.status) })])]),
          h('p', { text: why })]);
        if (f.status === 'ok' && f.truth) card.appendChild(h('small', {}, [h('a', { class: 'cb-link', href: f.truth.url, target: '_blank', rel: 'noopener', text: f.truth.name }), ' · ' + day(f.truth.day)]));
        else {
          if (f.truth) card.appendChild(source(t('xr_src_truth'), f.truth));
          if (f.was && (!f.truth || f.was.url !== f.truth.url || f.was.text !== f.truth.text)) card.appendChild(source(t('xr_src_was'), f.was));
        }
        if (f.fix) {
          var cb = h('input', { type: 'checkbox', checked: fix[i] ? true : null, onchange: function () { setFix(i, cb.checked); } });
          card.appendChild(h('label', { class: 'cb-xr-fix' }, [cb, h('span', { text: t('xr_fix', { v: f.fix }) })]));
        }
        box.appendChild(card);
      });
      return box;
    }

    start('');
    return { destroy: function () { alive = false; clearTimeout(timer); } };
  }

  root.CBXRay = { view: view };
})(window);
