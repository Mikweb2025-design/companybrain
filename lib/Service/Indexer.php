<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Service;

use OCA\CompanyBrain\AppInfo\Application;
use OCA\CompanyBrain\Domain\Extractor;
use OCA\CompanyBrain\Domain\Tokenizer;
use OCA\CompanyBrain\Domain\Storyline;
use OCA\CompanyBrain\Domain\Top;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IConfig;
use Psr\Log\LoggerInterface;

/** Builds the index of the files one user can open. Content is stored once per file; visibility per user lives in cb_access. */
class Indexer {
	/** bump when tokenizing/extraction changes: every file is read again once */
	private const VERSION = '5';
	/** upper bound of files read per user and run: protects memory and time on huge trees */
	private const MAX_FILES = 100000;

	public function __construct(private IRootFolder $root, private Db $db, private TextReader $reader, private IConfig $config, private LoggerInterface $logger, private Settings $settings, private Visibility $vis) {
	}

	private function stamp(File $n): string {
		return substr((string)$n->getEtag(), 0, 50) . '~' . self::VERSION . $this->settings->epoch();
	}

	/** @return string[] users who opened the app (only they are indexed) */
	public function activeUsers(): array {
		$v = json_decode($this->config->getAppValue(Application::APP_ID, 'users', '[]'), true);
		return is_array($v) ? array_values(array_filter($v, 'is_string')) : [];
	}

	public function activate(string $uid): void {
		$u = $this->activeUsers();
		if (!in_array($uid, $u, true)) {
			$u[] = $uid;
			$this->config->setAppValue(Application::APP_ID, 'users', json_encode($u));
		}
	}

	/** @return array{files:int,indexed:int,new:int,truncated:bool,seconds:float} */
	public function indexUser(string $uid, float $budget = 240.0): array {
		$t0 = microtime(true);
		$home = $this->root->getUserFolder($uid);
		$list = [];
		$this->uid = $uid;
		$this->walkCut = false;
		$this->walk($home, '', 0, $list, $t0, $budget);
		$seen = [];
		foreach ($list as [$node, $folder]) {
			$seen[$node->getId()] = $folder;
		}

		$existing = [];
		$qb = $this->db->conn()->getQueryBuilder();
		foreach ($this->db->select($qb->select('file_id', 'folder')->from('cb_access')->where($qb->expr()->eq('uid', $qb->createNamedParameter($uid)))) as $r) {
			$existing[(int)$r['file_id']] = (string)$r['folder'];
		}
		$docs = [];
		if ($seen !== []) {
			$qb = $this->db->conn()->getQueryBuilder();
			foreach ($this->db->select($qb->select('file_id', 'etag')->from('cb_docs')) as $r) {
				$docs[(int)$r['file_id']] = (string)$r['etag'];
			}
		}

		$truncated = false;
		$new = 0;
		foreach ($list as [$node, $folder]) {
			/** @var File $node */
			$id = $node->getId();
			if (isset($docs[$id]) && $docs[$id] === $this->stamp($node)) {
				continue;
			}
			if (microtime(true) - $t0 > $budget) {
				$truncated = true;
				break;
			}
			try {
				$this->indexFile($node, $folder);
				$docs[$id] = $this->stamp($node);
				$new++;
			} catch (\Throwable $e) {
				$this->logger->warning('companybrain: cannot index file ' . $id . ': ' . $e->getMessage(), ['app' => Application::APP_ID]);
			}
		}

		// visibility rows
		$add = [];
		foreach ($seen as $id => $folder) {
			if (!isset($existing[$id])) {
				$add[] = [$uid, $id, mb_substr($folder, 0, 190)];
			} elseif ($existing[$id] !== $folder) {
				$qb = $this->db->conn()->getQueryBuilder();
				$qb->update('cb_access')->set('folder', $qb->createNamedParameter(mb_substr($folder, 0, 190)))
					->where($qb->expr()->eq('uid', $qb->createNamedParameter($uid)))->andWhere($qb->expr()->eq('file_id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))->executeStatement();
			}
		}
		$this->db->bulk('cb_access', ['uid', 'file_id', 'folder'], $add);
		if (!$truncated && !$this->walkCut && microtime(true) - $t0 <= $budget) {
			foreach (array_chunk(array_diff(array_keys($existing), array_keys($seen)), 500) as $gone) {
				$qb = $this->db->conn()->getQueryBuilder();
				$qb->delete('cb_access')->where($qb->expr()->eq('uid', $qb->createNamedParameter($uid)))
					->andWhere($qb->expr()->in('file_id', $qb->createNamedParameter($gone, IQueryBuilder::PARAM_INT_ARRAY)))->executeStatement();
			}
			$this->db->collectGarbage();
		}
		$this->config->setUserValue($uid, Application::APP_ID, 'last_index', (string)time());
		return ['files' => count($seen), 'indexed' => count(array_intersect_key($seen, $docs)), 'new' => $new, 'truncated' => $truncated, 'seconds' => round(microtime(true) - $t0, 1)];
	}

	private string $uid = '';
	private bool $walkCut = false;
	/** @var array<string,mixed>|null */
	private ?array $cfgCache = null;
	/** @var string[] */
	private array $off = [];
	/** @var string[] */
	private array $skip = [];

	/** @return array<string,mixed> */
	private function cfg(): array {
		if ($this->cfgCache === null) {
			$this->cfgCache = $this->settings->all();
			$this->off = $this->settings->offTypes();
			$this->skip = $this->settings->excluded();
		}
		return $this->cfgCache;
	}

	private function isExcluded(string $folder): bool {
		$this->cfg();
		$f = mb_strtolower($folder);
		foreach ($this->skip as $pat) {
			if ($pat === $f || (str_contains($pat, '*') && fnmatch($pat, $f))) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Collects the files of the user's own tree that may be indexed. $checked = owner whose folders above $dir were already searched for ".nobrain".
	 * @param array<int,array{0:File,1:string}> $out
	 */
	private function walk(Folder $dir, string $top, int $depth, array &$out, float $t0, float $budget, string $checked = ''): void {
		if ($depth > 14) {
			return;
		}
		if (microtime(true) - $t0 > $budget || count($out) >= self::MAX_FILES) {
			$this->walkCut = true;
			return;
		}
		try {
			if ($dir->nodeExists(Visibility::MARKER)) {
				return;
			}
			$children = $dir->getDirectoryListing();
		} catch (\Throwable) {
			return;
		}
		foreach ($children as $n) {
			$name = $n->getName();
			if ($name === '' || $name[0] === '.') {
				continue;
			}
			try {
				$owner = '';
				if ($n instanceof Folder || $depth === 0) {
					$owner = $n->getOwner()?->getUID() ?? '';
				}
				$next = $checked;
				if ($owner !== '' && $owner !== $this->uid && $owner !== $checked) {
					// the first node of somebody else's tree: a ".nobrain" above it in the owner's tree excludes it too
					if ($this->vis->ownerMarked($n, $this->uid)) {
						continue;
					}
					$next = $owner;
				} elseif ($owner === $this->uid) {
					$next = '';
				}
			} catch (\Throwable) {
				continue;
			}
			if ($n instanceof Folder) {
				if ($this->isExcluded($name)) {
					continue;
				}
				$this->walk($n, $depth === 0 ? $name : $top, $depth + 1, $out, $t0, $budget, $next);
			} elseif ($n instanceof File) {
				try {
					$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
					$mb = (int)$this->cfg()['max_mb'];
					$cap = $mb > 0 ? $mb * 1048576 : $this->reader->maxBytes($name);
					if (!in_array($ext, $this->off, true) && $this->reader->supports($name, $n->getMimeType()) && $n->getSize() <= $cap
						&& !$n->isEncrypted() && !Visibility::downloadDenied($n)) {
						$out[] = [$n, $top];
					}
				} catch (\Throwable) {
				}
			}
		}
	}

	public function indexFile(File $node, string $folder): void {
		$id = $node->getId();
		$name = $node->getName();
		$text = $this->reader->read($node) ?? '';
		$stem = (string)preg_replace('/[._\-]+/', ' ', pathinfo($name, PATHINFO_FILENAME));
		$counts = Tokenizer::counts($text);
		$len = array_sum($counts);
		foreach (Tokenizer::counts($stem) as $t => $c) {
			$counts[$t] = ($counts[$t] ?? 0) + 6 * $c;
		}
		// no folder-path terms on purpose: the content is stored once for everybody who may open the file, and the folders above a
		// shared sub-folder (as the owner sees them) are not something the recipients may learn from the index
		arsort($counts);
		$counts = array_slice($counts, 0, 600, true);
		$surface = [];
		if (preg_match_all('/[\p{L}\p{N}]+/u', $stem . ' ' . mb_substr($text, 0, 60000), $wm)) {
			foreach ($wm[0] as $w) {
				$v = Tokenizer::variants($w);
				if ($v !== []) {
					$surface[$v[0]] ??= $w;
				}
			}
		}
		$top = [];
		foreach ($counts as $t => $c) {
			if (strlen((string)$t) >= 4 && !ctype_digit((string)$t)) {
				$top[$t] = $surface[$t] ?? (string)$t;
				if (count($top) >= 14) {
					break;
				}
			}
		}
		$norm = trim((string)preg_replace('/\s+/u', ' ', mb_strtolower(mb_substr($text, 0, 100000))));
		$hash = strlen($norm) >= 200 ? sha1($norm) : '';
		$owner = '';
		try {
			$owner = $node->getOwner()?->getUID() ?? '';
		} catch (\Throwable) {
		}

		$conn = $this->db->conn();
		$conn->beginTransaction();
		try {
			$this->db->wipeFile($id);
			$qb = $conn->getQueryBuilder();
			$qb->insert('cb_docs')->values([
				'file_id' => $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT), 'name' => $qb->createNamedParameter(mb_substr($name, 0, 255)),
				'mime' => $qb->createNamedParameter(mb_substr($node->getMimeType(), 0, 120)), 'size' => $qb->createNamedParameter($node->getSize(), IQueryBuilder::PARAM_INT),
				'mtime' => $qb->createNamedParameter($node->getMTime(), IQueryBuilder::PARAM_INT), 'etag' => $qb->createNamedParameter($this->stamp($node)),
				'owner' => $qb->createNamedParameter(mb_substr($owner, 0, 64)), 'hash' => $qb->createNamedParameter($hash), 'len' => $qb->createNamedParameter($len, IQueryBuilder::PARAM_INT),
				'top' => $qb->createNamedParameter(Top::encode($top)), 'indexed_at' => $qb->createNamedParameter(time(), IQueryBuilder::PARAM_INT),
			])->executeStatement();
			$rows = [];
			foreach ($counts as $t => $c) {
				$rows[] = [$id, (string)$t, $c];
			}
			$this->db->bulk('cb_terms', ['file_id', 'term', 'tf'], $rows);
			if ($text !== '') {
				$qb = $conn->getQueryBuilder();
				$qb->insert('cb_text')->values(['file_id' => $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT), 'body' => $qb->createNamedParameter($text)])->executeStatement();
				$facts = [];
				$from = Storyline::isExport($text, false) ? '' : $text; // a saved storyline stays searchable, but its quotes are not new decisions
				foreach (Extractor::decisions($from) as $d) {
					$facts[] = [$id, 'decision', '', '', null, $d['date'], mb_substr($d['text'], 0, 640)];
				}
				foreach (Extractor::deadlines($from) as $d) {
					$facts[] = [$id, 'deadline', '', '', null, $d['date'], mb_substr($d['text'], 0, 640)];
				}
				foreach (Extractor::facts($from) as $f) {
					$facts[] = [$id, 'fact', mb_substr($f['key'], 0, 100), $f['unit'], $f['value'], null, mb_substr($f['label'] . '|' . $f['text'], 0, 640)];
				}
				$this->db->bulk('cb_facts', ['file_id', 'kind', 'label', 'unit', 'value', 'fdate', 'body'], $facts, 80);
			}
			$conn->commit();
		} catch (\Throwable $e) {
			$conn->rollBack();
			throw $e;
		}
	}
}
