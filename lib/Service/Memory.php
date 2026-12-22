<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Service;

use OCA\CompanyBrain\Domain\Snippet;
use OCA\CompanyBrain\Domain\Tokenizer;
use OCP\DB\QueryBuilder\IQueryBuilder;

/** Decision timeline and upcoming deadlines found in the documents a user can see. */
class Memory {
	public function __construct(private Db $db, private Search $search) {
	}

	/** @return array<int,array<string,mixed>> */
	private function facts(string $uid, string $kind, ?string $owner = null, int $limit = 4000, ?array $files = null): array {
		if ($files !== null && count($files) > 500) {
			$out = [];
			foreach (array_chunk($files, 500) as $part) {
				$out = array_merge($out, $this->facts($uid, $kind, $owner, $limit, $part));
			}
			return $out;
		}
		$qb = $this->db->conn()->getQueryBuilder();
		$qb->select('f.file_id', 'f.fdate', 'f.body', 'd.name', 'd.mtime', 'd.owner')->from('cb_facts', 'f')
			->innerJoin('f', 'cb_docs', 'd', $qb->expr()->eq('d.file_id', 'f.file_id'))
			->innerJoin('f', 'cb_access', 'a', $qb->expr()->eq('a.file_id', 'f.file_id'))
			->where($qb->expr()->eq('a.uid', $qb->createNamedParameter($uid)))->andWhere($qb->expr()->eq('f.kind', $qb->createNamedParameter($kind)))->setMaxResults($limit);
		if ($owner !== null) {
			$qb->andWhere($qb->expr()->eq('d.owner', $qb->createNamedParameter($owner)));
		}
		if ($files !== null) {
			$qb->andWhere($qb->expr()->in('f.file_id', $qb->createNamedParameter($files, IQueryBuilder::PARAM_INT_ARRAY)));
		}
		$rows = $this->db->select($qb);
		$ok = $this->search->allowed($uid, array_map(static fn ($r) => (int)$r['file_id'], $rows)); // live check: the index may be stale
		return array_values(array_filter($rows, static fn ($r) => isset($ok[(int)$r['file_id']])));
	}

	/** @param int[]|null $files only decisions of these files, each from its first document @return array<int,array<string,mixed>> newest first */
	public function decisions(string $uid, string $query = '', ?string $owner = null, int $limit = 300, ?array $files = null): array {
		$terms = array_values(array_unique(Tokenizer::tokens($query)));
		$out = [];
		$seen = [];
		$rows = $this->facts($uid, 'decision', $owner, 4000, $files);
		$history = $files !== null; // for a history the first document that records a decision counts, everywhere else the newest
		usort($rows, static fn ($a, $b) => $history ? (int)$a['mtime'] <=> (int)$b['mtime'] : (int)$b['mtime'] <=> (int)$a['mtime']);
		foreach ($rows as $r) {
			$body = (string)$r['body'];
			if ($terms !== [] && count(array_intersect($terms, Tokenizer::tokens($body . ' ' . $r['name']))) < min(count($terms), 2)) {
				continue;
			}
			$known = $r['fdate'] !== null && $r['fdate'] !== '';
			$dk = ($known ? $r['fdate'] : '') . mb_strtolower(mb_substr($body, 0, 60));
			if (isset($seen[$dk]) && ($history || $seen[$dk] >= (int)$r['mtime'])) {
				continue; // the same sentence in a copy of the file: keep one document only
			}
			$seen[$dk] = (int)$r['mtime'];
			$out[] = [
				'date' => $known ? (string)$r['fdate'] : date('Y-m-d', (int)$r['mtime']), 'known' => $known, 'html' => Snippet::mark($body, $terms), 'text' => $body,
				'doc' => ['id' => (int)$r['file_id'], 'name' => (string)$r['name'], 'url' => $this->search->link((int)$r['file_id']), 'owner' => $r['owner'] !== '' ? $this->search->displayName((string)$r['owner']) : ''],
			];
		}
		usort($out, static fn ($a, $b) => strcmp($b['date'], $a['date']));
		return array_slice($out, 0, $limit);
	}

	/** @return array<int,array<string,mixed>> soonest first, from today to +$days */
	public function deadlines(string $uid, int $days = 180, ?string $owner = null): array {
		$from = date('Y-m-d');
		$to = date('Y-m-d', time() + $days * 86400);
		$out = [];
		$seen = [];
		foreach ($this->facts($uid, 'deadline', $owner) as $r) {
			$d = (string)$r['fdate'];
			if ($d < $from || $d > $to) {
				continue;
			}
			$k = $d . '|' . mb_strtolower(mb_substr((string)$r['body'], 0, 50));
			if (isset($seen[$k])) {
				continue;
			}
			$seen[$k] = true;
			$out[] = ['date' => $d, 'in' => (int)floor((strtotime($d) - strtotime($from)) / 86400), 'text' => self::label((string)$r['body'], (string)$r['name']),
				'doc' => ['id' => (int)$r['file_id'], 'name' => (string)$r['name'], 'url' => $this->search->link((int)$r['file_id']), 'owner' => $r['owner'] !== '' ? $this->search->displayName((string)$r['owner']) : '']];
		}
		usort($out, static fn ($a, $b) => strcmp($a['date'], $b['date']));
		return array_slice($out, 0, 200);
	}

	/** Drops note-app tags such as "[due:2026-12-19]"; when nothing readable is left, falls back to the file name. */
	public static function label(string $body, string $fileName): string {
		$t = trim((string)preg_replace('/\[[A-Za-z_]+:[^\]]*\]/u', ' ', $body));
		$t = trim((string)preg_replace('/\s+/u', ' ', $t));
		if (preg_match_all('/\p{L}/u', $t) < 3) {
			return trim((string)preg_replace('/\.[A-Za-z0-9]{1,5}$/', '', $fileName));
		}
		return $t;
	}
}
