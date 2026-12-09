<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;

/**
 * Nextcloud's L10N loader requires the {"translations": {...}, "pluralForm": ...}
 * envelope — a flat map crashes every page that initializes the navigation
 * (array_merge(null)). Guard the format so this can't regress.
 *
 * Also guards that every t('yet_another_shopping_list', '...') string used in
 * the Vue sources has a de.json entry — missing keys silently render English.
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

	/**
	 * Nextcloud does not serve l10n/*.json (the .htaccess static-extension list
	 * excludes .json), so the frontend loads the generated l10n/{lang}.js
	 * wrapper (OC.L10N.register) via translation($app) in the template.
	 * The wrapper is a build artifact (scripts/build-l10n.mjs); when present it
	 * must carry every string from de.json.
	 */
	public function testGermanJsWrapperMatchesTheJsonSource(): void {
		$jsonPath = __DIR__ . '/../../l10n/de.json';
		$jsPath = __DIR__ . '/../../l10n/de.js';
		if (!is_file($jsPath)) {
			$this->markTestSkipped('l10n/de.js not generated yet (run: make l10n)');
		}

		$data = json_decode((string)file_get_contents($jsonPath), true);
		$js = (string)file_get_contents($jsPath);

		$this->assertStringStartsWith('OC.L10N.register(', $js);
		$this->assertStringContainsString('"yet_another_shopping_list"', $js);
		$this->assertStringContainsString(json_encode($data['pluralForm'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $js);

		foreach ($data['translations'] as $source => $translation) {
			$flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
			$this->assertStringContainsString(json_encode($source, $flags), $js, "missing key: $source");
			$this->assertStringContainsString(json_encode($translation, $flags), $js, "missing translation for: $source");
		}
	}

	/**
	 * Every t('yet_another_shopping_list', '...') string used in the Vue sources
	 * must have a de.json entry — a missing key silently renders English.
	 */
	public function testEveryUsedUiStringHasGermanTranslation(): void {
		$data = json_decode((string)file_get_contents(__DIR__ . '/../../l10n/de.json'), true);
		$keys = array_keys($data['translations']);

		$used = [];
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator(__DIR__ . '/../../src')
		);
		foreach ($iterator as $file) {
			if (!$file->isFile() || !preg_match('/\.(vue|js)$/', $file->getPathname())) {
				continue;
			}
			$source = (string)file_get_contents($file->getPathname());
			preg_match_all("/t\\(\\s*'yet_another_shopping_list'\\s*,\\s*'([^']*)'/", $source, $matches);
			foreach ($matches[1] as $string) {
				$used[$string] = true;
			}
		}

		$this->assertNotEmpty($used, 'no t() strings found in src/ — the scan regex is broken');
		$missing = array_values(array_diff(array_keys($used), $keys));
		$this->assertSame(
			[],
			$missing,
			'de.json is missing translations for: ' . implode(' | ', $missing)
		);
	}
}