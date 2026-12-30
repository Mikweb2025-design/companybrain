<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Service;

use OCA\CompanyBrain\Domain\LastExit as Exits;
use OCA\CompanyBrain\Domain\Storyline as Story;
use OCA\CompanyBrain\Domain\Tokenizer;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDateTimeZone;

/**
 * "Last Exit": every contract among the documents the user may open right now, with the last day to get out. Computed on every call:
 * the index only proposes files, each one is checked against the live file system before it is read. Nothing is stored.
 */
class LastExit {
	public const DOC_LIMIT = 800;
	private const BODY_CHARS = 60000;
	private const BUDGET = 12.0; // seconds of text analysis
	private const CUES = 'Kündigungsfrist Kündigung kündbar kündigen gekündigt Frist preavviso disdetta disdire recesso recedere notice termination terminate terminated cancel cancellation';

	public function __construct(protected Db $db, protected Search $search, protected Handover $files, protected IDateTimeZone $zone) {
	}

	/** @return array<string,mixed> */
	public function build(string $uid): array {
		$today = $this->today();
		$out = ['today' => $today, 'contracts' => [], 'incomplete' => [], 'notes' => ['read' => 0, 'ended' => 0, 'truncated' => false]];
		$ids = $this->candidates($uid);
		// live check BEFORE anything is read or counted: the index may be stale
		$ok = $this->search->allowed($uid, $ids);
		$ids = array_values(array_filter($ids, static fn ($id) => isset($ok[$id])));
		$out['notes']['truncated'] = count($ids) > self::DOC_LIMIT;
		$ids = array_slice($ids, 0, self::DOC_LIMIT);
		$t0 = microtime(true);
		$seen = [];
		$found = [];
		foreach (array_chunk($ids, 40) as $chunk) {
			if (microtime(true) - $t0 > self::BUDGET) {
				$out['notes']['truncated'] = true;
				break;
			}
			$rows = $this->rows($chunk);
			$bodies = $this->bodies($chunk);
			foreach ($chunk as $id) {
				$r = $rows[$id] ?? null;
				$body = mb_substr((string)($bodies[$id] ?? ''), 0, self::BODY_CHARS);
				if ($r === null || $body === '' || Story::isExport($body)) {
					continue;
				}
				$out['notes']['read']++;
				$hash = (string)$r['hash'];
				if ($hash !== '' && isset($seen[$hash])) {
					continue; // the same text saved twice is one contract
				}
				$seen[$hash] = true;
				$c = Exits::read((string)$r['name'], $body);
				if ($c === null) {
					continue;
				}
				$plan = Exits::plan($c, $today);
				if ($plan === null) {
					$out['notes']['ended']++;
					continue;
				}
				$owner = (string)$r['owner'];
				$found[] = $plan + $c + ['id' => $id, 'url' => $this->search->link($id), 'owner' => $owner, 'ownerName' => $owner !== '' ? $this->search->displayName($owner) : '',
					'termEnd' => $c['end'], 'weekend' => Exits::weekend($plan['deadline']), 'also' => []];
			}
		}
		$found = self::merge($found);
		foreach ($found as $x) {
			if ($x['state'] === 'open') {
				$out['incomplete'][] = $x;
			} else {
				$out['contracts'][] = $x;
			}
		}
		// open doors first by date, then closed windows, then "any time"
		$rank = static fn ($x) => [$x['days'] !== null ? 0 : ($x['state'] === 'passed' ? 1 : 2), $x['deadline'] ?? $x['end'], $x['name']];
		usort($out['contracts'], static fn ($a, $b) => $rank($a) <=> $rank($b));
		$out['contracts'] = array_slice($out['contracts'], 0, 100);
		$out['incomplete'] = array_slice($out['incomplete'], 0, 30);
		return $out;
	}

	/**
	 * Minutes or notes that repeat a contract's dates are the same door: merged when end, notice and renewal agree and the names share a word.
	 * @param array<int,array<string,mixed>> $list
	 * @return array<int,array<string,mixed>>
	 */
	public static function merge(array $list): array {
		$generic = array_flip(Tokenizer::tokens('Vertrag contract agreement contratto Protokoll minutes verbale Notiz note Entwurf draft Kopie copy copia final signed unterschrieben pdf docx txt'));
		$words = static fn ($n) => array_values(array_filter(Tokenizer::tokens((string)preg_replace('/\.[A-Za-z0-9]{2,5}$|\d+|[_\-]/u', ' ', $n)), static fn ($w) => !isset($generic[$w])));
		// the richest document leads (most evidence), ties: the older id
		usort($list, static fn ($a, $b) => [count($b['evidence']), $a['id']] <=> [count($a['evidence']), $b['id']]);
		$out = [];
		foreach ($list as $x) {
			foreach ($out as &$y) {
				if ($x['state'] !== 'open' && $x['state'] === $y['state'] && $x['deadline'] === $y['deadline'] && $x['end'] === $y['end'] && $x['notice'] === $y['notice']
					&& array_intersect($words($x['name']), $words($y['name'])) !== []) {
					$y['also'][] = ['name' => $x['name'], 'url' => $x['url']];
					unset($y);
					continue 2;
				}
			}
			unset($y);
			$out[] = $x;
		}
		return $out;
	}

	/**
	 * Writes a cancellation draft into the user's own Files. Everything in it is computed again here; from the client only the file id comes.
	 * @return array<string,string>|null
	 */
	public function letter(string $uid, int $fileId, string $lang): ?array {
		$lang = isset(Exits::L[$lang]) ? $lang : 'en';
		$r = $this->build($uid);
		foreach (array_merge($r['contracts'], $r['incomplete']) as $x) {
			if ($x['id'] === $fileId) {
				$safe = trim((string)preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_substr((string)preg_replace('/\.[A-Za-z0-9]{2,5}$/', '', $x['name']), 0, 60)), '-');
				return $this->files->saveMarkdown($uid, str_replace(' ', '-', Exits::L[$lang]['title']) . '-' . $safe . '-' . $r['today'], Exits::letter($x, $r['today'], $lang));
			}
		}
		return null;
	}

	protected function today(): string {
		return (new \DateTimeImmutable('now'))->setTimezone($this->zone->getTimeZone())->format('Y-m-d');
	}

	/** @return int[] files of this user's index that use a cancellation word, newest first */
	protected function candidates(string $uid): array {
		$terms = array_values(array_unique(Tokenizer::tokens(self::CUES)));
		$qb = $this->db->conn()->getQueryBuilder();
		$qb->selectDistinct('t.file_id')->addSelect('d.mtime')->from('cb_terms', 't')->innerJoin('t', 'cb_access', 'a', $qb->expr()->eq('a.file_id', 't.file_id'))
			->innerJoin('t', 'cb_docs', 'd', $qb->expr()->eq('d.file_id', 't.file_id'))
			->where($qb->expr()->eq('a.uid', $qb->createNamedParameter($uid)))->andWhere($qb->expr()->in('t.term', $qb->createNamedParameter($terms, IQueryBuilder::PARAM_STR_ARRAY)))
			->orderBy('d.mtime', 'DESC')->setMaxResults(3000);
		return array_map(static fn ($r) => (int)$r['file_id'], $this->db->select($qb));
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
}
