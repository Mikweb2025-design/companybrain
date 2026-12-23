<?php

declare(strict_types=1);

namespace OCA\CompanyBrain\Tests\Domain;

use OCA\CompanyBrain\Domain\Storyline;
use OCA\CompanyBrain\Domain\XRay;
use OCA\CompanyBrain\Tests\TestCase;

final class XRayTest extends TestCase {
	private const TODAY = '2026-12-23';

	/** @param array<int,array{0:string,1:string}> $docs [day, text] @return array<int,array<string,mixed>> */
	private function threads(array $docs, string $about = 'Halden'): array {
		$points = [];
		foreach ($docs as $i => [$day, $text]) {
			foreach (Storyline::docValues([$text], Storyline::topic($about)) as $v) {
				$points[] = $v + ['doc' => $i + 1, 'day' => $day, 'src' => 'name'];
			}
		}
		$t = Storyline::threads($points);
		return array_merge($t['threads'], $t['singles']);
	}

	private function scan(string $draft, array $docs, string $today = self::TODAY): array {
		return XRay::check(XRay::normalise($draft), Storyline::topic('Halden'), $this->threads($docs), $today);
	}

	private function states(string $draft, array $docs, string $today = self::TODAY): array {
		return array_column($this->scan($draft, $docs, $today)['findings'], 'status');
	}

	private const HISTORY = [['2024-03-05', 'The price is 40 €/t.'], ['2026-03-17', 'The price is 48 €/t.'], ['2026-04-09', 'The price is 48 €/t. The notice period is 6 months.']];

	public function testVerdicts(): void {
		$this->eq(['ok'], $this->states('The price is 48 €/t.', self::HISTORY));
		$this->eq(['old'], $this->states('The price is 40 €/t.', self::HISTORY));
		$this->eq(['wrong'], $this->states('The price is 44 €/t.', self::HISTORY));
		$this->eq(['ok'], $this->states('The notice period is half a year, the notice period is 180 days.', self::HISTORY), 'units are compared, not words');
		$this->eq(['unknown'], $this->states('The discount is 9 %.', self::HISTORY));
		$this->eq(['proposed'], $this->states('The price is 52 €/t.', array_merge(self::HISTORY, [['2026-06-01', 'Halden proposes a price of 52 €/t.']])));
	}

	public function testBeforeAndAfterTheDayAValueStarts(): void {
		$docs = [['2026-01-10', 'The price is 48 €/t.'], ['2026-11-01', 'The price is 52 €/t from 2027-01-01.']];
		$this->eq(['early'], $this->states('The price is 52 €/t.', $docs));
		$this->eq(['ok'], $this->states('The price is 52 €/t from 2027-01-01.', $docs), 'announcing it with its date is right');
		$this->eq(['ok'], $this->states('The price is 48 €/t.', $docs));
		$this->eq(['old'], $this->states('The price is 48 €/t.', $docs, '2027-01-01'), 'the year turns');
		$this->eq(['ok'], $this->states('The price is 52 €/t.', $docs, '2027-01-01'));
	}

	public function testSameDayTwoFiguresIsADispute(): void {
		$docs = [['2026-04-01', 'The price is 48 €/t.'], ['2026-04-01', 'The price is 49 €/t.']];
		$this->eq(['disputed'], $this->states('The price is 48 €/t.', $docs));
		$this->eq(['disputed'], $this->states('The price is 49 €/t.', $docs));
		$this->eq(['wrong'], $this->states('The price is 60 €/t.', $docs));
	}

	public function testDatesAndBareFigures(): void {
		$this->eq(['past'], $this->states('The delivery date is 2026-12-22.', self::HISTORY));
		$this->eq(['unknown'], $this->states('The delivery date is 2026-12-23.', self::HISTORY), 'today is not past');
		$r = $this->scan('We can still do it for 40 € on spot loads. Order 7 pallets on 2027-02-01.', self::HISTORY);
		$this->eq(['look'], array_column($r['findings'], 'status'), 'an old figure without its name');
		$this->eq(1, $r['unchecked'], 'the date nobody knows is counted, not judged');
	}

	public function testPlacesAreExact(): void {
		$draft = XRay::normalise("# Offer\r\n\r\nWe   agreed: the price is 40 €/t.\nThe notice period is 6 months. Grüße: the price is 40 €/t.");
		$r = XRay::check($draft, ['halden'], $this->threads(self::HISTORY), self::TODAY);
		$this->eq(3, count($r['findings']));
		$figs = array_map(static fn ($f) => substr($draft, $f['at'], $f['len']), $r['findings']);
		$this->eq(['40 €', '6 months', '40 €'], $figs);
		$this->ok($r['findings'][2]['at'] > $r['findings'][0]['at'], 'the second copy of a sentence gets its own place');
	}

	public function testEmptyAndNames(): void {
		$this->eq([], $this->states('', self::HISTORY));
		$this->eq(['unknown'], $this->states('The price is 40 €/t.', []), 'no documents: nothing is judged');
		$this->eq(false, XRay::hasFigures('No numbers here.'));
		$this->eq(true, XRay::hasFigures('Price: 5 €'));
		$n = XRay::names("Dear Ms Berg,\nthe offer for Halden Steel: Halden Steel gets a new price on Monday.");
		$this->eq(2, $n['Halden Steel']);
		$this->ok(!isset($n['Dear']) && !isset($n['Monday']) && !isset($n['Offer']));
		$this->eq([], XRay::names(''));
		$this->eq(XRay::MAX_CHARS, mb_strlen(XRay::normalise(str_repeat('ä', XRay::MAX_CHARS + 50))));
	}
}
