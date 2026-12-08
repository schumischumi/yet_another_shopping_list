<?php

declare(strict_types=1);

namespace OCP\AppFramework;

/**
 * Test stub — the real class lives in the Nextcloud server.
 */
class App {
	public function __construct(string $appName, array $urlParams = []) {
	}

	public function registerService(string $name, \Closure $factory): void {
	}
}