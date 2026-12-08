<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Domain;

/** Okapi BM25 over (file, term, tf) rows. Pure function: the caller already limited the rows to what the user may see. */
final class Bm25 {
	/**
	 * @param string[] $queryTerms stemmed, unique
	 * @param array<int,array{0:int,1:string,2:int}> $rows [fileId, term, tf]
	 * @param array<int,int> $docLen fileId => token count
	 * @return array<int,float> fileId => score, best first
	 */
	public static function rank(array $queryTerms, array $rows, array $docLen, int $n, float $avgdl, float $k1 = 1.4, float $b = 0.72): array {
		if ($queryTerms === [] || $rows === [] || $n < 1) {
			return [];
		}
		$df = [];
		foreach ($rows as [$f, $t]) {
			$df[$t] = ($df[$t] ?? 0) + 1;
		}
		$avgdl = max(1.0, $avgdl);
		$score = [];
		$matched = [];
		foreach ($rows as [$f, $t, $tf]) {
			$idf = log(1 + ($n - $df[$t] + 0.5) / ($df[$t] + 0.5));
			$dl = (float)($docLen[$f] ?? $avgdl);
			$s = $idf * ($tf * ($k1 + 1)) / ($tf + $k1 * (1 - $b + $b * $dl / $avgdl));
			$score[$f] = ($score[$f] ?? 0.0) + $s;
			$matched[$f][$t] = true;
		}
		// coverage bonus: documents that contain more of the distinct query terms rank higher
		$q = max(1, count($queryTerms));
		foreach ($score as $f => $s) {
			$cov = count($matched[$f]) / $q;
			$score[$f] = $s * (0.55 + 0.9 * $cov * $cov);
		}
		arsort($score);
		return $score;
	}
}
