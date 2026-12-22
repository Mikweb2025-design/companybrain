/* SPDX-License-Identifier: AGPL-3.0-or-later
 * Strings for the "Storyline" (it / de / en). Merged into CBI.dict; load after cb-i18n.js. */
(function (root) {
  'use strict';
  if (!root.CBI || !root.CBI.dict) return;
  var D = {
    it: {
      tab_storyline: 'La storia di', sl_title: 'La storia di', sl_sub: 'Scrivi un tema, un cliente o un progetto e guarda come è cambiato ciò che l’azienda ne sa: primo documento, decisioni, valori nel tempo, persone e silenzi.',
      sl_ph: 'Per esempio un cliente o un progetto', sl_make: 'Racconta', sl_try: 'Temi con una storia nei tuoi file',
      sl_film: 'Film', sl_asof: 'In quel giorno', sl_mode: 'Vista', sl_play: 'Riproduci', sl_pause: 'Pausa', sl_prev: 'Evento precedente', sl_next: 'Evento successivo', sl_scrub: 'Scorri il tempo', sl_date: 'Giorno',
      sl_s_first: 'Compare per la prima volta il {d}.', sl_s_docs: '{n} documenti', sl_s_doc1: '1 documento', sl_s_dec: '{n} decisioni', sl_s_dec1: '1 decisione', sl_s_chg: '{n} valori cambiati', sl_s_chg1: '1 valore cambiato', sl_s_quiet: 'Ultimo documento il {d}.',
      sl_chart: 'Linea del tempo di {q}, dal {a} al {b}: {n} documenti, {d} decisioni, {v} valori. Il contenuto completo è negli elenchi qui sotto.',
      sl_lg_river: 'larghezza = documenti in quel periodo', sl_lg_stone: 'decisione', sl_lg_prop: 'proposta, non ancora valida', sl_lg_dash: 'nessuna conferma più recente', sl_today: 'oggi',
      sl_quiet: 'silenzio, {n}', sl_quiet_now: 'In questo periodo nessun documento: silenzio di {n}.', sl_mon: '{n} mesi', sl_day_n: '{n} giorni',
      sl_recent: 'Fonti fino a questo giorno', sl_before: 'Prima di questo giorno nessun documento ne parla.',
      sl_known: 'Noto e valido il {d}', sl_known_h: 'Solo ciò che stava in documenti già esistenti quel giorno, con i valori già validi.', sl_vals: 'Valori', sl_decs: 'Decisioni prese fin qui', sl_who: 'Chi seguiva il tema', sl_nobody: 'Nessuno in quel periodo.',
      sl_ann: 'già annunciato: {v} dal {d}', sl_prop: 'solo proposto: {v}', sl_noval: 'Ancora nessun valore noto.', sl_nodec: 'Ancora nessuna decisione.', sl_ndocs: 'Basato su {n} documenti', sl_older: 'e altre {n} precedenti', sl_rec: 'messo per iscritto il {d}',
      sl_edited: '{n} di questi file sono stati modificati dopo quel giorno. Il testo di allora può essere diverso; controlla le versioni del file.', sl_edited1: 'Uno di questi file è stato modificato dopo quel giorno. Il testo di allora può essere diverso; controlla le versioni del file.',
      sl_threads: 'Valori nel tempo', sl_threads_h: 'Lo stesso valore riconosciuto in più documenti. Ogni passo ha la sua frase, il file e la data.', sl_singles: 'Citati in un solo documento', sl_nothreads: 'Nessun valore compare in almeno due documenti. Prezzi, preavvisi, termini di consegna e simili appaiono qui appena si ripetono.',
      sl_conf: 'Confermato in altri {n} documenti', sl_conf1: 'Confermato in un altro documento', sl_first: 'primo valore', sl_was: 'prima {v}', sl_incl: 'tra cui', sl_fresh: 'nuovo termine', sl_since: 'valido dal {d}', sl_pp: '{n} punti', sl_pp1: '{n} punto',
      sl_src_name: 'data nel nome del file', sl_src_text: 'data nel documento', sl_src_file: 'data del file', sl_f_tentative: 'incerto: proposta o stima', sl_f_conflict: 'incerto: un altro documento dello stesso giorno dice altro', sl_f_per: 'incerto: unità di riferimento non indicata',
      sl_people: 'Chi ha seguito il tema', sl_people_h: 'Referenti nominati nei documenti e proprietari dei file.', sl_docs: 'Tutti i documenti', sl_copies: '{n} copie identiche', sl_copies1: '1 copia identica', sl_mention: 'citazione in un altro documento', sl_pdocs: '{n} documenti', sl_pdocs1: '1 documento',
      sl_save: 'Salva nei miei file', sl_save_asof: 'Salva la situazione al {d}', sl_saved: 'Salvato: {p}', sl_more: 'Continua con', sl_l_briefing: 'Briefing', sl_l_decisions: 'Tutte le decisioni', sl_l_checks: 'Contraddizioni', sl_from_br: 'Guarda la storia',
      sl_none: 'Nei file che puoi aprire non c’è nulla su «{q}».', sl_none_h: 'Prova con il nome come compare nei documenti, oppure con una sola parola.', sl_thin: 'Pochi documenti: è un inizio, non ancora una storia. Ecco ciò che c’è.',
      sl_note_date: 'Data usata per ogni documento: quella nel nome del file, altrimenti quella scritta all’inizio del documento, altrimenti la data del file.', sl_note_amb: '{n} indicazioni omesse perché nello stesso punto o documento c’erano più numeri possibili.', sl_note_amb1: 'Un’indicazione omessa perché c’erano più numeri possibili.', sl_note_trunc: 'Il tema compare in {n} documenti: sono stati letti solo i più pertinenti. Un tema più preciso dà una storia completa.', sl_note_auto: 'Analisi automatica: prima di usarla, apri la fonte.',
      sl_u_month: 'mesi', sl_u_month1: 'mese', sl_u_day: 'giorni', sl_u_day1: 'giorno', sl_u_hour: 'ore', sl_u_hour1: 'ora', sl_p_h: 'ora', sl_p_month: 'mese', sl_p_day: 'giorno', sl_p_year: 'anno', sl_p_pc: 'pezzo',
      tour_11t: 'La storia di', tour_11d: 'Scrivi un cliente o un progetto e riguarda la sua storia come un film: decisioni, prezzi che cambiano, chi se ne occupava e cosa valeva in un certo giorno.',
    },
    de: {
      tab_storyline: 'Werdegang', sl_title: 'Werdegang', sl_sub: 'Gib ein Thema, einen Kunden oder ein Projekt ein und sieh, wie sich das Wissen darüber entwickelt hat: erstes Dokument, Entscheidungen, Werte im Lauf der Zeit, Personen und ruhige Phasen.',
      sl_ph: 'Zum Beispiel ein Kunde oder ein Projekt', sl_make: 'Zeigen', sl_try: 'Themen mit Geschichte in deinen Dateien',
      sl_film: 'Film', sl_asof: 'Stand am Tag', sl_mode: 'Ansicht', sl_play: 'Abspielen', sl_pause: 'Pause', sl_prev: 'Voriges Ereignis', sl_next: 'Nächstes Ereignis', sl_scrub: 'Durch die Zeit bewegen', sl_date: 'Tag',
      sl_s_first: 'Taucht zum ersten Mal am {d} auf.', sl_s_docs: '{n} Dokumente', sl_s_doc1: '1 Dokument', sl_s_dec: '{n} Entscheidungen', sl_s_dec1: '1 Entscheidung', sl_s_chg: '{n} geänderte Werte', sl_s_chg1: '1 geänderter Wert', sl_s_quiet: 'Letztes Dokument am {d}.',
      sl_chart: 'Zeitverlauf zu {q}, vom {a} bis {b}: {n} Dokumente, {d} Entscheidungen, {v} Werte. Der vollständige Inhalt steht in den Listen darunter.',
      sl_lg_river: 'Breite = Dokumente in dieser Zeit', sl_lg_stone: 'Entscheidung', sl_lg_prop: 'Vorschlag, noch nicht gültig', sl_lg_dash: 'seither nicht mehr bestätigt', sl_today: 'heute',
      sl_quiet: 'ruhig, {n}', sl_quiet_now: 'In dieser Zeit gibt es kein Dokument: {n} Ruhe.', sl_mon: '{n} Monate', sl_day_n: '{n} Tage',
      sl_recent: 'Quellen bis zu diesem Tag', sl_before: 'Vor diesem Tag kommt das Thema in keinem Dokument vor.',
      sl_known: 'Bekannt und gültig am {d}', sl_known_h: 'Nur was in Dokumenten stand, die es an diesem Tag schon gab, mit den Werten, die schon galten.', sl_vals: 'Werte', sl_decs: 'Bis dahin entschieden', sl_who: 'Wer das Thema trug', sl_nobody: 'Niemand in dieser Zeit.',
      sl_ann: 'schon angekündigt: {v} ab {d}', sl_prop: 'nur vorgeschlagen: {v}', sl_noval: 'Noch kein Wert bekannt.', sl_nodec: 'Noch keine Entscheidung.', sl_ndocs: 'Grundlage: {n} Dokumente', sl_older: 'und {n} frühere', sl_rec: 'festgehalten am {d}',
      sl_edited: '{n} dieser Dateien wurden nach diesem Tag geändert. Der damalige Text kann anders gelautet haben; sieh in den Dateiversionen nach.', sl_edited1: 'Eine dieser Dateien wurde nach diesem Tag geändert. Der damalige Text kann anders gelautet haben; sieh in den Dateiversionen nach.',
      sl_threads: 'Werte im Lauf der Zeit', sl_threads_h: 'Derselbe Wert, in mehreren Dokumenten wiedererkannt. Jeder Schritt mit Satz, Datei und Datum.', sl_singles: 'Nur in einem Dokument genannt', sl_nothreads: 'Kein Wert kommt in mindestens zwei Dokumenten vor. Preise, Kündigungsfristen, Liefertermine und Ähnliches erscheinen hier, sobald sie sich wiederholen.',
      sl_conf: 'In {n} weiteren Dokumenten bestätigt', sl_conf1: 'In einem weiteren Dokument bestätigt', sl_first: 'erster Wert', sl_was: 'vorher {v}', sl_incl: 'darunter', sl_fresh: 'neuer Termin', sl_since: 'gültig ab {d}', sl_pp: '{n} Punkte', sl_pp1: '{n} Punkt',
      sl_src_name: 'Datum im Dateinamen', sl_src_text: 'Datum im Dokument', sl_src_file: 'Dateidatum', sl_f_tentative: 'unsicher: Vorschlag oder Schätzung', sl_f_conflict: 'unsicher: ein anderes Dokument vom selben Tag nennt etwas anderes', sl_f_per: 'unsicher: Bezugseinheit nicht genannt',
      sl_people: 'Wer das Thema getragen hat', sl_people_h: 'In den Dokumenten genannte Ansprechpersonen und Besitzer der Dateien.', sl_docs: 'Alle Dokumente', sl_copies: '{n} identische Kopien', sl_copies1: '1 identische Kopie', sl_mention: 'in einem anderen Dokument erwähnt', sl_pdocs: '{n} Dokumente', sl_pdocs1: '1 Dokument',
      sl_save: 'In meinen Dateien speichern', sl_save_asof: 'Stand vom {d} speichern', sl_saved: 'Gespeichert: {p}', sl_more: 'Weiter mit', sl_l_briefing: 'Briefing', sl_l_decisions: 'Alle Entscheidungen', sl_l_checks: 'Widersprüche', sl_from_br: 'Werdegang ansehen',
      sl_none: 'In den Dateien, die du öffnen darfst, steht nichts zu „{q}“.', sl_none_h: 'Versuch den Namen so, wie er in den Dokumenten steht, oder nur ein einzelnes Wort.', sl_thin: 'Wenige Dokumente: ein Anfang, noch keine Geschichte. Das ist da.',
      sl_note_date: 'Datum eines Dokuments: das im Dateinamen, sonst das oben im Dokument, sonst das Dateidatum.', sl_note_amb: '{n} Angaben ausgelassen, weil an derselben Stelle oder im selben Dokument mehrere Zahlen in Frage kamen.', sl_note_amb1: 'Eine Angabe ausgelassen, weil mehrere Zahlen in Frage kamen.', sl_note_trunc: 'Das Thema kommt in {n} Dokumenten vor: Nur die passendsten wurden gelesen. Ein genaueres Thema ergibt einen vollständigen Werdegang.', sl_note_auto: 'Automatische Analyse: Öffne vor der Verwendung die Quelle.',
      sl_u_month: 'Monate', sl_u_month1: 'Monat', sl_u_day: 'Tage', sl_u_day1: 'Tag', sl_u_hour: 'Stunden', sl_u_hour1: 'Stunde', sl_p_h: 'Std.', sl_p_month: 'Monat', sl_p_day: 'Tag', sl_p_year: 'Jahr', sl_p_pc: 'Stück',
      tour_11t: 'Werdegang', tour_11d: 'Gib einen Kunden oder ein Projekt ein und sieh dir die Geschichte wie einen Film an: Entscheidungen, geänderte Preise, wer zuständig war und was an einem bestimmten Tag galt.',
    },
    en: {
      tab_storyline: 'Storyline', sl_title: 'Storyline', sl_sub: 'Type a topic, customer or project and see how the company’s knowledge about it evolved: first document, decisions, values over time, people and quiet stretches.',
      sl_ph: 'For example a customer or a project', sl_make: 'Show', sl_try: 'Topics with a history in your files',
      sl_film: 'Film', sl_asof: 'As of a day', sl_mode: 'View', sl_play: 'Play', sl_pause: 'Pause', sl_prev: 'Previous event', sl_next: 'Next event', sl_scrub: 'Move through time', sl_date: 'Day',
      sl_s_first: 'First appears on {d}.', sl_s_docs: '{n} documents', sl_s_doc1: '1 document', sl_s_dec: '{n} decisions', sl_s_dec1: '1 decision', sl_s_chg: '{n} values changed', sl_s_chg1: '1 value changed', sl_s_quiet: 'Last document on {d}.',
      sl_chart: 'Timeline of {q}, from {a} to {b}: {n} documents, {d} decisions, {v} values. The full content is in the lists below.',
      sl_lg_river: 'width = documents in that period', sl_lg_stone: 'decision', sl_lg_prop: 'proposal, not in force', sl_lg_dash: 'not confirmed since', sl_today: 'today',
      sl_quiet: 'quiet, {n}', sl_quiet_now: 'No document in this period: {n} of silence.', sl_mon: '{n} months', sl_day_n: '{n} days',
      sl_recent: 'Sources up to this day', sl_before: 'No document mentions the topic before this day.',
      sl_known: 'Known and valid on {d}', sl_known_h: 'Only what stood in documents that already existed on that day, with the values that already applied.', sl_vals: 'Values', sl_decs: 'Decided by then', sl_who: 'Who carried the topic', sl_nobody: 'Nobody in that period.',
      sl_ann: 'already announced: {v} from {d}', sl_prop: 'only proposed: {v}', sl_noval: 'No value known yet.', sl_nodec: 'No decision yet.', sl_ndocs: 'Based on {n} documents', sl_older: 'and {n} earlier', sl_rec: 'written down on {d}',
      sl_edited: '{n} of these files were changed after that day. The text may have been different then; check the file versions.', sl_edited1: 'One of these files was changed after that day. The text may have been different then; check the file versions.',
      sl_threads: 'Values over time', sl_threads_h: 'The same value recognised in several documents. Every step has its sentence, file and date.', sl_singles: 'Mentioned in one document only', sl_nothreads: 'No value appears in at least two documents. Prices, notice periods, delivery dates and the like show up here as soon as they repeat.',
      sl_conf: 'Confirmed in {n} more documents', sl_conf1: 'Confirmed in one more document', sl_first: 'first value', sl_was: 'before: {v}', sl_incl: 'including', sl_fresh: 'new date', sl_since: 'valid from {d}', sl_pp: '{n} points', sl_pp1: '{n} point',
      sl_src_name: 'date in the file name', sl_src_text: 'date in the document', sl_src_file: 'file date', sl_f_tentative: 'uncertain: proposal or estimate', sl_f_conflict: 'uncertain: another document of the same day says something else', sl_f_per: 'uncertain: reference unit not stated',
      sl_people: 'Who carried the topic', sl_people_h: 'Contact persons named in the documents and owners of the files.', sl_docs: 'All documents', sl_copies: '{n} identical copies', sl_copies1: '1 identical copy', sl_mention: 'mentioned in another document', sl_pdocs: '{n} documents', sl_pdocs1: '1 document',
      sl_save: 'Save to my Files', sl_save_asof: 'Save the state on {d}', sl_saved: 'Saved: {p}', sl_more: 'Continue with', sl_l_briefing: 'Briefing', sl_l_decisions: 'All decisions', sl_l_checks: 'Contradictions', sl_from_br: 'See the storyline',
      sl_none: 'The files you can open say nothing about “{q}”.', sl_none_h: 'Try the name as it is written in the documents, or a single word.', sl_thin: 'Few documents: a beginning, not a story yet. This is what is there.',
      sl_note_date: 'Date used for each document: the one in the file name, else the one written at the top of the document, else the file date.', sl_note_amb: '{n} statements left out because several numbers were possible in the same place or document.', sl_note_amb1: 'One statement left out because several numbers were possible.', sl_note_trunc: 'The topic appears in {n} documents: only the most relevant ones were read. A more precise topic gives a complete story.', sl_note_auto: 'Automatic analysis: open the source before you rely on it.',
      sl_u_month: 'months', sl_u_month1: 'month', sl_u_day: 'days', sl_u_day1: 'day', sl_u_hour: 'hours', sl_u_hour1: 'hour', sl_p_h: 'hour', sl_p_month: 'month', sl_p_day: 'day', sl_p_year: 'year', sl_p_pc: 'piece',
      tour_11t: 'Storyline', tour_11d: 'Type a customer or a project and watch its history like a film: decisions, changing prices, who looked after it and what was valid on a given day.',
    },
  };
  Object.keys(D).forEach(function (l) {
    var tgt = root.CBI.dict[l] || (root.CBI.dict[l] = {});
    Object.keys(D[l]).forEach(function (k) { tgt[k] = D[l][k]; });
  });
})(typeof window !== 'undefined' ? window : globalThis);
