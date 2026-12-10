<?php

declare(strict_types=1);

namespace OCA\CompanyBrain\Tests\Service;

use OCA\CompanyBrain\Service\Visibility;
use OCA\CompanyBrain\Tests\TestCase;

/** Authorization rules of the live permission check, on an in-memory file system. */
final class VisibilityTest extends TestCase {
	private function world(): array {
		$fs = new FakeFs();
		$alice = $fs->home('alice');
		$bob = $fs->home('bob');
		$outer = $alice->folder('Outer');
		$inner = $outer->folder('Inner');
		$deep = $inner->file('deep.md', 'deep');
		$open = $alice->folder('Open')->file('open.md', 'open');
		$priv = $alice->folder('Private')->file('p.md', 'priv');
		// bob receives Outer/Inner and Open as shares: same ids, other paths and parents
		$bInner = new FakeFolder($fs, 'Inner', '/bob/files/Inner', $bob, 'alice', $inner->getId());
		$bob->add($bInner);
		$bDeep = new FakeFile($fs, 'deep.md', '/bob/files/Inner/deep.md', $bInner, 'alice', $deep->getId());
		$bInner->add($bDeep);
		$bOpenDir = new FakeFolder($fs, 'Open', '/bob/files/Open', $bob, 'alice', $open->getParent()->getId());
		$bob->add($bOpenDir);
		$bOpen = new FakeFile($fs, 'open.md', '/bob/files/Open/open.md', $bOpenDir, 'alice', $open->getId());
		$bOpenDir->add($bOpen);
		return [$fs, $alice, $bob, $outer, $inner, $deep, $open, $priv, $bDeep, $bOpen, $bOpenDir];
	}

	public function testOwnerSeesOwnFile(): void {
		[$fs, , , , , , $open] = $this->world();
		$v = new Visibility($fs);
		$this->ok($v->node('alice', $open->getId()) !== null);
	}

	public function testRecipientSeesSharedFileOnly(): void {
		[$fs, , , , , , $open, $priv] = $this->world();
		$v = new Visibility($fs);
		$this->ok($v->node('bob', $open->getId()) !== null, 'shared file visible');
		$this->eq(null, $v->node('bob', $priv->getId()), 'unshared file of another user is never visible');
		$this->eq([], $v->allowed('bob', [$priv->getId(), 999999]), 'unknown and foreign ids are dropped');
	}

	public function testRevokedShareDisappearsAtOnce(): void {
		[$fs, , $bob, , , , $open, , , $bOpen, $bOpenDir] = $this->world();
		$v = new Visibility($fs);
		$this->ok($v->node('bob', $open->getId()) !== null);
		unset($fs->views[$open->getId()]['bob']); // the share is gone: bob's tree no longer holds the file
		$v2 = new Visibility($fs); // a fresh request
		$this->eq(null, $v2->node('bob', $open->getId()), 'revoked share');
	}

	public function testNobrainInSameFolder(): void {
		[$fs, $alice, , , , , $open] = $this->world();
		$open->getParent()->file('.nobrain', '');
		$this->eq(null, (new Visibility($fs))->node('alice', $open->getId()));
	}

	public function testNobrainAboveInOwnTree(): void {
		[$fs, , , $outer, , $deep] = $this->world();
		$outer->file('.nobrain', '');
		$this->eq(null, (new Visibility($fs))->node('alice', $deep->getId()), 'owner: marker two levels up');
	}

	public function testNobrainAboveSharedSubfolderInOwnersTree(): void {
		[$fs, , , $outer, , $deep, , , $bDeep] = $this->world();
		$v = new Visibility($fs);
		$this->ok($v->node('bob', $deep->getId()) !== null, 'visible before the marker exists');
		$outer->file('.nobrain', '');
		$this->eq(null, (new Visibility($fs))->node('bob', $deep->getId()), 'recipient: marker in a folder he cannot see still applies');
	}

	public function testNotReadableAndEncrypted(): void {
		[$fs, , , , , , $open, , , $bOpen] = $this->world();
		$bOpen->readable = false;
		$this->eq(null, (new Visibility($fs))->node('bob', $open->getId()), 'not readable');
		$bOpen->readable = true;
		$bOpen->encrypted = true;
		$this->eq(null, (new Visibility($fs))->node('bob', $open->getId()), 'encrypted at rest');
	}

	public function testUnknownUserIsDenied(): void {
		[$fs, , , , , , $open] = $this->world();
		$this->eq(null, (new Visibility($fs))->node('mallory', $open->getId()));
	}

	public function testMarkerFileNameIsExact(): void {
		$this->eq('.nobrain', Visibility::MARKER);
	}
}
