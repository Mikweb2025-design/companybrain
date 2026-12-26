<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Domain;

/**
 * "Crash Course": the shortest reading path into a topic. What there is to know = the values that apply today, announced changes,
 * open disagreements and proposals, and the recorded decisions. A greedy set cover picks, step by step, the document that adds the
 * most of it per minute of reading. Pure functions over a Storyline::build() result, so only documents the user may open get here.
 */
final class CrashCourse {
	public const WPM = 200;
	private const DECISIONS = 40;
	/** words of the saved reading plan */
	public const L = [
		'it' => ['title' => 'Corso lampo', 'made' => 'Creato da Company Brain il', 'check' => 'Percorso automatico tra i documenti che puoi aprire: controlla sempre le fonti.', 'sum' => '{n} documenti su {all}, circa {m} minuti, {p}% di quello che Company Brain riconosce su questo tema.', 'learn' => 'Impari', 'min' => 'min', 'careful' => 'Attenzione, cifra superata', 'today' => 'oggi', 'skip' => 'Da non leggere per primi: contengono cifre superate',
			'k_value' => 'Vale oggi', 'k_announced' => 'Annunciato dal', 'k_dispute' => 'In disaccordo', 'k_proposal' => 'Solo proposto', 'k_decision' => 'Decisione'],
		'de' => ['title' => 'Schnelleinstieg', 'made' => 'Erstellt von Company Brain am', 'check' => 'Automatischer Lesepfad durch die Dokumente, die du öffnen darfst: Prüfe immer die Quellen.', 'sum' => '{n} von {all} Dokumenten, etwa {m} Minuten, {p}% von dem, was Company Brain zu diesem Thema erkennt.', 'learn' => 'Du erfährst', 'min' => 'Min.', 'careful' => 'Vorsicht, überholter Wert', 'today' => 'heute', 'skip' => 'Nicht zuerst lesen: enthält überholte Werte',
			'k_value' => 'Gilt heute', 'k_announced' => 'Angekündigt ab', 'k_dispute' => 'Widerspruch', 'k_proposal' => 'Nur vorgeschlagen', 'k_decision' => 'Entscheidung'],
		'en' => ['title' => 'Crash Course', 'made' => 'Created by Company Brain on', 'check' => 'Automatic reading path through the documents you can open: always check the sources.', 'sum' => '{n} of {all} documents, about {m} minutes, {p}% of what Company Brain recognises on this topic.', 'learn' => 'You learn', 'min' => 'min', 'careful' => 'Careful, outdated figure', 'today' => 'today', 'skip' => 'Do not read these first: they state outdated figures',
			'k_value' => 'Applies today', 'k_announced' => 'Announced from', 'k_dispute' => 'Disagreement', 'k_proposal' => 'Only proposed', 'k_decision' => 'Decision'],
	];

	public static function minutes(int $words): int {
		return max(1, (int)ceil($words / self::WPM));
	}

	/**
	 * What there is to know about the topic.
	 * @param array<string,mixed> $s Storyline::build()
	 * @return array{items:array<int,array<string,mixed>>,stale:array<int,array<string,array<string,string>>>} items carry 'docs' => [docId => sentence]; stale: per document
	 */
	public static function items(array $s, string $lang): array {
		$today = (string)$s['today'];
		$items = [];
		$stale = [];
		foreach ([['threads', 4], ['singles', 2]] as [$key, $base]) {
			foreach ($s[$key] as $t) {
				$c = Ripple::current($t, $today);
				$now = $c['now'];
				if ($now === null) {
					continue;
				}
				$next = $c['next'];
				$fmt = static fn (array $p): string => Storyline::format($p, $t['per'], $lang);
				$tent = static fn (array $p): bool => in_array('tentative', $p['flags'], true);
				$holds = static function (array $ref) use ($t, $tent): array {
					$out = [];
					foreach ($t['points'] as $p) {
						if (!$tent($p) && Storyline::same($p, $ref)) {
							$out[$p['doc']] = $p['text'];
						}
					}
					return $out;
				};
				$item = static fn (string $kind, array $p, int $w, array $docs): array => ['kind' => $kind, 'label' => (string)$t['label'], 'value' => $fmt($p), 'from' => $p['at'], 'weight' => $w, 'docs' => $docs];
				// an appointment that is over is history, not something a newcomer has to know first
				$over = $now['kind'] === 'date' && gmdate('Y-m-d', (int)$now['value'] * 86400) < $today;
				if ($tent($now)) {
					$items[] = $item('proposal', $now, 1, [$now['doc'] => $now['text']]);
					continue;
				}
				$items[] = $item($now['at'] > $today ? 'announced' : 'value', $now, $over ? 1 : $base, $holds($now));
				if ($next !== null) {
					$items[] = $item('announced', $next, 3, $holds($next));
				}
				$other = null;
				$prop = null;
				foreach ($t['points'] as $p) {
					if (Storyline::same($p, $now) || ($next !== null && Storyline::same($p, $next))) {
						continue;
					}
					if ($tent($p)) {
						$prop = $p['day'] >= $now['day'] ? $p : $prop;
					} elseif ($p['at'] === $now['at']) {
						$other = $p;
					} elseif ($p['at'] < $now['at'] && !$over && $now['at'] <= $today) {
						$stale[$p['doc']][$t['id']] = ['label' => (string)$t['label'], 'was' => $fmt($p), 'now' => $fmt($now)];
					}
				}
				if ($other !== null) {
					$items[] = $item('dispute', $other, 3, $holds($other));
				}
				if ($prop !== null) {
					$items[] = $item('proposal', $prop, 1, [$prop['doc'] => $prop['text']]);
				}
			}
		}
		$old = gmdate('Y-m-d', (int)strtotime($today . ' 00:00:00 UTC') - 730 * 86400);
		// a sentence that states a value is already told (or deliberately left out, when outdated) by the values above
		$told = [];
		foreach (array_merge($s['threads'], $s['singles']) as $t) {
			foreach ($t['points'] as $p) {
				$told[$p['doc']][] = $p['text'];
			}
		}
		$news = array_filter(array_reverse($s['decisions']), static function (array $d) use ($told): bool {
			foreach ($told[$d['doc']] ?? [] as $x) {
				if (str_contains($x, $d['text']) || str_contains($d['text'], $x)) {
					return false;
				}
			}
			return true;
		});
		foreach (array_slice($news, 0, self::DECISIONS) as $d) {
			$text = mb_strlen($d['text']) > 240 ? mb_substr($d['text'], 0, 239) . '…' : $d['text'];
			$items[] = ['kind' => 'decision', 'label' => $text, 'value' => '', 'from' => $d['day'], 'weight' => $d['day'] >= $old ? 2 : 1, 'docs' => [$d['doc'] => $text]];
		}
		return ['items' => $items, 'stale' => $stale];
	}

	/**
	 * Greedy weighted set cover, gain per reading effort. Ties: shorter, then newer, then lower id.
	 * @param array<int,array{words:int,day:string}> $docs by id @param array<int,array<string,mixed>> $items
	 * @return array<int,array{id:int,learn:int[],has:int[]}>
	 */
	public static function path(array $docs, array $items): array {
		$has = [];
		foreach ($items as $i => $it) {
			foreach ($it['docs'] as $id => $_) {
				if (isset($docs[$id])) {
					$has[$id][] = $i;
				}
			}
		}
		$open = array_fill_keys(array_keys($items), true);
		$left = $has;
		$out = [];
		while ($left !== []) {
			$best = null;
			foreach ($left as $id => $list) {
				$gain = 0;
				foreach ($list as $i) {
					$gain += isset($open[$i]) ? $items[$i]['weight'] : 0;
				}
				if ($gain === 0) {
					unset($left[$id]);
					continue;
				}
				$m = self::minutes($docs[$id]['words']);
				$rank = [$gain / (1 + $m / 4), -$m, $docs[$id]['day'], -$id];
				if ($best === null || ($rank <=> $best[0]) > 0) {
					$best = [$rank, $id];
				}
			}
			if ($best === null) {
				break;
			}
			$id = $best[1];
			$learn = array_values(array_filter($has[$id], static fn ($i) => isset($open[$i])));
			usort($learn, static fn ($a, $b) => [$items[$b]['weight'], $a] <=> [$items[$a]['weight'], $b]);
			foreach ($learn as $i) {
				unset($open[$i]);
			}
			unset($left[$id]);
			$out[] = ['id' => $id, 'learn' => $learn, 'has' => $has[$id]];
		}
		return $out;
	}

	/**
	 * The whole course: the path, the comparison with "just read the newest files", the traps.
	 * @param array<string,mixed> $s Storyline::build()
	 * @return array<string,mixed>
	 */
	public static function build(array $s, string $lang): array {
		$docs = array_column($s['docs'], null, 'id');
		$f = self::items($s, $lang);
		$items = $f['items'];
		$total = array_sum(array_column($items, 'weight'));
		$out = ['q' => $s['q'], 'today' => $s['today'], 'empty' => $docs === [] || $total === 0, 'reason' => $docs === [] ? 'docs' : ($total === 0 ? 'facts' : ''),
			'docs' => [], 'items' => [], 'weight' => $total, 'steps' => [], 'newest' => [], 'skip' => [], 'people' => [], 'notes' => ['docs' => count($docs), 'minutes' => 0, 'truncated' => (bool)$s['notes']['truncated'], 'copies' => (int)$s['notes']['copies']]];
		foreach ($docs as $d) {
			$out['notes']['minutes'] += self::minutes($d['words']);
		}
		if ($out['empty']) {
			return $out;
		}
		foreach ($docs as $id => $d) {
			$out['docs'][] = ['id' => $id, 'name' => $d['name'], 'url' => $d['url'], 'day' => $d['day'], 'owner' => $d['ownerName'], 'min' => self::minutes($d['words'])];
		}
		$steps = self::path($docs, $items);
		foreach ($steps as $st) {
			$q = [];
			foreach ($st['has'] as $i) {
				$q[$i] = $items[$i]['docs'][$st['id']];
			}
			$out['steps'][] = $st + ['quotes' => (object)$q, 'stale' => array_values($f['stale'][$st['id']] ?? [])];
		}
		foreach ($items as $it) {
			unset($it['docs']);
			$out['items'][] = $it;
		}
		// the baseline: the same minutes spent on the newest files, newest first
		$by = $docs;
		uasort($by, static fn ($a, $b) => [$b['day'], $b['id']] <=> [$a['day'], $a['id']]);
		$seen = [];
		foreach ($by as $id => $d) {
			$gain = 0;
			foreach ($items as $i => $it) {
				if (isset($it['docs'][$id]) && !isset($seen[$i])) {
					$seen[$i] = true;
					$gain += $it['weight'];
				}
			}
			$out['newest'][] = [self::minutes($d['words']), $gain];
		}
		$in = array_column($steps, 'id', 'id');
		$skip = array_diff_key(array_intersect_key($f['stale'], $docs), $in);
		uksort($skip, static fn ($a, $b) => [count($skip[$b]), $docs[$b]['day'], $a] <=> [count($skip[$a]), $docs[$a]['day'], $b]);
		foreach (array_slice($skip, 0, 6, true) as $id => $list) {
			$out['skip'][] = ['id' => $id, 'stale' => array_values($list)];
		}
		foreach (array_slice($s['people'], 0, 4) as $p) {
			$out['people'][] = ['name' => $p['name'], 'uid' => $p['uid'], 'role' => $p['role'], 'docs' => $p['docs']];
		}
		return $out;
	}

	/**
	 * How many steps fit into a time budget (0 = all). At least one.
	 * @param int[] $minutes of the steps, in order
	 */
	public static function fit(array $minutes, int $budget): int {
		if ($budget <= 0) {
			return count($minutes);
		}
		$sum = 0;
		$n = 0;
		foreach ($minutes as $m) {
			if ($n > 0 && $sum + $m > $budget) {
				break;
			}
			$sum += $m;
			$n++;
		}
		return $n;
	}

	/** The reading plan as a Markdown checklist. @param array<string,mixed> $c result of build() @param int[] $done */
	public static function markdown(array $c, string $lang, int $budget = 0, array $done = []): string {
		$w = self::L[$lang] ?? self::L['en'];
		$e = static fn (string $x) => trim((string)preg_replace('/\s+/u', ' ', str_replace(['|', '[', ']', '<', '>', '`'], ['/', '⟦', '⟧', '‹', '›', '\''], $x)));
		$docs = array_column($c['docs'], null, 'id');
		$min = array_map(static fn ($s) => $docs[$s['id']]['min'], $c['steps']);
		$n = self::fit($min, $budget);
		$steps = array_slice($c['steps'], 0, $n);
		$got = 0;
		foreach ($steps as $s) {
			foreach ($s['learn'] as $i) {
				$got += $c['items'][$i]['weight'];
			}
		}
		$o = '# ' . $w['title'] . ': ' . $e((string)$c['q']) . "\n\n" . $w['made'] . ' ' . Storyline::day($c['today'], $lang) . '. ' . $w['check'] . "\n\n"
			. strtr($w['sum'], ['{n}' => (string)$n, '{all}' => (string)count($docs), '{m}' => (string)array_sum(array_slice($min, 0, $n)), '{p}' => (string)($c['weight'] > 0 ? (int)floor(100 * $got / $c['weight']) : 0)]) . "\n";
		foreach ($steps as $k => $s) {
			$d = $docs[$s['id']];
			$o .= "\n## " . ($k + 1) . '. ' . $e($d['name']) . "\n\n- [" . (in_array($s['id'], $done, true) ? 'x' : ' ') . '] [' . $e($d['name']) . '](' . $d['url'] . ') · ' . Storyline::day($d['day'], $lang) . ' · ' . $d['min'] . ' ' . $w['min'] . "\n";
			foreach ($s['learn'] as $i) {
				$it = $c['items'][$i];
				$head = $w['k_' . $it['kind']] . ($it['kind'] === 'announced' ? ' ' . Storyline::day($it['from'], $lang) : '');
				$o .= '- **' . $head . '**' . ($it['kind'] === 'decision' ? '' : ': ' . $e($it['label']) . ' ' . $it['value']) . "\n  > " . $e((string)((array)$s['quotes'])[$i]) . "\n";
			}
			foreach ($s['stale'] as $x) {
				$o .= '- ' . $w['careful'] . ': ' . $e($x['label']) . ' ' . $x['was'] . ' (' . $w['today'] . ' ' . $x['now'] . ")\n";
			}
		}
		if ($c['skip'] !== []) {
			$o .= "\n## " . $w['skip'] . "\n\n";
			foreach ($c['skip'] as $s) {
				$d = $docs[$s['id']];
				$o .= '- [' . $e($d['name']) . '](' . $d['url'] . '): ' . implode('; ', array_map(static fn ($x) => $e($x['label']) . ' ' . $x['was'] . ' (' . $w['today'] . ' ' . $x['now'] . ')', $s['stale'])) . "\n";
			}
		}
		return $o;
	}
}
