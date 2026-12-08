<?php

declare(strict_types=1);

namespace OCA\CompanyBrain\Tests\Domain;

use OCA\CompanyBrain\Domain\Amounts;
use OCA\CompanyBrain\Domain\Bm25;
use OCA\CompanyBrain\Domain\Conflicts;
use OCA\CompanyBrain\Domain\Dates;
use OCA\CompanyBrain\Domain\Extractor;
use OCA\CompanyBrain\Domain\Snippet;
use OCA\CompanyBrain\Domain\Tokenizer;
use OCA\CompanyBrain\Domain\Top;
use OCA\CompanyBrain\Tests\TestCase;

class DomainTest extends TestCase {
	public function testTokenizerFoldsAndStems(): void {
		$this->eq(Tokenizer::norm('Verträge'), Tokenizer::norm('Vertrag'));
		$this->eq(Tokenizer::norm('contratti'), Tokenizer::norm('contratto'));
		$this->eq(Tokenizer::norm('Preise'), Tokenizer::norm('Preis'));
		$this->eq('', Tokenizer::norm('the'));
		$this->eq('', Tokenizer::norm('und'));
		$this->eq(Tokenizer::tokens('Rossi contratti'), Tokenizer::tokens('il contratto di Rossi') === [] ? [] : array_reverse(Tokenizer::tokens('il contratto di Rossi')));
		$this->ok(Tokenizer::norm('2026') === '2026');
	}

	public function testDates(): void {
		$this->eq('2026-03-12', Dates::find('Am 12.03.2026 beschlossen'));
		$this->eq('2026-03-12', Dates::find('il 12 marzo 2026'));
		$this->eq('2026-03-12', Dates::find('on 2026-03-12'));
		$this->eq('2026-03-05', Dates::find('5. März 2026'));
		$this->eq(null, Dates::find('Version 1.2.3'));
		$this->eq(null, Dates::find('31.02.2026'));
	}

	public function testAmounts(): void {
		$this->eq(1200.5, Amounts::number('1.200,50'));
		$this->eq(1200.5, Amounts::number('1,200.50'));
		$this->eq(40.0, Amounts::number('40'));
		$this->eq(12.5, Amounts::number('12,5'));
		$this->eq(1200.0, Amounts::number('1.200'));
		$this->eq(['EUR', 40.0], Amounts::withUnit('40', '€'));
		$this->eq(['month', 24.0], Amounts::withUnit('2', 'Jahre'));
		$this->eq(null, Amounts::withUnit('40', 'xyz'));
	}

	public function testDecisions(): void {
		$t = "Protokoll vom 12.03.2026\nTeilnehmer: A, B.\nWir haben beschlossen, den Lieferanten Rossi ab Mai zu wechseln.\nEs wurde viel diskutiert.\nAbbiamo deciso di rinnovare il contratto con Bianchi per due anni.\nDecision: go with option B.";
		$d = Extractor::decisions($t);
		$this->eq(3, count($d));
		$this->eq('2026-03-12', $d[0]['date']);
		$this->ok(str_contains($d[1]['text'], 'Bianchi'));
		$this->eq([], Extractor::decisions('Was ist die Entscheidung?'));
	}

	public function testDeadlines(): void {
		$d = Extractor::deadlines("Der Vertrag läuft aus am 31.12.2026. Kündigungsfrist bis zum 30.09.2026.\nNichts weiter am 01.01.2025.");
		$this->eq(2, count($d));
		$this->eq('2026-12-31', $d[0]['date']);
	}

	public function testFacts(): void {
		$f = Extractor::facts("Listenpreis: 40 €. Der Rabatt beträgt 10 %. Kündigungsfrist: 3 Monate. Preis 2026 ohne Einheit.");
		$this->eq(3, count($f));
		$this->eq('EUR', $f[0]['unit']);
		$this->eq(40.0, $f[0]['value']);
		$this->eq('%', $f[1]['unit']);
		$this->eq('month', $f[2]['unit']);
	}

	public function testBm25AndSnippet(): void {
		$rows = [[1, 'contratt', 3], [1, 'rossi', 2], [2, 'contratt', 1]];
		$r = Bm25::rank(['contratt', 'rossi'], $rows, [1 => 100, 2 => 100, 3 => 100], 3, 100.0);
		$this->eq([1, 2], array_keys($r));
		$this->eq([], Bm25::rank([], $rows, [], 3, 100.0));
		$q = Tokenizer::tokens('prezzo Rossi');
		$s = Snippet::best("Introduzione generale. Il prezzo concordato con Rossi è di 40 € a pezzo. Chiusura.", $q);
		$this->eq(1, count($s));
		$this->ok(str_contains(Snippet::mark($s[0]['text'], $q), '<mark>Rossi</mark>'));
		$this->ok(str_contains(Snippet::mark('<b>x</b> Rossi', $q), '&lt;b&gt;'), 'escaped');
	}

	public function testConflicts(): void {
		$facts = [
			['file_id' => 1, 'key' => 'listenprei', 'unit' => 'EUR', 'value' => 40.0, 'text' => 'a', 'label' => 'Listenpreis'],
			['file_id' => 2, 'key' => 'listenprei', 'unit' => 'EUR', 'value' => 45.0, 'text' => 'b', 'label' => 'Listenpreis'],
			['file_id' => 3, 'key' => 'listenprei', 'unit' => 'EUR', 'value' => 99.0, 'text' => 'c', 'label' => 'Listenpreis'],
		];
		$top = [1 => ['rossi', 'pumpe', 'serie'], 2 => ['rossi', 'pumpe', 'angebot'], 3 => ['andere', 'sache']];
		$c = Conflicts::find($facts, $top);
		$this->eq(1, count($c));
		$this->eq(2, count($c[0]['values']), 'unrelated file ignored');
		$this->eq([], Conflicts::find($facts, [1 => ['x'], 2 => ['y'], 3 => ['z']]));
	}

	public function testCompoundsAndContacts(): void {
		$this->ok(in_array(Tokenizer::norm('Preis'), Tokenizer::tokens('Der Listenpreis steigt'), true), 'Listenpreis contains Preis');
		$this->ok(in_array(Tokenizer::norm('Vertrag'), Tokenizer::tokens('Rahmenvertrag'), true));
		$this->eq([], Tokenizer::heads('preis'), 'a head alone has no head');
		$q = Tokenizer::tokens('Preis');
		$this->ok(str_contains(Snippet::mark('Listenpreis: 40 €', $q), '<mark>Listenpreis</mark>'));
		$c = Extractor::contacts("Ansprechpartner Einkauf: Ben Keller. Anna Weber ist die Projektleiterin für Alpha.");
		$this->eq('Ben Keller', $c[0]['name']);
		$this->eq('Anna Weber', $c[1]['name']);
		$this->eq([], Extractor::contacts('Der Ansprechpartner ist erreichbar.'));
	}

	public function testTop(): void {
		$c = Top::encode(['ross' => 'Rossi', 'homeoffic' => 'Homeoffice']);
		$this->eq('ross:Rossi,homeoffic:Homeoffice', $c);
		$this->eq(['ross', 'homeoffic'], Top::stems($c));
		$this->eq(['Rossi', 'Homeoffice'], Top::labels($c));
		$this->eq(['old'], Top::labels('old'));
		$this->eq([], Top::stems(''));
	}
}
