<?php
// SPDX-FileCopyrightText: 2026 Sebastian Schumacher
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace OCA\YetAnotherShoppingList\Service;

use OCA\YetAnotherShoppingList\AppInfo\Application;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IConfig;
use OCP\Lock\LockedException;
use OCP\IL10N;
use OCP\IUserSession;

/**
 * Resolves the folders owned by *other* apps at runtime (D7 / Section 5 of PLAN.md).
 *
 * Never hardcode English paths like /Recipes or /Notes: replicate each app's own
 * resolution logic (per-user config -> app config -> localized default -> scan ->
 * manual override).
 */
class FolderResolutionService {

	public function __construct(
		private IConfig $config,
		private IL10N $l10n,
		private IRootFolder $rootFolder,
		private IUserSession $userSession,
	) {
	}

	public function getUserId(): string {
		$user = $this->userSession->getUser();
		return $user !== null ? $user->getUID() : '';
	}

	public function getRootFolder(): Folder {
		return $this->userRoot();
	}

	private function userRoot(): Folder {
		return $this->rootFolder->getUserFolder($this->getUserId());
	}

	/**
	 * Our own data folder (Section 5.3): manual override, else localized default
	 * (German: /Einkaufsliste via our own l10n), created on first access.
	 */
	public function getDataFolder(): Folder {
		$root = $this->userRoot();

		$override = $this->config->getAppValue(Application::APP_NAME, 'dataFolder', '');
		if ($override !== '') {
			return $this->ensureFolder($root, $override);
		}

		return $this->ensureFolder($root, $this->l10n->t('Shopping list'));
	}

	/**
	 * Cookbook recipe folder (Section 5.1):
	 * 1. manual override in our settings
	 * 2. per-user config (cookbook app stores /Rezepte for a German user)
	 * 3. global cookbook config
	 * 4. localized default '/' . t('Recipes') if it exists
	 * 5. fallback scan: folder in user root containing recipe.json
	 * Returns null when nothing could be resolved.
	 */
	public function getCookbookFolder(): ?Folder {
		$root = $this->userRoot();

		$override = $this->config->getAppValue(Application::APP_NAME, 'cookbookFolder', '');
		$folder = $this->existingFolder($root, $override);
		if ($folder !== null) {
			return $folder;
		}

		// Cookbook stores its folder per user (oc_preferences: app 'cookbook', key 'folder').
		foreach ([
			$this->config->getUserValue($this->getUserId(), 'cookbook', 'folder', ''),
			$this->config->getAppValue('cookbook', 'folder', ''),
		] as $path) {
			$folder = $this->existingFolder($root, $path);
			if ($folder !== null) {
				return $folder;
			}
		}

		// Localized default (German: /Rezepte) — only if it actually exists.
		$folder = $this->existingFolder($root, $this->l10n->t('Recipes'));
		if ($folder !== null) {
			return $folder;
		}

		// Fallback scan: a folder in the user root containing recipe.json.
		foreach ($root->getDirectoryListing() as $node) {
			if ($node instanceof Folder && $node->nodeExists('recipe.json')) {
				return $node;
			}
		}

		return null;
	}

	/**
	 * Notes export folder (Section 5.2):
	 * 1. manual override in our settings
	 * 2. Notes' per-user settings JSON (notesPath)
	 * 3. admin defaultFolder override, if it exists in the user root
	 * 4. localized t('Notes') (German: Notizen)
	 * Created if missing (Notes does the same on first note).
	 */
	public function getNotesFolder(): Folder {
		$root = $this->userRoot();

		$override = $this->config->getAppValue(Application::APP_NAME, 'notesFolder', '');
		if ($override !== '') {
			return $this->ensureFolder($root, $override);
		}

		$notesSettings = $this->getNotesSettings();
		if (!empty($notesSettings['notesPath']) && is_string($notesSettings['notesPath'])) {
			return $this->ensureFolder($root, $notesSettings['notesPath']);
		}

		$adminDefault = trim($this->config->getAppValue('notes', 'defaultFolder', ''));
		$folder = $this->existingFolder($root, $adminDefault);
		if ($folder !== null) {
			return $folder;
		}

		return $this->ensureFolder($root, $this->l10n->t('Notes'));
	}

	/**
	 * Category (subfolder) inside the Notes folder where the list markdown files
	 * live, so shopping lists show up as their own folder in the Notes app.
	 * Empty app value -> localized default t('Shopping list') (German:
	 * /Notizen/Einkaufsliste).
	 */
	public function getNotesCategory(): string {
		$category = trim($this->config->getAppValue(Application::APP_NAME, 'notesCategory', ''));
		return $category !== '' ? $category : $this->l10n->t('Shopping list');
	}

	/**
	 * Folder the list markdown files are written to: the Notes folder plus the
	 * category subfolder. Created on first access.
	 */
	public function getNotesExportFolder(): Folder {
		return $this->ensureFolder($this->getNotesFolder(), $this->getNotesCategory());
	}

	/**
	 * File suffix for exported notes, replicating Notes' fileSuffix/customSuffix/noteMode
	 * handling (default '.md').
	 */
	public function getNotesSuffix(): string {
		$notesSettings = $this->getNotesSettings();

		if (($notesSettings['noteMode'] ?? '') === 'custom'
			&& !empty($notesSettings['customSuffix'])
			&& is_string($notesSettings['customSuffix'])) {
			return $notesSettings['customSuffix'];
		}
		if (!empty($notesSettings['fileSuffix']) && is_string($notesSettings['fileSuffix'])) {
			return $notesSettings['fileSuffix'];
		}
		return '.md';
	}

	private function getNotesSettings(): array {
		$raw = $this->config->getUserValue($this->getUserId(), 'notes', 'settings', '');
		if ($raw === '') {
			return [];
		}
		$decoded = json_decode($raw, true);
		return is_array($decoded) ? $decoded : [];
	}

	/**
	 * Return the existing folder at $path (relative to $root), or null.
	 */
	private function existingFolder(Folder $root, string $path): ?Folder {
		$path = trim($path, '/');
		if ($path === '' || !$root->nodeExists($path)) {
			return null;
		}
		$node = $root->get($path);
		return $node instanceof Folder ? $node : null;
	}

	/**
	 * Create the folder if missing and return it.
	 *
	 * Race-safe: the frontend fires several API requests at once (e.g.
	 * /api/groups and /api/lists on mount), which can all try to create the
	 * same folder concurrently. Two concurrent shared locks make each
	 * request's exclusive lock transition fail (the other holds a shared
	 * lock), so a plain retry livelocks. Serialize creation with a local
	 * mutex instead: the winner creates the folder, losers just find it.
	 */
	public function ensureFolder(Folder $root, string $path): Folder {
		$path = trim($path, '/');
		if ($path === '') {
			return $root;
		}
		$existing = $this->existingFolder($root, $path);
		if ($existing !== null) {
			return $existing;
		}
		return $this->withCreationLock($this->getUserId() . '|' . $path, function () use ($root, $path): Folder {
			try {
				return $root->getOrCreateFolder($path);
			} catch (LockedException $e) {
				// Contended anyway (e.g. a stale lock row): the folder may
				// still appear via another worker — give it a moment.
				for ($i = 0; $i < 10; $i++) {
					usleep(150000);
					$node = $this->existingFolder($root, $path);
					if ($node !== null) {
						return $node;
					}
				}
				throw $e;
			}
		});
	}

	/**
	 * Run $fn while holding an exclusive local mutex (single-node installs;
	 * flock is released automatically if the process dies).
	 */
	private function withCreationLock(string $key, callable $fn) {
		$file = @fopen(sys_get_temp_dir() . '/yasl-folder-' . md5($key) . '.lock', 'c');
		if ($file === false) {
			return $fn();
		}
		try {
			flock($file, LOCK_EX);
			return $fn();
		} finally {
			flock($file, LOCK_UN);
			fclose($file);
		}
	}
}