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
use Tests\Stub\InMemoryL10N;
use Tests\Stub\InMemoryRootFolder;
use Tests\Stub\InMemoryUser;
use Tests\Stub\InMemoryUserSession;

/**
 * Single-item add on a list. The item list must keep `checked` state and
 * `fromGroup` provenance of existing items — an earlier implementation ran
 * the whole list through GroupService::normalizeItems (group-template
 * semantics), silently dropping both fields.
 */
class ListItemAddTest extends TestCase {

	private JsonStorage $storage;
	private GroupService $groups;
	private ListService $lists;

	protected function setUp(): void {
		$root = new InMemoryRootFolder(['alice']);
		$config = new InMemoryConfig();
		$l10n = new InMemoryL10N(['Shopping list' => 'Einkaufsliste']);
		$session = new InMemoryUserSession(new InMemoryUser('alice'));
		$folders = new FolderResolutionService($config, $l10n, $root, $session);
		$this->storage = new JsonStorage($root, $folders);
		$this->groups = new GroupService($this->storage);
		$export = new ExportService($folders, $l10n, $config);
		$sync = new SyncService($this->storage, $folders, $export, $l10n);
		$this->lists = new ListService($this->storage, $this->groups, $export, $sync);
	}

	public function testAddingItemKeepsCheckedAndProvenanceOfExistingItems(): void {
		$group = $this->groups->create('Basis', [['name' => 'Milch', 'qty' => '1']]);
		$list = $this->lists->create('weekly');
		$updated = $this->lists->addGroup($list['id'], $group['id']);

		// tick the group item, as the UI does via updateItems
		$updated['items'][0]['checked'] = true;
		$updated = $this->lists->updateItems($list['id'], $updated['items']);

		// add an ad-hoc item
		$withItem = $this->lists->addItem($list['id'], ['name' => 'Seife', 'qty' => '3']);

		$this->assertCount(2, $withItem['items']);

		// the existing item must be untouched
		$this->assertTrue($withItem['items'][0]['checked'], 'existing item lost its checked state');
		$this->assertSame($group['id'], $withItem['items'][0]['fromGroup'], 'existing item lost its provenance');
		$this->assertSame('Milch', $withItem['items'][0]['name']);

		// the new item is appended as ad-hoc
		$new = $withItem['items'][1];
		$this->assertSame('Seife', $new['name']);
		$this->assertSame('3', $new['qty']);
		$this->assertFalse($new['checked']);
		$this->assertNull($new['fromGroup']);
		$this->assertSame(1, $new['order']);
	}

	public function testAddingItemWithEmptyNameIsIgnored(): void {
		$list = $this->lists->create('weekly');
		$this->lists->addItem($list['id'], ['name' => 'Brot', 'qty' => '2']);

		$unchanged = $this->lists->addItem($list['id'], ['name' => '   ', 'qty' => '']);
		$this->assertCount(1, $unchanged['items']);
	}
}