<?php

declare(strict_types=1);

namespace Tests;

use OCA\YetAnotherShoppingList\Service\ExportService;
use OCA\YetAnotherShoppingList\Service\FolderResolutionService;
use OCA\YetAnotherShoppingList\Service\GroupService;
use OCA\YetAnotherShoppingList\Service\ListService;
use OCA\YetAnotherShoppingList\Service\SyncService;
use OCA\YetAnotherShoppingList\Storage\JsonStorage;
use PHPUnit\Framework\TestCase;
use Tests\Stub\InMemoryConfig;
use Tests\Stub\InMemoryFile;
use Tests\Stub\InMemoryFolder;
use Tests\Stub\InMemoryL10N;
use Tests\Stub\InMemoryRootFolder;
use Tests\Stub\InMemoryUser;
use Tests\Stub\InMemoryUserSession;

/**
 * Automatic Notes round-trip: every list change writes the list's markdown
 * file into the Notes category folder, and loading the lists folds checkbox
 * changes made in that file back into the list — no manual export/sync.
 */
class NotesFileTest extends TestCase {

	private JsonStorage $storage;
	private ListService $lists;
	private InMemoryFolder $userRoot;

	protected function setUp(): void {
		$root = new InMemoryRootFolder(['alice']);
		$config = new InMemoryConfig();
		$l10n = new InMemoryL10N([
			'Shopping list' => 'Einkaufsliste',
			'Notes' => 'Notizen',
			'Other' => 'Sonstiges',
		]);
		$session = new InMemoryUserSession(new InMemoryUser('alice'));
		$folders = new FolderResolutionService($config, $l10n, $root, $session);
		$this->storage = new JsonStorage($root, $folders);
		$groups = new GroupService($this->storage);
		$export = new ExportService($folders, $l10n, $config);
		$sync = new SyncService($this->storage, $folders, $export, $l10n);
		$this->lists = new ListService($this->storage, $groups, $export, $sync);
		$this->userRoot = $root->getUserFolder('alice');
	}

	private function notesFolder(): InMemoryFolder {
		$folder = $this->userRoot->get('Notizen/Einkaufsliste');
		$this->assertInstanceOf(InMemoryFolder::class, $folder);
		return $folder;
	}

	public function testCreatingAListWritesItsMarkdownFileIntoTheNotesCategoryFolder(): void {
		$this->lists->create('weekly');

		$folder = $this->notesFolder();
		$this->assertTrue($folder->nodeExists('Shopping - weekly.md'));
		$node = $folder->get('Shopping - weekly.md');
		$this->assertInstanceOf(InMemoryFile::class, $node);
		$this->assertStringContainsString('# Shopping — weekly', $node->getContent());
	}

	public function testItemChangesRewriteTheMarkdownFile(): void {
		$list = $this->lists->create('weekly');
		$this->lists->addItem($list['id'], ['name' => 'Seife', 'qty' => '3']);

		$this->assertStringContainsString(
			'- [ ] 3 Seife',
			$this->notesFolder()->get('Shopping - weekly.md')->getContent()
		);

		$items = $this->storage->loadList($list['id'])['items'];
		$items[0]['checked'] = true;
		$this->lists->updateItems($list['id'], $items);

		$this->assertStringContainsString(
			'- [x] 3 Seife',
			$this->notesFolder()->get('Shopping - weekly.md')->getContent()
		);
	}

	public function testLoadingListsFoldsCheckboxChangesMadeInTheFileBackIn(): void {
		$list = $this->lists->create('weekly');
		$this->lists->addItem($list['id'], ['name' => 'Seife', 'qty' => '3']);

		// Edit the file the way the Notes app would: tick the item, add a line.
		$file = $this->notesFolder()->get('Shopping - weekly.md');
		$this->assertInstanceOf(InMemoryFile::class, $file);
		$file->putContent(
			str_replace('- [ ] 3 Seife', '- [x] 3 Seife', $file->getContent())
			. "\n## Sonstiges\n- [ ] Brot\n"
		);

		$lists = $this->lists->getAll();
		$items = $lists[0]['items'];

		$this->assertTrue($items[0]['checked'], 'checkbox change made in Notes was not folded back');
		$this->assertSame('Brot', $items[1]['name']);
		$this->assertFalse($items[1]['checked']);
	}

	public function testLegacyNotesRootFileIsMigratedIntoTheCategoryFolder(): void {
		$list = $this->lists->create('weekly');
		$this->lists->addItem($list['id'], ['name' => 'Alt', 'qty' => '']);

		// Simulate the pre-upgrade layout: the file sits in the Notes root.
		$notesRoot = $this->userRoot->get('Notizen');
		$category = $this->notesFolder();
		$node = $category->get('Shopping - weekly.md');
		$this->assertInstanceOf(InMemoryFile::class, $node);
		$content = $node->getContent();
		$node->delete();
		$notesRoot->newFile('Shopping - weekly.md', $content);

		$lists = $this->lists->getAll();

		$this->assertTrue($category->nodeExists('Shopping - weekly.md'), 'file was not migrated into the category folder');
		$this->assertFalse($notesRoot->nodeExists('Shopping - weekly.md'), 'legacy file was not removed');
		$this->assertCount(1, $lists[0]['items']);
	}

	public function testDeletingAListRemovesItsMarkdownFile(): void {
		$list = $this->lists->create('weekly');
		$this->assertTrue($this->notesFolder()->nodeExists('Shopping - weekly.md'));

		$this->lists->delete($list['id']);

		$this->assertFalse($this->notesFolder()->nodeExists('Shopping - weekly.md'));
	}
}