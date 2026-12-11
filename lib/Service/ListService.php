<?php
// SPDX-FileCopyrightText: 2026 Sebastian Schumacher
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace OCA\YetAnotherShoppingList\Service;

use OCA\YetAnotherShoppingList\Storage\JsonStorage;

/**
 * Shopping lists (Section 4 + D5 group-memory semantics).
 *
 * - Groups are permanent templates; dragging copies their items as a snapshot.
 * - Every copied item carries `fromGroup` (+ `fromGroupItem`).
 * - `groupHistory` is an ordered, timestamped log with name snapshots;
 *   one-click re-add appends the group's *current* items as a fresh copy.
 * - No live links: editing a group never changes existing lists.
 */
class ListService {

	public function __construct(
		private JsonStorage $storage,
		private GroupService $groups,
		private ExportService $export,
		private SyncService $sync,
	) {
	}

	/**
	 * @return array<int, array> All lists, with checkbox changes made in the
	 * Notes file folded back in — the round-trip sync runs automatically on load.
	 */
	public function getAll(): array {
		$lists = $this->storage->loadLists();
		foreach ($lists as $index => $list) {
			try {
				$lists[$index] = $this->sync->sync((string)$list['id'])['list'];
			} catch (\Throwable $e) {
				// Notes folder unreadable etc. — serve the stored list.
			}
		}
		return $lists;
	}

	/**
	 * Save the list and keep its markdown file in the Notes app up to date.
	 * Export failures (e.g. the note is open and locked in the Notes editor)
	 * must not break list editing — SyncService re-writes a stale file on the
	 * next load once the lock is gone.
	 */
	private function persist(array $list): array {
		$this->storage->saveList($list);
		try {
			$this->export->write($list);
		} catch (\Throwable $e) {
			// Swallowed on purpose: the file catches up via the stale-file
			// guard in SyncService on the next load.
		}
		return $list;
	}

	public function get(string $listId): array {
		$list = $this->storage->loadList($listId);
		if ($list === null) {
			throw new ServiceException('List not found: ' . $listId);
		}
		return $list;
	}

	public function create(string $name): array {
		$name = trim($name);
		if ($name === '') {
			throw new ServiceException('List name is required');
		}
		$list = [
			'version' => JsonStorage::SCHEMA_VERSION,
			'id' => JsonStorage::slugify($name),
			'name' => $name,
			'groupHistory' => [],
			'items' => [],
		];
		return $this->persist($list);
	}

	public function delete(string $listId): bool {
		$list = $this->storage->loadList($listId);
		$deleted = $this->storage->deleteList($listId);
		if ($deleted && $list !== null) {
			try {
				$this->export->deleteFile($list);
			} catch (\Throwable $e) {
				// Best-effort: the list is gone; a leftover note file is harmless.
			}
		}
		return $deleted;
	}

	/** Full replacement of the item set (inline edits + reorder from the UI). */
	public function updateItems(string $listId, array $items): array {
		$list = $this->get($listId);
		$normalized = [];
		$order = 0;
		foreach ($items as $item) {
			$name = trim((string)($item['name'] ?? ''));
			if ($name === '') {
				continue;
			}
			$normalized[] = [
				'id' => (string)($item['id'] ?? '') !== '' ? (string)$item['id'] : GroupService::newId(),
				'name' => $name,
				'qty' => trim((string)($item['qty'] ?? '')),
				'note' => trim((string)($item['note'] ?? '')),
				'checked' => (bool)($item['checked'] ?? false),
				'fromGroup' => (string)($item['fromGroup'] ?? '') ?: null,
				'fromGroupItem' => (string)($item['fromGroupItem'] ?? '') ?: null,
				'order' => $order++,
			];
		}
		$list['items'] = $normalized;
		return $this->persist($list);
	}

	/**
	 * Append a single ad-hoc item. Existing items are kept verbatim — running them
	 * through GroupService::normalizeItems (group-template semantics) would silently
	 * drop `checked` and the `fromGroup` provenance of every other item.
	 */
	public function addItem(string $listId, array $item): array {
		$list = $this->get($listId);
		$name = trim((string)($item['name'] ?? ''));
		if ($name === '') {
			return $list; // nothing to add (the frontend guards empty names too)
		}
		$items = $list['items'] ?? [];
		$items[] = [
			'id' => GroupService::newId(),
			'name' => $name,
			'qty' => trim((string)($item['qty'] ?? '')),
			'note' => trim((string)($item['note'] ?? '')),
			'checked' => false,
			'fromGroup' => null,
			'fromGroupItem' => null,
			'order' => count($items),
		];
		$list['items'] = $items;
		return $this->persist($list);
	}

	public function deleteItem(string $listId, string $itemId): array {
		$list = $this->get($listId);
		$items = array_values(array_filter(
			$list['items'] ?? [],
			static fn (array $i) => ($i['id'] ?? '') !== $itemId
		));
		// Re-index order
		foreach ($items as $order => &$item) {
			$item['order'] = $order;
		}
		$list['items'] = $items;
		return $this->persist($list);
	}

	/** @param array<int, string> $ids */
	public function reorder(string $listId, array $ids): array {
		$list = $this->get($listId);
		$byId = [];
		foreach ($list['items'] ?? [] as $item) {
			$byId[$item['id']] = $item;
		}
		$ordered = [];
		foreach ($ids as $id) {
			if (isset($byId[$id])) {
				$ordered[] = $byId[$id];
				unset($byId[$id]);
			}
		}
		foreach ($byId as $item) {
			$ordered[] = $item;
		}
		foreach ($ordered as $order => &$item) {
			$item['order'] = $order;
		}
		$list['items'] = $ordered;
		return $this->persist($list);
	}

	/**
	 * Drag a group onto a list: snapshot-copy its current items, record a history
	 * entry with a name snapshot. Never consumes or modifies the group (D5).
	 */
	public function addGroup(string $listId, string $groupId): array {
		$list = $this->get($listId);
		$group = $this->groups->get($groupId); // throws if unknown
		$updated = self::applyGroupToList($list, $group);
		return $this->persist($updated);
	}

	/**
	 * One-click re-add from the "Built from" panel: appends the group's *current*
	 * items as a fresh copy plus a new history entry.
	 */
	public function reAdd(string $listId, string $entryId): array {
		$list = $this->get($listId);
		$entry = null;
		foreach ($list['groupHistory'] ?? [] as $candidate) {
			if (($candidate['entryId'] ?? '') === $entryId) {
				$entry = $candidate;
				break;
			}
		}
		if ($entry === null) {
			throw new ServiceException('History entry not found: ' . $entryId);
		}
		$group = $this->groups->get((string)$entry['groupId']); // throws if group was deleted
		$updated = self::applyGroupToList($list, $group);
		return $this->persist($updated);
	}

	/**
	 * Pure snapshot logic (unit-testable): append a copy of the group's items to
	 * the list and add a timestamped history entry with a name snapshot.
	 */
	public static function applyGroupToList(array $list, array $group): array {
		$entryId = GroupService::newId();
		$itemIds = [];
		$order = count($list['items'] ?? []);

		foreach ($group['items'] ?? [] as $groupItem) {
			$item = [
				'id' => GroupService::newId(),
				'name' => (string)$groupItem['name'],
				'qty' => (string)($groupItem['qty'] ?? ''),
				'note' => (string)($groupItem['note'] ?? ''),
				'checked' => false,
				'fromGroup' => (string)$group['id'],
				'fromGroupItem' => (string)($groupItem['id'] ?? ''),
				'order' => $order++,
			];
			$itemIds[] = $item['id'];
			$list['items'][] = $item;
		}

		$list['groupHistory'][] = [
			'entryId' => $entryId,
			'groupId' => (string)$group['id'],
			'groupNameAtAdd' => (string)$group['name'],
			'addedAt' => gmdate('Y-m-d\TH:i:s\Z'),
			'itemIds' => $itemIds,
		];

		return $list;
	}
}