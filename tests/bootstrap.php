<?php

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
	$map = ['OCA\\CompanyBrain\\Tests\\' => __DIR__ . '/', 'OCA\\CompanyBrain\\' => dirname(__DIR__) . '/lib/'];
	foreach ($map as $prefix => $dir) {
		if (str_starts_with($class, $prefix)) {
			$file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
			if (is_file($file)) {
				require $file;
			}
			return;
		}
	}
});

// stand-ins for the few OCP types the service tests touch (never loaded inside a real Nextcloud)
if (!interface_exists('OCP\\Files\\Node', false)) {
	require_once __DIR__ . '/stubs/ocp.php';
}
require_once __DIR__ . '/Service/Fakes.php';
require_once __DIR__ . '/Service/FakeConfig.php';
