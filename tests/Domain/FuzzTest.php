<?php

declare(strict_types=1);

namespace OCA\CompanyBrain\Tests\Domain;

use OCA\CompanyBrain\Domain\Dates;
use OCA\CompanyBrain\Domain\Extractor;
use OCA\CompanyBrain\Domain\Snippet;
use OCA\CompanyBrain\Domain\Tokenizer;
use OCA\CompanyBrain\Tests\TestCase;

/** Hostile document text (the extractor runs on every file of every user) must never hang or exhaust memory. */
final class FuzzTest extends TestCase {
	private function fast(string $name, callable $f, float $max = 5.0): void {
		$t0 = microtime(true);
		$f();
		$el = microtime(true) - $t0;
		$this->ok($el < $max, "$name took " . round($el, 2) . ' s');
	}

	public function testPathologicalInputs(): void {
		$cases = [
			'one huge word' => str_repeat('a', 120000),
			'digits' => str_repeat('1', 120000),
			'no spaces dots' => str_repeat('a.', 60000),
			'sentences' => str_repeat('A. B ', 24000),
			'price words' => str_repeat('Preis ', 20000) . ' 5 EUR',
			'hyphens' => str_repeat('a-', 60000),
			'names' => str_repeat('Anna Maria Rossi ', 7000),
			'role names' => str_repeat('Ansprechpartner Aa Bb ', 5000) . ' x',
			'capitalised' => str_repeat('Aaaa ', 24000) . 'ist Ansprechpartner',
			'dates' => str_repeat('12.12.', 20000),
			'slashes' => str_repeat('1/', 60000),
			'amounts' => str_repeat('1.000,00 ', 13000) . 'Preis: 5 EUR',
			'unicode' => str_repeat('ÄÖÜß€', 24000),
			'newlines' => str_repeat("\n", 120000),
			'decisions' => str_repeat('Wir haben beschlossen etwas. ', 4000),
		];
		foreach ($cases as $name => $text) {
			$this->fast("extract $name", function () use ($text) {
				Extractor::decisions($text);
				Extractor::deadlines($text);
				Extractor::facts($text);
				Extractor::contacts($text);
			});
			$this->fast("tokenize $name", function () use ($text) {
				Tokenizer::counts($text);
				Dates::all($text);
				Snippet::best($text, ['preis', 'wort']);
			});
		}
	}

	public function testMarkEscapesEveryHtmlCharacter(): void {
		$out = Snippet::mark('<img src=x onerror=alert(1)> "q" \'s\' & <script>preis</script>', Tokenizer::tokens('preis'));
		$this->ok(!str_contains($out, '<img') && !str_contains($out, '<script'), 'no raw tag survives');
		$this->ok(str_contains($out, '<mark>preis</mark>'), 'the highlighted term is wrapped');
		$this->ok(!preg_match('/<(?!\/?mark>)/', $out), 'only <mark> tags are ever emitted');
	}
}
