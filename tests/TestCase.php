<?php

declare(strict_types=1);

namespace OCA\CompanyBrain\Tests;

abstract class TestCase {
	public static int $checks = 0;

	protected function eq(mixed $expected, mixed $actual, string $msg = ''): void {
		self::$checks++;
		if ($expected !== $actual) {
			throw new \RuntimeException(($msg !== '' ? $msg . ': ' : '') . 'expected ' . var_export($expected, true) . ' got ' . var_export($actual, true));
		}
	}

	protected function ok(bool $cond, string $msg = ''): void {
		self::$checks++;
		if (!$cond) {
			throw new \RuntimeException($msg !== '' ? $msg : 'assertion failed');
		}
	}
}
