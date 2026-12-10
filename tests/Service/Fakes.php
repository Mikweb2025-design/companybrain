<?php

declare(strict_types=1);

namespace OCA\CompanyBrain\Tests\Service;

use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;

/** A tiny in-memory file system: every user has a tree; a shared folder shows up in the recipient's tree under another path, with the same file ids. */
final class FakeFs implements IRootFolder {
	/** @var array<string,FakeFolder> */
	public array $homes = [];
	/** @var array<int,array<string,FakeNode>> fileId => [uid => node as that user sees it] */
	public array $views = [];
	private int $next = 100;

	public function id(): int {
		return $this->next++;
	}

	public function home(string $uid): FakeFolder {
		return $this->homes[$uid] ??= new FakeFolder($this, $uid, '/' . $uid . '/files', null, $uid, $this->id());
	}

	public function getUserFolder($userId) {
		if (!isset($this->homes[$userId])) {
			throw new \RuntimeException('no such user');
		}
		return $this->homes[$userId];
	}

	public function register(string $uid, FakeNode $n): void {
		$this->views[$n->getId()][$uid] = $n;
	}
}

class FakeOwner {
	public function __construct(private string $uid) {
	}

	public function getUID(): string {
		return $this->uid;
	}
}

abstract class FakeNode implements Node {
	public bool $readable = true;
	public bool $encrypted = false;
	public mixed $storage = null;

	public function __construct(protected FakeFs $fs, protected string $name, protected string $path, protected ?FakeFolder $parent, protected string $owner, protected int $id) {
	}

	public function getId() {
		return $this->id;
	}

	public function getName() {
		return $this->name;
	}

	public function getPath() {
		return $this->path;
	}

	public function getParent() {
		return $this->parent;
	}

	public function isReadable() {
		return $this->readable;
	}

	public function isEncrypted() {
		return $this->encrypted;
	}

	public function getOwner() {
		return $this->owner === '' ? null : new FakeOwner($this->owner);
	}

	public function getStorage() {
		return $this->storage ?? new class {
			public function instanceOfStorage($c) {
				return false;
			}
		};
	}

	public function getMimeType() {
		return 'text/plain';
	}

	public function getSize() {
		return 10;
	}
}

final class FakeFile extends FakeNode implements File {
	public string $content = '';

	public function fopen($mode) {
		$h = fopen('php://memory', 'w+');
		fwrite($h, $this->content);
		rewind($h);
		return $h;
	}
}

final class FakeFolder extends FakeNode implements Folder {
	/** @var array<string,FakeNode> */
	public array $kids = [];

	public function nodeExists($path) {
		return isset($this->kids[$path]);
	}

	public function getById($id) {
		$u = explode('/', trim($this->path, '/'))[0];
		$n = $this->fs->views[$id][$u] ?? null;
		return $n === null ? [] : [$n];
	}

	public function getDirectoryListing() {
		return array_values($this->kids);
	}

	public function add(FakeNode $n, ?string $asUid = null): FakeNode {
		$this->kids[$n->getName()] = $n;
		$this->fs->register($asUid ?? explode('/', trim($this->path, '/'))[0], $n);
		return $n;
	}

	public function folder(string $name, ?string $owner = null, ?int $id = null): FakeFolder {
		$f = new FakeFolder($this->fs, $name, $this->path . '/' . $name, $this, $owner ?? $this->owner, $id ?? $this->fs->id());
		$this->add($f);
		return $f;
	}

	public function file(string $name, string $content = 'x', ?string $owner = null, ?int $id = null): FakeFile {
		$f = new FakeFile($this->fs, $name, $this->path . '/' . $name, $this, $owner ?? $this->owner, $id ?? $this->fs->id());
		$f->content = $content;
		$this->add($f);
		return $f;
	}
}
