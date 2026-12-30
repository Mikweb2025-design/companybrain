<?php

declare(strict_types=1);

namespace OCA\CompanyBrain\Tests\Service;

use OCA\CompanyBrain\Service\Handover;
use OCA\CompanyBrain\Service\LastExit;
use OCA\CompanyBrain\Service\Search;
use OCA\CompanyBrain\Service\Visibility;
use OCA\CompanyBrain\Tests\TestCase;
use OCP\IDateTimeZone;

require_once __DIR__ . '/StorylineServiceTest.php';

/** The index is stale: it offers every file to everybody, only the live check protects. */
final class ExitTestService extends LastExit {
	public array $read = [];

	public function __construct(Search $s, Handover $f, public array $rows, public array $texts) {
		$this->search = $s;
		$this->files = $f;
	}

	protected function today(): string {
		return '2026-12-30';
	}

	protected function candidates(string $uid): array {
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

final class LastExitServiceTest extends TestCase {
	private array $id = [];
	private StoryFakeFiles $files;

	private function service(): ExitTestService {
		$fs = new FakeFs();
		$this->files = new StoryFakeFiles();
		$alice = $fs->home('alice');
		$bob = $fs->home('bob');
		$rows = $texts = [];
		foreach ([['Cloud Vertrag', 'Laufzeit bis 31.12.2027. Kündigungsfrist: 3 Monate.'], ['Protokoll Cloud', 'Laufzeit bis 31.12.2027. Kündigungsfrist: 3 Monate.  '],
			['Secret Quokka', 'Laufzeit bis 28.02.2027. Kündigungsfrist: 1 Monat. quokka']] as [$n, $t]) {
			$f = $alice->file($n . '.md', $t);
			$id = $f->getId();
			$this->id[$n] = $id;
			if ($n !== 'Secret Quokka') {
				$bob->add(new FakeFile($fs, $n . '.md', '/bob/files/' . $n . '.md', $bob, 'alice', $id));
			}
			$rows[$id] = ['file_id' => $id, 'name' => $n . '.md', 'owner' => 'alice', 'hash' => md5($t)];
			$texts[$id] = $t;
		}
		return new ExitTestService(new StoryFakeSearch(new Visibility($fs)), $this->files, $rows, $texts);
	}

	public function testPermissionsAndMerge(): void {
		$s = $this->service();
		$r = $s->build('bob');
		$this->eq(1, count($r['contracts']), 'the minutes are merged into the contract');
		$this->eq(1, count($r['contracts'][0]['also']));
		$this->ok(!str_contains(strtolower((string)json_encode($r)), 'quokka'));
		$this->ok(!in_array($this->id['Secret Quokka'], $s->read, true), 'not even read');
		$a = $this->service()->build('alice');
		$this->eq(2, count($a['contracts']));
		$this->eq('2027-01-31', $a['contracts'][0]['deadline'], 'nearest door first');
	}

	public function testLetterOnlyForVisibleFiles(): void {
		$s = $this->service();
		$this->eq(null, $s->letter('bob', $this->id['Secret Quokka'], 'de'));
		$this->eq(null, $s->letter('bob', 999999, 'de'));
		$this->ok($s->letter('bob', $this->id['Cloud Vertrag'], 'xx') !== null);
		$this->eq('bob', $this->files->saved[0][0]);
		$this->ok(!str_contains($this->files->saved[0][1], '/'));
		$this->eq(1, count($this->files->saved));
	}
}
