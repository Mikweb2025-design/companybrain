<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Service;

use OCA\CompanyBrain\Domain\Bm25;
use OCA\CompanyBrain\Domain\Extractor;
use OCA\CompanyBrain\Domain\Snippet;
use OCA\CompanyBrain\Domain\Tokenizer;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\IConfig;
use OCP\IURLGenerator;
use OCP\IUserManager;

/** Retrieval + "answer from sources". Never returns text of a file the user cannot open: access is joined in SQL and re-checked against the file system for every hit. */
class Search {
	/** @var array<string,string> */
	private array $names = [];

	public function __construct(private Db $db, private IRootFolder $root, private IURLGenerator $urls, private IUserManager $users, private Visibility $vis, private IConfig $config) {
	}

	public function displayName(string $uid): string {
		return $this->names[$uid] ??= ($this->users->get($uid)?->getDisplayName() ?: $uid);
	}

	public function link(int $fileId): string {
		return $this->urls->getAbsoluteURL('/index.php/f/' . $fileId);
	}

	/** The file as the user sees it, or null when the user may not (or may no longer) be shown it. See Visibility. */
	public function nodeFor(string $uid, int $fileId): ?Node {
		return $this->vis->node($uid, $fileId);
	}

	/** @param int[] $ids @return array<int,true> the ids the user may be shown right now */
	public function allowed(string $uid, array $ids): array {
		return $this->vis->allowed($uid, $ids);
	}

	public function relPath(string $uid, Node $n): string {
		try {
			return trim(dirname($this->root->getUserFolder($uid)->getRelativePath($n->getPath()) ?? ''), '/.');
		} catch (\Throwable) {
			return '';
		}
	}

	/** @return array{0:int,1:float} visible documents and their average length */
	public function corpus(string $uid): array {
		$qb = $this->db->conn()->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'n'))->addSelect($qb->createFunction('AVG(d.len) AS avg'))->from('cb_docs', 'd')
			->innerJoin('d', 'cb_access', 'a', $qb->expr()->eq('a.file_id', 'd.file_id'))->where($qb->expr()->eq('a.uid', $qb->createNamedParameter($uid)));
		$r = $this->db->select($qb)[0] ?? ['n' => 0, 'avg' => 0];
		return [(int)$r['n'], (float)$r['avg']];
	}

	/** @param string[] $terms @return array<int,float> fileId => score (user-visible files only) */
	public function rank(string $uid, array $terms): array {
		[$n, $avg] = $this->corpus($uid);
		if ($n === 0 || $terms === []) {
			return [];
		}
		$fetch = function (bool $prefix) use ($uid, $terms): array {
			$qb = $this->db->conn()->getQueryBuilder();
			$qb->select('t.file_id', 't.term', 't.tf')->from('cb_terms', 't')->innerJoin('t', 'cb_access', 'a', $qb->expr()->eq('a.file_id', 't.file_id'))
				->where($qb->expr()->eq('a.uid', $qb->createNamedParameter($uid)));
			if (!$prefix) {
				$qb->andWhere($qb->expr()->in('t.term', $qb->createNamedParameter($terms, IQueryBuilder::PARAM_STR_ARRAY)));
			} else {
				$conds = [];
				foreach ($terms as $t) {
					if (strlen($t) >= 4) {
						$conds[] = $qb->expr()->like('t.term', $qb->createNamedParameter($this->db->conn()->escapeLikeParameter(substr($t, 0, 5)) . '%'));
					}
				}
				if ($conds === []) {
					return [];
				}
				$qb->andWhere($qb->expr()->orX(...$conds));
			}
			return $this->db->select($qb);
		};
		$rows = $fetch(false);
		if ($rows === []) {
			$rows = $fetch(true);
		}
		if ($rows === []) {
			return [];
		}
		$ids = array_values(array_unique(array_map(static fn ($r) => (int)$r['file_id'], $rows)));
		$len = [];
		foreach (array_chunk($ids, 500) as $part) {
			$qb = $this->db->conn()->getQueryBuilder();
			foreach ($this->db->select($qb->select('file_id', 'len', 'mtime')->from('cb_docs')->where($qb->expr()->in('file_id', $qb->createNamedParameter($part, IQueryBuilder::PARAM_INT_ARRAY)))) as $r) {
				$len[(int)$r['file_id']] = [(int)$r['len'], (int)$r['mtime']];
			}
		}
		$triples = array_map(static fn ($r) => [(int)$r['file_id'], (string)$r['term'], (int)$r['tf']], $rows);
		$scores = Bm25::rank($terms, $triples, array_map(static fn ($x) => $x[0], $len), $n, $avg);
		$now = time();
		foreach ($scores as $f => $s) {
			$age = max(0, $now - ($len[$f][1] ?? $now)) / 86400;
			$scores[$f] = $s * (1 + 0.12 * max(0.0, 1 - $age / 730));
		}
		arsort($scores);
		return $scores;
	}

	/** @param int[] $ids @return array<int,array<string,mixed>> */
	public function docs(array $ids): array {
		if ($ids === []) {
			return [];
		}
		$qb = $this->db->conn()->getQueryBuilder();
		$out = [];
		foreach ($this->db->select($qb->select('*')->from('cb_docs')->where($qb->expr()->in('file_id', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)))) as $r) {
			$out[(int)$r['file_id']] = $r;
		}
		return $out;
	}

	public function body(int $fileId): string {
		$qb = $this->db->conn()->getQueryBuilder();
		return (string)($this->db->select($qb->select('body')->from('cb_text')->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT))))[0]['body'] ?? '');
	}

	/** @return array<string,mixed> */
	public function ask(string $uid, string $question, int $limit = 8): array {
		$terms = array_values(array_unique(Tokenizer::tokens($question)));
		$out = ['q' => $question, 'terms' => $terms, 'answer' => [], 'sources' => [], 'experts' => [], 'people' => [], 'decisions' => []];
		if ($terms === []) {
			return $out;
		}
		$scores = array_slice($this->rank($uid, $terms), 0, 40, true);
		if ($scores === []) {
			return $out;
		}
		$docs = $this->docs(array_keys($scores));
		$n = 0;
		$expert = [];
		$cand = [];
		foreach ($scores as $id => $score) {
			$node = $this->nodeFor($uid, $id);
			if ($node === null || !isset($docs[$id])) {
				continue; // not (or no longer) visible: never shown
			}
			$cand[] = $id;
			$d = $docs[$id];
			if ($d['owner'] !== '') {
				$expert[$d['owner']] = ($expert[$d['owner']] ?? 0) + $score;
			}
			if ($n >= $limit) {
				continue;
			}
			$passages = [];
			foreach (Snippet::best($this->body($id), $terms, 2) as $p) {
				$passages[] = ['html' => Snippet::mark($p['text'], $terms), 'terms' => $p['terms']];
			}
			$n++;
			$out['sources'][] = [
				'n' => $n, 'id' => $id, 'name' => (string)$d['name'], 'path' => $this->relPath($uid, $node), 'url' => $this->link($id), 'mtime' => (int)$d['mtime'],
				'owner' => (string)$d['owner'], 'ownerName' => $d['owner'] !== '' ? $this->displayName((string)$d['owner']) : '', 'score' => round($score, 2), 'passages' => $passages,
			];
		}
		// the answer: the best passage of each of the three best sources, with its citation number
		foreach (array_slice($out['sources'], 0, 3) as $s) {
			if ($s['passages'] !== []) {
				$out['answer'][] = ['n' => $s['n'], 'html' => $s['passages'][0]['html'], 'name' => $s['name'], 'mtime' => $s['mtime']];
			}
		}
		$tot = array_sum($expert) ?: 1.0;
		arsort($expert);
		foreach (array_slice($expert, 0, 4, true) as $o => $sc) {
			$out['experts'][] = ['uid' => $o, 'name' => $this->displayName($o), 'share' => round($sc / $tot, 3), 'docs' => count(array_filter($cand, static fn ($i) => ($docs[$i]['owner'] ?? '') === $o))];
		}
		$out['people'] = $this->people($out['sources'], $terms);
		$out['decisions'] = $this->relatedDecisions($uid, array_slice($cand, 0, 12), $terms, $docs);
		return $out;
	}

	/** @param int[] $fileIds @return array<int,array<string,mixed>> */
	private function relatedDecisions(string $uid, array $fileIds, array $terms, array $docs): array {
		if ($fileIds === []) {
			return [];
		}
		$qb = $this->db->conn()->getQueryBuilder();
		$rows = $this->db->select($qb->select('file_id', 'fdate', 'body')->from('cb_facts')->where($qb->expr()->eq('kind', $qb->createNamedParameter('decision')))
			->andWhere($qb->expr()->in('file_id', $qb->createNamedParameter($fileIds, IQueryBuilder::PARAM_INT_ARRAY))));
		$need = min(2, count($terms));
		$out = [];
		foreach ($rows as $r) {
			$hit = count(array_intersect($terms, Tokenizer::tokens((string)$r['body'])));
			if ($hit >= $need) {
				$d = $docs[(int)$r['file_id']] ?? [];
				$out[] = ['hit' => $hit, 'id' => (int)$r['file_id'], 'name' => (string)($d['name'] ?? ''), 'url' => $this->link((int)$r['file_id']), 'date' => $r['fdate'] ?: date('Y-m-d', (int)($d['mtime'] ?? 0)),
					'html' => Snippet::mark((string)$r['body'], $terms)];
			}
		}
		usort($out, static fn ($a, $b) => [$b['hit'], $b['date']] <=> [$a['hit'], $a['date']]);
		return array_slice($out, 0, 5);
	}

	/** @var array<string,string>|null folded display name => uid */
	private ?array $nameMap = null;

	/** @return array<string,string> folded full display name => uid; empty unless the admin allows account enumeration for everybody */
	public function nameMap(): array {
		if ($this->nameMap === null) {
			$this->nameMap = [];
			// matching a name in a text to a user id would let people enumerate accounts: only when the admin allows user enumeration for everybody
			$c = $this->config;
			if ($c->getAppValue('core', 'shareapi_allow_share_dialog_user_enumeration', 'yes') !== 'yes' || $c->getAppValue('core', 'shareapi_restrict_user_enumeration_to_group', 'no') === 'yes'
				|| $c->getAppValue('core', 'shareapi_restrict_user_enumeration_to_phonebook', 'no') === 'yes') {
				return $this->nameMap;
			}
			try {
				foreach ($this->users->searchDisplayName('', 3000) as $u) {
					$n = Tokenizer::fold(trim($u->getDisplayName()));
					if (str_contains($n, ' ') && mb_strlen($n) >= 5) {
						$this->nameMap[$n] = $u->getUID();
					}
				}
			} catch (\Throwable) {
			}
		}
		return $this->nameMap;
	}

	/**
	 * People the documents themselves point to: "contact person: X", and colleagues named in the matching passages.
	 * @param array<int,array<string,mixed>> $sources
	 * @return array<int,array<string,mixed>>
	 */
	private function people(array $sources, array $terms): array {
		$found = [];
		$map = $this->nameMap();
		foreach (array_slice($sources, 0, 4) as $s) {
			foreach (Extractor::contacts($this->body((int)$s['id'])) as $c) {
				$k = Tokenizer::fold($c['name']);
				$overlap = count(array_intersect($terms, Tokenizer::tokens($c['text'])));
				$f = &$found[$k];
				$f ??= ['name' => $c['name'], 'role' => $c['role'], 'uid' => $map[$k] ?? null, 'text' => $c['text'], 'doc' => ['name' => $s['name'], 'url' => $s['url']], 'score' => 0];
				$f['score'] += 2 + $overlap * 2 + (5 - (int)$s['n']) * 0.3;
				unset($f);
			}
			// named colleagues inside the best passages
			$plain = html_entity_decode(strip_tags(implode(' ', array_map(static fn ($p) => $p['html'], $s['passages']))));
			$foldedPlain = Tokenizer::fold($plain);
			foreach ($map as $n => $uid) {
				if (str_contains($foldedPlain, $n)) {
					$f = &$found[$n];
					$f ??= ['name' => $this->displayName($uid), 'role' => '', 'uid' => $uid, 'text' => '', 'doc' => ['name' => $s['name'], 'url' => $s['url']], 'score' => 0];
					$f['score'] += 1.5;
					unset($f);
				}
			}
		}
		uasort($found, static fn ($a, $b) => $b['score'] <=> $a['score']);
		return array_values(array_slice($found, 0, 5));
	}
}
