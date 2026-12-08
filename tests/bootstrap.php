<?php

declare(strict_types=1);

// Test bootstrap: lightweight PSR-4 autoloader for the app code and the OCP stubs.
// No Composer/vendor directory and no Nextcloud server required.

spl_autoload_register(static function (string $class): void {
	$maps = [
		'OCA\\YetAnotherShoppingList\\' => __DIR__ . '/../lib/',
		'Tests\\Stub\\' => __DIR__ . '/stubs/',
		'OCP\\' => __DIR__ . '/stubs/OCP/',
	];

	foreach ($maps as $prefix => $dir) {
		if (!str_starts_with($class, $prefix)) {
			continue;
		}
		$relative = str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
		$file = $dir . $relative;
		if (is_file($file)) {
			require $file;
			return;
		}
	}
});