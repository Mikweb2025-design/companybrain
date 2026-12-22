<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Domain;

/** Words of the exported Storyline file. */
final class StorylineText {
	public const L = [
		'it' => ['title' => 'La storia di', 'made' => 'Creato da Company Brain il', 'check' => 'Analisi automatica dei documenti che puoi aprire: controlla le fonti prima di usarla.', 'asof' => 'Situazione al', 'asof_h' => 'Ciò che risultava dai documenti già esistenti quel giorno e i valori già validi.',
			'announced' => 'già annunciato:', 'proposed' => 'solo proposto o stimato:', 'from' => 'dal', 'none' => 'Niente trovato.', 'edited' => 'Questi file sono stati modificati dopo quel giorno; il testo di allora può essere diverso:', 'threads' => 'Valori nel tempo', 'decisions' => 'Decisioni', 'people' => 'Chi ha seguito il tema', 'quiet' => 'Periodi di silenzio', 'days' => 'giorni', 'docs' => 'Documenti',
			'truncated' => 'Il tema compare in troppi documenti: sono stati letti solo i più pertinenti.', 'src_name' => 'data nel nome del file', 'src_text' => 'data nel documento', 'src_file' => 'data del file',
			'f_tentative' => 'incerto: proposta o stima', 'f_conflict' => 'incerto: un altro documento dello stesso giorno dice altro', 'f_per' => 'incerto: unità di riferimento non indicata',
			'u_month' => 'mesi', 'u_month1' => 'mese', 'u_day' => 'giorni', 'u_day1' => 'giorno', 'u_hour' => 'ore', 'u_hour1' => 'ora', 'p_h' => 'ora', 'p_month' => 'mese', 'p_day' => 'giorno', 'p_year' => 'anno', 'p_pc' => 'pezzo', 'p_m2' => 'm²', 'p_m3' => 'm³'],
		'de' => ['title' => 'Werdegang', 'made' => 'Erstellt von Company Brain am', 'check' => 'Automatische Analyse der Dokumente, die du öffnen darfst: Bitte vor der Verwendung die Quellen prüfen.', 'asof' => 'Stand am', 'asof_h' => 'Was aus den an diesem Tag schon vorhandenen Dokumenten hervorging, mit den Werten, die schon galten.',
			'announced' => 'bereits angekündigt:', 'proposed' => 'nur vorgeschlagen oder geschätzt:', 'from' => 'ab', 'none' => 'Nichts gefunden.', 'edited' => 'Diese Dateien wurden nach diesem Tag geändert; der damalige Text kann anders gelautet haben:', 'threads' => 'Werte im Lauf der Zeit', 'decisions' => 'Entscheidungen', 'people' => 'Wer das Thema getragen hat', 'quiet' => 'Ruhige Phasen', 'days' => 'Tage', 'docs' => 'Dokumente',
			'truncated' => 'Das Thema kommt in zu vielen Dokumenten vor: Nur die passendsten wurden gelesen.', 'src_name' => 'Datum im Dateinamen', 'src_text' => 'Datum im Dokument', 'src_file' => 'Dateidatum',
			'f_tentative' => 'unsicher: Vorschlag oder Schätzung', 'f_conflict' => 'unsicher: ein anderes Dokument vom selben Tag nennt etwas anderes', 'f_per' => 'unsicher: Bezugseinheit nicht genannt',
			'u_month' => 'Monate', 'u_month1' => 'Monat', 'u_day' => 'Tage', 'u_day1' => 'Tag', 'u_hour' => 'Stunden', 'u_hour1' => 'Stunde', 'p_h' => 'Std.', 'p_month' => 'Monat', 'p_day' => 'Tag', 'p_year' => 'Jahr', 'p_pc' => 'Stück', 'p_m2' => 'm²', 'p_m3' => 'm³'],
		'en' => ['title' => 'Storyline', 'made' => 'Created by Company Brain on', 'check' => 'Automatic analysis of the documents you can open: check the sources before you rely on it.', 'asof' => 'As of', 'asof_h' => 'What the documents that already existed on that day said, with the values that already applied.',
			'announced' => 'already announced:', 'proposed' => 'only proposed or estimated:', 'from' => 'from', 'none' => 'Nothing found.', 'edited' => 'These files were changed after that day; the text may have been different then:', 'threads' => 'Values over time', 'decisions' => 'Decisions', 'people' => 'Who carried the topic', 'quiet' => 'Quiet stretches', 'days' => 'days', 'docs' => 'Documents',
			'truncated' => 'The topic appears in too many documents: only the most relevant ones were read.', 'src_name' => 'date in the file name', 'src_text' => 'date in the document', 'src_file' => 'file date',
			'f_tentative' => 'uncertain: proposal or estimate', 'f_conflict' => 'uncertain: another document of the same day says something else', 'f_per' => 'uncertain: reference unit not stated',
			'u_month' => 'months', 'u_month1' => 'month', 'u_day' => 'days', 'u_day1' => 'day', 'u_hour' => 'hours', 'u_hour1' => 'hour', 'p_h' => 'hour', 'p_month' => 'month', 'p_day' => 'day', 'p_year' => 'year', 'p_pc' => 'piece', 'p_m2' => 'm²', 'p_m3' => 'm³'],
	];
}
