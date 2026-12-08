<?php

declare(strict_types=1);

namespace Tests\Stub;

use OCP\IUser;
use OCP\IUserSession;

class InMemoryUserSession implements IUserSession {
	public function __construct(private ?IUser $user = null) {
	}

	public function getUser(): ?IUser {
		return $this->user;
	}
}