<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Service;

use OCA\CompanyBrain\Domain\Top;

/** Data for the 3D galaxy: folders = constellations, documents = stars, shared rare terms = light between stars. */
class Galaxy {
	public function __construct(private Db $db, private Search $search) {
	}

	/** @return array<string,mixed> */
	public function build(string $uid, int $limit = 700): array {
		$qb = $this->db->conn()->getQueryBuilder();
		$qb->select('d.file_id', 'd.name', 'd.mtime', 'd.size', 'd.owner', 'd.top', 'd.mime', 'a.folder')->from('cb_docs', 'd')
			->innerJoin('d', 'cb_access', 'a', $qb->expr()->eq('a.file_id', 'd.file_id'))->where($qb->expr()->eq('a.uid', $qb->createNamedParameter($uid)))
			->orderBy('d.mtime', 'DESC')->setMaxResults($limit);
		$rows = $this->db->select($qb);
		$ok = $this->search->allowed($uid, array_map(static fn ($r) => (int)$r['file_id'], $rows)); // live check: the index may be stale
		$rows = array_values(array_filter($rows, static fn ($r) => isset($ok[(int)$r['file_id']])));
		$clusters = [];
		$owners = [];
		$nodes = [];
		$byTerm = [];
		foreach ($rows as $i => $r) {
			$f = (string)$r['folder'] !== '' ? (string)$r['folder'] : '·';
			$c = $clusters[$f] ??= count($clusters);
			$o = (string)$r['owner'];
			$oi = $o === '' ? -1 : ($owners[$o] ??= count($owners));
			$top = Top::stems((string)$r['top']);
			$nodes[] = [(int)$r['file_id'], (string)$r['name'], $c, (int)$r['mtime'], (int)$r['size'], $oi, Top::labels((string)$r['top'], 4), strtolower(pathinfo((string)$r['name'], PATHINFO_EXTENSION))];
			foreach ($top as $t) {
				$byTerm[$t][] = $i;
			}
		}
		$w = [];
		foreach ($byTerm as $list) {
			$c = count($list);
			if ($c < 2 || $c > 14) {
				continue;
			}
			for ($x = 0; $x < $c; $x++) {
				for ($y = $x + 1; $y < $c; $y++) {
					$k = $list[$x] * 100000 + $list[$y];
					$w[$k] = ($w[$k] ?? 0) + 1;
				}
			}
		}
		arsort($w);
		$deg = [];
		$edges = [];
		foreach ($w as $k => $weight) {
			if ($weight < 2 || count($edges) >= 1800) {
				break;
			}
			$a = intdiv($k, 100000);
			$b = $k % 100000;
			if (($deg[$a] ?? 0) >= 4 || ($deg[$b] ?? 0) >= 4) {
				continue;
			}
			$deg[$a] = ($deg[$a] ?? 0) + 1;
			$deg[$b] = ($deg[$b] ?? 0) + 1;
			$edges[] = [$a, $b, $weight];
		}
		$ownerNames = [];
		foreach ($owners as $o => $i) {
			$ownerNames[$i] = $this->search->displayName($o);
		}
		$cl = [];
		foreach ($clusters as $name => $i) {
			$cl[$i] = ['name' => $name, 'n' => 0];
		}
		foreach ($nodes as $n) {
			$cl[$n[2]]['n']++;
		}
		return ['nodes' => $nodes, 'edges' => $edges, 'clusters' => array_values($cl), 'owners' => array_values($ownerNames), 'now' => time()];
	}
}
