<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Domain;

/**
 * "Ripple": one quantity of a topic changes (price, notice period, delivery date ...) - which documents have to follow?
 * Pure functions over sentences the user may open (checked in the service). Nothing is rewritten: the app only shows where.
 */
final class Ripple {
	/** worst first: the status of a document is the worst of its places */
	public const ORDER = ['change', 'stale', 'other', 'check', 'proposal', 'record', 'ok'];
	/** words of the exported checklist */
	public const L = [
		'it' => ['title' => 'Effetto domino', 'made' => 'Creato da Company Brain il', 'check' => 'Elenco automatico dei documenti che puoi aprire: controlla ogni punto prima di modificare.', 'from' => 'da', 'to' => 'a', 'now' => 'valore attuale', 'none' => 'Niente trovato.',
			's_change' => 'Da modificare', 's_stale' => 'Cifra più vecchia', 's_other' => 'Valore diverso', 's_check' => 'Stessa cifra, da controllare', 's_proposal' => 'Proposta o stima', 's_record' => 'Verbali e ricevute: di norma non si modificano', 's_ok' => 'Già aggiornati', 'truncated' => 'Troppi documenti: sono stati letti solo i più pertinenti.'],
		'de' => ['title' => 'Dominoeffekt', 'made' => 'Erstellt von Company Brain am', 'check' => 'Automatische Liste aus den Dokumenten, die du öffnen darfst: Bitte jede Stelle vor dem Ändern prüfen.', 'from' => 'von', 'to' => 'auf', 'now' => 'aktueller Wert', 'none' => 'Nichts gefunden.',
			's_change' => 'Zu ändern', 's_stale' => 'Älterer Wert', 's_other' => 'Abweichender Wert', 's_check' => 'Gleiche Zahl, bitte prüfen', 's_proposal' => 'Vorschlag oder Schätzung', 's_record' => 'Protokolle und Belege: werden meist nicht geändert', 's_ok' => 'Schon aktuell', 'truncated' => 'Zu viele Dokumente: Nur die passendsten wurden gelesen.'],
		'en' => ['title' => 'Ripple effect', 'made' => 'Created by Company Brain on', 'check' => 'Automatic list from the documents you can open: check every place before you edit it.', 'from' => 'from', 'to' => 'to', 'now' => 'current value', 'none' => 'Nothing found.',
			's_change' => 'Has to change', 's_stale' => 'Older figure', 's_other' => 'Different value', 's_check' => 'Same figure, please check', 's_proposal' => 'Proposal or estimate', 's_record' => 'Minutes and receipts: usually not edited', 's_ok' => 'Already up to date', 'truncated' => 'Too many documents: only the most relevant ones were read.'],
	];
	/** documents that tell what happened on a day: they are not rewritten when a value changes */
	private const RECORD = '/(?<!\p{L})(?:protokoll\p{L}*|minutes|verbale|meeting|besprechung\p{L}*|riunione|call note|gesprächsnotiz|telefonnotiz|rechnung\p{L}*|invoices?|fattur[ae]|quittung\p{L}*|receipts?|ricevut[ae]|complaint|reklamation|reclamo|first contact)(?!\p{L})/iu';

	public static function isRecord(string $name, string $body): bool {
		$first = (string)strtok(ltrim($body, "\u{FEFF} \t\r\n#"), "\r\n");
		return preg_match(self::RECORD, str_replace(['_', '-', '.'], ' ', pathinfo($name, PATHINFO_FILENAME))) === 1
			|| (mb_strlen($first) <= 90 && preg_match(self::RECORD, $first) === 1);
	}

	/**
	 * The value of a thread today, and the one already announced for later.
	 * @param array<string,mixed> $thread a row of Storyline::threads()
	 * @return array{now:array<string,mixed>,next:?array<string,mixed>}
	 */
	public static function current(array $thread, string $today): array {
		$now = null;
		$next = null;
		$any = null;
		foreach ($thread['points'] as $p) {
			$any = $p;
			if (in_array('tentative', $p['flags'], true)) {
				continue;
			}
			if ($p['at'] <= $today) {
				$now = $p; // points are sorted by the day they apply from
			} elseif ($next === null) {
				$next = $p;
			}
		}
		$now ??= $next ?? $any;
		if ($next !== null && Storyline::same($next, $now)) {
			$next = null;
		}
		return ['now' => $now, 'next' => $next];
	}

	/**
	 * What the user typed as the new value, in the unit of the thread.
	 * @param array<string,mixed> $like the current point
	 * @return array{kind:string,unit:string,shown:float,value:float}|null
	 */
	public static function parse(string $input, array $like): ?array {
		$input = trim($input);
		if ($like['kind'] === 'date') {
			$iso = Dates::find($input);
			if ($iso === null) {
				return null;
			}
			$n = (float)intdiv((int)strtotime($iso . ' 00:00:00 UTC'), 86400);
			return ['kind' => 'date', 'unit' => 'date', 'shown' => $n, 'value' => $n];
		}
		$v = Amounts::number((string)preg_replace('/(?:€|\$|£|%|eur|euro|usd|chf|gbp)/iu', '', $input));
		if ($v === null || $v > 1e12) {
			return null;
		}
		$u = (string)$like['unit'];
		return ['kind' => (string)$like['kind'], 'unit' => $u, 'shown' => $v, 'value' => $u === 'month' ? $v * 30 : ($u === 'hour' ? $v / 24 : $v)];
	}

	/**
	 * The places of one document that state the quantity, or one of its figures.
	 * @param string[] $sentences @param string[] $topic
	 * @param array<string,mixed> $thread @param array<string,mixed> $now @param array<string,mixed> $target
	 * @return array<int,array{status:string,text:string,pos:int,len:int,v:array<string,mixed>}> pos/len in bytes, len 0 = place not found
	 */
	public static function places(array $sentences, array $topic, array $thread, array $now, array $target, int $max = 6): array {
		$moves = !Storyline::same($now, $target);
		$old = [];
		foreach ($thread['points'] as $p) {
			if (!in_array('tentative', $p['flags'], true) && !Storyline::same($p, $now) && !Storyline::same($p, $target)) {
				$old[] = $p;
			}
		}
		$is = static function (array $f, array $set): bool {
			foreach ($set as $o) {
				if ($f['kind'] === $o['kind'] && ($f['kind'] !== 'cur' || $f['unit'] === $o['unit']) && Storyline::same($f, $o)) {
					return true;
				}
			}
			return false;
		};
		$out = [];
		$seen = [];
		foreach ($sentences as $s) {
			if (count($out) >= $max) {
				break;
			}
			if (preg_match('/\d/', $s) !== 1 || mb_strlen($s) > 500 || isset($seen[$s])) {
				continue;
			}
			$seen[$s] = true;
			$skip = 0;
			$stated = [];
			foreach (Values::read($s, $topic, $skip) as $v) {
				$key = Storyline::key($v);
				if (substr(md5($key . '|' . $v['per']), 0, 10) === $thread['id'] || ($v['per'] === '' && substr(md5($key . '|' . $thread['per']), 0, 10) === $thread['id'])) {
					$stated[] = $v;
				}
			}
			$figs = $thread['kind'] === 'date' ? self::dateFigures($s) : Values::figures($s);
			if ($stated !== []) {
				$v = $stated[0];
				$status = match (true) {
					in_array('tentative', $v['flags'], true) => 'proposal', // asked or estimated is never "already done"
					Storyline::same($v, $target) => 'ok',
					Storyline::same($v, $now) => 'change',
					$is($v, $old) => 'stale',
					default => 'other',
				};
				[$pos, $len] = self::locate($figs, $v);
				$out[] = ['status' => $status, 'text' => $s, 'pos' => $pos, 'len' => $len, 'v' => $v];
				continue;
			}
			// the figure without its label ("we invoice 45 € per tonne"): only worth a look when it is one of the values that must not stay
			foreach ($figs as $f) {
				$hit = $moves && $is($f, [$now]) ? true : $is($f, $old);
				if (!$hit || ($f['kind'] === 'cur' && ($f['per'] ?? '') !== '' && $thread['per'] !== '' && $f['per'] !== $thread['per'])) {
					continue;
				}
				// a percentage or a time span without its word could mean anything: only money and dates are followed
				if ($f['kind'] !== 'cur' && $f['kind'] !== 'date') {
					continue;
				}
				$out[] = ['status' => 'check', 'text' => $s, 'pos' => $f['pos'], 'len' => $f['end'] - $f['pos'], 'v' => $f];
				break;
			}
		}
		return $out;
	}

	/** @return array<int,array<string,mixed>> */
	private static function dateFigures(string $s): array {
		$out = [];
		foreach (Dates::all($s) as [$iso, $off]) {
			if (preg_match('/^(?:\d{4}-\d{2}-\d{2}|\d{1,2}[.\/]\d{1,2}[.\/]\d{2,4}|\d{1,2}\.?\s+\p{L}{3,9}\.?,?\s+\d{4})/u', substr($s, $off), $m) !== 1) {
				continue;
			}
			$n = (float)intdiv((int)strtotime($iso . ' 00:00:00 UTC'), 86400);
			$out[] = ['kind' => 'date', 'unit' => 'date', 'shown' => $n, 'value' => $n, 'per' => '', 'pos' => $off, 'end' => $off + strlen($m[0])];
		}
		return $out;
	}

	/** @param array<int,array<string,mixed>> $figs @return array{0:int,1:int} the last figure with this value: "from 40 to 45" means the second one */
	private static function locate(array $figs, array $v): array {
		$at = [0, 0];
		foreach ($figs as $f) {
			if ($f['kind'] === $v['kind'] && ($f['kind'] !== 'cur' || $f['unit'] === $v['unit']) && Storyline::same($f, $v)) {
				$at = [(int)$f['pos'], (int)$f['end'] - (int)$f['pos']];
			}
		}
		return $at;
	}

	/** @param array<int,string> $states statuses of the places @return string status of the document */
	public static function worst(array $states, bool $record): string {
		foreach (self::ORDER as $o) {
			if (in_array($o, $states, true)) {
				return $record && in_array($o, ['change', 'stale', 'other', 'check'], true) ? 'record' : $o;
			}
		}
		return 'ok';
	}

	/** The checklist as Markdown; $done = ids the user ticked. @param array<string,mixed> $r result of the service @param int[] $done */
	public static function markdown(array $r, string $lang, array $done = []): string {
		$w = self::L[$lang] ?? self::L['en'];
		$e = static fn (string $x) => trim((string)preg_replace('/\s+/u', ' ', str_replace(['|', '[', ']', '<', '>', '`'], ['/', '⟦', '⟧', '‹', '›', '\''], $x)));
		$x = $r['ripple'];
		$o = '# ' . $w['title'] . ': ' . $e((string)$r['q']) . "\n\n" . $w['made'] . ' ' . Storyline::day($r['today'], $lang) . '. ' . $w['check'] . "\n\n";
		$o .= '**' . $e($x['label']) . '**: ' . ($x['audit'] ? $w['now'] . ' ' . $x['target'] : $w['from'] . ' ' . $x['current'] . ' ' . $w['to'] . ' ' . $x['target']) . "\n";
		foreach (self::ORDER as $st) {
			$docs = array_filter($x['docs'], static fn ($d) => $d['status'] === $st);
			if ($docs === []) {
				continue;
			}
			$o .= "\n## " . $w['s_' . $st] . "\n\n";
			foreach ($docs as $d) {
				$box = in_array($st, ['record', 'ok'], true) ? '- ' : (in_array($d['id'], $done, true) ? '- [x] ' : '- [ ] ');
				$o .= $box . '[' . $e($d['name']) . '](' . $d['url'] . ')' . ($d['ownerName'] !== '' ? ' · ' . $e($d['ownerName']) : '') . "\n";
				foreach ($d['hits'] as $h) {
					$o .= '  > ' . $e($h['pre'] . $h['fig'] . $h['post']) . "\n";
				}
			}
		}
		if ($x['docs'] === []) {
			$o .= "\n" . $w['none'] . "\n";
		}
		return $o . ($r['notes']['truncated'] ? "\n" . $w['truncated'] . "\n" : '');
	}
}
