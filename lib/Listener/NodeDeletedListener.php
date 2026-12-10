<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Listener;

use OCA\CompanyBrain\Service\Db;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\Events\Node\BeforeNodeDeletedEvent;
use OCP\Files\File;
use OCP\Files\Folder;

/**
 * A file (or every file in a folder) that is deleted or moved to the trash bin leaves the index at once: its text, terms and facts are removed
 * for every user. Restoring it from the trash makes the next indexing run read it again.
 * @template-implements IEventListener<Event>
 */
class NodeDeletedListener implements IEventListener {
	private const MAX = 5000;

	public function __construct(private Db $db) {
	}

	public function handle(Event $event): void {
		if (!$event instanceof BeforeNodeDeletedEvent) {
			return;
		}
		try {
			$ids = [];
			$this->collect($event->getNode(), $ids, 0);
			if ($ids !== []) {
				$this->db->forgetFiles($ids);
			}
		} catch (\Throwable) {
			// never block a deletion; the next index run and the live permission check clean up anyway
		}
	}

	/** @param int[] $ids */
	private function collect(\OCP\Files\Node $n, array &$ids, int $depth): void {
		if (count($ids) >= self::MAX || $depth > 20) {
			return;
		}
		if ($n instanceof File) {
			$ids[] = $n->getId();
		} elseif ($n instanceof Folder) {
			foreach ($n->getDirectoryListing() as $c) {
				$this->collect($c, $ids, $depth + 1);
			}
		}
	}
}
