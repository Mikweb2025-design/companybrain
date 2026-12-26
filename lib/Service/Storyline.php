<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Service;

use OCA\CompanyBrain\Domain\Extractor;
use OCA\CompanyBrain\Domain\Storyline as Story;
use OCA\CompanyBrain\Domain\Top;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDateTimeZone;

/**
 * "Storyline": how the knowledge about a topic evolved. Built on every call from the documents the user may open at this moment
 * (Service/Visibility through Search::allowed); nothing is stored. Decisions come from Memory, exports go through Handover.
 */
class Storyline {
	public const DOC_LIMIT = 300;
	private const BODY_CHARS = 60000;
	private const BUDGET = 12.0; // seconds of text analysis
	private const NAME = '/^\p{Lu}[\p{L}\'\-]+(?:\s\p{Lu}[\p{L}\'\-]+){1,2}$/u';

	public function __construct(protected Db $db, protected Search $search, protected Memory $memory, protected Handover $files, protected IDateTimeZone $zone) {
	}

	/** @return array<string,mixed> */
	public function build(string $uid, string $q): array {
		$q = trim((string)preg_replace('/\s+/u', ' ', mb_substr($q, 0, 120)));
		$topic = Story::topic($q);
		$today = $this->day(time());
		$out = ['q' => $q, 'terms' => $topic, 'empty' => true, 'today' => $today, 'docs' => [], 'decisions' => [], 'threads' => [], 'singles' => [], 'people' => [], 'quiet' => [],
			'notes' => ['total' => 0, 'truncated' => false, 'ambiguous' => 0, 'copies' => 0]];
		if ($topic === []) {
			return $out;
		}
		$ids = $this->matching($uid, $topic);
		// live check BEFORE anything is read or counted: the index may be stale
		$ok = $this->search->allowed($uid, $ids);
		$ids = array_values(array_filter($ids, static fn ($id) => isset($ok[$id])));
		$out['notes']['total'] = count($ids);
		$out['notes']['truncated'] = count($ids) > self::DOC_LIMIT;
		$ids = array_slice($ids, 0, self::DOC_LIMIT);

		$t0 = microtime(true);
		$docs = [];
		$byHash = [];
		$points = [];
		$marks = [];
		$about = [];
		$ambiguous = 0;
		foreach (array_chunk($ids, 40) as $part) {
			if (microtime(true) - $t0 > self::BUDGET) {
				$out['notes']['truncated'] = true;
				break;
			}
			$rows = $this->rows($part);
			$bodies = $this->bodies($part);
			foreach ($part as $id) {
				if (!isset($rows[$id])) {
					continue;
				}
				$r = $rows[$id];
				$name = (string)$r['name'];
				$body = mb_substr($bodies[$id] ?? '', 0, self::BODY_CHARS);
				if (Story::isExport($body)) {
					continue;
				}
				$p = Story::passages($topic, $name, $body);
				if (!$p['about'] && $p['sentences'] === []) {
					continue; // the words are in the document, but never together
				}
				$fileDay = min($today, $this->day((int)$r['mtime']));
				[$day, $src] = Story::docDate($name, $body, $fileDay, $today);
				$owner = (string)$r['owner'];
				$doc = ['id' => $id, 'name' => $name, 'url' => $this->search->link($id), 'day' => $day, 'src' => $src, 'changed' => $fileDay, 'about' => $p['about'], 'owner' => $owner,
					'ownerName' => $owner !== '' ? $this->search->displayName($owner) : '', 'copies' => 0, 'text' => Story::excerpt($p['sentences'], $topic),
					'words' => (int)preg_match_all('/[\p{L}\p{N}]+/u', $body)];
				$h = (string)$r['hash'];
				if ($h !== '' && isset($byHash[$h])) {
					// a copy of the same text saved later is not news: keep the earliest one
					$out['notes']['copies']++;
					$old = $byHash[$h];
					if ($docs[$old]['day'] <= $day) {
						$docs[$old]['copies']++;
						continue;
					}
					$doc['copies'] = $docs[$old]['copies'] + 1;
					unset($docs[$old], $about[$old]);
					$points = array_filter($points, static fn ($x) => $x['doc'] !== $old);
					$marks = array_filter($marks, static fn ($x) => $x['doc'] !== $old);
				}
				if ($h !== '') {
					$byHash[$h] = $id;
				}
				$docs[$id] = $doc;
				$about[$id] = $p['about'];
				foreach (Story::docValues($p['sentences'], $topic, $ambiguous) as $v) {
					$v['text'] = mb_strlen($v['text']) > 300 ? mb_substr($v['text'], 0, 299) . '…' : $v['text'];
					$points[] = $v + ['doc' => $id, 'day' => $day, 'src' => $src];
				}
				if ($owner !== '') {
					$marks[] = ['name' => $doc['ownerName'], 'uid' => $owner, 'role' => '', 'day' => $day, 'doc' => $id];
				}
				foreach (Extractor::contacts(implode("\n", $p['sentences']), 6) as $c) {
					if (preg_match(self::NAME, $c['name']) === 1) {
						$marks[] = ['name' => $c['name'], 'uid' => null, 'role' => $c['role'], 'day' => $day, 'doc' => $id];
					}
				}
			}
		}
		if ($docs === []) {
			return $out;
		}
		uasort($docs, static fn ($a, $b) => [$a['day'], $a['id']] <=> [$b['day'], $b['id']]);
		$t = Story::threads(array_values($points));
		$out['empty'] = false;
		$out['docs'] = array_values($docs);
		$out['threads'] = array_slice($t['threads'], 0, 12);
		$out['singles'] = array_slice($t['singles'], 0, 24);
		$out['decisions'] = $this->decisions($uid, $topic, $docs, $about);
		$out['people'] = Story::people(array_values($marks));
		$out['quiet'] = Story::quiet(array_column($out['docs'], 'day'), $today);
		$out['notes']['ambiguous'] = $ambiguous;
		return $out;
	}

	/** @return array<string,string>|null name, path and link of the written file */
	public function save(string $uid, string $q, string $lang, string $day = ''): ?array {
		$lang = in_array($lang, ['it', 'de', 'en'], true) ? $lang : 'en';
		$s = $this->build($uid, $q);
		if ($s['empty']) {
			return null;
		}
		$asOf = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $m) === 1 && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $day : null;
		$safe = trim((string)preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_substr($s['q'], 0, 60)), '-');
		$title = \OCA\CompanyBrain\Domain\StorylineText::L[$lang]['title'];
		return $this->files->saveMarkdown($uid, str_replace(' ', '-', $title) . '-' . $safe . '-' . ($asOf ?? $s['today']), Story::markdown($s, $lang, $asOf));
	}

	/**
	 * Words that come up in several documents over a longer time: good first topics.
	 * @return string[]
	 */
	public function topics(string $uid, int $max = 6): array {
		$rows = $this->recent($uid, 400);
		$ok = $this->search->allowed($uid, array_map(static fn ($r) => (int)$r['file_id'], $rows));
		$rows = array_filter($rows, static fn ($r) => isset($ok[(int)$r['file_id']]));
		return Story::suggest(array_values(array_map(static fn ($r) => ['name' => (string)$r['name'], 'mtime' => (int)$r['mtime'], 'labels' => Top::labels((string)$r['top'], 5)], $rows)), $max);
	}

	/** @param array<int,array<string,mixed>> $docs @param array<int,bool> $about @return array<int,array<string,mixed>> oldest first */
	private function decisions(string $uid, array $topic, array $docs, array $about): array {
		$out = [];
		foreach ($this->memory->decisions($uid, '', null, 600, array_keys($docs)) as $d) {
			$id = (int)$d['doc']['id'];
			if (!isset($docs[$id]) || (!$about[$id] && !Story::mentions($topic, (string)$d['text']))) {
				continue;
			}
			$doc = $docs[$id];
			// a date after the document was written belongs to the content ("delivery on ..."), not to the decision
			$dated = $d['known'] && $d['date'] <= $doc['day'];
			$out[] = ['day' => $dated ? (string)$d['date'] : $doc['day'], 'rec' => $doc['day'], 'src' => $dated ? 'text' : $doc['src'], 'text' => (string)$d['text'], 'doc' => $id];
		}
		usort($out, static fn ($a, $b) => [$a['day'], $a['doc'], $a['text']] <=> [$b['day'], $b['doc'], $b['text']]);
		return array_slice($out, -300);
	}

	private function day(int $ts): string {
		return (new \DateTimeImmutable('@' . $ts))->setTimezone($this->zone->getTimeZone())->format('Y-m-d');
	}

	/** @param string[] $topic @return int[] files of the index that contain enough of the topic words, best first */
	protected function matching(string $uid, array $topic): array {
		$qb = $this->db->conn()->getQueryBuilder();
		$qb->select('t.file_id', 't.term', 't.tf')->from('cb_terms', 't')->innerJoin('t', 'cb_access', 'a', $qb->expr()->eq('a.file_id', 't.file_id'))
			->where($qb->expr()->eq('a.uid', $qb->createNamedParameter($uid)))->andWhere($qb->expr()->in('t.term', $qb->createNamedParameter($topic, IQueryBuilder::PARAM_STR_ARRAY)))
			->orderBy('t.tf', 'DESC')->setMaxResults(20000);
		$hit = [];
		foreach ($this->db->select($qb) as $r) {
			$hit[(int)$r['file_id']][(string)$r['term']] = (int)$r['tf'];
		}
		$need = Story::need($topic);
		$hit = array_filter($hit, static fn ($t) => count($t) >= $need);
		uksort($hit, static fn ($a, $b) => [count($hit[$b]), min($hit[$b]), $a] <=> [count($hit[$a]), min($hit[$a]), $b]);
		return array_keys($hit);
	}

	/** @param int[] $ids @return array<int,array<string,mixed>> */
	protected function rows(array $ids): array {
		return $this->search->docs($ids);
	}

	/** @param int[] $ids @return array<int,string> */
	protected function bodies(array $ids): array {
		$qb = $this->db->conn()->getQueryBuilder();
		$out = [];
		foreach ($this->db->select($qb->select('file_id', 'body')->from('cb_text')->where($qb->expr()->in('file_id', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)))) as $r) {
			$out[(int)$r['file_id']] = (string)$r['body'];
		}
		return $out;
	}

	/** @return array<int,array<string,mixed>> */
	protected function recent(string $uid, int $limit): array {
		$qb = $this->db->conn()->getQueryBuilder();
		$qb->select('d.file_id', 'd.name', 'd.mtime', 'd.top')->from('cb_docs', 'd')->innerJoin('d', 'cb_access', 'a', $qb->expr()->eq('a.file_id', 'd.file_id'))
			->where($qb->expr()->eq('a.uid', $qb->createNamedParameter($uid)))->orderBy('d.mtime', 'DESC')->setMaxResults($limit);
		return $this->db->select($qb);
	}
}
