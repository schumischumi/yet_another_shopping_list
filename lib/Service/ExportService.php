<?php

declare(strict_types=1);

namespace OCA\YetAnotherShoppingList\Service;

use OCA\YetAnotherShoppingList\Storage\JsonStorage;
use OCP\Files\File;
use OCP\IL10N;

/**
 * Markdown export with `- [ ]` checkboxes + round-trip parsing (D3 / Section 6).
 *
 * - Stable filename per list ("Shopping - <name><suffix>"), overwritten on each
 *   export, using the Notes app's file suffix so the file appears natively in Notes.
 * - `##` sections derived from `fromGroup` + `groupNameAtAdd` snapshot;
 *   ad-hoc items get their own section ("Other" / localized).
 */
class ExportService {

	public function __construct(
		private JsonStorage $storage,
		private FolderResolutionService $folders,
		private IL10N $l10n,
	) {
	}

	public function exportFilename(array $list): string {
		return 'Shopping - ' . $list['name'] . $this->folders->getNotesSuffix();
	}

	/**
	 * Write (or overwrite) the list's markdown file in the Notes folder.
	 *
	 * @return array{filename: string, path: string}
	 */
	public function export(string $listId, bool $groupHeadings = true, bool $uncheckedOnly = false): array {
		$list = $this->storage->loadList($listId);
		if ($list === null) {
			throw new ServiceException('List not found: ' . $listId);
		}

		$folder = $this->folders->getNotesFolder();
		$filename = $this->exportFilename($list);
		$markdown = self::generateMarkdown(
			(string)$list['name'],
			$list,
			$groupHeadings,
			$uncheckedOnly,
			$this->l10n->t('Other')
		);

		if ($folder->nodeExists($filename)) {
			$node = $folder->get($filename);
			if ($node instanceof File) {
				$node->putContent($markdown);
			}
		} else {
			$folder->newFile($filename, $markdown);
		}

		return ['filename' => $filename, 'path' => $folder->getPath()];
	}

	/**
	 * Generate the markdown document. Pure function — unit-testable.
	 */
	public static function generateMarkdown(
		string $listName,
		array $list,
		bool $groupHeadings = true,
		bool $uncheckedOnly = false,
		string $otherSection = 'Other',
	): string {
		$items = $list['items'] ?? [];

		// Section titles for groups, in order of first appearance, using the
		// groupNameAtAdd snapshot from the list history (survives group renames).
		$historyNames = [];
		foreach ($list['groupHistory'] ?? [] as $entry) {
			$historyNames[(string)($entry['groupId'] ?? '')] = (string)($entry['groupNameAtAdd'] ?? '');
		}
		$titles = [];
		if ($groupHeadings) {
			foreach ($items as $item) {
				$groupId = (string)($item['fromGroup'] ?? '');
				if ($groupId !== '' && !isset($titles[$groupId])) {
					$name = $historyNames[$groupId] ?? '';
					$titles[$groupId] = $name !== '' ? $name : $groupId;
				}
			}
		}

		$sections = []; // title => lines
		foreach ($items as $item) {
			if ($uncheckedOnly && !empty($item['checked'])) {
				continue;
			}
			$line = '- [' . (!empty($item['checked']) ? 'x' : ' ') . '] ' . self::formatItemText($item);
			if ($groupHeadings && (string)($item['fromGroup'] ?? '') !== '') {
				$title = $titles[(string)$item['fromGroup']] ?? (string)$item['fromGroup'];
			} else {
				$title = $otherSection;
			}
			$sections[$title][] = $line;
		}

		$markdown = "# Shopping — " . $listName . "\n";
		foreach ($sections as $title => $lines) {
			$markdown .= "\n## " . $title . "\n" . implode("\n", $lines) . "\n";
		}
		return $markdown;
	}

	/**
	 * Canonical line text for an item — used both for generation and for
	 * round-trip matching on sync.
	 */
	public static function formatItemText(array $item): string {
		$qty = trim((string)($item['qty'] ?? ''));
		$name = trim((string)($item['name'] ?? ''));
		$note = trim((string)($item['note'] ?? ''));
		$text = trim($qty . ' ' . $name);
		if ($note !== '') {
			$text .= ' (' . $note . ')';
		}
		return $text;
	}

	/**
	 * Parse a markdown document back into sections/checkbox lines. Pure — testable.
	 *
	 * @return array<int, array{heading: ?string, items: array<int, array{checked: bool, text: string}>}>
	 */
	public static function parseMarkdown(string $markdown): array {
		$sections = [];
		$current = -1;
		foreach (preg_split('/\R/', $markdown) ?: [] as $line) {
			if (preg_match('/^##\s+(.*)$/u', $line, $m)) {
				$sections[] = ['heading' => trim($m[1]), 'items' => []];
				$current = count($sections) - 1;
				continue;
			}
			if (preg_match('/^[-*]\s+\[( |x|X)\]\s*(.*)$/u', $line, $m)) {
				if ($current === -1) {
					$sections[] = ['heading' => null, 'items' => []];
					$current = count($sections) - 1;
				}
				$sections[$current]['items'][] = [
					'checked' => strtolower($m[1]) === 'x',
					'text' => trim($m[2]),
				];
			}
		}
		return $sections;
	}
}