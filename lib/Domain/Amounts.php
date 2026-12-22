<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Domain;

/** Number + unit parsing for facts ("1.200,50 €", "3 Monate", "10 %"). */
final class Amounts {
	/** "1.200,50" / "1,200.50" / "1200" / "12,5" -> float */
	public static function number(string $s): ?float {
		$s = trim(str_replace(["'", ' ', "\u{00A0}"], '', $s));
		if ($s === '' || preg_match('/^\d[\d.,]*$/', $s) !== 1) {
			return null;
		}
		$lc = strrpos($s, ',');
		$ld = strrpos($s, '.');
		if ($lc !== false && $ld !== false) {
			$dec = $lc > $ld ? ',' : '.';
			$thou = $dec === ',' ? '.' : ',';
			$s = str_replace($thou, '', $s);
			$s = str_replace($dec, '.', $s);
		} elseif ($lc !== false) {
			$s = strlen($s) - $lc === 4 && substr_count($s, ',') >= 1 && !str_contains(substr($s, 0, $lc), ',') && $lc <= 3 ? str_replace(',', '', $s) : str_replace(',', '.', $s);
			if (substr_count($s, '.') > 1) {
				$s = str_replace('.', '', $s);
			}
		} elseif ($ld !== false) {
			if (strlen($s) - $ld === 4 || substr_count($s, '.') > 1) {
				$s = str_replace('.', '', $s);
			}
		}
		return is_numeric($s) ? (float)$s : null;
	}

	/** @return array{0:string,1:float}|null [canonical unit, value] — units are comparable only within the same canonical unit */
	public static function withUnit(string $num, string $unit): ?array {
		$v = self::number($num);
		if ($v === null) {
			return null;
		}
		$u = mb_strtolower(trim($unit));
		if ($u === '') {
			return null;
		}
		if (in_array($u, ['€', 'eur', 'euro'], true)) {
			return ['EUR', $v];
		}
		if (in_array($u, ['$', 'usd'], true)) {
			return ['USD', $v];
		}
		if ($u === 'chf') {
			return ['CHF', $v];
		}
		if (in_array($u, ['£', 'gbp'], true)) {
			return ['GBP', $v];
		}
		if ($u === '%' || str_starts_with($u, 'proz') || str_starts_with($u, 'perc')) {
			return ['%', $v];
		}
		if (preg_match('/^(monat|mes[ei]|month)/u', $u)) {
			return ['month', $v];
		}
		if (preg_match('/^(jahr|ann[io]|year)/u', $u)) {
			return ['month', $v * 12];
		}
		if (preg_match('/^(woche|settiman|week)/u', $u)) {
			return ['day', $v * 7];
		}
		if (preg_match('/^(tag|giorn|day)/u', $u)) {
			return ['day', $v];
		}
		if (preg_match('/^(stund|ore|hour)/u', $u)) {
			return ['hour', $v];
		}
		return null;
	}

	public static function format(string $unit, float $v): string {
		$n = rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
		return match ($unit) {
			'EUR' => $n . ' €', 'USD' => $n . ' $', 'CHF' => $n . ' CHF', '%' => $n . ' %', 'month' => $n . ' mesi', 'day' => $n . ' g', 'hour' => $n . ' h', default => $n,
		};
	}
}
