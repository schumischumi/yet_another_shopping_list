<?php

/**
 * Backend end-to-end smoke test against a running Nextcloud instance.
 * Dev-only tool — excluded from the app tarball.
 *
 * Run inside the dev container:
 *   podman exec -u www-data yasl-nc php /var/www/html/custom_apps/yet_another_shopping_list/tools/e2e.php
 */

define('OC_CONSOLE', true);
require_once '/var/www/html/lib/base.php';

use OCA\YetAnotherShoppingList\AppInfo\Application;
use OCA\YetAnotherShoppingList\Service\CookbookService;
use OCA\YetAnotherShoppingList\Service\ExportService;
use OCA\YetAnotherShoppingList\Service\FolderResolutionService;
use OCA\YetAnotherShoppingList\Service\GroupService;
use OCA\YetAnotherShoppingList\Service\ListService;
use OCA\YetAnotherShoppingList\Service\SyncService;
use OCA\YetAnotherShoppingList\Storage\JsonStorage;
use OCP\Files\File;

$server = \OC::$server;
$userManager = $server->query(\OCP\IUserManager::class);
$userSession = $server->query(\OCP\IUserSession::class);
$config = $server->query(\OCP\IConfig::class);

$user = $userManager->get('admin');
if ($user === null) {
	fwrite(STDERR, "FAIL: admin user not found\n");
	exit(1);
}
$userSession->setUser($user);

$failures = 0;
$check = static function (string $label, bool $ok) use (&$failures): void {
	echo ($ok ? "PASS" : "FAIL") . ": $label\n";
	if (!$ok) {
		$failures++;
	}
};

// Idempotency: remove artifacts from previous runs.
$userRoot = $server->query(\OCP\Files\IRootFolder::class)->getUserFolder('admin');
foreach (['Shopping list', 'Rezepte'] as $dir) {
	if ($userRoot->nodeExists($dir) && $userRoot->get($dir) instanceof \OCP\Files\Folder) {
		$userRoot->get($dir)->delete();
	}
}
if ($userRoot->nodeExists('Notizen') && $userRoot->get('Notizen') instanceof \OCP\Files\Folder) {
	foreach ($userRoot->get('Notizen')->getDirectoryListing() as $node) {
		if (str_starts_with($node->getName(), 'Shopping - ')) {
			$node->delete();
		}
	}
}

$app = new Application();
$container = $app->getContainer();

$folders = $container->get(FolderResolutionService::class);
$storage = $container->get(JsonStorage::class);
$groupService = $container->get(GroupService::class);
$listService = $container->get(ListService::class);
$exportService = $container->get(ExportService::class);
$syncService = $container->get(SyncService::class);
$cookbookService = $container->get(CookbookService::class);

// ---------------------------------------------------------------- 1. data folder
$dataFolder = $folders->getDataFolder();
$check('data folder resolved+created: ' . $dataFolder->getPath(), $dataFolder->getPath() !== '');

// ---------------------------------------------------------------- 2. groups
$group = $groupService->create('Apfelkuchen', [
	['name' => 'Mehl', 'qty' => '200 g'],
	['name' => 'Äpfel', 'qty' => '4'],
	['name' => 'Zimt', 'qty' => '1 TL'],
]);
$check('groups.json written in data folder', $dataFolder->nodeExists('groups.json'));
$check('group has 3 items', count($group['items']) === 3);

// ---------------------------------------------------------------- 3. list + drag group onto list
$list = $listService->create('weekly');
$listId = (string)$list['id'];
$check('lists/weekly.json written', $storage->listsFolder()->nodeExists('weekly.json'));

$updated = $listService->addGroup($listId, $group['id']);
$check('group copied into list (3 items)', count($updated['items']) === 3);
$check('items carry fromGroup provenance', ($updated['items'][0]['fromGroup'] ?? '') === $group['id']);
$check('history entry recorded with name snapshot', ($updated['groupHistory'][0]['groupNameAtAdd'] ?? '') === 'Apfelkuchen');
$check('group template untouched', count($groupService->get((string)$group['id'])['items']) === 3);

// ---------------------------------------------------------------- 4. export markdown into Notes folder
$exportResult = $exportService->export($listId);
$notesFolder = $folders->getNotesFolder();
$check('notes folder resolved: ' . $notesFolder->getPath(), $notesFolder->getPath() !== '');
$check('export file written: ' . $exportResult['filename'], $notesFolder->nodeExists($exportResult['filename']));

$mdNode = $notesFolder->get($exportResult['filename']);
$md = $mdNode instanceof File ? $mdNode->getContent() : '';
$check('markdown has header', str_contains($md, '# Shopping — weekly'));
$check('markdown has group section', str_contains($md, '## Apfelkuchen'));
$check('markdown has checkboxes', str_contains($md, '- [ ] 200 g Mehl'));

// ---------------------------------------------------------------- 5. round-trip: simulate phone edits
$md = str_replace('- [ ] 200 g Mehl', '- [x] 200 g Mehl', $md) . "- [ ] Batteries AAA\n";
$mdNode->putContent($md);

$sync = $syncService->sync($listId);
$check('sync applied', $sync['synced'] === true);
$mehl = null;
foreach ($sync['list']['items'] as $item) {
	if ($item['name'] === 'Mehl') {
		$mehl = $item;
	}
}
$check('Mehl checked from phone', ($mehl['checked'] ?? false) === true);
$check('new phone line added as unchecked ad-hoc item',
	count($sync['list']['items']) === 4
	&& ($sync['list']['items'][3]['name'] ?? '') === 'Batteries AAA'
	&& ($sync['list']['items'][3]['fromGroup'] ?? null) === null);

// ---------------------------------------------------------------- 6. cookbook import
$config->setUserValue('admin', 'cookbook', 'folder', 'Rezepte');
$userRoot = $folders->getRootFolder();
$recipeFolder = $userRoot->newFolder('Rezepte')->newFolder('Apfelkuchen');
$recipeFolder->newFile('recipe.json', json_encode([
	'name' => 'Apfelkuchen',
	'recipeYield' => '12 Stück',
	'recipeIngredient' => ['200 g Mehl', '4 Äpfel', '1 TL Zimt', '150 g Butter'],
], JSON_UNESCAPED_UNICODE));

$check('cookbook app detected', $cookbookService->isInstalled());
$cookbookFolder = $folders->getCookbookFolder();
$check('cookbook folder resolved from user config: ' . ($cookbookFolder?->getPath() ?? 'null'),
	$cookbookFolder !== null && str_contains($cookbookFolder->getPath(), 'Rezepte'));

$recipes = $cookbookService->listRecipes();
$check('recipe listed', count($recipes) === 1 && $recipes[0]['name'] === 'Apfelkuchen');

$imported = $cookbookService->import($recipes[0]['path']);
$check('import created group: ' . $imported['name'], $imported['name'] === 'Apfelkuchen');
$check('import split qty/name: ' . ($imported['items'][0]['qty'] ?? '') . ' ' . ($imported['items'][0]['name'] ?? ''),
	($imported['items'][0]['qty'] ?? '') === '200 g' && ($imported['items'][0]['name'] ?? '') === 'Mehl');
$check('import carries cookbook source', ($imported['source']['type'] ?? '') === 'cookbook');

// ---------------------------------------------------------------- 7. re-add from history
$reAdded = $listService->reAdd($listId, (string)$updated['groupHistory'][0]['entryId']);
$check('re-add appends current group items', count($reAdded['items']) === 7);
$check('history now has 2 entries', count($reAdded['groupHistory']) === 2);

echo $failures === 0 ? "\nE2E OK\n" : "\nE2E FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);