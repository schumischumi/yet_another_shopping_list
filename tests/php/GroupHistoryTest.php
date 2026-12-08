<?php

declare(strict_types=1);

namespace Tests;

use OCA\YetAnotherShoppingList\Service\FolderResolutionService;
use OCA\YetAnotherShoppingList\Service\GroupService;
use OCA\YetAnotherShoppingList\Service\ListService;
use OCA\YetAnotherShoppingList\Service\ServiceException;
use OCA\YetAnotherShoppingList\Storage\JsonStorage;
use PHPUnit\Framework\TestCase;
use Tests\Stub\InMemoryConfig;
use Tests\Stub\InMemoryL10N;
use Tests\Stub\InMemoryRootFolder;
use Tests\Stub\InMemoryUser;
use Tests\Stub\InMemoryUserSession;

/**
 * Group memory semantics (PLAN D5 / Section 4): snapshot copies, fromGroup
 * provenance, per-list group history, one-click re-add.
 */
class GroupHistoryTest extends TestCase {

	private JsonStorage $storage;
	private GroupService $groups;
	private ListService $lists;
	private InMemoryRootFolder $root;

	protected function setUp(): void {
		$this->root = new InMemoryRootFolder(['alice']);
		$root = $this->root;
		$config = new InMemoryConfig();
		$l10n = new InMemoryL10N(['Shopping list' => 'Einkaufsliste']);
		$session = new InMemoryUserSession(new InMemoryUser('alice'));
		$folders = new FolderResolutionService($config, $l10n, $root, $session);
		$this->storage = new JsonStorage($root, $folders);
		$this->groups = new GroupService($this->storage);
		$this->lists = new ListService($this->storage, $this->groups);
	}

	public function testAddingGroupSnapshotsItemsWithProvenance(): void {
		$group = $this->groups->create('Apfelkuchen', [
			['name' => 'Mehl', 'qty' => '200 g'],
			['name' => 'Äpfel', 'qty' => '4'],
		]);
		$list = $this->lists->create('weekly');
		$updated = $this->lists->addGroup($list['id'], $group['id']);

		$this->assertCount(2, $updated['items']);
		$this->assertSame($group['id'], $updated['items'][0]['fromGroup']);
		$this->assertSame($group['items'][0]['id'], $updated['items'][0]['fromGroupItem']);
		$this->assertFalse($updated['items'][0]['checked']);
	}

	public function testAddingGroupRecordsHistoryEntryWithNameSnapshot(): void {
		$group = $this->groups->create('Apfelkuchen', [['name' => 'Mehl', 'qty' => '200 g']]);
		$list = $this->lists->create('weekly');
		$updated = $this->lists->addGroup($list['id'], $group['id']);

		$this->assertCount(1, $updated['groupHistory']);
		$entry = $updated['groupHistory'][0];
		$this->assertSame($group['id'], $entry['groupId']);
		$this->assertSame('Apfelkuchen', $entry['groupNameAtAdd']);
		$this->assertNotEmpty($entry['entryId']);
		$this->assertNotEmpty($entry['addedAt']);
		$this->assertCount(1, $entry['itemIds']);
		$this->assertSame($updated['items'][0]['id'], $entry['itemIds'][0]);
	}

	public function testGroupTemplateIsNeverMutatedByShopping(): void {
		$group = $this->groups->create('Apfelkuchen', [['name' => 'Mehl', 'qty' => '200 g']]);
		$list = $this->lists->create('weekly');
		$updated = $this->lists->addGroup($list['id'], $group['id']);

		// Tick + edit items in the list …
		$updated['items'][0]['checked'] = true;
		$updated['items'][0]['qty'] = '250 g';
		$this->lists->updateItems($list['id'], $updated['items']);

		// … the group stays untouched
		$fresh = $this->groups->get($group['id']);
		$this->assertSame('200 g', $fresh['items'][0]['qty']);
		$this->assertSame('Mehl', $fresh['items'][0]['name']);
	}

	public function testReAddAppendsCurrentGroupItemsAndNewHistoryEntry(): void {
		$group = $this->groups->create('Apfelkuchen', [['name' => 'Mehl', 'qty' => '200 g']]);
		$list = $this->lists->create('weekly');
		$withGroup = $this->lists->addGroup($list['id'], $group['id']);
		$entryId = $withGroup['groupHistory'][0]['entryId'];

		// Group gets renamed and gains an item afterwards …
		$this->groups->update($group['id'], 'Apfelkuchen II', [
			['name' => 'Mehl', 'qty' => '200 g'],
			['name' => 'Butter', 'qty' => '100 g'],
		]);

		// … one-click re-add appends the CURRENT items …
		$reAdded = $this->lists->reAdd($list['id'], $entryId);
		$this->assertCount(3, $reAdded['items']); // 1 old + 2 current

		// … with a NEW history entry carrying the new name …
		$this->assertCount(2, $reAdded['groupHistory']);
		$this->assertSame('Apfelkuchen II', $reAdded['groupHistory'][1]['groupNameAtAdd']);

		// … while the old entry keeps its name snapshot.
		$this->assertSame('Apfelkuchen', $reAdded['groupHistory'][0]['groupNameAtAdd']);
	}

	public function testReAddFailsForUnknownHistoryEntry(): void {
		$this->expectException(ServiceException::class);
		$this->lists->reAdd('weekly', 'does-not-exist');
	}

	public function testReAddFailsWhenGroupWasDeleted(): void {
		$group = $this->groups->create('Apfelkuchen', [['name' => 'Mehl', 'qty' => '200 g']]);
		$list = $this->lists->create('weekly');
		$withGroup = $this->lists->addGroup($list['id'], $group['id']);
		$entryId = $withGroup['groupHistory'][0]['entryId'];

		$this->groups->delete($group['id']);

		$this->expectException(ServiceException::class);
		$this->lists->reAdd($list['id'], $entryId);
	}

	public function testStorageLayoutMatchesPlan(): void {
		$userRoot = $this->root->getUserFolder('alice');

		$group = $this->groups->create('Apfelkuchen', [['name' => 'Mehl', 'qty' => '200 g']]);
		$list = $this->lists->create('weekly');

		$this->assertTrue($userRoot->nodeExists('/Einkaufsliste'));
		$this->assertTrue($userRoot->nodeExists('/Einkaufsliste/groups.json'));
		$this->assertTrue($userRoot->nodeExists('/Einkaufsliste/lists'));
		$this->assertTrue($userRoot->nodeExists('/Einkaufsliste/lists/weekly.json'));

		// Round-trip through storage
		$loadedGroups = $this->storage->loadGroups();
		$this->assertSame(1, $loadedGroups['version']);
		$this->assertSame($group['name'], $loadedGroups['groups'][0]['name']);

		$loadedList = $this->storage->loadList($list['id']);
		$this->assertSame('weekly', $loadedList['name']);
		$this->assertSame([], $loadedList['groupHistory']);
	}

	public function testClearCheckedRemovesOnlyCheckedItems(): void {
		$list = $this->lists->create('weekly');
		$this->lists->addItem($list['id'], ['name' => 'Mehl']);
		$this->lists->addItem($list['id'], ['name' => 'Brot']);

		$items = $this->storage->loadList($list['id'])['items'];
		$items[0]['checked'] = true;
		$this->lists->updateItems($list['id'], $items);

		$cleared = $this->lists->clearChecked($list['id']);
		$this->assertCount(1, $cleared['items']);
		$this->assertSame('Brot', $cleared['items'][0]['name']);
	}
}