<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Domain;

/** Finds "possible contradictions": the same labelled quantity with different values in documents about the same topic. */
final class Conflicts {
	/**
	 * @param array<int,array{file_id:int,key:string,unit:string,value:float,text:string,label:string}> $facts
	 * @param array<int,string[]> $topTerms fileId => top terms (to decide whether two documents are about the same thing)
	 * @return array<int,array{label:string,unit:string,values:array<int,array{file_id:int,value:float,text:string}>}>
	 */
	public static function find(array $facts, array $topTerms, int $minShared = 2): array {
		$groups = [];
		foreach ($facts as $f) {
			$groups[$f['key'] . '|' . $f['unit']][] = $f;
		}
		$out = [];
		foreach ($groups as $g) {
			$files = [];
			foreach ($g as $f) {
				$files[$f['file_id']][] = $f;
			}
			if (count($files) < 2) {
				continue;
			}
			$ids = array_keys($files);
			// keep only files that share a topic with at least one other file of the group
			$keep = [];
			foreach ($ids as $a) {
				foreach ($ids as $b) {
					if ($a < $b && count(array_intersect($topTerms[$a] ?? [], $topTerms[$b] ?? [])) >= $minShared) {
						$keep[$a] = $keep[$b] = true;
					}
				}
			}
			$vals = [];
			foreach (array_keys($keep) as $fid) {
				$vals[round($files[$fid][0]['value'], 2)][] = $files[$fid][0];
			}
			if (count($vals) < 2) {
				continue;
			}
			$row = ['label' => $g[0]['label'], 'unit' => $g[0]['unit'], 'values' => []];
			foreach ($vals as $v => $list) {
				foreach ($list as $f) {
					$row['values'][] = ['file_id' => $f['file_id'], 'value' => (float)$v, 'text' => $f['text']];
				}
			}
			$out[] = $row;
		}
		usort($out, static fn ($a, $b) => count($b['values']) <=> count($a['values']));
		return $out;
	}
}
