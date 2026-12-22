<?php

declare(strict_types=1);

namespace OCA\CompanyBrain\Tests\Domain;

use OCA\CompanyBrain\Domain\Storyline as S;
use OCA\CompanyBrain\Tests\TestCase;

final class StorylineTest extends TestCase {
	/** @param array<int,array{0:int,1:string,2:string}> $docs id, day, sentence */
	private function threads(array $docs): array {
		$pts = [];
		foreach ($docs as [$id, $day, $text]) {
			foreach (S::docValues([$text], ['halden']) as $v) {
				$pts[] = $v + ['doc' => $id, 'day' => $day, 'src' => 'file'];
			}
		}
		return S::threads($pts);
	}

	public function testDaysAcrossYearEndLeapDayAndClockChange(): void {
		$this->eq(1, S::days('2025-12-31', '2026-01-01'));
		$this->eq(2, S::days('2024-02-28', '2024-03-01'));
		$this->eq(1, S::days('2025-03-29', '2025-03-30'));
		$this->eq(1, S::days('2025-10-26', '2025-10-27'));
		$this->eq(0, S::days('2026-01-01', '2026-01-01'));
	}

	public function testPriceThread(): void {
		$t = $this->threads([[1, '2024-03-05', 'The price is 40 €/t.'], [2, '2025-02-10', 'The price is 40 €/t.'], [3, '2025-02-25', 'The price rises from 40 €/t to 45 €/t from 1 April 2025.'], [4, '2026-04-09', 'The agreed price is 48 €/t.']]);
		$this->eq(1, count($t['threads']));
		$p = $t['threads'][0];
		$this->eq([40, 40, 45, 48], array_map(static fn ($x) => (int)$x['shown'], $p['points']));
		$this->eq(2, $p['changes']);
		$this->eq('2025-04-01', $p['points'][2]['at'], 'the day it applies from, not the day of the letter');
		$this->eq('2025-02-25', $p['points'][2]['day']);
	}

	public function testAProposalNeverBecomesTheValue(): void {
		$t = $this->threads([[1, '2025-01-01', 'The price is 45 €/t.'], [2, '2025-02-01', 'Halden asks for a price of 52 €/t.'], [3, '2025-03-01', 'The price is 48 €/t.']]);
		$p = $t['threads'][0];
		$this->eq(1, $p['changes']);
		$this->eq(3.0, (float)$p['points'][2]['delta'], '48 against 45, not against the proposed 52');
	}

	public function testDifferentQuantitiesAreNeverJoined(): void {
		$t = $this->threads([[1, '2025-01-01', 'The price is 45 €/t.'], [2, '2025-02-01', 'The price is 45 $ per hour.'], [3, '2025-03-01', 'The discount is 3 %.']]);
		$this->eq(0, count($t['threads']));
		$this->eq(3, count($t['singles']));
	}

	public function testDeliveryMovedAndNewOrder(): void {
		$t = $this->threads([[1, '2024-04-02', 'The delivery date is 2024-06-14.'], [2, '2024-05-16', 'The delivery date moved from 2024-06-14 to 2024-07-05.'], [3, '2026-06-11', 'The delivery date is 2026-09-04.'], [4, '2026-08-20', 'The delivery date moved from 2026-09-04 to 2026-09-25.']]);
		$p = $t['threads'][0]['points'];
		$this->eq([0, 21, 0, 21], array_map(static fn ($x) => (int)$x['delta'], $p));
		$this->eq([false, false, true, false], array_map(static fn ($x) => (bool)$x['fresh'], $p), 'a date after the old one has passed is a new appointment, not a delay of two years');
	}

	public function testDocDateOrder(): void {
		$this->eq(['2024-03-05', 'name'], S::docDate('Offer 2024-03-05.md', "Date: 2023-01-01\n", '2025-01-01', '2026-01-01'));
		$this->eq(['2024-04-02', 'text'], S::docDate('Contract.md', "# Contract\nDate: 2024-04-02\n", '2025-01-01', '2026-01-01'));
		$this->eq(['2025-01-01', 'file'], S::docDate('Contract.md', "No date\n", '2025-01-01', '2026-01-01'));
		$this->eq('file', S::docDate('Plan 2030-01-01.md', '', '2025-01-01', '2026-01-01')[1], 'a document cannot come from the future');
	}

	public function testQuiet(): void {
		$this->eq([], S::quiet([], '2026-01-01'));
		$q = S::quiet(['2024-01-01', '2024-01-20', '2025-01-20', '2025-02-01'], '2025-03-01');
		$this->eq(1, count($q));
		$this->eq(['2024-01-20', '2025-01-20', 366, false], [$q[0]['from'], $q[0]['to'], $q[0]['days'], $q[0]['open']]);
		$open = S::quiet(['2024-01-01', '2024-02-01'], '2026-01-01');
		$this->eq(true, end($open)['open']);
	}

	public function testPeopleStretchesAndTies(): void {
		$m = static fn ($n, $d, $id) => ['name' => $n, 'uid' => null, 'role' => '', 'day' => $d, 'doc' => $id];
		$this->eq([], S::people([]));
		$p = S::people([$m('Ben Hofer', '2024-01-01', 1), $m('Ben Hofer', '2024-02-01', 2), $m('Ben Hofer', '2025-12-01', 3), $m('Mia Brandt', '2024-02-01', 2)]);
		$this->eq(['Ben Hofer', 'Mia Brandt'], array_column($p, 'name'));
		$this->eq(2, count($p[0]['stretches']), 'two years without a document end a stretch');
		$this->eq(['2024-02-01', '2024-02-01'], [$p[1]['stretches'][0]['from'], $p[1]['stretches'][0]['to']]);
	}

	public function testAsOfFixtureSharedWithTheBrowser(): void {
		$f = json_decode((string)file_get_contents(dirname(__DIR__) . '/fixtures/storyline-asof.json'), true);
		foreach ($f['cases'] as $c) {
			$this->eq($c['expect'], S::asOf($f['story'], $c['day']), $c['day']);
		}
		$this->ok(count($f['cases']) >= 6);
	}

	public function testMarkdownCannotBeHijackedAndHidesTheFuture(): void {
		$s = ['q' => 'x](http://evil) <img src=x>', 'today' => '2026-01-01', 'docs' => [['id' => 1, 'name' => 'a](javascript:1).md', 'url' => '/f/1', 'day' => '2025-01-01', 'src' => 'file', 'changed' => '2025-01-01', 'about' => true, 'ownerName' => '', 'copies' => 0],
			['id' => 2, 'name' => 'later.md', 'url' => '/f/2', 'day' => '2025-06-01', 'src' => 'file', 'changed' => '2025-06-01', 'about' => true, 'ownerName' => '', 'copies' => 0]],
			'decisions' => [['day' => '2025-06-01', 'rec' => '2025-06-01', 'src' => 'file', 'text' => 'LATERDECISION', 'doc' => 2]], 'threads' => [], 'singles' => [], 'people' => [], 'quiet' => [], 'notes' => ['total' => 2, 'truncated' => false, 'ambiguous' => 0, 'copies' => 0]];
		foreach (['it', 'de', 'en'] as $l) {
			$m = S::markdown($s, $l);
			$this->ok(!str_contains($m, '](http://evil') && !str_contains($m, '<img') && !str_contains($m, '](javascript'), 'text of files stays text');
			$this->ok(str_contains($m, 'LATERDECISION'));
			$past = S::markdown($s, $l, '2025-02-01');
			$this->ok(!str_contains($past, 'LATERDECISION') && !str_contains($past, 'later.md'), 'the state of a day shows nothing written later');
		}
	}

	public function testOwnReportsAreNeverSources(): void {
		$s = ['q' => 'Halden', 'today' => '2026-01-01', 'docs' => [], 'decisions' => [], 'threads' => [], 'singles' => [], 'people' => [], 'quiet' => [], 'notes' => ['total' => 0, 'truncated' => false, 'ambiguous' => 0, 'copies' => 0]];
		foreach (['it', 'de', 'en'] as $l) {
			$this->ok(S::isExport(S::markdown($s, $l), false), $l);
		}
		$this->ok(S::isExport("# Übergabe — 2026-01-01\n\n**Von:** Anna") && !S::isExport("# Übergabe — 2026-01-01\n", false));
		$this->ok(!S::isExport("# Storyline: our new film\n\nText") && !S::isExport("# Handover Halden Steel\n") && !S::isExport(''));
	}

	public function testExcerptAndSuggestions(): void {
		$this->eq('', S::excerpt([], ['halden']));
		$this->eq('Halden is late. We wait for news.', S::excerpt(['# Halden note', 'An unrelated first line.', 'Halden is late.', 'We wait for news.'], S::topic('Halden')));
		$this->eq(220, mb_strlen(S::excerpt([str_repeat('ä', 400)], ['x'])));
		$row = static fn ($n, $l, $d) => ['name' => $n, 'mtime' => 86400 * $d, 'labels' => $l];
		$rows = [$row('Offer Halden Steel.md', ['Halden', 'Price'], 1), $row('Meeting Halden Steel.md', ['Halden', 'Lorem'], 90), $row('Halden Steel plan.md', ['Halden', 'Lorem'], 200),
			$row('Lindner a.md', ['Lindner', 'Lorem'], 1), $row('Lindner b.md', ['Lindner'], 50), $row('Readme.md', ['Lindner', 'Readme'], 60)];
		$this->eq(['Halden Steel', 'Lindner'], S::suggest($rows), 'words that only occur inside texts are not topics');
		$this->eq([], S::suggest([]));
	}

	public function testMentionsNeedTheWordsTogether(): void {
		$t = S::topic('Halden Steel');
		$this->ok(S::mentions($t, 'The price of Halden Steel is fixed.'));
		$this->ok(!S::mentions($t, 'The steel price is fixed.'));
		$this->eq([], S::topic('  ,. '));
	}
}
