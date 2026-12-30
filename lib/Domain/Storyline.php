<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Domain;

/**
 * How the knowledge about one topic evolved: document dates, value threads, people, quiet stretches and the state "as of" a day.
 * Pure functions over texts the user may open (checked in the service). Days are ISO strings, so comparing them is comparing dates.
 */
final class Storyline {
	public const QUIET_MIN = 90;      // days without a document before a stretch counts as quiet
	private const STRETCH_GAP = 150;  // a person who is silent longer than this starts a new stretch
	private const HEAD = 700;

	public static function days(string $from, string $to): int {
		return intdiv((int)strtotime($to . ' 00:00:00 UTC') - (int)strtotime($from . ' 00:00:00 UTC'), 86400);
	}

	/**
	 * The words of the topic, each with its own stem (compound parts are not extra conditions).
	 * @return string[]
	 */
	public static function topic(string $q): array {
		$out = [];
		if (preg_match_all('/[\p{L}\p{N}]+/u', $q, $m) > 0) {
			foreach ($m[0] as $w) {
				$n = Tokenizer::norm($w);
				if ($n !== '') {
					$out[$n] = true;
				}
			}
		}
		return array_slice(array_map('strval', array_keys($out)), 0, 8);
	}

	/** document words, not topics */
	public const GENERIC = '/^(?:readme|nextcloud|templates?|vorlagen?|modell[oi]|untitled|unbenannt|werdegang|storyline|handover|übergabe|consegne|contact|contacts|kontakt|kontakte|ansprech\p{L}*|contatt[oi]|referente|respons\p{L}*|protokolle?|meeting|minutes|besprechung|riunione|verbale|angebote?|offers?|offert[ae]|vertrag|verträge|contracts?|contratt[oi]|rechnung(?:en)?|invoices?|fattur[ae]|dat(?:e|um|a|en)|decisions?|entscheidung(?:en)?|decision[ei]|preis\p{L}*|prezz[oi]|prices?|notes?|notiz(?:en)?|not[ae]|status|stand|entwurf|draft|bozza|kopie|copy|copia|version\p{L}*|liste?n?|review|call|project|projekte?|progett[oi]|report|bericht|jan\p{L}*|feb\p{L}*|mär\p{L}*|mar[czt]\p{L}*|apr\p{L}*|mai|may|maggio|jun[ie]|jul[iy]|giugno|luglio|aug\p{L}*|ago\p{L}*|sep\p{L}*|sett\p{L}*|o[kct]to\p{L}*|nov\p{L}*|de[zc]\p{L}*|dic\p{L}*|genn\p{L}*)$/iu';

	/**
	 * Names that come up in several documents over a longer time: good first topics. Two-word names from file names win over their single words;
	 * a single word counts only when people also use it to name files.
	 * @param array<int,array{name:string,mtime:int,labels:string[]}> $rows
	 * @return string[]
	 */
	public static function suggest(array $rows, int $max = 6): array {
		$c = [];
		$add = static function (string $label, int $ts, int $i) use (&$c): void {
			$c[$label] ??= ['label' => $label, 'rows' => [], 'names' => 0, 'min' => $ts, 'max' => $ts];
			$c[$label]['rows'][$i] = true;
			$c[$label]['min'] = min($c[$label]['min'], $ts);
			$c[$label]['max'] = max($c[$label]['max'], $ts);
		};
		$good = static fn (string $w): bool => mb_strlen($w) >= 3 && preg_match('/^\p{Lu}[\p{L}\-]+$/u', $w) === 1 && preg_match(self::GENERIC, $w) !== 1 && !Tokenizer::isStop(Tokenizer::fold($w));
		foreach ($rows as $i => $r) {
			$words = preg_split('/[\s._\-]+/u', pathinfo($r['name'], PATHINFO_FILENAME)) ?: [];
			for ($j = 1; $j < count($words); $j++) {
				if ($good($words[$j - 1]) && $good($words[$j])) {
					$add($words[$j - 1] . ' ' . $words[$j], $r['mtime'], $i);
				}
			}
			foreach ($r['labels'] as $l) {
				if ($good($l)) {
					$add($l, $r['mtime'], $i);
					$c[$l]['names'] += in_array($l, $words, true) ? 1 : 0;
				}
			}
		}
		$c = array_values(array_filter($c, static fn ($x) => count($x['rows']) >= 3 && ($x['names'] >= 2 || str_contains($x['label'], ' '))));
		$score = static fn (array $x): float => count($x['rows']) * log(2 + ($x['max'] - $x['min']) / 86400) * (str_contains($x['label'], ' ') ? 1.5 : 1.0);
		usort($c, static fn ($a, $b) => [$score($b), $a['label']] <=> [$score($a), $b['label']]);
		$out = [];
		$used = [];
		foreach ($c as $x) {
			$w = explode(' ', $x['label']);
			if (array_intersect($w, $used) !== []) {
				continue;
			}
			$used = array_merge($used, $w);
			$out[] = $x['label'];
			if (count($out) >= $max) {
				break;
			}
		}
		return $out;
	}

	/** A report written by this app repeats its sources: it must never become a source itself. $handover = handover books as well. */
	public static function isExport(string $text, bool $handover = true): bool {
		$head = ltrim(mb_strcut($text, 0, 500), "\u{FEFF} \t\r\n#");
		foreach (array_merge(array_values(StorylineText::L), array_values(Ripple::L), array_values(CrashCourse::L), array_values(LastExit::L)) as $w) {
			if (str_starts_with($head, $w['title'] . ':') && str_contains($head, $w['made'] . ' ')) {
				return true;
			}
		}
		return $handover && preg_match('/^(?:Consegne|Übergabe|Handover) — \d{4}-\d{2}-\d{2}\b/u', $head) === 1;
	}

	/** One or two words: all of them. Longer topics may miss one word. */
	public static function need(array $topic): int {
		return count($topic) <= 2 ? count($topic) : count($topic) - 1;
	}

	/** @param string[] $topic */
	public static function mentions(array $topic, string $text): bool {
		if ($topic === []) {
			return false;
		}
		$need = self::need($topic);
		$folded = Tokenizer::fold($text); // a stem is always part of the folded word: cheap way to skip most sentences
		if (count(array_filter($topic, static fn ($t) => str_contains($folded, $t))) < $need) {
			return false;
		}
		return count(array_intersect($topic, Tokenizer::tokens($text))) >= $need;
	}

	/**
	 * Which day a document speaks for: a date in the file name, else a date written at the top of the document, else the date of the file.
	 * Dates in the future are not accepted (they are deadlines, not the day of writing).
	 * @return array{0:string,1:string} [iso day, 'name'|'text'|'file']
	 */
	public static function docDate(string $name, string $body, string $fileDay, string $today): array {
		$n = str_replace('_', ' ', (string)preg_replace('/(?<!\d)((?:19|20)\d{2})[_.\-]?(0[1-9]|1[0-2])[_.\-]?(0[1-9]|[12]\d|3[01])(?!\d)/', ' $1-$2-$3 ', $name));
		foreach (Dates::all($n) as [$iso]) {
			if ($iso <= $today) {
				return [$iso, 'name'];
			}
		}
		$head = mb_strcut($body, 0, self::HEAD);
		$lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $head) ?: []), static fn ($l) => $l !== ''));
		foreach ($lines as $i => $line) {
			foreach (Dates::all($line) as [$iso, $off]) {
				if ($iso > $today) {
					continue;
				}
				$before = substr($line, 0, $off);
				if (preg_match('/(?:^|[^\p{L}])(?:datum|stand|erstellt am|data|aggiornato (?:al|il)|date|dated|updated|as of)\s*[:*]*\s*$/iu', $before) === 1) {
					return [$iso, 'text'];
				}
				// title and place line: "Protokoll 12.03.2026", "Berlin, den 12. März 2026", but not "Liefertermin: 12.03.2026"
				if ($i < 2 && mb_strlen($line) <= 90 && preg_match('/(termin|frist|liefer|consegna|scad|entro|deliver|due|deadline|until|ab\s*$|dal\s*$|bis\s*$|from\s*$|geb\.|nato|born)/iu', $before) !== 1) {
					return [$iso, 'text'];
				}
			}
		}
		return [$fileDay, 'file'];
	}

	/**
	 * The parts of a document that belong to the topic. A document whose title names the topic counts as a whole; in any other document only the
	 * sentences that name it and the sections under a heading that names it.
	 * @param string[] $topic
	 * @return array{about:bool,sentences:string[]}
	 */
	public static function passages(array $topic, string $name, string $body): array {
		$stem = (string)preg_replace('/[._\-]+/', ' ', pathinfo($name, PATHINFO_FILENAME));
		$firstLine = trim((string)strtok(ltrim($body), "\r\n"));
		$about = self::mentions($topic, $stem) || (mb_strlen($firstLine) <= 160 && self::mentions($topic, $firstLine));
		$all = Extractor::sentences($body);
		if ($about) {
			return ['about' => true, 'sentences' => $all];
		}
		$out = [];
		$in = false;
		foreach ($all as $s) {
			$hit = self::mentions($topic, $s);
			if (str_starts_with($s, '#')) {
				$in = $hit;
			}
			if ($hit || $in) {
				$out[] = $s;
			}
		}
		return ['about' => false, 'sentences' => $out];
	}

	/**
	 * A short look into a document: from the first sentence that names the topic (else from the start), without headings and date lines.
	 * @param string[] $sentences @param string[] $topic
	 */
	public static function excerpt(array $sentences, array $topic, int $max = 220): string {
		$list = array_values(array_filter(array_slice($sentences, 0, 400), static fn ($s) => !str_starts_with($s, '#') && mb_strlen($s) >= 12));
		$from = 0;
		foreach ($list as $i => $s) {
			if (self::mentions($topic, $s)) {
				$from = $i;
				break;
			}
		}
		$out = '';
		foreach (array_slice($list, $from, 4) as $s) {
			if ($out !== '' && mb_strlen($out . ' ' . $s) > $max) {
				break;
			}
			$out = ltrim($out . ' ' . $s);
		}
		return mb_strlen($out) > $max ? rtrim(mb_substr($out, 0, $max - 1)) . '…' : $out;
	}

	/**
	 * Values stated by one document. When the document gives several values for the same quantity, none is used.
	 * @param string[] $sentences @param string[] $topic
	 * @return array<int,array<string,mixed>>
	 */
	public static function docValues(array $sentences, array $topic, int &$ambiguous = 0): array {
		$by = [];
		foreach ($sentences as $s) {
			if (preg_match('/\d/', $s) !== 1) {
				continue;
			}
			foreach (Values::read($s, $topic, $ambiguous) as $v) {
				$by[self::key($v) . '|' . $v['per']][] = $v;
			}
		}
		$out = [];
		foreach ($by as $list) {
			$firm = array_values(array_filter($list, static fn ($v) => $v['flags'] === []));
			$list = $firm !== [] ? $firm : $list;
			$byDay = [];
			foreach ($list as $v) {
				$byDay[$v['valid'] ?? ''][(string)round($v['value'], 3)] ??= $v;
			}
			$n = 0;
			foreach ($byDay as $vals) {
				$n = max($n, count($vals));
			}
			if ($n > 1) {
				$ambiguous++;
				continue;
			}
			foreach ($byDay as $vals) {
				$out[] = reset($vals);
			}
		}
		return $out;
	}

	public static function key(array $v): string {
		return $v['concept'] . '|' . ($v['kind'] === 'cur' ? $v['unit'] : $v['kind']) . '|' . implode(' ', $v['quals']);
	}

	public static function same(array $a, array $b): bool {
		if ($a['kind'] === 'time') {
			return abs($a['value'] - $b['value']) <= 0.03 * max($a['value'], $b['value']); // 1 year = 12 months = 365 days
		}
		return abs($a['value'] - $b['value']) < 0.005;
	}

	/**
	 * Groups value statements of all documents into threads: same quantity, same kind of unit, same qualifier words.
	 * @param array<int,array<string,mixed>> $points each a Values::read() row plus doc (id), day (day the document speaks for), src
	 * @return array{threads:array<int,array<string,mixed>>,singles:array<int,array<string,mixed>>} threads have statements from at least two documents
	 */
	public static function threads(array $points): array {
		$groups = [];
		foreach ($points as $p) {
			$groups[self::key($p)][$p['per']][] = $p;
		}
		$out = ['threads' => [], 'singles' => []];
		foreach ($groups as $key => $byPer) {
			// "45 €" next to "45 €/t": the same quantity only when there is exactly one unit it can refer to
			if (isset($byPer['']) && count($byPer) === 2) {
				$per = (string)array_values(array_diff(array_map('strval', array_keys($byPer)), ['']))[0];
				foreach ($byPer[''] as $p) {
					$p['flags'][] = 'per';
					$byPer[$per][] = $p;
				}
				unset($byPer['']);
			}
			foreach ($byPer as $per => $list) {
				$t = self::thread($key . '|' . $per, (string)$per, $list);
				$out[count(array_unique(array_column($t['points'], 'doc'))) > 1 ? 'threads' : 'singles'][] = $t;
			}
		}
		usort($out['threads'], static fn ($a, $b) => [$b['changes'], count($b['points']), $a['label']] <=> [$a['changes'], count($a['points']), $b['label']]);
		usort($out['singles'], static fn ($a, $b) => [$b['points'][0]['day'], $a['label']] <=> [$a['points'][0]['day'], $b['label']]);
		return $out;
	}

	/** @param array<int,array<string,mixed>> $list @return array<string,mixed> */
	private static function thread(string $key, string $per, array $list): array {
		usort($list, static fn ($a, $b) => [$a['valid'] ?? $a['day'], $a['day'], $a['doc']] <=> [$b['valid'] ?? $b['day'], $b['day'], $b['doc']]);
		$points = [];
		$changes = 0;
		$prev = null; // last firm statement: proposals never become the value
		$rel = 0.0;
		foreach ($list as $i => $p) {
			$at = $p['valid'] ?? $p['day'];
			$flags = $p['flags'];
			$firm = !in_array('tentative', $flags, true);
			foreach ($firm ? $list : [] as $j => $o) {
				if ($i !== $j && ($o['valid'] ?? $o['day']) === $at && !in_array('tentative', $o['flags'], true) && !self::same($o, $p)) {
					$flags[] = 'conflict';
					break;
				}
			}
			$delta = $prev === null || self::same($prev, $p) ? 0.0 : $p['value'] - $prev['value'];
			// a date that was already over is not "moved": the next one is a new appointment
			$fresh = $p['kind'] === 'date' && $prev !== null && $delta !== 0.0 && $at > gmdate('Y-m-d', (int)$prev['value'] * 86400);
			if ($fresh) {
				$delta = 0.0;
			}
			$points[] = ['doc' => $p['doc'], 'day' => $p['day'], 'at' => $at, 'valid' => $p['valid'], 'src' => $p['src'], 'value' => $p['value'], 'unit' => $p['unit'], 'shown' => $p['shown'], 'kind' => $p['kind'], 'delta' => $delta,
				'pct' => $delta !== 0.0 && $p['kind'] !== 'date' && $p['kind'] !== 'pct' && $prev['value'] > 0 ? round(100 * $delta / $prev['value'], 1) : null,
				'y' => $p['kind'] === 'date' ? ($fresh ? 0.0 : $rel + $delta) : $p['value'], 'fresh' => $fresh, 'flags' => array_values(array_unique($flags)), 'text' => $p['text']];
			if ($firm) {
				$changes += $delta !== 0.0 ? 1 : 0;
				$rel = $fresh ? 0.0 : $rel + $delta;
				$prev = $p;
			}
		}
		$last = $list[count($list) - 1];
		return ['id' => substr(md5($key), 0, 10), 'label' => $last['label'], 'kind' => $last['kind'], 'per' => $per, 'changes' => $changes, 'points' => $points];
	}

	/**
	 * @param string[] $days days with a document, any order
	 * @return array<int,array{from:string,to:string,days:int,open:bool}> open = still quiet today
	 */
	public static function quiet(array $days, string $today): array {
		$days = array_values(array_unique($days));
		sort($days);
		if ($days === []) {
			return [];
		}
		$gaps = [];
		for ($i = 1; $i < count($days); $i++) {
			$gaps[] = self::days($days[$i - 1], $days[$i]);
		}
		$sorted = $gaps;
		sort($sorted);
		$typical = $sorted === [] ? 0 : $sorted[intdiv(count($sorted) - 1, 2)];
		$min = max(self::QUIET_MIN, 3 * $typical);
		$out = [];
		foreach ($gaps as $i => $g) {
			if ($g >= $min) {
				$out[] = ['from' => $days[$i], 'to' => $days[$i + 1], 'days' => $g, 'open' => false];
			}
		}
		$g = self::days($days[count($days) - 1], $today);
		if ($g >= $min) {
			$out[] = ['from' => $days[count($days) - 1], 'to' => $today, 'days' => $g, 'open' => true];
		}
		return $out;
	}

	/**
	 * Who carried the topic, and when.
	 * @param array<int,array{name:string,uid:?string,role:string,day:string,doc:int}> $marks one per person and document
	 * @return array<int,array<string,mixed>> most documents first
	 */
	public static function people(array $marks, int $max = 8): array {
		$p = [];
		foreach ($marks as $m) {
			$k = Tokenizer::fold(trim($m['name']));
			if ($k === '') {
				continue;
			}
			$p[$k] ??= ['name' => $m['name'], 'uid' => null, 'roles' => [], 'named' => false, 'docs' => []];
			$p[$k]['uid'] ??= $m['uid'];
			if ($m['role'] !== '') {
				$p[$k]['roles'][$m['role']] = ($p[$k]['roles'][$m['role']] ?? 0) + 1;
				$p[$k]['named'] = true;
			}
			$p[$k]['docs'][$m['doc']] = $m['day'];
		}
		$out = [];
		foreach ($p as $x) {
			$days = array_values($x['docs']);
			sort($days);
			$st = [];
			foreach ($days as $d) {
				$l = count($st) - 1;
				if ($l >= 0 && self::days($st[$l]['to'], $d) <= self::STRETCH_GAP) {
					$st[$l]['to'] = $d;
					$st[$l]['docs']++;
				} else {
					$st[] = ['from' => $d, 'to' => $d, 'docs' => 1];
				}
			}
			arsort($x['roles']);
			$out[] = ['name' => $x['name'], 'uid' => $x['uid'], 'role' => (string)(array_key_first($x['roles']) ?? ''), 'named' => $x['named'], 'docs' => count($days), 'stretches' => $st, 'ids' => array_keys($x['docs'])];
		}
		usort($out, static fn ($a, $b) => [$b['docs'], $b['named'], $a['stretches'][0]['from'], $a['name']] <=> [$a['docs'], $a['named'], $b['stretches'][0]['from'], $b['name']]);
		return array_slice($out, 0, $max);
	}

	/**
	 * What was known and valid on a day. Known: the document already existed. Valid: its value had already started to apply.
	 * Proposals and estimates never count as the value; they are listed separately while they are open.
	 * The browser has the same function (js/cb-storyline.js, asOf); tests/fixtures/storyline-asof.json keeps the two in step.
	 * @param array<string,mixed> $story
	 * @return array{values:array<int,array<string,mixed>>,decisions:array<int,mixed>,people:array<int,string>,docs:int[]}
	 */
	public static function asOf(array $story, string $day): array {
		$values = [];
		foreach (array_merge($story['threads'], $story['singles']) as $t) {
			$now = null;
			$next = null;
			$prop = null;
			foreach ($t['points'] as $i => $p) {
				if ($p['day'] > $day) {
					continue;
				}
				if (in_array('tentative', $p['flags'], true)) {
					$prop = $i;
				} elseif ($p['at'] <= $day) {
					$now = $i; // points are sorted by the day they apply from
				} elseif ($next === null) {
					$next = $i;
				}
			}
			// a proposal stays open until a later document states the value
			foreach ($prop === null ? [] : [$now, $next] as $i) {
				if ($i !== null && $prop !== null && $t['points'][$i]['day'] >= $t['points'][$prop]['day']) {
					$prop = null;
				}
			}
			if ($now !== null || $next !== null || $prop !== null) {
				$values[] = ['id' => $t['id'], 'now' => $now, 'next' => $next, 'prop' => $prop];
			}
		}
		$people = [];
		foreach ($story['people'] as $p) {
			foreach ($p['stretches'] as $s) {
				if ($s['from'] <= $day && $day <= $s['to']) {
					$people[] = $p['name'];
					break;
				}
			}
		}
		$docs = array_values(array_filter($story['docs'], static fn ($d) => $d['day'] <= $day));
		$dec = [];
		foreach ($story['decisions'] as $i => $d) {
			if ($d['day'] <= $day) {
				$dec[] = $i;
			}
		}
		return ['values' => $values, 'decisions' => $dec, 'people' => $people, 'docs' => array_map(static fn ($d) => (int)$d['id'], $docs)];
	}

	/** "45 €/t", "3 Monate", "12.03.2026" */
	public static function format(array $p, string $per, string $lang): string {
		$w = StorylineText::L[$lang] ?? StorylineText::L['en'];
		if ($p['kind'] === 'date') {
			return self::day(gmdate('Y-m-d', (int)$p['value'] * 86400), $lang);
		}
		$v = (float)$p['shown'];
		$dec = abs($v - round($v)) < 0.005 ? 0 : 2;
		$n = $lang === 'en' ? number_format($v, $dec, '.', ',') : number_format($v, $dec, ',', '.');
		$u = match ($p['unit']) {
			'EUR' => '€', 'USD' => '$', 'GBP' => '£', 'CHF' => 'CHF', '%' => '%', default => $w['u_' . $p['unit'] . ($v == 1.0 ? '1' : '')] ?? $p['unit'],
		};
		return $n . ' ' . $u . ($per !== '' ? '/' . ($w['p_' . $per] ?? $per) : '');
	}

	public static function day(string $iso, string $lang): string {
		[$y, $m, $d] = explode('-', $iso);
		return match ($lang) {
			'de' => $d . '.' . $m . '.' . $y, 'it' => $d . '/' . $m . '/' . $y, default => $iso,
		};
	}

	/** The story as a Markdown file with sources; with $asOf the state on that day comes first and later entries are left out. */
	public static function markdown(array $s, string $lang, ?string $asOf = null): string {
		$w = StorylineText::L[$lang] ?? StorylineText::L['en'];
		$e = static fn (string $x) => trim((string)preg_replace('/\s+/u', ' ', str_replace(['|', '[', ']', '<', '>', '`'], ['/', '⟦', '⟧', '‹', '›', '\''], $x)));
		$day = static fn (string $iso) => self::day($iso, $lang);
		$docs = array_column($s['docs'], null, 'id');
		$src = static function (int $id) use ($docs, $e, $day, $w): string {
			$d = $docs[$id] ?? null;
			return $d === null ? '' : '[' . $e((string)$d['name']) . '](' . $d['url'] . '), ' . $day($d['day']) . ' (' . $w['src_' . $d['src']] . ')';
		};
		$flags = static fn (array $p) => $p['flags'] === [] ? '' : ' _(' . implode(', ', array_map(static fn ($f) => $w['f_' . $f] ?? $f, $p['flags'])) . ')_';
		$upTo = $asOf ?? '9999-12-31';
		$o = '# ' . $w['title'] . ': ' . $e((string)$s['q']) . "\n\n" . $w['made'] . ' ' . $day($s['today']) . '. ' . $w['check'] . "\n";
		if ($asOf !== null) {
			$st = self::asOf($s, $asOf);
			$o .= "\n## " . $w['asof'] . ' ' . $day($asOf) . "\n\n" . $w['asof_h'] . "\n\n";
			$all = array_column(array_merge($s['threads'], $s['singles']), null, 'id');
			foreach ($st['values'] as $v) {
				$t = $all[$v['id']];
				if ($v['now'] !== null) {
					$p = $t['points'][$v['now']];
					$o .= '- **' . $e($t['label']) . ': ' . self::format($p, $t['per'], $lang) . '**' . $flags($p) . ' — ' . $src($p['doc']) . "\n  > " . $e($p['text']) . "\n";
				}
				if ($v['next'] !== null) {
					$p = $t['points'][$v['next']];
					$o .= '- ' . $e($t['label']) . ': ' . $w['announced'] . ' ' . self::format($p, $t['per'], $lang) . ' ' . $w['from'] . ' ' . $day($p['at']) . $flags($p) . ' — ' . $src($p['doc']) . "\n  > " . $e($p['text']) . "\n";
				}
				if ($v['prop'] !== null) {
					$p = $t['points'][$v['prop']];
					$o .= '- ' . $e($t['label']) . ': ' . $w['proposed'] . ' ' . self::format($p, $t['per'], $lang) . ' — ' . $src($p['doc']) . "\n  > " . $e($p['text']) . "\n";
				}
			}
			$o .= $st['values'] === [] ? $w['none'] . "\n" : '';
			$edited = array_filter($st['docs'], static fn ($id) => ($docs[$id]['changed'] ?? '') > $asOf);
			if ($edited !== []) {
				$o .= "\n" . $w['edited'] . "\n\n";
				foreach ($edited as $id) {
					$o .= '- [' . $e((string)$docs[$id]['name']) . '](' . $docs[$id]['url'] . '): ' . $day($docs[$id]['changed']) . "\n";
				}
			}
		}
		$o .= "\n## " . $w['threads'] . "\n\n";
		$any = false;
		foreach (array_merge($s['threads'], $s['singles']) as $t) {
			$pts = array_filter($t['points'], static fn ($p) => $p['day'] <= $upTo);
			if ($pts === []) {
				continue;
			}
			$any = true;
			$o .= '### ' . $e($t['label']) . "\n\n";
			foreach ($pts as $p) {
				$o .= '- **' . $day($p['at']) . '**: ' . self::format($p, $t['per'], $lang) . $flags($p) . ' — ' . $src($p['doc']) . "\n  > " . $e($p['text']) . "\n";
			}
			$o .= "\n";
		}
		$o .= $any ? '' : $w['none'] . "\n\n";
		$o .= '## ' . $w['decisions'] . "\n\n";
		$dec = array_filter($s['decisions'], static fn ($d) => $d['day'] <= $upTo);
		foreach ($dec as $d) {
			$o .= '- **' . $day($d['day']) . '** — ' . $e((string)$d['text']) . ' (' . $src((int)$d['doc']) . ")\n";
		}
		$o .= ($dec === [] ? $w['none'] . "\n" : '') . "\n## " . $w['people'] . "\n\n";
		$n = 0;
		foreach ($s['people'] as $p) {
			$st = [];
			foreach ($p['stretches'] as $x) {
				if ($x['from'] <= $upTo) {
					$to = min($x['to'], $upTo);
					$st[] = $day($x['from']) . ($to !== $x['from'] ? ' – ' . $day($to) : '');
				}
			}
			if ($st !== []) {
				$n++;
				$o .= '- ' . $e((string)$p['name']) . ($p['role'] !== '' ? ' (' . $e((string)$p['role']) . ')' : '') . ': ' . implode('; ', $st) . "\n";
			}
		}
		$o .= $n === 0 ? $w['none'] . "\n" : '';
		if ($asOf === null && $s['quiet'] !== []) {
			$o .= "\n## " . $w['quiet'] . "\n\n";
			foreach ($s['quiet'] as $g) {
				$o .= '- ' . $day($g['from']) . ' – ' . $day($g['to']) . ' (' . $g['days'] . ' ' . $w['days'] . ")\n";
			}
		}
		$o .= "\n## " . $w['docs'] . "\n\n";
		foreach ($s['docs'] as $d) {
			if ($d['day'] <= $upTo) {
				$o .= '- ' . $src((int)$d['id']) . ($d['ownerName'] !== '' ? ' · ' . $e((string)$d['ownerName']) : '') . "\n";
			}
		}
		if ($s['notes']['truncated']) {
			$o .= "\n" . $w['truncated'] . "\n";
		}
		return $o;
	}
}
