<?php
// SPDX-FileCopyrightText: 2026 Sebastian Schumacher
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace OCA\YetAnotherShoppingList\Service;

use OCP\App\IAppManager;
use OCP\Files\File;
use OCP\Files\Folder;

/**
 * Nextcloud Cookbook import (Section 7).
 *
 * - Detects the Cookbook app (graceful message if not installed).
 * - Resolves the recipe folder via FolderResolutionService (no hardcoded paths).
 * - Parses recipe.json (schema.org Recipe) into a NEW group template —
 *   never directly a list.
 */
class CookbookService {

	public function __construct(
		private FolderResolutionService $folders,
		private GroupService $groups,
		private IAppManager $appManager,
	) {
	}

	public function isInstalled(): bool {
		return $this->appManager->isEnabledForAnyone('cookbook');
	}

	/**
	 * List recipes in the resolved Cookbook folder.
	 *
	 * @return array<int, array{path: string, name: string, ingredientCount: int}>
	 */
	public function listRecipes(): array {
		if (!$this->isInstalled()) {
			throw new ServiceException('The Cookbook app is not installed/enabled');
		}
		$folder = $this->folders->getCookbookFolder();
		if ($folder === null) {
			throw new ServiceException('No Cookbook recipe folder could be resolved — set one in the app settings');
		}

		// Node::getPath() is storage-absolute (e.g. /admin/files/Rezepte/Apfelkuchen);
		// report paths relative to the user root so import() can resolve them.
		$userRootPath = rtrim($this->folders->getRootFolder()->getPath(), '/');

		$recipes = [];
		foreach ($folder->getDirectoryListing() as $node) {
			if (!$node instanceof Folder || !$node->nodeExists('recipe.json')) {
				continue;
			}
			$recipeFile = $node->get('recipe.json');
			if (!$recipeFile instanceof File) {
				continue;
			}
			$json = json_decode($recipeFile->getContent(), true);
			if (!is_array($json)) {
				continue;
			}
			$parsed = self::parseRecipe($json);
			$fullPath = $node->getPath();
			$relative = $userRootPath !== '' && str_starts_with($fullPath, $userRootPath . '/')
				? substr($fullPath, strlen($userRootPath) + 1)
				: $fullPath;
			$recipes[] = [
				'path' => $relative,
				'name' => $parsed['name'] !== '' ? $parsed['name'] : $node->getName(),
				'ingredientCount' => count($parsed['items']),
			];
		}
		return $recipes;
	}

	/**
	 * Import a recipe folder into a new group template.
	 */
	public function import(string $recipePath): array {
		if (!$this->isInstalled()) {
			throw new ServiceException('The Cookbook app is not installed/enabled');
		}
		$userRoot = $this->folders->getRootFolder();
		$relative = trim($recipePath, '/');
		if (!$userRoot->nodeExists($relative . '/recipe.json')) {
			throw new ServiceException('Recipe not found: ' . $recipePath);
		}
		$recipeFile = $userRoot->get($relative . '/recipe.json');
		if (!$recipeFile instanceof File) {
			throw new ServiceException('Recipe not found: ' . $recipePath);
		}
		$json = json_decode($recipeFile->getContent(), true);
		if (!is_array($json)) {
			throw new ServiceException('Invalid recipe.json: ' . $recipePath);
		}

		$parsed = self::parseRecipe($json);
		$items = array_map(static fn (array $item): array => [
			'name' => $item['name'],
			'qty' => $item['qty'],
			'note' => '',
		], $parsed['items']);

		$name = $parsed['name'] !== '' ? $parsed['name'] : basename($recipePath);
		return $this->groups->create($name, $items, [
			'type' => 'cookbook',
			'path' => $recipePath,
			'note' => $parsed['note'],
		]);
	}

	/**
	 * Parse a schema.org Recipe JSON. Pure — unit-testable.
	 *
	 * @return array{name: string, note: string, items: array<int, array{qty: string, name: string}>}
	 */
	public static function parseRecipe(array $json): array {
		$name = trim((string)($json['name'] ?? ''));

		$note = '';
		$yield = $json['recipeYield'] ?? '';
		if (is_array($yield)) {
			$yield = implode(', ', $yield);
		}
		$note = trim((string)$yield);

		$ingredients = $json['recipeIngredient'] ?? [];
		if (!is_array($ingredients)) {
			$ingredients = [];
		}
		$items = [];
		foreach ($ingredients as $raw) {
			$raw = trim((string)$raw);
			if ($raw === '') {
				continue;
			}
			$split = self::splitIngredient($raw);
			$items[] = $split;
		}

		return ['name' => $name, 'note' => $note, 'items' => $items];
	}

	/**
	 * Heuristically split a leading quantity off an ingredient string:
	 * "200 g Mehl" -> {qty: "200 g", name: "Mehl"}, "1 TL Salz" -> {qty: "1 TL", name: "Salz"}.
	 *
	 * @return array{qty: string, name: string}
	 */
	public static function splitIngredient(string $raw): array {
		$raw = trim($raw);
		$pattern = '/^(\d+(?:[.,\/]\d+)?(?:\s*(?:kg|g|mg|l|ml|dl|cl|el|tl|tbsp|tsp|cup))?)'
			. '((?:\s*(?:kg|g|mg|l|ml|dl|cl|el|tl|tbsp|tsp|cup))?\.?\s*)'
			. '(.*)$/i';
		if (preg_match($pattern, $raw, $m)) {
			$qty = trim($m[1] . $m[2]);
			$name = trim($m[3]);
			if ($qty !== '' && $name !== '') {
				return ['qty' => $qty, 'name' => $name];
			}
		}
		return ['qty' => '', 'name' => $raw];
	}
}