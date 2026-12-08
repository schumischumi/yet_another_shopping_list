<?php

declare(strict_types=1);

namespace Tests\Stub;

use OCP\App\IAppManager;

class InMemoryAppManager implements IAppManager {

	/** @var array<string, bool> */
	private array $apps = [];

	public function setEnabled(string $appId, bool $enabled): void {
		$this->apps[$appId] = $enabled;
	}

	public function isInstalled(string $appId) {
		return $this->apps[$appId] ?? false;
	}

	public function isEnabledForAnyone(string $appId): bool {
		return $this->apps[$appId] ?? false;
	}
}
