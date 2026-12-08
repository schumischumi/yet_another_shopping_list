<?php

declare(strict_types=1);

namespace Tests\Stub;

use OCP\IUser;

class InMemoryUser implements IUser {
	public function __construct(private string $uid) {
	}

	public function getUID(): string {
		return $this->uid;
	}
}