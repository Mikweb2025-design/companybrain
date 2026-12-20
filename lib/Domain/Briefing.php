<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Domain;

/**
 * Meeting briefing: pure selection and rendering. One topic or person in,
 * one page out with what is already known — decisions, deadlines, open
 * contradictions and the people/sources behind it. Only text from documents
 * the user can open reaches this class (checked in the services).
 */
final class Briefing {
	/** @return string[] normalised terms, without stop words */
	public static function terms(string $q): array {
		return array_values(array_unique(Tokenizer::tokens($q)));
	}

	/** A text belongs to the topic when it shares at least min(2, count(terms)) terms. */
	public static function matches(array $terms, string ...$texts): bool {
		if ($terms === []) {
			return false;
		}
		$need = min(2, count($terms));
		$have = Tokenizer::tokens(implode(' ', $texts));
		return count(array_intersect($terms, $have)) >= $need;
	}

	/**
	 * Keep the items that mention the topic, up to $limit. The text extractor
	 * returns the searchable text of one item (never raw HTML from the client).
	 *
	 * @param array<int,mixed> $items
	 * @param string[] $terms
	 * @param callable(mixed):string $textOf
	 * @return array<int,mixed>
	 */
	public static function filter(array $items, array $terms, callable $textOf, int $limit): array {
		$out = [];
		foreach ($items as $item) {
			if (count($out) >= $limit) {
				break;
			}
			if (self::matches($terms, (string)$textOf($item))) {
				$out[] = $item;
			}
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $b
	 * @return array{decisions:int,deadlines:int,conflicts:int,people:int,sources:int,empty:bool}
	 */
	public static function summary(array $b): array {
		$c = [
			'decisions' => count($b['decisions'] ?? []),
			'deadlines' => count($b['deadlines'] ?? []),
			'conflicts' => count($b['conflicts'] ?? []),
			'people' => count($b['people'] ?? []) + count($b['experts'] ?? []),
			'sources' => count($b['sources'] ?? []),
		];
		$c['empty'] = ($c['decisions'] + $c['deadlines'] + $c['conflicts'] + $c['sources']) === 0;
		return $c;
	}

	/** Plain Markdown briefing, ready to paste into meeting notes or a mail. */
	public static function markdown(array $b, string $title = 'Briefing'): string {
		$lines = ['# ' . $title, ''];
		$decisions = $b['decisions'] ?? [];
		$lines[] = '## Decisions (' . count($decisions) . ')';
		foreach ($decisions as $d) {
			$lines[] = '- ' . self::clean((string)($d['text'] ?? '')) . ' — ' . self::clean((string)($d['doc']['name'] ?? '')) . ' (' . (string)($d['date'] ?? '') . ')';
		}
		if ($decisions === []) {
			$lines[] = '- none';
		}
		$lines[] = '';
		$deadlines = $b['deadlines'] ?? [];
		$lines[] = '## Deadlines (' . count($deadlines) . ')';
		foreach ($deadlines as $d) {
			$lines[] = '- ' . (string)($d['date'] ?? '') . ': ' . self::clean((string)($d['text'] ?? '')) . ' — ' . self::clean((string)($d['doc']['name'] ?? ''));
		}
		if ($deadlines === []) {
			$lines[] = '- none';
		}
		$lines[] = '';
		$conflicts = $b['conflicts'] ?? [];
		$lines[] = '## Contradictions (' . count($conflicts) . ')';
		foreach ($conflicts as $c) {
			$vals = [];
			foreach (($c['values'] ?? []) as $v) {
				$vals[] = self::clean((string)($v['value'] ?? '')) . ' (' . self::clean((string)($v['doc']['name'] ?? '')) . ')';
			}
			$lines[] = '- ' . self::clean((string)($c['label'] ?? '')) . ': ' . implode(' vs ', $vals);
		}
		if ($conflicts === []) {
			$lines[] = '- none';
		}
		$lines[] = '';
		$who = [];
		foreach (($b['people'] ?? []) as $p) {
			$who[] = self::clean((string)($p['name'] ?? '')) . (($p['role'] ?? '') !== '' ? ' (' . self::clean((string)$p['role']) . ')' : '');
		}
		foreach (($b['experts'] ?? []) as $e) {
			$who[] = self::clean((string)($e['name'] ?? '')) . ' (' . (int)($e['docs'] ?? 0) . ')';
		}
		$lines[] = '## Who knows (' . count($who) . ')';
		foreach (array_values(array_unique($who)) as $w) {
			$lines[] = '- ' . $w;
		}
		if ($who === []) {
			$lines[] = '- none';
		}
		$lines[] = '';
		$lines[] = '## Sources (' . count($b['sources'] ?? []) . ')';
		foreach (($b['sources'] ?? []) as $s) {
			$lines[] = '- ' . self::clean((string)($s['name'] ?? ''));
		}
		if (($b['sources'] ?? []) === []) {
			$lines[] = '- none';
		}
		return implode("\n", $lines) . "\n";
	}

	private static function clean(string $s): string {
		return trim(preg_replace('/\s+/', ' ', strip_tags($s)) ?? $s);
	}
}
