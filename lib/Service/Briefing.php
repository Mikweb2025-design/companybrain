<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Service;

use OCA\CompanyBrain\Domain\Briefing as BriefingDomain;

/** One-page meeting briefing for a topic or a person, from what the user may already open. */
class Briefing {
	public function __construct(private Memory $memory, private Checks $checks, private Search $search) {
	}

	/** @return array<string,mixed> */
	public function build(string $uid, string $q): array {
		$q = trim(mb_substr($q, 0, 200));
		$terms = BriefingDomain::terms($q);
		if ($terms === []) {
			return ['q' => $q, 'terms' => [], 'empty' => true,
				'decisions' => [], 'deadlines' => [], 'conflicts' => [], 'people' => [], 'experts' => [], 'sources' => [], 'markdown' => ''];
		}

		$ask = $this->search->ask($uid, $q, 6);
		$decisions = BriefingDomain::filter(
			$this->memory->decisions($uid, $q, null, 200),
			$terms,
			static fn (array $d): string => (string)$d['text'] . ' ' . (string)($d['doc']['name'] ?? ''),
			10
		);
		$deadlines = BriefingDomain::filter(
			$this->memory->deadlines($uid, 365),
			$terms,
			static fn (array $d): string => (string)$d['text'] . ' ' . (string)($d['doc']['name'] ?? ''),
			10
		);
		$checks = $this->checks->run($uid);
		$conflicts = BriefingDomain::filter(
			$checks['conflicts'] ?? [],
			$terms,
			static function (array $c): string {
				$text = (string)($c['label'] ?? '');
				foreach (($c['values'] ?? []) as $v) {
					$text .= ' ' . (string)($v['text'] ?? '') . ' ' . (string)($v['doc']['name'] ?? '');
				}
				return $text;
			},
			6
		);
		$sources = array_map(static fn (array $s): array => [
			'n' => (int)$s['n'], 'id' => (int)$s['id'], 'name' => (string)$s['name'],
			'path' => (string)($s['path'] ?? ''), 'url' => (string)$s['url'], 'mtime' => (int)$s['mtime'],
		], array_slice($ask['sources'] ?? [], 0, 6));

		$b = [
			'q' => $q,
			'terms' => $terms,
			'decisions' => $decisions,
			'deadlines' => $deadlines,
			'conflicts' => $conflicts,
			'people' => $ask['people'] ?? [],
			'experts' => $ask['experts'] ?? [],
			'sources' => $sources,
		];
		$b['summary'] = BriefingDomain::summary($b);
		$b['markdown'] = BriefingDomain::markdown($b, $q);
		return $b;
	}
}
