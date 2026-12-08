<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\BackgroundJob;

use OCA\CompanyBrain\AppInfo\Application;
use OCA\CompanyBrain\Service\Indexer;
use OCA\CompanyBrain\Service\Settings;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/** Every N minutes (admin setting, default 20): keeps the index of the users who opened the app up to date (only changed files are read again). */
class IndexJob extends TimedJob {
	public function __construct(ITimeFactory $time, private Indexer $indexer, private LoggerInterface $logger, Settings $settings) {
		parent::__construct($time);
		$this->setInterval((int)$settings->all()['interval_min'] * 60);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	protected function run($argument): void {
		foreach ($this->indexer->activeUsers() as $uid) {
			try {
				$this->indexer->indexUser($uid, 150.0);
			} catch (\Throwable $e) {
				$this->logger->warning('companybrain: index of ' . $uid . ' failed: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			}
		}
	}
}
