<?php
// SPDX-FileCopyrightText: 2026 Sebastian Schumacher
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace OCA\YetAnotherShoppingList\Service;

use OCA\YetAnotherShoppingList\AppInfo\Application;
use OCP\Files\File;
use OCP\IConfig;
use OCP\IL10N;

/**
 * Markdown export with `- [ ]` checkboxes + round-trip parsing (D3 / Section 6).
 *
 * - Stable filename per list ("Shopping - <name><suffix>"), written into the
 *   Notes app's category folder on every list change, using the Notes app's
 *   file suffix so the file appears natively in Notes.
 * - `##` sections derived from `fromGroup` + `groupNameAtAdd` snapshot;
 *   ad-hoc items get their own section ("Other" / localized).
 */
class ExportService {

	public function __construct(
		private FolderResolutionService $folders,
		private IL10N $l10n,
		private IConfig $config,
	) {
	}

	public function exportFilename(array $list): string {
		return 'Shopping - ' . $list['name'] . $this->folders->getNotesSuffix();
	}

	/**
	 * Write (or overwrite) the list's markdown file in the Notes export folder
	 * (Notes folder + category subfolder). Skips the write when the file
	 * already carries exactly this content.
	 *
	 * @return array{filename: string, path: string}
	 */
	public function write(array $list): array {
		$folder = $this->folders->getNotesExportFolder();
		$filename = $this->exportFilename($list);
		$markdown = self::generateMarkdown(
			(string)$list['name'],
			$list,
			$this->exportGroupHeadings(),
			$this->exportUncheckedOnly(),
			$this->l10n->t('Other')
		);

		if ($folder->nodeExists($filename)) {
			$node = $folder->get($filename);
			if ($node instanceof File) {
				if ($node->getContent() !== $markdown) {
					$node->putContent($markdown);
				}
				return ['filename' => $filename, 'path' => $folder->getPath()];
			}
		}

		$folder->newFile($filename, $markdown);
		return ['filename' => $filename, 'path' => $folder->getPath()];
	}

	/**
	 * Remove the list's markdown file (called when the list is deleted).
	 */
	public function deleteFile(array $list): bool {
		$folder = $this->folders->getNotesExportFolder();
		$filename = $this->exportFilename($list);
		if (!$folder->nodeExists($filename)) {
			return false;
		}
		$folder->get($filename)->delete();
		return true;
	}

	private function exportGroupHeadings(): bool {
		return $this->config->getAppValue(Application::APP_NAME, 'exportGroupHeadings', '1') === '1';
	}

	private function exportUncheckedOnly(): bool {
		return $this->config->getAppValue(Application::APP_NAME, 'exportUncheckedOnly', '0') === '1';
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