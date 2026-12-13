<?php

declare(strict_types=1);

namespace OCA\CompanyBrain\Tests\Service;

use OCA\CompanyBrain\Service\Blackout;
use OCA\CompanyBrain\Service\Search;
use OCA\CompanyBrain\Service\Settings;
use OCA\CompanyBrain\Service\Visibility;
use OCA\CompanyBrain\Tests\TestCase;
use OCP\Files\Node;

/** Search with the real Visibility on the in-memory file system and no database. */
final class BlackoutFakeSearch extends Search {
	/** @param array<string,string> $accounts folded full name => uid */
	public function __construct(private Visibility $v, private array $accounts = []) {
	}

	public function displayName(string $uid): string {
		return ucfirst($uid);
	}

	public function nodeFor(string $uid, int $fileId): ?Node {
		return $this->v->node($uid, $fileId);
	}

	public function allowed(string $uid, array $ids): array {
		return $this->v->allowed($uid, $ids);
	}

	public function relPath(string $uid, Node $n): string {
		return trim(dirname(preg_replace('#^/' . $uid . '/files#', '', $n->getPath())), '/.');
	}

	public function nameMap(): array {
		return $this->accounts;
	}
}

/** The Blackout service over in-memory "index tables". */
final class BlackoutTestService extends Blackout {
	/** @param array<int,array<string,mixed>> $rows @param array<string,int[]> $access @param array<int,string> $bodies @param array<int,array<string,mixed>> $facts */
	public function __construct(Search $s, Settings $st, private array $rows, private array $access, private array $bodies = [], private array $facts = []) {
		$this->search = $s;
		$this->settings = $st;
	}

	protected function rows(string $uid, int $limit): array {
		$r = array_values(array_filter($this->rows, fn ($x) => in_array((int)$x['file_id'], $this->access[$uid] ?? [], true)));
		usort($r, static fn ($a, $b) => $b['mtime'] <=> $a['mtime']);
		return array_slice($r, 0, $limit);
	}

	protected function bodies(array $ids): array {
		return array_intersect_key($this->bodies, array_flip($ids));
	}

	protected function facts(array $ids, string $kind): array {
		return array_values(array_filter($this->facts, static fn ($f) => $f['kind'] === $kind && in_array($f['file_id'], $ids, true)));
	}
}

final class BlackoutServiceTest extends TestCase {
	private FakeFs $fs;
	private array $ids = [];

	/** alice owns the Rossi project (shared with bob) and a private folder; dave's file is shared with alice only. */
	private function world(bool $enabled = true): BlackoutTestService {
		$this->fs = $fs = new FakeFs();
		$alice = $fs->home('alice');
		$bob = $fs->home('bob');
		$fs->home('dave');
		$rows = [];
		$access = ['alice' => [], 'bob' => []];
		$bodies = [];
		$now = time();
		$make = function (string $key, string $name, string $owner, string $top, string $body, array $to) use (&$rows, &$access, &$bodies, $alice, $bob, $fs, $now) {
			static $n = 0;
			$n++;
			$orig = $alice->folder('F' . $n, $owner)->file($name, $body, $owner);
			$id = $orig->getId();
			$this->ids[$key] = $id;
			foreach ($to as $uid) {
				$access[$uid][] = $id;
				if ($uid === 'bob') {
					$bob->folder('S' . $n, $owner)->file($name, $body, $owner, $id);
				}
				if ($uid === 'dave') {
					continue;
				}
			}
			$rows[] = ['file_id' => $id, 'name' => $name, 'mtime' => $now - $n * 86400, 'owner' => $owner, 'top' => $top];
			$bodies[$id] = $body;
		};
		$make('r1', 'rossi-vertrag.md', 'alice', 'rossi:Rossi,vertra:Vertrag', 'Rossi Vertrag. Ansprechpartner: Mia Brandt.', ['alice', 'bob']);
		$make('r2', 'rossi-preis.md', 'alice', 'rossi:Rossi,preis:Preis', 'Preis Rossi.', ['alice', 'bob']);
		$make('p1', 'privat-notiz.md', 'alice', 'geheim:Geheimprojekt,quokka:Quokka', 'Geheimprojekt Quokka. Ansprechpartner: Otto Wirth.', ['alice']);
		$make('p2', 'privat-plan.md', 'alice', 'geheim:Geheimprojekt,plan:Plan', 'Geheimprojekt Plan.', ['alice']);
		$make('p3', 'privat-solo.md', 'alice', 'soloprojekt:Soloprojekt', 'Soloprojekt.', ['alice']);
		$make('b1', 'bob-liste.md', 'bob', 'budget:Budget,liste:Liste', 'Budget Liste.', ['alice', 'bob']);
		$make('b2', 'bob-plan.md', 'bob', 'budget:Budget,plan:Plan', 'Budget Plan von Alice Alice. Alice Meyer hilft.', ['alice', 'bob']);
		$make('d1', 'dave-solo.md', 'dave', 'daveonly:Daveonly', 'Dave Solo.', ['alice']);
		$cfg = new FakeConfig();
		$st = new Settings($cfg);
		$st->save(['blackout_enabled' => $enabled]);
		$this->rows = $rows;
		return new BlackoutTestService(new BlackoutFakeSearch(new Visibility($fs)), $st, $rows, $access, $bodies, [
			['file_id' => $this->ids['r1'], 'kind' => 'deadline', 'fdate' => date('Y-m-d', time() + 30 * 86400), 'body' => 'Der Vertrag laeuft aus.'],
			['file_id' => $this->ids['r1'], 'kind' => 'deadline', 'fdate' => '2020-01-01', 'body' => 'Alte Frist.'],
			['file_id' => $this->ids['r2'], 'kind' => 'decision', 'fdate' => '2026-10-01', 'body' => 'Wir haben beschlossen, den Preis zu halten.'],
			['file_id' => $this->ids['p1'], 'kind' => 'decision', 'fdate' => '2026-09-01', 'body' => 'privatbeschluss'],
			['file_id' => $this->ids['d1'], 'kind' => 'decision', 'fdate' => '2026-09-02', 'body' => 'davebeschluss'],
		]);
	}

	private array $rows = [];

	private function ids(array $r): array {
		return array_column($r['people'], 'id');
	}

	public function testListsOnlyPeopleVisibleToTheUser(): void {
		$s = $this->world();
		$a = $s->people('alice');
		$this->eq(true, $a['enabled']);
		$ids = $this->ids($a);
		foreach (['alice', 'bob', 'dave'] as $u) {
			$this->ok(in_array($u, $ids, true), $u . ' is visible to alice');
		}
		$this->eq(8, $a['totals']['docs']);
		$b = $s->people('bob');
		$this->eq(['alice', 'bob'], (function ($x) { sort($x); return array_values(array_filter($x, static fn ($i) => !str_starts_with($i, 'n:'))); })($this->ids($b)), 'bob sees only the owners of files he can open');
		$json = strtolower((string)json_encode($b));
		foreach (['dave', 'otto', 'wirth', 'geheim', 'quokka'] as $secret) {
			$this->ok(!str_contains($json, $secret), 'bob never learns about ' . $secret);
		}
		$this->eq(4, $b['totals']['docs']);
		$this->ok(in_array('Mia Brandt', array_column($b['people'], 'name'), true), 'bob sees the contact person named in a file he can open');
		$this->ok(in_array('Otto Wirth', array_column($a['people'], 'name'), true), 'alice sees the contact named in her private file');
	}

	public function testSimulateNeverShowsFilesOrTopicsOfOthers(): void {
		$s = $this->world();
		// bob simulating alice: only the shared Rossi files, no private topic, no dave decision
		$r = $s->simulate('bob', 'alice');
		$this->ok($r !== null);
		$json = strtolower((string)json_encode($r));
		foreach (['privat', 'geheim', 'quokka', 'dave', 'otto'] as $secret) {
			$this->ok(!str_contains($json, $secret), 'bob does not see ' . $secret . ' in the simulation of alice');
		}
		$this->eq(2, $r['summary']['docsAffected'], 'two documents of alice are visible to bob');
		$this->eq([], $r['orphaned'], 'Mia Brandt (contact of a shared file) also covers Rossi: not orphaned');
		$this->eq('Rossi', $r['thin'][0]['topic']);
		$this->eq('Mia Brandt', $r['thin'][0]['others'][0]['name']);
		// alice sees more
		$ra = $s->simulate('alice', 'alice');
		$this->eq(5, $ra['summary']['docsAffected']);
		$this->eq('Soloprojekt', $ra['orphaned'][0]['topic']);
		$this->eq('privat-solo.md', $ra['orphaned'][0]['files'][0]['name']);
		$this->ok(str_contains(strtolower((string)json_encode($ra)), 'geheim'), 'alice sees her private topic');
		$this->eq(true, $ra['handoverAvailable'], 'own handover');
		$this->eq(false, $r['handoverAvailable'], 'bob cannot build the handover of alice');
	}

	public function testUnknownAndInvisiblePersonsLookTheSame(): void {
		$s = $this->world();
		$this->eq(null, $s->simulate('bob', 'dave'), 'dave exists but bob cannot see him');
		$this->eq(null, $s->simulate('bob', 'nobody-at-all'), 'unknown id');
		$this->eq(null, $s->simulate('bob', ''));
		$this->eq(null, $s->simulate('bob', str_repeat('x', 200)));
		$this->eq(null, $s->simulate('bob', "alice' OR 1=1 --"));
	}

	public function testRevokedPermissionDisappearsAtOnce(): void {
		$s = $this->world();
		$this->ok(in_array('Mia Brandt', array_column($s->people('bob')['people'], 'name'), true));
		// bob's access to r1 is revoked after indexing: the index (access table) still lists it, the live check does not
		unset($this->fs->views[$this->ids['r1']]['bob']);
		$s2 = new BlackoutTestService(new BlackoutFakeSearch(new Visibility($this->fs)), (new \ReflectionProperty($s, 'settings'))->getValue($s), $this->rows, ['alice' => array_values($this->ids), 'bob' => [$this->ids['r1'], $this->ids['r2'], $this->ids['b1'], $this->ids['b2']]]);
		$p = $s2->people('bob');
		$this->eq(3, $p['totals']['docs'], 'the revoked file is dropped');
		$this->ok(!in_array('Mia Brandt', array_column($p['people'], 'name'), true), 'its contact person is gone too');
		$sim = $s2->simulate('bob', 'alice');
		$this->eq(1, $sim['summary']['docsAffected']);
		$this->ok(!str_contains((string)json_encode($sim), 'rossi-vertrag'), 'the file name is gone');
	}

	public function testNobrainAndUnreadableFilesAreExcluded(): void {
		$s = $this->world();
		$dir = $this->fs->home('alice')->kids['F3'];
		$dir->file('.nobrain', '');
		$p = $s->people('alice');
		$this->eq(7, $p['totals']['docs'], 'a .nobrain folder leaves the analysis');
		$this->ok(!in_array('Otto Wirth', array_column($p['people'], 'name'), true));
		$this->fs->home('alice')->kids['F8']->kids['dave-solo.md']->readable = false;
		$s = $this->world(); // fresh visibility memo
		$this->fs->home('alice')->kids['F8']->kids['dave-solo.md']->readable = false;
		$this->eq(7, $s->people('alice')['totals']['docs'], 'an unreadable file leaves the analysis');
	}

	public function testDisabledByAdmin(): void {
		$s = $this->world(false);
		$this->eq(false, $s->enabled());
		$this->eq(true, $this->world(true)->enabled());
	}

	public function testDeadlinesAndDecisionsOnlyFromSoleCoverageDocs(): void {
		$s = $this->world();
		$r = $s->simulate('alice', 'alice');
		$this->eq(1, $r['summary']['deadlines'], 'the past deadline is dropped, the upcoming one stays');
		$this->eq('Der Vertrag laeuft aus.', $r['deadlines'][0]['title']);
		$this->eq('rossi-vertrag.md', $r['deadlines'][0]['file']['name']);
		$this->eq(2, $r['summary']['decisions']);
		$rd = $s->simulate('alice', 'dave');
		$this->eq(1, $rd['summary']['decisions'], 'dave owns one file with a decision');
		$this->ok(str_contains((string)json_encode($rd), 'davebeschluss'));
		$rb = $s->simulate('alice', 'bob');
		$this->eq(0, $rb['summary']['decisions'] + $rb['summary']['deadlines'], 'bob\'s files carry no decision or deadline');
	}

	public function testSummaryFieldsAndRanges(): void {
		$s = $this->world();
		foreach ($s->people('alice')['people'] as $p) {
			$this->ok($p['exposure'] >= 0 && $p['exposure'] <= 100);
			$this->ok($p['exclusive'] <= $p['topics']);
			$this->eq(['id', 'name', 'docs', 'exclusive', 'exposure', 'topics'], array_keys($p));
		}
		$r = $s->simulate('alice', 'alice');
		$this->eq(['enabled', 'person', 'summary', 'orphaned', 'thin', 'deadlines', 'decisions', 'successors', 'galaxy', 'handoverAvailable'], array_keys($r));
		$this->eq(['docsAffected', 'topicsOrphaned', 'topicsThin', 'deadlines', 'decisions', 'shareOfCompany', 'severity'], array_keys($r['summary']));
		$this->ok(in_array($r['summary']['severity'], ['low', 'medium', 'high', 'critical'], true));
		$this->ok($r['summary']['shareOfCompany'] >= 0 && $r['summary']['shareOfCompany'] <= 1);
		$this->ok(preg_match('/^\d{4}-\d{2}-\d{2}$/', $r['orphaned'][0]['lastTouched']) === 1);
		$this->eq(['topic', 'docs', 'lastTouched', 'files'], array_keys($r['orphaned'][0]));
		$this->eq(['id', 'name', 'path'], array_keys($r['orphaned'][0]['files'][0]));
		$this->eq(['topic', 'others', 'docs'], array_keys($r['thin'][0]));
		$this->eq(['lost', 'weakened'], array_keys($r['galaxy']));
		foreach ($r['galaxy']['lost'] as $id) {
			$this->ok(in_array($id, $this->ids, true), 'galaxy ids are file ids');
		}
	}

	public function testBoundedWork(): void {
		$this->eq(true, Blackout::DOC_LIMIT <= 2000 && Blackout::BODY_LIMIT <= 600 && Blackout::PEOPLE_MAX === 60);
		$s = $this->world();
		$this->ok(count($s->people('alice')['people']) <= Blackout::PEOPLE_MAX);
	}
}
