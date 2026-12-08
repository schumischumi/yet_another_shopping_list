<?php

declare(strict_types=1);

namespace Tests\Stub;

use OCP\IConfig;

class InMemoryConfig implements IConfig {

	/** @var array<string, array<string, string>> */
	private array $appValues = [];
	/** @var array<string, array<string, array<string, string>>> */
	private array $userValues = [];

	public function getAppValue(string $appName, string $configKey, string $default = '', ?string $userId = null): string {
		if ($userId !== null) {
			return $this->userValues[$userId][$appName][$configKey] ?? $default;
		}
		return $this->appValues[$appName][$configKey] ?? $default;
	}

	public function setAppValue(string $appName, string $configKey, string $value): void {
		$this->appValues[$appName][$configKey] = $value;
	}

	public function getUserValue(string $userId, string $appName, string $configKey, string $default = ''): string {
		return $this->userValues[$userId][$appName][$configKey] ?? $default;
	}

	public function setUserValue(string $userId, string $appName, string $configKey, string $value): void {
		$this->userValues[$userId][$appName][$configKey] = $value;
	}

	public function deleteUserValue(string $userId, string $appName, string $configKey): void {
		unset($this->userValues[$userId][$appName][$configKey]);
	}
}