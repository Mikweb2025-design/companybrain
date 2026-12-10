<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Service;

use OCA\CompanyBrain\AppInfo\Application;
use OCA\CompanyBrain\Domain\Amounts;
use OCA\CompanyBrain\Domain\Conflicts;
use OCA\CompanyBrain\Domain\Top;
use OCP\IConfig;

/** Quality checks over the documents a user can see: possible contradictions, duplicates, documents that look out of date. */
class Checks {
	private const STALE_NAME = '/(preisliste|listino|prezzi|price ?list|tarif|richtlinie|policy|handbuch|manuale|anleitung|procedura|prozess|organigramm|organigramma|kontakt|contatti|angebot|offerta|konzept)/iu';

	public function __construct(private Db $db, private Search $search, private IConfig $config, private Settings $settings) {
	}

	/** @return string[] */
	public function dismissed(string $uid): array {
		$v = json_decode($this->config->getUserValue($uid, Application::APP_ID, 'dismissed', '[]'), true);
		return is_array($v) ? $v : [];
	}

	public function dismiss(string $uid, string $id): void {
		$d = $this->dismissed($uid);
		if (!in_array($id, $d, true)) {
			$d[] = $id;
			$this->config->setUserValue($uid, Application::APP_ID, 'dismissed', json_encode(array_slice($d, -500)));
		}
	}

	/** @return array<int,array<string,mixed>> visible docs */
	private function visible(string $uid): array {
		$qb = $this->db->conn()->getQueryBuilder();
		$qb->select('d.file_id', 'd.name', 'd.mtime', 'd.owner', 'd.hash', 'd.top', 'd.size')->from('cb_docs', 'd')
			->innerJoin('d', 'cb_access', 'a', $qb->expr()->eq('a.file_id', 'd.file_id'))->where($qb->expr()->eq('a.uid', $qb->createNamedParameter($uid)));
		$rows = $this->db->select($qb);
		$ok = $this->search->allowed($uid, array_map(static fn ($r) => (int)$r['file_id'], $rows)); // live check: the index may be stale
		$out = [];
		foreach ($rows as $r) {
			if (isset($ok[(int)$r['file_id']])) {
				$out[(int)$r['file_id']] = $r;
			}
		}
		return $out;
	}

	private function ref(array $d): array {
		return ['id' => (int)$d['file_id'], 'name' => (string)$d['name'], 'mtime' => (int)$d['mtime'], 'owner' => $d['owner'] !== '' ? $this->search->displayName((string)$d['owner']) : '', 'url' => $this->search->link((int)$d['file_id'])];
	}

	/** @return array{conflicts:array,duplicates:array,stale:array} */
	public function run(string $uid): array {
		$docs = $this->visible($uid);
		$skip = array_flip($this->dismissed($uid));
		$out = ['conflicts' => [], 'duplicates' => [], 'stale' => []];
		if ($docs === []) {
			return $out;
		}
		// contradictions
		$qb = $this->db->conn()->getQueryBuilder();
		$qb->select('f.file_id', 'f.label', 'f.unit', 'f.value', 'f.body')->from('cb_facts', 'f')
			->innerJoin('f', 'cb_access', 'a', $qb->expr()->eq('a.file_id', 'f.file_id'))->where($qb->expr()->eq('a.uid', $qb->createNamedParameter($uid)))
			->andWhere($qb->expr()->eq('f.kind', $qb->createNamedParameter('fact')));
		$facts = [];
		foreach ($this->db->select($qb) as $r) {
			[$label, $sentence] = array_pad(explode('|', (string)$r['body'], 2), 2, '');
			if (!isset($docs[(int)$r['file_id']])) {
				continue; // not (or no longer) visible to this user
			}
			$facts[] = ['file_id' => (int)$r['file_id'], 'key' => (string)$r['label'], 'unit' => (string)$r['unit'], 'value' => (float)$r['value'], 'text' => $sentence, 'label' => $label];
		}
		$top = [];
		foreach ($docs as $id => $d) {
			$top[$id] = Top::stems((string)$d['top']);
		}
		foreach (Conflicts::find($facts, $top) as $c) {
			$ids = array_map(static fn ($v) => $v['file_id'], $c['values']);
			sort($ids);
			$id = md5('c' . $c['label'] . $c['unit'] . implode(',', $ids));
			if (isset($skip[$id])) {
				continue;
			}
			$vals = [];
			foreach ($c['values'] as $v) {
				if (isset($docs[$v['file_id']])) {
					$vals[] = ['value' => Amounts::format($c['unit'], $v['value']), 'text' => $v['text'], 'doc' => $this->ref($docs[$v['file_id']])];
				}
			}
			if (count($vals) >= 2) {
				// newest document first: it is the one most likely to be right
				usort($vals, static fn ($a, $b) => $b['doc']['mtime'] <=> $a['doc']['mtime']);
				$out['conflicts'][] = ['id' => $id, 'label' => $c['label'], 'values' => array_slice($vals, 0, 6)];
			}
		}
		$out['conflicts'] = array_slice($out['conflicts'], 0, 60);
		// byte-wise identical text
		$byHash = [];
		foreach ($docs as $id => $d) {
			if ($d['hash'] !== '') {
				$byHash[$d['hash']][] = $id;
			}
		}
		foreach ($byHash as $h => $ids) {
			if (count($ids) < 2) {
				continue;
			}
			sort($ids);
			$id = md5('d' . implode(',', $ids));
			if (!isset($skip[$id])) {
				$out['duplicates'][] = ['id' => $id, 'docs' => array_map(fn ($i) => $this->ref($docs[$i]), array_slice($ids, 0, 8)), 'size' => (int)$docs[$ids[0]]['size']];
			}
		}
		usort($out['duplicates'], static fn ($a, $b) => $b['size'] * count($b['docs']) <=> $a['size'] * count($a['docs']));
		$out['duplicates'] = array_slice($out['duplicates'], 0, 60);
		// documents that are probably outdated: price lists, policies, manuals not touched for the configured age
		$months = (int)$this->settings->all()['stale_months'];
		$limit = time() - (int)($months * 2629800);
		foreach ($docs as $id => $d) {
			if ((int)$d['mtime'] < $limit && preg_match(self::STALE_NAME, (string)$d['name']) === 1) {
				$sid = md5('s' . $id);
				if (!isset($skip[$sid])) {
					$out['stale'][] = ['id' => $sid, 'doc' => $this->ref($d), 'months' => (int)floor((time() - (int)$d['mtime']) / 2629800)];
				}
			}
		}
		usort($out['stale'], static fn ($a, $b) => $b['months'] <=> $a['months']);
		$out['stale'] = array_slice($out['stale'], 0, 60);
		return $out;
	}
}
