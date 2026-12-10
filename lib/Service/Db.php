<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Service;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/** Thin helpers over the five tables. Every read that shows content to a user joins cb_access on that user. */
class Db {
	public function __construct(private IDBConnection $db) {
	}

	public function t(string $name): string {
		return $this->db->getQueryBuilder()->getTableName($name);
	}

	public function conn(): IDBConnection {
		return $this->db;
	}

	/** multi-row insert in chunks (the per-row query builder is far too slow for hundreds of terms per file) */
	public function bulk(string $table, array $cols, array $rows, int $chunk = 150): void {
		if ($rows === []) {
			return;
		}
		$tn = $this->t($table);
		$ph = '(' . implode(',', array_fill(0, count($cols), '?')) . ')';
		foreach (array_chunk($rows, $chunk) as $part) {
			$params = [];
			foreach ($part as $r) {
				foreach ($r as $v) {
					$params[] = $v;
				}
			}
			$this->db->executeStatement('INSERT INTO ' . $tn . ' (' . implode(',', $cols) . ') VALUES ' . implode(',', array_fill(0, count($part), $ph)), $params);
		}
	}

	/** @return array<int,array<string,mixed>> */
	public function select(IQueryBuilder $qb): array {
		$r = $qb->executeQuery();
		$rows = $r->fetchAll();
		$r->closeCursor();
		return $rows;
	}

	public function wipeFile(int $fileId): void {
		foreach (['cb_terms', 'cb_text', 'cb_facts', 'cb_docs'] as $t) {
			$qb = $this->db->getQueryBuilder();
			$qb->delete($t)->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))->executeStatement();
		}
	}

	/** Removes everything stored about these files (visibility rows of every user, text, terms, facts). Used when a file or folder is deleted. @param int[] $ids */
	public function forgetFiles(array $ids): void {
		foreach (array_chunk(array_values(array_unique(array_map('intval', $ids))), 500) as $part) {
			foreach (['cb_access', 'cb_terms', 'cb_text', 'cb_facts', 'cb_docs'] as $t) {
				$qb = $this->db->getQueryBuilder();
				$qb->delete($t)->where($qb->expr()->in('file_id', $qb->createNamedParameter($part, IQueryBuilder::PARAM_INT_ARRAY)))->executeStatement();
			}
		}
	}

	/** Removes everything stored for one user (visibility rows, then the content nobody can see any more). */
	public function forgetUser(string $uid): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete('cb_access')->where($qb->expr()->eq('uid', $qb->createNamedParameter($uid, IQueryBuilder::PARAM_STR)))->executeStatement();
		$this->collectGarbage();
	}

	/** drop content nobody can see any more */
	public function collectGarbage(): int {
		$a = $this->t('cb_access');
		$n = 0;
		foreach (['cb_terms', 'cb_text', 'cb_facts', 'cb_docs'] as $t) {
			$n += (int)$this->db->executeStatement('DELETE FROM ' . $this->t($t) . ' WHERE file_id NOT IN (SELECT file_id FROM ' . $a . ')');
		}
		return $n;
	}
}
