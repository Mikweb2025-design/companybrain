/* SPDX-License-Identifier: AGPL-3.0-or-later
 * Admin settings page (Settings > Administration > Company Brain). Plain DOM, no build step. */
(function (root) {
  'use strict';
  var host = document.getElementById('cb-admin');
  if (!host) return;
  var L = 'en';
  try { L = String((root.OC && root.OC.getLanguage && root.OC.getLanguage()) || document.documentElement.lang || 'en').toLowerCase().slice(0, 2); } catch (e) { /* ignore */ }
  var D = {
    it: { title: 'Company Brain', sub: 'Impostazioni per tutta l’organizzazione. Valgono per tutti gli utenti.', st: 'Stato dell’indice', st_u: 'utenti indicizzati', st_d: 'documenti', st_l: 'ultimo aggiornamento', never: 'mai',
      re: 'Rileggi tutti i file', re_h: 'Forza una nuova lettura di tutti i documenti al prossimo ciclo (utile dopo aver cambiato esclusioni o tipi).', re_ok: 'Fatto: i file verranno riletti al prossimo aggiornamento.',
      as: 'Assistente', as_name: 'Nome predefinito', as_look: 'Aspetto predefinito', as_chat: 'Mostra la chat dell’assistente agli utenti', as_h: 'Ogni utente può poi cambiare nome e aspetto per sé nelle impostazioni della chat.',
      ai: 'Intelligenza artificiale', ai_on: 'Consenti «Riformula con l’AI»', ai_h: 'Usa il provider testo→testo configurato in Nextcloud (Impostazioni di amministrazione → Intelligenza artificiale). Alla richiesta vengono inviati solo la domanda e i passaggi già trovati (che l’utente può già leggere). Se il provider è un servizio esterno (cloud), quei passaggi escono dal tuo server. Disattivato di default. Se la disattivi, l’app risponde solo con le fonti.',
      ix: 'Indicizzazione', ix_mb: 'Dimensione massima file (MB, 0 = predefinita)', ix_ex: 'Cartelle escluse (una per riga, * ammesso)', ix_ex_h: 'Per nome della cartella, in qualsiasi punto. Esempio: Archivio, Privato, tmp*. Si può escludere una cartella anche mettendoci dentro un file «.nobrain».',
      ix_ty: 'Tipi di file disattivati', ix_ty_h: 'Estensioni separate da virgola, ad esempio: pdf, xlsx.', ix_iv: 'Aggiornamento in background ogni (minuti)',
      ck: 'Controlli e scadenze', ck_st: 'Documento «forse superato» dopo (mesi)', ck_hz: 'Orizzonte delle scadenze (giorni)',
      save: 'Salva', saved: 'Salvato', err: 'Errore: riprova.' },
    de: { title: 'Company Brain', sub: 'Einstellungen für die ganze Organisation. Gelten für alle Benutzer.', st: 'Stand des Index', st_u: 'indexierte Benutzer', st_d: 'Dokumente', st_l: 'letzte Aktualisierung', never: 'nie',
      re: 'Alle Dateien neu einlesen', re_h: 'Erzwingt beim nächsten Durchlauf ein erneutes Lesen aller Dokumente (sinnvoll nach geänderten Ausschlüssen oder Typen).', re_ok: 'Erledigt: Die Dateien werden beim nächsten Durchlauf neu gelesen.',
      as: 'Assistent', as_name: 'Standardname', as_look: 'Standard-Aussehen', as_chat: 'Chat des Assistenten für Benutzer anzeigen', as_h: 'Jeder Benutzer kann Namen und Aussehen danach für sich in den Chat-Einstellungen ändern.',
      ai: 'Künstliche Intelligenz', ai_on: '„Mit KI umformulieren“ erlauben', ai_h: 'Nutzt den in Nextcloud eingerichteten Text-zu-Text-Anbieter (Administrationseinstellungen → Künstliche Intelligenz). Gesendet werden nur die Frage und die bereits gefundenen Textstellen (die der Benutzer ohnehin lesen darf). Ist der Anbieter ein externer Cloud-Dienst, verlassen diese Textstellen Ihren Server. Standardmäßig aus. Ausgeschaltet antwortet die App nur mit den Quellen.',
      ix: 'Indexierung', ix_mb: 'Maximale Dateigröße (MB, 0 = Standard)', ix_ex: 'Ausgeschlossene Ordner (einer pro Zeile, * erlaubt)', ix_ex_h: 'Nach Ordnername, an beliebiger Stelle. Beispiel: Archiv, Privat, tmp*. Ein Ordner lässt sich auch ausschließen, indem man eine Datei „.nobrain“ hineinlegt.',
      ix_ty: 'Deaktivierte Dateitypen', ix_ty_h: 'Endungen, durch Komma getrennt, z. B.: pdf, xlsx.', ix_iv: 'Aktualisierung im Hintergrund alle (Minuten)',
      ck: 'Prüfungen und Fristen', ck_st: 'Dokument „vermutlich veraltet“ nach (Monaten)', ck_hz: 'Fristen-Horizont (Tage)',
      save: 'Speichern', saved: 'Gespeichert', err: 'Fehler: bitte erneut versuchen.' },
    en: { title: 'Company Brain', sub: 'Organisation-wide settings. They apply to every user.', st: 'Index status', st_u: 'indexed users', st_d: 'documents', st_l: 'last update', never: 'never',
      re: 'Re-read all files', re_h: 'Forces every document to be read again on the next run (useful after changing exclusions or types).', re_ok: 'Done: files will be re-read on the next update.',
      as: 'Assistant', as_name: 'Default name', as_look: 'Default look', as_chat: 'Show the assistant chat to users', as_h: 'Each user can still change name and look for themselves in the chat settings.',
      ai: 'Artificial intelligence', ai_on: 'Allow “Rephrase with AI”', ai_h: 'Uses the text-to-text provider configured in Nextcloud (Administration settings → Artificial intelligence). Only the question and the passages already found (which the user can already read) are sent. If that provider is an external cloud service, those passages leave your server. Off by default. When off, the app answers with sources only.',
      ix: 'Indexing', ix_mb: 'Maximum file size (MB, 0 = default)', ix_ex: 'Excluded folders (one per line, * allowed)', ix_ex_h: 'By folder name, anywhere. Example: Archive, Private, tmp*. You can also exclude a folder by putting a “.nobrain” file inside it.',
      ix_ty: 'Disabled file types', ix_ty_h: 'Extensions separated by commas, for example: pdf, xlsx.', ix_iv: 'Background refresh every (minutes)',
      ck: 'Checks and deadlines', ck_st: 'Mark a document “possibly outdated” after (months)', ck_hz: 'Deadline horizon (days)',
      save: 'Save', saved: 'Saved', err: 'Error: please retry.' },
  };
  function t(k) { return (D[L] || D.en)[k] || D.en[k] || k; }
  function url(p) { return root.OC.generateUrl('/apps/companybrain' + p); }
  function api(method, path, body) {
    var o = { method: method, headers: { requesttoken: root.OC.requestToken, 'Content-Type': 'application/json', Accept: 'application/json' }, credentials: 'same-origin' };
    if (body) o.body = JSON.stringify(body);
    return fetch(url(path), o).then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); });
  }
  function h(tag, a, kids) {
    var e = document.createElement(tag);
    Object.keys(a || {}).forEach(function (k) { if (k === 'text') e.textContent = a[k]; else if (k.slice(0, 2) === 'on') e.addEventListener(k.slice(2), a[k]); else if (a[k] != null && a[k] !== false) e.setAttribute(k, a[k] === true ? '' : a[k]); });
    (kids || []).forEach(function (c) { if (c) e.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
    return e;
  }
  function img(id) { try { return root.OC.filePath('companybrain', 'img', id + '.jpg'); } catch (e) { return ''; } }

  api('GET', '/api/admin/settings').then(function (r) {
    var S = r.settings, f = {};
    function row(label, input, hint) { return h('div', { class: 'cb-adm-row' }, [h('label', {}, [h('span', { class: 'cb-adm-l', text: label }), input]), hint ? h('p', { class: 'settings-hint', text: hint }) : null]); }
    function num(key, min, max) { f[key] = h('input', { type: 'number', min: String(min), max: String(max), value: String(S[key]) }); return f[key]; }
    f.assistant_name = h('input', { type: 'text', maxlength: '24', value: S.assistant_name });
    f.exclude = h('textarea', { rows: '4', maxlength: '4000' }); f.exclude.value = S.exclude;
    f.off_types = h('input', { type: 'text', value: S.off_types, placeholder: 'pdf, xlsx' });
    f.chat = h('input', { type: 'checkbox', id: 'cb-a-chat' }); f.chat.checked = !!S.chat;
    f.ai = h('input', { type: 'checkbox', id: 'cb-a-ai' }); f.ai.checked = !!S.ai;
    var look = S.assistant_look, looks = h('div', { class: 'cb-adm-looks', role: 'radiogroup' });
    r.looks.forEach(function (id) {
      var b = h('button', { type: 'button', class: 'cb-adm-look' + (id === look ? ' on' : ''), 'aria-label': id, onclick: function () { look = id; Array.prototype.forEach.call(looks.children, function (x) { x.classList.toggle('on', x === b); }); } }, [id === 'orb' ? h('span', { class: 'cb-adm-orb', text: '◎' }) : h('img', { src: img(id), alt: '' })]);
      looks.appendChild(b);
    });
    var msg = h('span', { class: 'cb-adm-msg' });
    var last = r.stats.last ? new Date(r.stats.last * 1000).toLocaleString() : t('never');
    var stats = h('div', { class: 'cb-adm-stats' }, [[r.stats.users, t('st_u')], [r.stats.docs, t('st_d')], [last, t('st_l')]].map(function (x) { return h('div', {}, [h('b', { text: String(x[0]) }), h('span', { text: x[1] })]); }));
    var reMsg = h('span', { class: 'cb-adm-msg' });
    function save() {
      var body = { assistant_name: f.assistant_name.value, assistant_look: look, chat: f.chat.checked, ai: f.ai.checked, max_mb: f.max_mb.value, exclude: f.exclude.value, off_types: f.off_types.value, stale_months: f.stale_months.value, horizon_days: f.horizon_days.value, interval_min: f.interval_min.value };
      msg.textContent = '…';
      api('POST', '/api/admin/settings', body).then(function (x) { S = x.settings; msg.textContent = t('saved'); msg.className = 'cb-adm-msg ok'; setTimeout(function () { msg.textContent = ''; }, 3000); }).catch(function () { msg.textContent = t('err'); msg.className = 'cb-adm-msg bad'; });
    }
    host.appendChild(h('div', {}, [
      h('h2', { text: t('title') }), h('p', { class: 'settings-hint', text: t('sub') }),
      h('h3', { text: t('st') }), stats,
      h('div', { class: 'cb-adm-inline' }, [h('button', { type: 'button', text: t('re'), onclick: function () { api('POST', '/api/admin/reindex', {}).then(function () { reMsg.textContent = t('re_ok'); reMsg.className = 'cb-adm-msg ok'; }).catch(function () { reMsg.textContent = t('err'); reMsg.className = 'cb-adm-msg bad'; }); } }), reMsg]),
      h('p', { class: 'settings-hint', text: t('re_h') }),
      h('h3', { text: t('as') }), row(t('as_name'), f.assistant_name), h('div', { class: 'cb-adm-row' }, [h('span', { class: 'cb-adm-l', text: t('as_look') }), looks]),
      h('div', { class: 'cb-adm-row' }, [h('label', {}, [f.chat, h('span', { text: ' ' + t('as_chat') })]), h('p', { class: 'settings-hint', text: t('as_h') })]),
      h('h3', { text: t('ai') }), h('div', { class: 'cb-adm-row' }, [h('label', {}, [f.ai, h('span', { text: ' ' + t('ai_on') })]), h('p', { class: 'settings-hint', text: t('ai_h') })]),
      h('h3', { text: t('ix') }), row(t('ix_mb'), num('max_mb', 0, 500)), row(t('ix_ex'), f.exclude, t('ix_ex_h')), row(t('ix_ty'), f.off_types, t('ix_ty_h')), row(t('ix_iv'), num('interval_min', 5, 1440)),
      h('h3', { text: t('ck') }), row(t('ck_st'), num('stale_months', 6, 120)), row(t('ck_hz'), num('horizon_days', 30, 730)),
      h('div', { class: 'cb-adm-inline' }, [h('button', { type: 'button', class: 'primary', text: t('save'), onclick: save }), msg]),
    ]));
  }).catch(function () { host.textContent = t('err'); });
})(window);
