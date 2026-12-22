<?php

declare(strict_types=1);

namespace OCA\CompanyBrain\Tests\Domain;

use OCA\CompanyBrain\Domain\Values;
use OCA\CompanyBrain\Tests\TestCase;

final class ValuesTest extends TestCase {
	/** @return string "concept value unit" of every statement, joined */
	private function read(string $s, int &$amb = 0): string {
		return implode('; ', array_map(static fn ($v) => $v['concept'] . ' ' . $v['shown'] . ' ' . $v['unit'], Values::read($s, [], $amb)));
	}

	public function testPlainStatementsInThreeLanguages(): void {
		$this->eq('price 40 EUR', $this->read('The price is 40 €/t.'));
		$this->eq('hourly 95 EUR', $this->read('Der Stundensatz beträgt 95 €.'));
		$this->eq('notice 3 month', $this->read('Il preavviso è di 3 mesi.'));
		$this->eq('notice 3 month', $this->read('Kündigungsfrist: 3 Monate.'));
		$this->eq('discount 2 %', $this->read('The discount is 2 % for large orders.'));
	}

	public function testAChangeYieldsTheNewValue(): void {
		$this->eq('price 45 EUR', $this->read('The price rises from 40 €/t to 45 €/t from 1 April 2025.'));
		$this->eq('hourly 105 EUR', $this->read('Es wurde beschlossen, dass der Stundensatz ab 1.7.2025 von 95 auf 105 € steigt.'));
		$v = Values::read('The price is 45 €/t from 2025-04-01.', []);
		$this->eq('2025-04-01', $v[0]['valid']);
		$this->eq('t', $v[0]['per']);
	}

	public function testNothingIsGuessed(): void {
		foreach (['The price is between 40 and 45 €.', 'Der Preis steigt um 5 €.', 'The price is not 40 €.', 'Kein Preis unter 40 €.', 'We met 40 people about the price.', 'The notice period is 40 €.', 'Lieferung erfolgt.', 'The price is up.', ''] as $s) {
			$this->eq('', $this->read($s), $s);
		}
	}

	public function testProposalsAreMarkedTentative(): void {
		$v = Values::read('Halden asks for a price of 52 €/t.', []);
		$this->eq(['tentative'], $v[0]['flags']);
		$this->eq([], Values::read('The agreed price is 48 €/t.', [])[0]['flags']);
	}

	public function testDates(): void {
		$v = Values::read('The delivery date moved from 2024-06-14 to 2024-07-05.', []);
		$this->eq(1, count($v));
		$this->eq('date', $v[0]['kind']);
		$this->eq(intdiv(gmmktime(0, 0, 0, 7, 5, 2024), 86400), (int)$v[0]['value']);
	}
}
