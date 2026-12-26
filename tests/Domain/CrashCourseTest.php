<?php

declare(strict_types=1);

namespace OCA\CompanyBrain\Tests\Domain;

use OCA\CompanyBrain\Domain\CrashCourse as C;
use OCA\CompanyBrain\Domain\Storyline;
use OCA\CompanyBrain\Tests\TestCase;

final class CrashCourseTest extends TestCase {
	/** @param array<int,array{0:string,1:string,2?:int}> $texts id => [day, text, words] */
	private function story(array $texts, string $today = '2026-12-26', array $decisions = []): array {
		$topic = Storyline::topic('Halden');
		$points = [];
		$docs = [];
		foreach ($texts as $id => [$day, $text]) {
			$docs[] = ['id' => $id, 'name' => $id . '.md', 'url' => '/f/' . $id, 'day' => $day, 'ownerName' => '', 'words' => $texts[$id][2] ?? 50];
			$amb = 0;
			foreach (Storyline::docValues(\OCA\CompanyBrain\Domain\Extractor::sentences($text), $topic, $amb) as $v) {
				$points[] = $v + ['doc' => $id, 'day' => $day, 'src' => 'name'];
			}
		}
		$t = Storyline::threads($points);
		return ['q' => 'Halden', 'today' => $today, 'docs' => $docs, 'threads' => $t['threads'], 'singles' => $t['singles'], 'decisions' => $decisions, 'people' => [], 'notes' => ['truncated' => false, 'copies' => 0]];
	}

	public function testEmptyAndNoFacts(): void {
		$c = C::build($this->story([]), 'en');
		$this->eq([true, 'docs'], [$c['empty'], $c['reason']]);
		$c = C::build($this->story([1 => ['2026-01-01', 'Halden is nice.']]), 'en');
		$this->eq([true, 'facts'], [$c['empty'], $c['reason']]);
		$this->eq([], $c['steps']);
		$this->eq(1, $c['notes']['docs']);
	}

	public function testOneDocument(): void {
		$c = C::build($this->story([1 => ['2026-01-01', 'Halden price is 45 €/t.']]), 'en');
		$this->eq([1], array_column($c['steps'], 'id'));
		$this->eq([0], $c['steps'][0]['learn']);
		$this->eq('45 €/t', $c['items'][0]['value']);
	}

	public function testPathCoversTodayNotHistory(): void {
		$c = C::build($this->story([
			1 => ['2024-01-10', 'Halden price is 40 €/t.'],
			2 => ['2025-01-10', 'Halden price is 45 €/t.'],
			3 => ['2025-06-10', 'Halden price is 45 €/t. Halden notice period is 6 months.'],
			4 => ['2025-07-10', 'Halden notice period is 6 months.'],
		]), 'en');
		$this->eq([3], array_column($c['steps'], 'id'), 'one document holds everything that applies today');
		$this->eq([1], array_column($c['skip'], 'id'), 'the old price is a trap');
		$this->eq(['40 €/t', '45 €/t'], [$c['skip'][0]['stale'][0]['was'], $c['skip'][0]['stale'][0]['now']]);
		$this->eq(4, count($c['newest']));
		$this->eq($c['weight'], array_sum(array_column($c['newest'], 1)), 'reading everything covers everything');
	}

	public function testTiesShorterThenNewerThenLowerId(): void {
		$items = [['weight' => 4, 'docs' => [1 => 'a', 2 => 'a', 3 => 'a', 4 => 'a']]];
		$d = static fn (int $w, string $day) => ['words' => $w, 'day' => $day];
		$this->eq(2, C::path([1 => $d(2000, '2026-05-01'), 2 => $d(100, '2025-01-01'), 3 => $d(100, '2025-01-01')], $items)[0]['id']);
		$this->eq(3, C::path([2 => $d(100, '2025-01-01'), 3 => $d(100, '2026-01-01')], $items)[0]['id']);
		$this->eq([], C::path([], $items));
		$this->eq([], C::path([1 => $d(1, 'x')], []));
	}

	public function testAnnouncedDisputeProposalAndYearEnd(): void {
		$s = $this->story([
			1 => ['2026-03-01', 'Halden price is 45 €/t.'],
			2 => ['2026-12-20', 'Halden price is 48 €/t from 2027-01-01.'],
			3 => ['2026-03-01', 'Halden price is 46 €/t.'],
			4 => ['2026-12-21', 'Halden asks for a price of 52 €/t.'],
		], '2026-12-31');
		$kinds = array_column(C::items($s, 'en')['items'], 'kind');
		sort($kinds);
		$this->eq(['announced', 'dispute', 'proposal', 'value'], $kinds);
		// one day later the announced price is the one that applies
		$s['today'] = '2027-01-01';
		$f = C::items($s, 'en');
		$this->eq('48 €/t', $f['items'][0]['value']);
		$this->eq('value', $f['items'][0]['kind']);
		$this->ok(isset($f['stale'][1]) && !isset($f['stale'][2]));
	}

	public function testDecisionsAreWeightedByAge(): void {
		$s = $this->story([1 => ['2020-01-01', 'x'], 2 => ['2026-01-01', 'y']], '2026-12-26', [['day' => '2020-01-01', 'text' => 'old', 'doc' => 1], ['day' => '2026-01-01', 'text' => 'new', 'doc' => 2]]);
		$c = C::build($s, 'en');
		$this->eq([2, 1], array_column($c['steps'], 'id'));
		$this->eq(3, $c['weight']);
	}

	public function testADecisionNeverTeachesAnOutdatedValue(): void {
		$s = $this->story([1 => ['2024-01-10', 'Halden price is 40 €/t.'], 2 => ['2026-01-10', 'Halden price is 45 €/t.']], '2026-12-26',
			[['day' => '2024-01-10', 'text' => 'Halden price is 40 €/t.', 'doc' => 1], ['day' => '2026-01-10', 'text' => 'We renew.', 'doc' => 2]]);
		$c = C::build($s, 'en');
		$this->eq(['value', 'decision'], array_column($c['items'], 'kind'));
		$this->eq([2], array_column($c['steps'], 'id'));
	}

	public function testBudgetAndMinutes(): void {
		$this->eq([1, 1, 2], [C::minutes(0), C::minutes(200), C::minutes(201)]);
		$this->eq(1, C::fit([30, 1], 10), 'at least one step');
		$this->eq(2, C::fit([4, 6, 1], 10));
		$this->eq(3, C::fit([4, 6, 1], 0));
		$this->eq(0, C::fit([], 10));
	}

	public function testMarkdownIsSafeAndTicked(): void {
		$s = $this->story([1 => ['2024-01-10', 'Halden price is 40 €/t.'], 2 => ['2026-01-10', 'Halden price is 45 €/t <script>.']]);
		$s['docs'][1]['name'] = '<b>[x](y)|.md';
		$md = C::markdown(C::build($s, 'de'), 'de', 0, [2]);
		$this->ok(str_contains($md, '# Schnelleinstieg: Halden'));
		$this->eq(1, substr_count($md, '- [x] '));
		$this->ok(!str_contains($md, '<script>') && !str_contains($md, '<b>'));
		$this->ok(str_contains($md, '1 von 2 Dokumenten') && str_contains($md, '100%'));
		$this->ok(str_contains($md, 'Nicht zuerst lesen'));
		$this->ok(Storyline::isExport($md), 'a saved plan is never a source');
	}
}
