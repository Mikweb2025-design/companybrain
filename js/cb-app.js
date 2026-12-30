/* SPDX-License-Identifier: AGPL-3.0-or-later */
(function (root) {
  'use strict';
  var t = root.CBI.t, LANG = root.CBI.lang;
  var host = document.getElementById('cb-root');
  if (!host) return;

  // ---------- helpers ----------
  function url(p) { return root.OC && root.OC.generateUrl ? root.OC.generateUrl('/apps/companybrain' + p) : '/apps/companybrain' + p; }
  function token() { return (root.OC && root.OC.requestToken) || (document.head && document.head.dataset && document.head.dataset.requesttoken) || ''; }
  function api(method, path, body) {
    var o = { method: method, headers: { requesttoken: token(), 'OCS-APIRequest': 'true', Accept: 'application/json' }, credentials: 'same-origin' };
    if (body) { o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(body); }
    return fetch(url(path), o).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) { var e = new Error(j.error || r.status); e.status = r.status; throw e; } return j; }); });
  }
  function qs(o) { return Object.keys(o).map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(o[k]); }).join('&'); }
  function h(tag, a, kids) {
    var e = document.createElement(tag);
    if (a) Object.keys(a).forEach(function (k) {
      var v = a[k];
      if (v == null || v === false) return;
      if (k === 'class') e.className = v; else if (k === 'text') e.textContent = v; else if (k === 'html') e.innerHTML = v;
      else if (k.slice(0, 2) === 'on') e.addEventListener(k.slice(2), v); else e.setAttribute(k, v === true ? '' : v);
    });
    (kids || []).forEach(function (c) { if (c != null && c !== false) e.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
    return e;
  }
  function clear(e) { while (e.firstChild) e.removeChild(e.firstChild); return e; }
  var fmt = (function () { try { return new Intl.DateTimeFormat(LANG, { year: 'numeric', month: 'short', day: 'numeric' }); } catch (e) { return null; } })();
  function dateTs(ts) { return fmt ? fmt.format(new Date(ts * 1000)) : new Date(ts * 1000).toISOString().slice(0, 10); }
  function dateIso(s) { var p = String(s).split('-'); var d = new Date(+p[0], +p[1] - 1, +p[2]); return fmt ? fmt.format(d) : s; }
  function monthKey(s) { var p = String(s).split('-'); var d = new Date(+p[0], +p[1] - 1, 1); try { return new Intl.DateTimeFormat(LANG, { year: 'numeric', month: 'long' }).format(d); } catch (e) { return p[0] + '-' + p[1]; } }
  function ago(ts) {
    if (!ts) return t('st_never');
    var s = Math.max(0, Date.now() / 1000 - ts);
    var v = s < 90 ? t('now') : s < 3600 ? t('min_ago', { n: Math.round(s / 60) }) : s < 86400 ? t('h_ago', { n: Math.round(s / 3600) }) : t('d_ago', { n: Math.round(s / 86400) });
    return t('st_upd', { t: v });
  }
  function icon(name) {
    var P = {
      brain: '<circle cx="12" cy="12" r="2.6"/><circle cx="4.5" cy="6" r="1.7"/><circle cx="19.5" cy="5.5" r="1.7"/><circle cx="5" cy="18.5" r="1.7"/><circle cx="19.5" cy="18.5" r="1.7"/><path d="M10 10.6 5.8 7.2M14 10.6l4-3.7M10 13.4l-3.6 3.8M14 13.4l4 3.7"/>',
      search: '<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/>', spark: '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z"/><path d="M19 16l.8 2.2L22 19l-2.2.8L19 22l-.8-2.2L16 19l2.2-.8z"/>',
      doc: '<path d="M7 3h7l4 4v14H7z"/><path d="M14 3v4h4M9.5 12h6M9.5 16h4"/>', refresh: '<path d="M20 11a8 8 0 1 0-2.3 5.7"/><path d="M20 4v7h-7"/>', check: '<path d="m5 12 4.5 4.5L19 7"/>', warn: '<path d="M12 4 3 20h18z"/><path d="M12 10v4.5M12 17.5v.1"/>',
      help: '<circle cx="12" cy="12" r="9"/><path d="M9.6 9.4a2.5 2.5 0 1 1 3.5 2.3c-.7.4-1.1.9-1.1 1.7M12 17h.01"/>',
      exit: '<path d="M14 4H5v16h9"/><path d="M10 12h11M17.5 8.5 21 12l-3.5 3.5"/>',
      crash: '<circle cx="5" cy="18" r="2.2"/><circle cx="19" cy="6" r="2.2"/><path d="M7 17c6-1 1-9 10-10.500"/><path d="M15 14.500h.01M19 18h.01M6 7h.01M10 4h.01"/>',
      star: '<path d="m12 3 2.6 5.6 6.1.7-4.5 4.2 1.2 6L12 16.5 6.6 19.5l1.2-6L3.3 9.3l6.1-.7z"/>', galaxy: '<circle cx="12" cy="12" r="2"/><path d="M12 12c4-6 10-3 8 2s-9 5-14 1S6 4 12 4"/>', storyline: '<path d="M3 8c3-3 6-3 9 0s6 3 9 0M3 16c3-3 6-3 9 0s6 3 9 0"/><circle cx="12" cy="12" r="1.6"/>', xray: '<path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3M3 12h18"/><path d="M8 8.5h8M9 15.5h6"/>', ripple: '<circle cx="12" cy="12" r="1.8"/><circle cx="12" cy="12" r="5.5"/><path d="M19.5 7.5a9 9 0 0 1 0 9M4.5 16.500a9 9 0 0 1 0-9"/>', blackout: '<path d="M12 3v8"/><path d="M6.3 6.8a8 8 0 1 0 11.4 0"/>', calendar: '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M4 10h16M9 3v4M15 3v4"/>',
    };
    return h('span', { class: 'cb-ico', html: '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' + (P[name] || '') + '</svg>' });
  }
  function avatar(name, uid) {
    var init = String(name || '?').trim().split(/\s+/).slice(0, 2).map(function (w) { return w.charAt(0).toUpperCase(); }).join('');
    var d = h('span', { class: 'cb-avatar', text: init });
    if (uid && root.OC && root.OC.generateUrl) { var img = new Image(); img.alt = ''; img.onload = function () { clear(d); d.appendChild(img); }; img.src = root.OC.generateUrl('/avatar/' + encodeURIComponent(uid) + '/48'); }
    return d;
  }
  function loader(msg) { return h('div', { class: 'cb-loader' }, [h('span', { class: 'cb-pulse' }), h('span', { text: msg || t('loading') })]); }

  // ---------- state ----------
  var S = { tab: 'ask', status: null, gal: null, galData: null, highlight: null, recent: [], indexing: false, lastResult: null };
  try { S.recent = JSON.parse(localStorage.getItem('cb-recent') || '[]').slice(0, 6); } catch (e) { S.recent = []; }
  var TABS = [['ask', 'search'], ['crash', 'crash'], ['lastexit', 'exit'], ['storyline', 'storyline'], ['ripple', 'ripple'], ['xray', 'xray'], ['briefing', 'doc'], ['galaxy', 'galaxy'], ['decisions', 'star'], ['checks', 'warn'], ['handover', 'calendar']];
  if (root.CBBlackout && !(root.CBI.cfg && root.CBI.cfg.blackout === false)) TABS.splice(8, 0, ['blackout', 'blackout']); // hidden again below if the admin switched it off
  var view, chip, tabsEl, main;

  // ---------- shell ----------
  function shell() {
    clear(host);
    chip = h('button', { class: 'cb-chip', type: 'button', onclick: function () { runIndex(false); } });
    tabsEl = h('nav', { class: 'cb-tabs', role: 'tablist' }, TABS.map(function (x) {
      var key = x[0];
      return h('button', { class: 'cb-tab', type: 'button', role: 'tab', 'data-tab': key, onclick: function () { go(key); } }, [icon(x[1]), h('span', { text: t('tab_' + key) })]);
    }));
    host.appendChild(h('aside', { class: 'cb-nav' }, [h('div', { class: 'cb-brand' }, [h('span', { class: 'cb-logo' }, [icon('brain')]), h('span', { class: 'cb-name', text: 'Company Brain' })]), tabsEl, h('div', { class: 'cb-nav-foot' }, [chip, h('button', { class: 'cb-guide', type: 'button', onclick: function () { tour(); } }, [icon('help'), h('span', { text: t('guide') })])])]));
    view = h('main', { class: 'cb-view' });
    main = h('div', { class: 'cb-main' }, [view]);
    host.appendChild(main);
    paintChip();
  }
  function paintChip() {
    if (!chip) return;
    clear(chip);
    var s = S.status;
    chip.appendChild(h('span', { class: 'cb-dot' + (S.indexing ? ' run' : '') }));
    chip.appendChild(h('span', { text: S.indexing ? t('st_running') : (s ? t('st_docs', { n: s.indexed }) + ' · ' + ago(s.last) : '…') }));
    chip.title = t('st_refresh');
  }
  function go(tab) {
    if (S.gal && tab !== 'galaxy') { S.gal.destroy(); S.gal = null; }
    if (S.bo) { S.bo.destroy(); S.bo = null; }
    if (S.sl) { S.sl.destroy(); S.sl = null; }
    if (S.rp) { S.rp.destroy(); S.rp = null; }
    if (S.xr) { S.xr.destroy(); S.xr = null; }
    if (S.cc) { S.cc.destroy(); S.cc = null; }
    if (S.le) { S.le.destroy(); S.le = null; }
    S.tab = tab;
    Array.prototype.forEach.call(tabsEl.children, function (b) { b.classList.toggle('on', b.getAttribute('data-tab') === tab); b.setAttribute('aria-selected', b.getAttribute('data-tab') === tab ? 'true' : 'false'); });
    try { history.replaceState(null, '', '#' + tab); } catch (e) { /* ignore */ }
    clear(view); if (main) main.scrollTop = 0;
    var f = { ask: vAsk, lastexit: vExit, crash: vCrash, storyline: vStoryline, ripple: vRipple, xray: vXray, briefing: vBriefing, galaxy: vGalaxy, decisions: vDecisions, checks: vChecks, handover: vHandover, blackout: vBlackout }[tab] || vAsk;
    f(view);
  }

  // ---------- indexing ----------
  function runIndex(overlay) {
    if (S.indexing) return Promise.resolve();
    S.indexing = true; paintChip();
    var box = overlay ? indexingBox() : null;
    if (box) { clear(view); view.appendChild(box.el); }
    var n = 0;
    function step() {
      return api('POST', '/api/index', {}).then(function (r) {
        if (box) box.set(r.files, r.indexed);
        if (r.truncated && ++n < 60) return step();
      });
    }
    return step().catch(function () { /* the status call below shows what is there */ }).then(function () {
      return api('GET', '/api/status').then(function (s) { S.status = s; S.indexing = false; paintChip(); if (box) { box.done(s.indexed); setTimeout(function () { go(S.tab); }, 900); } else if (S.tab !== 'ask' || !S.lastResult) { /* keep view */ } });
    }).catch(function () { S.indexing = false; paintChip(); });
  }
  function indexingBox() {
    var count = h('div', { class: 'cb-idx-n', text: '0' }), sub = h('div', { class: 'cb-idx-sub', text: t('idx_sub') }), bar = h('div', { class: 'cb-bar' }, [h('i')]);
    var el = h('div', { class: 'cb-idx' }, [h('div', { class: 'cb-orb' }, [h('i'), h('i'), h('i'), h('b')]), h('h2', { text: t('idx_title') }), count, sub, bar]);
    return {
      el: el,
      set: function (files, indexed) { count.textContent = t('idx_files', { n: files }); bar.firstChild.style.width = (files ? Math.round(100 * indexed / files) : 5) + '%'; },
      done: function (n) { count.textContent = t('idx_done', { n: n }); bar.firstChild.style.width = '100%'; el.classList.add('done'); },
    };
  }

  // ---------- ask ----------
  function vAsk(el) {
    var input = h('input', { class: 'cb-q', type: 'search', placeholder: t('ph_ask'), autocomplete: 'off', 'aria-label': t('tab_ask'), maxlength: '400' });
    var out = h('div', { class: 'cb-out' });
    var form = h('form', { class: 'cb-ask', onsubmit: function (e) { e.preventDefault(); ask(input.value, out); } }, [icon('search'), input, h('button', { class: 'cb-go', type: 'submit', text: t('ask') })]);
    var chips = h('div', { class: 'cb-chips' }, ['ex1', 'ex2', 'ex3', 'ex4'].map(function (k) { return h('button', { type: 'button', class: 'cb-ex', text: t(k), onclick: function () { input.value = t(k); ask(t(k), out); } }); }));
    el.appendChild(h('section', { class: 'cb-hero' }, [h('h1', { text: t('hero') }), h('p', { class: 'cb-note', text: t('no_source_note') }), form, chips]));
    if (S.recent.length) el.appendChild(h('div', { class: 'cb-recent' }, [h('span', { text: t('recent') + ':' })].concat(S.recent.map(function (q) { return h('button', { type: 'button', class: 'cb-link', text: q, onclick: function () { input.value = q; ask(q, out); } }); }))));
    var stats = h('div', { class: 'cb-stats' });
    if (!S.lastResult) el.appendChild(stats);
    el.appendChild(out);
    if (S.lastResult) renderResult(out, S.lastResult); else dashboard(out, stats);
    setTimeout(function () { input.focus(); }, 50);
  }

  function stat(label, val, sub, tab, warn) {
    return h('button', { type: 'button', class: 'cb-stat' + (warn ? ' warn' : ''), onclick: function () { go(tab); } }, [h('span', { text: label }), h('b', { text: String(val) }), h('small', { text: sub })]);
  }
  function dashboard(out, stats) {
    var docs = S.status ? S.status.indexed : '–';
    function paint(dec, due, alerts) {
      clear(stats);
      stats.appendChild(stat(t('stat_docs'), docs, t('stat_docs_s'), 'galaxy', false));
      stats.appendChild(stat(t('stat_dec'), dec, t('stat_dec_s'), 'decisions', false));
      stats.appendChild(stat(t('stat_due'), due, t('stat_due_s'), 'decisions', false));
      stats.appendChild(stat(t('stat_alert'), alerts, t('stat_alert_s'), 'checks', alerts !== '–' && alerts > 0));
    }
    paint('–', '–', '–');
    var dec = null;
    api('GET', '/api/decisions').then(function (r) {
      dec = r;
      var due = r.deadlines.filter(function (d) { return d.in <= 60; }).length;
      paint(r.decisions.length, due, '–');
      if (r.deadlines && r.deadlines.length) {
        var box = h('section', { class: 'cb-card cb-soon' }, [h('h3', {}, [icon('calendar'), t('dl_title')])]);
        r.deadlines.slice(0, 4).forEach(function (d) { box.appendChild(deadlineRow(d)); });
        out.appendChild(box);
      }
      return api('GET', '/api/checks');
    }).then(function (c) {
      if (!c || !dec) return;
      paint(dec.decisions.length, dec.deadlines.filter(function (d) { return d.in <= 60; }).length, c.conflicts.length + c.duplicates.length + c.stale.length);
    }).catch(function () { /* optional */ });
  }

  // ---------- guided tour ----------
  function tour() {
    var defs = [['.cb-ask', 'ask', 1, true], ['.cb-chips', 'ask', 2], ['.cb-stats', 'ask', 3], ['[data-tab="crash"]', null, 14], ['[data-tab="lastexit"]', null, 15], ['[data-tab="storyline"]', null, 11], ['[data-tab="ripple"]', null, 12], ['[data-tab="xray"]', null, 13], ['[data-tab="galaxy"]', null, 4], ['[data-tab="decisions"]', null, 5], ['[data-tab="checks"]', null, 6], ['[data-tab="handover"]', null, 7], ['.cb-chip', null, 8], ['.ax-launch', null, 9], ['.cb-guide', null, 10]];
    S.lastResult = null; if (S.tab !== 'ask') go('ask'); else { go('ask'); }
    if (root.CBChat && root.CBChat.close) root.CBChat.close();
    var layer = h('div', { class: 'cb-tour', role: 'dialog', 'aria-modal': 'true', 'aria-label': t('guide') });
    var spot = h('div', { class: 'cb-tour-spot' }), card = h('div', { class: 'cb-tour-card' });
    layer.appendChild(h('div', { class: 'cb-tour-block' })); layer.appendChild(spot); layer.appendChild(card);
    host.appendChild(layer);
    var i = -1;
    function live() { return defs.filter(function (d) { return document.querySelector(d[0]); }); }
    function end() { try { localStorage.setItem('cb-tour', '1'); } catch (e) { /* ignore */ } document.removeEventListener('keydown', key, true); root.removeEventListener('resize', place); layer.remove(); }
    function key(e) { if (e.key === 'Escape') { e.preventDefault(); end(); } else if (e.key === 'ArrowRight' || e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); step(1); } else if (e.key === 'ArrowLeft') { e.preventDefault(); step(-1); } }
    var cur = null;
    function place() {
      if (!cur) return;
      var el = document.querySelector(cur[0]); if (!el) return;
      var r = el.getBoundingClientRect(), pad = 6;
      spot.style.top = (r.top - pad) + 'px'; spot.style.left = (r.left - pad) + 'px'; spot.style.width = (r.width + pad * 2) + 'px'; spot.style.height = (r.height + pad * 2) + 'px';
      var ch = card.offsetHeight, cw = card.offsetWidth, top;
      if (r.bottom + 16 + ch < innerHeight) top = r.bottom + 16 + pad; else if (r.top - 16 - ch > 0) top = r.top - 16 - ch - pad; else top = Math.max(12, innerHeight - ch - 16);
      card.style.top = Math.round(top) + 'px'; card.style.left = Math.round(Math.max(12, Math.min(r.left, innerWidth - cw - 12))) + 'px';
    }
    function step(dir) {
      var L = live(); i += dir;
      if (i < 0) i = 0; if (i >= L.length) return end();
      cur = L[i];
      var el = document.querySelector(cur[0]);
      try { el.scrollIntoView({ block: 'center', inline: 'nearest' }); } catch (e) { /* ignore */ }
      clear(card);
      var n = cur[2], last = i === L.length - 1;
      card.appendChild(h('h4', { text: t('tour_' + n + 't') })); card.appendChild(h('p', { text: t('tour_' + n + 'd') }));
      var foot = h('div', { class: 'cb-tour-foot' }, [h('span', { class: 'cb-tour-n', text: t('tour_n', { n: i + 1, m: L.length }) })]);
      if (!last) foot.appendChild(h('button', { type: 'button', class: 'cb-tskip', text: t('tour_skip'), onclick: end }));
      if (cur[3]) foot.appendChild(h('button', { type: 'button', class: 'cb-tb try', text: t('tour_try'), onclick: function () { var q = document.querySelector('.cb-q'); if (q) { q.value = t('ex1'); } } }));
      if (i > 0) foot.appendChild(h('button', { type: 'button', class: 'cb-tb', text: t('tour_back'), onclick: function () { step(-1); } }));
      var nx = h('button', { type: 'button', class: 'cb-tb pri', text: last ? t('tour_end') : t('tour_next'), onclick: function () { step(1); } });
      foot.appendChild(nx); card.appendChild(foot);
      setTimeout(function () { place(); nx.focus(); }, 260);
      place();
    }
    document.addEventListener('keydown', key, true); root.addEventListener('resize', place);
    setTimeout(function () { step(1); }, 120);
  }

  function ask(q, out) {
    q = (q || '').trim(); if (!q) return;
    S.recent = [q].concat(S.recent.filter(function (x) { return x !== q; })).slice(0, 6);
    try { localStorage.setItem('cb-recent', JSON.stringify(S.recent)); } catch (e) { /* ignore */ }
    clear(out); out.appendChild(loader());
    api('POST', '/api/ask', { q: q }).then(function (r) { S.lastResult = r; renderResult(out, r); }).catch(function () { clear(out); out.appendChild(h('div', { class: 'cb-card cb-empty', text: t('err') })); });
  }

  function renderResult(out, r) {
    clear(out);
    if (!r.sources || !r.sources.length) { out.appendChild(h('div', { class: 'cb-card cb-empty' }, [h('p', { text: t('no_answer') })])); return; }
    var ids = r.sources.map(function (s) { return s.id; });
    var ans = h('section', { class: 'cb-card cb-answer' }, [h('div', { class: 'cb-answer-h' }, [h('h3', {}, [icon('spark'), t('answer')]), h('div', { class: 'cb-row0' }, [h('button', { class: 'cb-btn ghost small', type: 'button', onclick: function (e) { copyAnswer(r, e.currentTarget); } }, [t('copy')]), h('button', { class: 'cb-btn ghost small', type: 'button', onclick: function () { S.highlight = ids; go('galaxy'); } }, [icon('galaxy'), t('in_galaxy')])])])]);
    r.answer.forEach(function (a) {
      ans.appendChild(h('div', { class: 'cb-ans' }, [h('a', { class: 'cb-cite', href: '#cb-src-' + a.n, onclick: function (e) { e.preventDefault(); var x = document.getElementById('cb-src-' + a.n); if (x) { x.scrollIntoView({ behavior: 'smooth', block: 'center' }); x.classList.add('flash'); setTimeout(function () { x.classList.remove('flash'); }, 1400); } }, text: String(a.n) }), h('p', { html: a.html }), h('small', { text: a.name + ' · ' + dateTs(a.mtime) })]));
    });
    var aiBox = h('div', { class: 'cb-ai' });
    if (r.ai) ans.appendChild(h('button', { class: 'cb-btn', type: 'button', onclick: function () { askAi(r.q, aiBox); } }, [icon('spark'), t('ai_btn')]));
    ans.appendChild(aiBox);
    out.appendChild(ans);

    var left = h('div', { class: 'cb-col' }, [h('h3', { class: 'cb-h', text: t('sources') })]);
    r.sources.forEach(function (s) {
      left.appendChild(h('article', { class: 'cb-src', id: 'cb-src-' + s.n }, [
        h('div', { class: 'cb-src-h' }, [h('span', { class: 'cb-num', text: String(s.n) }), h('a', { class: 'cb-file', href: s.url, target: '_blank', rel: 'noopener', text: s.name }), h('span', { class: 'cb-meta', text: (s.path ? s.path + ' · ' : '') + dateTs(s.mtime) + (s.ownerName ? ' · ' + s.ownerName : '') })]),
      ].concat(s.passages.map(function (p) { return h('blockquote', { html: p.html }); }))));
    });
    var right = h('div', { class: 'cb-col' });
    if (r.people && r.people.length) {
      var pb = h('section', { class: 'cb-card' }, [h('h3', { class: 'cb-h', text: t('people') })]);
      r.people.forEach(function (p) { pb.appendChild(h('div', { class: 'cb-person' }, [avatar(p.name, p.uid), h('div', {}, [h('strong', { text: p.name }), p.role ? h('span', { class: 'cb-role', text: p.role }) : h('span', { class: 'cb-role soft', text: t('named_in') }), p.text ? h('small', { text: p.text }) : null, h('a', { href: p.doc.url, target: '_blank', rel: 'noopener', class: 'cb-link', text: p.doc.name })])])); });
      right.appendChild(pb);
    }
    if (r.experts && r.experts.length) {
      var eb = h('section', { class: 'cb-card' }, [h('h3', { class: 'cb-h', text: t('experts') })]);
      r.experts.forEach(function (x) { eb.appendChild(h('div', { class: 'cb-person' }, [avatar(x.name, x.uid), h('div', {}, [h('strong', { text: x.name }), h('small', { text: t('owner_of', { n: x.docs }) }), h('div', { class: 'cb-bar thin' }, [h('i', { style: 'width:' + Math.round(x.share * 100) + '%' })])])])); });
      right.appendChild(eb);
    }
    if (r.decisions && r.decisions.length) {
      var db = h('section', { class: 'cb-card' }, [h('h3', { class: 'cb-h', text: t('decisions_rel') })]);
      r.decisions.forEach(function (d) { db.appendChild(h('div', { class: 'cb-dec mini' }, [h('time', { text: dateIso(d.date) }), h('p', { html: d.html }), h('a', { href: d.url, target: '_blank', rel: 'noopener', class: 'cb-link', text: d.name })])); });
      right.appendChild(db);
    }
    out.appendChild(h('div', { class: 'cb-grid' }, [left, right]));
  }

  function copyAnswer(r, btn) {
    var tx = r.q + '\n\n';
    r.answer.forEach(function (a) { tx += a.html.replace(/<[^>]+>/g, '').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/&#39;/g, "'") + ' [' + a.n + ']\n'; });
    tx += '\n';
    r.sources.forEach(function (x) { tx += '[' + x.n + '] ' + x.name + (x.url && x.url !== '#' ? ' - ' + (x.url.indexOf('http') === 0 ? x.url : location.origin + x.url) : '') + '\n'; });
    var done = function () { var o = btn.textContent; btn.textContent = t('copied'); setTimeout(function () { btn.textContent = o; }, 1600); };
    try { navigator.clipboard.writeText(tx).then(done); } catch (e) { /* ignore */ }
  }
  function askAi(q, box) {
    clear(box); box.appendChild(loader(t('ai_wait')));
    api('POST', '/api/ai', { q: q }).then(function (r) {
      var n = 0;
      (function poll() {
        api('GET', '/api/ai/' + r.id).then(function (x) {
          if (x.status === 'done' && x.text) {
            clear(box);
            var safe = x.text.replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }).replace(/\[(\d{1,2})\]/g, '<a class="cb-cite" href="#cb-src-$1">$1</a>').replace(/\n/g, '<br>');
            box.appendChild(h('div', { class: 'cb-aiout' }, [h('strong', { text: t('ai_title') }), h('p', { html: safe }), h('small', { text: t('ai_check') })]));
          } else if (x.status === 'failed' || ++n > 45) { clear(box); box.appendChild(h('p', { class: 'cb-soft', text: t('ai_fail') })); } else setTimeout(poll, 2000);
        }).catch(function () { clear(box); box.appendChild(h('p', { class: 'cb-soft', text: t('ai_fail') })); });
      })();
    }).catch(function () { clear(box); box.appendChild(h('p', { class: 'cb-soft', text: t('ai_fail') })); });
  }

  // ---------- galaxy ----------
  function vGalaxy(el) {
    var wrap = h('div', { class: 'cb-galaxy' });
    el.appendChild(wrap);
    wrap.appendChild(loader());
    api('GET', '/api/galaxy').then(function (data) {
      clear(wrap);
      if (!data.nodes.length) { wrap.appendChild(h('div', { class: 'cb-empty on-dark', text: t('gal_empty') })); return; }
      var canvas = h('canvas', { class: 'cb-canvas' }), tip = h('div', { class: 'cb-tip' }), panel = h('aside', { class: 'cb-panel' });
      var search = h('input', { class: 'cb-gsearch', type: 'search', placeholder: t('gal_search') });
      var legend = h('div', { class: 'cb-legend' });
      wrap.appendChild(canvas); wrap.appendChild(tip); wrap.appendChild(panel);
      wrap.appendChild(h('div', { class: 'cb-gbar' }, [search, h('span', { class: 'cb-hint', text: t('gal_hint') })]));
      wrap.appendChild(legend);
      S.galData = data;
      var picked = null;
      S.gal = root.CBGalaxy.create(canvas, data, {
        onHover: function (n, p) { if (!n) { tip.style.display = 'none'; return; } tip.textContent = n[1]; tip.style.display = 'block'; tip.style.left = (p.x + 14) + 'px'; tip.style.top = (p.y + 14) + 'px'; },
        onPick: function (n) {
          clear(panel);
          if (!n) { panel.classList.remove('on'); return; }
          picked = n; panel.classList.add('on');
          panel.appendChild(h('button', { class: 'cb-x', type: 'button', 'aria-label': 'x', text: '×', onclick: function () { panel.classList.remove('on'); } }));
          panel.appendChild(h('h4', { text: n[1] }));
          panel.appendChild(h('p', { class: 'cb-soft', text: data.clusters[n[2]].name + ' · ' + dateTs(n[3]) + (data.owners[n[5]] ? ' · ' + data.owners[n[5]] : '') }));
          if (n[6].length) panel.appendChild(h('p', {}, [h('small', { text: t('gal_terms') + ': ' }), h('span', { text: n[6].join(' · ') })]));
          panel.appendChild(h('div', { class: 'cb-row' }, [
            h('a', { class: 'cb-btn', href: (root.OC && root.OC.generateUrl ? root.OC.generateUrl('/f/' + n[0]) : '/index.php/f/' + n[0]), target: '_blank', rel: 'noopener', text: t('open') }),
            h('button', { class: 'cb-btn ghost', type: 'button', onclick: function () { S.lastResult = null; go('ask'); var i = view.querySelector('.cb-q'); if (i) { i.value = n[1].replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' '); i.form.dispatchEvent(new Event('submit', { cancelable: true })); } }, text: t('gal_ask') }),
          ]));
        },
      });
      data.clusters.forEach(function (c, i) {
        legend.appendChild(h('button', { type: 'button', class: 'cb-lg', onclick: function () { S.gal.flyCluster(i); } }, [h('i', { style: 'background:hsl(' + S.gal.hue(i) + ',65%,68%)' }), h('span', { text: c.name }), h('b', { text: String(c.n) })]));
      });
      var timer;
      search.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(function () {
          var q = search.value.trim().toLowerCase();
          if (!q) { S.gal.setHighlight(null); S.gal.reset(); return; }
          var ids = data.nodes.filter(function (n) { return n[1].toLowerCase().indexOf(q) >= 0 || n[6].join(' ').toLowerCase().indexOf(q) >= 0 || data.clusters[n[2]].name.toLowerCase().indexOf(q) >= 0; }).map(function (n) { return n[0]; });
          S.gal.setHighlight(ids); if (ids.length) S.gal.fly(ids);
        }, 250);
      });
      if (S.highlight) { S.gal.setHighlight(S.highlight); S.gal.fly(S.highlight); }
    }).catch(function () { clear(wrap); wrap.appendChild(h('div', { class: 'cb-empty on-dark', text: t('err') })); });
  }

  // ---------- decisions ----------
  function deadlineRow(d) {
    var when = d.in <= 0 ? t('dl_today') : d.in === 1 ? t('dl_tomorrow') : t('dl_in', { n: d.in });
    return h('div', { class: 'cb-dl' + (d.in <= 14 ? ' hot' : '') }, [h('time', {}, [h('b', { text: dateIso(d.date) }), h('span', { text: when })]), h('div', {}, [h('p', { text: d.text }), h('a', { class: 'cb-link', href: d.doc.url, target: '_blank', rel: 'noopener', text: d.doc.name })])]);
  }
  function vDecisions(el) {
    var list = h('div', { class: 'cb-timeline' }), side = h('aside', { class: 'cb-side' });
    var f = h('input', { class: 'cb-filter', type: 'search', placeholder: t('dec_search') });
    el.appendChild(h('section', { class: 'cb-page' }, [h('h2', { text: t('dec_title') }), h('p', { class: 'cb-soft', text: t('dec_sub') }), f, h('div', { class: 'cb-split' }, [list, side])]));
    function load() {
      clear(list); list.appendChild(loader());
      api('GET', '/api/decisions?' + qs({ q: f.value })).then(function (r) {
        clear(list); clear(side);
        if (!r.decisions.length) list.appendChild(h('div', { class: 'cb-card cb-empty', text: t('dec_none') }));
        var cur = '';
        r.decisions.forEach(function (d) {
          var m = monthKey(d.date);
          if (m !== cur) { cur = m; list.appendChild(h('h3', { class: 'cb-month', text: m })); }
          list.appendChild(h('article', { class: 'cb-dec' }, [h('time', { text: dateIso(d.date) + (d.known ? '' : ' · ' + t('dec_undated')) }), h('p', { html: d.html }), h('a', { class: 'cb-link', href: d.doc.url, target: '_blank', rel: 'noopener', text: d.doc.name + (d.doc.owner ? ' · ' + d.doc.owner : '') })]));
        });
        var box = h('section', { class: 'cb-card' }, [h('h3', {}, [icon('calendar'), t('dl_title')])]);
        if (!r.deadlines.length) box.appendChild(h('p', { class: 'cb-soft', text: t('dl_none') }));
        r.deadlines.forEach(function (d) { box.appendChild(deadlineRow(d)); });
        side.appendChild(box);
      }).catch(function () { clear(list); list.appendChild(h('div', { class: 'cb-card cb-empty', text: t('err') })); });
    }
    if (S.carry) { f.value = S.carry; S.carry = null; }
    var timer; f.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(load, 300); });
    load();
  }

  // ---------- checks ----------
  function vChecks(el) {
    S.carry = null;
    var body = h('div', { class: 'cb-checks' });
    el.appendChild(h('section', { class: 'cb-page' }, [h('h2', { text: t('chk_title') }), h('p', { class: 'cb-soft', text: t('chk_sub') }), body]));
    body.appendChild(loader());
    api('GET', '/api/checks').then(function (r) {
      clear(body);
      function dismissBtn(id, card) { return h('button', { class: 'cb-btn ghost small', type: 'button', text: t('chk_dismiss'), onclick: function () { api('POST', '/api/checks/dismiss', { id: id }).then(function () { card.classList.add('gone'); setTimeout(function () { card.remove(); }, 250); }); } }); }
      function section(title, hint, items, build) {
        var s = h('section', { class: 'cb-chk' }, [h('h3', {}, [icon('warn'), title, h('b', { class: 'cb-count', text: String(items.length) })]), h('p', { class: 'cb-soft', text: hint })]);
        if (!items.length) s.appendChild(h('div', { class: 'cb-ok' }, [icon('check'), t('chk_ok')]));
        items.forEach(function (i) { s.appendChild(build(i)); });
        body.appendChild(s);
      }
      section(t('chk_conf'), t('chk_conf_h'), r.conflicts, function (c) {
        var card = h('article', { class: 'cb-card cb-conf' }, [h('h4', { text: c.label })]);
        c.values.forEach(function (v, i) { card.appendChild(h('div', { class: 'cb-val' + (i === 0 ? ' newest' : '') }, [h('strong', { text: v.value }), h('div', {}, [h('p', { text: v.text }), h('a', { class: 'cb-link', href: v.doc.url, target: '_blank', rel: 'noopener', text: v.doc.name + ' · ' + dateTs(v.doc.mtime) + (v.doc.owner ? ' · ' + v.doc.owner : '') })])])); });
        card.appendChild(dismissBtn(c.id, card)); return card;
      });
      section(t('chk_dup'), t('chk_dup_h'), r.duplicates, function (c) {
        var card = h('article', { class: 'cb-card' }, c.docs.map(function (d) { return h('div', { class: 'cb-docline' }, [icon('doc'), h('a', { class: 'cb-link', href: d.url, target: '_blank', rel: 'noopener', text: d.name }), h('span', { class: 'cb-soft', text: dateTs(d.mtime) + (d.owner ? ' · ' + d.owner : '') })]); }));
        card.appendChild(dismissBtn(c.id, card)); return card;
      });
      section(t('chk_stale'), t('chk_stale_h'), r.stale, function (c) {
        var card = h('article', { class: 'cb-card' }, [h('div', { class: 'cb-docline' }, [icon('doc'), h('a', { class: 'cb-link', href: c.doc.url, target: '_blank', rel: 'noopener', text: c.doc.name }), h('span', { class: 'cb-soft', text: t('chk_months', { n: c.months }) })])]);
        card.appendChild(dismissBtn(c.id, card)); return card;
      });
    }).catch(function () { clear(body); body.appendChild(h('div', { class: 'cb-card cb-empty', text: t('err') })); });
  }

  // ---------- briefing ----------
  function vBriefing(el) {
    var input = h('input', { class: 'cb-in', type: 'search', placeholder: t('br_ph') });
    var out = h('div', { class: 'cb-br' }), cur = null;
    var form = h('form', { class: 'cb-card cb-form', onsubmit: function (e) { e.preventDefault(); load(); } }, [
      h('label', {}, [h('span', { text: t('br_topic') }), input]), h('button', { class: 'cb-btn', type: 'submit', text: t('br_make') })]);
    el.appendChild(h('section', { class: 'cb-page' }, [h('h2', { text: t('br_title') }), h('p', { class: 'cb-soft', text: t('br_sub') }), form, out]));
    function listCard(title, rows, empty) {
      var s = h('section', { class: 'cb-card' }, [h('h3', { class: 'cb-h', text: title + ' (' + rows.length + ')' })]);
      if (!rows.length) { s.appendChild(h('p', { class: 'cb-soft', text: empty || t('br_empty_h') })); }
      rows.forEach(function (r) { s.appendChild(r); });
      return s;
    }
    function load() {
      var q = input.value.trim();
      if (!q) { input.focus(); return; }
      clear(out); out.appendChild(loader());
      api('GET', '/api/briefing?' + qs({ q: q })).then(function (r) {
        cur = r; clear(out);
        if (r.empty) { out.appendChild(h('div', { class: 'cb-card cb-empty', text: t('br_none') })); return; }
        var s = r.summary || {};
        out.appendChild(h('div', { class: 'cb-row' }, [
          h('button', { class: 'cb-btn', type: 'button', onclick: function (e) {
            var btn = e.currentTarget, o = btn.textContent;
            var done = function () { btn.textContent = t('br_copied'); setTimeout(function () { btn.textContent = o; }, 1600); };
            try { navigator.clipboard.writeText(r.markdown || '').then(done); } catch (err) { /* ignore */ }
          } }, [t('br_copy')]),
          h('button', { class: 'cb-btn ghost', type: 'button', text: t('sl_from_br'), onclick: function () { S.topic = S.carry = r.q; go('storyline'); } }),
          h('span', { class: 'cb-soft', text: r.q }),
        ]));
        var decisions = r.decisions.map(function (d) { return h('div', { class: 'cb-dec mini' }, [h('time', { text: dateIso(d.date) }), h('p', { html: d.html || d.text }), h('a', { class: 'cb-link', href: d.doc.url, target: '_blank', rel: 'noopener', text: d.doc.name })]); });
        var deadlines = r.deadlines.map(deadlineRow);
        var conflicts = r.conflicts.map(function (c) { return h('div', { class: 'cb-conf' }, [h('h4', { text: c.label })].concat(c.values.map(function (v) { return h('div', { class: 'cb-val' }, [h('strong', { text: v.value }), h('div', {}, [h('p', { text: v.text }), h('a', { class: 'cb-link', href: v.doc.url, target: '_blank', rel: 'noopener', text: v.doc.name + (v.doc.owner ? ' · ' + v.doc.owner : '') })])]); }))); });
        var who = (r.people || []).map(function (p) { return h('div', { class: 'cb-person' }, [avatar(p.name, p.uid), h('div', {}, [h('strong', { text: p.name }), p.role ? h('span', { class: 'cb-role', text: p.role }) : null, p.doc ? h('a', { href: p.doc.url, target: '_blank', rel: 'noopener', class: 'cb-link', text: p.doc.name }) : null])]); })
          .concat((r.experts || []).map(function (x) { return h('div', { class: 'cb-person' }, [avatar(x.name, x.uid), h('div', {}, [h('strong', { text: x.name }), h('small', { text: t('owner_of', { n: x.docs }) })])]); }));
        var sources = (r.sources || []).map(function (x) { return h('div', { class: 'cb-docline' }, [icon('doc'), h('a', { class: 'cb-link', href: x.url, target: '_blank', rel: 'noopener', text: x.name }), h('span', { class: 'cb-soft', text: (x.path ? x.path + ' · ' : '') + dateTs(x.mtime) })]); });
        out.appendChild(h('div', { class: 'cb-hogrid' }, [
          listCard(t('br_dec'), decisions, t('br_empty_h')),
          listCard(t('br_due'), deadlines, t('dl_none')),
          listCard(t('br_conf'), conflicts),
          listCard(t('br_who'), who),
          listCard(t('br_sources'), sources),
        ]));
      }).catch(function () { clear(out); out.appendChild(h('div', { class: 'cb-card cb-empty', text: t('err') })); });
    }
    if (S.carry) { input.value = S.carry; S.carry = null; load(); }
  }

  // ---------- storyline ----------
  function vStoryline(el) {
    S.sl = root.CBStoryline.view(el, { api: api, h: h, t: t, clear: clear, loader: loader, avatar: avatar, icon: icon, S: S, go: go });
  }

  // ---------- ripple ----------
  function vXray(el) { S.xr = root.CBXRay.view(el, { h: h, t: t, api: api, clear: clear, icon: icon, loader: loader, S: S }); }
  function vExit(el) { S.le = root.CBExit.view(el, { h: h, t: t, api: api, clear: clear, loader: loader }); }
  function vCrash(el) { S.cc = root.CBCrash.view(el, { h: h, t: t, api: api, clear: clear, loader: loader }); }
  function vRipple(el) {
    S.rp = root.CBRipple.view(el, { api: api, h: h, t: t, clear: clear, loader: loader, icon: icon, S: S });
  }

  // ---------- blackout ----------
  function vBlackout(el) {
    S.bo = root.CBBlackout.view(el, { api: api, h: h, t: t, clear: clear, loader: loader, avatar: avatar, dateIso: dateIso, dateTs: dateTs, S: S, onDisabled: hideBlackout });
  }
  function hideBlackout() {
    var b = tabsEl && tabsEl.querySelector('[data-tab="blackout"]'); if (b) b.remove();
    if (S.tab === 'blackout') go('ask');
  }

  // ---------- handover ----------
  function vHandover(el) {
    var to = h('input', { type: 'text', class: 'cb-in', maxlength: '120' }), note = h('textarea', { class: 'cb-in', rows: '2', maxlength: '500' });
    var lang = h('select', { class: 'cb-in' }, ['it', 'de', 'en'].map(function (l) { return h('option', { value: l, text: { it: 'Italiano', de: 'Deutsch', en: 'English' }[l], selected: l === LANG ? true : null }); }));
    var out = h('div', { class: 'cb-ho' }), cur = null;
    var make = h('button', { class: 'cb-btn', type: 'submit', text: t('ho_make') });
    var form = h('form', { class: 'cb-card cb-form', onsubmit: function (e) { e.preventDefault(); load(); } }, [
      h('label', {}, [h('span', { text: t('ho_to') }), to]), h('label', {}, [h('span', { text: t('ho_note') }), note]), h('label', {}, [h('span', { text: t('ho_lang') }), lang]), make]);
    el.appendChild(h('section', { class: 'cb-page' }, [h('h2', { text: t('ho_title') }), h('p', { class: 'cb-soft', text: t('ho_sub') }), form, out]));
    function list(title, rows) {
      var s = h('section', { class: 'cb-card' }, [h('h3', { class: 'cb-h', text: title })]);
      if (!rows.length) s.appendChild(h('p', { class: 'cb-soft', text: t('ho_none') })); rows.forEach(function (r) { s.appendChild(r); }); return s;
    }
    function load() {
      clear(out); out.appendChild(loader());
      api('GET', '/api/handover?' + qs({ lang: lang.value, to: to.value, note: note.value })).then(function (r) {
        cur = r; clear(out);
        if (r.scope === 'all') out.appendChild(h('p', { class: 'cb-soft', text: t('ho_scope_all') }));
        var saved = h('div', { class: 'cb-saved' });
        out.appendChild(h('div', { class: 'cb-row' }, [h('button', { class: 'cb-btn', type: 'button', onclick: function () {
          api('POST', '/api/handover', { lang: lang.value, to: to.value, note: note.value }).then(function (s) { clear(saved); saved.appendChild(h('span', { class: 'cb-ok' }, [icon('check'), t('ho_saved', { p: s.path }) + ' ', h('a', { class: 'cb-link', href: s.url, target: '_blank', rel: 'noopener', text: t('open') })])); }).catch(function () { saved.textContent = t('err'); });
        }, text: t('ho_save') }), saved]));
        out.appendChild(h('div', { class: 'cb-hogrid' }, [
          list(t('ho_projects'), r.projects.map(function (p) { return h('div', { class: 'cb-docline' }, [icon('doc'), h('strong', { text: p.folder }), h('span', { class: 'cb-soft', text: p.count + ' ' + t('docs_word') + (p.terms.length ? ' · ' + p.terms.join(', ') : '') })]); })),
          list(t('ho_deadlines'), r.deadlines.map(deadlineRow)),
          list(t('ho_decisions'), r.decisions.map(function (d) { return h('div', { class: 'cb-dec mini' }, [h('time', { text: dateIso(d.date) }), h('p', { text: d.text }), h('a', { class: 'cb-link', href: d.doc.url, target: '_blank', rel: 'noopener', text: d.doc.name })]); })),
          list(t('ho_recent'), r.recent.map(function (d) { return h('div', { class: 'cb-docline' }, [icon('doc'), h('a', { class: 'cb-link', href: d.url, target: '_blank', rel: 'noopener', text: d.name }), h('span', { class: 'cb-soft', text: dateTs(d.mtime) })]); })),
          list(t('ho_people'), r.people.map(function (p) { return h('div', { class: 'cb-person' }, [avatar(p.name, p.uid), h('div', {}, [h('strong', { text: p.name }), h('small', { text: p.docs + ' ' + t('docs_word') })])]); })),
        ]));
        var raw = h('details', { class: 'cb-raw' }, [h('summary', { text: t('ho_raw') }), h('pre', { text: r.markdown })]);
        out.appendChild(raw);
      }).catch(function () { clear(out); out.appendChild(h('div', { class: 'cb-card cb-empty', text: t('err') })); });
    }
  }

  document.addEventListener('keydown', function (e) {
    if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
    var a = document.activeElement, tg = a && a.tagName;
    if (tg === 'INPUT' || tg === 'TEXTAREA' || tg === 'SELECT' || (a && a.isContentEditable)) return;
    var q = document.querySelector('.cb-q'); if (q) { e.preventDefault(); q.focus(); }
  });

  // ---------- boot ----------
  shell();
  var start = (location.hash || '').replace('#', '');
  S.tab = ['ask', 'crash', 'lastexit', 'storyline', 'ripple', 'xray', 'briefing', 'galaxy', 'decisions', 'checks', 'handover'].concat(root.CBBlackout && !(root.CBI.cfg && root.CBI.cfg.blackout === false) ? ['blackout'] : []).indexOf(start) >= 0 ? start : 'ask';
  clear(view); view.appendChild(loader());
  api('GET', '/api/status').then(function (s) {
    S.status = s; paintChip();
    if (s.known === 0 || s.indexed === 0) { runIndex(true); return; }
    go(S.tab);
    try { if (S.tab === 'ask' && localStorage.getItem('cb-tour') !== '1') setTimeout(tour, 1100); } catch (e) { /* ignore */ }
    if (!s.last || Date.now() / 1000 - s.last > 900) runIndex(false);
    if (root.CBBlackout) root.CBBlackout.probe({ api: api }).then(function (p) { if (!p.enabled) hideBlackout(); }).catch(function (e) { if (e && (e.status === 404 || e.status === 501)) hideBlackout(); });
  }).catch(function () { clear(view); view.appendChild(h('div', { class: 'cb-card cb-empty', text: t('err') })); });
  if (root.CBChat && root.CBAvatar && !(root.CBI.cfg && root.CBI.cfg.chat === false)) root.CBChat.init({ api: api, h: h, t: t, go: go, S: S, host: host, dateIso: dateIso });
  root.CompanyBrain = { go: go, state: S };
})(window);
