<?php

declare(strict_types=1);
/** Usage: php tests/run.php [filter] — runs every tests/**\/*Test.php (methods "test*"), no dependencies. */

require __DIR__ . '/bootstrap.php';

use OCA\CompanyBrain\Tests\TestCase;

$filter = $argv[1] ?? '';
$files = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__, FilesystemIterator::SKIP_DOTS)) as $f) {
	if (str_ends_with($f->getFilename(), 'Test.php')) {
		$files[] = $f->getPathname();
	}
}
sort($files);
$failed = 0;
$tests = 0;
foreach ($files as $file) {
	$class = 'OCA\\CompanyBrain\\Tests\\' . str_replace('/', '\\', substr($file, strlen(__DIR__) + 1, -4));
	if ($filter !== '' && !str_contains($class, $filter)) {
		continue;
	}
	$obj = new $class();
	foreach (get_class_methods($obj) as $m) {
		if (!str_starts_with($m, 'test')) {
			continue;
		}
		$tests++;
		try {
			$obj->$m();
		} catch (Throwable $e) {
			$failed++;
			echo "FAIL $class::$m — " . $e->getMessage() . "\n";
		}
	}
}
echo ($failed === 0 ? 'OK' : 'FAILED') . ": $tests tests, " . TestCase::$checks . " checks, $failed failed\n";
exit($failed === 0 ? 0 : 1);
