<?php

declare(strict_types=1);

namespace OCA\CompanyBrain\Tests\Service;

use OCA\CompanyBrain\Service\CrashCourse;
use OCA\CompanyBrain\Service\Visibility;
use OCA\CompanyBrain\Tests\TestCase;

require_once __DIR__ . '/StorylineServiceTest.php';

final class CrashCourseServiceTest extends TestCase {
	private FakeFs $fs;
	private StoryFakeFiles $files;
	private StoryTestService $story;
	private array $id = [];

	private function service(): CrashCourse {
		$rows = $texts = [];
		$this->fs = new FakeFs();
		$this->files = new StoryFakeFiles();
		$alice = $this->fs->home('alice');
		$bob = $this->fs->home('bob');
		foreach ([['open1', '2025-01-10', 'Halden price is 40 €/t.'], ['open2', '2025-06-10', 'Halden price is 45 €/t.'], ['secret', '2025-09-10', 'Halden price is 99 €/t quokka.']] as [$n, $d, $t]) {
			$dir = $alice->folder('D' . $n);
			$id = $dir->file($n . '.md', $t)->getId();
			$this->id[$n] = $id;
			if ($n !== 'secret') {
				$bd = new FakeFolder($this->fs, 'D' . $n, '/bob/files/D' . $n, $bob, 'alice', $dir->getId());
				$bob->add($bd);
				$bd->add(new FakeFile($this->fs, $n . '.md', '/bob/files/D' . $n . '/' . $n . '.md', $bd, 'alice', $id));
			}
			$rows[$id] = ['file_id' => $id, 'name' => $n . '.md', 'mtime' => strtotime($d . ' 12:00 UTC'), 'owner' => 'alice', 'hash' => md5($t), 'top' => ''];
			$texts[$id] = $t;
		}
		$this->story = new StoryTestService(new StoryFakeSearch(new Visibility($this->fs)), new StoryFakeMemory([]), $this->files, 'Europe/Berlin', $rows, $texts);
		return new CrashCourse($this->story, $this->files);
	}

	public function testAnotherUsersFileLeavesNoTrace(): void {
		$s = $this->service();
		$r = $s->build('bob', 'Halden', 'en');
		$this->eq([$this->id['open2']], array_column($r['steps'], 'id'));
		$json = (string)json_encode($r, JSON_UNESCAPED_UNICODE);
		foreach (['secret', '99', 'quokka'] as $w) {
			$this->ok(!str_contains($json, $w), $w . ' must not appear');
		}
		$this->ok(!in_array($this->id['secret'], $this->story->read, true), 'not even read');
		$this->eq('99 €/t', $s->build('alice', 'Halden', 'en')['items'][0]['value']);
	}

	public function testSaveIsRecomputedForTheCaller(): void {
		$s = $this->service();
		$s->save('bob', 'Halden / ../..', 'xx', 10, [$this->id['secret'], $this->id['open2']]);
		[$uid, $base, $md] = $this->files->saved[0];
		$this->eq('bob', $uid);
		$this->ok(!str_contains($base, '/') && !str_contains($base, '..'));
		$this->ok(!str_contains($md, 'secret'));
		$s = $this->service(); // a later request: the shares are gone
		foreach ($this->fs->views as $id => $v) {
			unset($this->fs->views[$id]['bob']);
		}
		$this->eq(null, $s->save('bob', 'Halden', 'en', 0, []));
		$this->eq(true, $s->build('bob', ' ?? ')['empty']);
	}
}
