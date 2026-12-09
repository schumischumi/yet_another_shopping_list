<?php

declare(strict_types=1);

namespace OCA\YetAnotherShoppingList\Controller;

use OCA\YetAnotherShoppingList\AppInfo\Application;
use OCA\YetAnotherShoppingList\Service\CookbookService;
use OCA\YetAnotherShoppingList\Service\ExportService;
use OCA\YetAnotherShoppingList\Service\FolderResolutionService;
use OCA\YetAnotherShoppingList\Service\GroupService;
use OCA\YetAnotherShoppingList\Service\ListService;
use OCA\YetAnotherShoppingList\Service\ServiceException;
use OCA\YetAnotherShoppingList\Service\SyncService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\Attribute\Route;
use OCP\IConfig;
use OCP\IRequest;

class ApiController extends Controller {

	public function __construct(
		IRequest $request,
		private GroupService $groups,
		private ListService $lists,
		private ExportService $export,
		private SyncService $sync,
		private CookbookService $cookbook,
		private FolderResolutionService $folders,
		private IConfig $config,
	) {
		parent::__construct(Application::APP_NAME, $request);
	}

	// ---------------------------------------------------------------- groups

	#[NoAdminRequired]
	#[Route(Route::TYPE_FRONTPAGE, 'GET', '/api/groups')]
	public function getGroups(): JSONResponse {
		return new JSONResponse(['groups' => $this->groups->getAll()]);
	}

	#[NoAdminRequired]
	#[Route(Route::TYPE_FRONTPAGE, 'POST', '/api/groups')]
	public function createGroup(string $name, array $items = [], array $source = []): JSONResponse {
		return $this->guard(fn () => new JSONResponse($this->groups->create($name, $items, $source)));
	}

	#[NoAdminRequired]
	#[Route(Route::TYPE_FRONTPAGE, 'PUT', '/api/groups/{id}')]
	public function updateGroup(string $id, string $name, array $items = []): JSONResponse {
		return $this->guard(fn () => new JSONResponse($this->groups->update($id, $name, $items)));
	}

	#[NoAdminRequired]
	#[Route(Route::TYPE_FRONTPAGE, 'DELETE', '/api/groups/{id}')]
	public function deleteGroup(string $id): JSONResponse {
		return $this->guard(fn () => new JSONResponse(['deleted' => $this->groups->delete($id)]));
	}

	#[NoAdminRequired]
	#[Route(Route::TYPE_FRONTPAGE, 'POST', '/api/groups/reorder')]
	public function reorderGroups(array $ids): JSONResponse {
		return $this->guard(fn () => new JSONResponse($this->groups->reorder($ids)));
	}

	// ---------------------------------------------------------------- lists

	#[NoAdminRequired]
	#[Route(Route::TYPE_FRONTPAGE, 'GET', '/api/lists')]
	public function getLists(): JSONResponse {
		return new JSONResponse(['lists' => $this->lists->getAll()]);
	}

	#[NoAdminRequired]
	#[Route(Route::TYPE_FRONTPAGE, 'POST', '/api/lists')]
	public function createList(string $name): JSONResponse {
		return $this->guard(fn () => new JSONResponse($this->lists->create($name)));
	}

	#[NoAdminRequired]
	#[Route(Route::TYPE_FRONTPAGE, 'DELETE', '/api/lists/{id}')]
	public function deleteList(string $id): JSONResponse {
		return $this->guard(fn () => new JSONResponse(['deleted' => $this->lists->delete($id)]));
	}

	#[NoAdminRequired]
	#[Route(Route::TYPE_FRONTPAGE, 'PUT', '/api/lists/{id}/items')]
	public function updateListItems(string $id, array $items): JSONResponse {
		return $this->guard(fn () => new JSONResponse($this->lists->updateItems($id, $items)));
	}

	#[NoAdminRequired]
	#[Route(Route::TYPE_FRONTPAGE, 'POST', '/api/lists/{id}/items')]
	// Body keys bind to parameter names by convention (createGroup & co): the
	// frontend POSTs {name, qty}, not {item: {...}} — an `array $item` parameter
	// would bind to null and the framework would answer with a bare 400.
	public function addListItem(string $id, string $name = '', string $qty = '', string $note = ''): JSONResponse {
		return $this->guard(fn () => new JSONResponse($this->lists->addItem($id, [
			'name' => $name,
			'qty' => $qty,
			'note' => $note,
		])));
	}

	#[NoAdminRequired]
	#[Route(Route::TYPE_FRONTPAGE, 'DELETE', '/api/lists/{id}/items/{itemId}')]
	public function deleteListItem(string $id, string $itemId): JSONResponse {
		return $this->guard(fn () => new JSONResponse($this->lists->deleteItem($id, $itemId)));
	}

	#[NoAdminRequired]
	#[Route(Route::TYPE_FRONTPAGE, 'POST', '/api/lists/{id}/clear-checked')]
	public function clearChecked(string $id): JSONResponse {
		return $this->guard(fn () => new JSONResponse($this->lists->clearChecked($id)));
	}

	#[NoAdminRequired]
	#[Route(Route::TYPE_FRONTPAGE, 'POST', '/api/lists/{id}/reorder')]
	public function reorderList(string $id, array $ids): JSONResponse {
		return $this->guard(fn () => new JSONResponse($this->lists->reorder($id, $ids)));
	}

	#[NoAdminRequired]
	#[Route(Route::TYPE_FRONTPAGE, 'POST', '/api/lists/{id}/add-group')]
	public function addGroupToList(string $id, string $groupId): JSONResponse {
		return $this->guard(fn () => new JSONResponse($this->lists->addGroup($id, $groupId)));
	}

	#[NoAdminRequired]
	#[Route(Route::TYPE_FRONTPAGE, 'POST', '/api/lists/{id}/re-add')]
	public function reAddFromHistory(string $id, string $entryId): JSONResponse {
		return $this->guard(fn () => new JSONResponse($this->lists->reAdd($id, $entryId)));
	}

	#[NoAdminRequired]
	#[Route(Route::TYPE_FRONTPAGE, 'POST', '/api/lists/{id}/export')]
	public function exportList(string $id, bool $groupHeadings = true, bool $uncheckedOnly = false): JSONResponse {
		return $this->guard(fn () => new JSONResponse($this->export->export($id, $groupHeadings, $uncheckedOnly)));
	}

	#[NoAdminRequired]
	#[Route(Route::TYPE_FRONTPAGE, 'POST', '/api/lists/{id}/sync')]
	public function syncList(string $id): JSONResponse {
		return $this->guard(fn () => new JSONResponse($this->sync->sync($id)));
	}

	// ---------------------------------------------------------------- cookbook

	#[NoAdminRequired]
	#[Route(Route::TYPE_FRONTPAGE, 'GET', '/api/cookbook/recipes')]
	public function getCookbookRecipes(): JSONResponse {
		return $this->guard(fn () => new JSONResponse(['recipes' => $this->cookbook->listRecipes()]));
	}

	#[NoAdminRequired]
	#[Route(Route::TYPE_FRONTPAGE, 'POST', '/api/cookbook/import')]
	public function importCookbookRecipe(string $recipePath): JSONResponse {
		return $this->guard(fn () => new JSONResponse($this->cookbook->import($recipePath)));
	}

	// ---------------------------------------------------------------- settings

	#[NoAdminRequired]
	#[Route(Route::TYPE_FRONTPAGE, 'GET', '/api/settings')]
	public function getSettings(): JSONResponse {
		$app = Application::APP_NAME;
		$resolved = [];
		try {
			$resolved['dataFolder'] = $this->folders->getDataFolder()->getPath();
		} catch (\Throwable $e) {
			$resolved['dataFolder'] = null;
		}
		try {
			$cookbookFolder = $this->folders->getCookbookFolder();
			$resolved['cookbookFolder'] = $cookbookFolder?->getPath();
			$resolved['cookbookInstalled'] = $this->cookbook->isInstalled();
		} catch (\Throwable $e) {
			$resolved['cookbookFolder'] = null;
		}
		try {
			$resolved['notesFolder'] = $this->folders->getNotesFolder()->getPath();
			$resolved['notesSuffix'] = $this->folders->getNotesSuffix();
		} catch (\Throwable $e) {
			$resolved['notesFolder'] = null;
		}

		return new JSONResponse([
			'dataFolder' => $this->config->getAppValue($app, 'dataFolder', ''),
			'cookbookFolder' => $this->config->getAppValue($app, 'cookbookFolder', ''),
			'notesFolder' => $this->config->getAppValue($app, 'notesFolder', ''),
			'exportGroupHeadings' => $this->config->getAppValue($app, 'exportGroupHeadings', '1') === '1',
			'exportUncheckedOnly' => $this->config->getAppValue($app, 'exportUncheckedOnly', '0') === '1',
			'resolved' => $resolved,
		]);
	}

	#[NoAdminRequired]
	#[Route(Route::TYPE_FRONTPAGE, 'PUT', '/api/settings')]
	public function updateSettings(
		string $dataFolder = '',
		string $cookbookFolder = '',
		string $notesFolder = '',
		?bool $exportGroupHeadings = null,
		?bool $exportUncheckedOnly = null,
	): JSONResponse {
		$app = Application::APP_NAME;
		$this->config->setAppValue($app, 'dataFolder', $dataFolder);
		$this->config->setAppValue($app, 'cookbookFolder', $cookbookFolder);
		$this->config->setAppValue($app, 'notesFolder', $notesFolder);
		if ($exportGroupHeadings !== null) {
			$this->config->setAppValue($app, 'exportGroupHeadings', $exportGroupHeadings ? '1' : '0');
		}
		if ($exportUncheckedOnly !== null) {
			$this->config->setAppValue($app, 'exportUncheckedOnly', $exportUncheckedOnly ? '1' : '0');
		}
		return new JSONResponse(['saved' => true]);
	}

	// ---------------------------------------------------------------- helper

	/**
	 * Run a callback, mapping ServiceException to a proper HTTP error response.
	 */
	private function guard(callable $fn): Response {
		try {
			return $fn();
		} catch (ServiceException $e) {
			$response = new JSONResponse(['error' => $e->getMessage()]);
			$response->setStatus(400);
			return $response;
		}
	}
}