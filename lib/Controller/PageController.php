<?php
// SPDX-FileCopyrightText: 2026 Sebastian Schumacher
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace OCA\YetAnotherShoppingList\Controller;

use OCA\YetAnotherShoppingList\AppInfo\Application;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Http\Attribute\Route;
use OCP\IRequest;

class PageController extends Controller {

	public function __construct(
		IRequest $request,
	) {
		parent::__construct(Application::APP_NAME, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[Route(Route::TYPE_FRONTPAGE, 'GET', '/page/{script}', defaults: ['script' => 'main'])]
	public function index(string $script = 'main'): TemplateResponse {
		return new TemplateResponse(Application::APP_NAME, 'index', []);
	}
}