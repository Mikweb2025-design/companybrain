/* SPDX-License-Identifier: AGPL-3.0-or-later
 * Last Exit: every contract as a road with one last door. Everything drawn comes from GET /api/lastexit; document text goes into
 * the page as text, never as HTML. The calendar file is built in the browser, the letter draft is written by the server. */
(function (root) {
  'use strict';

  function view(el, X) {
    var h = X.h, t = X.t, LANG = root.CBI.lang, alive = true, data = null, span = 0, open = {};
    var out = h('div', { class: 'cb-le-out' });
    el.appendChild(h('section', { class: 'cb-page cb-le' }, [h('h2', { text: t('le_title') }), h('p', { class: 'cb-soft cb-le-sub', text: t('le_sub') }), out]));

    var fmtD = null, fmtM = null;
    try {
      fmtD = new Intl.DateTimeFormat(LANG, { year: 'numeric', month: 'short', day: 'numeric', timeZone: 'UTC' });
      fmtM = new Intl.DateTimeFormat(LANG, { month: 'short', year: '2-digit', timeZone: 'UTC' });
    } catch (e) { /* ignore */ }
    function ts(iso) { var p = String(iso).split('-'); return Date.UTC(+p[0], +p[1] - 1, +p[2]); }
    function day(iso) { return fmtD ? fmtD.format(new Date(ts(iso))) : iso; }
    function n(key, c, more) { var o = { n: c }; Object.keys(more || {}).forEach(function (k) { o[k] = more[k]; }); return t(c === 1 ? key + '1' : key, o); }
    function money(v, c) { try { return new Intl.NumberFormat(LANG, { style: 'currency', currency: c, maximumFractionDigits: v % 1 ? 2 : 0 }).format(v); } catch (e) { return Math.round(v) + ' ' + c; } }
    function title(x) { return String(x.name).replace(/\.[A-Za-z0-9]{2,5}$/, '').replace(/_/g, ' '); }
    function dur(a) { return n(a[1] === 'm' ? 'le_months' : 'le_days', a[0]); }
    function urgency(x) { return x.days === null ? 'off' : x.days <= 30 ? 'hot' : x.days <= 90 ? 'warm' : 'calm'; }

    function load() {
      X.clear(out); out.appendChild(X.loader(t('le_wait')));
      X.api('GET', '/api/lastexit').then(function (r) { if (alive) { data = r; render(); } })
        .catch(function () { if (alive) { X.clear(out); out.appendChild(h('p', { class: 'cb-sl-warn', role: 'alert', text: t('err') })); } });
    }

    /* what happens if the door is missed */
    function after(x) {
      if (x.state === 'renews') return x.stakeMonths ? n('le_after_renew', x.stakeMonths) : t('le_after_renews');
      if (x.state === 'flex') return n('le_after_flex', x.stakeMonths);
      if (x.state === 'fixed') return t(x.renews === false ? 'le_after_fixed_no' : 'le_after_fixed', { d: day(x.end) });
      if (x.state === 'passed') return t('le_after_passed', { d: day(x.end) });
      if (x.state === 'anytime') return t('le_after_any', { d: day(x.end) });
      return t(x.renews ? 'le_open_renew' : 'le_open_end');
    }

    function ics(x) {
      function esc(s) { return String(s).replace(/\\/g, '\\\\').replace(/;/g, '\\;').replace(/,/g, '\\,').replace(/[\r\n]+/g, '\\n'); }
      function fold(line) { var out = [], cur = '', size = 0; Array.from(line).forEach(function (ch) { var b = new TextEncoder().encode(ch).length; if (size + b > 73) { out.push(cur); cur = ' '; size = 1; } cur += ch; size += b; }); out.push(cur); return out.join('\r\n'); }
      // a weekend date goes into the calendar on the Friday before
      var at = ts(x.deadline) - (x.weekend === 'sat' ? 86400000 : x.weekend === 'sun' ? 172800000 : 0);
      var d = new Date(at).toISOString().slice(0, 10).replace(/-/g, ''), next = new Date(at + 86400000).toISOString().slice(0, 10).replace(/-/g, '');
      var sum = t('le_ics', { name: title(x) });
      var lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Company Brain//Last Exit//EN', 'BEGIN:VEVENT', 'UID:lastexit-' + x.id + '-' + d + '@companybrain',
        'DTSTAMP:' + new Date().toISOString().replace(/[-:]/g, '').replace(/\.\d+/, ''), 'DTSTART;VALUE=DATE:' + d, 'DTEND;VALUE=DATE:' + next,
        'SUMMARY:' + esc(sum), 'DESCRIPTION:' + esc(after(x) + '\n' + x.name + '\n' + x.url),
        'BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:' + esc(sum), 'TRIGGER:-P14D', 'END:VALARM', 'END:VEVENT', 'END:VCALENDAR'];
      var a = h('a', { href: URL.createObjectURL(new Blob([lines.map(fold).join('\r\n') + '\r\n'], { type: 'text/calendar' })), download: 'last-exit-' + x.deadline + '.ics' });
      document.body.appendChild(a); a.click(); a.remove();
      setTimeout(function () { URL.revokeObjectURL(a.href); }, 4000);
    }

    function actions(x, dark) {
      var saved = h('span', { class: 'cb-saved', role: 'status' });
      var box = h('div', { class: 'cb-le-acts' + (dark ? ' dark' : '') });
      if (x.days !== null) box.appendChild(h('button', { type: 'button', class: 'cb-btn small cb-le-ics', text: t('le_cal'), onclick: function () { ics(x); } }));
      box.appendChild(h('button', { type: 'button', class: 'cb-btn small ghost cb-le-letter', text: t('le_letter'), onclick: function (e) {
        var b = e.currentTarget; b.disabled = true;
        X.api('POST', '/api/lastexit/letter', { file: x.id, lang: LANG }).then(function (r) {
          X.clear(saved); saved.appendChild(h('a', { class: 'cb-link', href: r.url, target: '_blank', rel: 'noopener', text: t('le_saved', { n: r.name }) }));
        }).catch(function () { saved.textContent = t('err'); }).then(function () { b.disabled = false; });
      } }));
      box.appendChild(saved);
      return box;
    }

    function flags(x) {
      var f = [];
      if (x.draft) f.push(t('le_f_draft'));
      if (x.weekend && x.days !== null) f.push(t('le_f_' + x.weekend));
      if (x.locked) f.push(t('le_f_locked', { m: day(x.missed), d: day(x.locked) }));
      if (x.rolled > 0) f.push(n('le_f_rolled', x.rolled));
      if (x.endFrom === 'computed') f.push(t('le_f_computed'));
      if (x.flags.indexOf('notices') >= 0) f.push(t('le_f_notices'));
      if (x.flags.indexOf('ends') >= 0) f.push(t('le_f_ends'));
      return f;
    }

    /* the calculation, as a small equation */
    function equation(x) {
      function part(cls, label, value) { return h('div', { class: 'cb-le-part ' + cls }, [h('small', { text: label }), h('b', { text: value })]); }
      function op(s) { return h('span', { class: 'cb-le-op', 'aria-hidden': 'true', text: s }); }
      var endLabel = x.state === 'flex' ? t('le_eq_period') : x.locked || x.rolled ? t('le_eq_end_next') : t('le_eq_end');
      if (x.deadline) return h('div', { class: 'cb-le-eq' }, [part('', endLabel, day(x.end)), op('−'), part('', t('le_eq_notice'), dur(x.notice)), op('='), part('res', t('le_eq_last'), day(x.deadline))]);
      return h('div', { class: 'cb-le-eq' }, [part('', t('le_eq_notice'), dur(x.notice)), x.end ? part('', x.state === 'anytime' ? t('le_eq_out') : t('le_eq_end'), day(x.end)) : part('res', t('le_eq_end'), '?')]);
    }

    function detail(x) {
      var box = h('div', { class: 'cb-le-detail' });
      box.appendChild(equation(x));
      box.appendChild(h('p', { class: 'cb-le-after', text: after(x) + (x.stake ? ' ' + t('le_stake', { v: money(x.stake, x.currency), f: money(Math.round(x.fee * 100) / 100, x.currency), m: x.stakeMonths }) : '') }));
      var fl = flags(x);
      if (fl.length) box.appendChild(h('ul', { class: 'cb-le-flags' }, fl.map(function (s) { return h('li', { text: s }); })));
      var ev = h('div', { class: 'cb-le-ev' });
      ['start', 'term', 'end', 'notice', 'renewal', 'period', 'fee'].forEach(function (k) {
        if (x.evidence[k]) ev.appendChild(h('figure', {}, [h('figcaption', { text: t('le_ev_' + k) }), h('blockquote', { text: x.evidence[k] })]));
      });
      box.appendChild(ev);
      var src = h('p', { class: 'cb-le-src' }, [h('a', { class: 'cb-link', href: x.url, target: '_blank', rel: 'noopener', text: x.name }), x.ownerName ? ' · ' + x.ownerName : '']);
      x.also.forEach(function (a) { src.appendChild(document.createTextNode(' · ' + t('le_also') + ' ')); src.appendChild(h('a', { class: 'cb-link', href: a.url, target: '_blank', rel: 'noopener', text: a.name })); });
      box.appendChild(src);
      box.appendChild(actions(x, false));
      return box;
    }

    function row(x, road) {
      var id = 'cb-le-d' + x.id, isOpen = !!open[x.id];
      var head = h('button', { type: 'button', class: 'cb-le-head', 'aria-expanded': isOpen ? 'true' : 'false', 'aria-controls': id }, [
        h('span', { class: 'cb-le-name', text: title(x) }),
        h('span', { class: 'cb-le-when' }, [
          h('b', { text: x.deadline ? day(x.deadline) : x.state === 'anytime' ? t('le_anytime') : t('le_unknown') }),
          h('small', { text: x.days === null ? (x.state === 'passed' ? t('le_closed') : '') : x.days === 0 ? t('le_today') : n('le_in', x.days) }),
        ]),
      ]);
      if (road) head.appendChild(road);
      var body = h('div', { id: id, class: 'cb-le-body' });
      if (isOpen) body.appendChild(detail(x));
      var li = h('li', { class: 'cb-le-row ' + urgency(x) + (isOpen ? ' open' : ''), 'data-id': String(x.id) }, [head, body]);
      head.addEventListener('click', function () {
        open[x.id] = !open[x.id]; head.setAttribute('aria-expanded', open[x.id] ? 'true' : 'false'); li.classList.toggle('open', open[x.id]);
        X.clear(body); if (open[x.id]) body.appendChild(detail(x));
      });
      return li;
    }

    /* today on the left, the chosen number of months to the right: open road up to the door, hatched afterwards, dashed once it renews */
    function road(x, i) {
      var from = ts(data.today), to = new Date(from); to.setUTCMonth(to.getUTCMonth() + span);
      function pos(iso) { return Math.max(0, Math.min(100, 100 * (ts(iso) - from) / (to - from))); }
      var r = h('span', { class: 'cb-le-road', 'aria-hidden': 'true', style: '--i:' + i });
      function seg(cls, a, b) { if (b - a > 0.05) r.appendChild(h('i', { class: cls, style: 'left:' + a + '%;width:' + (b - a) + '%' })); }
      var d = x.deadline ? pos(x.deadline) : null, e = x.end ? pos(x.end) : 100;
      if (x.state === 'anytime') seg('free', 0, 100);
      else if (x.state === 'passed') seg('late', 0, e);
      else {
        seg('free', 0, d);
        seg('late', d, e);
        if (x.state === 'renews' || x.state === 'flex') seg('again', e, 100);
        r.appendChild(ts(x.deadline) <= to ? h('u', { class: 'door', style: 'left:' + d + '%' }) : h('s', { class: 'beyond' }));
        x.next.forEach(function (nx) { if (ts(nx) <= to) r.appendChild(h('u', { class: 'door later', style: 'left:' + pos(nx) + '%' })); });
      }
      return r;
    }

    function axis() {
      var a = h('div', { class: 'cb-le-axis', 'aria-hidden': 'true' }), from = new Date(ts(data.today));
      for (var k = 0; k <= 4; k++) {
        var d = new Date(from); d.setUTCMonth(d.getUTCMonth() + span * k / 4);
        a.appendChild(h('span', { style: 'left:' + (25 * k) + '%', text: k === 0 ? t('le_now') : fmtM ? fmtM.format(d) : d.toISOString().slice(0, 7) }));
      }
      return a;
    }

    function hero(x) {
      var soon = data.contracts.filter(function (c) { return c.days !== null && c.days <= 90; });
      var sums = {};
      data.contracts.forEach(function (c) { if (c.stake && c.days !== null && c.days <= 365) sums[c.currency] = (sums[c.currency] || 0) + c.stake; });
      var locked = data.contracts.filter(function (c) { return c.locked || c.state === 'passed'; }).length;
      var cur = Object.keys(sums);
      function fact(v, label) { return h('div', { class: 'cb-le-fact' }, [h('b', { text: v }), h('span', { text: label })]); }
      var left = h('div', { class: 'cb-le-say' });
      if (x) {
        left.appendChild(h('p', { class: 'cb-le-kicker', text: t('le_next') }));
        left.appendChild(h('h3', {}, [h('span', { class: 'cb-le-num', text: String(x.days) }), h('span', { class: 'cb-le-unit', text: t(x.days === 1 ? 'le_dleft1' : 'le_dleft') })]));
        left.appendChild(h('p', { class: 'cb-le-what' }, [h('a', { href: x.url, target: '_blank', rel: 'noopener', text: title(x) })]));
        left.appendChild(h('p', { class: 'cb-le-lead', text: t('le_lead', { d: day(x.deadline) }) + ' ' + after(x) + (x.stake ? ' ' + t('le_worth', { v: money(x.stake, x.currency) }) : '') + (x.weekend ? ' ' + t('le_f_' + x.weekend) : '') }));
        left.appendChild(actions(x, true));
      } else {
        left.appendChild(h('p', { class: 'cb-le-what', text: t('le_none_open') }));
      }
      return h('div', { class: 'cb-le-hero ' + (x ? urgency(x) : 'off') }, [left, h('div', { class: 'cb-le-facts' }, [
        fact(String(soon.length), n('le_fact_soon', soon.length)),
        fact(cur.length ? cur.map(function (c) { return money(sums[c], c); }).join(' + ') : '–', t(cur.length ? 'le_fact_money' : 'le_fact_nomoney')),
        fact(String(locked), n('le_fact_locked', locked)),
      ])]);
    }

    function render() {
      X.clear(out);
      var list = data.contracts, inc = data.incomplete;
      if (!list.length && !inc.length) {
        out.appendChild(h('div', { class: 'cb-card cb-empty cb-le-empty', role: 'status' }, [
          h('h3', { text: t('le_empty_t') }), h('p', { text: t('le_empty', { n: data.notes.read }) }), h('p', { class: 'cb-le-ex', text: t('le_empty_ex') }),
          data.notes.ended ? h('p', { text: n('le_ended', data.notes.ended) }) : null,
        ]));
        return;
      }
      if (list.length) {
        var next = list.filter(function (c) { return c.days !== null; })[0];
        out.appendChild(hero(next));
        if (!span) span = !next || next.days <= 300 ? 12 : 24;
        var seg = h('div', { class: 'cb-le-seg', role: 'group', 'aria-label': t('le_range') }, [12, 24, 36].map(function (m) {
          return h('button', { type: 'button', 'data-m': String(m), 'aria-pressed': m === span ? 'true' : 'false', class: m === span ? 'on' : '', text: n('le_months', m), onclick: function () {
            span = m; render(); var again = out.querySelector('.cb-le-seg [data-m="' + m + '"]'); if (again) again.focus();
          } });
        }));
        out.appendChild(h('div', { class: 'cb-le-bar' }, [h('h3', { class: 'cb-h', text: n('le_list', list.length) }), seg]));
        out.appendChild(h('div', { class: 'cb-card cb-le-board' }, [axis(), h('ol', { class: 'cb-le-list' }, list.map(function (x, i) { return row(x, road(x, i)); })),
          h('p', { class: 'cb-le-legend' }, [h('i', { class: 'free', 'aria-hidden': 'true' }), t('le_lg_free'), h('u', { 'aria-hidden': 'true' }), t('le_lg_door'), h('i', { class: 'late', 'aria-hidden': 'true' }), t('le_lg_late'), h('i', { class: 'again', 'aria-hidden': 'true' }), t('le_lg_again')])]));
      }
      if (inc.length) {
        out.appendChild(h('h3', { class: 'cb-h cb-le-h2', text: t('le_incomplete') }));
        out.appendChild(h('div', { class: 'cb-card cb-le-board' }, [h('p', { class: 'cb-soft', text: t('le_incomplete_s') }), h('ol', { class: 'cb-le-list' }, inc.map(function (x) { return row(x, null); }))]));
      }
      if (data.notes.truncated) out.appendChild(h('p', { class: 'cb-sl-warn', text: t('le_trunc') }));
      out.appendChild(h('p', { class: 'cb-le-foot', text: t('le_foot', { n: data.notes.read }) + (data.notes.ended ? ' ' + n('le_ended', data.notes.ended) : '') }));
    }

    load();
    return { destroy: function () { alive = false; } };
  }

  root.CBExit = { view: view };
})(window);
