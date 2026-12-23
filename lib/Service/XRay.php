<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Service;

use OCA\CompanyBrain\Domain\Ripple as Wave;
use OCA\CompanyBrain\Domain\Storyline as Story;
use OCA\CompanyBrain\Domain\XRay as Scan;

/**
 * "X-Ray": hold a draft (pasted, or a file of the user) against the documents the user may open right now.
 * The draft is never stored and no file is changed.
 */
class XRay extends Storyline {
	private const SECONDS = 12.0;

	/**
	 * Files the user can pick: most recently changed first, live checked.
	 * @return array<int,array{id:int,name:string,day:string}>
	 */
	public function files(string $uid, string $q = '', int $max = 10): array {
		$q = mb_strtolower(trim(mb_substr($q, 0, 80)));
		$rows = $this->recent($uid, 3000);
		if ($q !== '') {
			$rows = array_filter($rows, static fn ($r) => str_contains(mb_strtolower((string)$r['name']), $q));
		}
		$rows = array_slice(array_values($rows), 0, $max * 5);
		$ok = $this->search->allowed($uid, array_map(static fn ($r) => (int)$r['file_id'], $rows));
		$out = [];
		foreach ($rows as $r) {
			if (isset($ok[(int)$r['file_id']]) && count($out) < $max) {
				$out[] = ['id' => (int)$r['file_id'], 'name' => (string)$r['name'], 'day' => $this->dayOf((int)$r['mtime'])];
			}
		}
		return $out;
	}

	/**
	 * @param int $file 0 = check $text; otherwise the indexed text of this file
	 * @param string $about topic chosen by the user ("" = found in the draft)
	 * @return array<string,mixed>|null null when the file may not be shown (or is not indexed)
	 */
	public function scan(string $uid, string $text, int $file = 0, string $about = '', string $lang = 'en'): ?array {
		$lang = isset(Wave::L[$lang]) ? $lang : 'en';
		$today = $this->dayOf(time());
		$doc = null;
		if ($file > 0) {
			if (!isset($this->search->allowed($uid, [$file])[$file])) {
				return null;
			}
			$row = $this->rows([$file])[$file] ?? null;
			$body = $this->bodies([$file])[$file] ?? null;
			if ($row === null || $body === null) {
				return null;
			}
			$doc = ['id' => $file, 'name' => (string)$row['name'], 'url' => $this->search->link($file)];
			$text = $body;
		}
		$cut = mb_strlen($text) > Scan::MAX_CHARS;
		$text = Scan::normalise($text);
		$about = trim((string)preg_replace('/\s+/u', ' ', mb_substr($about, 0, 80)));
		$out = ['today' => $today, 'file' => $doc, 'topic' => $about, 'topics' => [], 'state' => 'nofigures', 'segments' => [[$text, -1]], 'findings' => [], 'counts' => array_fill_keys(Scan::ORDER, 0),
			'notes' => ['docs' => 0, 'unchecked' => 0, 'truncated' => false, 'cut' => $cut]];
		if ($text === '' || !Scan::hasFigures($text)) {
			return $out;
		}
		$out['topics'] = $this->about($uid, $text, $file);
		$q = $about !== '' ? $about : ($out['topics'][0] ?? '');
		$topic = Story::topic($q);
		$out['topic'] = $q;
		$out['state'] = 'notopic';
		if ($topic === []) {
			return $out;
		}
		$ids = $this->matching($uid, $topic);
		// live check BEFORE anything is read or counted: the index may be stale
		$ok = $this->search->allowed($uid, $ids);
		$ids = array_values(array_filter($ids, static fn ($id) => isset($ok[$id]) && $id !== $file));
		$out['notes']['truncated'] = count($ids) > self::DOC_LIMIT;
		$ids = array_slice($ids, 0, self::DOC_LIMIT);

		$t0 = microtime(true);
		$names = [];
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
				// a saved copy of the draft must not confirm itself
				if (Story::isExport($body) || Scan::normalise($body) === $text) {
					continue;
				}
				$p = Story::passages($topic, $name, $body);
				if (!$p['about'] && $p['sentences'] === []) {
					continue;
				}
				[$day, $src] = Story::docDate($name, $body, min($today, $this->dayOf((int)$r['mtime'])), $today);
				$names[$id] = $name;
				foreach (Story::docValues($p['sentences'], $topic, $skip) as $v) {
					$points[] = $v + ['doc' => $id, 'day' => $day, 'src' => $src];
				}
			}
		}
		$out['notes']['docs'] = count($names);
		if ($names === []) {
			return $out;
		}
		$t = Story::threads($points);
		$res = Scan::check($text, $topic, array_merge($t['threads'], $t['singles']), $today);
		$out['state'] = 'ok';
		$out['notes']['unchecked'] = $res['unchecked'];

		$links = [];
		$source = function (?array $p, string $per) use (&$links, $names, $lang): ?array {
			if ($p === null) {
				return null;
			}
			$id = $p['doc'];
			return ['value' => Story::format($p, $per, $lang), 'name' => $names[$id] ?? '', 'url' => $links[$id] ??= $this->search->link($id), 'day' => $p['at'], 'text' => mb_strlen($p['text']) > 260 ? mb_substr($p['text'], 0, 259) . '…' : $p['text']];
		};
		$segments = [];
		$end = 0;
		foreach ($res['findings'] as $i => $f) {
			$thread = $f['thread'];
			$per = $thread['per'] ?? '';
			$truth = $source($f['truth'], $per);
			$was = $source($f['was'], $per);
			$fig = $f['len'] > 0 ? substr($f['sentence'], $f['pos'], $f['len']) : '';
			$fix = null;
			if ($f['len'] > 0 && $f['truth'] !== null && in_array($f['status'], ['old', 'wrong', 'early'], true)) {
				// "45 €/t" in the draft: the unit of reference stays where it is
				$post = substr($f['sentence'], $f['pos'] + $f['len']);
				$fix = Story::format($f['truth'], preg_match('/^\s*(?:\/|(?:pro|je|per|al|a|an)\s)/iu', $post) === 1 ? '' : ($f['v']['per'] !== '' ? $per : ''), $lang);
			}
			// how many documents say the value that applies
			$agree = 0;
			if ($thread !== null && $f['truth'] !== null) {
				$agree = count(array_unique(array_column(array_filter($thread['points'], static fn ($p) => !in_array('tentative', $p['flags'], true) && Story::same($p, $f['truth'])), 'doc')));
			}
			$out['findings'][] = ['status' => $f['status'], 'label' => $f['label'], 'fig' => $fig, 'sentence' => mb_strlen($f['sentence']) > 260 ? mb_substr($f['sentence'], 0, 259) . '…' : $f['sentence'],
				'truth' => $truth, 'was' => $was, 'next' => $source($f['next'], $per), 'agree' => $agree, 'fix' => $fix];
			$out['counts'][$f['status']]++;
		}
		// the draft cut into plain pieces and figures, in order
		$spots = array_filter($res['findings'], static fn ($f) => $f['at'] >= 0);
		uasort($spots, static fn ($a, $b) => $a['at'] <=> $b['at']);
		foreach ($spots as $i => $f) {
			if ($f['at'] < $end) {
				continue;
			}
			$segments[] = [substr($text, $end, $f['at'] - $end), -1];
			$segments[] = [substr($text, $f['at'], $f['len']), $i];
			$end = $f['at'] + $f['len'];
		}
		$segments[] = [substr($text, $end), -1];
		$out['segments'] = $segments;
		return $out;
	}

	/**
	 * What the draft is about: names in it that also name documents the user can open now. File names count more than mentions.
	 * @return string[] at most 4, best first
	 */
	private function about(string $uid, string $text, int $file): array {
		$names = Scan::names($text);
		if ($names === []) {
			return [];
		}
		$files = [];
		foreach ($this->recent($uid, 3000) as $r) {
			if ((int)$r['file_id'] !== $file) {
				$files[(int)$r['file_id']] = (string)preg_replace('/[._\-]+/', ' ', pathinfo((string)$r['name'], PATHINFO_FILENAME));
			}
		}
		$folded = array_map([\OCA\CompanyBrain\Domain\Tokenizer::class, 'tokens'], $files);
		$score = [];
		foreach ($names as $label => $written) {
			$t = Story::topic((string)$label);
			if ($t === []) {
				continue;
			}
			$hit = array_keys(array_filter($folded, static fn ($w) => count(array_intersect($t, $w)) === count($t)));
			if ($hit !== []) {
				$score[(string)$label] = ['ids' => $hit, 'w' => count($t), 'n' => $written];
			}
		}
		uasort($score, static fn ($a, $b) => [count($b['ids']) * $b['w'], $b['n']] <=> [count($a['ids']) * $a['w'], $a['n']]);
		$out = [];
		$used = [];
		foreach (array_slice($score, 0, 12, true) as $label => $s) {
			$words = explode(' ', (string)$label);
			if (array_intersect($words, $used) !== [] || $this->search->allowed($uid, array_slice($s['ids'], 0, 100)) === []) {
				continue;
			}
			$used = array_merge($used, $words);
			$out[] = (string)$label;
			if (count($out) >= 4) {
				break;
			}
		}
		return $out;
	}

	private function dayOf(int $ts): string {
		return (new \DateTimeImmutable('@' . $ts))->setTimezone($this->zone->getTimeZone())->format('Y-m-d');
	}
}
