<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Domain;

/** Picks the passages of a text that answer a query and marks the matching words (HTML-escaped output). */
final class Snippet {
	/** @return array<int,array{text:string,score:float,terms:int}> best first */
	public static function best(string $text, array $queryTerms, int $max = 2, int $width = 340): array {
		$q = array_flip($queryTerms);
		if ($q === [] || $text === '') {
			return [];
		}
		$chunks = [];
		$cur = '';
		foreach (Extractor::sentences($text) as $s) {
			if ($cur !== '' && mb_strlen($cur) + mb_strlen($s) > $width) {
				$chunks[] = $cur;
				$cur = '';
			}
			$cur .= ($cur === '' ? '' : ' ') . $s;
			if (mb_strlen($cur) > $width) {
				$chunks[] = mb_substr($cur, 0, $width + 60);
				$cur = '';
			}
		}
		if ($cur !== '') {
			$chunks[] = $cur;
		}
		$scored = [];
		foreach ($chunks as $i => $c) {
			$hit = [];
			$total = 0;
			if (preg_match_all('/[\p{L}\p{N}]+/u', $c, $m)) {
				foreach ($m[0] as $w) {
					foreach (Tokenizer::variants($w) as $n) {
						if (isset($q[$n])) {
							$hit[$n] = true;
							$total++;
						}
					}
				}
			}
			if ($hit !== []) {
				$scored[] = ['text' => $c, 'score' => count($hit) * 10 + $total + (1.0 - min($i, 40) / 80), 'terms' => count($hit)];
			}
		}
		usort($scored, static fn ($a, $b) => $b['score'] <=> $a['score']);
		return array_slice($scored, 0, $max);
	}

	public static function mark(string $raw, array $queryTerms): string {
		$q = array_flip($queryTerms);
		$parts = preg_split('/([\p{L}\p{N}]+)/u', $raw, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$raw];
		$out = '';
		foreach ($parts as $i => $p) {
			if ($i % 2 === 1) {
				$e = htmlspecialchars($p, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
				$on = false;
				foreach (Tokenizer::variants($p) as $n) {
					if (isset($q[$n])) {
						$on = true;
						break;
					}
				}
				$out .= $on ? '<mark>' . $e . '</mark>' : $e;
			} else {
				$out .= htmlspecialchars($p, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			}
		}
		return $out;
	}
}
