<?php

declare(strict_types=1);

namespace OCP\Files;

interface Node {
	public function getName(): string;
	public function getPath(): string;
	public function delete(): void;
}