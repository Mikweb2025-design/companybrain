<?php

declare(strict_types=1);

namespace OCA\CompanyBrain\Tests\Domain;

use OCA\CompanyBrain\Domain\Blackout;
use OCA\CompanyBrain\Tests\TestCase;

final class BlackoutTest extends TestCase {
	private function doc(int $id, string $owner, string $top, int $mtime = 1_700_000_000): array {
		return ['id' => $id, 'name' => 'f' . $id . '.md', 'mtime' => $mtime + $id, 'owner' => $owner, 'top' => $top];
	}

	/** @return array{0:array,1:array} */
	private function world(): array {
		$docs = [
			1 => $this->doc(1, 'anna', 'rossi:Rossi,vertra:Vertrag'),
			2 => $this->doc(2, 'anna', 'rossi:Rossi,preis:Preis'),
			3 => $this->doc(3, 'anna', 'rossi:Rossi,lieferung:Lieferung'),
			4 => $this->doc(4, 'anna', 'logistik:Logistik,zoll:Zoll'),
			5 => $this->doc(5, 'ben', 'logistik:Logistik,zoll:Zoll'),
			6 => $this->doc(6, 'ben', 'budget:Budget,plan:Plan'),
			7 => $this->doc(7, 'carla', 'budget:Budget,plan:Plan'),
			8 => $this->doc(8, 'anna', 'einzel:Einzelthema'),
		];
		$cover = [];
		foreach ($docs as $id => $d) {
			$cover[$id][$d['owner']] = Blackout::W_OWNER;
		}
		$cover[4]['carla'] = Blackout::W_REF; // carla is named contact person of a logistics file
		$cover[6]['anna'] = Blackout::W_MENTION; // a single mention is not knowledge
		return [$docs, $cover];
	}

	public function testOrphanedThinAndUntouchedTopics(): void {
		[$docs, $cover] = $this->world();
		$s = (new Blackout($docs, $cover))->simulate('anna');
		$labels = array_column($s['orphaned'], 'topic');
		sort($labels);
		$this->eq(['Einzelthema', 'Rossi'], $labels, 'only Anna covers Rossi and the single document');
		$docIds = array_merge(...array_column($s['orphaned'], 'docIds'));
		sort($docIds);
		$this->eq([1, 2, 3, 8], $docIds);
		$this->eq([], $s['thin'], 'logistics has three carriers (anna, ben, carla): neither orphaned nor thin');
		$lost = $s['lost'];
		sort($lost);
		$this->eq([1, 2, 3, 8], $lost, 'the budget files she is only mentioned in stay safe');
		$this->eq(round((4 + 0) / 8, 2), round($s['share'], 2), 'share = lost documents / all documents');
	}

	public function testThinTopicNamesTheOnlyOtherPerson(): void {
		[$docs, $cover] = $this->world();
		$s = (new Blackout($docs, $cover))->simulate('ben');
		$this->eq([], $s['orphaned'], 'ben is the only carrier of nothing');
		$this->eq(1, count($s['thin']), 'budget needs ben and carla: thin');
		$this->eq('Budget', $s['thin'][0]['topic']);
		$this->eq('carla', $s['thin'][0]['other'], 'the remaining carrier is named');
		$this->eq([6, 7], $s['weakened'] === [] ? [] : (static function ($w) { sort($w); return $w; })($s['weakened']));
	}

	public function testMentionsAloneNeverCountAsCoverage(): void {
		[$docs, $cover] = $this->world();
		$people = (new Blackout($docs, $cover))->people();
		$this->eq(5, $people['anna']['docs'], 'anna owns documents 1-4 and 8; the mention in 6 is not ownership');
		$this->eq(3, $people['anna']['topics'], 'Rossi, Logistik, Einzelthema: not Budget');
		$cover[7]['anna'] = Blackout::W_MENTION; // two mentions inside one topic do count
		$this->eq(4, (new Blackout($docs, $cover))->people()['anna']['topics'], 'two mentions in the same topic add up to coverage');
	}

	public function testSuccessorsAreThoseWhoCoverAdjacentTopics(): void {
		$docs = [
			1 => $this->doc(1, 'anna', 'alpha:Alpha,gamma:Gamma'),
			2 => $this->doc(2, 'anna', 'alpha:Alpha,delta:Delta'),
			3 => $this->doc(3, 'ben', 'gamma:Gamma,epsil:Epsilon'),
			4 => $this->doc(4, 'carla', 'zzzz:Unrelated'),
		];
		$cover = [];
		foreach ($docs as $i => $d) {
			$cover[$i][$d['owner']] = Blackout::W_OWNER;
		}
		$s = (new Blackout($docs, $cover))->simulate('anna');
		$ids = array_column($s['successors'], 'id');
		$this->ok(in_array('ben', $ids, true), 'ben shares a term with Anna\'s topic');
		$this->ok(!in_array('carla', $ids, true), 'carla has nothing in common');
		$this->ok(!in_array('anna', $ids, true), 'the person is never her own successor');
		foreach ($s['successors'] as $x) {
			$this->ok($x['share'] >= 0.0 && $x['share'] <= 1.0);
		}
	}

	public function testSoleCoverageDocumentsForDeadlinesAndDecisions(): void {
		[$docs, $cover] = $this->world();
		$s = (new Blackout($docs, $cover))->simulate('anna');
		sort($s['sole']);
		$this->eq([1, 2, 3, 4, 8], $s['sole'], 'documents she owns');
		$this->eq([7], (new Blackout($docs, $cover))->simulate('carla')['sole'], 'carla owns 7; in doc 4 she is only a contact next to the owner');
		$cover[9] = ['dora' => Blackout::W_REF];
		$docs[9] = $this->doc(9, '', 'dora:Dora');
		$this->eq([9], (new Blackout($docs, $cover))->simulate('dora')['sole'], 'a contact person of an ownerless file is its only coverage');
	}

	public function testSeverityShareAndExposureBounds(): void {
		$this->eq('low', Blackout::severity(0.0, 0));
		$this->eq('low', Blackout::severity(0.03, 1));
		$this->eq('medium', Blackout::severity(0.04, 0));
		$this->eq('medium', Blackout::severity(0.0, 2));
		$this->eq('high', Blackout::severity(0.12, 0));
		$this->eq('high', Blackout::severity(0.0, 5));
		$this->eq('critical', Blackout::severity(0.25, 0));
		$this->eq('critical', Blackout::severity(0.0, 10));
		$this->eq(0, Blackout::exposure(0.0));
		$this->eq(100, Blackout::exposure(1.0));
		$this->eq(100, Blackout::exposure(0.5));
		$this->eq(30, Blackout::exposure(0.1));
		$m = new Blackout([], []);
		$this->eq(0.0, $m->share(0, 0), 'empty corpus never divides by zero');
		$this->eq([], $m->people());
	}

	public function testPeopleListIsConsistentWithSimulation(): void {
		[$docs, $cover] = $this->world();
		$m = new Blackout($docs, $cover);
		foreach ($m->people() as $p => $x) {
			$s = $m->simulate($p);
			$this->eq($x['exclusive'], count($s['orphaned']), $p . ': exclusive topics = orphaned topics');
			$this->eq($x['docs'], count($s['docsAffected']), $p . ': docs');
			$this->eq(Blackout::exposure($s['share']), Blackout::exposure($m->share($x['lost'], $x['weak'])), $p . ': same exposure');
			$this->ok($s['share'] >= 0.0 && $s['share'] <= 1.0);
		}
	}

	public function testEveryDocumentBelongsToExactlyOneTopic(): void {
		$docs = [];
		$cover = [];
		for ($i = 1; $i <= 60; $i++) {
			$docs[$i] = $this->doc($i, 'u' . ($i % 4), 'common:Common,grp' . ($i % 7) . ':Gruppe' . ($i % 7) . ',own' . $i . ':Own' . $i);
			$cover[$i]['u' . ($i % 4)] = Blackout::W_OWNER;
		}
		$m = new Blackout($docs, $cover);
		$seen = [];
		foreach ($m->topics() as $t) {
			foreach ($t['docs'] as $d) {
				$this->ok(!isset($seen[$d]), 'document ' . $d . ' is in one topic only');
				$seen[$d] = true;
			}
		}
		$this->eq(60, count($seen), 'no document is lost');
	}

	public function testGarbageInputDoesNotCrash(): void {
		$m = new Blackout([1 => ['id' => 1, 'name' => '', 'mtime' => 0, 'owner' => '', 'top' => ',:,::,a:'], 2 => ['id' => 2, 'name' => 'x.md', 'mtime' => 0, 'owner' => 'z', 'top' => '']], [1 => [], 2 => ['z' => 3]]);
		$this->eq(['z'], array_keys($m->people()));
		$this->eq([], $m->simulate('nobody')['docsAffected']);
	}

	public function testDocumentsWithoutSharedTermsGroupByFolder(): void {
		$docs = [];
		$cover = [];
		foreach ([1, 2, 3] as $i) {
			$docs[$i] = $this->doc($i, 'anna', 'uniq' . $i . ':Eigen' . $i) + ['folder' => 'Projects/Atlas'];
			$cover[$i]['anna'] = Blackout::W_OWNER;
		}
		$docs[4] = $this->doc(4, 'anna', 'solo:Einzel') + ['folder' => ''];
		$cover[4]['anna'] = Blackout::W_OWNER;
		$m = new Blackout($docs, $cover);
		$labels = array_column($m->topics(), 'label');
		sort($labels);
		$this->eq(['Atlas', 'Einzel'], $labels, 'three folder mates form one topic, the loose file stays alone');
		$this->eq(2, $m->people()['anna']['exclusive']);
	}
}
