<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Domain;

/** Pulls decisions, labelled facts and deadlines out of plain text (DE/IT/EN). Heuristic on purpose: every result keeps its source sentence. */
final class Extractor {
	private const DECISION = '/\b(beschlossen|beschluss|beschlüsse|entschieden|entscheidung|vereinbart|vereinbarung|genehmigt|freigegeben|abgelehnt|einigten sich|deciso|decisione|decisioni|decidiamo|concordato|approvato|deliberato|stabilito|rifiutato|respinto|decided|decision|decisions|agreed|approved|resolved|rejected)\b/iu';
	private const DEADLINE = '/\b(scadenza|scade|entro il|entro|frist|bis zum|bis spätestens|fällig|deadline|due date|due by|due|kündigung|kündigungsfrist|rinnovo|rinnovare|renewal|verlängerung|ablauf|läuft aus|expires?|valid until|gültig bis)\b/iu';
	private const FACT = '/\b((?:[\p{L}\-]+\s){0,2}[\p{L}\-]*?(?:preis|prezzo|prezzi|price|kosten|costo|costi|cost|betrag|importo|amount|rabatt|sconto|discount|miete|affitto|rent|gebühr|tariffa|fee|kündigungsfrist|preavviso|laufzeit|durata|zahlungsziel|stundensatz|hourly rate|gehalt|stipendio|salary|budget|mwst|iva|vat)[\p{L}\-]*)\s*(?:[:=\-–]|\b(?:von|di|is|of|beträgt|ist|è|sono|are)\b)?\s*(?:ca\.?\s*|circa\s*)?(\d[\d.,\x{00A0}\']*)\s*(€|eur\b|euro\b|usd\b|\$|chf\b|%|prozent\w*|monat\w*|mes[ei]\b|months?\b|tage\w*|giorni\b|days?\b|wochen\b|settimane\b|weeks?\b|jahr\w*|anni\b|years?\b|stunden\b|ore\b|hours?\b)/iu';

	/** @return string[] sentences / lines */
	public static function sentences(string $text): array {
		$parts = preg_split('/(?<=[.!?;])\s+(?=[\p{Lu}\d"„(\-•*])|\R+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
		$out = [];
		foreach ($parts as $p) {
			$p = trim(preg_replace('/\s+/u', ' ', $p) ?? $p);
			if ($p !== '') {
				$out[] = $p;
			}
		}
		return $out;
	}

	private static function clip(string $s, int $max = 300): string {
		return mb_strlen($s) > $max ? rtrim(mb_substr($s, 0, $max - 1)) . '…' : $s;
	}

	/** @return array<int,array{text:string,date:?string}> */
	public static function decisions(string $text, int $limit = 25): array {
		$out = [];
		$seen = [];
		$last = null;
		foreach (self::sentences($text) as $s) {
			$d = Dates::find($s);
			if ($d !== null) {
				$last = $d;
			}
			$len = mb_strlen($s);
			if ($len < 25 || $len > 600 || str_contains($s, '?') || preg_match(self::DECISION, $s) !== 1) {
				continue;
			}
			$key = mb_strtolower(mb_substr($s, 0, 80));
			if (isset($seen[$key])) {
				continue;
			}
			$seen[$key] = true;
			$out[] = ['text' => self::clip($s), 'date' => $d ?? $last];
			if (count($out) >= $limit) {
				break;
			}
		}
		return $out;
	}

	/** Sentences that carry a date and a deadline/renewal marker. @return array<int,array{text:string,date:string}> */
	public static function deadlines(string $text, int $limit = 20): array {
		$out = [];
		$seen = [];
		foreach (self::sentences($text) as $s) {
			$len = mb_strlen($s);
			if ($len < 12 || $len > 500 || preg_match(self::DEADLINE, $s) !== 1) {
				continue;
			}
			foreach (Dates::all($s) as [$iso]) {
				$k = $iso . mb_substr($s, 0, 40);
				if (isset($seen[$k])) {
					continue;
				}
				$seen[$k] = true;
				$out[] = ['text' => self::clip($s), 'date' => $iso];
				if (count($out) >= $limit) {
					return $out;
				}
				break;
			}
		}
		return $out;
	}

	/** Labelled quantities. @return array<int,array{label:string,key:string,unit:string,value:float,text:string}> */
	public static function facts(string $text, int $limit = 40): array {
		$out = [];
		foreach (self::sentences($text) as $s) {
			if (mb_strlen($s) > 400 || preg_match_all(self::FACT, $s, $m, PREG_SET_ORDER) < 1) {
				continue;
			}
			foreach ($m as $x) {
				$uv = Amounts::withUnit($x[2], $x[3]);
				if ($uv === null) {
					continue;
				}
				$words = preg_split('/\s+/u', trim($x[1])) ?: [];
				while ($words !== [] && Tokenizer::isStop(Tokenizer::fold($words[0]))) {
					array_shift($words);
				}
				$x[1] = implode(' ', $words);
				$key = implode(' ', array_values(array_unique(Tokenizer::tokens($x[1]))));
				if ($key === '') {
					continue;
				}
				$out[] = ['label' => trim($x[1]), 'key' => substr($key, 0, 100), 'unit' => $uv[0], 'value' => $uv[1], 'text' => self::clip($s, 240)];
				if (count($out) >= $limit) {
					return $out;
				}
			}
		}
		return $out;
	}

	private const ROLE = 'ansprechpartner(?:in)?|ansprechperson|kontaktperson|kontakt|zuständig(?:e|er)?|verantwortlich(?:e|er)?|projektleiter(?:in)?|projektleitung|geschäftsführer(?:in)?|referente|responsabile|contatto|persona di riferimento|capo ?progetto|owner|contact|contact person|project lead|lead|manager|account manager';
	private const NAME = '\p{Lu}[\p{L}\'\-]+(?:\s\p{Lu}[\p{L}\'\-]+){1,2}';

	/** "Ansprechpartner Einkauf: Ben Keller" / "Ben Keller ist Ansprechpartner für Einkauf". @return array<int,array{name:string,role:string,text:string}> */
	public static function contacts(string $text, int $limit = 12): array {
		$out = [];
		$seen = [];
		foreach (self::sentences($text) as $s) {
			if (mb_strlen($s) > 400) {
				continue;
			}
			$hits = [];
			if (preg_match_all('/\b(' . self::ROLE . ')\b[^:.\n]{0,40}?(?::|\-|–|\bist\b|\bè\b|\bis\b)\s*(' . self::NAME . ')/iu', $s, $m, PREG_SET_ORDER)) {
				foreach ($m as $x) {
					$hits[] = [$x[2], $x[1]];
				}
			}
			if (preg_match_all('/(' . self::NAME . ')\s+(?:ist|è|is|als)\s+(?:der\s+|die\s+|il\s+|la\s+|the\s+)?(' . self::ROLE . ')\b/iu', $s, $m, PREG_SET_ORDER)) {
				foreach ($m as $x) {
					$hits[] = [$x[1], $x[2]];
				}
			}
			foreach ($hits as [$name, $role]) {
				$k = mb_strtolower($name . $role);
				if (!isset($seen[$k])) {
					$seen[$k] = true;
					$out[] = ['name' => trim($name), 'role' => mb_strtolower($role), 'text' => self::clip($s, 220)];
					if (count($out) >= $limit) {
						return $out;
					}
				}
			}
		}
		return $out;
	}
}
