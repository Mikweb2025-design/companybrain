<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Domain;

/** Finds calendar dates in DE/IT/EN running text and returns ISO strings. */
final class Dates {
	private const MONTHS = [
		'januar' => 1, 'jänner' => 1, 'gennaio' => 1, 'january' => 1, 'jan' => 1, 'gen' => 1,
		'februar' => 2, 'febbraio' => 2, 'february' => 2, 'feb' => 2,
		'märz' => 3, 'maerz' => 3, 'marzo' => 3, 'march' => 3, 'mär' => 3, 'mar' => 3,
		'april' => 4, 'aprile' => 4, 'apr' => 4,
		'mai' => 5, 'maggio' => 5, 'may' => 5, 'mag' => 5,
		'juni' => 6, 'giugno' => 6, 'june' => 6, 'jun' => 6, 'giu' => 6,
		'juli' => 7, 'luglio' => 7, 'july' => 7, 'jul' => 7, 'lug' => 7,
		'august' => 8, 'agosto' => 8, 'aug' => 8, 'ago' => 8,
		'september' => 9, 'settembre' => 9, 'sep' => 9, 'sept' => 9, 'set' => 9,
		'oktober' => 10, 'ottobre' => 10, 'october' => 10, 'okt' => 10, 'oct' => 10, 'ott' => 10,
		'november' => 11, 'novembre' => 11, 'nov' => 11,
		'dezember' => 12, 'dicembre' => 12, 'december' => 12, 'dez' => 12, 'dec' => 12, 'dic' => 12,
	];

	private static function valid(int $y, int $m, int $d): bool {
		return $y >= 1990 && $y <= 2100 && checkdate($m, $d, $y);
	}

	/** @return array<int,array{0:string,1:int}> [iso, byte offset] sorted by position */
	public static function all(string $text): array {
		$found = [];
		if (preg_match_all('/(?<![\d.\/-])(\d{4})-(\d{2})-(\d{2})(?![\d])/', $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
			foreach ($m as $x) {
				if (self::valid((int)$x[1][0], (int)$x[2][0], (int)$x[3][0])) {
					$found[] = [sprintf('%04d-%02d-%02d', $x[1][0], $x[2][0], $x[3][0]), $x[0][1]];
				}
			}
		}
		if (preg_match_all('/(?<![\d.\/-])(\d{1,2})[.\/](\d{1,2})[.\/](\d{4}|\d{2})(?![\d])/', $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
			foreach ($m as $x) {
				$y = (int)$x[3][0];
				if ($y < 100) {
					$y += 2000;
				}
				if (self::valid($y, (int)$x[2][0], (int)$x[1][0])) {
					$found[] = [sprintf('%04d-%02d-%02d', $y, $x[2][0], $x[1][0]), $x[0][1]];
				}
			}
		}
		if (preg_match_all('/(?<![\d])(\d{1,2})\.?\s+(\p{L}{3,9})\.?,?\s+(\d{4})(?![\d])/u', $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
			foreach ($m as $x) {
				$mo = self::MONTHS[mb_strtolower($x[2][0])] ?? 0;
				if ($mo > 0 && self::valid((int)$x[3][0], $mo, (int)$x[1][0])) {
					$found[] = [sprintf('%04d-%02d-%02d', $x[3][0], $mo, $x[1][0]), $x[0][1]];
				}
			}
		}
		usort($found, static fn ($a, $b) => $a[1] <=> $b[1]);
		return $found;
	}

	/** First "April 2026" / "aprile 2026" right at the start of the text, as the first day of that month. */
	public static function monthYear(string $text): ?string {
		if (preg_match('/^\s*(\p{L}{3,9})\.?\s+(\d{4})(?!\d)/u', $text, $m) !== 1) {
			return null;
		}
		$mo = self::MONTHS[mb_strtolower($m[1])] ?? 0;
		return $mo > 0 && self::valid((int)$m[2], $mo, 1) ? sprintf('%04d-%02d-01', $m[2], $mo) : null;
	}

	public static function find(string $text): ?string {
		$a = self::all($text);
		return $a === [] ? null : $a[0][0];
	}
}
