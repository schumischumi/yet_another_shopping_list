<?php
// SPDX-FileCopyrightText: 2026 Sebastian Schumacher
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace OCA\YetAnotherShoppingList\AppInfo;

use OCP\AppFramework\App;

class Application extends App {

	public const APP_NAME = 'yet_another_shopping_list';

	public function __construct(array $urlParams = []) {
		parent::__construct(self::APP_NAME, $urlParams);
	}

	public function boot(): void {
		// Keep boot() empty — no listeners needed for this app.
	}
}