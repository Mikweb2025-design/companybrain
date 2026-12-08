/* SPDX-License-Identifier: AGPL-3.0-or-later */
(function (root) {
  'use strict';
  var D = {
    it: {
      hero: 'Cosa vuoi sapere sulla tua azienda?', tab_ask: 'Chiedi', tab_galaxy: 'Galassia', tab_decisions: 'Decisioni', tab_checks: 'Controlli', tab_handover: 'Consegne',
      ph_ask: 'Chiedi ai tuoi documenti… es. «Che prezzo abbiamo concordato con Rossi?»', ask: 'Chiedi',
      ex1: 'Che prezzo abbiamo concordato con Rossi?', ex2: 'Chi è il referente per Bianchi?', ex3: 'Cosa abbiamo deciso sul progetto Alpha?', ex4: 'Qual è il preavviso di disdetta?',
      recent: 'Domande recenti', answer: 'Dalle tue fonti', sources: 'Fonti', experts: 'Chi ne sa di più', people: 'Persone indicate nei documenti', decisions_rel: 'Decisioni collegate',
      no_answer: 'Nessuna fonte trovata. Prova con altre parole, o controlla che i file siano indicizzati.', no_source_note: 'Company Brain risponde solo con quello che trova nei documenti, sempre con la fonte.',
      owner_of: 'proprietario di {n} documenti', named_in: 'citato nei documenti', in_galaxy: 'Mostra nella galassia', ai_btn: 'Formula la risposta con l’AI', ai_wait: 'L’AI sta leggendo le fonti…', ai_fail: 'L’AI non ha risposto: usa le fonti qui sotto.', ai_title: 'Risposta dell’AI (solo dalle fonti)', ai_check: 'Controlla sempre le fonti citate.',
      open: 'Apri', modified: 'modificato', by: 'di',
      idx_title: 'Sto leggendo i tuoi file', idx_sub: 'Solo i file che puoi già aprire tu. Ci vuole poco la prima volta.', idx_files: '{n} file trovati', idx_done: 'Pronto: {n} documenti indicizzati',
      st_docs: '{n} documenti', st_upd: 'aggiornato {t}', st_never: 'mai aggiornato', st_refresh: 'Aggiorna ora', st_running: 'Aggiorno…', now: 'adesso', min_ago: '{n} min fa', h_ago: '{n} h fa', d_ago: '{n} g fa',
      gal_search: 'Cerca nella galassia…', gal_hint: 'Trascina per ruotare · rotella per zoomare · clic su una stella', gal_empty: 'Nessun documento da mostrare ancora.', gal_ask: 'Chiedi su questo documento', gal_terms: 'Temi',
      dec_title: 'Memoria delle decisioni', dec_sub: 'Frasi di decisione, approvazione o accordo trovate nei tuoi documenti, ognuna con la sua fonte.', dec_search: 'Filtra le decisioni…', dec_none: 'Nessuna decisione trovata.', dec_undated: 'data del file',
      dl_title: 'Scadenze in arrivo', dl_none: 'Nessuna scadenza nei prossimi 6 mesi.', dl_in: 'tra {n} giorni', dl_today: 'oggi', dl_tomorrow: 'domani',
      chk_title: 'Controlli di coerenza', chk_sub: 'Segnalazioni automatiche: guardale, poi decidi tu.', chk_conf: 'Possibili contraddizioni', chk_dup: 'Documenti identici', chk_stale: 'Documenti forse superati',
      chk_conf_h: 'Stessa voce, valori diversi in documenti sullo stesso tema. Il più recente è in cima.', chk_dup_h: 'Stesso contenuto in file diversi: tieni una copia.', chk_stale_h: 'Listini, regole e manuali non toccati da più di due anni.',
      chk_ok: 'Tutto in ordine.', chk_dismiss: 'Non è un problema', chk_months: '{n} mesi senza modifiche',
      ho_title: 'Libro delle consegne', ho_sub: 'Prima delle ferie o quando lasci un incarico: progetti, lavoro recente, scadenze, decisioni e persone, in un file Markdown.', ho_to: 'Per chi (facoltativo)', ho_note: 'Nota (facoltativa)', ho_lang: 'Lingua', ho_make: 'Prepara', ho_save: 'Salva nei miei file', ho_saved: 'Salvato: {p}', ho_projects: 'Progetti e cartelle', ho_recent: 'Lavoro recente', ho_deadlines: 'Scadenze', ho_decisions: 'Decisioni', ho_people: 'Persone', ho_none: 'Niente da segnalare.', ho_raw: 'Mostra il Markdown', ho_scope_all: 'Pochi file a tuo nome: ho usato tutti quelli che vedi.',
      err: 'Qualcosa non ha funzionato. Riprova.', loading: 'Un attimo…', docs_word: 'documenti',
    },
    de: {
      hero: 'Was willst du über dein Unternehmen wissen?', tab_ask: 'Fragen', tab_galaxy: 'Galaxie', tab_decisions: 'Entscheidungen', tab_checks: 'Prüfungen', tab_handover: 'Übergabe',
      ph_ask: 'Frag deine Dokumente… z. B. „Welchen Preis haben wir mit Rossi vereinbart?“', ask: 'Fragen',
      ex1: 'Welchen Preis haben wir mit Rossi vereinbart?', ex2: 'Wer ist Ansprechpartner für Bianchi?', ex3: 'Was haben wir zum Projekt Alpha entschieden?', ex4: 'Wie lang ist die Kündigungsfrist?',
      recent: 'Letzte Fragen', answer: 'Aus deinen Quellen', sources: 'Quellen', experts: 'Wer sich auskennt', people: 'In den Dokumenten genannte Personen', decisions_rel: 'Zugehörige Entscheidungen',
      no_answer: 'Keine Quelle gefunden. Versuch andere Wörter oder prüfe, ob die Dateien indexiert sind.', no_source_note: 'Company Brain antwortet nur mit dem, was in den Dokumenten steht, immer mit Quelle.',
      owner_of: 'Eigentümer von {n} Dokumenten', named_in: 'in den Dokumenten genannt', in_galaxy: 'In der Galaxie zeigen', ai_btn: 'Antwort mit KI formulieren', ai_wait: 'Die KI liest die Quellen…', ai_fail: 'Die KI hat nicht geantwortet: nutze die Quellen unten.', ai_title: 'KI-Antwort (nur aus den Quellen)', ai_check: 'Zitierte Quellen immer prüfen.',
      open: 'Öffnen', modified: 'geändert', by: 'von',
      idx_title: 'Ich lese deine Dateien', idx_sub: 'Nur Dateien, die du ohnehin öffnen darfst. Beim ersten Mal dauert es etwas.', idx_files: '{n} Dateien gefunden', idx_done: 'Fertig: {n} Dokumente indexiert',
      st_docs: '{n} Dokumente', st_upd: 'aktualisiert {t}', st_never: 'nie aktualisiert', st_refresh: 'Jetzt aktualisieren', st_running: 'Aktualisiere…', now: 'gerade eben', min_ago: 'vor {n} Min.', h_ago: 'vor {n} Std.', d_ago: 'vor {n} T.',
      gal_search: 'In der Galaxie suchen…', gal_hint: 'Ziehen zum Drehen · Mausrad zum Zoomen · Stern anklicken', gal_empty: 'Noch keine Dokumente.', gal_ask: 'Zu diesem Dokument fragen', gal_terms: 'Themen',
      dec_title: 'Entscheidungsgedächtnis', dec_sub: 'Entscheidungen, Genehmigungen und Vereinbarungen aus deinen Dokumenten, jeweils mit Quelle.', dec_search: 'Entscheidungen filtern…', dec_none: 'Keine Entscheidungen gefunden.', dec_undated: 'Dateidatum',
      dl_title: 'Anstehende Fristen', dl_none: 'Keine Fristen in den nächsten 6 Monaten.', dl_in: 'in {n} Tagen', dl_today: 'heute', dl_tomorrow: 'morgen',
      chk_title: 'Konsistenzprüfung', chk_sub: 'Automatische Hinweise: ansehen, dann selbst entscheiden.', chk_conf: 'Mögliche Widersprüche', chk_dup: 'Identische Dokumente', chk_stale: 'Möglicherweise veraltet',
      chk_conf_h: 'Gleiche Angabe, unterschiedliche Werte in Dokumenten zum selben Thema. Das neueste steht oben.', chk_dup_h: 'Gleicher Inhalt in verschiedenen Dateien: eine Kopie behalten.', chk_stale_h: 'Preislisten, Regeln und Handbücher, seit über zwei Jahren unverändert.',
      chk_ok: 'Alles in Ordnung.', chk_dismiss: 'Kein Problem', chk_months: '{n} Monate unverändert',
      ho_title: 'Übergabebuch', ho_sub: 'Vor dem Urlaub oder beim Wechsel: Projekte, aktuelle Arbeit, Fristen, Entscheidungen und Personen als Markdown-Datei.', ho_to: 'An wen (optional)', ho_note: 'Hinweis (optional)', ho_lang: 'Sprache', ho_make: 'Erstellen', ho_save: 'In meinen Dateien speichern', ho_saved: 'Gespeichert: {p}', ho_projects: 'Projekte und Ordner', ho_recent: 'Aktuelle Arbeit', ho_deadlines: 'Fristen', ho_decisions: 'Entscheidungen', ho_people: 'Personen', ho_none: 'Nichts zu melden.', ho_raw: 'Markdown anzeigen', ho_scope_all: 'Wenige Dateien auf deinen Namen: ich habe alle sichtbaren genommen.',
      err: 'Das hat nicht geklappt. Bitte erneut versuchen.', loading: 'Einen Moment…', docs_word: 'Dokumente',
    },
    en: {
      hero: 'What do you want to know about your company?', tab_ask: 'Ask', tab_galaxy: 'Galaxy', tab_decisions: 'Decisions', tab_checks: 'Checks', tab_handover: 'Handover',
      ph_ask: 'Ask your documents… e.g. “What price did we agree with Rossi?”', ask: 'Ask',
      ex1: 'What price did we agree with Rossi?', ex2: 'Who is the contact for Bianchi?', ex3: 'What did we decide about project Alpha?', ex4: 'What is the notice period?',
      recent: 'Recent questions', answer: 'From your sources', sources: 'Sources', experts: 'Who knows most', people: 'People named in the documents', decisions_rel: 'Related decisions',
      no_answer: 'No source found. Try other words, or check that your files are indexed.', no_source_note: 'Company Brain only answers with what is in your documents, always with the source.',
      owner_of: 'owner of {n} documents', named_in: 'named in the documents', in_galaxy: 'Show in galaxy', ai_btn: 'Phrase the answer with AI', ai_wait: 'The AI is reading the sources…', ai_fail: 'The AI did not answer: use the sources below.', ai_title: 'AI answer (from the sources only)', ai_check: 'Always check the cited sources.',
      open: 'Open', modified: 'modified', by: 'by',
      idx_title: 'Reading your files', idx_sub: 'Only files you can already open. The first time takes a moment.', idx_files: '{n} files found', idx_done: 'Ready: {n} documents indexed',
      st_docs: '{n} documents', st_upd: 'updated {t}', st_never: 'never updated', st_refresh: 'Update now', st_running: 'Updating…', now: 'just now', min_ago: '{n} min ago', h_ago: '{n} h ago', d_ago: '{n} d ago',
      gal_search: 'Search the galaxy…', gal_hint: 'Drag to rotate · wheel to zoom · click a star', gal_empty: 'No documents to show yet.', gal_ask: 'Ask about this document', gal_terms: 'Topics',
      dec_title: 'Decision memory', dec_sub: 'Decisions, approvals and agreements found in your documents, each with its source.', dec_search: 'Filter decisions…', dec_none: 'No decisions found.', dec_undated: 'file date',
      dl_title: 'Upcoming deadlines', dl_none: 'No deadlines in the next 6 months.', dl_in: 'in {n} days', dl_today: 'today', dl_tomorrow: 'tomorrow',
      chk_title: 'Consistency checks', chk_sub: 'Automatic hints: have a look, then decide.', chk_conf: 'Possible contradictions', chk_dup: 'Identical documents', chk_stale: 'Possibly out of date',
      chk_conf_h: 'Same item, different values in documents about the same topic. The newest is on top.', chk_dup_h: 'Same content in different files: keep one copy.', chk_stale_h: 'Price lists, policies and manuals untouched for over two years.',
      chk_ok: 'All good.', chk_dismiss: 'Not a problem', chk_months: '{n} months unchanged',
      ho_title: 'Handover book', ho_sub: 'Before holidays or when you hand over a role: projects, recent work, deadlines, decisions and people in one Markdown file.', ho_to: 'For whom (optional)', ho_note: 'Note (optional)', ho_lang: 'Language', ho_make: 'Prepare', ho_save: 'Save to my files', ho_saved: 'Saved: {p}', ho_projects: 'Projects and folders', ho_recent: 'Recent work', ho_deadlines: 'Deadlines', ho_decisions: 'Decisions', ho_people: 'People', ho_none: 'Nothing to report.', ho_raw: 'Show Markdown', ho_scope_all: 'Few files in your name: I used everything you can see.',
      err: 'Something went wrong. Please try again.', loading: 'One moment…', docs_word: 'documents',
    },
  };
  function lang() {
    var l = '';
    try { l = (root.OC && root.OC.getLanguage && root.OC.getLanguage()) || document.documentElement.lang || navigator.language || 'en'; } catch (e) { l = 'en'; }
    l = String(l).toLowerCase().slice(0, 2);
    return D[l] ? l : 'en';
  }
  var L = lang();
  root.CBI = {
    lang: L,
    t: function (k, v) {
      var s = (D[L] && D[L][k]) || D.en[k] || k;
      if (v) Object.keys(v).forEach(function (x) { s = s.split('{' + x + '}').join(v[x]); });
      return s;
    },
    dict: D,
  };
})(typeof window !== 'undefined' ? window : globalThis);
