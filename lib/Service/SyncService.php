<?php
// SPDX-FileCopyrightText: 2026 Sebastian Schumacher
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace OCA\YetAnotherShoppingList\Service;

use OCA\YetAnotherShoppingList\Storage\JsonStorage;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\IL10N;

/**
 * Round-trip sync (Section 6): re-read the exported markdown file and fold
 * checkbox changes made on the phone back into the list.
 *
 * - `- [x]` -> set `checked` on the matching item (matched by line text)
 * - lines newly added on the phone -> appended as unchecked ad-hoc items
 * - the file is the source of truth for `checked` (last-write-wins, single user)
 *
 * Runs automatically when lists are loaded (ListService::getAll) — no manual
 * sync button. A stale file (the list was saved after the last successful
 * export, e.g. behind a Notes editor lock) is re-written instead of folded
 * back, so recent app-side changes are never undone.
 */
class SyncService {

	public function __construct(
		private JsonStorage $storage,
		private FolderResolutionService $folders,
		private ExportService $export,
		private IL10N $l10n,
	) {
	}

	/**
	 * Sync the list's exported file back into it. Returns the updated list.
	 * If no export file exists yet, the list is returned unchanged (flag synced=false).
	 */
	public function sync(string $listId): array {
		$list = $this->storage->loadList($listId);
		if ($list === null) {
			throw new ServiceException('List not found: ' . $listId);
		}

		$folder = $this->folders->getNotesExportFolder();
		$filename = $this->export->exportFilename($list);
		$this->migrateLegacyFile($folder, $filename);
		if (!$folder->nodeExists($filename)) {
			return ['list' => $list, 'synced' => false, 'filename' => $filename];
		}

		$node = $folder->get($filename);
		if (!$node instanceof File) {
			return ['list' => $list, 'synced' => false, 'filename' => $filename];
		}

		// Stale-file guard: the list JSON is newer than the markdown file, so the
		// last app-side change never made it into the file (e.g. the export hit a
		// Notes editor lock). Re-write the file to catch it up; folding the stale
		// file back in would undo that change.
		$listFile = $this->storage->listFileOrNull($listId);
		if ($listFile !== null && $node->getMtime() < $listFile->getMtime()) {
			try {
				$this->export->write($list);
			} catch (\Throwable $e) {
				// Still locked — the file catches up on a later load.
			}
			return ['list' => $list, 'synced' => false, 'filename' => $filename];
		}

		$sections = ExportService::parseMarkdown($node->getContent());
		$updated = self::applySync($list, $sections, $this->l10n->t('Other'));
		if (json_encode($updated) !== json_encode($list)) {
			$this->storage->saveList($updated);
		}
		return ['list' => $updated, 'synced' => true, 'filename' => $filename];
	}

	/**
	 * Upgrade path: earlier versions exported straight into the Notes folder.
	 * Move such a legacy file into the category folder once (best effort), so
	 * checkbox history made there is not lost.
	 */
	private function migrateLegacyFile(Folder $target, string $filename): void {
		if ($target->nodeExists($filename)) {
			return;
		}
		try {
			$legacy = $this->folders->getNotesFolder();
			if ($legacy->getPath() === $target->getPath() || !$legacy->nodeExists($filename)) {
				return;
			}
			$node = $legacy->get($filename);
			if (!$node instanceof File) {
				return;
			}
			$target->newFile($filename, $node->getContent());
			$node->delete();
		} catch (\Throwable $e) {
			// Leave the legacy file alone; the next load retries.
		}
	}

	/**
	 * Pure sync logic (unit-testable): apply parsed markdown sections to the list.
	 */
	public static function applySync(array $list, array $sections, string $otherSection = 'Other'): array {
		// text => checked (first occurrence wins)
		$byText = [];
		foreach ($sections as $section) {
			foreach ($section['items'] as $fileItem) {
				if (!isset($byText[$fileItem['text']])) {
					$byText[$fileItem['text']] = $fileItem['checked'];
				}
			}
		}

		$matchedTexts = [];
		$items = [];
		foreach ($list['items'] ?? [] as $item) {
			$text = ExportService::formatItemText($item);
			if (isset($byText[$text])) {
				// File is the source of truth for `checked`.
				$item['checked'] = $byText[$text];
				$matchedTexts[$text] = true;
			}
			$items[] = $item;
		}

		// Lines newly added on the phone -> unchecked ad-hoc items.
		$order = count($items);
		foreach ($byText as $text => $checked) {
			if (!isset($matchedTexts[$text]) && $text !== '') {
				$items[] = [
					'id' => GroupService::newId(),
					'name' => $text,
					'qty' => '',
					'note' => '',
					'checked' => false,
					'fromGroup' => null,
					'fromGroupItem' => null,
					'order' => $order++,
				];
			}
		}

		$list['items'] = $items;
		return $list;
	}
}