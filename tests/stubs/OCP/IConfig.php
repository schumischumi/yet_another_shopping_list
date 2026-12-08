<?php

declare(strict_types=1);

namespace OCP;

interface IConfig {
	public function getAppValue(string $appName, string $configKey, string $default = '', ?string $userId = null): string;
	public function setAppValue(string $appName, string $configKey, string $value): void;
	public function getUserValue(string $userId, string $appName, string $configKey, string $default = ''): string;
	public function setUserValue(string $userId, string $appName, string $configKey, string $value): void;
	public function deleteUserValue(string $userId, string $appName, string $configKey): void;
}