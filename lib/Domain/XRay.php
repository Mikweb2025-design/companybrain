<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Domain;

/**
 * "X-Ray": one draft, checked figure by figure against what the other documents of its topic say.
 * Pure functions; the value threads come from Storyline::threads() over documents the user may open (checked in the service).
 */
final class XRay {
	public const MAX_CHARS = 20000;
	public const MAX_FINDINGS = 60;
	/** worst first */
	public const ORDER = ['old', 'wrong', 'early', 'disputed', 'past', 'look', 'proposed', 'unknown', 'ok'];
	public const PROBLEMS = ['old', 'wrong', 'early', 'disputed', 'past'];
	/** capitalised words that open letters and sentences: never a customer or a project */
	private const NOISE = '/^(?:dear|hello|hallo|liebe[rs]?|sehr|geehrte[rs]?|gentile|caro|cara|buongiorno|salve|ciao|best|kind|regards|thanks|thank|viele|grüße|freundliche[n]?|cordiali|saluti|grazie|our|your|their|unser\p{L}*|ihr\p{L}*|nostr\p{L}*|vostr\p{L}*|the|this|that|these|we|they|for|from|with|please|subject|betreff|oggetto|payment|delivery|notice|discount|warranty|price|prices|terms?|zahlungs\p{L}*|liefer\p{L}*|kündigungs\p{L}*|rabatt|gewährleistung|preavviso|consegna|sconto|pagamento|garanzia|monday|tuesday|wednesday|thursday|friday|montag|dienstag|mittwoch|donnerstag|freitag|euro?)$/iu';

	/** One blank between words, lines kept: the same text the sentences are cut from, so their places can be found again. */
	public static function normalise(string $text): string {
		$text = mb_substr(mb_scrub($text), 0, self::MAX_CHARS);
		$text = (string)preg_replace('/\R/u', "\n", $text);
		$text = (string)preg_replace('/[^\S\n]+/u', ' ', $text);
		return trim((string)preg_replace('/ ?\n ?/', "\n", (string)preg_replace('/\n{3,}/', "\n\n", $text)));
	}

	/**
	 * Names in the draft that could say what it is about: one or two capitalised words, most frequent first.
	 * @return array<string,int> label => times written
	 */
	public static function names(string $text, int $max = 40): array {
		$c = [];
		$good = static fn (string $w): bool => mb_strlen($w) >= 3 && preg_match('/^\p{Lu}[\p{L}\-]*$/u', $w) === 1 && preg_match(Storyline::GENERIC, $w) !== 1
			&& preg_match(self::NOISE, $w) !== 1 && !Tokenizer::isStop(Tokenizer::fold($w));
		foreach (preg_split('/[\n.,;:!?()"„“«»\/]+/u', $text) ?: [] as $part) {
			$words = preg_split('/[\s_]+/u', trim($part), -1, PREG_SPLIT_NO_EMPTY) ?: [];
			foreach ($words as $i => $w) {
				if (!$good($w)) {
					continue;
				}
				$c[$w] = ($c[$w] ?? 0) + 1;
				if (isset($words[$i + 1]) && $good($words[$i + 1])) {
					$two = $w . ' ' . $words[$i + 1];
					$c[$two] = ($c[$two] ?? 0) + 1;
				}
			}
		}
		arsort($c);
		return array_slice($c, 0, $max, true);
	}

	/** Is there anything to check? */
	public static function hasFigures(string $text): bool {
		foreach (Extractor::sentences($text) as $s) {
			if (Values::figures($s) !== [] || Ripple::dateFigures($s) !== []) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param string $text normalised draft
	 * @param string[] $topic
	 * @param array<int,array<string,mixed>> $threads rows of Storyline::threads(), threads and singles together
	 * @return array{findings:array<int,array<string,mixed>>,unchecked:int} findings carry byte places (at, len) in $text; len 0 = place not found
	 */
	public static function check(string $text, array $topic, array $threads, string $today): array {
		$byId = array_column($threads, null, 'id');
		$out = [];
		$unchecked = 0;
		$cursor = 0;
		foreach (Extractor::sentences($text) as $s) {
			$at = strpos($text, $s, $cursor);
			if ($at !== false) {
				$cursor = $at + strlen($s);
			}
			if (preg_match('/\d/', $s) !== 1 || mb_strlen($s) > 500) {
				continue;
			}
			$figs = array_merge(Values::figures($s), Ripple::dateFigures($s));
			$used = [];
			$free = static function (int $pos, int $len) use (&$used): bool {
				foreach ($used as [$p, $l]) {
					if ($pos < $p + $l && $p < $pos + $len) {
						return false;
					}
				}
				return true;
			};
			$add = static function (array $f, int $pos, int $len) use (&$out, &$used, $s, $at): void {
				if ($len > 0) {
					$used[] = [$pos, $len];
				}
				$out[] = $f + ['sentence' => $s, 'pos' => $pos, 'len' => $len, 'at' => $at === false || $len === 0 ? -1 : $at + $pos];
			};
			$skip = 0;
			foreach (Values::read($s, $topic, $skip) as $v) {
				[$pos, $len] = Ripple::locate($figs, $v);
				if ($len > 0 && !$free($pos, $len)) {
					continue;
				}
				$thread = self::thread($v, $byId);
				$add(self::verdict($v, $thread, $today) + ['label' => $v['label'], 'v' => $v, 'thread' => $thread], $pos, $len);
			}
			// numbers the reader did not attach to a word: flagged only when they are a figure that used to apply
			foreach ($figs as $f) {
				$len = $f['end'] - $f['pos'];
				if (!$free($f['pos'], $len)) {
					continue;
				}
				$thread = $f['kind'] === 'cur' || $f['kind'] === 'date' ? self::outdated($f, $threads, $today) : null;
				if ($thread === null) {
					$unchecked++;
					$used[] = [$f['pos'], $len];
					continue;
				}
				$add(['status' => 'look', 'label' => $thread['label'], 'v' => $f, 'thread' => $thread] + self::basis($f, $thread, $today), $f['pos'], $len);
			}
		}
		return ['findings' => array_slice($out, 0, self::MAX_FINDINGS), 'unchecked' => $unchecked];
	}

	/** The thread that speaks about the same quantity as a statement of the draft. @param array<string,array<string,mixed>> $byId */
	private static function thread(array $v, array $byId): ?array {
		$key = Storyline::key($v);
		foreach ([$v['per'], ''] as $per) {
			$t = $byId[substr(md5($key . '|' . $per), 0, 10)] ?? null;
			if ($t !== null) {
				return $t;
			}
		}
		if ($v['per'] === '') {
			foreach ($byId as $id => $t) {
				if ($id === substr(md5($key . '|' . $t['per']), 0, 10)) {
					return $t;
				}
			}
		}
		return null;
	}

	/** @return array<string,mixed> status and the points it rests on */
	private static function verdict(array $v, ?array $thread, string $today): array {
		if ($thread === null) {
			$past = $v['kind'] === 'date' && gmdate('Y-m-d', (int)$v['value'] * 86400) < $today;
			return ['status' => $past ? 'past' : 'unknown', 'truth' => null, 'next' => null, 'was' => null];
		}
		$b = self::basis($v, $thread, $today);
		$now = $b['truth'];
		$next = $b['next'];
		if ($now === null) {
			return ['status' => 'proposed'] + $b; // the documents only ever proposed something
		}
		$firm = array_filter($thread['points'], static fn ($p) => !in_array('tentative', $p['flags'], true));
		// two documents of the same day disagree: nobody can say which one holds
		$rivals = array_filter($firm, static fn ($p) => $p['at'] === $now['at'] && !Storyline::same($p, $now));
		$fits = Storyline::same($v, $now);
		foreach ($rivals as $p) {
			$fits = $fits || Storyline::same($v, $p);
		}
		if ($rivals !== [] && $fits) {
			return ['status' => 'disputed', 'was' => reset($rivals)] + $b;
		}
		if (Storyline::same($v, $now)) {
			return ['status' => 'ok'] + $b;
		}
		if ($next !== null && Storyline::same($v, $next)) {
			return ['status' => ($v['valid'] ?? '') >= $next['at'] ? 'ok' : 'early', 'truth' => ($v['valid'] ?? '') >= $next['at'] ? $next : $now] + $b;
		}
		if (in_array('tentative', $v['flags'], true)) {
			return ['status' => 'proposed'] + $b;
		}
		if ($b['was'] !== null) {
			return ['status' => in_array('tentative', $b['was']['flags'], true) ? 'proposed' : 'old'] + $b;
		}
		return ['status' => 'wrong'] + $b;
	}

	/** truth = the value that applies today, next = the announced one, was = the last document that stated the draft's figure */
	private static function basis(array $v, array $thread, string $today): array {
		$c = Ripple::current($thread, $today);
		$truth = in_array('tentative', $c['now']['flags'], true) ? null : $c['now'];
		$was = null;
		$prop = null;
		foreach ($thread['points'] as $p) {
			if (Storyline::same($p, $v)) {
				if (in_array('tentative', $p['flags'], true)) {
					$prop = $p;
				} elseif ($p['at'] <= $today) {
					$was = $p;
				}
			}
		}
		return ['truth' => $truth, 'next' => $c['next'], 'was' => $was ?? $prop];
	}

	/** @param array<int,array<string,mixed>> $threads */
	private static function outdated(array $f, array $threads, string $today): ?array {
		$hit = null;
		foreach ($threads as $t) {
			if ($t['kind'] !== $f['kind']) {
				continue;
			}
			$c = Ripple::current($t, $today);
			$same = static fn (array $p): bool => ($f['kind'] !== 'cur' || $p['unit'] === $f['unit']) && Storyline::same($p, $f);
			if ($same($c['now']) || ($c['next'] !== null && $same($c['next']))) {
				return null; // it is a current figure of something: no reason to worry
			}
			if (($f['per'] ?? '') !== '' && $t['per'] !== '' && $f['per'] !== $t['per']) {
				continue;
			}
			foreach ($t['points'] as $p) {
				if ($same($p) && !in_array('tentative', $p['flags'], true)) {
					$hit ??= $t;
				}
			}
		}
		return $hit;
	}
}
