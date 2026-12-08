<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Domain;

/** The "top terms" column: "stem:Surface,stem:Surface". Stems are for matching, surfaces for people. */
final class Top {
	/** @param array<string,string> $pairs stem => surface */
	public static function encode(array $pairs, int $max = 380): string {
		$out = [];
		$len = 0;
		foreach ($pairs as $stem => $surface) {
			$surface = str_replace([',', ':'], '', mb_substr($surface, 0, 24));
			$piece = $stem . ':' . $surface;
			if ($len + strlen($piece) + 1 > $max) {
				break;
			}
			$out[] = $piece;
			$len += strlen($piece) + 1;
		}
		return implode(',', $out);
	}

	/** @return string[] */
	public static function stems(string $col): array {
		$out = [];
		foreach ($col === '' ? [] : explode(',', $col) as $p) {
			$out[] = explode(':', $p, 2)[0];
		}
		return $out;
	}

	/** @return string[] words as they appear in the documents */
	public static function labels(string $col, int $max = 6): array {
		$out = [];
		foreach ($col === '' ? [] : explode(',', $col) as $p) {
			$x = explode(':', $p, 2);
			$out[] = $x[1] ?? $x[0];
			if (count($out) >= $max) {
				break;
			}
		}
		return $out;
	}
}
