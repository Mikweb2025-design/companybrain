<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Domain;

/** Language-light tokenizer (DE/IT/EN): lower-case, ascii-folded, stop words removed, two-pass suffix stripping. Same code at index and query time. */
final class Tokenizer {
	private const FOLD = ['ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ß' => 'ss', 'à' => 'a', 'á' => 'a', 'â' => 'a', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ì' => 'i', 'í' => 'i',
		'î' => 'i', 'ï' => 'i', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ç' => 'c', 'ñ' => 'n', 'œ' => 'oe', 'æ' => 'ae'];
	private const SUFFIX = ['ungen', 'ierung', 'ieren', 'zioni', 'zione', 'mente', 'ung', 'ing', 'ies', 'ern', 'ent', 'en', 'er', 'es', 'em', 'ed', 'ly', 'e', 's', 'n', 'i', 'a', 'o', 'e'];
	private const STOP = 'der die das den dem des ein eine einer eines einem einen und oder aber nicht mit von zu zur zum im in an auf für fur ist sind war waren wird werden wurde wurden hat haben hatte als auch bei nach aus um wie was wer wo wann wir sie ihr ich du er es sich dass daß kann können muss soll sollen noch nur schon dann wenn
		il lo la i gli le un uno una di da in con su per tra fra e ed o ma non che chi cui come dove quando quale quali cosa sono era erano sia stato stata essere ha hanno ho abbiamo del dello della dei degli delle al allo alla ai agli alle dal dallo dalla nel nello nella nei negli nelle sul sulla questo questa questi queste quel quella anche più piu poi se
		the a an and or but not with of to in on for is are was were be been being has have had as at by from this that these those it its we you they he she i what who where when which how do does did will would can could should may might also than then if so there here their our your my his her
		qual quale quali quanto quanta quanti quante dammi dimmi chiedi mostra wer wie welche welchen welcher welches welchem wieso warum wo wann wieviel beim dabei hier dort'; // question words are noise for retrieval

	/** Typical business nouns that German glues to the end of compounds ("Listenpreis", "Rahmenvertrag"): indexed as extra terms so a question about "Preis" finds them. */
	private const HEADS = ['preis', 'vertrag', 'frist', 'kosten', 'liste', 'nummer', 'betrag', 'gebuhr', 'rechnung', 'angebot', 'bericht', 'protokoll', 'konto', 'steuer', 'zahlung', 'lieferung', 'bestellung',
		'rabatt', 'satz', 'dauer', 'ziel', 'lohn', 'gehalt', 'miete', 'versicherung', 'projekt', 'budget', 'termin', 'richtlinie', 'vereinbarung', 'antrag', 'handbuch', 'partner', 'leiter', 'zeit', 'plan', 'kunde', 'lieferant'];

	/** @var array<string,true>|null */
	private static ?array $stop = null;

	public static function fold(string $s): string {
		return strtr(mb_strtolower($s), self::FOLD);
	}

	public static function stem(string $w): string {
		for ($pass = 0; $pass < 2; $pass++) {
			foreach (self::SUFFIX as $suf) {
				$l = strlen($suf);
				if (strlen($w) - $l >= 4 && str_ends_with($w, $suf)) {
					$w = substr($w, 0, -$l);
					break;
				}
			}
		}
		return $w;
	}

	public static function isStop(string $w): bool {
		if (self::$stop === null) {
			self::$stop = [];
			foreach (preg_split('/\s+/', self::STOP, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $s) {
				self::$stop[self::fold($s)] = true;
			}
		}
		return isset(self::$stop[$w]);
	}

	/** Normalised single word (fold + stem), "" for stop words or noise. */
	public static function norm(string $word): string {
		$w = self::fold($word);
		if ($w === '' || self::isStop($w)) {
			return '';
		}
		$digits = preg_match('/^\d+$/', $w) === 1;
		if (strlen($w) < 3 && !($digits && strlen($w) >= 2)) {
			return '';
		}
		if ($digits && strlen($w) > 12) {
			return '';
		}
		$w = self::stem($w);
		return substr($w, 0, 40);
	}

	/** Compound heads contained at the end of a folded word ("listenpreis" -> ["prei"]), already stemmed. @return string[] */
	public static function heads(string $folded): array {
		$out = [];
		foreach (self::HEADS as $h) {
			if (preg_match('/^(.{3,})' . $h . '(?:e|en|es|er|s|n)?$/', $folded) === 1 && $folded !== $h) {
				$out[] = self::stem($h);
			}
		}
		return $out;
	}

	/** All index terms of one word: its stem plus compound heads. @return string[] */
	public static function variants(string $word): array {
		$n = self::norm($word);
		if ($n === '') {
			return [];
		}
		return array_merge([$n], self::heads(self::fold($word)));
	}

	/** @return string[] stemmed tokens in order (stop words removed) */
	public static function tokens(string $text): array {
		if (preg_match_all('/[\p{L}\p{N}]+/u', $text, $m) < 1) {
			return [];
		}
		$out = [];
		foreach ($m[0] as $w) {
			foreach (self::variants($w) as $v) {
				$out[] = $v;
			}
		}
		return $out;
	}

	/** @return array<string,int> term => frequency, plus the total token count */
	public static function counts(string $text): array {
		$c = [];
		foreach (self::tokens($text) as $t) {
			$c[$t] = ($c[$t] ?? 0) + 1;
		}
		return $c;
	}
}
