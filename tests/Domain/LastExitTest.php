<?php

declare(strict_types=1);

namespace OCA\CompanyBrain\Tests\Domain;

use OCA\CompanyBrain\Domain\LastExit;
use OCA\CompanyBrain\Domain\Storyline;
use OCA\CompanyBrain\Tests\TestCase;

final class LastExitTest extends TestCase {
	private const DE = "Wartungsvertrag\nLaufzeit bis 31. Dezember 2027. Der Vertrag verlängert sich um jeweils 12 Monate, wenn er nicht\nmit einer Frist von drei Monaten zum Laufzeitende gekündigt wird. Die Gebühr beträgt 1.200 € pro Monat.";
	private const IT = 'Contratto di assistenza. Decorrenza dal 01/03/2025, durata 24 mesi. Il contratto si rinnova tacitamente di anno in anno salvo disdetta con preavviso di 90 giorni. Canone: € 480 al mese.';
	private const EN = 'Software agreement. The agreement is valid until 2027-06-30 and renews automatically for successive 12-month periods unless terminated with 60 days’ written notice. The fee is EUR 6,000 per year.';

	private function plan(string $text, string $today): ?array {
		$c = LastExit::read('x.txt', $text);
		return $c === null ? null : LastExit::plan($c, $today);
	}

	public function testGerman(): void {
		$c = LastExit::read('Wartungsvertrag.md', self::DE);
		$this->eq([3, 'm'], $c['notice']);
		$this->eq('2027-12-31', $c['end']);
		$this->eq(true, $c['renews']);
		$this->eq(12, $c['renewMonths']);
		$this->eq(1200.0, $c['fee']);
		$this->eq('de', $c['lang']);
		$p = LastExit::plan($c, '2026-12-30');
		$this->eq('2027-09-30', $p['deadline']);
		$this->eq('renews', $p['state']);
		$this->eq(274, $p['days']);
		$this->eq(14400.0, $p['stake']);
		$this->eq(['2028-09-30', '2029-09-30', '2030-09-30'], $p['next']);
	}

	public function testItalianEndIsComputedFromStartAndLength(): void {
		$c = LastExit::read('contratto.txt', self::IT);
		$this->eq('2027-02-28', $c['end']);
		$this->eq('computed', $c['endFrom']);
		$this->eq([90, 'd'], $c['notice']);
		$this->eq(12, $c['renewMonths']);
		$this->eq(480.0, $c['fee']);
		$this->eq('it', $c['lang']);
		$this->eq('2026-11-30', LastExit::lastDay($c['end'], $c['notice']));
		$p = LastExit::plan($c, '2026-12-30');
		$this->eq('2027-02-28', $p['locked'], 'window of the running term is closed');
		$this->eq('2026-11-30', $p['missed']);
		$this->eq('2028-02-29', $p['end'], 'leap year end of February');
		$this->eq('2027-12-01', $p['deadline']);
	}

	public function testEnglish(): void {
		$c = LastExit::read('agreement.txt', self::EN);
		$this->eq([60, 'd'], $c['notice']);
		$this->eq('2027-06-30', $c['end']);
		$this->eq(12, $c['renewMonths']);
		$this->eq(500.0, $c['fee']);
		$this->eq('2027-05-01', LastExit::plan($c, '2026-12-30')['deadline']);
	}

	public function testArithmetic(): void {
		$this->eq('2027-09-30', LastExit::lastDay('2027-12-31', [3, 'm']));
		$this->eq('2027-12-03', LastExit::lastDay('2027-12-31', [28, 'd']));
		$this->eq('2026-02-28', LastExit::lastDay('2026-03-31', [1, 'm']));
		$this->eq('2028-02-29', LastExit::lastDay('2028-03-31', [1, 'm']));
		$this->eq('2026-12-31', LastExit::lastDay('2027-01-31', [1, 'm']));
		$this->eq('2026-03-28', LastExit::lastDay('2026-03-31', [3, 'd']), 'across the DST change');
	}

	public function testDeadlineTodayStillCounts(): void {
		$this->eq(0, $this->plan(self::DE, '2027-09-30')['days']);
		$p = $this->plan(self::DE, '2027-10-01');
		$this->eq('2028-09-30', $p['deadline']);
		$this->eq('2027-12-31', $p['locked']);
	}

	public function testRenewedSeveralTimes(): void {
		$p = $this->plan(self::DE, '2030-05-01');
		$this->eq(3, $p['rolled'] + 0);
		$this->eq('2030-12-31', $p['end']);
		$this->eq(null, $p['locked']);
	}

	public function testFixedPassedAndEnded(): void {
		$t = 'Der Mietvertrag ist befristet bis 30.06.2027. Kündigungsfrist: 3 Monate.';
		$this->eq('fixed', $this->plan($t, '2026-12-30')['state']);
		$this->eq('passed', $this->plan($t, '2027-05-01')['state']);
		$this->eq(null, $this->plan($t, '2027-07-01'));
		$no = 'Laufzeit bis 30.06.2027. Der Vertrag verlängert sich nicht automatisch. Kündigungsfrist: 1 Monat.';
		$this->eq(false, LastExit::read('a', $no)['renews']);
		$this->eq(null, $this->plan($no, '2027-07-01'));
	}

	public function testRenewalOfUnknownLengthAssumesNothing(): void {
		$t = 'Laufzeit bis 30.06.2025. Der Vertrag verlängert sich automatisch. Kündigungsfrist: 1 Monat.';
		$p = $this->plan($t, '2026-12-30');
		$this->eq('open', $p['state']);
		$this->eq(null, $p['deadline']);
	}

	public function testOpenEnded(): void {
		$p = $this->plan('Der Vertrag ist unbefristet und kann mit einer Frist von 4 Wochen zum Quartalsende gekündigt werden.', '2026-12-30');
		$this->eq(['flex', '2027-03-31', '2027-03-03'], [$p['state'], $p['end'], $p['deadline']]);
		$p = $this->plan('Il contratto prevede la disdetta con preavviso di 1 mese entro la fine del mese.', '2026-12-30');
		$this->eq(['flex', '2027-01-31', '2026-12-31'], [$p['state'], $p['end'], $p['deadline']]);
		$p = $this->plan('Either party may terminate at any time with 30 days notice.', '2026-12-30');
		$this->eq(['anytime', '2027-01-29', null], [$p['state'], $p['end'], $p['deadline']]);
	}

	public function testNothingIsInvented(): void {
		foreach (['', 'Der Preis beträgt 40 €.', 'Bitte 3 Monate vor dem Urlaub Bescheid sagen.', 'We cancel the meeting on 2027-01-01.', 'Die Kündigung ist eingegangen.'] as $t) {
			$this->eq(null, LastExit::read('a', $t), $t);
		}
		$this->eq('open', $this->plan('Die Kündigungsfrist beträgt 6 Wochen.', '2026-12-30')['state']);
		$c = LastExit::read('a', 'Kündigungsfrist: 1 Monat. Die Miete beträgt 100 € pro Monat. Nebenkosten 30 € pro Monat.');
		$this->eq(null, $c['fee'], 'two different amounts: none is picked');
	}

	public function testLongestNoticeAndLatestEndAreFlagged(): void {
		$c = LastExit::read('a', 'Kündigungsfrist: 1 Monat. Kündigungsfrist: 6 Monate. Laufzeit bis 31.12.2027. Laufzeit bis 31.12.2028.');
		$this->eq([6, 'm'], $c['notice']);
		$this->eq('2028-12-31', $c['end']);
		$this->eq(['notices', 'ends'], $c['flags']);
	}

	public function testLetterIsAnExportAndCarriesNoMarkup(): void {
		$c = LastExit::read('<b>Angebot</b>.md', self::DE);
		$x = LastExit::plan($c, '2026-12-30') + $c;
		$md = LastExit::letter($x, '2026-12-30', 'it');
		$this->ok(Storyline::isExport($md), 'never becomes a source');
		$this->ok(str_contains($md, 'zum 31.12.2027'), 'letter in the language of the contract');
		$this->ok(str_contains($md, '30.09.2027'));
		$this->ok(!str_contains($md, '<b>'));
		$this->ok($c['draft']);
	}

	public function testWeekend(): void {
		$this->eq('sat', LastExit::weekend('2027-01-02'));
		$this->eq('sun', LastExit::weekend('2027-01-03'));
		$this->eq(null, LastExit::weekend('2027-01-04'));
		$this->eq(null, LastExit::weekend(null));
	}
}
