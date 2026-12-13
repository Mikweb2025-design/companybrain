/* SPDX-License-Identifier: AGPL-3.0-or-later
 * {name}: chat assistant. Every answer comes from /api/ask, /api/decisions or /api/checks,
 * so it only ever says what the user's own documents say, with the source attached. */
(function (root) {
  'use strict';
  var L = root.CBI.lang;
  var C = {
    it: { set: 'Impostazioni', set_name: 'Nome', set_look: 'Aspetto', set_save: 'Salva', set_reset: 'Ripristina', set_hint: 'Cambia nome e aspetto del tuo assistente. Resta salvato su questo browser.', sub: 'legge solo i tuoi documenti', hello: 'Ciao, sono {name}. Chiedimi di prezzi, referenti, decisioni o scadenze: rispondo solo con quello che c’è nei tuoi documenti, sempre con la fonte.',
      who: 'Sono {name}, l’assistente di Company Brain. Non invento nulla: cerco nei file a cui hai già accesso e ti indico dove l’ho trovato.',
      help: 'Posso: rispondere a domande sui documenti, elencare le scadenze («scadenze»), segnalare contraddizioni e duplicati («controlli») e ricordarti le decisioni prese («ultime decisioni»).',
      thanks: 'Di niente. Chiedi pure.', ph: 'Scrivi ad {name}…', send: 'Invia', open: 'Parla con {name}', close: 'Chiudi', voice: 'Voce', none: 'Non ho trovato niente nei documenti su questo. Prova con altre parole o un nome preciso.',
      src: 'Fonti', gal: 'Nella galassia', full: 'Apri la pagina completa', ai: 'Riformula con l’AI', aiwait: 'Sto rileggendo le fonti…', aifail: 'L’AI non ha risposto: restano le fonti.', ref: 'Referente', dl: 'Ecco le prossime scadenze:', dlnone: 'Nessuna scadenza nei prossimi sei mesi.',
      chk: 'Dai controlli di coerenza:', chkok: 'Nessuna contraddizione, duplicato o documento superato. Tutto in ordine.', conf: 'contraddizioni', dup: 'duplicati', stale: 'documenti forse superati', see: 'Vedi i controlli', dec: 'Le decisioni più recenti:', decnone: 'Non ho trovato decisioni nei documenti.', hint: 'Chiedi ad {name}', c1: 'Scadenze', c2: 'Controlli', c3: 'Ultime decisioni', err: 'Qualcosa non ha funzionato. Riprova.', online: 'online' },
    de: { set: 'Einstellungen', set_name: 'Name', set_look: 'Aussehen', set_save: 'Speichern', set_reset: 'Zurücksetzen', set_hint: 'Ändere Name und Aussehen deines Assistenten. Wird in diesem Browser gespeichert.', sub: 'liest nur deine Dokumente', hello: 'Hallo, ich bin {name}. Frag mich nach Preisen, Ansprechpartnern, Entscheidungen oder Fristen: Ich antworte nur mit dem, was in deinen Dokumenten steht, immer mit Quelle.',
      who: 'Ich bin {name}, der Assistent von Company Brain. Ich erfinde nichts: Ich suche in den Dateien, auf die du ohnehin Zugriff hast, und zeige dir die Fundstelle.',
      help: 'Ich kann Fragen zu deinen Dokumenten beantworten, Fristen auflisten („Fristen“), Widersprüche und Duplikate melden („Prüfung“) und an getroffene Entscheidungen erinnern („letzte Entscheidungen“).',
      thanks: 'Gern. Frag einfach.', ph: 'Schreib {name}…', send: 'Senden', open: 'Mit {name} sprechen', close: 'Schließen', voice: 'Stimme', none: 'Dazu habe ich in den Dokumenten nichts gefunden. Versuch andere Wörter oder einen genauen Namen.',
      src: 'Quellen', gal: 'In der Galaxie', full: 'Ganze Seite öffnen', ai: 'Mit KI umformulieren', aiwait: 'Ich lese die Quellen nochmal…', aifail: 'Die KI hat nicht geantwortet: die Quellen bleiben.', ref: 'Ansprechpartner', dl: 'Das sind die nächsten Fristen:', dlnone: 'Keine Fristen in den nächsten sechs Monaten.',
      chk: 'Aus der Konsistenzprüfung:', chkok: 'Keine Widersprüche, Duplikate oder veralteten Dokumente. Alles in Ordnung.', conf: 'Widersprüche', dup: 'Duplikate', stale: 'vermutlich veraltete Dokumente', see: 'Prüfung ansehen', dec: 'Die jüngsten Entscheidungen:', decnone: 'Ich habe keine Entscheidungen in den Dokumenten gefunden.', hint: 'Frag {name}', c1: 'Fristen', c2: 'Prüfung', c3: 'Letzte Entscheidungen', err: 'Das hat nicht geklappt. Bitte erneut versuchen.', online: 'online' },
    en: { set: 'Settings', set_name: 'Name', set_look: 'Look', set_save: 'Save', set_reset: 'Reset', set_hint: 'Change your assistant’s name and look. Saved in this browser.', sub: 'reads only your documents', hello: 'Hi, I’m {name}. Ask me about prices, contacts, decisions or deadlines: I only answer from what is in your documents, always with the source.',
      who: 'I’m {name}, the Company Brain assistant. I don’t make things up: I search the files you can already open and show you where I found it.',
      help: 'I can answer questions about your documents, list deadlines (“deadlines”), flag contradictions and duplicates (“checks”) and recall past decisions (“latest decisions”).',
      thanks: 'You’re welcome. Ask away.', ph: 'Write to {name}…', send: 'Send', open: 'Talk to {name}', close: 'Close', voice: 'Voice', none: 'I found nothing about that in the documents. Try other words or an exact name.',
      src: 'Sources', gal: 'In the galaxy', full: 'Open the full page', ai: 'Rephrase with AI', aiwait: 'Rereading the sources…', aifail: 'The AI did not answer: the sources remain.', ref: 'Contact', dl: 'Here are the next deadlines:', dlnone: 'No deadlines in the next six months.',
      chk: 'From the consistency checks:', chkok: 'No contradictions, duplicates or outdated documents. All good.', conf: 'contradictions', dup: 'duplicates', stale: 'possibly outdated documents', see: 'See the checks', dec: 'The most recent decisions:', decnone: 'I found no decisions in the documents.', hint: 'Ask {name}', c1: 'Deadlines', c2: 'Checks', c3: 'Latest decisions', err: 'Something went wrong. Please try again.', online: 'online' },
  };
  var DEF = (root.CBI.cfg && root.CBI.cfg.assistant_name) || 'Neural Assist';
  var A = { name: DEF, look: 'nora' };
  try { var sv = JSON.parse(localStorage.getItem('cb-assistant') || '{}'); if (sv.name) A.name = String(sv.name).slice(0, 24); if (sv.look) A.look = sv.look; } catch (e) { /* ignore */ }
  var nameEl;
  function c(k) { return String((C[L] || C.en)[k] || C.en[k] || k).split('{name}').join(A.name); }

  var X, box, msgs, input, face, headFace, launcher, hint, voiceOn = false, busy = false, lastQ = '';
  try { voiceOn = localStorage.getItem('cb-voice') === '1'; } catch (e) { /* ignore */ }

  function speak(text) {
    if (!voiceOn || !root.speechSynthesis) return;
    try {
      root.speechSynthesis.cancel();
      var u = new root.SpeechSynthesisUtterance(String(text).replace(/\s+/g, ' ').slice(0, 400));
      u.lang = { it: 'it-IT', de: 'de-DE', en: 'en-US' }[L] || 'en-US';
      u.onstart = function () { setFace('speak'); };
      u.onend = u.onerror = function () { setFace('idle'); };
      root.speechSynthesis.speak(u);
    } catch (e) { /* ignore */ }
  }
  function setFace(s) { face.set(s); headFace.set(s); }
  function plain(html) { var d = document.createElement('div'); d.innerHTML = html; return d.textContent || ''; }
  function scroll() { msgs.scrollTop = msgs.scrollHeight; }
  function bubble(kids, who) {
    var row = X.h('div', { class: 'ax-msg ' + who }, who === 'bot' ? [X.h('div', { class: 'ax-b' }, kids)] : [X.h('div', { class: 'ax-b' }, kids)]);
    msgs.appendChild(row); scroll(); return row.firstChild;
  }
  function say(text, extra) {
    var b = bubble([X.h('p', { text: '' })], 'bot'), p = b.firstChild, i = 0, step = Math.max(1, Math.ceil(text.length / 70));
    setFace('speak'); speak(text);
    (function tick() {
      i = Math.min(text.length, i + step); p.textContent = text.slice(0, i); scroll();
      if (i < text.length) { setTimeout(tick, 16); return; }
      if (!voiceOn) setFace('idle');
      if (extra) { extra(b); scroll(); }
    })();
    return b;
  }
  function typing() { var b = bubble([X.h('span', { class: 'ax-dots' }, [X.h('i'), X.h('i'), X.h('i')])], 'bot'); setFace('think'); return b.parentNode; }
  function actions(list) { return X.h('div', { class: 'ax-acts' }, list.map(function (a) { return X.h('button', { type: 'button', class: 'ax-act', text: a[0], onclick: a[1] }); })); }

  // ----- intents -----
  function has(q, re) { return re.test(q); }
  function route(q) {
    var s = q.toLowerCase().trim(), words = s.split(/\s+/).length;
    if (has(s, /^(ciao|salve|buongiorno|buonasera|hallo|hi|hey|hello|guten (tag|morgen)|moin)\b/) && words <= 3) return 'hello';
    if (has(s, /(chi sei|cosa sei|wer bist|was bist|who are you|what are you)/)) return 'who';
    if (has(s, /^(aiuto|help|hilfe|cosa sai fare|cosa puoi fare|was kannst|what can you)/)) return 'help';
    if (has(s, /^(grazie|danke|thanks|thank you)/)) return 'thanks';
    if (words <= 4 && has(s, /(scadenz|fristen?|deadlines?|termine?\b)/)) return 'deadlines';
    if (words <= 5 && has(s, /(controll|contraddizion|conflitt|duplicat|prüf|widerspr|konflikt|duplikat|checks?\b|inconsisten)/)) return 'checks';
    if (words <= 4 && has(s, /(ultime decisioni|decisioni|entscheidungen|letzte entscheidung|latest decisions|decisions)/)) return 'decisions';
    return 'ask';
  }

  function send(q) {
    q = String(q || '').trim(); if (!q || busy) return;
    busy = true; input.value = '';
    bubble([X.h('p', { text: q })], 'me');
    var r = route(q);
    if (r === 'hello') { busy = false; return say(c('hello')); }
    if (r === 'who') { busy = false; return say(c('who')); }
    if (r === 'help') { busy = false; return say(c('help')); }
    if (r === 'thanks') { busy = false; return say(c('thanks')); }
    var t = typing(), done = function (fn) { return function (x) { t.remove(); busy = false; setFace('idle'); fn(x); }; }, fail = done(function () { say(c('err')); });
    if (r === 'deadlines') return X.api('GET', '/api/decisions').then(done(function (d) {
      var l = d.deadlines.slice(0, 5);
      if (!l.length) return say(c('dlnone'));
      say(c('dl'), function (b) { l.forEach(function (x) { b.appendChild(X.h('div', { class: 'ax-line' }, [X.h('b', { text: X.dateIso(x.date) }), X.h('span', { text: x.text }), X.h('a', { href: x.doc.url, target: '_blank', rel: 'noopener', text: x.doc.name })])); }); });
    })).catch(fail);
    if (r === 'decisions') return X.api('GET', '/api/decisions').then(done(function (d) {
      var l = d.decisions.slice(0, 4);
      if (!l.length) return say(c('decnone'));
      say(c('dec'), function (b) { l.forEach(function (x) { b.appendChild(X.h('div', { class: 'ax-line' }, [X.h('b', { text: X.dateIso(x.date) }), X.h('span', { html: x.html }), X.h('a', { href: x.doc.url, target: '_blank', rel: 'noopener', text: x.doc.name })])); }); });
    })).catch(fail);
    if (r === 'checks') return X.api('GET', '/api/checks').then(done(function (d) {
      if (!d.conflicts.length && !d.duplicates.length && !d.stale.length) return say(c('chkok'));
      say(c('chk') + ' ' + d.conflicts.length + ' ' + c('conf') + ', ' + d.duplicates.length + ' ' + c('dup') + ', ' + d.stale.length + ' ' + c('stale') + '.', function (b) {
        d.conflicts.slice(0, 2).forEach(function (x) { b.appendChild(X.h('div', { class: 'ax-line' }, [X.h('b', { text: x.values[0].value }), X.h('span', { text: x.label + ' · ' + x.values.map(function (v) { return v.value; }).join(' / ') })])); });
        b.appendChild(actions([[c('see'), function () { X.go('checks'); close(); }]]));
      });
    })).catch(fail);
    // follow-up like "e per Bianchi?" -> keep the previous subject
    var qq = q;
    if (lastQ && q.split(/\s+/).length <= 3 && /^(e|und|and|anche|also)\s/i.test(q)) qq = lastQ + ' ' + q.replace(/^(e|und|and|anche|also)\s+/i, '');
    lastQ = qq;
    X.api('POST', '/api/ask', { q: qq }).then(done(function (res) { answer(res, qq); })).catch(fail);
  }

  function answer(r, q) {
    if (!r.sources || !r.sources.length) return say(c('none'));
    var first = r.answer[0] ? plain(r.answer[0].html).replace(/^[#>*\-\s]+/, '') : '';
    var b = say(first.length > 280 ? first.slice(0, 277) + '…' : first, function (b) {
      r.answer.slice(1, 3).forEach(function (a) { b.appendChild(X.h('p', { class: 'ax-more', html: a.html })); });
      var byN = {}; r.sources.forEach(function (s) { byN[s.n] = s; });
      var cites = X.h('div', { class: 'ax-cites' }, r.answer.slice(0, 3).map(function (a) { var s = byN[a.n]; return s ? X.h('a', { class: 'ax-cite', href: s.url, target: '_blank', rel: 'noopener', title: s.name }, [X.h('i', { text: String(a.n) }), s.name]) : null; }));
      b.appendChild(cites);
      if (r.people && r.people[0]) { var p = r.people[0]; b.appendChild(X.h('div', { class: 'ax-line' }, [X.h('b', { text: c('ref') }), X.h('span', { text: p.name + (p.role ? ' · ' + p.role : '') })])); }
      var aiBox = X.h('div', { class: 'ax-ai' });
      var acts = [[c('full'), function () { X.go('ask'); var i = document.querySelector('.cb-q'); if (i) { i.value = q; i.form.dispatchEvent(new Event('submit', { cancelable: true })); } close(); }],
        [c('gal'), function () { X.S.highlight = r.sources.map(function (s) { return s.id; }); X.go('galaxy'); close(); }]];
      if (r.ai) acts.push([c('ai'), function () { ai(q, aiBox); }]);
      b.appendChild(actions(acts)); b.appendChild(aiBox);
    });
    return b;
  }
  function ai(q, box) {
    box.textContent = c('aiwait'); setFace('think');
    X.api('POST', '/api/ai', { q: q }).then(function (r) {
      var n = 0;
      (function poll() {
        X.api('GET', '/api/ai/' + r.id).then(function (x) {
          if (x.status === 'done' && x.text) { setFace('idle'); box.textContent = x.text; speak(x.text); scroll(); return; }
          if (x.status === 'failed' || ++n > 60) { setFace('idle'); box.textContent = c('aifail'); return; }
          setTimeout(poll, 1500);
        }).catch(function () { setFace('idle'); box.textContent = c('aifail'); });
      })();
    }).catch(function () { setFace('idle'); box.textContent = c('aifail'); });
  }

  function open() {
    box.classList.add('on'); launcher.classList.add('off'); if (hint) { hint.remove(); hint = null; }
    try { localStorage.setItem('cb-hint', '1'); } catch (e) { /* ignore */ }
    if (!msgs.childNodes.length) say(c('hello'));
    setTimeout(function () { input.focus(); }, 80);
  }
  function toggleSettings() {
    if (box.classList.toggle('setting')) buildSettings();
    else { var o = box.querySelector('.ax-set'); if (o) o.remove(); }
  }
  function buildSettings() {
    var old = box.querySelector('.ax-set'); if (old) old.remove();
    var pick = root.CBAvatar.current(), nm = X.h('input', { class: 'ax-in', type: 'text', maxlength: '24', value: A.name, 'aria-label': c('set_name') });
    var grid = X.h('div', { class: 'ax-looks', role: 'radiogroup', 'aria-label': c('set_look') });
    root.CBAvatar.looks.forEach(function (id) {
      var b = X.h('button', { type: 'button', class: 'ax-look' + (id === pick ? ' on' : ''), role: 'radio', 'aria-checked': id === pick ? 'true' : 'false', 'aria-label': id, onclick: function () {
        pick = id; Array.prototype.forEach.call(grid.children, function (g) { g.classList.toggle('on', g === b); g.setAttribute('aria-checked', g === b ? 'true' : 'false'); }); } }, [root.CBAvatar.thumb(id, 56)]);
      grid.appendChild(b);
    });
    function save() {
      A.name = (nm.value || '').trim().slice(0, 24) || DEF; A.look = pick;
      try { localStorage.setItem('cb-assistant', JSON.stringify({ name: A.name, look: A.look })); } catch (e) { /* ignore */ }
      root.CBAvatar.setLook(pick); apply(); box.classList.remove('setting'); var o = box.querySelector('.ax-set'); if (o) o.remove();
    }
    var panel = X.h('form', { class: 'ax-set', onsubmit: function (e) { e.preventDefault(); save(); } }, [
      X.h('p', { text: c('set_hint') }),
      X.h('label', {}, [X.h('span', { text: c('set_name') }), nm]),
      X.h('div', {}, [X.h('span', { class: 'ax-lbl', text: c('set_look') }), grid]),
      X.h('div', { class: 'ax-setrow' }, [X.h('button', { class: 'ax-act pri', type: 'submit', text: c('set_save') }), X.h('button', { class: 'ax-act', type: 'button', text: c('set_reset'), onclick: function () { nm.value = DEF; Array.prototype.filter.call(grid.children, function (g) { return g.getAttribute('aria-label') === ((root.CBI.cfg && root.CBI.cfg.assistant_look) || 'nora'); }).forEach(function (g) { g.click(); }); } })]),
    ]);
    box.insertBefore(panel, msgs);
    setTimeout(function () { nm.focus(); nm.select(); }, 50);
  }
  function apply() {
    if (nameEl) nameEl.textContent = A.name;
    if (launcher) { launcher.title = c('open'); launcher.setAttribute('aria-label', c('open')); }
    if (input) { input.placeholder = c('ph'); }
    if (hint) hint.textContent = c('hint');
  }
  function close() { box.classList.remove('on'); launcher.classList.remove('off'); if (root.speechSynthesis) root.speechSynthesis.cancel(); setFace('idle'); }

  function init(ctx) {
    X = ctx;
    face = root.CBAvatar.make(54); headFace = root.CBAvatar.make(46);
    launcher = X.h('button', { class: 'ax-launch', type: 'button', 'aria-label': c('open'), title: c('open'), onclick: open }, [face.el]);
    var seen = false; try { seen = localStorage.getItem('cb-hint') === '1'; } catch (e) { /* ignore */ }
    if (!seen) hint = X.h('div', { class: 'ax-hint', text: c('hint') });
    msgs = X.h('div', { class: 'ax-msgs', role: 'log', 'aria-live': 'polite' });
    input = X.h('input', { class: 'ax-in', type: 'text', placeholder: c('ph'), maxlength: '300', autocomplete: 'off', 'aria-label': c('ph') });
    var voice = X.h('button', { class: 'ax-ico' + (voiceOn ? ' on' : ''), type: 'button', title: c('voice'), 'aria-pressed': voiceOn ? 'true' : 'false', onclick: function () {
      voiceOn = !voiceOn; voice.classList.toggle('on', voiceOn); voice.setAttribute('aria-pressed', voiceOn ? 'true' : 'false');
      try { localStorage.setItem('cb-voice', voiceOn ? '1' : '0'); } catch (e) { /* ignore */ }
      if (!voiceOn && root.speechSynthesis) root.speechSynthesis.cancel(); } }, [X.h('span', { html: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 9v6h4l5 4V5L8 9z"/><path d="M16.5 8.5a5 5 0 0 1 0 7M19 6a8.5 8.5 0 0 1 0 12"/></svg>' })]);
    var gear = X.h('button', { class: 'ax-ico', type: 'button', title: c('set'), 'aria-label': c('set'), onclick: toggleSettings }, [X.h('span', { html: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg>' })]);
    var x = X.h('button', { class: 'ax-ico', type: 'button', 'aria-label': c('close'), title: c('close'), onclick: close, text: '×' });
    var chips = X.h('div', { class: 'ax-chips' }, [[c('c1'), function () { send(c('c1')); }], [X.t('ex2'), function () { send(X.t('ex2')); }], [c('c2'), function () { send(c('c2')); }], [c('c3'), function () { send(c('c3')); }]].map(function (a) { return X.h('button', { type: 'button', class: 'ax-chip', text: a[0], onclick: a[1] }); }));
    box = X.h('section', { class: 'ax-panel', role: 'dialog', 'aria-label': 'Assistant' }, [
      X.h('header', { class: 'ax-top' }, [headFace.el, X.h('div', { class: 'ax-id' }, [(nameEl = X.h('strong', { text: A.name })), X.h('small', {}, [X.h('i', { class: 'ax-led' }), c('sub')])]), gear, voice, x]),
      msgs, chips,
      X.h('form', { class: 'ax-form', onsubmit: function (e) { e.preventDefault(); send(input.value); } }, [input, X.h('button', { class: 'ax-send', type: 'submit', 'aria-label': c('send') }, [X.h('span', { html: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12h15M13 6l6 6-6 6"/></svg>' })])]),
    ]);
    box.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    X.host.appendChild(box); X.host.appendChild(launcher); if (hint) X.host.appendChild(hint);
  }
  root.CBChat = { init: init, open: open, close: close, ask: function (q) { if (!box) return; open(); send(q); } };
})(window);
