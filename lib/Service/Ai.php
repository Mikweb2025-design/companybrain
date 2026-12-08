<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Service;

use OCA\CompanyBrain\AppInfo\Application;
use OCP\TaskProcessing\IManager;
use OCP\TaskProcessing\Task;

/** Optional: lets the Nextcloud AI provider phrase an answer from the sources already found. Nothing is sent anywhere except to the AI backend the admin configured in Nextcloud. */
class Ai {
	private const TYPE = 'core:text2text';

	public function __construct(private IManager $tasks) {
	}

	public function available(): bool {
		try {
			return isset($this->tasks->getAvailableTaskTypes()[self::TYPE]);
		} catch (\Throwable) {
			return false;
		}
	}

	/** @param array<int,array{n:int,name:string,text:string}> $sources */
	public function prompt(string $question, array $sources): string {
		$p = "You answer questions for a company, using ONLY the numbered sources below. Reply in the language of the question, in at most 5 sentences. Cite sources like [1] after each statement. If the sources do not contain the answer, say clearly that you cannot find it in the documents. Do not invent anything.\n\n";
		$budget = 7000;
		foreach ($sources as $s) {
			$t = mb_substr($s['text'], 0, min(1800, $budget));
			$budget -= mb_strlen($t);
			$p .= '[' . $s['n'] . '] ' . $s['name'] . "\n" . $t . "\n\n";
			if ($budget <= 0) {
				break;
			}
		}
		return $p . 'Question: ' . $question . "\nAnswer:";
	}

	public function schedule(string $uid, string $prompt): int {
		$task = new Task(self::TYPE, ['input' => $prompt], Application::APP_ID, $uid);
		$this->tasks->scheduleTask($task);
		return (int)$task->getId();
	}

	/** @return array{status:string,text:string} */
	public function result(string $uid, int $id): array {
		try {
			$t = $this->tasks->getUserTask($id, $uid);
		} catch (\Throwable) {
			return ['status' => 'failed', 'text' => ''];
		}
		return match ($t->getStatus()) {
			Task::STATUS_SUCCESSFUL => ['status' => 'done', 'text' => trim((string)($t->getOutput()['output'] ?? ''))],
			Task::STATUS_FAILED, Task::STATUS_CANCELLED => ['status' => 'failed', 'text' => ''],
			default => ['status' => 'running', 'text' => ''],
		};
	}
}
