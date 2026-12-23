<?php

declare(strict_types=1);

namespace OCA\CompanyBrain\Tests\Service;

use OCA\CompanyBrain\Service\Ripple;
use OCA\CompanyBrain\Service\Search;
use OCA\CompanyBrain\Service\Visibility;
use OCA\CompanyBrain\Tests\TestCase;
use OCP\IDateTimeZone;

require_once __DIR__ . '/StorylineServiceTest.php';

/** An index that is always stale: it lists every document for everybody, only the live check protects. */
final class RippleTestService extends Ripple {
	public array $read = [];

	public function __construct(Search $s, StoryFakeFiles $f, public array $rows, public array $texts) {
		$this->search = $s;
		$this->files = $f;
		$this->zone = new class implements IDateTimeZone {
			public function getTimeZone() {
				return new \DateTimeZone('UTC');
			}
		};
	}

	protected function matching(string $uid, array $topic): array {
		return array_keys($this->rows);
	}

	protected function rows(array $ids): array {
		return array_intersect_key($this->rows, array_flip($ids));
	}

	protected function bodies(array $ids): array {
		$this->read = array_merge($this->read, $ids);
		return array_intersect_key($this->texts, array_flip($ids));
	}
}

final class RippleServiceTest extends TestCase {
	private FakeFs $fs;
	private StoryFakeFiles $files;
	private array $id = [];

	private function service(): RippleTestService {
		$rows = $texts = [];
		$this->fs = new FakeFs();
		$this->files = new StoryFakeFiles();
		$alice = $this->fs->home('alice');
		$bob = $this->fs->home('bob');
		foreach ([['open1', '2025-01-10', 'Halden price is 40 €/t.'], ['open2', '2025-06-10', 'Halden price is 45 €/t.'], ['copy', '2025-07-10', 'Halden price is 45 €/t.'],
			['secret', '2025-09-10', 'Halden price is 99 €/t. Halden invoice 45 € quokka.']] as [$n, $d, $t]) {
			$dir = $alice->folder('D' . $n);
			$f = $dir->file($n . '.md', $t);
			$id = $f->getId();
			$this->id[$n] = $id;
			if ($n !== 'secret') { // shared with bob
				$bd = new FakeFolder($this->fs, 'D' . $n, '/bob/files/D' . $n, $bob, 'alice', $dir->getId());
				$bob->add($bd);
				$bd->add(new FakeFile($this->fs, $n . '.md', '/bob/files/D' . $n . '/' . $n . '.md', $bd, 'alice', $id));
			}
			$rows[$id] = ['file_id' => $id, 'name' => $n . '.md', 'mtime' => strtotime($d . ' 12:00 UTC'), 'owner' => 'alice', 'hash' => md5($t), 'top' => ''];
			$texts[$id] = $t;
		}
		return new RippleTestService(new StoryFakeSearch(new Visibility($this->fs)), $this->files, $rows, $texts);
	}

	private function names(array $r): array {
		$n = array_column($r['ripple']['docs'], 'name');
		sort($n);
		return $n;
	}

	public function testAnotherUsersFileLeavesNoTrace(): void {
		$s = $this->service();
		$r = $s->wave('bob', 'Halden', '', '52');
		$this->eq(['copy.md', 'open1.md', 'open2.md'], $this->names($r), 'every copy has to be edited');
		$json = (string)json_encode($r, JSON_UNESCAPED_UNICODE);
		foreach (['secret', '99', 'quokka'] as $w) {
			$this->ok(!str_contains($json, $w), $w . ' must not appear');
		}
		$this->eq(3, $r['notes']['total']);
		$this->ok(!in_array($this->id['secret'], $s->read, true), 'the text of a hidden file is not even read');
		$this->eq(2, $r['ripple']['counts']['change']);
		$this->eq(1, $r['ripple']['counts']['stale']);
		$this->eq('52 €/t', $r['ripple']['target']);
		foreach ($r['ripple']['docs'] as $d) {
			$this->eq('52 €', $d['hits'][0]['to'], 'the /t already stands in the sentence');
		}
		$this->ok(in_array('secret.md', $this->names($s->wave('alice', 'Halden', '', '52')), true), 'the owner sees her file');
	}

	public function testRevokedShareNobrainAndUnknownChoice(): void {
		$s = $this->service();
		unset($this->fs->views[$this->id['open2']]['bob']);
		$this->fs->home('alice')->kids['Dcopy']->file('.nobrain', '');
		$r = $s->wave('bob', 'Halden', 'nonsense', '52');
		$this->eq(['open1.md'], $this->names($r));
		$this->ok(!str_contains((string)json_encode($r, JSON_UNESCAPED_UNICODE), '45 €'), 'the value of the hidden files is not offered');
		$this->eq('40 €/t', $r['ripple']['current']);
	}

	public function testNothingToSeeNothingToSave(): void {
		$s = $this->service();
		foreach ($this->fs->views as $id => $v) {
			unset($this->fs->views[$id]['bob']);
		}
		$r = $s->wave('bob', 'Halden');
		$this->eq(true, $r['empty']);
		$this->eq([], $r['choices']);
		$this->eq(null, $s->checklist('bob', 'Halden', '', '52', 'en', []));
		$this->eq([], $this->files->saved);
		$this->eq(true, $s->wave('bob', ' ?? ')['empty']);
	}

	public function testChecklistGoesToTheCaller(): void {
		$s = $this->service();
		$s->checklist('bob', 'Halden / ../..', '', '52', 'xx', [$this->id['open2'], $this->id['secret']]);
		[$uid, $base, $md] = $this->files->saved[0];
		$this->eq('bob', $uid);
		$this->ok(!str_contains($base, '/') && !str_contains($base, '..'));
		$this->ok(!str_contains($md, 'secret'), 'ticking a foreign id does not add it');
		$this->eq(1, substr_count($md, '- [x] '));
	}

	public function testBadValueFallsBack(): void {
		$r = $this->service()->wave('bob', 'Halden', '', 'lots');
		$this->eq(true, $r['ripple']['badValue']);
		$this->eq(true, $r['ripple']['audit']);
		$this->eq(1, $r['ripple']['counts']['stale']);
	}
}
