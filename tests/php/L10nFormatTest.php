<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;

/**
 * Nextcloud's L10N loader requires the {"translations": {...}, "pluralForm": ...}
 * envelope — a flat map crashes every page that initializes the navigation
 * (array_merge(null)). Guard the format so this can't regress.
 */
class L10nFormatTest extends TestCase {

	public function testGermanTranslationsUseTheExpectedEnvelope(): void {
		$path = __DIR__ . '/../../l10n/de.json';
		$this->assertFileExists($path);

		$data = json_decode((string)file_get_contents($path), true);
		$this->assertIsArray($data, 'de.json must be valid JSON');
		$this->assertArrayHasKey('translations', $data);
		$this->assertArrayHasKey('pluralForm', $data);
		$this->assertIsArray($data['translations']);
		$this->assertNotEmpty($data['translations']);

		foreach ($data['translations'] as $source => $translation) {
			$this->assertIsString($source);
			$this->assertIsString($translation);
			$this->assertNotSame('', $translation);
		}
	}
}