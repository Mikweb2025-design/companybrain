<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Domain;

/**
 * "Blackout": who is the only (or almost only) carrier of the knowledge in a set of documents?
 * Pure computation over two arrays the caller has already restricted to what the current user may see; nothing here touches the database or the
 * file system and nothing is stored.
 *
 * Topics: documents are grouped by their rare shared terms (the same "top terms" the Galaxy uses): the term shared by most documents (2..14) forms a
 * topic of the documents not yet taken, and so on; a document with no shared term is a topic of its own.
 * Documents that share no rare term but sit in the same folder form a topic named after the folder.
 * Coverage: a person has a weight per document (3 owner, 2 named contact person, 1 only named in the text). A person covers a topic when the weights
 * over its documents add up to 2 or more (so a single passing mention never counts as knowledge).
 */
final class Blackout {
	public const W_OWNER = 3;
	public const W_REF = 2;
	public const W_MENTION = 1;
	public const COVER_MIN = 2;
	public const MAX_DF = 14;

	/** @var array<int,array{label:string,docs:int[],persons:array<string,int>}> */
	private array $topics = [];
	/** @var array<int,int> doc id => topic index */
	private array $topicOf = [];
	/** @var array<int,array<int,true>> topic => adjacent topics */
	private array $adj = [];
	/** @var array<int,array{id:int,name:string,mtime:int,owner:string,top:string,folder?:string}> */
	private array $docs = [];
	/** @var array<int,array<string,int>> */
	private array $cover = [];

	/**
	 * @param array<int,array{id:int,name:string,mtime:int,owner:string,top:string}> $docs keyed by file id
	 * @param array<int,array<string,int>> $cover file id => person key => weight
	 */
	public function __construct(array $docs, array $cover) {
		$this->docs = $docs;
		$this->cover = $cover;
		$this->build();
	}

	/** @return array<string,string> stem => surface */
	private static function pairs(string $top): array {
		$o = [];
		foreach ($top === '' ? [] : explode(',', $top) as $p) {
			$x = explode(':', $p, 2);
			if ($x[0] !== '' && strlen($x[0]) >= 4 && preg_match('/^\d+$/', $x[0]) !== 1) {
				$o[$x[0]] = $x[1] ?? $x[0];
			}
		}
		return $o;
	}

	private function build(): void {
		$byTerm = [];
		$surface = [];
		foreach ($this->docs as $id => $d) {
			foreach (self::pairs($d['top']) as $stem => $sur) {
				$byTerm[$stem][] = $id;
				$surface[$stem] ??= $sur;
			}
		}
		$groups = [];
		foreach ($byTerm as $stem => $list) {
			$c = count($list);
			if ($c >= 2 && $c <= self::MAX_DF) {
				$groups[$stem] = $list;
			}
		}
		uksort($groups, static fn ($a, $b) => [count($groups[$b]), $a] <=> [count($groups[$a]), $b]);
		foreach ($groups as $stem => $list) {
			$free = array_values(array_filter($list, fn ($i) => !isset($this->topicOf[$i])));
			if (count($free) < 2) {
				continue;
			}
			$this->addTopic($surface[$stem], $free);
		}
		// documents left over: the folder they sit in (as the asking user sees it) is the best remaining sign of a common subject
		$byFolder = [];
		foreach ($this->docs as $id => $d) {
			if (!isset($this->topicOf[$id]) && trim((string)($d['folder'] ?? ''), '/') !== '') {
				$byFolder[trim((string)$d['folder'], '/')][] = $id;
			}
		}
		ksort($byFolder);
		foreach ($byFolder as $folder => $list) {
			if (count($list) >= 2) {
				$this->addTopic(basename($folder), $list);
			}
		}
		foreach (array_keys($this->docs) as $id) {
			if (!isset($this->topicOf[$id])) {
				$labels = Top::labels($this->docs[$id]['top'], 1);
				$this->addTopic($labels[0] ?? preg_replace('/\.[A-Za-z0-9]{1,5}$/', '', $this->docs[$id]['name']), [$id]);
			}
		}
		foreach ($groups as $list) {
			$ts = [];
			foreach ($list as $i) {
				$ts[$this->topicOf[$i]] = true;
			}
			$ts = array_keys($ts);
			foreach ($ts as $a) {
				foreach ($ts as $b) {
					if ($a !== $b) {
						$this->adj[$a][$b] = true;
					}
				}
			}
		}
	}

	/** @param int[] $ids */
	private function addTopic(string $label, array $ids): void {
		$t = count($this->topics);
		$persons = [];
		foreach ($ids as $i) {
			$this->topicOf[$i] = $t;
			foreach ($this->cover[$i] ?? [] as $p => $w) {
				$persons[$p] = ($persons[$p] ?? 0) + $w;
			}
		}
		$this->topics[$t] = ['label' => $label, 'docs' => $ids, 'persons' => $persons];
	}

	/** @return string[] people who cover topic $t */
	private function carriers(int $t): array {
		return array_keys(array_filter($this->topics[$t]['persons'], static fn ($w) => $w >= self::COVER_MIN));
	}

	public function docCount(): int {
		return count($this->docs);
	}

	/** @return array<int,array{label:string,docs:int[],persons:array<string,int>}> */
	public function topics(): array {
		return $this->topics;
	}

	/** @return array<string,array{docs:int,topics:int,exclusive:int,lost:int,weak:int}> every person who owns/is named contact of a document or covers a topic */
	public function people(): array {
		$out = [];
		$blank = ['docs' => 0, 'topics' => 0, 'exclusive' => 0, 'lost' => 0, 'weak' => 0];
		foreach ($this->cover as $id => $ps) {
			if (!isset($this->docs[$id])) {
				continue;
			}
			foreach ($ps as $p => $w) {
				if ($w >= self::W_REF) {
					$out[$p] ??= $blank;
					$out[$p]['docs']++;
				}
			}
		}
		foreach ($this->topics as $t => $topic) {
			$c = $this->carriers($t);
			$n = count($c);
			foreach ($c as $p) {
				$out[$p] ??= $blank;
				$out[$p]['topics']++;
				if ($n === 1) {
					$out[$p]['exclusive']++;
					$out[$p]['lost'] += count($topic['docs']);
				} elseif ($n === 2) {
					$out[$p]['weak'] += count($topic['docs']);
				}
			}
		}
		return $out;
	}

	/** Share of the visible documents lost (orphaned topics) or weakened (half weight). */
	public function share(int $lost, int $weak): float {
		$n = $this->docCount();
		return $n === 0 ? 0.0 : min(1.0, ($lost + 0.5 * $weak) / $n);
	}

	public static function exposure(float $share): int {
		return max(0, min(100, (int)round(300 * $share)));
	}

	public static function severity(float $share, int $orphaned): string {
		if ($share >= 0.25 || $orphaned >= 10) {
			return 'critical';
		}
		if ($share >= 0.12 || $orphaned >= 5) {
			return 'high';
		}
		if ($share >= 0.04 || $orphaned >= 2) {
			return 'medium';
		}
		return 'low';
	}

	/**
	 * What happens when $p disappears.
	 * @return array{docsAffected:int[],orphaned:array<int,array<string,mixed>>,thin:array<int,array<string,mixed>>,sole:int[],successors:array<int,array{id:string,covers:int,direct:int,share:float}>,lost:int[],weakened:int[],share:float}
	 */
	public function simulate(string $p): array {
		$affected = [];
		$sole = [];
		foreach ($this->cover as $id => $ps) {
			if (!isset($this->docs[$id]) || ($ps[$p] ?? 0) < self::W_REF) {
				continue;
			}
			$affected[] = $id;
			$others = array_filter($ps, static fn ($w, $k) => $k !== $p && $w >= self::W_REF, ARRAY_FILTER_USE_BOTH);
			if (($ps[$p] ?? 0) >= self::W_OWNER || $others === []) {
				$sole[] = $id;
			}
		}
		$orphaned = [];
		$thin = [];
		$lost = [];
		$weak = [];
		$mine = [];
		foreach ($this->topics as $t => $topic) {
			$c = $this->carriers($t);
			if (!in_array($p, $c, true)) {
				continue;
			}
			$mine[] = $t;
			$last = 0;
			foreach ($topic['docs'] as $i) {
				$last = max($last, $this->docs[$i]['mtime']);
			}
			if (count($c) === 1) {
				$orphaned[] = ['topic' => $topic['label'], 'docIds' => $topic['docs'], 'docs' => count($topic['docs']), 'last' => $last];
				array_push($lost, ...$topic['docs']);
			} elseif (count($c) === 2) {
				$other = $c[0] === $p ? $c[1] : $c[0];
				$thin[] = ['topic' => $topic['label'], 'docIds' => $topic['docs'], 'docs' => count($topic['docs']), 'other' => $other, 'last' => $last];
				array_push($weak, ...$topic['docs']);
			}
		}
		$by = static fn ($a, $b) => [$b['docs'], $b['last'], $a['topic']] <=> [$a['docs'], $a['last'], $b['topic']];
		usort($orphaned, $by);
		usort($thin, $by);
		$succ = [];
		foreach ($mine as $t) {
			$seen = [];
			foreach ($this->carriers($t) as $q) {
				if ($q !== $p) {
					$seen[$q] = 2;
				}
			}
			foreach (array_keys($this->adj[$t] ?? []) as $a) {
				foreach ($this->carriers($a) as $q) {
					if ($q !== $p) {
						$seen[$q] ??= 1;
					}
				}
			}
			foreach ($seen as $q => $kind) {
				$succ[$q] ??= ['id' => $q, 'covers' => 0, 'direct' => 0, 'share' => 0.0];
				$succ[$q]['covers']++;
				if ($kind === 2) {
					$succ[$q]['direct']++;
				}
			}
		}
		foreach ($succ as &$s) {
			$s['share'] = round($s['covers'] / max(1, count($mine)), 2);
		}
		unset($s);
		$succ = array_values($succ);
		usort($succ, static fn ($a, $b) => [$b['covers'], $b['direct'], $a['id']] <=> [$a['covers'], $a['direct'], $b['id']]);
		return ['docsAffected' => $affected, 'orphaned' => $orphaned, 'thin' => $thin, 'sole' => $sole, 'successors' => $succ,
			'lost' => array_values(array_unique($lost)), 'weakened' => array_values(array_unique($weak)), 'share' => $this->share(count(array_unique($lost)), count(array_unique($weak)))];
	}
}
