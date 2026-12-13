<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Service;

use OCA\CompanyBrain\Domain\Blackout as Model;
use OCA\CompanyBrain\Domain\Extractor;
use OCA\CompanyBrain\Domain\Tokenizer;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * "Blackout": what happens to the knowledge of the company if a person is gone tomorrow.
 *
 * Privacy rules (see docs/PRIVACY.md section 8):
 *  - everything is recomputed per request from the files the CURRENT user may open right now (Search::allowed = Visibility, never the index alone);
 *  - the only people shown are owners of those files, contact persons named inside them and (when the admin allows user enumeration) colleagues
 *    named in their text: the same people "Who knows" can show;
 *  - nothing is stored, cached across requests or logged; an unknown person and an invisible one give the same answer (null);
 *  - bounded work: at most DOC_LIMIT documents, text of the BODY_LIMIT newest, no pairwise comparison of documents.
 */
class Blackout {
	public const DOC_LIMIT = 2000;
	public const BODY_LIMIT = 600;
	public const BODY_CHARS = 30000;
	public const PEOPLE_MAX = 60;
	private const TOPIC_MAX = 25;

	/** @var array<string,array<string,mixed>> per-request memo (never persisted) */
	private array $memo = [];

	public function __construct(protected Db $db, protected Search $search, protected Settings $settings) {
	}

	public function enabled(): bool {
		return $this->settings->blackoutEnabled();
	}

	/** @return array<int,array<string,mixed>> index rows of the documents the index says $uid can see, newest first */
	protected function rows(string $uid, int $limit): array {
		$qb = $this->db->conn()->getQueryBuilder();
		$qb->select('d.file_id', 'd.name', 'd.mtime', 'd.owner', 'd.top', 'a.folder')->from('cb_docs', 'd')
			->innerJoin('d', 'cb_access', 'a', $qb->expr()->eq('a.file_id', 'd.file_id'))->where($qb->expr()->eq('a.uid', $qb->createNamedParameter($uid)))
			->orderBy('d.mtime', 'DESC')->setMaxResults($limit);
		return $this->db->select($qb);
	}

	/** @param int[] $ids @return array<int,string> file id => text (capped) */
	protected function bodies(array $ids): array {
		$out = [];
		foreach (array_chunk($ids, 200) as $part) {
			$qb = $this->db->conn()->getQueryBuilder();
			foreach ($this->db->select($qb->select('file_id', 'body')->from('cb_text')->where($qb->expr()->in('file_id', $qb->createNamedParameter($part, IQueryBuilder::PARAM_INT_ARRAY)))) as $r) {
				$out[(int)$r['file_id']] = mb_substr((string)$r['body'], 0, self::BODY_CHARS);
			}
		}
		return $out;
	}

	/** @param int[] $ids @return array<int,array<string,mixed>> */
	protected function facts(array $ids, string $kind): array {
		$out = [];
		foreach (array_chunk($ids, 200) as $part) {
			$qb = $this->db->conn()->getQueryBuilder();
			foreach ($this->db->select($qb->select('file_id', 'fdate', 'body')->from('cb_facts')->where($qb->expr()->eq('kind', $qb->createNamedParameter($kind)))
				->andWhere($qb->expr()->in('file_id', $qb->createNamedParameter($part, IQueryBuilder::PARAM_INT_ARRAY)))->setMaxResults(2000)) as $r) {
				$out[] = $r;
			}
		}
		return $out;
	}

	/** Capitalised 2 and 3 word windows of a text ("Anna Rossi", "Anna Maria Rossi"), folded for lookup. @return array<string,true> */
	private static function nameCandidates(string $text): array {
		$out = [];
		if (preg_match_all('/\p{Lu}[\p{L}\'\-]+(?:\s\p{Lu}[\p{L}\'\-]+){1,3}/u', $text, $m)) {
			foreach ($m[0] as $seq) {
				$w = preg_split('/\s+/u', $seq) ?: [];
				for ($i = 0; $i < count($w); $i++) {
					for ($len = 2; $len <= 3 && $i + $len <= count($w); $len++) {
						$out[Tokenizer::fold(implode(' ', array_slice($w, $i, $len)))] = true;
					}
				}
			}
		}
		return $out;
	}

	/**
	 * @return array{model:Model,docs:array<int,array<string,mixed>>,names:array<string,string>,truncated:bool}
	 */
	private function analyse(string $uid): array {
		if (isset($this->memo[$uid])) {
			return $this->memo[$uid];
		}
		$rows = $this->rows($uid, self::DOC_LIMIT + 1);
		$truncated = count($rows) > self::DOC_LIMIT;
		$rows = array_slice($rows, 0, self::DOC_LIMIT);
		$ok = $this->search->allowed($uid, array_map(static fn ($r) => (int)$r['file_id'], $rows)); // live check: the index may be stale
		$docs = [];
		foreach ($rows as $r) {
			$id = (int)$r['file_id'];
			if (isset($ok[$id])) {
				$docs[$id] = ['id' => $id, 'name' => (string)$r['name'], 'mtime' => (int)$r['mtime'], 'owner' => (string)$r['owner'], 'top' => (string)$r['top'], 'folder' => (string)($r['folder'] ?? '')];
			}
		}
		$names = []; // person key => display name
		$byName = []; // folded full name => person key (owners of visible files, plus accounts when the admin allows enumeration)
		$cover = [];
		foreach ($docs as $id => $d) {
			if ($d['owner'] !== '') {
				$names[$d['owner']] ??= $this->search->displayName($d['owner']);
				$cover[$id][$d['owner']] = Model::W_OWNER;
			}
		}
		foreach ($names as $k => $n) {
			$f = Tokenizer::fold(trim($n));
			if (str_contains($f, ' ') && mb_strlen($f) >= 5) {
				$byName[$f] = $k;
			}
		}
		foreach ($this->search->nameMap() as $f => $k) {
			$byName[$f] ??= $k;
		}
		$ids = array_keys($docs); // newest first
		if (count($ids) > self::BODY_LIMIT) {
			$truncated = true;
		}
		foreach ($this->bodies(array_slice($ids, 0, self::BODY_LIMIT)) as $id => $body) {
			if (!isset($docs[$id])) {
				continue;
			}
			foreach (Extractor::contacts($body, 6) as $c) {
				$f = Tokenizer::fold($c['name']);
				$k = $byName[$f] ?? 'n:' . substr(sha1($f), 0, 10);
				$names[$k] ??= isset($byName[$f]) ? $this->search->displayName($byName[$f]) : $c['name'];
				$cover[$id][$k] = max($cover[$id][$k] ?? 0, Model::W_REF);
			}
			foreach (array_keys(self::nameCandidates($body)) as $f) {
				if (isset($byName[$f])) {
					$k = $byName[$f];
					$names[$k] ??= $this->search->displayName($k);
					$cover[$id][$k] = max($cover[$id][$k] ?? 0, Model::W_MENTION);
				}
			}
		}
		return $this->memo[$uid] = ['model' => new Model($docs, $cover), 'docs' => $docs, 'names' => $names, 'truncated' => $truncated];
	}

	/** @return array<string,mixed> */
	public function people(string $uid): array {
		$a = $this->analyse($uid);
		/** @var Model $m */
		$m = $a['model'];
		$total = $m->docCount();
		$list = [];
		foreach ($m->people() as $k => $p) {
			if ($p['docs'] === 0 && $p['topics'] === 0) {
				continue;
			}
			$share = $total === 0 ? 0.0 : min(1.0, ($p['lost'] + 0.5 * $p['weak']) / $total);
			$list[] = ['id' => (string)$k, 'name' => $a['names'][$k] ?? (string)$k, 'docs' => $p['docs'], 'exclusive' => $p['exclusive'], 'exposure' => Model::exposure($share), 'topics' => $p['topics']];
		}
		usort($list, static fn ($x, $y) => [$y['exposure'], $y['docs'], $x['name']] <=> [$x['exposure'], $x['docs'], $y['name']]);
		return ['enabled' => true, 'people' => array_slice($list, 0, self::PEOPLE_MAX), 'totals' => ['docs' => $total, 'people' => count($list)], 'truncated' => $a['truncated'] || count($list) > self::PEOPLE_MAX];
	}

	/** @return array{id:int,name:string,path:string} */
	private function file(string $uid, array $docs, int $id): array {
		$n = $this->search->nodeFor($uid, $id);
		return ['id' => $id, 'name' => (string)($docs[$id]['name'] ?? ''), 'path' => $n !== null ? $this->search->relPath($uid, $n) : ''];
	}

	/** @param int[] $ids @return int[] newest first */
	private static function newest(array $docs, array $ids): array {
		usort($ids, static fn ($a, $b) => $docs[$b]['mtime'] <=> $docs[$a]['mtime']);
		return $ids;
	}

	/** The simulation, or null when $person is not one of the people $uid is allowed to see (same answer as for an unknown id). @return array<string,mixed>|null */
	public function simulate(string $uid, string $person): ?array {
		if ($person === '' || strlen($person) > 80) {
			return null;
		}
		$a = $this->analyse($uid);
		/** @var Model $m */
		$m = $a['model'];
		$all = $m->people();
		if (!isset($all[$person]) || ($all[$person]['docs'] === 0 && $all[$person]['topics'] === 0)) {
			return null;
		}
		$docs = $a['docs'];
		$s = $m->simulate($person);
		$orphaned = [];
		foreach (array_slice($s['orphaned'], 0, self::TOPIC_MAX) as $t) {
			$orphaned[] = ['topic' => $t['topic'], 'docs' => $t['docs'], 'lastTouched' => date('Y-m-d', $t['last']),
				'files' => array_map(fn ($i) => $this->file($uid, $docs, $i), array_slice(self::newest($docs, $t['docIds']), 0, 5))];
		}
		$thin = [];
		foreach (array_slice($s['thin'], 0, self::TOPIC_MAX) as $t) {
			$thin[] = ['topic' => $t['topic'], 'others' => [['id' => (string)$t['other'], 'name' => $a['names'][$t['other']] ?? (string)$t['other']]], 'docs' => $t['docs']];
		}
		$sole = array_slice(self::newest($docs, $s['sole']), 0, 400);
		$today = date('Y-m-d');
		$horizon = date('Y-m-d', time() + 365 * 86400);
		$deadlines = [];
		$seen = [];
		foreach ($this->facts($sole, 'deadline') as $r) {
			$d = (string)$r['fdate'];
			$id = (int)$r['file_id'];
			$k = $d . '|' . mb_strtolower(mb_substr((string)$r['body'], 0, 50));
			if ($d < $today || $d > $horizon || isset($seen[$k]) || !isset($docs[$id])) {
				continue;
			}
			$seen[$k] = true;
			$deadlines[] = ['title' => Memory::label((string)$r['body'], $docs[$id]['name']), 'date' => $d, 'file' => $this->file($uid, $docs, $id)];
		}
		usort($deadlines, static fn ($x, $y) => strcmp($x['date'], $y['date']));
		$deadlines = array_slice($deadlines, 0, 20);
		$decisions = [];
		$seen = [];
		foreach ($this->facts($sole, 'decision') as $r) {
			$id = (int)$r['file_id'];
			$d = (string)$r['fdate'] !== '' ? (string)$r['fdate'] : date('Y-m-d', $docs[$id]['mtime'] ?? 0);
			$k = $d . '|' . mb_strtolower(mb_substr((string)$r['body'], 0, 60));
			if (isset($seen[$k]) || !isset($docs[$id])) {
				continue;
			}
			$seen[$k] = true;
			$decisions[] = ['text' => (string)$r['body'], 'date' => $d, 'file' => $this->file($uid, $docs, $id)];
		}
		usort($decisions, static fn ($x, $y) => strcmp($y['date'], $x['date']));
		$decisions = array_slice($decisions, 0, 20);
		$succ = [];
		foreach (array_slice($s['successors'], 0, 5) as $x) {
			$succ[] = ['id' => (string)$x['id'], 'name' => $a['names'][$x['id']] ?? (string)$x['id'], 'covers' => $x['covers'], 'share' => $x['share']];
		}
		$share = round($s['share'], 2);
		return [
			'enabled' => true,
			'person' => ['id' => $person, 'name' => $a['names'][$person] ?? $person],
			'summary' => ['docsAffected' => count($s['docsAffected']), 'topicsOrphaned' => count($s['orphaned']), 'topicsThin' => count($s['thin']), 'deadlines' => count($deadlines), 'decisions' => count($decisions),
				'shareOfCompany' => $share, 'severity' => Model::severity($s['share'], count($s['orphaned']))],
			'orphaned' => $orphaned, 'thin' => $thin, 'deadlines' => $deadlines, 'decisions' => $decisions, 'successors' => $succ,
			'galaxy' => ['lost' => array_slice($s['lost'], 0, 1500), 'weakened' => array_slice($s['weakened'], 0, 1500)],
			'handoverAvailable' => $person === $uid,
		];
	}
}
