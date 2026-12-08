<?php

declare(strict_types=1);

namespace Tests;

use OCA\YetAnotherShoppingList\Service\ExportService;
use OCA\YetAnotherShoppingList\Service\SyncService;
use PHPUnit\Framework\TestCase;

/**
 * Markdown export + round-trip sync (PLAN Section 6 / D3).
 */
class MarkdownRoundTripTest extends TestCase {

	private function sampleList(): array {
		return [
			'version' => 1,
			'id' => 'weekly',
			'name' => 'weekly',
			'groupHistory' => [
				[
					'entryId' => 'e1',
					'groupId' => 'apple-pie',
					'groupNameAtAdd' => 'Apfelkuchen',
					'addedAt' => '2026-12-08T10:00:00Z',
					'itemIds' => ['i1', 'i2'],
				],
			],
			'items' => [
				['id' => 'i1', 'name' => 'Mehl', 'qty' => '200 g', 'note' => '', 'checked' => false, 'fromGroup' => 'apple-pie', 'fromGroupItem' => 'g1', 'order' => 0],
				['id' => 'i2', 'name' => 'Äpfel', 'qty' => '4', 'note' => '', 'checked' => true, 'fromGroup' => 'apple-pie', 'fromGroupItem' => 'g2', 'order' => 1],
				['id' => 'i3', 'name' => 'Kaffee', 'qty' => '', 'note' => '', 'checked' => false, 'fromGroup' => null, 'fromGroupItem' => null, 'order' => 2],
			],
		];
	}

	// ------------------------------------------------------------------ generation

	public function testGenerateMarkdownUsesGroupHistoryNameAsSection(): void {
		$md = ExportService::generateMarkdown('weekly', $this->sampleList(), true, false, 'Sonstiges');

		$this->assertStringContainsString("# Shopping — weekly", $md);
		$this->assertStringContainsString('## Apfelkuchen', $md);
		$this->assertStringContainsString('## Sonstiges', $md);
		// Group section comes before the ad-hoc section
		$this->assertLessGreaterThanPosition($md, '## Apfelkuchen', '## Sonstiges');
	}

	public function testGenerateMarkdownCheckboxFormat(): void {
		$md = ExportService::generateMarkdown('weekly', $this->sampleList(), true, false, 'Sonstiges');

		$this->assertStringContainsString('- [ ] 200 g Mehl', $md);
		$this->assertStringContainsString('- [x] 4 Äpfel', $md);
		$this->assertStringContainsString('- [ ] Kaffee', $md);
	}

	public function testGenerateMarkdownWithoutGroupHeadingsPutsEverythingInOther(): void {
		$md = ExportService::generateMarkdown('weekly', $this->sampleList(), false, false, 'Sonstiges');

		$this->assertStringNotContainsString('## Apfelkuchen', $md);
		$this->assertSame(1, substr_count($md, '## Sonstiges'));
	}

	public function testGenerateMarkdownUncheckedOnlyFiltersCheckedItems(): void {
		$md = ExportService::generateMarkdown('weekly', $this->sampleList(), true, true, 'Sonstiges');

		$this->assertStringNotContainsString('Äpfel', $md);
		$this->assertStringContainsString('Mehl', $md);
	}

	public function testGenerateMarkdownFallsBackToGroupIdWithoutHistory(): void {
		$list = $this->sampleList();
		$list['groupHistory'] = [];
		$md = ExportService::generateMarkdown('weekly', $list, true, false, 'Sonstiges');
		$this->assertStringContainsString('## apple-pie', $md);
	}

	public function testFormatItemTextIncludesNoteInParentheses(): void {
		$this->assertSame(
			'200 g Mehl (sieve)',
			ExportService::formatItemText(['qty' => '200 g', 'name' => 'Mehl', 'note' => 'sieve'])
		);
		$this->assertSame('Mehl', ExportService::formatItemText(['qty' => '', 'name' => 'Mehl', 'note' => '']));
	}

	// ------------------------------------------------------------------ parsing

	public function testParseMarkdownReadsSectionsAndCheckboxes(): void {
		$md = "# Shopping — weekly\n\n## Apfelkuchen\n- [ ] 200 g Mehl\n- [x] 4 Äpfel\n\n## Sonstiges\n- [ ] Kaffee\n";
		$sections = ExportService::parseMarkdown($md);

		$this->assertCount(2, $sections);
		$this->assertSame('Apfelkuchen', $sections[0]['heading']);
		$this->assertTrue($sections[0]['items'][0]['checked'] === false);
		$this->assertTrue($sections[0]['items'][1]['checked'] === true);
		$this->assertSame('Sonstiges', $sections[1]['heading']);
	}

	public function testParseMarkdownIgnoresProseLines(): void {
		$sections = ExportService::parseMarkdown("# Title\n\nSome prose\n\n- [ ] task\n");
		$this->assertCount(1, $sections);
		$this->assertCount(1, $sections[0]['items']);
	}

	// ------------------------------------------------------------------ round trip

	public function testRoundTripSyncAppliesCheckboxesFromPhone(): void {
		$list = $this->sampleList();
		$md = ExportService::generateMarkdown('weekly', $list, true, false, 'Sonstiges');

		// Simulate ticking "Mehl" on the phone
		$md = str_replace('- [ ] 200 g Mehl', '- [x] 200 g Mehl', $md);

		$updated = SyncService::applySync($list, ExportService::parseMarkdown($md), 'Sonstiges');

		$this->assertTrue($updated['items'][0]['checked']);
		$this->assertTrue($updated['items'][1]['checked']); // stays checked
		$this->assertCount(3, $updated['items']);
	}

	public function testRoundTripSyncAppendsNewPhoneLinesAsUncheckedAdHocItems(): void {
		$list = $this->sampleList();
		$md = ExportService::generateMarkdown('weekly', $list, true, false, 'Sonstiges');
		$md .= "- [ ] Batteries AAA\n";

		$updated = SyncService::applySync($list, ExportService::parseMarkdown($md), 'Sonstiges');

		$this->assertCount(4, $updated['items']);
		$newItem = $updated['items'][3];
		$this->assertSame('Batteries AAA', $newItem['name']);
		$this->assertFalse($newItem['checked']);
		$this->assertNull($newItem['fromGroup']);
	}

	public function testRoundTripSyncIsIdempotent(): void {
		$list = $this->sampleList();
		$md = ExportService::generateMarkdown('weekly', $list, true, false, 'Sonstiges');
		$once = SyncService::applySync($list, ExportService::parseMarkdown($md), 'Sonstiges');
		$twice = SyncService::applySync($once, ExportService::parseMarkdown($md), 'Sonstiges');

		$this->assertCount(count($list['items']), $twice['items']);
		$this->assertSame($once['items'], $twice['items']);
	}

	private function assertLessGreaterThanPosition(string $haystack, string $needle, string $after): void {
		$this->assertLessThan(strpos($haystack, $after), strpos($haystack, $needle));
	}
}