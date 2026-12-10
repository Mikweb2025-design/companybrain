<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Service;

use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;

/**
 * The single place that decides whether a user may be shown a file RIGHT NOW. The index only says "this user could open the file when it was
 * indexed"; every view asks this class again, against the live Nextcloud file system (shares, group membership, ACL, trash, moves are all
 * reflected immediately). A file is hidden when:
 *  - the user's own file tree no longer contains it, or it is not readable;
 *  - it, or a folder above it (in the user's tree or in the owner's tree), carries a ".nobrain" marker;
 *  - it comes from a share whose "download" attribute is off (the owner wants the content to stay unreadable outside the viewer);
 *  - it is encrypted at rest (indexing it would write its plain text into the database).
 */
class Visibility {
	public const MARKER = '.nobrain';
	private const MAX_CHECK = 5000;

	/** @var array<string,array<int,?File>> */
	private array $memo = [];
	/** @var array<string,bool> */
	private array $dirMarked = [];

	public function __construct(private IRootFolder $root) {
	}

	/** The file as $uid sees it, or null when it must not be shown. */
	public function node(string $uid, int $fileId): ?Node {
		if (array_key_exists($fileId, $this->memo[$uid] ?? [])) {
			return $this->memo[$uid][$fileId];
		}
		$out = null;
		try {
			foreach ($this->root->getUserFolder($uid)->getById($fileId) as $n) {
				if ($n instanceof File && $this->mayShow($n, $uid)) {
					$out = $n;
					break;
				}
			}
		} catch (\Throwable) {
			$out = null;
		}
		return $this->memo[$uid][$fileId] = $out;
	}

	/**
	 * @param int[] $ids
	 * @return array<int,true> the subset of $ids that $uid may be shown now
	 */
	public function allowed(string $uid, array $ids): array {
		$ok = [];
		foreach (array_slice(array_values(array_unique($ids)), 0, self::MAX_CHECK) as $id) {
			if ($this->node($uid, (int)$id) !== null) {
				$ok[(int)$id] = true;
			}
		}
		return $ok;
	}

	public function mayShow(File $n, string $uid): bool {
		try {
			if (!$n->isReadable() || $n->isEncrypted() || self::downloadDenied($n) || $this->marked($n, $uid)) {
				return false;
			}
		} catch (\Throwable) {
			return false;
		}
		return true;
	}

	/** True when a share with "allow download" switched off is the way this file reaches the user. */
	public static function downloadDenied(Node $n): bool {
		try {
			$shared = '\\OCA\\Files_Sharing\\SharedStorage';
			if (!class_exists($shared)) {
				return false;
			}
			$st = $n->getStorage();
			if (!$st->instanceOfStorage($shared)) {
				return false;
			}
			$attrs = $st->getShare()->getAttributes();
			return $attrs !== null && $attrs->getAttribute('permissions', 'download') === false;
		} catch (\Throwable) {
			return false;
		}
	}

	/** True when a ".nobrain" file sits in the folder of $n or above it, as seen by $uid or by the owner of the file. */
	public function marked(Node $n, string $uid): bool {
		$dir = $n instanceof Folder ? $n : $n->getParent();
		if ($this->chainMarked($dir, $uid)) {
			return true;
		}
		return $this->ownerMarked($n, $uid);
	}

	/** Same check in the tree of the owner, which has folders above a shared sub-folder that the recipient cannot see. */
	public function ownerMarked(Node $n, string $uid): bool {
		try {
			$owner = $n->getOwner()?->getUID() ?? '';
			if ($owner === '' || $owner === $uid) {
				return false;
			}
			foreach ($this->root->getUserFolder($owner)->getById($n->getId()) as $o) {
				$dir = $o instanceof Folder ? $o : $o->getParent();
				return $this->chainMarked($dir, '~' . $owner);
			}
		} catch (\Throwable) {
			return false;
		}
		return false;
	}

	private function chainMarked(Folder $dir, string $scope): bool {
		$trail = [];
		$hit = false;
		$cur = $dir;
		for ($i = 0; $i < 40; $i++) {
			$key = $scope . ':' . $cur->getId();
			if (isset($this->dirMarked[$key])) {
				$hit = $this->dirMarked[$key];
				break;
			}
			$trail[] = $key;
			if ($cur->nodeExists(self::MARKER)) {
				$hit = true;
				break;
			}
			if (count(explode('/', trim($cur->getPath(), '/'))) <= 2) {
				break; // reached the root of the user's files
			}
			$cur = $cur->getParent();
		}
		foreach ($trail as $k) {
			$this->dirMarked[$k] = $hit;
		}
		return $hit;
	}
}
