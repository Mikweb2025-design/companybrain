<?php

declare(strict_types=1);

namespace OCA\CompanyBrain\Tests\Service;

use OCA\CompanyBrain\Service\Search;
use OCA\CompanyBrain\Service\Visibility;
use OCA\CompanyBrain\Service\XRay;
use OCA\CompanyBrain\Tests\TestCase;
use OCP\IDateTimeZone;

require_once __DIR__ . '/StorylineServiceTest.php';

/** An index that is always stale: it lists every document for everybody, only the live check protects. */
final class XRayTestService extends XRay {
	public array $read = [];

	public function __construct(Search $s, public array $all, public array $texts) {
		$this->search = $s;
		$this->zone = new class implements IDateTimeZone {
			public function getTimeZone() {
				return new \DateTimeZone('UTC');
			}
		};
	}

	protected function matching(string $uid, array $topic): array {
		return array_values(array_filter(array_keys($this->all), fn ($id) => \OCA\CompanyBrain\Domain\Storyline::mentions($topic, $this->texts[$id])));
	}

	protected function rows(array $ids): array {
		return array_intersect_key($this->all, array_flip($ids));
	}

	protected function bodies(array $ids): array {
		$this->read = array_merge($this->read, $ids);
		return array_intersect_key($this->texts, array_flip($ids));
	}

	protected function recent(string $uid, int $limit): array {
		return array_values($this->all);
	}
}

final class XRayServiceTest extends TestCase {
	private FakeFs $fs;
	private array $id = [];
	private const DRAFT = "# Offer\n\nFor Halden the price is 40 €/t. The notice period is 9 months.";

	private function service(): XRayTestService {
		$rows = $texts = [];
		$this->fs = new FakeFs();
		$alice = $this->fs->home('alice');
		$bob = $this->fs->home('bob');
		foreach ([['Halden old', '2025-01-10', 'Halden price is 40 €/t.'], ['Halden new', '2026-06-10', 'Halden price is 45 €/t.'], ['Halden draft', '2026-12-01', self::DRAFT],
			['Halden secret', '2026-09-10', 'Halden price is 99 €/t. The notice period is 9 months, quokka.'], ['Orlo secret', '2026-09-11', 'Orlo price is 7 €.']] as [$n, $d, $t]) {
			$dir = $alice->folder('D' . $n);
			$f = $dir->file($n . '.md', $t);
			$id = $f->getId();
			$this->id[$n] = $id;
			if (!str_contains($n, 'secret')) { // shared with bob
				$bd = new FakeFolder($this->fs, 'D' . $n, '/bob/files/D' . $n, $bob, 'alice', $dir->getId());
				$bob->add($bd);
				$bd->add(new FakeFile($this->fs, $n . '.md', '/bob/files/D' . $n . '/' . $n . '.md', $bd, 'alice', $id));
			}
			$rows[$id] = ['file_id' => $id, 'name' => $n . '.md', 'mtime' => strtotime($d . ' 12:00 UTC'), 'owner' => 'alice', 'hash' => md5($t), 'top' => ''];
			$texts[$id] = $t;
		}
		return new XRayTestService(new StoryFakeSearch(new Visibility($this->fs)), $rows, $texts);
	}

	public function testOnlyVisibleDocumentsJudge(): void {
		$s = $this->service();
		$r = $s->scan('bob', self::DRAFT);
		$this->eq('Halden', $r['topic']);
		$this->eq(['old', 'unknown'], array_column($r['findings'], 'status'), 'the hidden file cannot confirm the notice period');
		$this->eq('45 €', $r['findings'][0]['fix']);
		$json = (string)json_encode($r, JSON_UNESCAPED_UNICODE);
		foreach (['secret', '99', 'quokka', 'Orlo'] as $w) {
			$this->ok(!str_contains($json, $w), $w . ' must not appear');
		}
		$this->ok(!in_array($this->id['Halden secret'], $s->read, true), 'the text of a hidden file is not even read');
		$this->eq($r['segments'], $s->scan('bob', self::DRAFT)['segments']);
		$this->eq(\OCA\CompanyBrain\Domain\XRay::normalise(self::DRAFT), implode('', array_column($r['segments'], 0)), 'nothing of the draft is lost');
		$a = $s->scan('alice', self::DRAFT);
		$this->eq(['old', 'ok'], array_column($a['findings'], 'status'));
		$this->eq('99 €', $a['findings'][0]['fix'], 'the owner sees her newer figure');
	}

	public function testAFileIsNotItsOwnWitnessAndForeignFilesAreRefused(): void {
		$s = $this->service();
		$r = $s->scan('bob', '', $this->id['Halden draft']);
		$this->eq('Halden draft.md', $r['file']['name']);
		$this->eq(2, $r['notes']['docs']);
		$this->eq(['old', 'unknown'], array_column($r['findings'], 'status'));
		$this->eq(null, $s->scan('bob', '', $this->id['Halden secret']));
		$this->eq(null, $s->scan('bob', '', 999999));
		$this->eq([], array_filter($s->files('bob'), static fn ($f) => str_contains($f['name'], 'secret')));
		$this->eq(1, count($s->files('bob', 'DRAFT')));
		unset($this->fs->views[$this->id['Halden new']]['bob']);
		$this->eq('40 €/t', $s->scan('bob', 'Halden price is 41 €/t.')['findings'][0]['truth']['value'], 'a revoked share is gone at once');
	}

	public function testHonestEmptyStates(): void {
		$s = $this->service();
		$this->eq('nofigures', $s->scan('bob', '')['state']);
		$this->eq('nofigures', $s->scan('bob', 'Halden says hello.')['state']);
		$this->eq('notopic', $s->scan('bob', 'the price is 40 €.')['state']);
		$this->eq('notopic', $s->scan('bob', 'the price is 40 €.', 0, 'Zzz')['state']);
		$this->eq('notopic', $s->scan('bob', 'Orlo: price is 7 €.')['state'], 'a topic only hidden files know');
		$this->eq([], $s->scan('bob', 'Orlo: price is 7 €.')['topics']);
	}
}
