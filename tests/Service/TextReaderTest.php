<?php

declare(strict_types=1);

namespace OCA\CompanyBrain\Tests\Service;

use OCA\CompanyBrain\Service\TextReader;
use OCA\CompanyBrain\Tests\TestCase;

/** Denial-of-service resistance of the extractor: zip bombs, hanging helpers, pathological markup. */
final class TextReaderTest extends TestCase {
	private function fileWith(string $name, string $content): FakeFile {
		$fs = new FakeFs();
		$f = $fs->home('u')->file($name, $content);
		return $f;
	}

	public function testPlainTextIsReadAndCapped(): void {
		$f = $this->fileWith('a.txt', str_repeat('hello world ', 40000));
		$t = (new TextReader())->read($f);
		$this->ok($t !== null && mb_strlen($t) <= TextReader::MAX_TEXT, 'text is capped at MAX_TEXT');
	}

	public function testZipBombCostsAtMostTheCap(): void {
		if (!class_exists(\ZipArchive::class)) {
			$this->ok(true);
			return;
		}
		// a docx whose document.xml inflates to 200 MB (a sparse file of zero bytes, compresses to about 200 KB)
		$big = tempnam(sys_get_temp_dir(), 'big');
		$h = fopen($big, 'w');
		ftruncate($h, 200 * 1048576);
		fclose($h);
		$tmp = tempnam(sys_get_temp_dir(), 'bomb');
		$z = new \ZipArchive();
		$z->open($tmp, \ZipArchive::OVERWRITE);
		$z->addFile($big, 'word/document.xml');
		$z->close();
		unlink($big);
		$f = $this->fileWith('bomb.docx', (string)file_get_contents($tmp));
		unlink($tmp);
		unset($z);
		$before = memory_get_peak_usage();
		$t0 = microtime(true);
		$t = (new TextReader())->read($f);
		$this->ok(microtime(true) - $t0 < 10, 'finishes quickly');
		$this->ok(memory_get_peak_usage() - $before < 120 * 1048576, 'memory stays bounded (' . round((memory_get_peak_usage() - $before) / 1048576) . ' MB)');
		$this->ok($t !== null && mb_strlen($t) <= TextReader::MAX_TEXT, 'output capped');
	}

	public function testBrokenZipIsIgnored(): void {
		$f = $this->fileWith('x.docx', 'this is not a zip');
		$this->eq(null, (new TextReader())->read($f));
	}

	public function testHangingHelperIsKilled(): void {
		$sh = tempnam(sys_get_temp_dir(), 'hang');
		file_put_contents($sh, "#!/bin/sh\nsleep 30\n");
		chmod($sh, 0755);
		$t0 = microtime(true);
		$r = TextReader::runLimited([$sh], 1, 1000);
		$el = microtime(true) - $t0;
		unlink($sh);
		$this->eq(null, $r, 'timed out helper yields nothing');
		$this->ok($el < 6, 'killed after the limit, not after 30 s (' . round($el, 1) . ' s)');
	}

	public function testHelperOutputIsCapped(): void {
		$sh = tempnam(sys_get_temp_dir(), 'flood');
		file_put_contents($sh, "#!/bin/sh\nyes aaaaaaaaaaaaaaaaaaaaaaaa\n");
		chmod($sh, 0755);
		$t0 = microtime(true);
		$r = TextReader::runLimited([$sh], 10, 50000);
		unlink($sh);
		$this->ok($r !== null && strlen($r) <= 50000, 'output limited');
		$this->ok(microtime(true) - $t0 < 5, 'stops reading at the cap');
	}

	public function testNormalHelperOutputIsReturned(): void {
		$sh = tempnam(sys_get_temp_dir(), 'ok');
		file_put_contents($sh, "#!/bin/sh\necho 'Ciao mondo'\n");
		chmod($sh, 0755);
		$r = TextReader::runLimited([$sh], 5, 1000);
		unlink($sh);
		$this->eq("Ciao mondo\n", $r);
	}

	public function testPathologicalMarkupIsLinear(): void {
		foreach ([str_repeat('<script>', 300000), str_repeat('<style>a', 300000), '<' . str_repeat('a', 2000000), str_repeat('&#', 500000), str_repeat('<p>', 400000)] as $i => $x) {
			$t0 = microtime(true);
			TextReader::stripTags($x);
			$this->ok(microtime(true) - $t0 < 4, "stripTags case $i is fast");
		}
	}

	public function testCleanHandlesBinaryGarbage(): void {
		$t0 = microtime(true);
		$t = TextReader::clean(random_bytes(500000));
		$this->ok(mb_check_encoding($t, 'UTF-8'), 'valid UTF-8 out');
		$this->ok(microtime(true) - $t0 < 4);
	}
}
