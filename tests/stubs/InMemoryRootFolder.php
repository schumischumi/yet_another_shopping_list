<?php

declare(strict_types=1);

namespace Tests\Stub;

use OCP\Files\Folder;
use OCP\Files\IRootFolder;

class InMemoryRootFolder implements IRootFolder {

	/** @var array<string, Folder> */
	private array $users = [];

	/** @param array<int, string> $userIds */
	public function __construct(array $userIds = []) {
		foreach ($userIds as $uid) {
			$this->users[$uid] = new InMemoryFolder($uid, '/');
		}
	}

	public function getUserFolder(string $userId): Folder {
		return $this->users[$userId] ?? new InMemoryFolder($userId, '/');
	}
}