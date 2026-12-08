<?php

declare(strict_types=1);

namespace Tests\Stub;

use OCP\IL10N;

class InMemoryL10N implements IL10N {

	/** @param array<string, string> $translations */
	public function __construct(private array $translations = []) {
	}

	public function t(string $text, array $params = []): string {
		return $this->translations[$text] ?? $text;
	}
}