<?php

declare(strict_types=1);

namespace OCA\YetAnotherShoppingList\Service;

use OCA\YetAnotherShoppingList\Storage\JsonStorage;
use OCP\IL10N;

/**
 * Round-trip sync (Section 6): re-read the exported markdown file and fold
 * checkbox changes made on the phone back into the list.
 *
 * - `- [x]` -> set `checked` on the matching item (matched by line text)
 * - lines newly added on the phone -> appended as unchecked ad-hoc items
 * - the file is the source of truth for `checked` (last-write-wins, single user)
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

		$folder = $this->folders->getNotesFolder();
		$filename = $this->export->exportFilename($list);
		if (!$folder->nodeExists($filename)) {
			return ['list' => $list, 'synced' => false, 'filename' => $filename];
		}

		$node = $folder->get($filename);
		if (!$node instanceof \OCP\Files\File) {
			return ['list' => $list, 'synced' => false, 'filename' => $filename];
		}

		$sections = ExportService::parseMarkdown($node->getContent());
		$updated = self::applySync($list, $sections, $this->l10n->t('Other'));
		$this->storage->saveList($updated);
		return ['list' => $updated, 'synced' => true, 'filename' => $filename];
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