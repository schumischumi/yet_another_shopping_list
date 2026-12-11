<?php
// SPDX-FileCopyrightText: 2026 Sebastian Schumacher
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace OCA\YetAnotherShoppingList\Storage;

use OCA\YetAnotherShoppingList\Service\FolderResolutionService;
use OCA\YetAnotherShoppingList\Service\ServiceException;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;

/**
 * JSON file storage, folder-scoped per user (file-first, like Cookbook).
 *
 * Layout inside the data folder:
 *   groups.json
 *   lists/<slug>.json
 *
 * Uses only the public OCP\Files API (Folder::get/nodeExists/newFile/
 * getOrCreateFolder/getDirectoryListing), available since NC 33.
 */
class JsonStorage {

	public const SCHEMA_VERSION = 1;

	public function __construct(
		private IRootFolder $rootFolder,
		private FolderResolutionService $folders,
	) {
	}

	public function dataFolder(): Folder {
		return $this->folders->getDataFolder();
	}

	// ---------------------------------------------------------------- groups

	public function loadGroups(): array {
		$folder = $this->dataFolder();
		$file = $this->getFileOrNull($folder, 'groups.json');
		if ($file === null) {
			return ['version' => self::SCHEMA_VERSION, 'groups' => []];
		}
		$data = json_decode($file->getContent(), true);
		if (!is_array($data) || !isset($data['groups']) || !is_array($data['groups'])) {
			return ['version' => self::SCHEMA_VERSION, 'groups' => []];
		}
		return $data;
	}

	public function saveGroups(array $data): void {
		$data['version'] = $data['version'] ?? self::SCHEMA_VERSION;
		$this->writeJson($this->dataFolder(), 'groups.json', $data);
	}

	public function getGroup(string $groupId): ?array {
		foreach ($this->loadGroups()['groups'] as $group) {
			if (($group['id'] ?? '') === $groupId) {
				return $group;
			}
		}
		return null;
	}

	// ---------------------------------------------------------------- lists

	public function listsFolder(): Folder {
		return $this->folders->ensureFolder($this->dataFolder(), 'lists');
	}

	/** @return array<int, array> all lists, sorted by name */
	public function loadLists(): array {
		$folder = $this->listsFolder();
		$lists = [];
		foreach ($folder->getDirectoryListing() as $node) {
			if ($node instanceof File && str_ends_with($node->getName(), '.json')) {
				$data = json_decode($node->getContent(), true);
				if (is_array($data) && isset($data['id'])) {
					$lists[] = $data;
				}
			}
		}
		usort($lists, static fn (array $a, array $b) => strcasecmp((string)$a['name'], (string)$b['name']));
		return $lists;
	}

	public function loadList(string $listId): ?array {
		$file = $this->listFileOrNull($listId);
		if ($file === null) {
			return null;
		}
		$data = json_decode($file->getContent(), true);
		return is_array($data) ? $data : null;
	}

	/** The list's JSON file node (or null) — used for mtime comparisons. */
	public function listFileOrNull(string $listId): ?File {
		return $this->getFileOrNull($this->listsFolder(), self::slugify($listId) . '.json');
	}

	public function saveList(array $list): void {
		$list['version'] = $list['version'] ?? self::SCHEMA_VERSION;
		$path = self::slugify((string)($list['id'] ?? '')) . '.json';
		if ($path === '.json') {
			throw new ServiceException('List id is required');
		}
		$this->writeJson($this->listsFolder(), $path, $list);
	}

	public function deleteList(string $listId): bool {
		$folder = $this->listsFolder();
		$path = self::slugify($listId) . '.json';
		if (!$folder->nodeExists($path)) {
			return false;
		}
		$folder->get($path)->delete();
		return true;
	}

	// ---------------------------------------------------------------- helpers

	private function getFileOrNull(Folder $folder, string $name): ?File {
		if (!$folder->nodeExists($name)) {
			return null;
		}
		$node = $folder->get($name);
		return $node instanceof File ? $node : null;
	}

	private function writeJson(Folder $folder, string $name, array $data): void {
		$json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$existing = $this->getFileOrNull($folder, $name);
		if ($existing !== null) {
			$existing->putContent($json);
		} else {
			$folder->newFile($name, $json);
		}
	}

	public static function slugify(string $value): string {
		$value = mb_strtolower(trim($value));
		// Keep unicode letters/digits, collapse everything else to '-'
		$value = preg_replace('/[^\p{L}\p{N}]+/u', '-', $value) ?? '';
		$value = trim($value, '-');
		return $value === '' ? bin2hex(random_bytes(4)) : $value;
	}
}