<?php

declare(strict_types=1);

namespace OCA\CompanyBrain\Tests\Domain;

use OCA\CompanyBrain\Domain\Briefing;
use OCA\CompanyBrain\Tests\TestCase;

final class BriefingTest extends TestCase {
	public function testTermsDropStopWords(): void {
		$terms = Briefing::terms('What did we decide about the Rossi contract?');
		$this->ok(in_array('ross', $terms, true), 'rossi kept (stemmed)');
		$this->ok(in_array('contract', $terms, true), 'contract kept');
		$this->ok(!in_array('the', $terms, true), 'stop word dropped');
		$this->eq([], Briefing::terms('   '), 'empty question has no terms');
	}

	public function testMatchesNeedsTopicOverlap(): void {
		$terms = Briefing::terms('Preis Rossi');
		$this->ok(Briefing::matches($terms, 'Der Preis mit Rossi liegt bei 100 EUR'));
		$this->ok(!Briefing::matches($terms, 'Logistik und Zoll'));
		$this->ok(!Briefing::matches([], 'Preis Rossi'));
	}

	public function testFilterKeepsOrderAndLimit(): void {
		$items = [
			['text' => 'Preis Rossi 100', 'name' => 'a'],
			['text' => 'Zoll', 'name' => 'b'],
			['text' => 'Preis Rossi 120', 'name' => 'c'],
			['text' => 'Preis Rossi 130', 'name' => 'd'],
		];
		$out = Briefing::filter($items, Briefing::terms('Preis Rossi'), static fn ($x) => $x['text'], 2);
		$this->eq(2, count($out));
		$this->eq('a', $out[0]['name']);
		$this->eq('c', $out[1]['name']);
	}

	public function testSummaryFlagsEmptyBriefing(): void {
		$empty = Briefing::summary(['decisions' => [], 'deadlines' => [], 'conflicts' => [], 'people' => [], 'experts' => [], 'sources' => []]);
		$this->ok($empty['empty']);
		$full = Briefing::summary([
			'decisions' => [['text' => 'x']],
			'deadlines' => [['text' => 'y']],
			'conflicts' => [['label' => 'z']],
			'people' => [['name' => 'Anna']],
			'experts' => [['name' => 'Ben', 'docs' => 2]],
			'sources' => [['id' => 1]],
		]);
		$this->ok(!$full['empty']);
		$this->eq(1, $full['decisions']);
		$this->eq(2, $full['people']);
	}

	public function testMarkdownContainsAllSections(): void {
		$md = Briefing::markdown([
			'decisions' => [['text' => 'Wir nehmen Rossi.', 'date' => '2026-01-02', 'doc' => ['name' => 'notiz.md']]],
			'deadlines' => [['text' => 'Vertrag läuft aus', 'date' => '2026-06-30', 'doc' => ['name' => 'vertrag.pdf']]],
			'conflicts' => [['label' => 'Preis', 'values' => [['value' => '100', 'doc' => ['name' => 'a.pdf']], ['value' => '120', 'doc' => ['name' => 'b.pdf']]]]],
			'people' => [['name' => 'Anna', 'role' => 'Einkauf']],
			'experts' => [['name' => 'Ben', 'docs' => 3]],
			'sources' => [['name' => 'notiz.md']],
		], 'Rossi');
		$this->ok(str_contains($md, '# Rossi'));
		$this->ok(str_contains($md, '## Decisions (1)'));
		$this->ok(str_contains($md, 'Wir nehmen Rossi.'));
		$this->ok(str_contains($md, '## Deadlines (1)'));
		$this->ok(str_contains($md, '100 (a.pdf) vs 120 (b.pdf)'));
		$this->ok(str_contains($md, 'Anna (Einkauf)'));
		$this->ok(str_contains($md, 'Ben (3)'));
		$this->ok(str_contains($md, '## Sources (1)'));

		$none = Briefing::markdown(['decisions' => [], 'deadlines' => [], 'conflicts' => [], 'people' => [], 'experts' => [], 'sources' => []], 'Leer');
		$this->ok(str_contains($none, '## Decisions (0)'));
		$this->ok(str_contains($none, '- none'));
	}
}
