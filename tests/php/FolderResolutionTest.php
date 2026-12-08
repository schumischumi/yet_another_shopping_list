<?php

declare(strict_types=1);

namespace Tests;

use OCA\YetAnotherShoppingList\Service\FolderResolutionService;
use PHPUnit\Framework\TestCase;
use Tests\Stub\InMemoryConfig;
use Tests\Stub\InMemoryL10N;
use Tests\Stub\InMemoryRootFolder;
use Tests\Stub\InMemoryUser;
use Tests\Stub\InMemoryUserSession;

/**
 * Folder resolution (PLAN Section 5): no hardcoded English paths, replicate
 * Cookbook/Notes/our own resolution logic, German-localized defaults.
 */
class FolderResolutionTest extends TestCase {

	private InMemoryRootFolder $root;
	private InMemoryConfig $config;
	private FolderResolutionService $service;

	protected function setUp(): void {
		$this->root = new InMemoryRootFolder(['alice']);
		$this->config = new InMemoryConfig();
		$l10n = new InMemoryL10N([
			'Shopping list' => 'Einkaufsliste',
			'Recipes' => 'Rezepte',
			'Notes' => 'Notizen',
		]);
		$session = new InMemoryUserSession(new InMemoryUser('alice'));
		$this->service = new FolderResolutionService($this->config, $l10n, $this->root, $session);
	}

	// ------------------------------------------------------------------ 5.3 data folder

	public function testDefaultDataFolderIsLocalizedAndCreated(): void {
		$folder = $this->service->getDataFolder();
		$this->assertSame('/Einkaufsliste', $folder->getPath());
		$this->assertTrue($this->root->getUserFolder('alice')->nodeExists('/Einkaufsliste'));
	}

	public function testDataFolderOverrideIsUsed(): void {
		$this->config->setAppValue('yet_another_shopping_list', 'dataFolder', '/Meine Listen');
		$this->assertSame('/Meine Listen', $this->service->getDataFolder()->getPath());
	}

	// ------------------------------------------------------------------ 5.1 cookbook

	public function testCookbookFolderFromUserConfig(): void {
		$this->root->getUserFolder('alice')->newFolder('/Rezepte');
		$this->config->setUserValue('alice', 'cookbook', 'folder', '/Rezepte');
		$this->assertSame('/Rezepte', $this->service->getCookbookFolder()?->getPath());
	}

	public function testCookbookFolderFromGlobalConfig(): void {
		$this->root->getUserFolder('alice')->newFolder('/Rezepte');
		$this->config->setAppValue('cookbook', 'folder', '/Rezepte');
		$this->assertSame('/Rezepte', $this->service->getCookbookFolder()?->getPath());
	}

	public function testCookbookLocalizedDefaultWhenConfigUnset(): void {
		// Cookbook never opened: localized default /Rezepte exists
		$this->root->getUserFolder('alice')->newFolder('/Rezepte');
		$this->assertSame('/Rezepte', $this->service->getCookbookFolder()?->getPath());
	}

	public function testCookbookFallbackScanFindsRecipeJsonFolder(): void {
		$recipes = $this->root->getUserFolder('alice')->newFolder('/MyRecipes');
		$recipes->newFile('recipe.json', '{"name":"Test"}');
		$this->assertSame('/MyRecipes', $this->service->getCookbookFolder()?->getPath());
	}

	public function testCookbookReturnsNullWhenNothingResolvable(): void {
		$this->assertNull($this->service->getCookbookFolder());
	}

	public function testCookbookManualOverrideWins(): void {
		$this->root->getUserFolder('alice')->newFolder('/EigenesRezeptbuch');
		$this->config->setAppValue('yet_another_shopping_list', 'cookbookFolder', '/EigenesRezeptbuch');
		$this->root->getUserFolder('alice')->newFolder('/Rezepte');
		$this->assertSame('/EigenesRezeptbuch', $this->service->getCookbookFolder()?->getPath());
	}

	// ------------------------------------------------------------------ 5.2 notes

	public function testNotesFolderFromNotesSettingsJson(): void {
		$this->config->setUserValue('alice', 'notes', 'settings', json_encode([
			'notesPath' => '/Privat/Notizen',
			'fileSuffix' => '.md',
		]));
		$folder = $this->service->getNotesFolder();
		$this->assertSame('/Privat/Notizen', $folder->getPath());
		$this->assertTrue($this->root->getUserFolder('alice')->nodeExists('/Privat/Notizen'));
	}

	public function testNotesFolderFromAdminDefaultFolder(): void {
		$this->root->getUserFolder('alice')->newFolder('/Notizen');
		$this->config->setAppValue('notes', 'defaultFolder', 'Notizen');
		$this->assertSame('/Notizen', $this->service->getNotesFolder()->getPath());
	}

	public function testNotesFallsBackToLocalizedDefaultAndCreatesIt(): void {
		$folder = $this->service->getNotesFolder();
		$this->assertSame('/Notizen', $folder->getPath());
		$this->assertTrue($this->root->getUserFolder('alice')->nodeExists('/Notizen'));
	}

	public function testNotesSuffixDefaultsToMd(): void {
		$this->assertSame('.md', $this->service->getNotesSuffix());
	}

	public function testNotesSuffixFromFileSuffix(): void {
		$this->config->setUserValue('alice', 'notes', 'settings', json_encode(['fileSuffix' => '.markdown']));
		$this->assertSame('.markdown', $this->service->getNotesSuffix());
	}

	public function testNotesCustomSuffixInCustomMode(): void {
		$this->config->setUserValue('alice', 'notes', 'settings', json_encode([
			'noteMode' => 'custom',
			'customSuffix' => '_notiz.md',
		]));
		$this->assertSame('_notiz.md', $this->service->getNotesSuffix());
	}

	public function testCustomSuffixIgnoredOutsideCustomMode(): void {
		$this->config->setUserValue('alice', 'notes', 'settings', json_encode([
			'noteMode' => 'default',
			'customSuffix' => '_notiz.md',
		]));
		$this->assertSame('.md', $this->service->getNotesSuffix());
	}
}