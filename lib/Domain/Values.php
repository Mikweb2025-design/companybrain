<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Domain;

/**
 * Reads "label + quantity" statements out of ONE sentence (price, notice period, delivery date ...) for the Storyline. Conservative on purpose:
 * a label only accepts the kind of unit that makes sense for it, ranges, differences ("by 5 €"), negations, former values and sentences with several
 * candidate numbers are left out rather than guessed.
 */
final class Values {
	/** [regex of the noun, concept, allowed kinds]; "date!" needs a preposition such as "am / entro il / by" right before the date */
	private const NOUNS = [
		['kündigungsfrist(?:en)?|(?:termine di )?preavviso|notice period', 'notice', 'time'],
		['zahlungsziel(?:e|s)?|zahlungsfrist|termin[ie] di pagamento|payment terms?', 'payterm', 'time'],
		['lieferzeit(?:en)?|temp[io] di consegna|lead time|delivery time', 'leadtime', 'time'],
		['(?:vertrags)?laufzeit|durata(?: del contratto)?|contract term|duration', 'term', 'time'],
		['gewährleistung(?:sfrist)?|garantie(?:zeit)?|garanzia|warranty(?: period)?', 'warranty', 'time'],
		['reaktionszeit|tempo di (?:risposta|intervento)|response time', 'response', 'time'],
		['stundens[aä]tze?|tariffa oraria|hourly rate', 'hourly', 'cur'],
		['tagess[aä]tze?|tariffa giornaliera|daily rate|day rate', 'daily', 'cur'],
		['miete|mietpreis|affitto|canone(?: di locazione| di affitto)?|rent', 'rent', 'cur'],
		['gehalt|stipendio|salary', 'salary', 'cur'],
		['rabatt|sconto|discount', 'discount', 'pct cur'],
		['skonto', 'skonto', 'pct'],
		['mwst|mehrwertsteuer|iva|vat', 'vat', 'pct'],
		['provision|provvigione|commission', 'commission', 'pct cur'],
		['anzahlung|acconto|down payment', 'deposit', 'pct cur'],
		['auftragswert|valore (?:dell.)?ordine|order value', 'ordervalue', 'cur'],
		['budget', 'budget', 'cur'],
		['preise?s?|prezz[oi]|prices?', 'price', 'cur'],
		['kosten|cost[oi]|costs?', 'cost', 'cur'],
		['gebühr(?:en)?|tariff[ae]|fees?', 'fee', 'cur'],
		['betrag|importo|amount', 'amount', 'cur'],
		['liefertermin|lieferdatum|data (?:di|della) consegna|termine di consegna|delivery date', 'delivery', 'date'],
		['lieferung|consegna|delivery', 'delivery', 'date!'],
		['fertigstellung(?:stermin)?|completion(?: date)?|fine lavori|completamento', 'completion', 'date!'],
		['go-?live(?: date)?|launch(?: date)?|lancio', 'golive', 'date!'],
		['abgabetermin|abgabefrist|termine di presentazione|submission (?:date|deadline)', 'submission', 'date'],
		['vertragsende|scadenza (?:del )?contratto|contract end(?: date)?|end of contract', 'contractend', 'date'],
		['inbetriebnahme|messa in servizio|commissioning', 'commissioning', 'date!'],
		['\p{L}{3,}(?:preise?s?|kosten|gebühr(?:en)?|betrag|budget)', '', 'cur'],
		['\p{L}{3,}rabatt', '', 'pct cur'],
	];
	private const UNITS = '€|\$|£|%|eur\b|euro\b|usd\b|chf\b|gbp\b|prozent\b|percento\b|percent\b|monat\p{L}*|mes[ei]\b|months?\b|woche\p{L}*|settiman[ae]\b|weeks?\b|tage?n?\b|giorn[io]\b|days?\b|jahre?n?\b|ann[io]\b|years?\b|stunden?\b|or[ae]\b|hours?\b';
	private const NUM = '\d[\d.,\x{00A0}\']*\d|\d';
	/** words that say nothing about WHICH quantity is meant */
	private const FILLER = 'neu neuer neue neuen neues aktuell aktuelle aktueller aktuellen vereinbart vereinbarte vereinbarter vereinbarten gültig gültige gültiger beträgt betragen beläuft belaufen liegt liegen steigt sinkt erhöht erhöhen gesenkt angepasst angehoben reduziert festgelegt geändert verschoben beschlossen jetzt nun künftig derzeit sofort weiterhin bleibt lautet setzen gesetzt mindestens voraussichtlich geplant verbindlich verbindlicher netto brutto zunächst bestätigt höhe
		nuovo nuova nuovi nuove attuale attuali concordato concordata pattuito pattuita valido ammonta ammontano resta rimane passa sale scende aumenta aumentato aumentata ridotto ridotta fissato fissata modificato modificata confermato confermata spostato spostata rinviato rinviata previsto prevista deciso stabilito adesso ora oggi netto lordo minimo circa pari viene unità
		new current agreed fixed set rises rose raised drops dropped reduced increased changed moved postponed stays remains amounts now today confirmed valid planned scheduled expected net gross minimum will going goes comes
		vom zum bis am spätestens erfolgt erfolgen findet statt entro per avverrà avviene until due takes place
		ab seit dal gilt vale applies approx zirka about around etwa rund';
	private const PER = ['stunde' => 'h', 'std' => 'h', 'ora' => 'h', 'hour' => 'h', 'h' => 'h', 'monat' => 'month', 'mese' => 'month', 'month' => 'month', 'tag' => 'day', 'giorno' => 'day', 'day' => 'day', 'jahr' => 'year', 'anno' => 'year', 'year' => 'year',
		'stück' => 'pc', 'stk' => 'pc', 'pezzo' => 'pc', 'pz' => 'pc', 'piece' => 'pc', 'unit' => 'pc', 't' => 't', 'tonne' => 't', 'tonnellata' => 't', 'ton' => 't', 'kg' => 'kg', 'm²' => 'm2', 'm2' => 'm2', 'qm' => 'm2', 'mq' => 'm2', 'm³' => 'm3', 'm3' => 'm3', 'l' => 'l', 'liter' => 'l', 'litro' => 'l', 'litre' => 'l'];
	private const CHANGE = '/(steig|erhöh|gesenk|senk|angehob|angepasst|reduzi|verschob|verleg|geänder|passa|aument|\bsal[ei]|scend|ridott|riduc|modific|spostat|rinviat|posticip|anticipat|portat|increas|decreas|rais|\brose\b|\brises?\b|drop|reduc|chang|moved|postpon|extend)/iu';
	private const FORMER = '/(?:\b(?:bisherige[rnms]?|bisher|alte[rnms]?|früher\w*|ehemalige[rnms]?|ursprünglich\w*|betrug|lag|vecchi[oa]|precedente|originari[oa]|costava|ammontava|era|old|previous|former|formerly|original|originally|used to)\b)/iu';
	private const TENTATIVE = '/(?:\b(?:ca|circa|etwa|ungefähr|vielleicht|eventuell|vorschlag|vorgeschlagen|entwurf|könnte|möchte|wünscht|fordert|verhandl\p{L}*|proposta|propone|bozza|forse|potrebbe|chiede|vorrebbe|trattativa|approx|approximately|maybe|perhaps|draft|proposal|proposes|proposed|could|might|asks|requests|negotiat\p{L}*)\b)/iu';
	private const NEGATION = '/\b(?:nicht|kein\p{L}*|ohne|non|senza|nessun\p{L}*|not|no|without)\b/iu';
	/** "below 40 €" is a limit, not the value */
	private const BOUND = '/\b(?:unter|über|höchstens|maximal|bis zu|sotto|sopra|oltre|massimo|fino a|below|under|above|over|at most|up to|maximum)\b/iu';
	private const VALID_CUE = '/(?:\bab|\bab dem|\bseit|\bseit dem|\bwirkung zum|\bdal|\bdall[\'’]|\bdecorrenza|\bfrom|\bas of|\bsince|\beffective|\bstarting|\bstarting on)\s*:?\s*$/iu';

	private static ?string $any = null;
	/** @var array<string,true>|null */
	private static ?array $filler = null;
	/** @var array<string,array{0:string,1:string}|null> */
	private static array $nounMemo = [];

	/**
	 * @param string[] $topic stems of the topic: they say what the story is about, not which quantity
	 * @param int $ambiguous counts statements left out because several numbers compete
	 * @return array<int,array{concept:string,label:string,kind:string,unit:string,value:float,shown:float,quals:string[],per:string,valid:?string,flags:string[],text:string}>
	 *         value is comparable inside one kind (days for time, day number for dates); unit + shown are what the document says
	 */
	public static function read(string $s, array $topic = [], int &$ambiguous = 0): array {
		$len = mb_strlen($s);
		if ($len < 6 || $len > 500 || str_contains($s, '?') || preg_match('/\d/', $s) !== 1 || preg_match_all('/(?<![\p{L}\d-])(?:' . self::anyNoun() . ')(?![\p{L}\d])/iu', $s, $m, PREG_OFFSET_CAPTURE) < 1) {
			return [];
		}
		$out = [];
		$occ = $m[0];
		$prevEnd = 0;
		foreach ($occ as $i => [$word, $pos]) {
			[$concept, $kinds] = self::noun($word) ?? ['', ''];
			$end = $pos + strlen($word);
			$tail = mb_strcut(substr($s, $end, ($occ[$i + 1][1] ?? strlen($s)) - $end), 0, 150);
			$head = substr($s, $prevEnd, $pos - $prevEnd);
			$prevEnd = $end;
			if ($concept === '') {
				continue;
			}
			$hit = str_starts_with($kinds, 'date') ? self::date($tail, $kinds === 'date!', $ambiguous) : self::number($tail, $head, $kinds, $ambiguous);
			if ($hit === null) {
				continue;
			}
			$prev = preg_match('/([\p{L}\p{N}\-]+)\s+$/u', $head, $w) === 1 ? $w[1] : '';
			if (preg_match(self::NEGATION, $prev . ' ' . $hit['between']) === 1 || preg_match(self::BOUND, $hit['between']) === 1 || preg_match(self::FORMER, $prev . ' ' . $hit['between']) === 1) {
				continue;
			}
			$quals = self::quals(($hit['ahead'] ? '' : $prev) . ' ' . $hit['between'], $topic);
			if ($quals === null) {
				continue; // the number is too far from the label
			}
			if ($concept === 'budget' && preg_match('/(?<!\d)((?:19|20)\d{2})(?!\d)/', $hit['between'], $y) === 1) {
				$quals[] = $y[1]; // the budget of another year is another budget
			}
			$flags = [];
			if (preg_match(self::TENTATIVE, $s) === 1) {
				$flags[] = 'tentative';
			}
			$out[] = ['concept' => $concept, 'label' => self::label($word, $hit['ahead'] ? '' : $prev, $hit['between'], $quals), 'kind' => $hit['kind'], 'unit' => $hit['unit'], 'value' => $hit['value'], 'shown' => $hit['shown'],
				'quals' => $quals, 'per' => $hit['per'], 'valid' => $hit['kind'] === 'date' ? null : self::validFrom($s), 'flags' => $flags, 'text' => $s];
		}
		return $out;
	}

	/**
	 * Every "number + unit" in a sentence with its place (byte offsets), whatever word stands before it.
	 * @return array<int,array<string,mixed>>
	 */
	public static function figures(string $s): array {
		return self::candidates($s, 'cur pct time');
	}

	/** Date of validity named in the sentence ("ab 1.4.2026", "dal 01/04/2026", "from April 2026"). */
	public static function validFrom(string $s): ?string {
		$found = [];
		foreach (Dates::all($s) as [$iso, $off]) {
			if (preg_match(self::VALID_CUE, substr($s, 0, $off)) === 1) {
				$found[$iso] = true;
			}
		}
		if ($found === [] && preg_match_all('/\b(?:ab|seit|dal|da|from|since|effective|starting)\s+(?=\p{L}{3,9}\.?\s+\d{4})/iu', $s, $m, PREG_OFFSET_CAPTURE)) {
			foreach ($m[0] as [$cue, $off]) {
				$iso = Dates::monthYear(substr($s, $off + strlen($cue)));
				if ($iso !== null) {
					$found[$iso] = true;
				}
			}
		}
		return count($found) === 1 ? (string)array_key_first($found) : null;
	}

	private static function anyNoun(): string {
		return self::$any ??= implode('|', array_map(static fn ($n) => $n[0], self::NOUNS));
	}

	/** @return array{0:string,1:string}|null [concept, kinds] */
	private static function noun(string $word): ?array {
		$k = mb_strtolower($word);
		if (!array_key_exists($k, self::$nounMemo)) {
			self::$nounMemo[$k] = null;
			foreach (self::NOUNS as [$re, $concept, $kinds]) {
				if (preg_match('/^(?:' . $re . ')$/iu', $word) === 1) {
					self::$nounMemo[$k] = [$concept !== '' ? $concept : 'w:' . Tokenizer::norm($word), $kinds];
					break;
				}
			}
		}
		return self::$nounMemo[$k];
	}

	private static function dayNumber(string $iso): float {
		return (float)intdiv((int)strtotime($iso . ' 00:00:00 UTC'), 86400);
	}

	/** @return array<string,mixed>|null */
	private static function date(string $tail, bool $strict, int &$ambiguous): ?array {
		$d = Dates::all($tail);
		if ($d === [] || $d[0][1] > 90) {
			return null;
		}
		$pick = null;
		$between = substr($tail, 0, $d[0][1]);
		if (count($d) === 1) {
			$pick = $d[0][0];
			if ($strict && preg_match('/(?::|\b(?:am|bis|zum|spätestens|il|entro|per il|al|on|by|until|for|auf)(?:\s+(?:den|zum|il|the))?)\s*$/iu', $between) !== 1) {
				return null;
			}
			if (preg_match('/\b(?:vom|of|dated)\s*$/iu', $between) === 1) {
				return null;
			}
		} elseif (count($d) === 2) {
			$mid = substr($tail, $d[0][1], $d[1][1] - $d[0][1]);
			if (preg_match('/\b(?:von|vom|dal|from)(?:\s+(?:dem|the))?\s*$/iu', $between) === 1 && preg_match('/\b(?:auf(?: den)?|zum|al|to)\s*$/iu', $mid) === 1) {
				$pick = $d[1][0]; // "from A to B": B is what holds now
			}
		}
		if ($pick === null) {
			$ambiguous++;
			return null;
		}
		$n = self::dayNumber($pick);
		return ['kind' => 'date', 'unit' => 'date', 'value' => $n, 'shown' => $n, 'per' => '', 'between' => $between, 'ahead' => false];
	}

	/** @return array<string,mixed>|null */
	private static function number(string $tail, string $head, string $kinds, int &$ambiguous): ?array {
		$c = self::candidates($tail, $kinds);
		if ($c === []) {
			// "30 Tage Zahlungsziel", "a 3-month notice period", "5 % Rabatt"
			$h = array_values(array_filter(self::candidates($head, $kinds), static fn ($x) => preg_match('/^\s*(?:di\s+|of\s+)?$/iu', substr($head, $x['end'])) === 1));
			if (count($h) !== 1 || self::isRange(substr($head, 0, $h[0]['pos']))) {
				return null;
			}
			return $h[0] + ['between' => '', 'ahead' => true];
		}
		$pre = substr($tail, 0, $c[0]['pos']);
		if (count($c) === 2) {
			$mid = substr($tail, $c[0]['end'], $c[1]['pos'] - $c[0]['end']);
			if (preg_match('/\b(?:von|da|from)\s*$/iu', $pre) === 1 && preg_match('/\b(?:auf|a|to)\s*$/iu', $mid) === 1 && (preg_match('/\bauf\s*$/iu', $mid) === 1 || preg_match(self::CHANGE, $tail . ' ' . $head) === 1)) {
				return $c[1] + ['between' => $pre, 'ahead' => false];
			}
		}
		if (count($c) > 1) {
			$ambiguous++;
			return null;
		}
		if (self::isRange($pre)) {
			// "von 40 auf 45 €": only the target carries the unit
			if (preg_match('/^(.*?)\b(?:von|da|from)\s+[\d.,]+\s+(auf|a|to)\s*$/isu', $pre, $m) === 1 && (mb_strtolower($m[2]) === 'auf' || preg_match(self::CHANGE, $tail . ' ' . $head) === 1)) {
				return $c[0] + ['between' => $m[1], 'ahead' => false];
			}
			$ambiguous++;
			return null;
		}
		if (preg_match('/\b(?:um|by)\s*$/iu', $pre) === 1 || (preg_match('/\bdi\s*$/iu', $pre) === 1 && preg_match('/(aument|ridu[cz]|ridott|diminu)/iu', $pre . $head) === 1)) {
			return null; // a difference, not the value
		}
		return $c[0] + ['between' => $pre, 'ahead' => false];
	}

	/** a bare number followed by "to / - / and" right before the value: a range */
	private static function isRange(string $before): bool {
		return preg_match('/\d\s*(?:-|–|—|\/|\bbis|\bauf|\bto|\ba|\band|\bund|\be|\boder|\bo|\bor)\s*$/iu', $before) === 1;
	}

	/** @return array<int,array<string,mixed>> */
	private static function candidates(string $t, string $kinds): array {
		$out = [];
		if (preg_match_all('/(?:(€|\$|£|\b(?:eur|euro|usd|chf|gbp)\b)\s?(' . self::NUM . '))(?![\d])|(?<![\p{L}\d.,])(' . self::NUM . ')(?:,[-–]{1,2})?\s*-?\s*(' . self::UNITS . ')/iu', $t, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) < 1) {
			return [];
		}
		foreach ($m as $x) {
			$front = ($x[1][0] ?? '') !== '';
			$uv = $front ? Amounts::withUnit($x[2][0], $x[1][0]) : Amounts::withUnit($x[3][0], $x[4][0]);
			if ($uv === null) {
				continue;
			}
			[$unit, $v] = $uv;
			$kind = match (true) {
				$unit === '%' => 'pct', in_array($unit, ['month', 'day', 'hour'], true) => 'time', default => 'cur',
			};
			if (!in_array($kind, explode(' ', $kinds), true)) {
				continue;
			}
			$end = $x[0][1] + strlen($x[0][0]);
			$per = '';
			if ($kind === 'cur' && preg_match('/^\s*(?:\/|\b(?:pro|je|per|al|alla|all[\'’]|a|an)\b)\s*(\p{L}{1,12}[23²³]?)(?![\p{L}])/iu', substr($t, $end, 40), $p) === 1) {
				$per = self::PER[mb_strtolower($p[1])] ?? '';
			}
			$out[] = ['kind' => $kind, 'unit' => $unit, 'shown' => $v, 'value' => $unit === 'month' ? $v * 30 : ($unit === 'hour' ? $v / 24 : $v), 'per' => $per, 'pos' => $x[0][1], 'end' => $end];
		}
		return $out;
	}

	/** @param string[] $topic @return string[]|null sorted stems that tell WHICH price / date this is; null when the words between are too many */
	private static function quals(string $text, array $topic): ?array {
		if (self::$filler === null) {
			self::$filler = [];
			foreach (preg_split('/\s+/', self::FILLER, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $w) {
				self::$filler[Tokenizer::fold($w)] = true;
			}
		}
		foreach (array_reverse(Dates::all($text)) as [$iso, $off]) {
			$text = substr($text, 0, $off) . ' ' . (string)preg_replace('/^[\d.\/\-]+(?:\s+\p{L}+\.?,?\s+\d{4})?/u', '', substr($text, $off));
		}
		preg_match_all('/[\p{L}\p{N}]+/u', $text, $m);
		if (count($m[0]) > 9) {
			return null;
		}
		$q = [];
		foreach ($m[0] as $w) {
			$n = Tokenizer::norm($w);
			if ($n === '' || isset(self::$filler[Tokenizer::fold($w)]) || in_array($n, $topic, true) || preg_match('/^\d+$/', $w) === 1) {
				continue;
			}
			$q[$n] = true;
		}
		if (count($q) > 3) {
			return null;
		}
		$q = array_map('strval', array_keys($q));
		sort($q);
		return $q;
	}

	private static function label(string $noun, string $prev, string $between, array $quals): string {
		$keep = static function (string $t) use ($quals): string {
			preg_match_all('/[\p{L}\p{N}\-]+/u', $t, $m);
			return implode(' ', array_filter($m[0], static function ($w) use ($quals) {
				foreach (preg_split('/-/', $w) ?: [] as $part) {
					if (in_array(Tokenizer::norm($part), $quals, true)) {
						return true;
					}
				}
				return false;
			}));
		};
		$l = trim($keep($prev) . ' ' . $noun . ' ' . $keep($between));
		return mb_strtoupper(mb_substr($l, 0, 1)) . mb_substr($l, 1, 79);
	}
}
