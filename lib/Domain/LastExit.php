<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Domain;

/**
 * "Last Exit": the last day on which a contract can still be cancelled. That day is usually written nowhere: it follows from the end of
 * the term (or the start and the length), the notice period and the renewal clause. This class reads those clauses in DE/IT/EN and does the
 * arithmetic. Conservative on purpose: only clear wordings count, every clause keeps its sentence, and where the text says nothing
 * (e.g. the length of a renewal) nothing is assumed.
 */
final class LastExit {
	private const Q = '(\d{1,3}|ein(?:e[mnrs]?)?|zwei|drei|vier|fünf|sechs|sieben|acht|neun|zehn|elf|zwölf|un[oa]?|due|tre|quattro|cinque|sei|sette|otto|nove|dieci|undici|dodici|one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve|thirty|sixty|ninety)';
	private const U = '(tag(?:e[n]?)?|woche[n]?|monat(?:e[n]?|s)?|jahr(?:e[n]?|es)?|giorn[oi]|settiman[ae]|mes[ei]|ann[oi]|days?|weeks?|months?|years?)';
	private const WORDS = ['ein' => 1, 'eine' => 1, 'einem' => 1, 'einen' => 1, 'einer' => 1, 'eines' => 1, 'un' => 1, 'uno' => 1, 'una' => 1, 'one' => 1, 'zwei' => 2, 'due' => 2, 'two' => 2, 'drei' => 3, 'tre' => 3, 'three' => 3,
		'vier' => 4, 'quattro' => 4, 'four' => 4, 'fünf' => 5, 'cinque' => 5, 'five' => 5, 'sechs' => 6, 'sei' => 6, 'six' => 6, 'sieben' => 7, 'sette' => 7, 'seven' => 7, 'acht' => 8, 'otto' => 8, 'eight' => 8,
		'neun' => 9, 'nove' => 9, 'nine' => 9, 'zehn' => 10, 'dieci' => 10, 'ten' => 10, 'elf' => 11, 'undici' => 11, 'eleven' => 11, 'zwölf' => 12, 'dodici' => 12, 'twelve' => 12, 'thirty' => 30, 'sixty' => 60, 'ninety' => 90];
	private const CANCEL = '/kündig|kündbar|preavviso|disdett|disdire|recesso|recedere|\bnotice\b|terminat|\bcancel/iu';
	private const DATE = '(\d{4}-\d{2}-\d{2}|\d{1,2}[.\/]\d{1,2}[.\/](?:\d{4}|\d{2})|\d{1,2}\.?\s+\p{L}{3,9}\.?,?\s+\d{4})';
	private const END = '(?:laufzeit\s+(?:\p{L}+\s+){0,3}?bis(?:\s+zum)?|läuft\s+(?:\p{L}+\s+){0,3}?bis(?:\s+zum)?|befristet\s+bis(?:\s+zum)?|gültig\s+bis(?:\s+zum)?|gilt\s+bis(?:\s+zum)?|endet\s+(?:am|zum|mit\s+ablauf\s+des)|(?:vertragsende|laufzeitende|vertragsablauf)\s*:?(?:\s+(?:ist\s+)?(?:am|zum))?|läuft\s+am|valid[oa]?\s+fino\s+al|ha\s+durata\s+fino\s+al|(?:data\s+di\s+)?scadenza(?:\s+del\s+contratto)?\s*:?(?:\s+(?:è|il|al|del)){0,2}|scade\s+il|termina\s+il|valid\s+(?:until|through)|(?:runs|remains\s+in\s+force)\s+(?:until|through)|ends\s+on|expires?\s+(?:on)?|(?:end|expiry|expiration)\s+date\s*:?(?:\s+is)?)';
	private const WEAK_END = '(?:bis\s+zum|fino\s+al|until|through)';
	private const CONTRACTISH = '/vertrag|laufzeit|abonnement|\babo\b|lizenz|mietverhältnis|versicherung|contratt|abbonament|locazione|polizza|licenza|contract|agreement|subscription|lease|licen[cs]e|policy/iu';
	private const START = '(?:vertragsbeginn|mietbeginn|laufzeitbeginn|beginnt\s+am|beginn\s*:|mit\s+wirkung\s+(?:vom|zum)|ab\s+dem|decorrenza(?:\s+(?:dal|il))?|a\s+partire\s+dal|inizio\s*:?(?:\s+il)?|start\s+date\s*:?|commenc(?:es|ing)(?:\s+on)?|effective\s+(?:from|date\s*:?)|starts?\s+on)';
	private const NORENEW = '/nicht\s+(?:automatisch|stillschweigend)|keine\s+(?:automatische|stillschweigende)|verlängert\s+sich\s+nicht|ohne\s+(?:automatische|stillschweigende)\s+verlängerung|non\s+si\s+rinnova|senza\s+(?:tacito\s+)?rinnovo|no\s+automatic\s+renewal|(?:does|will|shall)\s+not\s+(?:automatically\s+)?renew/iu';
	private const RENEW = '/verlängert\s+sich|automatische[rn]?\s+verlängerung|stillschweigend\s+(?:um|verlängert)|si\s+rinnova|si\s+intende\s+(?:tacitamente\s+)?(?:rinnovat|prorogat)|rinnovo\s+(?:tacito|automatico)|tacitamente\s+rinnovat|(?:automatically\s+renew|renews?\s+automatically|auto[- ]?renew|shall\s+renew|renews\s+for)/iu';
	private const DRAFT = '/angebot|offerta|preventivo|\boffer\b|quote|quotation|entwurf|\bdraft\b|bozza/iu';

	/** words of the saved letter and of the reading of it; "made"/"title" also mark it as an export of this app */
	public const L = [
		'de' => ['title' => 'Kündigungsentwurf', 'made' => 'Erstellt von Company Brain am', 'check' => 'Entwurf aus deinen Dokumenten, keine Rechtsberatung: Fristen und Form (Schriftform, Zugang) selbst prüfen. Kopfzeilen vor dem Senden löschen.',
			'subject' => 'Kündigung: {name}', 'hello' => 'Sehr geehrte Damen und Herren,', 'body' => 'hiermit kündigen wir den Vertrag „{name}“ fristgerecht zum {end}, hilfsweise zum nächstmöglichen Zeitpunkt.', 'body_any' => 'hiermit kündigen wir den Vertrag „{name}“ zum nächstmöglichen Zeitpunkt.', 'confirm' => 'Bitte bestätigen Sie uns den Eingang dieser Kündigung und das Vertragsende schriftlich.', 'bye' => 'Mit freundlichen Grüßen', 'from' => '[Name, Anschrift]', 'to' => '[Empfänger, Anschrift]', 'ref' => '[Vertrags- oder Kundennummer]', 'sign' => '[Unterschrift]', 'due' => 'Muss spätestens am {d} beim Empfänger sein.', 'basis' => 'Grundlage in deinen Dokumenten', 'place' => '[Ort], {d}'],
		'it' => ['title' => 'Bozza di disdetta', 'made' => 'Creata da Company Brain il', 'check' => 'Bozza ricavata dai tuoi documenti, non è consulenza legale: controlla termini e forma (raccomandata, PEC). Cancella queste righe prima di inviare.',
			'subject' => 'Disdetta: {name}', 'hello' => 'Spett.le destinatario,', 'body' => 'con la presente comunichiamo la disdetta del contratto «{name}» nei termini previsti, con effetto dal {end} e comunque alla prima data utile.', 'body_any' => 'con la presente comunichiamo il recesso dal contratto «{name}» alla prima data utile.', 'confirm' => 'Vi chiediamo di confermare per iscritto la ricezione e la data di cessazione.', 'bye' => 'Distinti saluti', 'from' => '[Nome, indirizzo]', 'to' => '[Destinatario, indirizzo]', 'ref' => '[Numero contratto o cliente]', 'sign' => '[Firma]', 'due' => 'Deve arrivare al destinatario entro il {d}.', 'basis' => 'Da dove viene, nei tuoi documenti', 'place' => '[Luogo], {d}'],
		'en' => ['title' => 'Cancellation draft', 'made' => 'Created by Company Brain on', 'check' => 'A draft built from your documents, not legal advice: check the deadline and the required form yourself. Delete these lines before sending.',
			'subject' => 'Notice of termination: {name}', 'hello' => 'Dear Sir or Madam,', 'body' => 'we hereby give notice to terminate the agreement “{name}” with effect from the end of its term on {end}, or otherwise at the earliest possible date.', 'body_any' => 'we hereby give notice to terminate the agreement “{name}” at the earliest possible date.', 'confirm' => 'Please confirm receipt of this notice and the end date in writing.', 'bye' => 'Yours faithfully', 'from' => '[Name, address]', 'to' => '[Recipient, address]', 'ref' => '[Contract or customer number]', 'sign' => '[Signature]', 'due' => 'Must reach the recipient by {d}.', 'basis' => 'Basis in your documents', 'place' => '[Place], {d}'],
	];

	// ---------- reading ----------

	/** Sentences; PDF line wraps are joined and "31. Dezember" is kept together. @return string[] */
	public static function sentences(string $text): array {
		$text = preg_replace('/(?<=\p{L}{2}|,)[ \t]*\r?\n[ \t]*(?=\p{Ll}|\d{1,2}[. ])/u', ' ', $text) ?? $text;
		$text = preg_replace('/(\d{1,2})\.\s+(?=(?:Januar|Jänner|Februar|März|April|Mai|Juni|Juli|August|September|Oktober|November|Dezember)\b)/u', '$1 ', $text) ?? $text;
		$text = preg_replace('/\b(ca|bzw|ggf|inkl|zzgl|Art|art|Nr|nr|z\. ?B)\.\s+/u', '$1 ', $text) ?? $text;
		return Extractor::sentences($text);
	}

	private static function qty(string $q): int {
		return ctype_digit($q) ? (int)$q : (self::WORDS[mb_strtolower($q)] ?? 0);
	}

	/** @return array{0:int,1:string}|null [n, 'd'|'m'] */
	private static function span(string $q, string $u): ?array {
		$n = self::qty($q);
		$u = mb_strtolower($u);
		if ($n < 1) {
			return null;
		}
		$r = match (true) {
			(bool)preg_match('/^(tag|giorn|day)/u', $u) => [$n, 'd'],
			(bool)preg_match('/^(woche|settiman|week)/u', $u) => [$n * 7, 'd'],
			(bool)preg_match('/^(monat|mes|month)/u', $u) => [$n, 'm'],
			default => [$n * 12, 'm'],
		};
		return ($r[1] === 'd' && $r[0] <= 730) || ($r[1] === 'm' && $r[0] <= 120) ? $r : null;
	}

	/** @return array{0:int,1:string}|null */
	private static function notice(string $s): ?array {
		if (preg_match(self::CANCEL, $s) !== 1) {
			return null;
		}
		$q = self::Q;
		$u = self::U;
		$patterns = [
			// "Kündigungsfrist: 3 Monate", "Frist von drei Monaten", "preavviso di 60 giorni", "notice period of 30 days"
			'/(?:kündigungsfrist|frist\s+von|preavviso(?:\s+di\s+disdetta)?|notice\s+period|(?:written|prior)\s+notice\s+of|notice\s+of)\s*(?::|=|von|beträgt|ist|di|è|pari\s+a|of|is)?\s*(?:mindestens\s+|almeno\s+|at\s+least\s+)?' . $q . '\s*(?:\(\d+\)\s*)?' . $u . '/iu',
			// "3 Monate vor Ablauf", "con 3 mesi di preavviso", "90 days' notice", "6 Wochen Kündigungsfrist"
			'/\b' . $q . '[\s-]+(?:\(\d+\)\s*)?' . $u . '[’\']?\s*(?:kündigungsfrist|frist\b|di\s+preavviso|(?:(?:prior|written)\s+){0,2}notice|vor\s+(?:dem\s+)?(?:ablauf|vertragsende|laufzeitende|ende)|zum\s+(?:ende|monatsende|quartalsende|jahresende|vertragsende)|prima\s+della\s+scadenza|before\s+(?:the\s+)?(?:end|expiry|expiration|renewal)|in\s+advance)/iu',
		];
		foreach ($patterns as $p) {
			if (preg_match($p, $s, $m) === 1) {
				return self::span($m[1], $m[2]);
			}
		}
		return null;
	}

	private static function iso(string $raw): ?string {
		return Dates::find($raw);
	}

	private static function renewal(string $s): ?array {
		if (preg_match(self::NORENEW, $s) === 1) {
			return ['renews' => false, 'months' => 0];
		}
		if (preg_match(self::RENEW, $s, $hit, PREG_OFFSET_CAPTURE) !== 1) {
			return null;
		}
		$tail = substr($s, (int)$hit[0][1]);
		// the notice period in the same sentence is not the length of the renewal
		$tail = preg_replace('/(?:preavviso(?:\s+di\s+disdetta)?|frist\s+von|notice(?:\s+period)?\s+of)\s*(?:di\s+|of\s+)?(?:almeno\s+|mindestens\s+)?' . self::Q . '\s*' . self::U . '/iu', ' ', $tail) ?? $tail;
		$months = 0;
		if (preg_match('/(?:\bum|\bjeweils|\bper|\bfor|\bdi|\bof)\s+(?:(?:jeweils|ein(?:em)?\s+weiteres|weitere[snm]?|successive|additional|further|un\s+ulteriore|altr[ie]|ulteriori)\s+){0,3}(?:periodi\s+(?:successivi\s+)?di\s+)?' . self::Q . '(?:[\s-]+(?:\(\d+\)\s*)?|[\s-]+weitere[sn]?\s+)' . self::U . '/iu', $tail, $m) === 1) {
			$sp = self::span($m[1], $m[2]);
			$months = $sp !== null && $sp[1] === 'm' ? $sp[0] : 0;
		} elseif (preg_match('/um\s+(?:jeweils\s+)?(?:ein\s+)?(?:weiteres\s+)?jahr\b|di\s+anno\s+in\s+anno|di\s+un\s+anno|per\s+un\s+anno|for\s+(?:one|a)\s+(?:further\s+)?year|year\s+to\s+year|annually|jährlich|annualmente/iu', $tail) === 1) {
			$months = 12;
		} elseif (preg_match('/di\s+mese\s+in\s+mese|month\s+to\s+month|monatlich/iu', $tail) === 1) {
			$months = 1;
		}
		return ['renews' => true, 'months' => $months];
	}

	/** @return 'month'|'quarter'|'year'|null */
	private static function periodEnd(string $s): ?string {
		if (preg_match(self::CANCEL, $s) !== 1) {
			return null;
		}
		return match (true) {
			(bool)preg_match('/monatsende|zum\s+ende\s+(?:eines|des|jeden)\s+(?:kalender)?monats|fine\s+(?:del\s+|di\s+ogni\s+)?mese|end\s+of\s+(?:a|the|any|each)\s+(?:calendar\s+)?month/iu', $s) => 'month',
			(bool)preg_match('/quartalsende|zum\s+ende\s+(?:eines|des|jeden)\s+(?:kalender)?(?:quartals|vierteljahres)|fine\s+(?:del\s+|di\s+ogni\s+)?trimestre|end\s+of\s+(?:a|the|any|each)\s+(?:calendar\s+)?quarter/iu', $s) => 'quarter',
			(bool)preg_match('/jahresende|zum\s+ende\s+(?:eines|des|jeden)\s+(?:kalender|vertrags)?jahres|fine\s+(?:dell[\'’]|di\s+ogni\s+)anno|end\s+of\s+(?:a|the|any|each)\s+(?:calendar\s+)?year/iu', $s) => 'year',
			default => null,
		};
	}

	/** Monthly fee in the currency named by the sentence. @return array{0:float,1:string}|null */
	private static function fee(string $s): ?array {
		$num = '(\d{1,3}(?:[.,\' \x{00A0}]\d{3})+(?:[.,]\d{1,2})?|\d+(?:[.,]\d{1,2})?)';
		$cur = '(€|EUR\b|Euro\b|CHF\b|USD\b|\$|£|GBP\b)';
		$per = '(pro\s+monat|monatlich\p{L}*|je\s+monat|\/\s*monat|al\s+mese|mensil\p{L}*|per\s+month|monthly|\/\s*month|pro\s+jahr|jährlich\p{L}*|je\s+jahr|im\s+jahr|\/\s*jahr|all[\'’]\s*anno|annu[oi]\b|annualmente|annuale|per\s+year|per\s+annum|annually|yearly|\/\s*year)';
		$amount = '(?:' . $cur . '\s*' . $num . '|' . $num . '\s*' . $cur . ')';
		$value = null;
		$unit = null;
		$period = null;
		if (preg_match('/' . $amount . '(?:\s*(?:netto|brutto|net|zzgl\s+MwSt|\+\s*IVA|IVA\s+esclusa|excl\.?\s+VAT))?\s*' . $per . '/iu', $s, $m) === 1) {
			[$value, $unit, $period] = ($m[1] ?? '') !== '' ? [$m[2], $m[1], $m[5]] : [$m[3], $m[4], $m[5]];
		} elseif (preg_match('/' . $per . '[^\d€$£.;]{0,30}?' . $amount . '/iu', $s, $m) === 1) {
			[$period, $value, $unit] = ($m[2] ?? '') !== '' ? [$m[1], $m[3], $m[2]] : [$m[1], $m[4], $m[5]];
		}
		if ($value === null) {
			return null;
		}
		$v = Amounts::number($value);
		if ($v === null || $v <= 0) {
			return null;
		}
		$yearly = preg_match('/jahr|jährlich|ann|year/iu', $period) === 1;
		$c = match (mb_strtoupper($unit)) {
			'CHF' => 'CHF', 'USD', '$' => 'USD', 'GBP', '£' => 'GBP', default => 'EUR',
		};
		return [$yearly ? $v / 12 : $v, $c];
	}

	private static function lang(string $s): string {
		$it = preg_match_all('/\b(il|della|contratto|disdetta|preavviso|mesi|giorni|rinnova|scadenza|recesso)\b/iu', $s);
		$de = preg_match_all('/\b(der|die|das|und|vertrag|kündigung\p{L}*|frist|monate[n]?|laufzeit|verlängert|zum)\b/iu', $s);
		$en = preg_match_all('/\b(the|of|agreement|contract|notice|months?|terminat\p{L}+|renews?)\b/iu', $s);
		return $it > $de && $it > $en ? 'it' : ($de >= $en && $de > 0 ? 'de' : 'en');
	}

	/**
	 * The clauses of one document, or null when it has no cancellation clause at all.
	 * @return array<string,mixed>|null
	 */
	public static function read(string $name, string $body): ?array {
		if (preg_match(self::CANCEL, $body) !== 1) {
			return null;
		}
		$notices = $ends = $starts = $terms = $renews = $periods = $fees = [];
		$anytime = null;
		$q = self::Q;
		$u = self::U;
		foreach (self::sentences($body) as $s) {
			if (mb_strlen($s) > 500 || mb_strlen($s) < 6) {
				continue;
			}
			$n = self::notice($s);
			if ($n !== null) {
				$notices[] = [$n, $s];
			}
			$r = self::renewal($s);
			if ($r !== null) {
				$renews[] = [$r, $s];
			}
			$p = self::periodEnd($s);
			if ($p !== null) {
				$periods[] = [$p, $s];
			}
			if (preg_match('/(?<![\p{L}])' . self::END . '\s*' . self::DATE . '/iu', $s, $m) === 1
				|| (preg_match(self::CONTRACTISH, $s) === 1 && preg_match(self::CANCEL, $s) !== 1 && preg_match('/(?<![\p{L}])' . self::WEAK_END . '\s+' . self::DATE . '/iu', $s, $m) === 1)) {
				$d = self::iso($m[1]);
				if ($d !== null) {
					$ends[] = [$d, $s];
				}
			}
			if (preg_match('/(?<![\p{L}])' . self::START . '\s*(?:dem\s+|il\s+)?' . self::DATE . '/iu', $s, $m) === 1) {
				$d = self::iso($m[1]);
				if ($d !== null) {
					$starts[] = [$d, $s];
				}
			}
			if (preg_match('/(?:mindestlaufzeit|(?:vertrags)?laufzeit|vertragsdauer|durata(?:\s+(?:minima|del\s+contratto))?|(?:initial\s+)?term\b|läuft\s+(?:zunächst\s+)?(?:für\s+)?)\s*(?::|=|von|beträgt|ist|di|è|pari\s+a|of|is)?\s*(?:zunächst\s+|initially\s+)?' . $q . '[\s-]+(?:\(\d+\)\s*)?' . $u . '/iu', $s, $m) === 1) {
				$sp = self::span($m[1], $m[2]);
				if ($sp !== null && $sp[1] === 'm') {
					$terms[] = [$sp[0], $s];
				}
			}
			if (preg_match(self::CANCEL, $s) === 1 && preg_match('/jederzeit|in\s+qualsiasi\s+momento|at\s+any\s+time/iu', $s) === 1) {
				$anytime = $s;
			}
			$f = self::fee($s);
			if ($f !== null) {
				$fees[] = [$f, $s];
			}
		}
		if ($notices === []) {
			return null;
		}
		$out = ['name' => $name, 'lang' => self::lang(mb_substr($body, 0, 4000)), 'draft' => preg_match(self::DRAFT, $name) === 1, 'evidence' => [], 'flags' => [],
			'notice' => null, 'end' => null, 'endFrom' => null, 'renews' => null, 'renewMonths' => 0, 'period' => null, 'anytime' => false, 'fee' => null, 'currency' => null];
		// several different notice periods: the longest one is the safe choice
		$days = static fn ($n) => $n[1] === 'm' ? $n[0] * 31 : $n[0];
		usort($notices, static fn ($a, $b) => $days($b[0]) <=> $days($a[0]));
		$out['notice'] = $notices[0][0];
		$out['evidence']['notice'] = $notices[0][1];
		if (count(array_unique(array_map(static fn ($x) => $x[0][0] . $x[0][1], $notices))) > 1) {
			$out['flags'][] = 'notices';
		}
		if ($ends !== []) {
			usort($ends, static fn ($a, $b) => strcmp($b[0], $a[0]));
			$out['end'] = $ends[0][0];
			$out['endFrom'] = 'stated';
			$out['evidence']['end'] = $ends[0][1];
			if (count(array_unique(array_column($ends, 0))) > 1) {
				$out['flags'][] = 'ends';
			}
		} elseif ($starts !== [] && $terms !== []) {
			$out['end'] = self::day(self::addMonths(self::date($starts[0][0]), $terms[0][0])->modify('-1 day'));
			$out['endFrom'] = 'computed';
			$out['termMonths'] = $terms[0][0];
			$out['start'] = $starts[0][0];
			$out['evidence']['start'] = $starts[0][1];
			if ($terms[0][1] !== $starts[0][1]) {
				$out['evidence']['term'] = $terms[0][1];
			}
		}
		foreach ($renews as [$r, $s]) {
			// "no automatic renewal" wins; otherwise the first clause that names a length
			if ($out['renews'] === null || !$r['renews'] || ($out['renews'] && $out['renewMonths'] === 0 && $r['months'] > 0)) {
				$out['renews'] = $r['renews'];
				$out['renewMonths'] = $r['months'];
				$out['evidence']['renewal'] = $s;
				if (!$r['renews']) {
					break;
				}
			}
		}
		if ($out['end'] === null) {
			if ($periods !== []) {
				$out['period'] = $periods[0][0];
				$out['evidence']['period'] = $periods[0][1];
			} elseif ($anytime !== null) {
				$out['anytime'] = true;
				$out['evidence']['period'] = $anytime;
			}
		}
		if ($fees !== [] && count(array_unique(array_map(static fn ($x) => $x[0][1] . round($x[0][0], 2), $fees))) === 1) {
			$out['fee'] = $fees[0][0][0];
			$out['currency'] = $fees[0][0][1];
			$out['evidence']['fee'] = $fees[0][1];
		}
		$out['evidence'] = array_map(static fn ($s) => mb_strlen($s) > 320 ? mb_substr($s, 0, 319) . '…' : $s, $out['evidence']);
		return $out;
	}

	// ---------- arithmetic ----------

	private static function date(string $iso): \DateTimeImmutable {
		return new \DateTimeImmutable($iso . ' 12:00:00', new \DateTimeZone('UTC'));
	}

	private static function day(\DateTimeImmutable $d): string {
		return $d->format('Y-m-d');
	}

	/** Month arithmetic that stays inside the month: 31 January + 1 month = 28/29 February. */
	public static function addMonths(\DateTimeImmutable $d, int $n): \DateTimeImmutable {
		$first = $d->modify('first day of this month')->modify(($n >= 0 ? '+' : '') . $n . ' months');
		return $first->setDate((int)$first->format('Y'), (int)$first->format('n'), min((int)$d->format('j'), (int)$first->format('t')));
	}

	/**
	 * Last day on which the notice may arrive so that the contract ends with $end (the last day of the term).
	 * 3 months to 31.12. => 30.09.; 4 weeks to 31.12. => 03.12.
	 * @param array{0:int,1:string} $notice
	 */
	public static function lastDay(string $end, array $notice): string {
		$after = self::date($end)->modify('+1 day');
		$from = $notice[1] === 'm' ? self::addMonths($after, -$notice[0]) : $after->modify('-' . $notice[0] . ' days');
		return self::day($from->modify('-1 day'));
	}

	/** The end of the term that starts on the day after $first, $k renewals later. */
	private static function renewed(string $first, int $months, int $k): string {
		return self::day(self::addMonths(self::date($first)->modify('+1 day'), $months * $k)->modify('-1 day'));
	}

	private static function periodLast(string $today, string $period, int $k): string {
		$d = self::date($today);
		$y = (int)$d->format('Y');
		$m = (int)$d->format('n');
		$len = ['month' => 1, 'quarter' => 3, 'year' => 12][$period];
		$lastMonth = (intdiv($m - 1, $len) + 1) * $len;
		return self::day(self::addMonths($d->setDate($y, 1, 1), $lastMonth - 1 + $k * $len)->modify('last day of this month'));
	}

	/**
	 * Where a contract stands today. Null: the term is over and nothing renews it.
	 * State "renews" (act by deadline or it runs on), "fixed" (ends anyway, renewal not stated or stated as none), "passed" (the window of a
	 * term without stated renewal is closed), "flex" (open-ended, ends at a period end), "anytime", "open" (end or renewal length not stated).
	 * @param array<string,mixed> $c result of read()
	 * @return array<string,mixed>|null
	 */
	public static function plan(array $c, string $today): ?array {
		$p = ['state' => 'open', 'deadline' => null, 'end' => null, 'locked' => null, 'missed' => null, 'rolled' => 0, 'next' => [], 'days' => null, 'stake' => null, 'stakeMonths' => 0];
		$n = $c['notice'];
		if ($c['end'] !== null) {
			$end = $c['end'];
			$renews = $c['renews'] === true && $c['renewMonths'] > 0;
			if (!$renews) {
				if ($end < $today) {
					// a renewal clause without a length: it may well still run, but the date is unknown
					return $c['renews'] === true ? ['end' => $end] + $p : null;
				}
				$d = self::lastDay($end, $n);
				$p['end'] = $end;
				$p['deadline'] = $d;
				$p['state'] = $d >= $today ? ($c['renews'] === true ? 'renews' : 'fixed') : 'passed';
			} else {
				$k = 0;
				$cur = $end;
				while (self::lastDay($cur, $n) < $today && $k < 1200) {
					if ($cur >= $today) {
						// the window of the running term is closed: it runs to $cur and already renews once more
						$p['locked'] = $cur;
						$p['missed'] = self::lastDay($cur, $n);
					} else {
						$p['rolled']++;
					}
					$cur = self::renewed($end, $c['renewMonths'], ++$k);
				}
				$p['state'] = 'renews';
				$p['end'] = $cur;
				$p['deadline'] = self::lastDay($cur, $n);
				$p['stakeMonths'] = $c['renewMonths'];
				for ($i = 1; $i <= 3; $i++) {
					$p['next'][] = self::lastDay(self::renewed($end, $c['renewMonths'], $k + $i), $n);
				}
			}
		} elseif ($c['period'] !== null) {
			for ($k = 0; $k < 200; $k++) {
				$last = self::periodLast($today, $c['period'], $k);
				if (self::lastDay($last, $n) >= $today) {
					break;
				}
			}
			$p['state'] = 'flex';
			$p['end'] = $last;
			$p['deadline'] = self::lastDay($last, $n);
			$p['stakeMonths'] = ['month' => 1, 'quarter' => 3, 'year' => 12][$c['period']];
		} elseif ($c['anytime']) {
			$p['state'] = 'anytime';
			$t = self::date($today);
			$p['end'] = self::day($n[1] === 'm' ? self::addMonths($t, $n[0]) : $t->modify('+' . $n[0] . ' days'));
		}
		if ($p['deadline'] !== null && $p['deadline'] >= $today) {
			$p['days'] = (int)self::date($today)->diff(self::date($p['deadline']))->days;
		}
		if ($c['fee'] !== null && $p['stakeMonths'] > 0) {
			$p['stake'] = round($c['fee'] * $p['stakeMonths'], 2);
		}
		return $p;
	}

	/** 'sat' | 'sun' | null: the deadline falls on a weekend, so it has to arrive before. */
	public static function weekend(?string $iso): ?string {
		if ($iso === null) {
			return null;
		}
		return ['6' => 'sat', '7' => 'sun'][self::date($iso)->format('N')] ?? null;
	}

	// ---------- the letter ----------

	private static function dmy(string $iso, string $lang): string {
		$d = self::date($iso);
		return $lang === 'en' ? $d->format('j F Y') : $d->format('d.m.Y');
	}

	/** @param array<string,mixed> $x a contract with its plan, as the service returns it */
	public static function letter(array $x, string $today, string $uiLang): string {
		$lang = isset(self::L[$x['lang']]) ? $x['lang'] : 'en';
		$ui = isset(self::L[$uiLang]) ? $uiLang : 'en';
		$w = self::L[$lang];
		$m = self::L[$ui];
		$plain = static fn (string $s) => trim((string)preg_replace('/[\x00-\x1f<>\[\]`*_#|]+/u', ' ', $s));
		$name = $plain((string)preg_replace('/\.[A-Za-z0-9]{2,5}$/', '', $x['name']));
		$end = in_array($x['state'], ['renews', 'fixed', 'flex'], true) ? $x['end'] : null;
		$out = '# ' . $m['title'] . ': ' . $name . "\n\n" . $m['made'] . ' ' . self::dmy($today, $ui) . ". " . $m['check'] . "\n\n";
		if ($x['deadline'] !== null) {
			$out .= '**' . strtr($m['due'], ['{d}' => self::dmy($x['deadline'], $ui)]) . "**\n\n";
		}
		$out .= "---\n\n" . $w['from'] . "\n\n" . $w['to'] . "\n\n" . strtr($w['place'], ['{d}' => self::dmy($today, $lang)]) . "\n\n**" . strtr($w['subject'], ['{name}' => $name]) . '** ' . $w['ref'] . "\n\n"
			. $w['hello'] . "\n\n" . ($end === null ? strtr($w['body_any'], ['{name}' => $name]) : strtr($w['body'], ['{name}' => $name, '{end}' => self::dmy($end, $lang)])) . "\n\n" . $w['confirm'] . "\n\n" . $w['bye'] . "\n\n" . $w['sign'] . "\n\n---\n\n## " . $m['basis'] . "\n\n";
		foreach (array_unique($x['evidence']) as $s) {
			$out .= '> ' . $plain($s) . "\n\n";
		}
		return $out . '— ' . $plain($x['name']) . "\n";
	}
}
