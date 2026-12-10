<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\BackgroundJob;

use OCA\CompanyBrain\AppInfo\Application;
use OCA\CompanyBrain\Service\Db;
use OCA\CompanyBrain\Service\Indexer;
use OCA\CompanyBrain\Service\Settings;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use OCP\IConfig;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/** Every N minutes (admin setting, default 20): keeps the index of the users who opened the app up to date (only changed files are read again). */
class IndexJob extends TimedJob {
	public function __construct(ITimeFactory $time, private Indexer $indexer, private LoggerInterface $logger, Settings $settings, private IUserManager $users, private Db $db, private IConfig $config) {
		parent::__construct($time);
		$this->setInterval((int)$settings->all()['interval_min'] * 60);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	protected function run($argument): void {
		$t0 = microtime(true);
		$gone = [];
		foreach ($this->indexer->activeUsers() as $uid) {
			$u = $this->users->get($uid);
			if ($u === null) {
				$this->db->forgetUser($uid); // an account that vanished without the delete event: drop what we hold
				$gone[] = $uid;
				continue;
			}
			if (!$u->isEnabled()) {
				continue;
			}
			if (microtime(true) - $t0 > 900) {
				break; // one run never takes more than ~15 minutes; the rest is picked up next time
			}
			try {
				$this->indexer->indexUser($uid, 150.0);
			} catch (\Throwable $e) {
				$this->logger->warning('companybrain: index of ' . $uid . ' failed: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			}
		}
		if ($gone !== []) {
			$this->config->setAppValue(Application::APP_ID, 'users', json_encode(array_values(array_diff($this->indexer->activeUsers(), $gone))));
		}
	}
}
