<?php

declare(strict_types=1);

namespace OCA\CompanyBrain\Tests\Service;

final class FakeConfig implements \OCP\IConfig {
	/** @var array<string,string> */
	public array $v = [];

	public function getAppValue($appName, $key, $default = '') {
		return $this->v[$appName . '/' . $key] ?? $default;
	}

	public function setAppValue($appName, $key, $value) {
		$this->v[$appName . '/' . $key] = (string)$value;
	}
}
