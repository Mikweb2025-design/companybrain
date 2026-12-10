<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Listener;

use OCA\CompanyBrain\AppInfo\Application;
use OCA\CompanyBrain\Service\Db;
use OCA\CompanyBrain\Service\Indexer;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IConfig;
use OCP\User\Events\UserDeletedEvent;

/** A deleted user leaves nothing behind: visibility rows, index entries nobody can see any more, and the "indexed users" entry. @template-implements IEventListener<Event> */
class UserDeletedListener implements IEventListener {
	public function __construct(private Db $db, private Indexer $indexer, private IConfig $config) {
	}

	public function handle(Event $event): void {
		if (!$event instanceof UserDeletedEvent) {
			return;
		}
		$uid = $event->getUser()->getUID();
		$this->db->forgetUser($uid);
		$users = array_values(array_diff($this->indexer->activeUsers(), [$uid]));
		$this->config->setAppValue(Application::APP_ID, 'users', json_encode($users));
	}
}
