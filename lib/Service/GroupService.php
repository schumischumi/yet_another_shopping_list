<?php
// SPDX-FileCopyrightText: 2026 Sebastian Schumacher
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace OCA\YetAnotherShoppingList\Service;

use OCA\YetAnotherShoppingList\Storage\JsonStorage;

/**
 * CRUD for reusable ingredient-group templates (Section 4).
 * Groups are never mutated by shopping lists — they are permanent templates.
 */
class GroupService {

	public function __construct(
		private JsonStorage $storage,
	) {
	}

	/** @return array<int, array> */
	public function getAll(): array {
		return array_values($this->storage->loadGroups()['groups']);
	}

	public function get(string $groupId): array {
		$group = $this->storage->getGroup($groupId);
		if ($group === null) {
			throw new ServiceException('Group not found: ' . $groupId);
		}
		return $group;
	}

	public function create(string $name, array $items = [], array $source = []): array {
		$name = trim($name);
		if ($name === '') {
			throw new ServiceException('Group name is required');
		}
		$data = $this->storage->loadGroups();
		$group = [
			'id' => self::newId(),
			'name' => $name,
			'source' => $source,
			'items' => self::normalizeItems($items),
		];
		$data['groups'][] = $group;
		$this->storage->saveGroups($data);
		return $group;
	}

	public function update(string $groupId, string $name, array $items): array {
		$name = trim($name);
		if ($name === '') {
			throw new ServiceException('Group name is required');
		}
		$data = $this->storage->loadGroups();
		foreach ($data['groups'] as $i => $group) {
			if (($group['id'] ?? '') === $groupId) {
				$data['groups'][$i]['name'] = $name;
				$data['groups'][$i]['items'] = self::normalizeItems($items);
				$this->storage->saveGroups($data);
				return $data['groups'][$i];
			}
		}
		throw new ServiceException('Group not found: ' . $groupId);
	}

	public function delete(string $groupId): bool {
		$data = $this->storage->loadGroups();
		$before = count($data['groups']);
		$data['groups'] = array_values(array_filter(
			$data['groups'],
			static fn (array $g) => ($g['id'] ?? '') !== $groupId
		));
		if (count($data['groups']) === $before) {
			return false;
		}
		$this->storage->saveGroups($data);
		return true;
	}

	/** @param array<int, string> $ids the new order of group ids */
	public function reorder(array $ids): void {
		$data = $this->storage->loadGroups();
		$byId = [];
		foreach ($data['groups'] as $group) {
			$byId[$group['id']] = $group;
		}
		$ordered = [];
		foreach ($ids as $id) {
			if (isset($byId[$id])) {
				$ordered[] = $byId[$id];
				unset($byId[$id]);
			}
		}
		// Keep any groups not mentioned (defensive)
		foreach ($byId as $group) {
			$ordered[] = $group;
		}
		$data['groups'] = $ordered;
		$this->storage->saveGroups($data);
	}

	/**
	 * Normalize item rows: {id, name, qty, note, order}.
	 */
	public static function normalizeItems(array $items): array {
		$normalized = [];
		$order = 0;
		foreach ($items as $item) {
			$name = trim((string)($item['name'] ?? ''));
			if ($name === '') {
				continue;
			}
			$normalized[] = [
				'id' => (string)($item['id'] ?? '') !== '' ? (string)$item['id'] : self::newId(),
				'name' => $name,
				'qty' => trim((string)($item['qty'] ?? '')),
				'note' => trim((string)($item['note'] ?? '')),
				'order' => $order++,
			];
		}
		return $normalized;
	}

	public static function newId(): string {
		return bin2hex(random_bytes(8));
	}
}