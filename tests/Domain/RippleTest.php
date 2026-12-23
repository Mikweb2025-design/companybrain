<?php

declare(strict_types=1);

namespace OCA\CompanyBrain\Tests\Domain;

use OCA\CompanyBrain\Domain\Ripple;
use OCA\CompanyBrain\Domain\Storyline;
use OCA\CompanyBrain\Tests\TestCase;

final class RippleTest extends TestCase {
	/** @param array<int,array{0:string,1:string}> $docs [day, sentence] */
	private function thread(array $docs): array {
		$points = [];
		$n = 0;
		foreach ($docs as $i => [$day, $text]) {
			foreach (Storyline::docValues([$text], ['halden'], $n) as $v) {
				$points[] = $v + ['doc' => $i + 1, 'day' => $day, 'src' => 'name'];
			}
		}
		$t = Storyline::threads($points);
		return array_merge($t['threads'], $t['singles'])[0];
	}

	private function states(array $places): array {
		return array_column($places, 'status');
	}

	private function price(): array {
		return $this->thread([['2024-01-01', 'The price is 40 €/t.'], ['2025-01-01', 'The price is 45 €/t.'], ['2025-06-01', 'The price is 48 €/t from 1.1.2030.']]);
	}

	public function testCurrentAndAnnounced(): void {
		$c = Ripple::current($this->price(), '2026-12-23');
		$this->eq(45.0, (float)$c['now']['shown']);
		$this->eq(48.0, (float)$c['next']['shown']);
		$c = Ripple::current($this->price(), '2030-01-01');
		$this->eq(48.0, (float)$c['now']['shown'], 'on the day it applies it is current (year end)');
		$this->eq(null, $c['next']);
		$c = Ripple::current($this->price(), '2029-12-31');
		$this->eq(45.0, (float)$c['now']['shown']);
		$only = $this->thread([['2024-01-01', 'Draft: the price might be 50 €.']]);
		$this->eq(50.0, (float)Ripple::current($only, '2026-01-01')['now']['shown'], 'only a proposal: shown, nothing else to take');
	}

	public function testPlacesAreClassified(): void {
		$t = $this->price();
		$c = Ripple::current($t, '2026-12-23');
		$to = Ripple::parse('52', $c['now']);
		$p = Ripple::places(['The price is 45 €/t.', 'The price is 40 €/t.', 'The price is 52 €/t.', 'The price is 30 €/t.', 'We invoice 45 € per tonne.',
			'Draft: a price of 60 €/t.', 'A pallet weighs 45 kg.', 'The discount is 45 %.', 'Nothing here.'], ['halden'], $t, $c['now'], $to, 20);
		$this->eq(['change', 'stale', 'ok', 'other', 'check', 'proposal'], $this->states($p));
		$this->eq('45 €', substr($p[0]['text'], $p[0]['pos'], $p[0]['len']), 'the figure is found in the sentence');
		$this->eq('45 €', substr($p[4]['text'], $p[4]['pos'], $p[4]['len']));
	}

	public function testFromToMarksTheSecondFigure(): void {
		$t = $this->price();
		$c = Ripple::current($t, '2026-12-23');
		$s = 'The price rises from 40 €/t to 45 €/t.';
		$p = Ripple::places([$s], ['halden'], $t, $c['now'], Ripple::parse('52', $c['now']));
		$this->eq('45 €', substr($s, $p[0]['pos'], $p[0]['len']));
	}

	public function testAuditModeOnlyFindsWhatIsAlreadyWrong(): void {
		$t = $this->price();
		$c = Ripple::current($t, '2026-12-23');
		$p = Ripple::places(['The price is 45 €/t.', 'We invoice 45 € per tonne.', 'We invoice 40 € per tonne.'], ['halden'], $t, $c['now'], $c['now']);
		$this->eq(['ok', 'check'], $this->states($p), 'the current figure without label is fine when nothing changes');
	}

	public function testDates(): void {
		$t = $this->thread([['2026-06-01', 'The delivery date is 2026-09-04.'], ['2026-08-01', 'The delivery date is 2026-09-25.']]);
		$c = Ripple::current($t, '2026-12-23');
		$to = Ripple::parse('2027-01-15', $c['now']);
		$s = 'Trucks arrive on 25.09.2026.';
		$p = Ripple::places(['The delivery date is 2026-09-25.', $s], ['halden'], $t, $c['now'], $to);
		$this->eq(['change', 'check'], $this->states($p));
		$this->eq('25.09.2026', substr($s, $p[1]['pos'], $p[1]['len']));
		$this->eq(null, Ripple::parse('soon', $c['now']));
		$this->eq(null, Ripple::parse('2027-02-30', $c['now']));
	}

	public function testParseKeepsTheUnitOfTheValue(): void {
		$this->eq(1250.5, Ripple::parse('1.250,50 €', ['kind' => 'cur', 'unit' => 'EUR'])['shown']);
		$this->eq(180.0, Ripple::parse('6', ['kind' => 'time', 'unit' => 'month'])['value']);
		$this->eq(null, Ripple::parse('abc', ['kind' => 'cur', 'unit' => 'EUR']));
		$this->eq(null, Ripple::parse('', ['kind' => 'cur', 'unit' => 'EUR']));
	}

	public function testRecordsAreNotToBeEdited(): void {
		$this->ok(Ripple::isRecord('Minutes_Halden.md', ''));
		$this->ok(Ripple::isRecord('a.md', "# Protokoll 12.03.2026\n"));
		$this->ok(!Ripple::isRecord('Price list.md', "# Price list\n"));
		$this->eq('record', Ripple::worst(['ok', 'change'], true));
		$this->eq('change', Ripple::worst(['check', 'change'], false));
		$this->eq('ok', Ripple::worst(['ok'], true));
		$this->eq('ok', Ripple::worst([], false));
	}

	public function testChecklistIsNeverASourceAgainAndCannotBuildLinks(): void {
		foreach (['it', 'de', 'en'] as $lang) {
			$md = Ripple::markdown(['q' => 'Halden [x](http://evil)', 'today' => '2026-12-23', 'notes' => ['truncated' => false],
				'ripple' => ['label' => 'Price', 'audit' => false, 'current' => '45 €', 'target' => '52 €', 'docs' => [
					['id' => 7, 'status' => 'change', 'name' => '<b>a](x).md', 'url' => '/f/7', 'ownerName' => '', 'hits' => [['pre' => 'The price is ', 'fig' => '45 €', 'post' => '.']]],
				]]], $lang, [7]);
			$this->ok(Storyline::isExport($md, false), $lang . ': recognised as export');
			$this->ok(str_contains($md, '- [x] '), 'tick kept');
			$this->ok(!str_contains($md, '](http://evil)') && !str_contains($md, '<b>'));
		}
	}
}
