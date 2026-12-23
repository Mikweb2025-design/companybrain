<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Service;

use OCA\CompanyBrain\Domain\Ripple as Wave;
use OCA\CompanyBrain\Domain\Storyline as Story;

/**
 * "Ripple": change one value of a topic and see every document that has to follow. Built on every call from the documents the user may
 * open at this moment (the same live check as the Storyline, before any text is read); nothing is stored and no file is touched.
 */
class Ripple extends Storyline {
	private const SECONDS = 12.0;
	private const MAX_DOCS = 200;

	/**
	 * @param string $pick id of one of the values found ("" = the first)
	 * @param string $to new value as typed ("" = the announced one, else the current one)
	 * @return array<string,mixed>
	 */
	public function wave(string $uid, string $q, string $pick = '', string $to = '', string $lang = 'en'): array {
		$lang = isset(Wave::L[$lang]) ? $lang : 'en';
		$q = trim((string)preg_replace('/\s+/u', ' ', mb_substr($q, 0, 120)));
		$topic = Story::topic($q);
		$today = (new \DateTimeImmutable('@' . time()))->setTimezone($this->zone->getTimeZone())->format('Y-m-d');
		$out = ['q' => $q, 'today' => $today, 'empty' => true, 'choices' => [], 'pick' => '', 'ripple' => null, 'notes' => ['total' => 0, 'truncated' => false]];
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
		$points = [];
		$skip = 0;
		foreach (array_chunk($ids, 40) as $part) {
			if (microtime(true) - $t0 > self::SECONDS) {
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
				$body = mb_substr($bodies[$id] ?? '', 0, 60000);
				if (Story::isExport($body)) {
					continue;
				}
				$p = Story::passages($topic, $name, $body);
				if (!$p['about'] && $p['sentences'] === []) {
					continue;
				}
				$fileDay = min($today, (new \DateTimeImmutable('@' . (int)$r['mtime']))->setTimezone($this->zone->getTimeZone())->format('Y-m-d'));
				[$day, $src] = Story::docDate($name, $body, $fileDay, $today);
				$docs[$id] = ['id' => $id, 'name' => $name, 'day' => $day, 'owner' => (string)$r['owner'], 'record' => Wave::isRecord($name, $body), 'sentences' => $p['sentences']];
				// every copy counts here: each of them has to be edited
				foreach (Story::docValues($p['sentences'], $topic, $skip) as $v) {
					$points[] = $v + ['doc' => $id, 'day' => $day, 'src' => $src];
				}
			}
		}
		$t = Story::threads($points);
		$threads = array_column(array_merge($t['threads'], $t['singles']), null, 'id');
		if ($threads === []) {
			return $out;
		}
		$n = static fn (array $x): int => count(array_unique(array_column($x['points'], 'doc')));
		uasort($threads, static fn ($a, $b) => [$n($b), $b['changes'], $a['label']] <=> [$n($a), $a['changes'], $b['label']]);
		$threads = array_slice($threads, 0, 24, true);
		foreach ($threads as $id => $x) {
			$c = Wave::current($x, $today);
			$out['choices'][] = ['id' => (string)$id, 'label' => $x['label'], 'current' => Story::format($c['now'], $x['per'], $lang), 'next' => $c['next'] === null ? null : Story::format($c['next'], $x['per'], $lang), 'docs' => $n($x)];
		}
		$out['empty'] = false;
		$pick = isset($threads[$pick]) ? $pick : (string)array_key_first($threads);
		$thread = $threads[$pick];
		$out['pick'] = $pick;
		$c = Wave::current($thread, $today);
		$now = $c['now'];
		$typed = trim($to) === '' ? null : Wave::parse(mb_substr($to, 0, 40), $now);
		$target = $typed ?? $c['next'] ?? $now;
		$fmt = static fn (array $v): string => Story::format($v, $thread['per'], $lang);
		$raw = static fn (array $v): string => $v['kind'] === 'date' ? gmdate('Y-m-d', (int)$v['value'] * 86400) : (string)(float)$v['shown'];

		$list = [];
		$counts = array_fill_keys(Wave::ORDER, 0);
		foreach ($docs as $id => $d) {
			$places = Wave::places($d['sentences'], $topic, $thread, $now, $target);
			if ($places === []) {
				continue;
			}
			$status = Wave::worst(array_column($places, 'status'), $d['record']);
			$counts[$status]++;
			$hits = [];
			foreach ($places as $p) {
				$s = $p['text'];
				$fig = substr($s, $p['pos'], $p['len']);
				$replace = $p['len'] > 0 && in_array($p['status'], ['change', 'stale', 'other'], true);
				$pre = $p['len'] > 0 ? substr($s, 0, $p['pos']) : $s;
				$post = $p['len'] > 0 ? substr($s, $p['pos'] + $p['len']) : '';
				// "45 €/t" in the text: the unit of reference stays where it is, only the figure is replaced
				$per = preg_match('/^\s*(?:\/|(?:pro|je|per|al|a|an)\s)/iu', $post) === 1 ? '' : $thread['per'];
				$hits[] = ['status' => $p['status'], 'pre' => mb_strlen($pre) > 160 ? '…' . mb_substr($pre, -159) : $pre, 'fig' => $fig, 'post' => mb_strlen($post) > 160 ? mb_substr($post, 0, 159) . '…' : $post,
					'to' => $replace ? Story::format($target, $per, $lang) : null];
			}
			usort($hits, static fn ($a, $b) => array_search($a['status'], Wave::ORDER, true) <=> array_search($b['status'], Wave::ORDER, true));
			$list[] = ['id' => $id, 'name' => $d['name'], 'url' => $this->search->link($id), 'day' => $d['day'], 'owner' => $d['owner'],
				'ownerName' => $d['owner'] !== '' ? $this->search->displayName($d['owner']) : '', 'status' => $status, 'hits' => $hits];
		}
		usort($list, static fn ($a, $b) => [array_search($a['status'], Wave::ORDER, true), $b['day'], $a['name'], $a['id']] <=> [array_search($b['status'], Wave::ORDER, true), $a['day'], $b['name'], $b['id']]);
		if (count($list) > self::MAX_DOCS) {
			$list = array_slice($list, 0, self::MAX_DOCS);
			$out['notes']['truncated'] = true;
		}
		$from = $docs[$now['doc']] ?? null;
		$out['ripple'] = [
			'label' => $thread['label'], 'kind' => $thread['kind'], 'unit' => $now['unit'], 'per' => $thread['per'],
			'current' => $fmt($now), 'currentRaw' => $raw($now), 'target' => $fmt($target), 'targetRaw' => $raw($target),
			'audit' => Story::same($now, $target), 'badValue' => trim($to) !== '' && $typed === null,
			'announced' => $c['next'] === null ? null : ['value' => $fmt($c['next']), 'raw' => $raw($c['next']), 'from' => $c['next']['at']],
			'source' => $from === null ? null : ['name' => $from['name'], 'url' => $this->search->link($now['doc']), 'day' => $now['at']],
			'counts' => $counts, 'docs' => $list,
		];
		return $out;
	}

	/**
	 * Writes the checklist into the user's own Files. Computed again here; from the client only the choice and the ticks come.
	 * @param int[] $done
	 * @return array<string,string>|null
	 */
	public function checklist(string $uid, string $q, string $pick, string $to, string $lang, array $done): ?array {
		$lang = isset(Wave::L[$lang]) ? $lang : 'en';
		$r = $this->wave($uid, $q, $pick, $to, $lang);
		if ($r['empty']) {
			return null;
		}
		$safe = trim((string)preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_substr($r['q'], 0, 60)), '-');
		return $this->files->saveMarkdown($uid, str_replace(' ', '-', Wave::L[$lang]['title']) . '-' . $safe . '-' . $r['today'], Wave::markdown($r, $lang, array_map('intval', array_slice($done, 0, self::MAX_DOCS))));
	}
}
