<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Service;

use OCA\CompanyBrain\Domain\CrashCourse as Course;

/**
 * "Crash Course": the reading path into a topic. It works on the Storyline of the topic, which checks every file against the live
 * file system before reading it. Computed on every call, nothing is stored.
 */
class CrashCourse {
	public function __construct(private Storyline $storyline, private Handover $files) {
	}

	/** @return array<string,mixed> */
	public function build(string $uid, string $q, string $lang = 'en'): array {
		return Course::build($this->storyline->build($uid, $q), isset(Course::L[$lang]) ? $lang : 'en');
	}

	/**
	 * Writes the plan into the user's own Files. Computed again here; from the client only the budget and the ticks come.
	 * @param int[] $done
	 * @return array<string,string>|null
	 */
	public function save(string $uid, string $q, string $lang, int $minutes, array $done): ?array {
		$lang = isset(Course::L[$lang]) ? $lang : 'en';
		$c = $this->build($uid, $q, $lang);
		if ($c['empty']) {
			return null;
		}
		$safe = trim((string)preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_substr($c['q'], 0, 60)), '-');
		return $this->files->saveMarkdown($uid, str_replace(' ', '-', Course::L[$lang]['title']) . '-' . $safe . '-' . $c['today'], Course::markdown($c, $lang, $minutes, array_map('intval', array_slice($done, 0, 300))));
	}
}
