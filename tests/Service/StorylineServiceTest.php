<?php

declare(strict_types=1);

namespace OCA\CompanyBrain\Tests\Service;

use OCA\CompanyBrain\Service\Handover;
use OCA\CompanyBrain\Service\Memory;
use OCA\CompanyBrain\Service\Search;
use OCA\CompanyBrain\Service\Storyline;
use OCA\CompanyBrain\Service\Visibility;
use OCA\CompanyBrain\Tests\TestCase;
use OCP\IDateTimeZone;

final class StoryFakeSearch extends Search {
	public function __construct(private Visibility $v) {
	}

	public function displayName(string $uid): string {
		return ucfirst($uid) . ' Test';
	}

	public function link(int $fileId): string {
		return '/f/' . $fileId;
	}

	public function allowed(string $uid, array $ids): array {
		return $this->v->allowed($uid, $ids);
	}
}

final class StoryFakeMemory extends Memory {
	public array $asked = [];

	public function __construct(private array $facts) {
	}

	public function decisions(string $uid, string $query = '', ?string $owner = null, int $limit = 300, ?array $files = null): array {
		$this->asked = $files ?? [];
		return array_values(array_filter($this->facts, static fn ($f) => in_array($f['doc']['id'], $files ?? [], true)));
	}
}

final class StoryFakeFiles extends Handover {
	public array $saved = [];

	public function __construct() {
	}

	public function saveMarkdown(string $uid, string $base, string $markdown): array {
		$this->saved[] = [$uid, $base, $markdown];
		return ['name' => $base, 'path' => $base . '.md', 'url' => '/f/1'];
	}
}

/** The service over an index that is always stale: it lists every document for everybody, only the live check protects. */
final class StoryTestService extends Storyline {
	public array $read = [];

	public function __construct(Search $s, Memory $m, Handover $f, string $tz, public array $rows, public array $texts) {
		$this->search = $s;
		$this->memory = $m;
		$this->files = $f;
		$this->zone = new class($tz) implements IDateTimeZone {
			public function __construct(private string $tz) {
			}

			public function getTimeZone() {
				return new \DateTimeZone($this->tz);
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

	protected function recent(string $uid, int $limit): array {
		return array_values($this->rows);
	}
}

final class StorylineServiceTest extends TestCase {
	private FakeFs $fs;
	private StoryFakeFiles $files;
	private array $id = [];

	private function service(string $tz = 'UTC'): StoryTestService {
		$rows = $texts = $facts = [];
		$this->fs = new FakeFs();
		$this->files = new StoryFakeFiles();
		$alice = $this->fs->home('alice');
		$bob = $this->fs->home('bob');
		foreach ([['open1', '2025-01-10', 'Halden price is 40 €/t. Contact: Carla Neri'], ['open2', '2025-06-10', 'Halden price is 45 €/t. Contact: Carla Neri'], ['secret', '2025-09-10', 'Halden price is 99 €/t. Contact: Otto Geheim']] as [$n, $d, $t]) {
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
			$facts[] = ['date' => $d, 'known' => false, 'text' => 'Halden: we decided ' . $n, 'html' => '', 'doc' => ['id' => $id]];
		}
		return new StoryTestService(new StoryFakeSearch(new Visibility($this->fs)), new StoryFakeMemory($facts), $this->files, $tz, $rows, $texts);
	}

	public function testAnotherUsersFileLeavesNoTrace(): void {
		$s = $this->service();
		$r = $s->build('bob', 'Halden');
		$this->eq([$this->id['open1'], $this->id['open2']], array_column($r['docs'], 'id'));
		$json = json_encode($r, JSON_UNESCAPED_UNICODE);
		foreach (['secret', '99', 'Geheim'] as $w) {
			$this->ok(!str_contains((string)$json, $w), $w . ' must not appear');
		}
		$this->eq(2, $r['notes']['total'], 'not even the number of hidden documents');
		$this->ok(!in_array($this->id['secret'], $s->read, true), 'the text of a hidden file is not even read');
		$this->eq(1, count($r['threads']));
		$this->eq(1, $r['threads'][0]['changes']);
		$this->eq(3, count($s->build('alice', 'Halden')['docs']), 'the owner sees all three');
	}

	public function testRevokedShareDisappearsWithoutReindex(): void {
		$s = $this->service();
		unset($this->fs->views[$this->id['open2']]['bob']);
		$s2 = new \ReflectionProperty($s, 'search');
		$s2->setValue($s, new StoryFakeSearch(new Visibility($this->fs)));
		$r = $s->build('bob', 'Halden');
		$this->eq([$this->id['open1']], array_column($r['docs'], 'id'));
		$this->eq(['Halden: we decided open1'], array_column($r['decisions'], 'text'));
		$this->ok(!str_contains((string)json_encode($r, JSON_UNESCAPED_UNICODE), '45'));
	}

	public function testNobrainAndUnreadable(): void {
		$s = $this->service();
		$this->fs->home('alice')->kids['Dopen2']->file('.nobrain', '');
		$this->fs->views[$this->id['open1']]['bob']->readable = false;
		$r = $s->build('bob', 'Halden');
		$this->eq(true, $r['empty']);
		$this->eq([], $r['docs']);
		$this->eq(0, $r['notes']['total']);
		$this->eq(null, $s->save('bob', 'Halden', 'de'), 'nothing to write');
		$this->eq([], $this->files->saved);
	}

	public function testSaveGoesToTheCallerAndIgnoresABadDay(): void {
		$s = $this->service();
		$s->save('bob', 'Halden / ../..', 'xx', '2025-02-31');
		$s->save('bob', 'Halden', 'it', '2025-02-01');
		$this->eq(['bob', 'bob'], array_column($this->files->saved, 0));
		foreach ($this->files->saved as $f) {
			$this->ok(!str_contains($f[1], '/') && !str_contains($f[1], '..'), 'the topic cannot steer the path');
			$this->ok(!str_contains($f[2], 'secret'));
		}
		$this->ok(!str_contains($this->files->saved[1][2], '45 €'), 'state of a day: later price not in the file');
	}

	public function testDayFollowsTheTimeZoneOfTheUser(): void {
		$s = $this->service('Pacific/Auckland');
		$id = $this->id['open1'];
		$s->rows[$id]['mtime'] = strtotime('2024-12-31 12:30 UTC');
		$this->eq('2025-01-01', $s->build('bob', 'Halden')['docs'][0]['day']);
		$s = $this->service('America/New_York');
		$s->rows[$this->id['open1']]['mtime'] = strtotime('2025-01-01 02:00 UTC');
		$this->eq('2024-12-31', $s->build('bob', 'Halden')['docs'][0]['day']);
	}

	public function testCopiesCountOnceAndTopicsRespectRights(): void {
		$s = $this->service();
		$s->rows[$this->id['open2']]['hash'] = $s->rows[$this->id['open1']]['hash'];
		$r = $s->build('bob', 'Halden');
		$this->eq([$this->id['open1']], array_column($r['docs'], 'id'));
		$this->eq(1, $r['docs'][0]['copies']);
		foreach ($s->rows as $i => $x) {
			$s->rows[$i]['name'] = 'Quokka Plan ' . $i . '.md';
		}
		$this->ok(in_array('Quokka Plan', $s->topics('alice'), true));
		$this->eq([], $s->topics('bob'), 'two visible files are not enough, the third one is not counted for him');
	}

	public function testEmptyTopic(): void {
		$this->eq(true, $this->service()->build('bob', '  ??? ')['empty']);
	}
}
