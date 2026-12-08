<?php

declare(strict_types=1);

namespace OCA\YetAnotherShoppingList\Controller;

use OCA\YetAnotherShoppingList\AppInfo\Application;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Route;
use OCP\IRequest;

class PageController extends Controller {

	public function __construct(
		IRequest $request,
	) {
		parent::__construct(Application::APP_NAME, $request);
	}

	#[NoAdminRequired]
	#[Route('/page/{script}', name: 'page.index')]
	public function index(string $script = 'main'): TemplateResponse {
		return new TemplateResponse(Application::APP_NAME, 'index', []);
	}
}